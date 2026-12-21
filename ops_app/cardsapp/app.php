<?php
declare(strict_types=1);

/*
 * Catalan Dream Team: the parents' cards app at https://www.catalansoccer.com/cards (14 Nov 2026).
 *
 * Runs on the main website's PHP (7.4), so everything in cardsapp/ must stay PHP 7.4-compatible
 * (no match, no nullsafe ?->, no str_starts_with, no mixed/never types, catch blocks need a variable).
 * Shares the Ops database: families, children and the dt_* tables (Ops migrations 039 and 040).
 * Card designs, print batches and codes are managed in Ops (controllers/dtcards.php).
 *
 * Parents log in with a code or link sent to an email Ops already holds for them (no passwords);
 * the phone then stays signed in. They claim the cards their children get at class (QR on the back
 * opens /cards/c/<code>, or the code is typed), and see each child's collection and team rating.
 * Coins (14 Nov 2026, cardsapp/coins.php): each child earns coins at classes and camps and spends them on packs at /kid/<id>/shop.
 * Player versions, Player of the Week bonus cards and rewards (18 Nov 2026, cardsapp/dream.php): the rating counts each
 * player once at their best version; /kid/<id>/potw opens a Player of the Week card; badges and prizes show on the team page.
 * Upgrades and Prestige (18 Nov 2026, migration 047): /kid/<id>/upgrade/<design> trades 3 swaps of a card for the player's
 * next version up; /kid/<id>/prestige archives a full eleven at the end of a term for the next prestige level and bonus coins.
 * Coins and Player of the Week cards wait until they're switched on in Ops; every child starts with starter coins.
 * First-time tour and tips (22 Nov 2026, migration 048): the first time a family opens the app, a short tour points at the
 * real buttons (views/_tour.php, assets/tour.js); upgrades and Prestige get a one-off tip the first time they matter.
 * POST /tips remembers each one per family (dt_tips). /?tour=1 replays the tour (linked from How it works).
 * Printed cards and Ballon d'Or (1 Dec 2026, migration 055): a printed card is one design per player (dt_codes.player_id)
 * and the version is rolled when it's claimed (dtd_scan_roll in dream.php). Ballon d'Or cards only come from Legend packs.
 * Coaches' Dream Teams (4 Dec 2026, cardsapp/coach.php): a coach opens /coach from the coach area in Ops (a one-time link,
 * /coach/l/<token>), gets today's coins (1,600, gone at midnight) for shop packs and has their own team to show the kids.
 * Tabs and daily challenges (7 Dec 2026, cardsapp/games.php, migration 059): each child's pages have a tab bar along the bottom
 * (Team /kid/<id>, Players /kid/<id>/players, Packs /kid/<id>/shop, Challenges /kid/<id>/challenges). Challenges holds the daily
 * reward (with a streak), the penalty shootout, the daily prediction, the stat quiz and the matches against the coaches.
 * The Catalan Champions Cup (17 Dec 2026, cardsapp/cup.php, migration 061): a child with a full starting eleven enters at
 * /kid/<id>/cup and takes their team through a group of four and the knockouts, one game a day, against teams made from
 * real cards; /kid/<id>/cup/next is the team sheet before each game and /kid/<id>/cup/game/<id> plays it out.
 */

const CA_BASE = '/cards';
const CA_SITE = 'https://www.catalansoccer.com';
const CA_DEVICE_COOKIE = 'cs_cards_dev';
const CA_DEVICE_DAYS = 180;
const CA_COACH_COOKIE = 'cs_cards_coach'; // a coach's phone (4 Dec 2026), separate from any family login on it
const CA_CODE_MINUTES = 20;
const CA_ALPHABET = 'ABCDEFGHJKMNPQRTUVWXY346789'; // same as Ops (dtcards.php)
const CA_RARITIES = ['common' => 'Common', 'rare' => 'Rare', 'elite' => 'Elite', 'legend' => 'Legend', 'potw' => 'Player of the Week', 'ballon' => 'Ballon d’Or'];
const CA_ERAS = ['current' => 'Current', 'icon' => 'Icon', 'legend' => 'Legend'];
const CA_STATS = ['pace' => 'PAC', 'shooting' => 'SHO', 'passing' => 'PAS', 'dribbling' => 'DRI', 'defending' => 'DEF', 'physical' => 'PHY'];
// Goalkeepers use the same six columns for their own stats (24 Nov 2026): diving, handling, kicking, reflexes, speed, positioning
const CA_STATS_GK = ['pace' => 'DIV', 'shooting' => 'HAN', 'passing' => 'KIC', 'dribbling' => 'REF', 'defending' => 'SPD', 'physical' => 'POS'];

/** The six stat labels for a card: goalkeepers get their own. */
/** The name on a small pitch card (24 Nov 2026): short names as they are, otherwise the surname (Kylian Mbappé: Mbappé). */
function ca_short_name(string $name): string
{
    $name = trim($name);
    if (function_exists('mb_strlen') ? mb_strlen($name) <= 9 : strlen($name) <= 9) {
        return $name;
    }
    $w = preg_split('/\s+/', $name);
    $last = (string) end($w);
    return in_array(strtolower(rtrim($last, '.')), ['jr', 'jnr', 'sr', 'snr'], true) && count($w) > 1 ? (string) $w[0] : $last;
}

/** "a Rare pack", "an Elite pack" (4 Dec 2026). */
function ca_a(string $name): string
{
    return (preg_match('/^[AEIOU]/i', $name) ? 'an ' : 'a ') . $name;
}

function ca_stat_labels(array $d): array
{
    return (string) ($d['position'] ?? '') === 'GK' ? CA_STATS_GK : CA_STATS;
}
const CA_RANK = ['common' => 1, 'rare' => 2, 'elite' => 3, 'legend' => 4, 'potw' => 5, 'ballon' => 6]; // packs reveal the rarest card last
const CA_PACK_RARITIES = ['common', 'rare', 'elite', 'legend', 'ballon']; // 'ballon' only ever comes from the lucky card in a Legend pack

define('CA_APP', __DIR__);
define('CA_OPS', dirname(__DIR__));

require_once CA_APP . '/coins.php'; // coins and the shop (14 Nov 2026), shared with Ops
require_once CA_APP . '/dream.php'; // versions, rating, Player of the Week cards, rewards (18 Nov 2026), shared with Ops
require_once CA_APP . '/coach.php'; // coaches' own Dream Teams (4 Dec 2026), shared with Ops
require_once CA_APP . '/match.php'; // matches against the coaches' teams (5 Dec 2026), shared with Ops
require_once CA_APP . '/games.php'; // daily challenges: reward, penalties, prediction, quiz (7 Dec 2026), shared with Ops
require_once CA_APP . '/cup.php'; // the Catalan Champions Cup (17 Dec 2026), shared with Ops

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', CA_OPS . '/storage/cardsapp_error.log');
date_default_timezone_set('Europe/London');

/* ---------- small helpers ---------- */

