<?php
declare(strict_types=1);

/*
 * Dashboard history (20 Nov 2026, Matt): every night at 11:55pm (cron/dash_snapshot.php) each member of staff's
 * dashboard is saved exactly as it looked. Ben (anyone who can see other dashboards) gets "< previous day / next day >"
 * on every dashboard to look back and compare with today. Live dashboards are unchanged.
 */

function dash_snap_table(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    Db::run("CREATE TABLE IF NOT EXISTS dash_snapshots (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, day DATE NOT NULL, taken_at DATETIME NOT NULL,
        html MEDIUMTEXT NOT NULL, UNIQUE KEY uq_dash_snap (user_id, day)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** The past day asked for (?day=YYYY-MM-DD), if this person may look back; null for today. */
function dash_past_day(): ?string
{
    $d = (string) input('day', '');
    if (!dash_can_view_others() || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || $d >= date('Y-m-d')) {
        return null;
    }
    return $d;
}

function dash_snap_first(int $uid): ?string
{
    dash_snap_table();
    $d = Db::value('SELECT MIN(day) FROM dash_snapshots WHERE user_id = ?', [$uid]);
    return $d ? (string) $d : null;
}

/** A saved dashboard for a past day. */
function dash_past(int $uid, string $day): void
{
    dash_snap_table();
    $u = Db::one('SELECT id, name FROM users WHERE id = ?', [$uid]) ?? not_found();
    $snap = Db::one('SELECT * FROM dash_snapshots WHERE user_id = ? AND day = ?', [$uid, $day]);
    $staffList = Db::all('SELECT id, name, dash_preset FROM users WHERE active = 1 ORDER BY name');
    $isMe = $uid === Auth::id();
    render('mydash/past', ['u' => $u, 'snap' => $snap, 'pastDay' => $day, 'staffList' => $staffList, 'isMe' => $isMe,
        'title' => ($isMe ? 'My dashboard' : $u['name'] . '\'s dashboard') . ' · ' . fdate($day, 'j M')]);
}

/** Save one person's dashboard as it looks now (run in its own process: the logged-in user is cached per process). */
function dash_snapshot_user(int $uid): bool
{
    dash_snap_table();
    $_SESSION['user_id'] = $uid;
    if (!Auth::user()) {
        return false;
    }
    ob_start();
    try {
        dashboard();
    } finally {
        $h = (string) ob_get_clean();
    }
    $a = strpos($h, '<main>');
    $b = strrpos($h, '</main>');
    if ($a === false || $b === false || $b <= $a) {
        return false;
    }
    $inner = substr($h, $a + 6, $b - $a - 6);
    $inner = (string) preg_replace('#<div class="flash[^"]*">.*?</div>#s', '', $inner, 1);
    $inner = (string) preg_replace('#<nav class="dash-daynav.*?</nav>#s', '', $inner);
    Db::run('INSERT INTO dash_snapshots (user_id, day, taken_at, html) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE taken_at = VALUES(taken_at), html = VALUES(html)',
        [$uid, date('Y-m-d'), date('Y-m-d H:i:s'), $inner]);
    return true;
}

/** Everyone's dashboard, each in its own process. */
function dash_snapshot_all(): array
{
    dash_snap_table();
    $out = [];
    foreach (Db::all('SELECT id, name FROM users WHERE active = 1') as $u) {
        $r = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(APP_ROOT . '/cron/dash_snapshot.php') . ' ' . (int) $u['id'] . ' 2>&1');
        $out[$u['name']] = trim($r) === 'ok' ? 'ok' : mb_substr(trim($r), 0, 200);
    }
    // keep a year
    Db::run('DELETE FROM dash_snapshots WHERE day < ?', [date('Y-m-d', strtotime('-400 days'))]);
    return $out;
}
