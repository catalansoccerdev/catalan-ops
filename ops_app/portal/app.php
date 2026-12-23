<?php
declare(strict_types=1);

/*
 * Catalan Soccer parent account: https://www.catalansoccer.com/account (25 Nov 2026, stage 1).
 *
 * One login for parents. Stage 1: sign in, a tile for each child with their class and payment pills
 * (portal/pills.php, shared with the Ops family page), and a link into the Dream Team cards app.
 * Later stages add swap requests, leaving (with "before you go" options), kit, contact details and more
 * (plan: project doc parent-portal.md).
 *
 * Runs on the main website's PHP (7.4), like the cards app, so everything in portal/ must stay PHP 7.4-compatible
 * (no match, no nullsafe ?->, no str_starts_with, no mixed/never types, catch blocks need a variable).
 * Shares the Ops database (read-only here, apart from the login tables).
 *
 * Login is the Dream Team login: a code or link emailed to an address Ops already holds (families.email / email2),
 * no passwords, the phone stays signed in for 180 days. Same tables (dt_login_codes, dt_devices, dt_attempts) and the
 * same device cookie (cs_cards_dev), now set for the whole site (path /), so signing in here also signs in to /cards
 * and the other way round.
 */

const PA_BASE = '/account';
const PA_SITE = 'https://www.catalansoccer.com';
const PA_DEVICE_COOKIE = 'cs_cards_dev';
const PA_DEVICE_DAYS = 180;
const PA_CODE_MINUTES = 20;
const PA_PHONE = '07378 342588';
const PA_EMAIL = 'inbox@catalansoccer.com';
/**
 * When an email is on more than one family, sign in to the one with the newest real class (11 Dec 2026).
 * 23 January families shared an email with an older duplicate record that had no class, and the old order
 * (most children, then newest record) sent them to the empty one. Then most children, then newest record, as before.
 */
const PA_FAMILY_ORDER = "(SELECT MAX(p.starts_on) FROM enrolments e JOIN children c ON c.id = e.child_id JOIN programmes p ON p.id = e.programme_id
              WHERE c.family_id = f.id AND e.status = 'active' AND p.type = 'class' AND p.archived = 0
                AND p.name REGEXP '^[[:space:]]*[A-Za-z]{1,3}[0-9]+[[:space:]]*[.]' AND p.name NOT REGEXP 'laps|new[[:space:]]*member') DESC,
           (SELECT COUNT(*) FROM children c WHERE c.family_id = f.id) DESC, f.id DESC";

define('PA_APP', __DIR__);
define('PA_OPS', dirname(__DIR__));

require_once PA_APP . '/pills.php';
require_once PA_APP . '/leave.php';
require_once PA_APP . '/shop.php';
require_once PA_APP . '/campsite.php';
require_once PA_APP . '/paysite.php';

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', PA_OPS . '/storage/portal_error.log');
date_default_timezone_set('Europe/London');

/* ---------- small helpers ---------- */