function e($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ca_starts(string $s, string $prefix): bool
{
    return strncmp($s, $prefix, strlen($prefix)) === 0;
}

function ca_cut(string $s, int $n): string
{
    return function_exists('mb_substr') ? mb_substr($s, 0, $n) : substr($s, 0, $n);
}

function ca_url(string $path = '/'): string
{
    return CA_BASE . $path;
}

function ca_redirect(string $path): void
{
    header('Location: ' . ca_url($path), true, 303);
    exit;
}

function ca_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function ca_config(): array
{
    static $c = null;
    if ($c === null) {
        $c = require CA_OPS . '/config.php';
    }
    return $c;
}

/* ---------- database ---------- */

function ca_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = ca_config()['db'];
        $pdo = new PDO(sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $c['host'], $c['name']), $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function ca_q(string $sql, array $p = []): PDOStatement
{
    $st = ca_db()->prepare($sql);
    $st->execute($p);
    return $st;
}

function ca_all(string $sql, array $p = []): array
{
    return ca_q($sql, $p)->fetchAll();
}

function ca_one(string $sql, array $p = []): ?array
{
    $r = ca_q($sql, $p)->fetch();
    return $r === false ? null : $r;
}

function ca_val(string $sql, array $p = [])
{
    $r = ca_q($sql, $p)->fetchColumn();
    return $r === false ? null : $r;
}

function ca_setting(string $k, string $default = ''): string
{
    $v = ca_val('SELECT v FROM settings WHERE k = ?', [$k]);
    return $v === null || $v === '' ? $default : (string) $v;
}

/* ---------- session, CSRF, flash ---------- */

function ca_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('cs_cards');
    session_set_cookie_params(['lifetime' => 0, 'path' => CA_BASE . '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function ca_csrf(): string
{
    ca_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function ca_csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(ca_csrf()) . '">';
}

function ca_check_csrf(): void
{
    $sent = (string) ($_POST['_csrf'] ?? '');
    if ($sent === '' || !hash_equals(ca_csrf(), $sent)) {
        http_response_code(400);
        ca_render('message', ['title' => 'Please try again', 'heading' => 'That page had gone out of date', 'text' => 'Please go back and try again.']);
        exit;
    }
}

function ca_flash(?string $msg = null, string $type = 'ok'): ?array
{
    // Reading a flash never starts a session: a request without the cookie (an image, a second tab)
    // would otherwise start a new, empty one and replace the visitor's session cookie.
    if ($msg === null && session_status() !== PHP_SESSION_ACTIVE && !isset($_COOKIE['cs_cards'])) {
        return null;
    }
    ca_session();
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function ca_render(string $view, array $data = []): void
{
    extract($data, EXTR_SKIP);
    $family = ca_family();
    $coach = ca_coach();
    if ($family || $coach) {
        ca_csrf();   // start the session before any output: the footer's log-out form needs it (7 Dec 2026)
    }
    ob_start();
    require CA_APP . '/views/' . $view . '.php';
    $content = ob_get_clean();
    require CA_APP . '/views/layout.php';
}

/* ---------- rate limiting (dt_attempts) ---------- */

function ca_attempt(string $kind, ?int $familyId, bool $ok): void
{
    ca_q('INSERT INTO dt_attempts (kind, ip, family_id, ok) VALUES (?, ?, ?, ?)', [$kind, ca_ip(), $familyId, $ok ? 1 : 0]);
    if (random_int(1, 200) === 1) {
        ca_q('DELETE FROM dt_attempts WHERE created_at < NOW() - INTERVAL 14 DAY');
    }
}

/** How many attempts of this kind from this IP (and optionally this family) in the last $minutes. */
function ca_attempts(string $kind, int $minutes, bool $failedOnly = false, ?int $familyId = null): int
{
    $sql = 'SELECT COUNT(*) FROM dt_attempts WHERE kind = ? AND created_at > NOW() - INTERVAL ? MINUTE AND ';
    $p = [$kind, $minutes];
    if ($familyId !== null) {
        $sql .= '(ip = ? OR family_id = ?)';
        array_push($p, ca_ip(), $familyId);
    } else {
        $sql .= 'ip = ?';
        $p[] = ca_ip();
    }
    if ($failedOnly) {
        $sql .= ' AND ok = 0';
    }
    return (int) ca_val($sql, $p);
}

/* ---------- signed-in family (long-lived device cookie) ---------- */

function ca_family(): ?array
{
    static $done = false, $fam = null;
    if ($done) {
        return $fam;
    }
    $done = true;
    // 25 Nov 2026: the device cookie is site-wide (path /) so the parent account at /account shares the login.
    // A phone can still send its older /cards-only cookie as well, so every token the browser sent is tried.
    foreach (ca_device_tokens() as $tok) {
        $row = ca_one(
            'SELECT d.id AS device_id, d.last_seen_at, d.created_at, f.id, f.name
             FROM dt_devices d JOIN families f ON f.id = d.family_id
             WHERE d.token_hash = ? AND d.revoked_at IS NULL AND d.created_at > NOW() - INTERVAL ' . CA_DEVICE_DAYS . ' DAY',
            [hash('sha256', $tok)]
        );
        if ($row) {
            if (!$row['last_seen_at'] || strtotime((string) $row['last_seen_at']) < time() - 3600) {
                ca_q('UPDATE dt_devices SET last_seen_at = NOW() WHERE id = ?', [$row['device_id']]);
                // Copy this login to the whole site (same token, same expiry), so /account sees it too
                if (!headers_sent()) {
                    setcookie(CA_DEVICE_COOKIE, $tok, [
                        'expires' => strtotime((string) $row['created_at']) + 86400 * CA_DEVICE_DAYS, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
                    ]);
                }
            }
            $fam = $row;
            break;
        }
    }
    return $fam;
}

/** Every cs_cards_dev token the browser sent: the site-wide one and an older /cards-only one can both arrive (25 Nov 2026). */
function ca_device_tokens(): array
{
    $out = [];
    foreach (explode(';', (string) ($_SERVER['HTTP_COOKIE'] ?? '')) as $part) {
        $kv = explode('=', trim($part), 2);
        if (count($kv) === 2 && $kv[0] === CA_DEVICE_COOKIE && preg_match('/^[a-f0-9]{64}$/', $kv[1])) {
            $out[] = $kv[1];
        }
    }
    if (!$out && isset($_COOKIE[CA_DEVICE_COOKIE]) && is_string($_COOKIE[CA_DEVICE_COOKIE]) && preg_match('/^[a-f0-9]{64}$/', $_COOKIE[CA_DEVICE_COOKIE])) {
        $out[] = $_COOKIE[CA_DEVICE_COOKIE];
    }
    return array_values(array_unique($out));
}

function ca_require_family(): array
{
    $f = ca_family();
    if (!$f) {
        ca_redirect('/login');
    }
    return $f;
}

function ca_sign_in(int $familyId): void
{
    $tok = bin2hex(random_bytes(32));
    ca_q(
        'INSERT INTO dt_devices (family_id, token_hash, label, last_seen_at) VALUES (?, ?, ?, NOW())',
        [$familyId, hash('sha256', $tok), ca_cut((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 120)]
    );
    setcookie(CA_DEVICE_COOKIE, $tok, [
        'expires' => time() + 86400 * CA_DEVICE_DAYS, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
    ]);
    ca_session();
    session_regenerate_id(true);
    unset($_SESSION['login_email']);
}

/** Where to go after signing in: a card waiting to be claimed, or the home page. */
function ca_after_sign_in(): void
{
    ca_session();
    $pending = (string) ($_SESSION['pending_code'] ?? '');
    unset($_SESSION['pending_code']);
    ca_redirect($pending !== '' ? '/c/' . rawurlencode($pending) : '/');
}

/** The children on this family's Ops record, by first name. */
function ca_children(int $familyId): array
{
    return ca_all('SELECT id, first_name FROM children WHERE family_id = ? ORDER BY first_name, id', [$familyId]);
}

function ca_child_or_404(array $family, int $childId): array
{
    $c = ca_one('SELECT id, first_name FROM children WHERE id = ? AND family_id = ?', [$childId, (int) $family['id']]);
    if (!$c) {
        ca_not_found();
    }
    return $c;
}

function ca_not_found(): void
{
    http_response_code(404);
    ca_render('message', ['title' => 'Not found', 'heading' => 'We couldn’t find that page', 'text' => '']);
    exit;
}

/* ---------- cards ---------- */

/**
 * Tidy a typed code. Printed cards (from 3 Dec 2026) have short codes: "k7p 4qm", "K7P4QM" and "K7P-4QM" all become K7P-4QM.
 * Older and coin-shop codes are longer: "dt 7k4p q9xm", "7K4PQ9XM" and "DT-7K4P-Q9XM" all become DT-7K4P-Q9XM.
 */
function ca_norm(string $code): string
{
    $c = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    if (strlen($c) === 6) {
        return substr($c, 0, 3) . '-' . substr($c, 3, 3);
    }
    if (strlen($c) === 8) {
        $c = 'DT' . $c;
    }
    if (strlen($c) === 10 && ca_starts($c, 'DT')) {
        return 'DT-' . substr($c, 2, 4) . '-' . substr($c, 6, 4);
    }
    return substr($c, 0, 20);
}

/**
 * Whether printed cards carry a QR code: not with the typed-code rear (Ops print layout C, Matt's choice 3 Dec 2026),
 * where the code is printed in a white box and families type it in. Used for the "how to add a card" wording.
 */
function ca_qr_printed(): bool
{
    return dtd_setting(ca_db(), 'dt_print_layout', 'A') !== 'C';
}

function ca_valid_code(string $code): bool
{
    $a = '[' . CA_ALPHABET . ']';
    return (bool) preg_match('/^(' . $a . '{3}-' . $a . '{3}|DT-' . $a . '{4}-' . $a . '{4})$/', $code);
}

/**
 * Players on printed cards (5 Dec 2026): ids of players with printed codes (print batches by player, dt_codes.player_id) that
 * aren't cancelled. Everyone else only comes from packs, so the collection tags them "Packs only". Null when nothing has been
 * printed by player yet, so no one is tagged.
 */
function ca_printed_players(): ?array
{
    static $set = false;
    if ($set === false) {
        $ids = array_column(ca_all("SELECT DISTINCT player_id FROM dt_codes WHERE player_id IS NOT NULL AND status <> 'void'"), 'player_id');
        $set = $ids ? array_fill_keys(array_map('intval', $ids), true) : null;
    }
    return $set;
}

/** One row per card (version) the child has, with how many copies (cardsapp/dream.php). */
function ca_owned(int $childId): array
{
    return dtd_owned(ca_db(), $childId);
}

/**
 * Team rating: average Overall of the starting eleven in the child's formation (an empty spot counts as 0), once a child
 * has at least the minimum (5) different players. Also gives count (players), cards (collectable cards), best (the eleven)
 * and lineup (every spot, for the pitch on the team page). See dtd_rating.
 */
function ca_rating(array $owned, int $childId): array
{
    return dtd_rating($owned, dtd_min_cards(ca_db()), dtd_formation(ca_db(), $childId));
}

/** Unlock any rewards the child has just reached; returns them so the page can celebrate. */
function ca_new_rewards(int $childId, array $rating): array
{
    return dtd_check_rewards(ca_db(), $childId, $rating);
}

/* ---------- coins ---------- */

function ca_coin_settings(): array
{
    static $s = null;
    if ($s === null) {
        $s = dtcoin_settings(ca_db());
    }
    return $s;
}

/** One child's coins: balance, totals and entries (cardsapp/coins.php). */
function ca_coins(int $childId): array
{
    return dtcoin_account(ca_db(), $childId, ca_coin_settings());
}

function ca_n(int $n): string
{
    return number_format($n);
}

function ca_random_code(): string
{
    $c = 'DT-';
    for ($i = 0; $i < 8; $i++) {
        if ($i === 4) {
            $c .= '-';
        }
        $c .= CA_ALPHABET[random_int(0, strlen(CA_ALPHABET) - 1)];
    }
    return $c;
}

function ca_image_url(array $d): ?string
{
    if (empty($d['image']) || empty($d['id'])) {
        return null;
    }
    return ca_url('/img/' . (int) $d['id'] . '?v=' . substr(md5((string) $d['image']), 0, 8));
}

/* ---------- email ---------- */

function ca_mail(string $to, string $subject, string $body): bool
{
    $from = ca_setting('dt_mail_from', 'inbox@catalansoccer.com');
    $headers = "From: Catalan Soccer <$from>\r\nReply-To: $from\r\nContent-Type: text/plain; charset=UTF-8\r\nMIME-Version: 1.0";
    $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers, '-f' . $from);
    if (!$ok) {
        error_log('cards app: login email to ' . $to . ' failed');
    }
    return $ok;
}

/* ---------- pages: signing in ---------- */

/** GET /login */
function ca_page_login(): void
{
    if (ca_family()) {
        ca_redirect('/');
    }
    ca_render('login', ['title' => 'Log in', 'error' => '', 'email' => '', 'pending' => false]);
}

/** POST /login: send a code and a link to the email, if Ops has a family with that email. */
function ca_post_login(): void
{
    ca_check_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $pending = !empty($_SESSION['pending_code']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        ca_render('login', ['title' => 'Log in', 'error' => 'Please enter your email address.', 'email' => $email, 'pending' => $pending]);
        return;
    }
    if (ca_attempts('login', 60) >= 10) {
        ca_render('login', ['title' => 'Log in', 'error' => 'Too many tries from here. Please wait an hour and try again.', 'email' => $email, 'pending' => $pending]);
        return;
    }
    // 11 Dec 2026: an email on more than one family signs in to the one with the newest real class, as in the parent account
    // (some January families shared an email with an older duplicate record that had no class)
    $fam = ca_one(
        "SELECT f.id, f.name FROM families f
         WHERE f.kind = 'parent' AND (LOWER(f.email) = ? OR LOWER(f.email2) = ?)
           AND EXISTS (SELECT 1 FROM children c WHERE c.family_id = f.id)
         ORDER BY (SELECT MAX(p.starts_on) FROM enrolments e JOIN children c ON c.id = e.child_id JOIN programmes p ON p.id = e.programme_id
                   WHERE c.family_id = f.id AND e.status = 'active' AND p.type = 'class' AND p.archived = 0
                     AND p.name REGEXP '^[[:space:]]*[A-Za-z]{1,3}[0-9]+[[:space:]]*[.]' AND p.name NOT REGEXP 'laps|new[[:space:]]*member') DESC,
                  (SELECT COUNT(*) FROM children c WHERE c.family_id = f.id) DESC, f.id DESC
         LIMIT 1",
        [$email, $email]
    );
    ca_attempt('login', $fam ? (int) $fam['id'] : null, (bool) $fam);
    $recent = (int) ca_val('SELECT COUNT(*) FROM dt_login_codes WHERE email = ? AND created_at > NOW() - INTERVAL 1 HOUR', [$email]);
    if ($fam && $recent < 5) {
        $code = sprintf('%06d', random_int(0, 999999));
        $link = bin2hex(random_bytes(24));
        ca_q(
            'INSERT INTO dt_login_codes (family_id, email, code_hash, link_hash, expires_at, ip) VALUES (?, ?, ?, ?, NOW() + INTERVAL ' . CA_CODE_MINUTES . ' MINUTE, ?)',
            [(int) $fam['id'], $email, hash('sha256', $code . '|' . $email), hash('sha256', $link), ca_ip()]
        );
        $first = trim(explode(' ', trim((string) $fam['name']))[0] ?? '');
        $body = 'Hi' . ($first !== '' ? ' ' . $first : '') . ",\n\n"
            . "Your code to log in to Catalan Dream Team is:\n\n"
            . "    $code\n\n"
            . "Or tap this link to log in on this phone:\n"
            . CA_SITE . ca_url('/l/' . $link) . "\n\n"
            . 'The code and link work for ' . CA_CODE_MINUTES . " minutes. If you didn't ask for this, you can ignore this email.\n\n"
            . "Catalan Soccer\n";
        ca_mail($email, 'Your Catalan Dream Team code: ' . $code, $body);
    }
    // Same answer whether or not the email is on our records, so nobody can test addresses
    $_SESSION['login_email'] = $email;
    ca_redirect('/code');
}

/** GET /code */
function ca_page_code(): void
{
    ca_session();
    $email = (string) ($_SESSION['login_email'] ?? '');
    if ($email === '') {
        ca_redirect('/login');
    }
    ca_render('code', ['title' => 'Enter your code', 'email' => $email, 'error' => '']);
}

/** POST /code */
function ca_post_code(): void
{
    ca_check_csrf();
    $email = (string) ($_SESSION['login_email'] ?? '');
    if ($email === '') {
        ca_redirect('/login');
    }
    $code = (string) preg_replace('/\D/', '', (string) ($_POST['code'] ?? ''));
    if (ca_attempts('code', 60, true) >= 15) {
        ca_render('code', ['title' => 'Enter your code', 'email' => $email, 'error' => 'Too many wrong codes. Please wait an hour and ask for a new one.']);
        return;
    }
    $row = ca_one('SELECT * FROM dt_login_codes WHERE email = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1', [$email]);
    if (!$row || (int) $row['tries'] >= 5 || strlen($code) !== 6 || !hash_equals((string) $row['code_hash'], hash('sha256', $code . '|' . $email))) {
        if ($row) {
            ca_q('UPDATE dt_login_codes SET tries = tries + 1 WHERE id = ?', [$row['id']]);
        }
        ca_attempt('code', $row ? (int) $row['family_id'] : null, false);
        ca_render('code', ['title' => 'Enter your code', 'email' => $email, 'error' => 'That code isn’t right, or it has run out. Check the latest email, or ask for a new code.']);
        return;
    }
    ca_q('UPDATE dt_login_codes SET used_at = NOW() WHERE id = ?', [$row['id']]);
    ca_attempt('code', (int) $row['family_id'], true);
    ca_sign_in((int) $row['family_id']);
    ca_after_sign_in();
}

/** GET /l/{token}: the emailed link. Asks for a tap first, because email scanners open links on their own. */
function ca_page_link(string $token): void
{
    $ok = preg_match('/^[a-f0-9]{48}$/', $token)
        && ca_one('SELECT id FROM dt_login_codes WHERE link_hash = ? AND used_at IS NULL AND expires_at > NOW()', [hash('sha256', $token)]);
    ca_render('link', ['title' => 'Log in', 'token' => $token, 'ok' => (bool) $ok]);
}

/** POST /l/{token} */
function ca_post_link(string $token): void
{
    ca_check_csrf();
    $row = preg_match('/^[a-f0-9]{48}$/', $token)
        ? ca_one('SELECT * FROM dt_login_codes WHERE link_hash = ? AND used_at IS NULL AND expires_at > NOW()', [hash('sha256', $token)])
        : null;
    if (!$row) {
        ca_render('link', ['title' => 'Log in', 'token' => $token, 'ok' => false]);
        return;
    }
    ca_q('UPDATE dt_login_codes SET used_at = NOW() WHERE id = ?', [$row['id']]);
    ca_sign_in((int) $row['family_id']);
    ca_after_sign_in();
}

/** POST /logout: sign this phone out. */
function ca_post_logout(): void
{
    ca_check_csrf();
    foreach (ca_device_tokens() as $tok) {
        ca_q('UPDATE dt_devices SET revoked_at = NOW() WHERE token_hash = ? AND revoked_at IS NULL', [hash('sha256', $tok)]);
    }
    // 25 Nov 2026: clear the site-wide cookie and any older /cards-only one
    foreach (['/', CA_BASE . '/'] as $cookiePath) {
        setcookie(CA_DEVICE_COOKIE, '', ['expires' => time() - 3600, 'path' => $cookiePath, 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    }
    ca_session();
    $_SESSION = [];
    session_regenerate_id(true);
    ca_redirect('/login');
}

/* ---------- first-time tour and one-off tips (22 Nov 2026) ---------- */

const CA_TIPS = ['tour', 'upgrade', 'prestige', 'homescreen', 'tabs']; // homescreen: the one-time "keep it on your home screen" banner (5 Dec 2026); tabs: the new tab bar (7 Dec 2026)

/** The tour and tips this family has already finished or skipped: [tip => true]. */
function ca_tips_seen(int $familyId): array
{
    static $cache = [];
    if (!isset($cache[$familyId])) {
        $cache[$familyId] = array_flip(array_map('strval', array_column(ca_all('SELECT tip FROM dt_tips WHERE family_id = ?', [$familyId]), 'tip')));
    }
    return $cache[$familyId];
}

/** POST /tips : the tour or a tip was finished or skipped (sent by tour.js), so it isn't shown to this family again. */
function ca_post_tip(): void
{
    ca_check_csrf();
    $family = ca_require_family();
    $tip = (string) ($_POST['tip'] ?? '');
    if (in_array($tip, CA_TIPS, true)) {
        ca_q('INSERT IGNORE INTO dt_tips (family_id, tip) VALUES (?, ?)', [(int) $family['id'], $tip]);
    }
    http_response_code(204);
    exit;
}

/** "Sam", "Sam and Ella", "Sam, Ella and Jo". */
function ca_names(array $kids): string
{
    $n = array_map(function ($k) {
        return (string) $k['first_name'];
    }, $kids);
    if (count($n) <= 1) {
        return (string) ($n[0] ?? '');
    }
    $last = array_pop($n);
    return implode(', ', $n) . ' and ' . $last;
}

/**
 * The first-time tour for the home page ('home') or a child's team page ('kid'), or null once this family has seen it
 * (unless $replay). Each step points at something on the page (target, a CSS selector; '' = a card in the middle).
 */
function ca_tour(array $family, string $page, array $kids, bool $replay = false): ?array
{
    if (!$replay && isset(ca_tips_seen((int) $family['id'])['tour'])) {
        return null;
    }
    $s = ca_coin_settings();
    $one = count($kids) === 1 ? (string) $kids[0]['first_name'] : '';
    $steps = [];
    $steps[] = ['splash' => true, 'kicker' => 'Welcome to the', 'title' => 'Catalan Dream Team',
        'text' => 'Every card ' . ($one !== '' ? $one : 'your child') . ' gets at class unlocks a player for their team, right here on your phone. Here’s how it works.'];
    $steps[] = ['target' => '.top-add', 'title' => 'Add a card',
        'text' => ca_qr_printed() ? 'Got a new card at class? Tap here, then scan the QR code on the back or type in its code.'
            : 'Got a new card at class? Tap here and type in the code from the white box on the back.'];
    if ($page === 'home') {
        $steps[] = ['target' => '.kid-tile', 'title' => $one !== '' ? $one . '’s Dream Team' : 'Your Dream Teams',
            'text' => $one !== '' ? 'Tap here to see ' . $one . '’s starting eleven, team rating and every card they’ve collected.'
                : 'Each child has their own team. Tap one to see their starting eleven, team rating and every card they’ve collected.'];
        $coinTarget = '.kid-coins';
    } else {
        $steps[] = ['target' => '.rating-wrap', 'title' => 'Team rating',
            'text' => 'Once ' . ($one !== '' ? $one : 'your child') . ' has ' . dtd_min_cards(ca_db()) . ' different players, this shows their team rating: the average of their starting eleven.'];
        $coinTarget = '.coin-chip';
    }
    $earn = !empty($s['on'])
        ? ' They earn ' . ca_n((int) $s['class']) . ' for every class, ' . ca_n((int) $s['potw']) . ' for Player of the Week and ' . ca_n((int) $s['camp_day']) . ' for every camp day.'
        : ' Soon they’ll earn more for coming to class and camp.';
    $steps[] = ['target' => $coinTarget, 'title' => 'Coins',
        'text' => ($one !== '' ? $one . ' starts' : 'Every child starts') . ' with ' . ca_n((int) $s['starter']) . ' coins' . ($one !== '' ? '' : ' of their own') . '.' . $earn];
    $steps[] = ['art' => 'pack', 'title' => 'The shop',
        'text' => 'Spend coins on packs of 3 cards: tap Packs at the bottom of ' . ($one !== '' ? $one . '’s' : 'a') . ' team page. Coins can never be bought with money.'];
    if (ca_games_any()) {
        $steps[] = ['target' => $page === 'kid' ? '.tab-challenges' : '', 'title' => 'Challenges',
            'text' => 'New challenges every day for more coins: ' . ca_games_list() . '. Tap Challenges at the bottom of ' . ($one !== '' ? $one . '’s' : 'a') . ' team page.'];
    }
    $ladder = dtd_ladder(ca_db());
    if ($ladder['steps']) {
        $ratings = array_map(function ($st) {
            return (string) $st['rating'];
        }, $ladder['steps']);
        $last = array_pop($ratings);
        $text = 'Reach a team rating of ' . ($ratings ? implode(', ', $ratings) . ' and ' : '') . $last . ' to win badges';
        foreach ($ladder['steps'] as $st) {
            if ($st['prize'] !== '') {
                $text .= ', and ' . lcfirst($st['prize']) . ' at ' . (int) $st['rating'];
                break;
            }
        }
        $steps[] = ['art' => 'badges', 'title' => 'Badges and prizes', 'text' => $text . '.', 'ratings' => array_column($ladder['steps'], 'rating')];
    }
    $steps[] = ['final' => $page === 'home', 'title' => 'You’re ready!',
        'text' => ($page === 'home' ? 'Scan your first card to start building. ' : '') . 'You can watch this again any time from How it works, at the bottom of the page.'];
    return ['mode' => 'tour', 'tip' => 'tour', 'steps' => $steps];
}

/** One-off tips that haven't been seen yet: each ['tip', 'target', 'title', 'text']. Null if there are none to show. */
function ca_tips(array $family, array $tips): ?array
{
    $seen = ca_tips_seen((int) $family['id']);
    $steps = array_values(array_filter($tips, function ($t) use ($seen) {
        return !isset($seen[$t['tip']]);
    }));
    return $steps ? ['mode' => 'tips', 'tip' => '', 'steps' => $steps] : null;
}

/* ---------- pages: cards ---------- */

/** GET / : the family's children and their collections. */
function ca_page_home(): void
{
    $family = ca_family();
    if (!$family) {
        ca_render('welcome', ['title' => 'Catalan Dream Team']);
        return;
    }
    $kids = [];
    $potwLive = dtd_potw_live(ca_db()) > 0;
    foreach (ca_children((int) $family['id']) as $c) {
        $c['rating'] = ca_rating(ca_owned((int) $c['id']), (int) $c['id']);
        $c['coins'] = ca_coins((int) $c['id'])['balance'];
        $c['potw'] = $potwLive ? count(dtd_potw_pending(ca_db(), (int) $c['id'])) : 0;
        $c['prestige'] = dtd_prestige_level(ca_db(), (int) $c['id']);
        $c['todo'] = ca_tabs((int) $c['id'], 'team', $c['rating'])['todo'];   // challenges left today (7 Dec 2026)
        $kids[] = $c;
    }
    $total = dtd_collectable(ca_db());
    $tour = ca_tour($family, 'home', $kids, isset($_GET['tour']));
    // The home screen banner waits until the tour has been seen, and shows until it's dismissed (a2hs.js hides it in the installed app)
    $seen = ca_tips_seen((int) $family['id']);
    $a2hs = !$tour && isset($seen['tour']) && !isset($seen['homescreen']);
    ca_render('home', ['title' => 'Catalan Dream Team', 'kids' => $kids, 'total' => $total, 'tour' => $tour, 'a2hs' => $a2hs]);
}

/** GET /add : type a code. */
function ca_page_add(): void
{
    ca_require_family();
    ca_render('add', ['title' => 'Add a card', 'error' => '', 'raw' => '']);
}

/** POST /add */
function ca_post_add(): void
{
    ca_check_csrf();
    ca_require_family();
    $raw = trim((string) ($_POST['code'] ?? ''));
    $code = ca_norm($raw);
    if (!ca_valid_code($code)) {
        ca_render('add', ['title' => 'Add a card', 'error' => 'Card codes are 6 letters and numbers, like K7P-4QM. Check the back of the card and try again.', 'raw' => $raw]);
        return;
    }
    ca_session();
    $_SESSION['typed'] = $code;
    ca_redirect('/c/' . rawurlencode($code));
}

/** What's wrong with a code for this family, or null when it can be claimed. Also returns the row. */
function ca_code_check(string $code, array $family): array
{
    if (!ca_valid_code($code)) {
        return [null, 'bad'];
    }
    $row = ca_one(
        'SELECT c.id, c.status, c.claimed_child_id, c.pack, c.player_id, c.potw, c.design_id, b.series AS batch_series, d.status AS design_status,
                ch.family_id AS claimed_family, ch.first_name AS claimed_name
         FROM dt_codes c JOIN dt_batches b ON b.id = c.batch_id
         LEFT JOIN dt_designs d ON d.id = c.design_id
         LEFT JOIN children ch ON ch.id = c.claimed_child_id
         WHERE c.code = ?',
        [$code]
    );
    if (!$row || $row['status'] === 'void') {
        return [$row, 'bad'];
    }
    if ($row['status'] === 'claimed') {
        return [$row, (int) $row['claimed_family'] === (int) $family['id'] ? 'yours' : 'taken'];
    }
    if ($row['pack'] !== null) {
        // A pack can be opened once there's a Live card of every rarity it holds
        return [$row, ca_pack_pick(0, ca_pack_list($row['pack']), (string) $row['batch_series']) === null ? 'notyet' : null];
    }
    if ($row['player_id'] !== null && $row['design_id'] === null) {
        // A printed player card: it can be added once the player has a Live card (the version is picked then)
        return [$row, dtd_scan_versions(ca_db(), (int) $row['player_id']) ? null : 'notyet'];
    }
    if ($row['design_status'] === null || $row['design_status'] === 'draft') {
        return [$row, 'notyet'];
    }
    return [$row, null];
}

/** A pack's contents as rarities, from dt_codes.pack (e.g. 'common,rare,legend'). */
function ca_pack_list(?string $pack): array
{
    $out = [];
    foreach (explode(',', (string) $pack) as $r) {
        if (in_array($r, CA_PACK_RARITIES, true)) {
            $out[] = $r;
        }
    }
    return $out;
}

/**
 * Pick the cards for a pack: one Live card per rarity, from the batch's series ('' = any).
 * Prefers players the child hasn't got yet and doesn't repeat a player within the pack unless it has to.
 * Returns design ids in pack order, or null if a rarity has no Live cards (the pack can't be opened yet).
 */
function ca_pack_pick(int $childId, array $slots, string $series): ?array
{
    if (!$slots) {
        return null;
    }
    $picked = [];
    foreach ($slots as $r) {
        $where = "d.status = 'live' AND d.rarity = ?" . ($series !== '' ? ' AND d.series = ?' : '');
        $p = $series !== '' ? [$r, $series] : [$r];
        $not = $picked ? ' AND d.id NOT IN (' . implode(',', array_map('intval', $picked)) . ')' : '';
        $order = " ORDER BY (SELECT COUNT(*) FROM dt_collection k WHERE k.child_id = ? AND k.design_id = d.id AND k.state = 'team') > 0, RAND() LIMIT 1";
        $id = ca_val('SELECT d.id FROM dt_designs d WHERE ' . $where . $not . $order, array_merge($p, [$childId]));
        if (!$id && $not !== '') {
            $id = ca_val('SELECT d.id FROM dt_designs d WHERE ' . $where . $order, array_merge($p, [$childId]));
        }
        if (!$id) {
            return null;
        }
        $picked[] = (int) $id;
    }
    return $picked;
}

/** GET /c/{code} : where a printed QR code lands. */
function ca_page_card_code(string $raw): void
{
    $code = ca_norm(rawurldecode($raw));
    $family = ca_family();
    if (!$family) {
        ca_session();
        if (ca_valid_code($code)) {
            $_SESSION['pending_code'] = $code;
        }
        ca_render('login', ['title' => 'Add your card', 'error' => '', 'email' => '', 'pending' => true]);
        return;
    }
    $fid = (int) $family['id'];
    // Wrong codes: 15 an hour and 30 a day per family or phone (printed codes are short, so they mustn't be guessable)
    if (ca_attempts('claim', 60, true, $fid) >= 15 || ca_attempts('claim', 1440, true, $fid) >= 30) {
        ca_render('message', ['title' => 'Please wait', 'heading' => 'Too many tries', 'text' => 'Lots of card codes didn’t work just now. Please wait an hour and try again.']);
        return;
    }
    list($row, $problem) = ca_code_check($code, $family);
    if ($problem !== null) {
        if ($problem === 'bad') {
            ca_attempt('claim', $fid, false);
        }
        ca_render('claim_problem', ['title' => 'Add a card', 'problem' => $problem, 'code' => $code, 'row' => $row]);
        return;
    }
    $kids = ca_children($fid);
    if (!$kids) {
        ca_render('message', ['title' => 'Add a card', 'heading' => 'No players on your account', 'text' => 'We can’t find any children on your account. Please contact us and we’ll sort it out.']);
        return;
    }
    ca_session();
    $source = (($_SESSION['typed'] ?? '') === $code) ? 'typed' : 'scan';
    $isPack = $row['pack'] !== null;
    // A printed player card that hasn't been rolled yet: the versions it could give (a Player of the Week card: never Base)
    $could = [];
    $potwCard = !$isPack && $row['player_id'] !== null && (int) $row['potw'] === 1;
    if (!$isPack && $row['player_id'] !== null && $row['design_id'] === null) {
        foreach (dtd_scan_table(ca_db(), (int) $row['player_id'], $potwCard)[0] as $v) {
            $could[] = (string) ($v['version'] ?: (CA_RARITIES[$v['rarity']] ?? ''));
        }
    }
    ca_render('claim', ['title' => $isPack ? 'Open a pack' : 'Add a card', 'code' => $code, 'kids' => $kids, 'source' => $source, 'isPack' => $isPack, 'could' => $could, 'potwCard' => $potwCard]);
}

/** POST /claim : put the card in a child's collection. The code works once. */
function ca_post_claim(): void
{
    ca_check_csrf();
    $family = ca_require_family();
    $fid = (int) $family['id'];
    $code = ca_norm((string) ($_POST['code'] ?? ''));
    $child = ca_child_or_404($family, (int) ($_POST['child_id'] ?? 0));
    $source = ($_POST['source'] ?? '') === 'typed' ? 'typed' : 'scan';

    $pdo = ca_db();
    $pdo->beginTransaction();
    try {
        $row = ca_one(
            'SELECT c.id, c.status, c.design_id, c.player_id, c.potw, c.pack, b.series AS batch_series, d.status AS design_status
             FROM dt_codes c JOIN dt_batches b ON b.id = c.batch_id LEFT JOIN dt_designs d ON d.id = c.design_id
             WHERE c.code = ? FOR UPDATE',
            [$code]
        );
        if ($row && $row['status'] === 'unclaimed' && $row['player_id'] !== null && $row['design_id'] === null) {
            // A printed player card: roll which version it gives, and keep it on the code (taken back and added again, it gives the same).
            // A printed Player of the Week card (potw) is a guaranteed Prime or Legend.
            $rolled = dtd_scan_roll($pdo, (int) $row['player_id'], null, (int) $row['potw'] === 1);
            if ($rolled !== null) {
                ca_q('UPDATE dt_codes SET design_id = ? WHERE id = ?', [(int) $rolled['id'], $row['id']]);
                $row['design_id'] = (int) $rolled['id'];
                $row['design_status'] = (string) $rolled['status'];
            }
        }
        $isPack = $row && $row['pack'] !== null;
        $picks = $isPack ? ca_pack_pick((int) $child['id'], ca_pack_list($row['pack']), (string) $row['batch_series']) : null;
        if (!$row || $row['status'] !== 'unclaimed' || ($isPack ? $picks === null : ($row['design_status'] === null || $row['design_status'] === 'draft'))) {
            $pdo->rollBack();
            ca_redirect('/c/' . rawurlencode($code)); // shows why
        }
        ca_q("UPDATE dt_codes SET status = 'claimed', claimed_child_id = ?, claimed_at = NOW() WHERE id = ? AND status = 'unclaimed'", [$child['id'], $row['id']]);
        if ($isPack) {
            foreach ($picks as $i => $designId) {
                ca_q('INSERT INTO dt_collection (child_id, design_id, code_id, pack_slot, source) VALUES (?, ?, ?, ?, ?)', [$child['id'], $designId, $row['id'], $i + 1, $source]);
            }
            $next = '/pack/' . (int) $row['id'];
        } else {
            ca_q('INSERT INTO dt_collection (child_id, design_id, code_id, source) VALUES (?, ?, ?, ?)', [$child['id'], $row['design_id'], $row['id'], $source]);
            $next = '/new/' . (int) $pdo->lastInsertId();
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
    ca_attempt('claim', $fid, true);
    ca_session();
    unset($_SESSION['typed']);
    ca_redirect($next);
}

/** GET /pack/{code id} : open the foil pack and reveal its cards, rarest last. */
function ca_page_pack(int $codeId): void
{
    $family = ca_require_family();
    $kid = ca_one(
        "SELECT c.id AS code_id, ch.id AS child_id, ch.first_name FROM dt_codes c JOIN children ch ON ch.id = c.claimed_child_id
         WHERE c.id = ? AND c.status = 'claimed' AND c.pack IS NOT NULL AND ch.family_id = ?",
        [$codeId, (int) $family['id']]
    );
    if (!$kid) {
        ca_not_found();
    }
    $cards = ca_all(
        'SELECT d.*, k.pack_slot, k.id AS coll_id,
            (SELECT COUNT(*) FROM dt_collection k2 WHERE k2.child_id = k.child_id AND k2.design_id = k.design_id AND k2.id <= k.id) AS nth
         FROM dt_collection k JOIN dt_designs d ON d.id = k.design_id
         WHERE k.code_id = ? AND k.child_id = ? ORDER BY k.pack_slot',
        [$codeId, (int) $kid['child_id']]
    );
    if (!$cards) {
        ca_not_found();
    }
    usort($cards, function ($a, $b) {
        $ra = CA_RANK[$a['rarity']] ?? 0;
        $rb = CA_RANK[$b['rarity']] ?? 0;
        return $ra === $rb ? ((int) $a['pack_slot'] <=> (int) $b['pack_slot']) : ($ra <=> $rb);
    });
    foreach ($cards as &$c) {
        $c['news'] = dtd_card_news(ca_db(), (int) $c['coll_id']);
    }
    unset($c);
    $rating = ca_rating(ca_owned((int) $kid['child_id']), (int) $kid['child_id']);
    $newRewards = ca_new_rewards((int) $kid['child_id'], $rating);
    // Bought in the coin shop: the pack is coloured for its type and the buttons lead back to the shop
    $shopPack = ca_val("SELECT pack FROM dt_coins WHERE code_id = ? AND kind = 'shop'", [$codeId]);
    $shopPack = isset(DTCOIN_PACKS[(string) $shopPack]) ? (string) $shopPack : null;
    ca_render('pack', ['title' => 'Pack opened!', 'cards' => $cards, 'kid' => $kid, 'rating' => $rating, 'shopPack' => $shopPack, 'newRewards' => $newRewards, 'bodyClass' => 'bg-menu']);
}

/** GET /kid/{id}/shop : spend coins on packs. */
function ca_page_shop(int $id): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $s = ca_coin_settings();
    $live = dtcoin_live_rarities(ca_db());
    $packs = [];
    foreach ($s['packs'] as $type => $p) {
        $p['type'] = $type;
        $p['ready'] = dtcoin_pack_ready($p, $live);
        $p['shown'] = dtcoin_shown_odds($p, $live);
        $packs[] = $p;
    }
    ca_session();
    if (empty($_SESSION['shop_tok'])) {
        $_SESSION['shop_tok'] = bin2hex(random_bytes(12));
    }
    ca_render('shop', [
        'title' => $kid['first_name'] . '’s coins', 'kid' => $kid, 'account' => ca_coins($id), 'packs' => $packs,
        'settings' => $s, 'tok' => (string) $_SESSION['shop_tok'], 'tabs' => ca_tabs($id, 'packs'), 'bodyClass' => 'bg-menu',
    ]);
}

/** GET /kid/{id}/shop/{pack} : "Are you sure?" before spending coins, so a stray tap doesn't open a pack. */
function ca_page_shop_confirm(int $id, string $type): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $s = ca_coin_settings();
    if (!isset($s['packs'][$type])) {
        ca_not_found();
    }
    $pack = $s['packs'][$type];
    $balance = ca_coins($id)['balance'];
    if (!$s['open'] || !dtcoin_pack_ready($pack, dtcoin_live_rarities(ca_db())) || $balance < $pack['price']) {
        ca_flash(!$s['open'] ? 'The shop is closed just now. Try again soon.' : ($balance < $pack['price'] ? 'Not enough coins for that pack yet.' : 'That pack isn’t ready yet. Try another one.'), 'bad');
        ca_redirect('/kid/' . $id . '/shop');
    }
    ca_session();
    if (empty($_SESSION['shop_tok'])) {
        $_SESSION['shop_tok'] = bin2hex(random_bytes(12));
    }
    ca_render('shop_confirm', [
        'title' => 'Open ' . ca_a($pack['name']) . '?', 'kid' => $kid, 'pack' => $pack, 'type' => $type, 'balance' => $balance,
        'tok' => (string) $_SESSION['shop_tok'], 'tabs' => ca_tabs($id, 'packs'), 'bodyClass' => 'bg-menu',
    ]);
}

/** POST /kid/{id}/shop : buy a pack with coins and open it. Only from the "Are you sure?" page; one pack per tap. */
function ca_post_shop(int $id): void
{
    ca_check_csrf();
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $type = (string) ($_POST['pack'] ?? '');
    $s = ca_coin_settings();
    if (($_POST['confirm'] ?? '') !== '1') {
        // Not from the "Are you sure?" page (e.g. an old copy of the shop page): ask first
        ca_redirect(isset($s['packs'][$type]) ? '/kid/' . $id . '/shop/' . $type : '/kid/' . $id . '/shop');
    }
    ca_session();
    $tok = (string) ($_POST['tok'] ?? '');
    if ($tok === '' || !hash_equals((string) ($_SESSION['shop_tok'] ?? ''), $tok)) {
        // A second tap on the same button: show the pack the first tap bought, if there is one
        $recent = ca_val(
            "SELECT code_id FROM dt_coins WHERE child_id = ? AND kind = 'shop' AND code_id IS NOT NULL AND created_at >= NOW() - INTERVAL 1 MINUTE ORDER BY id DESC LIMIT 1",
            [$id]
        );
        ca_redirect($recent ? '/pack/' . (int) $recent : '/kid/' . $id . '/shop');
    }
    if (!$s['open'] || !isset($s['packs'][$type]) || $s['batch'] <= 0) {
        ca_flash('The shop is closed just now. Try again soon.', 'bad');
        ca_redirect('/kid/' . $id . '/shop');
    }
    $pack = $s['packs'][$type];

    $pdo = ca_db();
    $pdo->beginTransaction();
    try {
        ca_q('SELECT id FROM children WHERE id = ? FOR UPDATE', [$id]); // one purchase at a time for this child
        $balance = dtcoin_account($pdo, $id, $s)['balance'];
        $slots = dtcoin_roll($pack, dtcoin_live_rarities($pdo));
        $picks = $slots !== null ? ca_pack_pick($id, $slots, '') : null;
        if ($balance < $pack['price'] || $picks === null) {
            $pdo->rollBack();
            ca_flash($picks === null ? 'That pack isn’t ready yet. Try another one.' : 'Not enough coins for that pack yet.', 'bad');
            ca_redirect('/kid/' . $id . '/shop');
        }
        $codeId = 0;
        for ($try = 0; $try < 6 && $codeId === 0; $try++) {
            $st = ca_q(
                "INSERT IGNORE INTO dt_codes (code, pack, batch_id, status, claimed_child_id, claimed_at) VALUES (?, ?, ?, 'claimed', ?, NOW())",
                [ca_random_code(), implode(',', $slots), $s['batch'], $id]
            );
            if ($st->rowCount() === 1) {
                $codeId = (int) $pdo->lastInsertId();
            }
        }
        if ($codeId === 0) {
            throw new RuntimeException('Could not make a code for a shop pack');
        }
        foreach ($picks as $i => $designId) {
            ca_q("INSERT INTO dt_collection (child_id, design_id, code_id, pack_slot, source) VALUES (?, ?, ?, ?, 'shop')", [$id, $designId, $codeId, $i + 1]);
        }
        ca_q("INSERT INTO dt_coins (child_id, coins, kind, pack, code_id) VALUES (?, ?, 'shop', ?, ?)", [$id, -$pack['price'], $type, $codeId]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
    unset($_SESSION['shop_tok']);
    ca_redirect('/pack/' . $codeId);
}

/** GET /new/{id} : the reveal after claiming. */
function ca_page_new(int $id): void
{
    $family = ca_require_family();
    $row = ca_one(
        'SELECT k.id, k.child_id, k.design_id, k.source, ch.first_name, c.player_id AS code_player, c.potw AS code_potw
         FROM dt_collection k JOIN children ch ON ch.id = k.child_id LEFT JOIN dt_codes c ON c.id = k.code_id
         WHERE k.id = ? AND ch.family_id = ?',
        [$id, (int) $family['id']]
    );
    if (!$row) {
        ca_not_found();
    }
    $d = ca_one('SELECT * FROM dt_designs WHERE id = ?', [$row['design_id']]);
    $copies = (int) ca_val("SELECT COUNT(*) FROM dt_collection WHERE child_id = ? AND design_id = ? AND state = 'team'", [$row['child_id'], $row['design_id']]);
    $rating = ca_rating(ca_owned((int) $row['child_id']), (int) $row['child_id']);
    $news = dtd_card_news(ca_db(), (int) $row['id']);
    $potw = $row['source'] === 'potw';
    // An upgrade: which card's swaps were traded for it
    $from = $row['source'] === 'upgrade' ? ca_one(
        "SELECT d.* FROM dt_collection k JOIN dt_designs d ON d.id = k.design_id WHERE k.trade_id = ? ORDER BY k.id LIMIT 1",
        [(int) $row['id']]
    ) : null;
    $newRewards = ca_new_rewards((int) $row['child_id'], $rating);
    // A printed card: which version the scan gave, out of the player's versions and their chances (a printed Player of the
    // Week card: out of the versions above Base)
    $rolled = null;
    if ($row['code_player'] !== null) {
        $potwCard = (int) $row['code_potw'] === 1;
        list($versions, $chances) = dtd_scan_table(ca_db(), (int) $row['code_player'], $potwCard);
        if (count($versions) > 1 || ($potwCard && $versions)) {
            $rolled = ['names' => [], 'chance' => null, 'first' => false, 'potw' => $potwCard];
            foreach ($versions as $i => $v) {
                $rolled['names'][] = (string) ($v['version'] ?: (CA_RARITIES[$v['rarity']] ?? ''));
                if ((int) $v['id'] === (int) $d['id']) {
                    $rolled['chance'] = $chances[$i];
                    $rolled['first'] = $i === 0;
                }
            }
        }
    }
    ca_render('reveal', ['title' => $from ? 'Upgraded!' : 'New card!', 'd' => $d, 'kid' => $row, 'copies' => $copies, 'rating' => $rating, 'news' => $news, 'potw' => $potw,
        'upgradedFrom' => $from, 'swaps' => dtd_upgrade_swaps(ca_db()), 'newRewards' => $newRewards, 'rolled' => $rolled, 'bodyClass' => 'bg-walk']);
}

/** GET /kid/{id} : one child's Dream Team (the Team tab: rating, starting eleven, upgrades, Prestige, badges and rewards). */
function ca_page_kid(int $id): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $owned = ca_owned($id);
    $rating = ca_rating($owned, $id);
    $best = $rating['best'];
    $pdo = ca_db();
    $collectable = dtd_collectable($pdo);
    $coins = ca_coins($id)['balance'];
    ca_new_rewards($id, $rating);
    $rewards = dtd_rewards($pdo, $id);
    $ladder = dtd_ladder($pdo);
    $progress = dtd_series_progress($pdo, $id);
    $potw = dtd_potw_live($pdo) > 0 ? dtd_potw_pending($pdo, $id) : [];
    $prestige = dtd_prestige_status($pdo, $id, $rating);
    $before = dtd_rewards_before($pdo, $id, $prestige['level']);
    $upgrades = dtd_upgrades_ready($pdo, $owned);
    $pastTeams = dtd_past_teams($pdo, $id);
    // Just prestiged: celebrate once
    ca_session();
    $justPrestiged = (int) ($_SESSION['prestiged'][$id] ?? 0);
    unset($_SESSION['prestiged'][$id]);
    $tabs = ca_tabs($id, 'team', $rating);
    // The first-time tour, or else a one-off tip for the tab bar, upgrades or Prestige the first time they appear
    $tour = ca_tour($family, 'kid', [$kid]);
    if ($tour === null && $justPrestiged === 0) {
        $tips = [];
        $tips[] = ['tip' => 'tabs', 'target' => '.tabbar', 'kicker' => 'New!', 'title' => 'Everything has its own tab',
            'text' => 'Your team, all your players, the packs and the challenges now each have a tab here at the bottom.'
                . (ca_games_any($id) ? ' Check Challenges every day: ' . ca_games_list($id) . ' all win coins.' : '')];
        if ($upgrades) {
            $u = $upgrades[0];
            $tips[] = ['tip' => 'upgrade', 'target' => '.upgrades', 'kicker' => 'New!', 'title' => 'Upgrade a player',
                'text' => $kid['first_name'] . ' has ' . (int) $u['swaps'] . ' swaps of ' . $u['card']['name'] . '. Trade ' . dtd_upgrade_swaps($pdo) . ' of them for the next version up, and keep the card you have.'];
        }
        if ($prestige['open'] && !$prestige['done']) {
            $tips[] = ['tip' => 'prestige', 'target' => '.prestige-panel', 'kicker' => 'New!', 'title' => 'Prestige',
                'text' => 'The term has finished! With a full eleven, ' . $kid['first_name'] . ' can prestige: the cards go into Past teams, you get a purple badge and '
                    . ca_n((int) $prestige['coins']) . ' bonus coins, then start a new team for the new season.'];
        }
        $tour = ca_tips($family, $tips);
    }
    ca_render('kid', ['title' => $kid['first_name'] . '’s Dream Team', 'kid' => $kid, 'rating' => $rating, 'best' => $best,
        'collectable' => $collectable, 'coins' => $coins, 'rewards' => $rewards, 'ladder' => $ladder, 'progress' => $progress, 'potw' => $potw,
        'prestige' => $prestige, 'before' => $before, 'upgrades' => $upgrades, 'pastTeams' => $pastTeams, 'justPrestiged' => $justPrestiged, 'tour' => $tour,
        'tabs' => $tabs, 'bodyClass' => 'bg-menu']);
}

/**
 * Everything that can be collected, by series (plus any special cards this child already has), the Ballon d'Or row, and the
 * child's cards by design id: what the Players tab shows.
 */
function ca_collection_data(array $owned): array
{
    $byId = [];
    foreach ($owned as $o) {
        $byId[(int) $o['id']] = $o;
    }
    $all = ca_all("SELECT * FROM dt_designs WHERE status IN ('live', 'retired') AND rarity NOT IN ('potw', 'ballon') ORDER BY series, card_no");
    // Ballon d'Or cards get their own row: the Live ones (locked until opened in a Legend pack), plus any this child has
    $ballon = ca_all("SELECT * FROM dt_designs WHERE status IN ('live', 'retired') AND rarity = 'ballon' ORDER BY card_no");
    $seen = [];
    foreach (array_merge($all, $ballon) as $d) {
        $seen[(int) $d['id']] = true;
    }
    foreach ($owned as $o) {
        if (!isset($seen[(int) $o['id']])) {
            if ((string) $o['rarity'] === 'ballon') {
                $ballon[] = $o;
            } else {
                $all[] = $o;
            }
        }
    }
    $series = [];
    foreach ($all as $d) {
        $series[(string) $d['series']][] = $d;
    }
    return ['owned' => $byId, 'series' => $series, 'ballon' => $ballon];
}

/** GET /kid/{id}/players : the Players tab, every card to collect, player by player, with the Ballon d'Or row. */
function ca_page_players(int $id): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $owned = ca_owned($id);
    $rating = ca_rating($owned, $id);
    $c = ca_collection_data($owned);
    ca_render('players', ['title' => $kid['first_name'] . '’s players', 'kid' => $kid, 'owned' => $c['owned'], 'series' => $c['series'], 'ballon' => $c['ballon'],
        'ballonPct' => $c['ballon'] ? (int) (ca_coin_settings()['packs']['legend']['odds']['ballon'] ?? 0) : 0, 'rating' => $rating,
        'collectable' => dtd_collectable(ca_db()), 'printed' => ca_printed_players(), 'tabs' => ca_tabs($id, 'players', $rating), 'bodyClass' => 'bg-menu']);
}

/* ---------- the tab bar (7 Dec 2026) ---------- */

/**
 * The tab bar on a child's pages: which tab is open, and how many challenges are left today (the number on Challenges).
 * $rating saves working it out again where the page already has it (it's only needed for matches).
 */
function ca_tabs(int $id, string $on, ?array $rating = null): array
{
    $todo = 0;
    try {
        $pdo = ca_db();
        $s = ca_games($id);
        if (ca_games_any($id)) {
            dtg_settle_due($pdo, $s);
            $todo = dtg_today_status($pdo, $id, $s)['todo'];
        }
        $m = dtm_settings($pdo);
        if ($m['on'] && dtm_left_today($pdo, $id, $m) > 0) {
            $rating = $rating ?? ca_rating(ca_owned($id), $id);
            if ($rating['rating'] !== null && dtm_opponents($pdo, $id)) {
                $todo++;
            }
        }
        // A Champions Cup game ready to play today (17 Dec 2026)
        if (dtcup_on_for($pdo, dtcup_settings($pdo), $id) && dtcup_active($pdo, $id) !== null) {
            $rating = $rating ?? ca_rating(ca_owned($id), $id);
            if (dtcup_status($pdo, $id, $rating)['ready']) {
                $todo++;
            }
        }
    } catch (PDOException $e) {
        error_log('cards app: tab badge: ' . $e->getMessage());   // before migration 059: no badge
    }
    return ['kid' => $id, 'on' => $on, 'todo' => $todo];
}

/* ---------- daily challenges (7 Dec 2026, cardsapp/games.php) ---------- */

/** The games' settings; for a child, with every game on if they're a tester (dt_games_testers). */
function ca_games(?int $childId = null): array
{
    static $s = null, $testers = null;
    if ($s === null) {
        $s = dtg_settings(ca_db());
        $testers = dtg_testers(ca_db());
    }
    return $childId === null ? $s : dtg_for_child($s, $childId, $testers);
}

/** Is this a test child (Ops > Cards > Coins > Test children)? They get every game, and can play each one again as often as they like. */
function ca_tester(int $childId): bool
{
    static $testers = null;
    if ($testers === null) {
        $testers = dtg_testers(ca_db());
    }
    return in_array($childId, $testers, true);
}

/** Is any of the four daily games switched on (for everyone, or for this child)? */
function ca_games_any(?int $childId = null): bool
{
    foreach (ca_games($childId) as $g) {
        if (!empty($g['on'])) {
            return true;
        }
    }
    return false;
}

/** "a daily reward, penalties and a quiz": the games that are on, for the tour and tips. */
function ca_games_list(?int $childId = null): string
{
    $s = ca_games($childId);
    $names = [];
    foreach (['daily' => 'a daily reward', 'pens' => 'penalties', 'predict' => 'a match prediction', 'quiz' => 'a quiz'] as $g => $n) {
        if (!empty($s[$g]['on'])) {
            $names[] = $n;
        }
    }
    if (count($names) <= 1) {
        return (string) ($names[0] ?? '');
    }
    $last = array_pop($names);
    return implode(', ', $names) . ' and ' . $last;
}

/** Does this request want JSON back (the challenge scripts send Accept: application/json)? */
function ca_wants_json(): bool
{
    return strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
}

function ca_json(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** A game that's switched off: back to Challenges with a message (or a JSON error for the scripts). */
function ca_game_off(int $id): void
{
    if (ca_wants_json()) {
        ca_json(['ok' => false, 'error' => 'off', 'message' => 'That challenge is switched off just now. Try again soon.'], 409);
    }
    ca_flash('That challenge is switched off just now. Try again soon.', 'bad');
    ca_redirect('/kid/' . $id . '/challenges');
}

/** GET /kid/{id}/challenges : the Challenges tab. */
function ca_page_challenges(int $id): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $pdo = ca_db();
    $s = ca_games($id);
    $owned = ca_owned($id);
    $rating = ca_rating($owned, $id);
    $tabs = ca_tabs($id, 'challenges', $rating);       // also plays any prediction whose kick-off has passed
    $status = ['daily' => null, 'pens' => null, 'predict' => null, 'quiz' => null, 'todo' => 0];
    $streak = null;
    $last = null;
    try {
        if (ca_games_any($id)) {
            $status = dtg_today_status($pdo, $id, $s);
        }
        if ($status['daily'] !== null) {
            $streak = dtg_streak(dtg_daily_days($pdo, $id));
        }
        if ($status['predict'] !== null) {
            $f = $status['predict']['fixture'];
            $last = dtg_last_result($pdo, $id, $f ? (int) $f['id'] : 0);
            if ($last !== null && $last['day'] < date('Y-m-d', strtotime('-3 days'))) {
                $last = null;
            }
            if ($last !== null) {
                $last['mine'] = dtg_prediction($pdo, (int) $last['id'], $id);
            }
        }
    } catch (PDOException $e) {
        error_log('cards app: challenges: ' . $e->getMessage());
    }
    ca_render('challenges', [
        'title' => $kid['first_name'] . '’s challenges', 'kid' => $kid, 's' => $s, 'status' => $status, 'streak' => $streak, 'last' => $last,
        'coins' => ca_coins($id)['balance'], 'matchPanel' => ca_match_panel($id, $rating), 'cup' => ca_cup_panel($id, $rating), 'tabs' => $tabs, 'tester' => ca_tester($id),
        'bodyClass' => 'bg-menu',
    ]);
}

/** POST /kid/{id}/again : a test child plays a challenge again (game = daily, pens or quiz). Coins already won are kept. */
function ca_post_again(int $id): void
{
    ca_check_csrf();
    $family = ca_require_family();
    ca_child_or_404($family, $id);
    $game = (string) ($_POST['game'] ?? '');
    $back = ['daily' => '/kid/' . $id . '/challenges#daily', 'pens' => '/kid/' . $id . '/pens', 'quiz' => '/kid/' . $id . '/quiz'];
    if (!ca_tester($id) || !isset($back[$game])) {
        ca_redirect('/kid/' . $id . '/challenges');
    }
    dtg_again(ca_db(), $id, $game);
    ca_redirect($back[$game]);
}

/** POST /kid/{id}/daily : claim today's daily reward. */
function ca_post_daily(int $id): void
{
    ca_check_csrf();
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $s = ca_games($id);
    if (!$s['daily']['on']) {
        ca_game_off($id);
    }
    $res = dtg_daily_claim(ca_db(), $id, $s);
    if (ca_wants_json()) {
        ca_json($res + ['balance' => ca_coins($id)['balance'], 'todo' => ca_tabs($id, 'challenges')['todo']]);
    }
    if ($res['ok']) {
        ca_flash('+' . ca_n((int) $res['coins']) . ' coins! ' . ($res['streak']['days'] > 1 ? $res['streak']['days'] . ' days in a row. ' : '') . 'Come back tomorrow for more.');
    } else {
        ca_flash($kid['first_name'] . ' has already claimed today’s reward. Come back tomorrow!', 'bad');
    }
    ca_redirect('/kid/' . $id . '/challenges');
}

/** GET /kid/{id}/pens : the penalty shootout. */
function ca_page_pens(int $id): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $s = ca_games($id);
    if (!$s['pens']['on']) {
        ca_game_off($id);
    }
    $rating = ca_rating(ca_owned($id), $id);
    ca_render('pens', [
        'title' => 'Penalty shootout', 'kid' => $kid, 's' => $s, 'pens' => dtg_pens_today(ca_db(), $id), 'takers' => dtg_pens_takers($rating),
        'tabs' => ca_tabs($id, 'challenges', $rating), 'tester' => ca_tester($id), 'bodyClass' => 'bg-pens',
    ]);
}

/** POST /kid/{id}/pens : take one kick (kick = which kick this is, zone = the corner, 0–5). */
function ca_post_pens(int $id): void
{
    ca_check_csrf();
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $s = ca_games($id);
    if (!$s['pens']['on']) {
        ca_game_off($id);
    }
    $kick = (int) ($_POST['kick'] ?? 0);
    $zone = (string) ($_POST['zone'] ?? '');
    $res = preg_match('/^[0-5]$/', $zone) ? dtg_pens_kick(ca_db(), $id, $s, $kick, (int) $zone) : ['ok' => false, 'error' => 'zone'];
    if (ca_wants_json()) {
        $out = ['ok' => $res['ok'], 'error' => $res['error'] ?? null, 'kick' => $res['kick'] ?? null, 'stale' => $res['stale'] ?? false];
        if (isset($res['pens'])) {
            $p = $res['pens'];
            $out['pens'] = ['taken' => $p['taken'], 'goals' => $p['goals'], 'coins' => $p['coins'], 'done' => $p['done'], 'kicks' => $p['kicks']];
            $out['balance'] = ca_coins($id)['balance'];
            if ($p['done']) {
                $out['todo'] = ca_tabs($id, 'challenges')['todo'];
            }
        }
        ca_json($out, $res['ok'] || ($res['error'] ?? '') === 'done' ? 200 : 400);
    }
    if ($res['ok'] && !empty($res['kick'])) {
        $k = $res['kick'];
        ca_flash(($k['g'] ? 'GOAL! ' : 'Saved! The keeper dived ' . strtolower(DTG_ZONES[(int) $k['k']]) . '. ') . ($res['pens']['done'] ? 'That’s the shootout done for today.' : ''), $k['g'] ? 'ok' : 'bad');
    } elseif (!$res['ok'] && ($res['error'] ?? '') === 'done') {
        ca_flash('That’s today’s shootout taken. Come back tomorrow for another one!', 'bad');
    }
    ca_redirect('/kid/' . $id . '/pens');
}

/** GET /kid/{id}/quiz : today's stat question. */
function ca_page_quiz(int $id): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $s = ca_games($id);
    if (!$s['quiz']['on']) {
        ca_game_off($id);
    }
    ca_render('quiz', ['title' => 'Quiz', 'kid' => $kid, 's' => $s, 'q' => dtg_quiz_today(ca_db(), $id), 'tabs' => ca_tabs($id, 'challenges'), 'tester' => ca_tester($id), 'bodyClass' => 'bg-menu']);
}

/** POST /kid/{id}/quiz : answer today's question (pick = a or b). */
function ca_post_quiz(int $id): void
{
    ca_check_csrf();
    $family = ca_require_family();
    ca_child_or_404($family, $id);
    $s = ca_games($id);
    if (!$s['quiz']['on']) {
        ca_game_off($id);
    }
    $res = dtg_quiz_answer(ca_db(), $id, $s, (string) ($_POST['pick'] ?? ''));
    if (!$res['ok'] && $res['error'] === 'pick') {
        ca_flash('Pick one of the two players first.', 'bad');
    } elseif (!$res['ok'] && $res['error'] === 'done') {
        ca_flash('That’s today’s question answered. A new one tomorrow!', 'bad');
    }
    ca_redirect('/kid/' . $id . '/quiz');
}

/** GET /kid/{id}/predict : today's fixture between two coaches' teams, the pick, and the result after kick-off. */
function ca_page_predict(int $id): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $s = ca_games($id);
    if (!$s['predict']['on']) {
        ca_game_off($id);
    }
    $pdo = ca_db();
    $tabs = ca_tabs($id, 'challenges');                 // also plays any prediction whose kick-off has passed
    $f = dtg_fixture_today($pdo, $s);
    if ($f !== null && !$f['settled'] && dtg_kicked_off($f)) {
        dtg_settle($pdo, (int) $f['id'], $s);
        $f = dtg_fixture($pdo, (int) $f['id']);
    }
    $last = dtg_last_result($pdo, $id, $f ? (int) $f['id'] : 0);
    if ($last !== null && $last['day'] < date('Y-m-d', strtotime('-3 days'))) {
        $last = null;
    }
    ca_render('predict', [
        'title' => 'Daily prediction', 'kid' => $kid, 's' => $s, 'f' => $f, 'pick' => $f ? dtg_prediction($pdo, (int) $f['id'], $id) : null,
        'last' => $last, 'lastPick' => $last ? dtg_prediction($pdo, (int) $last['id'], $id) : null, 'tabs' => $tabs, 'tester' => ca_tester($id), 'bodyClass' => 'bg-menu',
    ]);
}

/** POST /kid/{id}/predict : pick (or change) the winner of today's fixture before kick-off. */
function ca_post_predict(int $id): void
{
    ca_check_csrf();
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $s = ca_games($id);
    if (!$s['predict']['on']) {
        ca_game_off($id);
    }
    $res = dtg_predict(ca_db(), $id, $s, (string) ($_POST['pick'] ?? ''));
    if ($res['ok']) {
        $f = $res['fixture'];
        ca_flash($kid['first_name'] . ' picked ' . $f['teams'][(string) $_POST['pick']] . '. Result at ' . dtg_time_label(substr((string) $f['kickoff'], 11, 5)) . '!');
    } else {
        $msg = ['late' => 'Too late! That match has kicked off. A new one tomorrow.', 'none' => 'There’s no match to predict today.', 'pick' => 'Pick one of the two teams.'];
        ca_flash($msg[$res['error']] ?? 'Please try again.', 'bad');
    }
    ca_redirect('/kid/' . $id . '/predict');
}

/** GET /kid/{id}/fixture/{fixtureId} : watch a prediction match play out (match.js), with the child's pick. */
function ca_page_fixture(int $id, int $fixtureId): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $f = dtg_fixture(ca_db(), $fixtureId);
    if ($f === null || !$f['settled']) {
        ca_not_found();
    }
    ca_render('fixture_view', ['title' => 'Coach ' . $f['names']['a'] . ' v Coach ' . $f['names']['b'], 'kid' => $kid, 'f' => $f,
        'pick' => dtg_prediction(ca_db(), $fixtureId, $id), 'tabs' => ca_tabs($id, 'challenges'), 'bodyClass' => 'bg-menu']);
}

/**
 * GET /kid/{id}/fixture/{fixtureId}/practice : test children watch a practice run of today's prediction match now (games.php
 * dtg_practice_fixture: not saved, pays nothing; the real match still plays at kick-off). A fresh run every time.
 */
function ca_page_fixture_practice(int $id, int $fixtureId): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $f = dtg_fixture(ca_db(), $fixtureId);
    if ($f === null || !ca_tester($id) || empty($f['detail']['a']) || empty($f['detail']['b'])) {
        ca_not_found();
    }
    $pick = dtg_prediction(ca_db(), $fixtureId, $id);
    if ($pick !== null) {
        $pick['coins'] = 0;
    }
    ca_render('fixture_view', ['title' => 'Practice: Coach ' . $f['names']['a'] . ' v Coach ' . $f['names']['b'], 'kid' => $kid, 'f' => dtg_practice_fixture($f),
        'pick' => $pick, 'tabs' => ca_tabs($id, 'challenges'), 'bodyClass' => 'bg-menu']);
}

/* ---------- matches against the coaches' teams (5 Dec 2026, cardsapp/match.php) ---------- */

/** The team page's Matches panel: switched on?, matches left today, record, coaches to play. Null before the table exists. */
function ca_match_panel(int $id, array $rating): ?array
{
    try {
        $pdo = ca_db();
        $s = dtm_settings($pdo);
        if (!$s['on']) {
            return null;
        }
        $history = dtm_history($pdo, $id);
        return ['left' => dtm_left_today($pdo, $id, $s), 'perDay' => $s['per_day'], 'record' => dtm_record($history), 'coaches' => count(dtm_opponents($pdo, $id)),
            'ready' => $rating['rating'] !== null, 'need' => (int) $rating['need'], 'last' => $history[0] ?? null];
    } catch (PDOException $e) {
        return null;
    }
}

function ca_match_tok(): string
{
    ca_session();
    if (empty($_SESSION['match_tok'])) {
        $_SESSION['match_tok'] = bin2hex(random_bytes(12));
    }
    return (string) $_SESSION['match_tok'];
}

function ca_matches_on(int $id): array
{
    $s = dtm_settings(ca_db());
    if (!$s['on']) {
        ca_flash('Matches are switched off just now. Try again soon.', 'bad');
        ca_redirect('/kid/' . $id . '/challenges');
    }
    return $s;
}

/** GET /kid/{id}/matches : the coaches to play (beaten or not yet), matches left today, trophy cabinet and match history. */
function ca_page_matches(int $id): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $s = ca_matches_on($id);
    $pdo = ca_db();
    $rating = ca_rating(ca_owned($id), $id);
    $opponents = dtm_opponents($pdo, $id);
    $history = dtm_history($pdo, $id);
    ca_render('matches', [
        'title' => $kid['first_name'] . '’s matches', 'kid' => $kid, 'rating' => $rating, 'opponents' => $opponents, 'history' => array_slice($history, 0, 20),
        'record' => dtm_record($history), 'trophies' => dtm_trophies($history, count($opponents)), 'left' => dtm_left_today($pdo, $id, $s), 'settings' => $s,
        'coinsOn' => dtd_setting($pdo, 'dt_coins_on', '0') === '1', 'tabs' => ca_tabs($id, 'challenges', $rating), 'bodyClass' => 'bg-menu',
    ]);
}

