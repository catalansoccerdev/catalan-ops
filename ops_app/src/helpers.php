<?php
declare(strict_types=1);

/** Escape for HTML output. Use for every value printed into a page. */
function e(mixed $v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/', array $query = []): string
{
    $q = array_filter($query, fn($v) => $v !== null && $v !== '');
    return $path . ($q ? '?' . http_build_query($q) : '');
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

function flash(?string $message = null, string $type = 'ok'): ?array
{
    if ($message !== null) {
        $_SESSION['flash'] = ['message' => $message, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

/** Coach area (3 Nov 2026): a token tied to the coach's long-lived area cookie, so pages left open on a phone
 *  for days still work when a button is pressed (the normal one lives in the 12-hour Ops session). */
function coach_csrf_token(): ?string
{
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if ($path !== '/coach' && !str_starts_with($path, '/coach/')) {
        return null;
    }
    $c = (string) ($_COOKIE['coach_pass'] ?? '');
    return $c !== '' ? hash_hmac('sha256', 'coach-csrf', $c) : null;
}

function csrf_token(): string
{
    if (($ct = coach_csrf_token()) !== null) {
        return $ct;
    }
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = $_POST['_csrf'] ?? '';
    $ct = coach_csrf_token();
    if ($ct !== null && is_string($sent) && hash_equals($ct, $sent)) {
        return;
    }
    if (!is_string($sent) || !hash_equals($_SESSION['csrf'] ?? '', $sent)) {
        http_response_code(419);
        exit('Your session expired. Go back, refresh the page and try again.');
    }
}

function input(string $key, mixed $default = null): mixed
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function render(string $view, array $data = [], string $layout = 'layout/app'): void
{
    extract($data, EXTR_SKIP);
    // Pages show live data and personal details: never let the browser show a stale copy.
    if (!headers_sent()) {
        header('Cache-Control: no-store, private');
    }
    ob_start();
    require APP_ROOT . "/views/$view.php";
    $content = ob_get_clean();
    require APP_ROOT . "/views/$layout.php";
}

/**
 * Pages a day-to-day login (Auth::isDaily, e.g. Maki) can't open (23 Dec 2026, Matt: "Maki needs more dailies…
 * we don't need Maki to be able to see anything bigger picture"): reports, retention, wages, the invoice lists and
 * money tools, Admin (except website enquiries and Meta leads) and database updates. A family's own invoices still open.
 */
function access_blocked(string $path): bool
{
    if (!class_exists('Auth', false) || !Auth::user() || !Auth::isDaily()) {
        return false;
    }
    if (preg_match('#^/admin/(web-enquiries|meta)(/|$)#', $path)) {
        return false;
    }
    if ($path === '/invoices' || preg_match('#^/invoices/(dd-export|bulk-pay|smart-debit|batches)(/|$)#', $path)) {
        return true;
    }
    return (bool) preg_match('#^/(reports|retention|wages|admin|setup|paris)(/|$)#', $path);
}

function not_found(): never
{
    http_response_code(404);
    render('errors/404', ['title' => 'Not found']);
    exit;
}

function money(mixed $v): string
{
    return '£' . number_format((float) $v, 2);
}

function fdate(?string $d, string $fmt = 'j M Y'): string
{
    if (!$d || str_starts_with($d, '0000')) {
        return '';
    }
    $t = strtotime($d);
    return $t ? date($fmt, $t) : '';
}

function audit(string $action, ?string $entity = null, ?int $entityId = null, array $details = []): void
{
    Db::insert('audit_log', [
        'user_id' => Auth::id(),
        'action' => $action,
        'entity' => $entity,
        'entity_id' => $entityId,
        'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
    ]);
}

/** Simple pager: returns [offset, perPage, page]. */
function paging(int $perPage = 50): array
{
    $page = max(1, (int) input('page', 1));
    return [($page - 1) * $perPage, $perPage, $page];
}

function pager_links(int $total, int $perPage, int $page, string $path, array $query): string
{
    $pages = (int) ceil($total / $perPage);
    if ($pages <= 1) {
        return '';
    }
    $html = '<nav class="pager">';
    if ($page > 1) {
        $html .= '<a href="' . e(url($path, $query + ['page' => $page - 1])) . '">&larr; Previous</a>';
    }
    $html .= '<span>Page ' . $page . ' of ' . $pages . ' (' . number_format($total) . ')</span>';
    if ($page < $pages) {
        $html .= '<a href="' . e(url($path, $query + ['page' => $page + 1])) . '">Next &rarr;</a>';
    }
    return $html . '</nav>';
}

function related_link(?string $type, ?int $id): string
{
    if (!$type || !$id) {
        return '';
    }
    return match ($type) {
        'family' => '/families/' . $id,
        'child' => '/children/' . $id,
        'programme' => '/classes/' . $id,
        default => '',
    };
}

function status_badge(?string $status): string
{
    $s = strtolower((string) $status);
    $class = match (true) {
        str_contains($s, 'not renewing') => 'warn',
        str_contains($s, 'active'), $s === 'live', $s === 'paid' => 'good',
        str_contains($s, 'lapsed'), str_contains($s, 'canx'), $s === 'not_paid' => 'bad',
        $s === 'pending', $s === 'part_paid', $s === 'new enquiry' => 'warn',
        $s === 'failed' => 'bad', // call outcomes
        $s === 'connected' => 'good',
        $s === 'hot lead' => 'blue',
        $s === 'converted' => 'purple',
        default => 'neutral',
    };
    $label = str_replace('_', ' ', (string) $status);
    return '<span class="badge ' . $class . '">' . e($label) . '</span>';
}

/* ---------- Linking Ops records to 6B refs ---------- */

/** Last 10 digits of a phone column, ignoring spaces and punctuation (SQL snippet). */
function sql_phone10(string $col): string
{
    return "RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE($col, ''), ' ', ''), '-', ''), '(', ''), ')', ''), '+', ''), 10)";
}

/**
 * Before a 6B import creates a family, look for one Ops already has with no CS Ref
 * (made from a website form or by hand) with the same email or phone. If found, give it
 * the 6B ref so the import updates that family instead of creating a duplicate.
 * Returns the id of the family that was linked, or null.
 */
function link_unreffed_family(int $ref, ?string $email, ?string $phone): ?int
{
    if ($ref <= 0 || Db::value('SELECT id FROM families WHERE legacy_id = ?', [$ref])) {
        return null;
    }
    $id = null;
    $how = '';
    $email = strtolower(trim((string) $email));
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $id = Db::value('SELECT id FROM families WHERE legacy_id IS NULL AND (LOWER(email) = ? OR LOWER(email2) = ?) ORDER BY id LIMIT 1', [$email, $email]);
        $how = 'email';
    }
    $digits = preg_replace('/\D+/', '', (string) $phone);
    if (!$id && strlen($digits) >= 10) {
        $last10 = substr($digits, -10);
        $id = Db::value('SELECT id FROM families WHERE legacy_id IS NULL AND (' . sql_phone10('phone') . ' = ? OR ' . sql_phone10('phone2') . ' = ?) ORDER BY id LIMIT 1', [$last10, $last10]);
        $how = 'phone';
    }
    if (!$id) {
        return null;
    }
    Db::run('UPDATE families SET legacy_id = ?, updated_at = NOW() WHERE id = ? AND legacy_id IS NULL', [$ref, $id]);
    audit('family_linked_6b', 'family', (int) $id, ['legacy_id' => $ref, 'matched_on' => $how]);
    return (int) $id;
}

/**
 * Same idea for a child: if the family already has a child with that first name and no
 * 6B ref (e.g. added from a website form), give that child the 6B ref instead of adding another.
 */
function link_unreffed_child(int $ref, ?int $familyId, ?string $firstName): ?int
{
    $firstName = trim((string) $firstName);
    if ($ref <= 0 || !$familyId || $firstName === '' || Db::value('SELECT id FROM children WHERE legacy_id = ?', [$ref])) {
        return null;
    }
    $id = Db::value('SELECT id FROM children WHERE family_id = ? AND legacy_id IS NULL AND LOWER(first_name) = LOWER(?) ORDER BY id LIMIT 1', [$familyId, $firstName]);
    if (!$id) {
        return null;
    }
    Db::run('UPDATE children SET legacy_id = ? WHERE id = ? AND legacy_id IS NULL', [$ref, $id]);
    return (int) $id;
}


/*
 * The test copy (22 Dec 2026): test.ops.catalansoccer.com runs the `test` branch on a copy of the live database, with
 * config.php 'env' => 'test'. There nothing goes out: emails, texts, coach notifications, card payments, Meta and AI
 * calls are refused or written to storage/test_outbox.log instead, and every page shows a TEST COPY banner.
 * Set up and refreshed by cron/testcopy.php.
 */
function ops_is_test(): bool
{
    return config('env') === 'test';
}

/** On the test copy, what would have been sent goes here instead. */
function ops_test_outbox(string $kind, string $to, string $subject, string $body = ''): void
{
    @file_put_contents(APP_ROOT . '/storage/test_outbox.log', date('Y-m-d H:i:s') . " [$kind] to: $to | " . $subject . "\n"
        . ($body !== '' ? mb_substr($body, 0, 4000) . "\n" : '') . "----\n", FILE_APPEND);
}

/** mail(), except on the test copy, where it's only written to the test outbox. */
function ops_mail(string $to, string $subject, string $message, array|string $headers = '', string $params = ''): bool
{
    if (ops_is_test()) {
        $sub = $subject;
        if (preg_match('/^=\?UTF-8\?B\?(.*)\?=$/', $subject, $m)) {
            $sub = (string) base64_decode($m[1]);
        }
        $plain = $message;
        if (preg_match('#^[A-Za-z0-9+/=\r\n]{16,}$#', trim($message)) && ($d = base64_decode(preg_replace('/\s+/', '', $message), true)) !== false && mb_check_encoding($d, 'UTF-8')) {
            $plain = $d; // most Ops emails send their body base64-encoded
        }
        ops_test_outbox('email', $to, $sub, $plain);
        return true;
    }
    return @mail($to, $subject, $message, $headers, $params);
}

/**
 * SQL: a live weekly class that counts towards member numbers (29 Dec 2026, Matt). Real classes start with a code like
 * "M1." or "SU2."; lists such as Paid Lapse, Lapsed Members, New Members and Holding Credits don't, and aren't counted.
 * Same rule as pills_is_real_class() (portal/pills.php) and dc_real_class_sql() (datacheck.php), live classes only.
 */
function real_class_sql(string $p = 'p'): string
{
    return "$p.type = 'class' AND $p.archived = 0 AND $p.status = 'live'
        AND $p.name REGEXP '^[[:space:]]*[A-Za-z]{1,3}[0-9]+[[:space:]]*[.]' AND $p.name NOT REGEXP 'laps|new[[:space:]]*member|holding[[:space:]]*credit'";
}