if (!function_exists('e')) {
    function e($v): string
    {
        return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

function pa_starts(string $s, string $prefix): bool
{
    return strncmp($s, $prefix, strlen($prefix)) === 0;
}

function pa_cut(string $s, int $n): string
{
    return function_exists('mb_substr') ? mb_substr($s, 0, $n) : substr($s, 0, $n);
}

function pa_url(string $path = '/'): string
{
    return PA_BASE . $path;
}

function pa_redirect(string $path): void
{
    header('Location: ' . pa_url($path), true, 303);
    exit;
}

function pa_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function pa_config(): array
{
    static $c = null;
    if ($c === null) {
        $c = require PA_OPS . '/config.php';
    }
    return $c;
}

/* ---------- database ---------- */

function pa_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = pa_config()['db'];
        $pdo = new PDO(sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $c['host'], $c['name']), $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function pa_q(string $sql, array $p = []): PDOStatement
{
    $st = pa_db()->prepare($sql);
    $st->execute($p);
    return $st;
}

function pa_all(string $sql, array $p = []): array
{
    return pa_q($sql, $p)->fetchAll();
}

function pa_one(string $sql, array $p = []): ?array
{
    $r = pa_q($sql, $p)->fetch();
    return $r === false ? null : $r;
}

function pa_val(string $sql, array $p = [])
{
    $r = pa_q($sql, $p)->fetchColumn();
    return $r === false ? null : $r;
}

function pa_setting(string $k, string $default = ''): string
{
    $v = pa_val('SELECT v FROM settings WHERE k = ?', [$k]);
    return $v === null || $v === '' ? $default : (string) $v;
}

/* ---------- session, CSRF, flash ---------- */

function pa_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('cs_account');
    session_set_cookie_params(['lifetime' => 0, 'path' => PA_BASE . '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function pa_csrf(): string
{
    pa_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function pa_csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(pa_csrf()) . '">';
}

function pa_check_csrf(): void
{
    $sent = (string) ($_POST['_csrf'] ?? '');
    if ($sent === '' || !hash_equals(pa_csrf(), $sent)) {
        http_response_code(400);
        pa_render('message', ['title' => 'Please try again', 'heading' => 'That page had gone out of date', 'text' => 'Please go back and try again.']);
        exit;
    }
}

function pa_render(string $view, array $data = []): void
{
    extract($data, EXTR_SKIP);
    $family = pa_family();
    if ($family) {
        // The log out form in the footer needs the session: start it before anything is sent (26 Nov 2026)
        pa_csrf();
    }
    // "How this works" box on the five tab pages: open the first time this phone opens the tab, then folded (21 Dec 2026)
    $paHow = '';
    $paHowOpen = false;
    if ($family && array_key_exists($view, PA_GUIDE_TABS)) {
        $paHow = PA_GUIDE_TABS[$view];
        $paHowOpen = !pa_seen($paHow);
        pa_mark_seen($paHow);
    }
    ob_start();
    require PA_APP . '/views/' . $view . '.php';
    $content = ob_get_clean();
    ob_start();
    require PA_APP . '/views/layout.php';
    ob_end_flush();
}

/* ---------- rate limiting (dt_attempts, shared with the cards app) ---------- */

function pa_attempt(string $kind, ?int $familyId, bool $ok): void
{
    pa_q('INSERT INTO dt_attempts (kind, ip, family_id, ok) VALUES (?, ?, ?, ?)', [$kind, pa_ip(), $familyId, $ok ? 1 : 0]);
}

function pa_attempts(string $kind, int $minutes, bool $failedOnly = false): int
{
    $sql = 'SELECT COUNT(*) FROM dt_attempts WHERE kind = ? AND created_at > NOW() - INTERVAL ? MINUTE AND ip = ?';
    if ($failedOnly) {
        $sql .= ' AND ok = 0';
    }
    return (int) pa_val($sql, [$kind, $minutes, pa_ip()]);
}

/* ---------- signed-in family (the shared long-lived device cookie) ---------- */

/** Every cs_cards_dev token the browser sent: an older one set for /cards only can arrive alongside the site-wide one. */
function pa_device_tokens(): array
{
    $out = [];
    foreach (explode(';', (string) ($_SERVER['HTTP_COOKIE'] ?? '')) as $part) {
        $kv = explode('=', trim($part), 2);
        if (count($kv) === 2 && $kv[0] === PA_DEVICE_COOKIE && preg_match('/^[a-f0-9]{64}$/', $kv[1])) {
            $out[] = $kv[1];
        }
    }
    if (!$out && isset($_COOKIE[PA_DEVICE_COOKIE]) && is_string($_COOKIE[PA_DEVICE_COOKIE]) && preg_match('/^[a-f0-9]{64}$/', $_COOKIE[PA_DEVICE_COOKIE])) {
        $out[] = $_COOKIE[PA_DEVICE_COOKIE];
    }
    return array_values(array_unique($out));
}

function pa_family(): ?array
{
    static $done = false, $fam = null;
    if ($done) {
        return $fam;
    }
    $done = true;
    foreach (pa_device_tokens() as $tok) {
        $row = pa_one(
            'SELECT d.id AS device_id, d.last_seen_at, f.id, f.name
             FROM dt_devices d JOIN families f ON f.id = d.family_id
             WHERE d.token_hash = ? AND d.revoked_at IS NULL AND d.created_at > NOW() - INTERVAL ' . PA_DEVICE_DAYS . ' DAY',
            [hash('sha256', $tok)]
        );
        if ($row) {
            if (!$row['last_seen_at'] || strtotime((string) $row['last_seen_at']) < time() - 3600) {
                pa_q('UPDATE dt_devices SET last_seen_at = NOW() WHERE id = ?', [$row['device_id']]);
            }
            $fam = $row;
            break;
        }
    }
    return $fam;
}

function pa_require_family(): array
{
    $f = pa_family();
    if (!$f) {
        pa_redirect('/login');
    }
    return $f;
}

function pa_set_device_cookie(string $tok, int $expires): void
{
    setcookie(PA_DEVICE_COOKIE, $tok, ['expires' => $expires, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
}

function pa_sign_in(int $familyId): void
{
    $tok = bin2hex(random_bytes(32));
    pa_q(
        'INSERT INTO dt_devices (family_id, token_hash, label, last_seen_at) VALUES (?, ?, ?, NOW())',
        [$familyId, hash('sha256', $tok), pa_cut((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 120)]
    );
    pa_set_device_cookie($tok, time() + 86400 * PA_DEVICE_DAYS);
    pa_session();
    session_regenerate_id(true);
    unset($_SESSION['login_email']);
}

/* ---------- what a parent sees ---------- */

function pa_first_name(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    return $parts && $parts[0] !== '' ? (string) $parts[0] : '';
}

/**
 * "M1. 4.30 Monday (Sep-Dec 2026) Ollie2 P1 MINI" → "4:30pm". Saturday mornings start at 8 or later.
 * Also "F7. 5.45pm Friday …" and "Su1. 9.00am Sunday …": am/pm in the name wins (11 Dec 2026).
 */
function pa_class_time(string $name): string
{
    if (!preg_match('/\b(\d{1,2})[.:](\d{2})\s*(am|pm)?(?![0-9])/i', $name, $m)) {
        return '';
    }
    $h = (int) $m[1];
    if ($h < 1 || $h > 12) {
        return '';
    }
    $ampm = !empty($m[3]) ? strtolower($m[3]) : (($h >= 8 && $h <= 11) ? 'am' : 'pm');
    return $h . ':' . $m[2] . $ampm;
}

function pa_class_day(string $name, ?string $day): string
{
    foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $d) {
        if (stripos($name, $d) !== false || stripos((string) $day, $d) !== false || strcasecmp(substr((string) $day, 0, 3), substr($d, 0, 3)) === 0) {
            return $d;
        }
    }
    return '';
}

/** The words of a class name, with "Super Ninos" written out counted as SUPER only (11 Dec 2026: "Su3. … Super Ninos"). */
function pa_class_words(string $name): array
{
    return preg_split('/[^A-Za-z]+/', preg_replace('/\bsuper[\s\-]*ni(?:n|ñ)os?\b/iu', 'SUPER', $name));
}

/** Age group from the codes in the class name (NINO, SUPER, MINI, MAESTROS). */
function pa_class_group(string $name): string
{
    // HSM = Horsforth Girls, a Horsforth girls team Catalan trains at Goals (W11, Wednesday 5:45; Matt, Dec 2026)
    $map = ['NINO' => 'Niños', 'NINOS' => 'Niños', 'SUPER' => 'Super Niños', 'MINI' => 'Mini Maestros', 'MAESTRO' => 'Maestros', 'MAESTROS' => 'Maestros', 'HSM' => 'Horsforth Girls'];
    $found = [];
    foreach (pa_class_words($name) as $word) {
        $w = strtoupper($word);
        if (isset($map[$w]) && !in_array($map[$w], $found, true)) {
            $found[] = $map[$w];
        }
    }
    return implode(' / ', $found);
}

/** A child's classes for this term and next (real weekly classes only, no trial places). */
function pa_classes(int $familyId, string $today): array
{
    $cur = pills_term($today);
    $next = pills_next_term($cur[0]);
    $want = [$cur[0] => 'now', $next[0] => 'next'];
    $rows = pa_all(
        "SELECT e.child_id, e.not_renewing, p.id, p.name, p.day_of_week, p.starts_on
         FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id
         WHERE c.family_id = ? AND e.status = 'active' AND e.trial = 0
           AND p.type = 'class' AND p.archived = 0 AND p.status IN ('live','pending')
         ORDER BY p.starts_on, p.name",
        [$familyId]
    );
    $out = [];
    foreach ($rows as $r) {
        if (!pills_is_real_class((string) $r['name'])) {
            continue;
        }
        $t = pills_class_term((string) $r['starts_on'], (string) $r['name']);
        if (!isset($want[$t[0]])) {
            continue;
        }
        $out[(int) $r['child_id']][] = [
            'id' => (int) $r['id'],
            'start' => $t[0],
            'codes' => pa_class_codes((string) $r['name']),
            'when' => $want[$t[0]],
            'term' => $t[2],
            'day' => pa_class_day((string) $r['name'], $r['day_of_week']),
            'time' => pa_class_time((string) $r['name']),
            'group' => pa_class_group((string) $r['name']),
            'leaving' => (int) $r['not_renewing'] === 1,
        ];
    }
    return $out;
}

/** Age codes in a class name, e.g. "W4. … SUPER/MINI" → ['SUPER', 'MINI']. */
function pa_class_codes(string $name): array
{
    $map = ['NINO' => 'NINO', 'NINOS' => 'NINO', 'SUPER' => 'SUPER', 'MINI' => 'MINI', 'MAESTRO' => 'MAESTRO', 'MAESTROS' => 'MAESTRO'];
    $out = [];
    foreach (pa_class_words($name) as $word) {
        $w = strtoupper($word);
        if (isset($map[$w]) && !in_array($map[$w], $out, true)) {
            $out[] = $map[$w];
        }
    }
    return $out;
}

/** The real weekly classes in a term: id, day, age codes and places taken (active, not trial; not renewing still counts). */
function pa_term_classes(string $termStart): array
{
    static $cache = [];
    if (isset($cache[$termStart])) {
        return $cache[$termStart];
    }
    $taken = [];
    foreach (pa_all("SELECT programme_id, COUNT(*) AS n FROM enrolments WHERE status = 'active' AND trial = 0 GROUP BY programme_id") as $r) {
        $taken[(int) $r['programme_id']] = (int) $r['n'];
    }
    $out = [];
    foreach (pa_all("SELECT id, name, day_of_week, starts_on FROM programmes WHERE type = 'class' AND archived = 0 AND status IN ('live','pending')") as $r) {
        $name = (string) $r['name'];
        if (!pills_is_real_class($name)) {
            continue;
        }
        $t = pills_class_term((string) $r['starts_on'], $name);
        if ($t[0] !== $termStart) {
            continue;
        }
        $id = (int) $r['id'];
        $out[] = ['id' => $id, 'day' => pa_class_day($name, $r['day_of_week']), 'codes' => pa_class_codes($name), 'taken' => isset($taken[$id]) ? $taken[$id] : 0];
    }
    return $cache[$termStart] = $out;
}

/**
 * Days of the week with another class for this child's age that still has a space (26 Nov 2026).
 * Looks at the term of the child's newest class, so in late autumn it shows January's days.
 * Age = the age codes of the child's own class (MINI matches MINI, SUPER/MINI and MINI/MAESTROS). Full = 14 (setting booking_max).
 */
function pa_swap_days(array $classes): array
{
    if (!$classes) {
        return ['term' => '', 'days' => []];
    }
    $start = '';
    $term = '';
    foreach ($classes as $c) {
        if ($c['start'] > $start) {
            $start = $c['start'];
            $term = $c['term'];
        }
    }
    $mine = [];
    $codes = [];
    foreach ($classes as $c) {
        if ($c['start'] === $start) {
            $mine[] = $c['id'];
            $codes = array_merge($codes, $c['codes']);
        }
    }
    $max = (int) pa_setting('booking_max', '14');
    if ($max < 1 || $max > 14) {
        $max = 14;
    }
    $found = [];
    if ($codes) {
        foreach (pa_term_classes($start) as $k) {
            if (in_array($k['id'], $mine, true) || $k['day'] === '' || $k['taken'] >= $max || !array_intersect($codes, $k['codes'])) {
                continue;
            }
            $found[$k['day']] = true;
        }
    }
    $days = [];
    foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $d) {
        if (isset($found[$d])) {
            $days[] = $d;
        }
    }
    return ['term' => $term, 'days' => $days];
}

/** The family's children, oldest record first. */
function pa_kids(int $familyId): array
{
    return pa_all('SELECT id, first_name, last_name FROM children WHERE family_id = ? ORDER BY first_name, id', [$familyId]);
}

/** Dream Team cards in each child's team (traded and archived cards left out). Empty if the cards tables can't be read. */
function pa_card_counts(array $childIds): array
{
    if (!$childIds) {
        return [];
    }
    $in = implode(',', array_fill(0, count($childIds), '?'));
    $out = [];
    foreach ([
        "SELECT child_id, COUNT(*) AS n FROM dt_collection WHERE child_id IN ($in) AND (state IS NULL OR state NOT IN ('traded','archived')) GROUP BY child_id",
        "SELECT child_id, COUNT(*) AS n FROM dt_collection WHERE child_id IN ($in) GROUP BY child_id",
    ] as $sql) {
        try {
            foreach (pa_all($sql, array_values($childIds)) as $r) {
                $out[(int) $r['child_id']] = (int) $r['n'];
            }
            return $out;
        } catch (Throwable $ex) {
            $out = [];
        }
    }
    return [];
}

/** Everything the home page shows for each child. */
function pa_home_data(array $family, ?string $today = null): array
{
    $today = $today ?: date('Y-m-d');
    $kids = pa_all('SELECT id, first_name FROM children WHERE family_id = ? ORDER BY first_name, id', [(int) $family['id']]);
    $classes = pa_classes((int) $family['id'], $today);
    $pills = pills_for_family(pa_db(), (int) $family['id'], $today);
    $byChild = [];
    $loose = [];
    foreach ($pills['terms'] as $term) {
        foreach ($term['rows'] as $r) {
            $r['term'] = $term['label'];
            if ($r['child_id'] !== null) {
                $byChild[$r['child_id']][] = $r;
            } else {
                $loose[] = $r;
            }
        }
    }
    $tiles = [];
    foreach ($kids as $k) {
        $id = (int) $k['id'];
        $tiles[] = ['id' => $id, 'name' => (string) $k['first_name'], 'classes' => isset($classes[$id]) ? $classes[$id] : [], 'pills' => isset($byChild[$id]) ? $byChild[$id] : []];
    }
    return ['tiles' => $tiles, 'loose' => $loose, 'plan' => $pills['plan']];
}

/* ---------- icons and short labels (26 Nov 2026: icon-based, quick to scan) ---------- */

/** Small line icons drawn inline (no files, nothing the CSP blocks). They take the colour of the text around them. */
function pa_icon(string $name, string $label = ''): string
{
    $paths = [
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'check' => '<circle cx="12" cy="12" r="10"/><path d="M8 12.5l3 3 5-6"/>',
        'alert' => '<path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
        'phone' => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
        'chat' => '<path d="M21 11.5a8.4 8.4 0 0 1-12.4 7.4L3 21l2.1-5.6A8.4 8.4 0 1 1 21 11.5z"/>',
        'mail' => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="M22 6l-10 7L2 6"/>',
        'cards' => '<rect x="8" y="2" width="12" height="17" rx="2"/><path d="M5 6v13a2 2 0 0 0 2 2h9"/><path d="M14 7.5l1 2 2.2.3-1.6 1.5.4 2.2-2-1.1-2 1.1.4-2.2-1.6-1.5 2.2-.3z"/>',
        'card' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
        'group' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><circle cx="17" cy="9" r="2.5"/><path d="M16 14.2a5 5 0 0 1 5.5 4.8"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5M21 12H9"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'exit' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l-5-5 5-5M5 12h11"/>',
        'swap' => '<path d="M17 3l4 4-4 4"/><path d="M3 7h18"/><path d="M7 21l-4-4 4-4"/><path d="M21 17H3"/>',
        'report' => '<path d="M9 3h6a1 1 0 0 1 1 1v1H8V4a1 1 0 0 1 1-1z"/><path d="M8 5H6a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><path d="M8 17v-3M12 17v-6M16 17v-4"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'back' => '<path d="M15 18l-6-6 6-6"/>',
        'chevron' => '<path d="M9 18l6-6-6-6"/>',
        'download' => '<path d="M12 3v12M7 10l5 5 5-5"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>',
        'book' => '<path d="M2 5.5A2.5 2.5 0 0 1 4.5 3H11v17H4.5A2.5 2.5 0 0 0 2 22.5z"/><path d="M22 5.5A2.5 2.5 0 0 0 19.5 3H13v17h6.5a2.5 2.5 0 0 1 2.5 2.5z"/>',
        'home' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
        'bag' => '<path d="M5 8h14l-1 13H6z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'help' => '<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3"/><path d="M12 17h.01"/>',
    ];
    if (!isset($paths[$name])) {
        return '';
    }
    $a11y = $label !== '' ? 'role="img" aria-label="' . e($label) . '"' : 'aria-hidden="true"';
    return '<svg class="pa-ico pa-ico-' . $name . '" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false" ' . $a11y . '>' . $paths[$name] . '</svg>';
}

/** "Sep–Dec 2026" → "Sep–Dec" */
function pa_short_term(string $label): string
{
    $p = explode(' ', $label);
    return (string) $p[0];
}

/** "Monday" → "Mon" */
function pa_short_day(string $day): string
{
    return $day !== '' ? substr($day, 0, 3) : '';
}

/** One line per class, with "Now" and next term's chip on the same line when the class carries on. */
function pa_class_lines(array $classes): array
{
    $lines = [];
    foreach ($classes as $c) {
        $key = $c['day'] . '|' . $c['time'] . '|' . $c['group'];
        if (!isset($lines[$key])) {
            $lines[$key] = ['day' => pa_short_day($c['day']), 'time' => $c['time'], 'group' => $c['group'], 'terms' => [], 'leaving' => false];
        }
        $lines[$key]['terms'][] = $c['when'] === 'now' ? 'Now' : pa_short_term($c['term']);
        $lines[$key]['leaving'] = $lines[$key]['leaving'] || $c['leaving'];
    }
    return array_values($lines);
}

/** The status at the end of a row of pills: ['state' => ok|due|failed, 'icon', 'text']. */
function pa_pay_status(array $row): array
{
    foreach ($row['pills'] as $p) {
        if ($p['state'] === 'failed') {
            return ['state' => 'failed', 'icon' => 'alert', 'text' => 'Missed'];
        }
    }
    foreach ($row['pills'] as $p) {
        if ($p['state'] !== 'paid') {
            return ['state' => 'due', 'icon' => 'clock', 'text' => $p['due'] ? date('j M', strtotime($p['due'])) : 'To come', 'title' => $p['due'] ? 'Next payment ' . pills_short_date($p['due']) : 'Next payment still to come'];
        }
    }
    return ['state' => 'ok', 'icon' => 'check', 'text' => 'Paid'];
}

function pa_initial(string $name): string
{
    $name = trim($name);
    return $name === '' ? '?' : (function_exists('mb_substr') ? mb_strtoupper(mb_substr($name, 0, 1)) : strtoupper(substr($name, 0, 1)));
}

function pa_mail(string $to, string $subject, string $body, string $replyTo = ''): bool
{
    $from = pa_setting('dt_mail_from', PA_EMAIL);
    $reply = ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) ? $replyTo : $from;
    $headers = "From: Catalan Soccer <$from>\r\nReply-To: $reply\r\nContent-Type: text/plain; charset=UTF-8\r\nMIME-Version: 1.0";
    $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers, '-f' . $from);
    if (!$ok) {
        error_log('parent account: email to ' . $to . ' failed (' . $subject . ')');
    }
    return $ok;
}

/* ---------- the guide: welcome tour, "How this works" boxes, Help (21 Dec 2026) ---------- */

/** Which parts of the guide this phone has seen, kept in a cookie (nothing is stored in Ops). */
const PA_SEEN_COOKIE = 'cs_pa_seen';
const PA_GUIDE_KEYS = ['welcome', 'pay', 'swaps', 'reports', 'cards', 'shop', 'camps'];
/** Tab page view => its "How this works" key */
const PA_GUIDE_TABS = ['home' => 'pay', 'swaps' => 'swaps', 'reports' => 'reports', 'cards' => 'cards', 'shop' => 'shop', 'camps' => 'camps'];

function pa_seen(string $key): bool
{
    if (!isset($GLOBALS['pa_seen']) || !is_array($GLOBALS['pa_seen'])) {
        $GLOBALS['pa_seen'] = [];
        foreach (explode(',', (string) ($_COOKIE[PA_SEEN_COOKIE] ?? '')) as $k) {
            if (in_array($k, PA_GUIDE_KEYS, true)) {
                $GLOBALS['pa_seen'][$k] = true;
            }
        }
    }
    return isset($GLOBALS['pa_seen'][$key]);
}

function pa_mark_seen(string $key): void
{
    if (!in_array($key, PA_GUIDE_KEYS, true) || pa_seen($key) || headers_sent()) {
        return;
    }
    $GLOBALS['pa_seen'][$key] = true;
    setcookie(PA_SEEN_COOKIE, implode(',', array_keys($GLOBALS['pa_seen'])), ['expires' => time() + 86400 * 365, 'path' => PA_BASE, 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
}

/** GET /welcome : the quick tour. Shown once per phone after signing in, and again from Help. */
function pa_page_tour(): void
{
    $family = pa_require_family();
    pa_mark_seen('welcome');
    $names = [];
    foreach (pa_kids((int) $family['id']) as $k) {
        $n = trim((string) $k['first_name']);
        if ($n !== '' && !in_array($n, $names, true)) {
            $names[] = $n;
        }
    }
    pa_render('tour', ['title' => 'Welcome', 'names' => $names]);
}

/** GET /help : how each part of the account works. Open to everyone, signed in or not. */
function pa_page_help(): void
{
    $family = pa_family();
    pa_render('help', $family ? ['title' => 'Help', 'tab' => ''] : ['title' => 'Help']);
}

/* ---------- pages ---------- */

/** GET / : the children's tiles, or the welcome page when signed out. */
function pa_page_home(): void
{
    $family = pa_family();
    if (!$family) {
        pa_render('welcome', ['title' => 'Your Catalan Soccer account']);
        return;
    }
    if (!pa_seen('welcome')) {
        pa_redirect('/welcome');
    }
    pa_render('home', ['title' => 'Payments', 'tab' => 'pay', 'home' => pa_home_data($family), 'first' => pa_first_name((string) $family['name']),
        'topay' => pa_pay_items($family)]);
}

/** GET /swaps : each child's class and the other days with a space for their age. */
function pa_page_swaps(): void
{
    $family = pa_require_family();
    $classes = pa_classes((int) $family['id'], date('Y-m-d'));
    $kids = [];
    foreach (pa_kids((int) $family['id']) as $k) {
        $id = (int) $k['id'];
        $mine = isset($classes[$id]) ? $classes[$id] : [];
        $kids[] = ['id' => $id, 'name' => (string) $k['first_name'], 'classes' => $mine, 'swap' => pa_swap_days($mine)];
    }
    pa_render('swaps', ['title' => 'Swaps', 'tab' => 'swaps', 'kids' => $kids, 'sent' => isset($_GET['sent'])]);
}

/** The signed-in family's child, or a 404. */
function pa_family_child(array $family, int $childId): array
{
    $k = pa_one('SELECT id, first_name, last_name FROM children WHERE id = ? AND family_id = ?', [$childId, (int) $family['id']]);
    if (!$k) {
        pa_not_found();
        exit;
    }
    return $k;
}

/** GET /swaps/{child} : pick the days that suit. */
function pa_page_swap_form(int $childId, string $error = ''): void
{
    $family = pa_require_family();
    $k = pa_family_child($family, $childId);
    $classes = pa_classes((int) $family['id'], date('Y-m-d'));
    $mine = isset($classes[$childId]) ? $classes[$childId] : [];
    pa_render('swap_form', ['title' => 'Ask for a swap', 'tab' => 'swaps', 'kid' => $k, 'classes' => $mine, 'swap' => pa_swap_days($mine), 'error' => $error]);
}

/**
 * POST /swaps/{child} : emails the request to the office (setting portal_requests_to, default inbox@).
 * Nothing changes in Ops: Ollie offers a class as he does with emailed swap requests now. At most 3 a day per family.
 */
function pa_post_swap(int $childId): void
{
    $family = pa_require_family();
    pa_check_csrf();
    $k = pa_family_child($family, $childId);
    $fid = (int) $family['id'];
    $classes = pa_classes($fid, date('Y-m-d'));
    $mine = isset($classes[$childId]) ? $classes[$childId] : [];
    $offer = pa_swap_days($mine);
    $days = [];
    foreach ((array) ($_POST['days'] ?? []) as $d) {
        if (is_string($d) && in_array($d, $offer['days'], true) && !in_array($d, $days, true)) {
            $days[] = $d;
        }
    }
    $note = trim(preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', (string) ($_POST['note'] ?? '')));
    $note = function_exists('mb_substr') ? mb_substr($note, 0, 300) : substr($note, 0, 300);
    if (!$days && $note === '') {
        pa_page_swap_form($childId, 'Pick a day, or tell us what would suit.');
        return;
    }
    $recent = (int) pa_val("SELECT COUNT(*) FROM dt_attempts WHERE kind = 'swap' AND family_id = ? AND ok = 1 AND created_at > NOW() - INTERVAL 1 DAY", [$fid]);
    if ($recent >= 3) {
        pa_render('message', ['title' => 'Already sent', 'tab' => 'swaps', 'heading' => 'We’ve got your requests', 'text' => 'We’ll be in touch soon. If it’s urgent, call or WhatsApp us.', 'back' => '/swaps']);
        return;
    }
    $f = pa_one('SELECT id, name, email, email2, phone FROM families WHERE id = ?', [$fid]);
    $child = trim($k['first_name'] . ' ' . (string) $k['last_name']);
    $lines = [];
    foreach (pa_class_lines($mine) as $c) {
        $lines[] = '  ' . trim($c['day'] . ' ' . $c['time']) . ($c['group'] !== '' ? ' (' . $c['group'] . ')' : '') . ' – ' . implode(', ', $c['terms']) . ($c['leaving'] ? ' – not renewing' : '');
    }
    $body = "Swap request from the parent account\n\n"
        . 'Child: ' . $child . "\n"
        . 'Family: ' . $f['name'] . ' (Ops: https://ops.catalansoccer.com/families/' . $fid . ")\n"
        . 'Email: ' . trim($f['email'] . ($f['email2'] ? ', ' . $f['email2'] : '')) . "\n"
        . ($f['phone'] ? 'Phone: ' . $f['phone'] . "\n" : '')
        . "\nClass now:\n" . ($lines ? implode("\n", $lines) : '  (none)') . "\n\n"
        . 'Days that suit' . ($offer['term'] !== '' ? ' (' . $offer['term'] . ')' : '') . ': ' . ($days ? implode(', ', $days) : '(none ticked)') . "\n"
        . ($note !== '' ? 'Note: ' . $note . "\n" : '')
        . "\nThey were shown days with a class for their age that has a space. Nothing has changed in Ops: offer them a class and move them once they say yes.\n";
    $to = pa_setting('portal_requests_to', PA_EMAIL);
    $ok = pa_mail($to, 'Swap request: ' . $child . ' (' . $f['name'] . ')', $body, (string) $f['email']);
    pa_attempt('swap', $fid, $ok);
    // 18 Dec 2026: also saved, so it shows on Ops → Parent requests with leaving requests
    $reqId = pa_leave_save(['family_id' => $fid, 'child_id' => (int) $k['id'], 'kind' => 'swap', 'days' => implode(', ', $days), 'note' => $note,
        'class_text' => substr(implode('; ', array_map('trim', $lines)), 0, 255), 'sent_to' => implode(', ', pa_leave_parent_emails($f))]);
    if ($ok) {
        pa_leave_family_note($fid, 'Swap request for ' . $k['first_name'] . ' from the parent account: ' . ($days ? implode(', ', $days) : 'no day ticked') . '.'
            . ($note !== '' ? ' Note: "' . $note . '".' : '') . ($reqId > 0 ? ' See Parent requests #' . $reqId . '.' : ''));
    }
    if (!$ok) {
        pa_render('message', ['title' => 'Not sent', 'tab' => 'swaps', 'heading' => 'Sorry, that didn’t send', 'text' => 'Please call or WhatsApp us and we’ll sort the swap.', 'back' => '/swaps']);
        return;
    }
    pa_redirect('/swaps?sent=1');
}

/** Player reports staff have released in Ops for these children, newest first. Empty if Ops hasn't made the tables yet. */
function pa_released_reports(array $childIds): array
{
    if (!$childIds) {
        return [];
    }
    $in = implode(',', array_fill(0, count($childIds), '?'));
    try {
        $rows = pa_all(
            "SELECT r.id, r.child_id, r.released_at, b.label, b.report_date, p.name AS class_name, p.starts_on
             FROM player_reports r
             JOIN player_report_batches b ON b.id = r.batch_id
             JOIN programmes p ON p.id = b.programme_id
             WHERE r.child_id IN ($in) AND r.released_at IS NOT NULL
             ORDER BY b.report_date DESC, r.id DESC",
            array_values($childIds)
        );
    } catch (Throwable $ex) {
        return [];
    }
    foreach ($rows as &$r) {
        $term = pills_class_term((string) $r['starts_on'], (string) $r['class_name']);
        $r['term'] = (string) $term[2];
        $r['new'] = strtotime((string) $r['released_at']) > time() - 21 * 86400;
    }
    unset($r);
    return $rows;
}

/** One released report, only if the child is on this family's account. */
function pa_family_report(int $familyId, int $reportId): ?array
{
    try {
        return pa_one(
            "SELECT r.id, r.data, r.text, r.released_at, b.label, b.style, b.topics, b.report_date,
                    p.name AS class_name, p.starts_on, c.id AS child_id, c.first_name, c.last_name, c.date_of_birth
             FROM player_reports r
             JOIN children c ON c.id = r.child_id
             JOIN player_report_batches b ON b.id = r.batch_id
             JOIN programmes p ON p.id = b.programme_id
             WHERE r.id = ? AND c.family_id = ? AND r.released_at IS NOT NULL",
            [$reportId, $familyId]
        );
    } catch (Throwable $ex) {
        return null;
    }
}

/** The report as staff checked it in Ops. */
function pa_report_model(array $row): array
{
    require_once PA_OPS . '/playerreports/parent.php';
    require_once PA_OPS . '/playerreports/pdf.php';
    return rp_parent_model($row, $row, $row);
}

/**
 * The term a child's next report comes at the end of, in words ("January to March"), or '' (7 Dec 2026).
 * Next term's class if they have one. Otherwise this term's, unless this term is already in its last month
 * (its reports are done or not coming), and '' if they have no class.
 */
function pa_next_report_term(array $classes, ?string $today = null): string
{
    $mon = date('M', strtotime($today ?: date('Y-m-d')));
    $now = '';
    foreach ($classes as $c) {
        if ($c['when'] === 'next') {
            return pa_term_words((string) $c['term']);
        }
        if ($now === '') {
            $now = (string) $c['term'];
        }
    }
    if ($now !== '' && preg_match('/\W([A-Z][a-z]{2})\b/u', $now, $m) && ($mon === $m[1] || ($m[1] === 'Jul' && $mon === 'Aug'))) {
        return '';
    }
    return pa_term_words($now);
}

/** "Jan–Mar 2027" → "January to March". */
function pa_term_words(string $term): string
{
    $months = ['Jan' => 'January', 'Feb' => 'February', 'Mar' => 'March', 'Apr' => 'April', 'May' => 'May', 'Jun' => 'June',
        'Jul' => 'July', 'Aug' => 'August', 'Sep' => 'September', 'Oct' => 'October', 'Nov' => 'November', 'Dec' => 'December'];
    if (!preg_match('/^([A-Z][a-z]{2})\W+([A-Z][a-z]{2})\b/u', $term, $m) || !isset($months[$m[1]], $months[$m[2]])) {
        return '';
    }
    return $months[$m[1]] . ' to ' . $months[$m[2]];
}

/** GET /reports : each child's released reports. */
function pa_page_reports(): void
{
    $family = pa_require_family();
    $kids = [];
    $classes = pa_classes((int) $family['id'], date('Y-m-d'));
    foreach (pa_kids((int) $family['id']) as $k) {
        $id = (int) $k['id'];
        $kids[$id] = ['id' => $id, 'name' => (string) $k['first_name'], 'reports' => [], 'next' => pa_next_report_term(isset($classes[$id]) ? $classes[$id] : [])];
    }
    foreach (pa_released_reports(array_keys($kids)) as $r) {
        $kids[(int) $r['child_id']]['reports'][] = $r;
    }
    pa_render('reports', ['title' => 'Reports', 'tab' => 'reports', 'kids' => array_values($kids)]);
}

/** GET /reports/{id} : one report, laid out for a phone. */
function pa_page_report(int $id): void
{
    $family = pa_require_family();
    $row = pa_family_report((int) $family['id'], $id);
    if (!$row) {
        pa_not_found();
    }
    $m = pa_report_model($row);
    $term = pills_class_term((string) $row['starts_on'], (string) $row['class_name']);
    pa_render('report', ['title' => $row['first_name'] . '’s report', 'tab' => 'reports', 'm' => $m, 'id' => $id, 'term' => (string) $term[2]]);
}

/** GET /reports/{id}/pdf : the same PDF staff see in Ops (?dl=1 to download). */
function pa_report_pdf(int $id): void
{
    $family = pa_require_family();
    $row = pa_family_report((int) $family['id'], $id);
    if (!$row) {
        pa_not_found();
    }
    $m = pa_report_model($row);
    $pdf = rp_pdf($m);
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . (($_GET['dl'] ?? '') === '1' ? 'attachment' : 'inline') . '; filename="' . str_replace('"', '', (string) $m['pdfName']) . '"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

/** GET /cards : a tile per child into their Dream Team. */
function pa_page_cards(): void
{
    $family = pa_require_family();
    $kids = pa_kids((int) $family['id']);
    $counts = pa_card_counts(array_map(function ($k) { return (int) $k['id']; }, $kids));
    $tiles = [];
    foreach ($kids as $k) {
        $id = (int) $k['id'];
        $tiles[] = ['id' => $id, 'name' => (string) $k['first_name'], 'cards' => isset($counts[$id]) ? $counts[$id] : null];
    }
    pa_render('cards', ['title' => 'Cards', 'tab' => 'cards', 'kids' => $tiles]);
}

/** GET /login */
function pa_page_login(): void
{
    if (pa_family()) {
        pa_redirect('/');
    }
    pa_render('login', ['title' => 'Log in', 'error' => '', 'email' => '']);
}

/** POST /login: send a code and a link to the email, if Ops has a family with that email. */
function pa_post_login(): void
{
    pa_check_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        pa_render('login', ['title' => 'Log in', 'error' => 'Please enter your email address.', 'email' => $email]);
        return;
    }
    if (pa_attempts('login', 60) >= 10) {
        pa_render('login', ['title' => 'Log in', 'error' => 'Too many tries from here. Please wait an hour and try again.', 'email' => $email]);
        return;
    }
    $fam = pa_one(
        "SELECT f.id, f.name FROM families f
         WHERE f.kind = 'parent' AND (LOWER(f.email) = ? OR LOWER(f.email2) = ?)
           AND EXISTS (SELECT 1 FROM children c WHERE c.family_id = f.id)
         ORDER BY " . PA_FAMILY_ORDER . "
         LIMIT 1",
        [$email, $email]
    );
    pa_attempt('login', $fam ? (int) $fam['id'] : null, (bool) $fam);
    $recent = (int) pa_val('SELECT COUNT(*) FROM dt_login_codes WHERE email = ? AND created_at > NOW() - INTERVAL 1 HOUR', [$email]);
    if ($fam && $recent < 5) {
        $code = sprintf('%06d', random_int(0, 999999));
        $link = bin2hex(random_bytes(24));
        pa_q(
            'INSERT INTO dt_login_codes (family_id, email, code_hash, link_hash, expires_at, ip) VALUES (?, ?, ?, ?, NOW() + INTERVAL ' . PA_CODE_MINUTES . ' MINUTE, ?)',
            [(int) $fam['id'], $email, hash('sha256', $code . '|' . $email), hash('sha256', $link), pa_ip()]
        );
        $first = pa_first_name((string) $fam['name']);
        $body = 'Hi' . ($first !== '' ? ' ' . $first : '') . ",\n\n"
            . "Your code to log in to your Catalan Soccer account is:\n\n"
            . "    $code\n\n"
            . "Or tap this link to log in on this phone:\n"
            . PA_SITE . pa_url('/l/' . $link) . "\n\n"
            . 'The code and link work for ' . PA_CODE_MINUTES . " minutes. If you didn't ask for this, you can ignore this email.\n\n"
            . "Catalan Soccer\n";
        pa_mail($email, 'Your Catalan Soccer login code: ' . $code, $body);
    }
    // Same answer whether or not the email is on our records, so nobody can test addresses
    $_SESSION['login_email'] = $email;
    pa_redirect('/code');
}

/** GET /code */
function pa_page_code(): void
{
    pa_session();
    $email = (string) ($_SESSION['login_email'] ?? '');
    if ($email === '') {
        pa_redirect('/login');
    }
    pa_render('code', ['title' => 'Enter your code', 'email' => $email, 'error' => '']);
}

/** POST /code */
function pa_post_code(): void
{
    pa_check_csrf();
    $email = (string) ($_SESSION['login_email'] ?? '');
    if ($email === '') {
        pa_redirect('/login');
    }
    $code = (string) preg_replace('/\D/', '', (string) ($_POST['code'] ?? ''));
    if (pa_attempts('code', 60, true) >= 15) {
        pa_render('code', ['title' => 'Enter your code', 'email' => $email, 'error' => 'Too many wrong codes. Please wait an hour and ask for a new one.']);
        return;
    }
    $row = pa_one('SELECT * FROM dt_login_codes WHERE email = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1', [$email]);
    if (!$row || (int) $row['tries'] >= 5 || strlen($code) !== 6 || !hash_equals((string) $row['code_hash'], hash('sha256', $code . '|' . $email))) {
        if ($row) {
            pa_q('UPDATE dt_login_codes SET tries = tries + 1 WHERE id = ?', [$row['id']]);
        }
        pa_attempt('code', $row ? (int) $row['family_id'] : null, false);
        pa_render('code', ['title' => 'Enter your code', 'email' => $email, 'error' => 'That code isn’t right, or it has run out. Check the latest email, or ask for a new code.']);
        return;
    }
    pa_q('UPDATE dt_login_codes SET used_at = NOW() WHERE id = ?', [$row['id']]);
    pa_attempt('code', (int) $row['family_id'], true);
    pa_sign_in((int) $row['family_id']);
    pa_redirect('/');
}

/** GET /l/{token}: the emailed link. Asks for a tap first, because email scanners open links on their own. */
function pa_page_link(string $token): void
{
    $ok = preg_match('/^[a-f0-9]{48}$/', $token)
        && pa_one('SELECT id FROM dt_login_codes WHERE link_hash = ? AND used_at IS NULL AND expires_at > NOW()', [hash('sha256', $token)]);
    if (!$ok && pa_family()) {
        pa_redirect(pa_link_to()); // used already, and this phone is signed in: carry on to where the email was going
    }
    pa_render('link', ['title' => 'Log in', 'token' => $token, 'ok' => (bool) $ok, 'to' => pa_link_to()]);
}

/** Where an emailed link lands after signing in: ?to= one of a few tabs (birthday email → Shop), else home. */
function pa_link_to(): string
{
    $to = (string) ($_POST['to'] ?? $_GET['to'] ?? '');
    return in_array($to, ['shop', 'cards', 'camps'], true) ? '/' . $to : '/';
}

/** POST /l/{token} */
function pa_post_link(string $token): void
{
    pa_check_csrf();
    $row = preg_match('/^[a-f0-9]{48}$/', $token)
        ? pa_one('SELECT * FROM dt_login_codes WHERE link_hash = ? AND used_at IS NULL AND expires_at > NOW()', [hash('sha256', $token)])
        : null;
    if (!$row) {
        pa_render('link', ['title' => 'Log in', 'token' => $token, 'ok' => false, 'to' => pa_link_to()]);
        return;
    }
    pa_q('UPDATE dt_login_codes SET used_at = NOW() WHERE id = ?', [$row['id']]);
    pa_sign_in((int) $row['family_id']);
    pa_redirect(pa_link_to());
}

/** POST /logout: sign this phone out (here and in the cards app). */
function pa_post_logout(): void
{
    pa_check_csrf();
    foreach (pa_device_tokens() as $tok) {
        pa_q('UPDATE dt_devices SET revoked_at = NOW() WHERE token_hash = ? AND revoked_at IS NULL', [hash('sha256', $tok)]);
    }
    foreach (['/', '/cards/'] as $path) {
        setcookie(PA_DEVICE_COOKIE, '', ['expires' => time() - 3600, 'path' => $path, 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    }
    pa_session();
    $_SESSION = [];
    session_regenerate_id(true);
    pa_redirect('/login');
}

function pa_not_found(): void
{
    http_response_code(404);
    pa_render('message', ['title' => 'Not found', 'heading' => 'We couldn’t find that page', 'text' => '']);
    exit;
}

/* ---------- routing ---------- */

function pa_run(): void
{
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
    header('Cache-Control: no-store, private');

    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    if (pa_starts($path, PA_BASE)) {
        $path = substr($path, strlen(PA_BASE));
    }
    $path = '/' . trim($path, '/');
    if (pa_starts($path, '/assets/')) {
        http_response_code(404);
        exit;
    }
    $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    if ($post) {
        pa_session();
    }
    try {
        if ($path === '/' || $path === '/index.php') {
            pa_page_home();
        } elseif ($path === '/login') {
            $post ? pa_post_login() : pa_page_login();
        } elseif ($path === '/code') {
            $post ? pa_post_code() : pa_page_code();
        } elseif (preg_match('#^/l/([a-f0-9]{1,64})$#', $path, $m)) {
            $post ? pa_post_link($m[1]) : pa_page_link($m[1]);
        } elseif ($path === '/swaps') {
            pa_page_swaps();
        } elseif (preg_match('#^/swaps/(\d{1,10})$#', $path, $m)) {
            $post ? pa_post_swap((int) $m[1]) : pa_page_swap_form((int) $m[1]);
        } elseif ($path === '/leave') {
            $post ? pa_post_leave() : pa_page_leave();
        } elseif (preg_match('#^/leave/(\d{1,10})$#', $path, $m)) {
            $post ? pa_post_leave_send((int) $m[1]) : pa_page_leave_offer((int) $m[1]);
        } elseif (preg_match('#^/leave/(\d{1,10})/stay$#', $path, $m) && $post) {
            pa_post_leave_stay((int) $m[1]);
        } elseif (preg_match('#^/leave/(\d{1,10})/confirm$#', $path, $m)) {
            pa_page_leave_confirm((int) $m[1]);
        } elseif (preg_match('#^/leave/sent/(\d{1,10})$#', $path, $m)) {
            pa_page_leave_sent((int) $m[1]);
        } elseif ($path === '/reports') {
            pa_page_reports();
        } elseif (preg_match('#^/reports/(\d{1,10})$#', $path, $m)) {
            pa_page_report((int) $m[1]);
        } elseif (preg_match('#^/reports/(\d{1,10})/pdf$#', $path, $m)) {
            pa_report_pdf((int) $m[1]);
        } elseif ($path === '/shop') {
            pa_page_shop();
        } elseif ($path === '/cards') {
            pa_page_cards();
        } elseif ($path === '/camps') {
            pa_page_camps();
        } elseif (preg_match('#^/camps/(\d{1,10})$#', $path, $m)) {
            $post ? pa_post_camp_book((int) $m[1]) : pa_page_camp_book((int) $m[1]);
        } elseif (preg_match('#^/camps/order/([a-f0-9]{20})$#', $path, $m)) {
            pa_page_camp_order($m[1]);
        } elseif (preg_match('#^/camps/order/([a-f0-9]{20})/pay$#', $path, $m) && $post) {
            pa_post_camp_pay($m[1]);
        } elseif (preg_match('#^/camps/paid/([a-f0-9]{20})$#', $path, $m)) {
            pa_page_camp_paid($m[1]);
        } elseif (preg_match('#^/camps/done/([a-f0-9]{20})$#', $path, $m)) {
            pa_page_camp_done($m[1]);
        } elseif (preg_match('#^/pay/(\d{1,10})$#', $path, $m) && $post) {
            pa_post_pay((int) $m[1]);
        } elseif (preg_match('#^/pay/done/([a-f0-9]{20})$#', $path, $m)) {
            pa_page_pay_done($m[1]);
        } elseif ($path === '/welcome') {
            pa_page_tour();
        } elseif ($path === '/help') {
            pa_page_help();
        } elseif ($path === '/logout' && $post) {
            pa_post_logout();
        } else {
            pa_not_found();
        }
    } catch (Throwable $ex) {
        error_log((string) $ex);
        http_response_code(500);
        echo 'Sorry, something went wrong. Please try again in a minute.';
    }
}