/** GET /kid/{id}/match/{coach} : the team sheets side by side, line by line, the chance of winning, and Kick off. */
function ca_page_match_pre(int $id, int $staffId): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $s = ca_matches_on($id);
    $pdo = ca_db();
    $rating = ca_rating(ca_owned($id), $id);
    if ($rating['rating'] === null) {
        ca_flash('Collect ' . (int) $rating['need'] . ' more player' . ($rating['need'] === 1 ? '' : 's') . ' to play matches.', 'bad');
        ca_redirect('/kid/' . $id . '/matches');
    }
    if (dtm_left_today($pdo, $id, $s) <= 0) {
        ca_flash('That’s today’s match played. Come back tomorrow for the next one!', 'bad');
        ca_redirect('/kid/' . $id . '/matches');
    }
    $opp = dtm_opponent($pdo, $id, $staffId);
    if ($opp === null) {
        ca_flash('That coach’s team isn’t ready for a match yet. Pick another coach.', 'bad');
        ca_redirect('/kid/' . $id . '/matches');
    }
    $a = dtm_side($rating, $kid['first_name'] . '’s team');
    $b = dtm_side($opp['ratingRow'], $opp['team']);
    ca_render('match_pre', [
        'title' => $kid['first_name'] . ' v Coach ' . $opp['first_name'], 'kid' => $kid, 'opp' => $opp, 'a' => $a, 'b' => $b, 'chance' => dtm_win_chance($a, $b),
        'settings' => $s, 'coinsOn' => dtd_setting($pdo, 'dt_coins_on', '0') === '1', 'tok' => ca_match_tok(), 'tabs' => ca_tabs($id, 'challenges', $rating), 'bodyClass' => 'bg-menu',
    ]);
}

/** POST /kid/{id}/match : play the match (one tap, one match), then watch it. */
function ca_post_match(int $id): void
{
    ca_check_csrf();
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    ca_matches_on($id);
    $staffId = (int) ($_POST['coach'] ?? 0);
    ca_session();
    $tok = (string) ($_POST['tok'] ?? '');
    if ($tok === '' || !hash_equals((string) ($_SESSION['match_tok'] ?? ''), $tok)) {
        // A second tap on Kick off: show the match the first tap played, if there is one
        $recent = ca_val('SELECT id FROM dt_matches WHERE child_id = ? AND created_at >= NOW() - INTERVAL 1 MINUTE ORDER BY id DESC LIMIT 1', [$id]);
        ca_redirect($recent ? '/kid/' . $id . '/result/' . (int) $recent : '/kid/' . $id . '/matches');
    }
    $rating = ca_rating(ca_owned($id), $id);
    $res = dtm_play(ca_db(), $id, (string) $kid['first_name'], $staffId, $rating);
    if (!$res['ok']) {
        $msg = ['off' => 'Matches are switched off just now. Try again soon.', 'limit' => 'That’s today’s match played. Come back tomorrow for the next one!',
            'coach' => 'That coach’s team isn’t ready for a match yet. Pick another coach.', 'team' => 'Collect a few more players to play matches.'];
        ca_flash($msg[$res['error']] ?? 'Please try again.', 'bad');
        ca_redirect('/kid/' . $id . '/matches');
    }
    unset($_SESSION['match_tok']);
    ca_redirect('/kid/' . $id . '/result/' . (int) $res['id']);
}

/** GET /kid/{id}/result/{match} : the match plays out (clock, goals, penalties), then the result, trophies and coins. */
function ca_page_match_result(int $id, int $matchId): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $pdo = ca_db();
    $m = dtm_match($pdo, $matchId, $id);
    if ($m === null) {
        ca_not_found();
    }
    $history = dtm_history($pdo, $id);
    $vs = array_values(array_filter($history, function ($h) use ($m) {
        return (int) $h['staff_id'] === (int) $m['staff_id'];
    }));
    $opponents = dtm_opponents($pdo, $id);
    $trophies = dtm_trophies($history, count($opponents));
    $s = dtm_settings($pdo);
    ca_render('match_view', [
        'title' => $kid['first_name'] . ' v Coach ' . ($m['detail']['coach']['first_name'] ?? ''), 'kid' => $kid, 'm' => $m, 'vs' => dtm_record($vs),
        'newTrophies' => dtm_new_trophies($trophies, $matchId), 'left' => $s['on'] ? dtm_left_today($pdo, $id, $s) : 0, 'tabs' => ca_tabs($id, 'challenges'), 'bodyClass' => 'bg-menu',
    ]);
}

/* ---------- the Catalan Champions Cup (17 Dec 2026, cardsapp/cup.php) ---------- */

/**
 * A team's badge in the cup: a shield in the team's two colours (cards.css .crest.k0 to .k11) with its initials. The child's own
 * team wears the senyera (kit -1); an opponent not drawn yet (kit null) is a grey shield with a question mark.
 */
function ca_crest(?int $kit, string $name, bool $big = false): string
{
    $cls = $kit === null ? 'unknown' : ($kit < 0 ? 'kid' : 'k' . ($kit % DTCUP_KITS));
    $text = $kit === null ? '?' : ($kit < 0 ? (function_exists('mb_substr') ? mb_strtoupper(mb_substr($name, 0, 1)) : strtoupper(substr($name, 0, 1))) : dtcup_initials($name));
    return '<span class="crest ' . $cls . ($big ? ' big' : '') . '" aria-hidden="true"><b>' . e($text) . '</b></span>';
}

/** The Challenges card: the cup's status for this child, or null while it's switched off (or before migration 061). */
function ca_cup_panel(int $id, array $rating): ?array
{
    try {
        $st = dtcup_status(ca_db(), $id, $rating);
        return $st['on'] ? $st : null;
    } catch (PDOException $e) {
        return null;
    }
}

/** The cup's settings, or back to Challenges when it's switched off for this child. */
function ca_cup_on(int $id): array
{
    $s = dtcup_settings(ca_db());
    if (!dtcup_on_for(ca_db(), $s, $id)) {
        ca_flash('The Champions Cup is switched off just now. Try again soon.', 'bad');
        ca_redirect('/kid/' . $id . '/challenges');
    }
    return $s;
}

/** GET /kid/{id}/cup : enter the cup, or the road to the final, the group table, cups won and past runs. */
function ca_page_cup(int $id): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $s = ca_cup_on($id);
    $pdo = ca_db();
    $rating = ca_rating(ca_owned($id), $id);
    $status = dtcup_status($pdo, $id, $rating);
    $run = $status['run'];
    $show = $run;
    if ($show === null) {
        // Just finished: keep showing the run that ended (today), so the child sees where they got to
        $last = dtcup_history($pdo, $id, 1);
        if ($last && (string) $last[0]['finish'] !== '' && substr((string) ($last[0]['ended_at'] ?? ''), 0, 10) === date('Y-m-d')) {
            $show = dtcup_run($pdo, (int) $last[0]['id'], $id);
        }
    }
    $games = $show ? dtcup_games($pdo, (int) $show['id']) : [];
    $history = dtcup_history($pdo, $id);
    ca_render('cup', [
        'title' => 'Catalan Champions Cup', 'kid' => $kid, 's' => $s, 'status' => $status, 'run' => $run, 'show' => $show, 'games' => $games,
        'table' => $show ? dtcup_table($show, $games) : [], 'record' => dtcup_record($history), 'history' => array_slice($history, 0, 10),
        'rating' => $rating, 'tester' => ca_tester($id), 'tabs' => ca_tabs($id, 'challenges', $rating), 'bodyClass' => 'bg-menu',
    ]);
}

/** POST /kid/{id}/cup/enter : the draw (a test child can draw again whenever they like). */
function ca_post_cup_enter(int $id): void
{
    ca_check_csrf();
    $family = ca_require_family();
    ca_child_or_404($family, $id);
    ca_cup_on($id);
    $rating = ca_rating(ca_owned($id), $id);
    $res = dtcup_enter(ca_db(), $id, $rating);
    if (!$res['ok']) {
        $msg = ['off' => 'The Champions Cup is switched off just now. Try again soon.', 'team' => 'You need a full starting eleven to enter the cup.',
            'running' => 'You’re already in the cup. Play your next game!'];
        ca_flash($msg[$res['error']] ?? 'Please try again.', 'bad');
    }
    ca_redirect('/kid/' . $id . '/cup');
}

/** GET /kid/{id}/cup/next : the next game's team sheets, line by line, the chances, and Kick off. */
function ca_page_cup_next(int $id): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $s = ca_cup_on($id);
    $pdo = ca_db();
    $rating = ca_rating(ca_owned($id), $id);
    $run = dtcup_active($pdo, $id);
    if ($run === null) {
        ca_redirect('/kid/' . $id . '/cup');
    }
    if (!dtcup_full_team($rating)) {
        ca_flash('Your starting eleven needs all 11 players for a cup game.', 'bad');
        ca_redirect('/kid/' . $id . '/cup');
    }
    if (!dtcup_can_play_today($pdo, $id, $s)) {
        ca_flash('That’s today’s cup game played. Your next game is tomorrow!', 'bad');
        ca_redirect('/kid/' . $id . '/cup');
    }
    $next = dtcup_next($pdo, $run, $rating, (string) $kid['first_name']);
    ca_render('cup_pre', [
        'title' => DTCUP_STAGES[$next['stage']]['name'] . ': ' . $kid['first_name'] . ' v ' . $next['team']['name'], 'kid' => $kid, 'run' => $run, 'next' => $next,
        's' => $s, 'tok' => ca_match_tok(), 'tabs' => ca_tabs($id, 'challenges', $rating), 'bodyClass' => 'bg-menu',
    ]);
}

/** POST /kid/{id}/cup/play : play the next game (one tap, one game), then watch it. */
function ca_post_cup_play(int $id): void
{
    ca_check_csrf();
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    ca_cup_on($id);
    ca_session();
    $tok = (string) ($_POST['tok'] ?? '');
    if ($tok === '' || !hash_equals((string) ($_SESSION['match_tok'] ?? ''), $tok)) {
        // A second tap on Kick off: show the game the first tap played, if there is one
        $recent = ca_val('SELECT id FROM dt_cup_games WHERE child_id = ? AND created_at >= NOW() - INTERVAL 1 MINUTE ORDER BY id DESC LIMIT 1', [$id]);
        ca_redirect($recent ? '/kid/' . $id . '/cup/game/' . (int) $recent : '/kid/' . $id . '/cup');
    }
    $res = dtcup_play(ca_db(), $id, (string) $kid['first_name'], ca_rating(ca_owned($id), $id));
    if (!$res['ok']) {
        $msg = ['off' => 'The Champions Cup is switched off just now. Try again soon.', 'limit' => 'That’s today’s cup game played. Your next game is tomorrow!',
            'team' => 'Your starting eleven needs all 11 players for a cup game.', 'none' => 'Enter the cup first!'];
        ca_flash($msg[$res['error']] ?? 'Please try again.', 'bad');
        ca_redirect('/kid/' . $id . '/cup');
    }
    unset($_SESSION['match_tok']);
    ca_redirect('/kid/' . $id . '/cup/game/' . (int) $res['id']);
}

/** GET /kid/{id}/cup/game/{game} : the game plays out (clock, goals, penalties in the knockouts), then the result and what's next. */
function ca_page_cup_game(int $id, int $gameId): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $pdo = ca_db();
    $g = dtcup_game($pdo, $gameId, $id);
    if ($g === null) {
        ca_not_found();
    }
    $run = dtcup_run($pdo, (int) $g['run_id'], $id);
    $games = dtcup_games($pdo, (int) $run['id']);
    $upTo = array_values(array_filter($games, function ($x) use ($g) {
        return (int) $x['stage'] <= (int) $g['stage'];
    }));
    $s = dtcup_settings($pdo);
    $latest = $games ? (int) end($games)['id'] === (int) $g['id'] : true;
    ca_render('cup_game', [
        'title' => DTCUP_STAGES[(int) $g['stage']]['name'] . ': ' . $kid['first_name'] . ' v ' . ($run['teams'][(int) $g['opp']]['name'] ?? ''), 'kid' => $kid, 'g' => $g,
        'run' => $run, 'table' => (int) $g['stage'] <= 2 ? dtcup_table($run, $upTo) : [], 'latest' => $latest,
        'today' => dtcup_can_play_today($pdo, $id, $s), 'record' => dtcup_record(dtcup_history($pdo, $id)), 'tester' => ca_tester($id),
        'tabs' => ca_tabs($id, 'challenges'), 'bodyClass' => 'bg-menu',
    ]);
}

/** POST /kid/{id}/formation : the child's formation for their starting eleven (24 Nov 2026). */
function ca_post_formation(int $id): void
{
    ca_check_csrf();
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    if (!dtd_set_formation(ca_db(), $id, (string) ($_POST['formation'] ?? ''))) {
        ca_flash('Please choose one of the formations.', 'bad');
    } else {
        ca_new_rewards($id, ca_rating(ca_owned($id), $id));
    }
    ca_redirect('/kid/' . (int) $kid['id'] . '#xi');
}

/** POST /kid/{id}/potw : open the oldest Player of the Week bonus card waiting for this child. */
function ca_post_potw(int $id): void
{
    ca_check_csrf();
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $pending = dtd_potw_pending(ca_db(), $id);
    $collId = $pending ? dtd_potw_open(ca_db(), $id, (int) $pending[0]['id']) : null;
    if ($collId === null) {
        ca_flash($pending ? 'Your Player of the Week card isn’t ready yet. Please try again soon.' : 'That bonus card has already been opened.', 'bad');
        ca_redirect('/kid/' . (int) $kid['id']);
    }
    ca_redirect('/new/' . $collId);
}

/** GET /kid/{id}/card/{designId} : one card, big. */
function ca_page_kid_card(int $id, int $designId): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $d = ca_kid_card($id, $designId);
    if (!$d) {
        ca_not_found();
    }
    $versions = [];
    foreach (dtd_versions(ca_db(), $d) as $v) {
        if ($v['status'] === 'draft' && (int) $v['id'] !== (int) $d['id']) {
            continue;
        }
        $v['have'] = (bool) ca_val("SELECT 1 FROM dt_collection WHERE child_id = ? AND design_id = ? AND state = 'team' LIMIT 1", [$id, (int) $v['id']]);
        $versions[] = $v;
    }
    $next = dtd_next_version(ca_db(), $d);
    $need = dtd_upgrade_swaps(ca_db());
    $tour = $next && (int) $d['copies'] - 1 >= $need ? ca_tips($family, [['tip' => 'upgrade', 'target' => '.upgrade-box', 'kicker' => 'New!', 'title' => 'Upgrade a player',
        'text' => 'You’ve got ' . ((int) $d['copies'] - 1) . ' swaps of ' . $d['name'] . '. Trade ' . $need . ' of them for the next version up, and keep this one.']]) : null;
    ca_render('card', ['title' => (string) $d['name'], 'kid' => $kid, 'd' => $d, 'versions' => count($versions) > 1 ? $versions : [],
        'next' => $next, 'swapsNeeded' => $need, 'tour' => $tour, 'tabs' => ca_tabs($id, 'players'), 'bodyClass' => 'bg-menu']);
}

/** A card in a child's team, with how many copies they have; null if it isn't in their team. */
function ca_kid_card(int $childId, int $designId): ?array
{
    return ca_one(
        "SELECT d.*, x.copies, x.first_at FROM dt_designs d
         JOIN (SELECT design_id, COUNT(*) AS copies, MIN(created_at) AS first_at FROM dt_collection WHERE child_id = ? AND design_id = ? AND state = 'team' GROUP BY design_id) x ON x.design_id = d.id",
        [$childId, $designId]
    );
}

/** GET /kid/{id}/upgrade/{designId} : "Are you sure?" before trading swaps for the next version up. */
function ca_page_upgrade(int $id, int $designId): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $d = ca_kid_card($id, $designId);
    $next = $d ? dtd_next_version(ca_db(), $d) : null;
    $need = dtd_upgrade_swaps(ca_db());
    if (!$d || !$next || (int) $d['copies'] - 1 < $need) {
        ca_flash($d && $next ? 'You need ' . $need . ' swaps of ' . $d['name'] . ' to upgrade.' : 'There’s no upgrade for that card yet.', 'bad');
        ca_redirect($d ? '/kid/' . $id . '/card/' . $designId : '/kid/' . $id);
    }
    ca_render('upgrade', ['title' => 'Upgrade ' . $d['name'] . '?', 'kid' => $kid, 'd' => $d, 'next' => $next, 'need' => $need, 'tabs' => ca_tabs($id, 'team'), 'bodyClass' => 'bg-menu']);
}

/** POST /kid/{id}/upgrade/{designId} : trade the swaps for the next version up, then show it walking out. */
function ca_post_upgrade(int $id, int $designId): void
{
    ca_check_csrf();
    $family = ca_require_family();
    ca_child_or_404($family, $id);
    if (($_POST['confirm'] ?? '') !== '1') {
        ca_redirect('/kid/' . $id . '/upgrade/' . $designId);
    }
    $collId = dtd_upgrade(ca_db(), $id, $designId);
    if ($collId === null) {
        // Already done (a second tap), or not enough swaps: back to the card, or the team if it's gone
        ca_flash('That upgrade has already been made, or there aren’t enough swaps for it.', 'bad');
        ca_redirect(ca_kid_card($id, $designId) ? '/kid/' . $id . '/card/' . $designId : '/kid/' . $id);
    }
    ca_redirect('/new/' . $collId);
}

/** GET /kid/{id}/prestige : "Are you sure?" before archiving the team for the next prestige level. */
function ca_page_prestige(int $id): void
{
    $family = ca_require_family();
    $kid = ca_child_or_404($family, $id);
    $owned = ca_owned($id);
    $rating = ca_rating($owned, $id);
    $st = dtd_prestige_status(ca_db(), $id, $rating);
    if (!$st['can']) {
        ca_flash(!$st['open'] ? 'Prestige opens at the end of term.' : ($st['done'] ? 'You’ve already reached a new prestige level this term.' : 'Collect ' . DTD_FULL_TEAM . ' different players to prestige your team.'), 'bad');
        ca_redirect('/kid/' . $id);
    }
    ca_render('prestige', ['title' => 'Prestige ' . $kid['first_name'] . '’s team?', 'kid' => $kid, 'rating' => $rating, 'st' => $st,
        'cards' => array_sum(array_column($owned, 'copies')), 'tabs' => ca_tabs($id, 'team', $rating), 'bodyClass' => 'bg-menu']);
}

/** POST /kid/{id}/prestige : archive the team, move up a prestige level and add the bonus coins. */
function ca_post_prestige(int $id): void
{
    ca_check_csrf();
    $family = ca_require_family();
    ca_child_or_404($family, $id);
    if (($_POST['confirm'] ?? '') !== '1') {
        ca_redirect('/kid/' . $id . '/prestige');
    }
    $level = dtd_prestige(ca_db(), $id);
    if ($level === null) {
        ca_flash('That team has already been archived, or it isn’t ready to prestige.', 'bad');
        ca_redirect('/kid/' . $id);
    }
    ca_session();
    $_SESSION['prestiged'][$id] = $level;
    ca_redirect('/kid/' . $id);
}

/** GET /img/{designId} : a card's picture (kept outside the web folder, in Ops storage). */
function ca_image(int $designId): void
{
    $family = ca_family();
    $coach = $family ? null : ca_coach();
    if (!$family && !$coach) {
        ca_redirect('/login');
    }
    $d = ca_one('SELECT id, image, status FROM dt_designs WHERE id = ?', [$designId]);
    $ok = $d && $d['image'] && ($d['status'] !== 'draft' || ($family ? ca_val(
        'SELECT 1 FROM dt_collection k JOIN children ch ON ch.id = k.child_id WHERE k.design_id = ? AND ch.family_id = ? LIMIT 1',
        [$designId, (int) $family['id']]
    ) : ca_val('SELECT 1 FROM dt_coach_collection WHERE design_id = ? AND staff_id = ? LIMIT 1', [$designId, (int) $coach['id']])));
    $file = $ok ? CA_OPS . '/storage/dtcards/' . basename((string) $d['image']) : '';
    if ($file === '' || !is_file($file)) {
        http_response_code(404);
        exit;
    }
    $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    header('Content-Type: ' . ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: private, max-age=604800');
    readfile($file);
    exit;
}

/** GET /help and /privacy : how the Dream Team works, and how we look after families' information. */
function ca_page_info(string $which): void
{
    $s = ca_coin_settings();
    ca_render($which, ['title' => $which === 'help' ? 'How it works' : 'Your information', 'coins' => $s, 'ladder' => dtd_ladder(ca_db()), 'min' => dtd_min_cards(ca_db()),
        'swaps' => dtd_upgrade_swaps(ca_db()), 'prestige' => dtd_prestige_settings(ca_db()), 'scanOdds' => dtd_scan_odds(ca_db()),
        'ballonOdds' => (int) ($s['packs']['legend']['odds']['ballon'] ?? 0),
        'ballonLive' => (int) ca_val("SELECT COUNT(*) FROM dt_designs WHERE status = 'live' AND rarity = 'ballon'"),
        'potwCards' => dtd_setting(ca_db(), 'dt_potw_cards', '0') === '1', 'potwOdds' => dtd_potw_odds(ca_db()), 'games' => ca_games(),
        'matchSet' => dtm_settings(ca_db())]);
}

/* ---------- routing ---------- */


/* ---------- coaches' Dream Teams (4 Dec 2026) ---------- */

/** The coach signed in on this phone (from Ops), or null. */
function ca_coach(): ?array
{
    static $done = false, $coach = null;
    if ($done) {
        return $coach;
    }
    $done = true;
    $tok = $_COOKIE[CA_COACH_COOKIE] ?? '';
    if (!is_string($tok) || !preg_match('/^[a-f0-9]{64}$/', $tok)) {
        return null;
    }
    try {
        $row = ca_one(
            'SELECT d.id AS device_id, d.last_seen_at, s.id, ' . DTCO_STAFF_NAME_SQL . ' AS name
             FROM dt_coach_devices d JOIN staff s ON s.id = d.staff_id
             WHERE d.token_hash = ? AND d.revoked_at IS NULL AND d.created_at > NOW() - INTERVAL ' . DTCO_DEVICE_DAYS . ' DAY' . DTCO_STAFF_ACTIVE_SQL,
            [hash('sha256', $tok)]
        );
    } catch (PDOException $e) {
        $row = null;               // coach tables not there yet
    }
    if ($row) {
        if (!$row['last_seen_at'] || strtotime((string) $row['last_seen_at']) < time() - 3600) {
            ca_q('UPDATE dt_coach_devices SET last_seen_at = NOW() WHERE id = ?', [$row['device_id']]);
        }
        $parts = preg_split('/\s+/', trim((string) $row['name']));
        $row['first_name'] = (string) ($parts[0] ?? 'Coach');
        $coach = $row;
    }
    return $coach;
}

/** How the children have done against a coach's team (5 Dec 2026). Null before the matches table exists. */
function ca_coach_match_record(int $staffId): ?array
{
    try {
        return dtm_settings(ca_db())['on'] ? dtm_coach_record(ca_db(), $staffId) : null;
    } catch (PDOException $e) {
        return null;
    }
}

function ca_coach_message(string $heading, string $text, int $status = 200): void
{
    http_response_code($status);
    ca_render('message', ['title' => 'Coaches’ Dream Teams', 'heading' => $heading, 'text' => $text, 'backUrl' => '', 'bodyClass' => 'bg-menu']);
    exit;
}

function ca_require_coach(): array
{
    $c = ca_coach();
    if (!$c) {
        ca_coach_message('Open it from the coach area', 'Coaches open their Dream Team from the coach area in Ops: sign in there with your own PIN and tap the Dream Team tab.', 403);
    }
    return $c;
}

/** GET /coach/l/{token} : the one-time link from the coach area in Ops signs this phone in as the coach. */
function ca_page_coach_link(string $tok): void
{
    $staffId = dtco_use_link(ca_db(), $tok);
    if ($staffId && !ca_val('SELECT 1 FROM staff s WHERE s.id = ?' . DTCO_STAFF_ACTIVE_SQL, [$staffId])) {
        $staffId = null;           // no longer a coach in Ops
    }
    if (!$staffId) {
        ca_coach_message('That link has run out', 'Links from Ops only work once and for a couple of minutes. Go back to the coach area in Ops and tap the Dream Team tab again.');
    }
    $new = bin2hex(random_bytes(32));
    ca_q(
        'INSERT INTO dt_coach_devices (staff_id, token_hash, label, last_seen_at) VALUES (?, ?, ?, NOW())',
        [$staffId, hash('sha256', $new), ca_cut((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 120)]
    );
    setcookie(CA_COACH_COOKIE, $new, [
        'expires' => time() + 86400 * DTCO_DEVICE_DAYS, 'path' => CA_BASE . '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
    ]);
    ca_session();
    session_regenerate_id(true);
    ca_redirect('/coach');
}

/** The packs a coach can open now, as the shop shows them. */
function ca_coach_packs(int $balance, array $cs): array
{
    $s = ca_coin_settings();
    $live = dtcoin_live_rarities(ca_db());
    $packs = [];
    foreach ($s['packs'] as $type => $p) {
        $p['type'] = $type;
        $p['ready'] = $cs['on'] && dtcoin_pack_ready($p, $live);
        $p['shown'] = dtcoin_shown_odds($p, $live);
        $p['short'] = max(0, (int) $p['price'] - $balance);
        $packs[] = $p;
    }
    return $packs;
}

/** GET /coach : the coach's coins for today, the packs, and their team. */
function ca_page_coach(): void
{
    $coach = ca_require_coach();
    $id = (int) $coach['id'];
    $pdo = ca_db();
    $cs = dtco_settings($pdo);
    $balance = dtco_balance($pdo, $id, $cs);
    $owned = dtco_owned($pdo, $id);
    $rating = dtco_rating($pdo, $id, $owned);
    $byId = [];
    foreach ($owned as $o) {
        $byId[(int) $o['id']] = $o;
    }
    $all = ca_all("SELECT * FROM dt_designs WHERE status IN ('live', 'retired') AND rarity NOT IN ('potw', 'ballon') ORDER BY series, card_no");
    $ballon = ca_all("SELECT * FROM dt_designs WHERE status IN ('live', 'retired') AND rarity = 'ballon' ORDER BY card_no");
    $seen = [];
    foreach (array_merge($all, $ballon) as $d) {
        $seen[(int) $d['id']] = true;
    }
    foreach ($owned as $o) {
        if (!isset($seen[(int) $o['id']])) {
            if ((string) $o['rarity'] === 'ballon') {
                $ballon[] = $o;
            } else {
                $all[] = $o;
            }
        }
    }
    $series = [];
    foreach ($all as $d) {
        $series[(string) $d['series']][] = $d;
    }
    ca_session();
    if (empty($_SESSION['coach_tok'])) {
        $_SESSION['coach_tok'] = bin2hex(random_bytes(12));
    }
    ca_render('coach', [
        'matchRecord' => ca_coach_match_record($id),
        'title' => 'Coach ' . $coach['first_name'] . '’s Dream Team', 'coachRow' => $coach, 'settings' => $cs, 'balance' => $balance,
        'packs' => ca_coach_packs($balance, $cs), 'opened' => count(dtco_packs_today($pdo, $id)), 'owned' => $byId, 'rating' => $rating,
        'best' => $rating['best'], 'series' => $series, 'ballon' => $ballon, 'collectable' => dtd_collectable($pdo),
        'ballonPct' => $ballon ? (int) (ca_coin_settings()['packs']['legend']['odds']['ballon'] ?? 0) : 0, 'bodyClass' => 'bg-menu',
        'printed' => ca_printed_players(),
    ]);
}

/** GET /coach/shop/{pack} : "Are you sure?" before a coach spends today's coins. */
function ca_page_coach_confirm(string $type): void
{
    $coach = ca_require_coach();
    $id = (int) $coach['id'];
    $pdo = ca_db();
    $cs = dtco_settings($pdo);
    $s = ca_coin_settings();
    if (!isset($s['packs'][$type])) {
        ca_not_found();
    }
    $pack = $s['packs'][$type];
    $balance = dtco_balance($pdo, $id, $cs);
    if (!$cs['on'] || !dtcoin_pack_ready($pack, dtcoin_live_rarities($pdo)) || $balance < (int) $pack['price']) {
        ca_flash(!$cs['on'] ? 'Coaches’ packs are switched off just now.' : ($balance < (int) $pack['price'] ? 'Not enough coins left today for that pack. More tomorrow!' : 'That pack isn’t ready yet. Try another one.'), 'bad');
        ca_redirect('/coach');
    }
    ca_session();
    if (empty($_SESSION['coach_tok'])) {
        $_SESSION['coach_tok'] = bin2hex(random_bytes(12));
    }
    ca_render('coach_confirm', ['title' => 'Open ' . ca_a($pack['name']) . '?', 'coachRow' => $coach, 'pack' => $pack, 'type' => $type,
        'balance' => $balance, 'tok' => (string) $_SESSION['coach_tok'], 'bodyClass' => 'bg-menu']);
}

/** POST /coach/shop : open a pack with today's coins. Only from the "Are you sure?" page; one pack per tap. */
function ca_post_coach_shop(): void
{
    ca_check_csrf();
    $coach = ca_require_coach();
    $id = (int) $coach['id'];
    $type = (string) ($_POST['pack'] ?? '');
    if (($_POST['confirm'] ?? '') !== '1') {
        ca_redirect(isset(ca_coin_settings()['packs'][$type]) ? '/coach/shop/' . $type : '/coach');
    }
    ca_session();
    $tok = (string) ($_POST['tok'] ?? '');
    if ($tok === '' || !hash_equals((string) ($_SESSION['coach_tok'] ?? ''), $tok)) {
        // A second tap on the same button: show the pack the first tap opened
        $recent = ca_val('SELECT id FROM dt_coach_packs WHERE staff_id = ? AND created_at >= NOW() - INTERVAL 1 MINUTE ORDER BY id DESC LIMIT 1', [$id]);
        ca_redirect($recent ? '/coach/pack/' . (int) $recent : '/coach');
    }
    $res = dtco_buy(ca_db(), $id, $type);
    if (!$res['ok']) {
        $msgs = ['closed' => 'Coaches’ packs are switched off just now.', 'unknown' => 'Please choose one of the packs.',
            'coins' => 'Not enough coins left today for that pack. More tomorrow!', 'notready' => 'That pack isn’t ready yet. Try another one.'];
        ca_flash($msgs[$res['error']] ?? 'Something went wrong. Please try again.', 'bad');
        ca_redirect('/coach');
    }
    unset($_SESSION['coach_tok']);
    ca_redirect('/coach/pack/' . (int) $res['pack_id']);
}

/** GET /coach/pack/{id} : the pack opening, same as the children's. */
function ca_page_coach_pack(int $packId): void
{
    $coach = ca_require_coach();
    $id = (int) $coach['id'];
    $pdo = ca_db();
    $type = (string) ca_val('SELECT pack FROM dt_coach_packs WHERE id = ? AND staff_id = ?', [$packId, $id]);
    $cards = $type !== '' ? dtco_pack_cards($pdo, $id, $packId) : [];
    if (!$cards) {
        ca_not_found();
    }
    usort($cards, function ($a, $b) {
        $ra = CA_RANK[$a['rarity']] ?? 0;
        $rb = CA_RANK[$b['rarity']] ?? 0;
        return $ra === $rb ? ((int) $a['pack_slot'] <=> (int) $b['pack_slot']) : ($ra <=> $rb);
    });
    $balance = dtco_balance($pdo, $id, dtco_settings($pdo));
    ca_render('pack', [
        'title' => 'Pack opened!', 'cards' => $cards, 'kid' => ['first_name' => 'Coach ' . $coach['first_name'], 'child_id' => 0],
        'rating' => dtco_rating($pdo, $id), 'shopPack' => isset(DTCOIN_PACKS[$type]) ? $type : null, 'newRewards' => [],
        'teamUrl' => ca_url('/coach#xi'), 'teamLabel' => 'See my team',
        'shopUrl' => ca_url('/coach#packs'), 'shopLabel' => $balance > 0 ? 'Open another pack (' . ca_n($balance) . ' coins left today)' : 'Back to my team',
        'bodyClass' => 'bg-menu',
    ]);
}

/** POST /coach/formation */
function ca_post_coach_formation(): void
{
    ca_check_csrf();
    $coach = ca_require_coach();
    if (!dtco_set_formation(ca_db(), (int) $coach['id'], (string) ($_POST['formation'] ?? ''))) {
        ca_flash('Please choose one of the formations.', 'bad');
    }
    ca_redirect('/coach#xi');
}

/** GET /coach/card/{design} : one of the coach's cards, big. */
function ca_page_coach_card(int $designId): void
{
    $coach = ca_require_coach();
    $id = (int) $coach['id'];
    $d = dtco_card(ca_db(), $id, $designId);
    if (!$d) {
        ca_not_found();
    }
    $versions = [];
    foreach (dtd_versions(ca_db(), $d) as $v) {
        if ($v['status'] === 'draft' && (int) $v['id'] !== (int) $d['id']) {
            continue;
        }
        $v['have'] = (bool) ca_val('SELECT 1 FROM dt_coach_collection WHERE staff_id = ? AND design_id = ? LIMIT 1', [$id, (int) $v['id']]);
        $versions[] = $v;
    }
    ca_render('coach_card', ['title' => (string) $d['name'], 'coachRow' => $coach, 'd' => $d, 'versions' => count($versions) > 1 ? $versions : [], 'bodyClass' => 'bg-menu']);
}

/** POST /coach/logout : sign the coach out of this phone. */
function ca_post_coach_logout(): void
{
    ca_check_csrf();
    $tok = $_COOKIE[CA_COACH_COOKIE] ?? '';
    if (is_string($tok) && preg_match('/^[a-f0-9]{64}$/', $tok)) {
        ca_q('UPDATE dt_coach_devices SET revoked_at = NOW() WHERE token_hash = ?', [hash('sha256', $tok)]);
    }
    setcookie(CA_COACH_COOKIE, '', ['expires' => time() - 3600, 'path' => CA_BASE . '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    ca_coach_message('Signed out', 'This phone is no longer signed in as a coach. Tap the Dream Team tab in the coach area in Ops to sign in again.');
}

function ca_run(): void
{
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
    header('Cache-Control: no-store, private');

    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    if (ca_starts($path, CA_BASE)) {
        $path = substr($path, strlen(CA_BASE));
    }
    $path = '/' . trim($path, '/');
    if (ca_starts($path, '/assets/')) {
        // A missing style, picture or icon: answer plainly, without the app or a session
        http_response_code(404);
        exit;
    }
    $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    if ($post) {
        ca_session();
    }

    try {
        if ($path === '/' || $path === '/index.php') {
            ca_page_home();
        } elseif ($path === '/login') {
            $post ? ca_post_login() : ca_page_login();
        } elseif ($path === '/code') {
            $post ? ca_post_code() : ca_page_code();
        } elseif (preg_match('#^/l/([a-f0-9]{1,64})$#', $path, $m)) {
            $post ? ca_post_link($m[1]) : ca_page_link($m[1]);
        } elseif ($path === '/logout' && $post) {
            ca_post_logout();
        } elseif ($path === '/add') {
            $post ? ca_post_add() : ca_page_add();
        } elseif (preg_match('#^/c/([A-Za-z0-9%\- ]{1,40})$#', $path, $m) && !$post) {
            ca_page_card_code($m[1]);
        } elseif ($path === '/claim' && $post) {
            ca_post_claim();
        } elseif (preg_match('#^/new/(\d+)$#', $path, $m) && !$post) {
            ca_page_new((int) $m[1]);
        } elseif (preg_match('#^/pack/(\d+)$#', $path, $m) && !$post) {
            ca_page_pack((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)$#', $path, $m) && !$post) {
            ca_page_kid((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/shop$#', $path, $m)) {
            $post ? ca_post_shop((int) $m[1]) : ca_page_shop((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/shop/([a-z]{1,10})$#', $path, $m) && !$post) {
            ca_page_shop_confirm((int) $m[1], $m[2]);
        } elseif (preg_match('#^/kid/(\d+)/potw$#', $path, $m) && $post) {
            ca_post_potw((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/formation$#', $path, $m) && $post) {
            ca_post_formation((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/upgrade/(\d+)$#', $path, $m)) {
            $post ? ca_post_upgrade((int) $m[1], (int) $m[2]) : ca_page_upgrade((int) $m[1], (int) $m[2]);
        } elseif (preg_match('#^/kid/(\d+)/prestige$#', $path, $m)) {
            $post ? ca_post_prestige((int) $m[1]) : ca_page_prestige((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/players$#', $path, $m) && !$post) {
            ca_page_players((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/challenges$#', $path, $m) && !$post) {
            ca_page_challenges((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/daily$#', $path, $m) && $post) {
            ca_post_daily((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/again$#', $path, $m) && $post) {
            ca_post_again((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/fixture/(\d+)/practice$#', $path, $m) && !$post) {
            ca_page_fixture_practice((int) $m[1], (int) $m[2]);
        } elseif (preg_match('#^/kid/(\d+)/pens$#', $path, $m)) {
            $post ? ca_post_pens((int) $m[1]) : ca_page_pens((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/quiz$#', $path, $m)) {
            $post ? ca_post_quiz((int) $m[1]) : ca_page_quiz((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/predict$#', $path, $m)) {
            $post ? ca_post_predict((int) $m[1]) : ca_page_predict((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/fixture/(\d+)$#', $path, $m) && !$post) {
            ca_page_fixture((int) $m[1], (int) $m[2]);
        } elseif (preg_match('#^/kid/(\d+)/matches$#', $path, $m) && !$post) {
            ca_page_matches((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/match/(\d+)$#', $path, $m) && !$post) {
            ca_page_match_pre((int) $m[1], (int) $m[2]);
        } elseif (preg_match('#^/kid/(\d+)/match$#', $path, $m) && $post) {
            ca_post_match((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/cup$#', $path, $m) && !$post) {
            ca_page_cup((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/cup/enter$#', $path, $m) && $post) {
            ca_post_cup_enter((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/cup/next$#', $path, $m) && !$post) {
            ca_page_cup_next((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/cup/play$#', $path, $m) && $post) {
            ca_post_cup_play((int) $m[1]);
        } elseif (preg_match('#^/kid/(\d+)/cup/game/(\d+)$#', $path, $m) && !$post) {
            ca_page_cup_game((int) $m[1], (int) $m[2]);
        } elseif (preg_match('#^/kid/(\d+)/result/(\d+)$#', $path, $m) && !$post) {
            ca_page_match_result((int) $m[1], (int) $m[2]);
        } elseif (preg_match('#^/coach/l/([a-f0-9]{1,64})$#', $path, $m) && !$post) {
            ca_page_coach_link($m[1]);
        } elseif ($path === '/coach' && !$post) {
            ca_page_coach();
        } elseif ($path === '/coach/shop' && $post) {
            ca_post_coach_shop();
        } elseif (preg_match('#^/coach/shop/([a-z]{1,10})$#', $path, $m) && !$post) {
            ca_page_coach_confirm($m[1]);
        } elseif (preg_match('#^/coach/pack/(\d+)$#', $path, $m) && !$post) {
            ca_page_coach_pack((int) $m[1]);
        } elseif ($path === '/coach/formation' && $post) {
            ca_post_coach_formation();
        } elseif (preg_match('#^/coach/card/(\d+)$#', $path, $m) && !$post) {
            ca_page_coach_card((int) $m[1]);
        } elseif ($path === '/coach/logout' && $post) {
            ca_post_coach_logout();
        } elseif ($path === '/tips' && $post) {
            ca_post_tip();
        } elseif (($path === '/help' || $path === '/privacy') && !$post) {
            ca_page_info(substr($path, 1));
        } elseif (preg_match('#^/kid/(\d+)/card/(\d+)$#', $path, $m) && !$post) {
            ca_page_kid_card((int) $m[1], (int) $m[2]);
        } elseif (preg_match('#^/img/(\d+)$#', $path, $m) && !$post) {
            ca_image((int) $m[1]);
        } else {
            ca_not_found();
        }
    } catch (Throwable $ex) {
        error_log((string) $ex);
        http_response_code(500);
        echo 'Sorry, something went wrong. Please try again in a minute.';
    }
}
