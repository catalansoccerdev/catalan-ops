<?php
declare(strict_types=1);

/*
 * Coach activity (3 Nov 2026). The coach area needs each coach's personal PIN (My shifts sign-in), so every page
 * they open and everything they submit is logged against them. Office staff signed in to Ops aren't logged.
 *   GET /staffing/coach-activity            all coaches over a date range
 *   GET /staffing/coach-activity?staff=ID   one coach's timeline
 */

function coach_activity_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS coach_activity (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        staff_id INT UNSIGNED NOT NULL,
        at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        method VARCHAR(6) NOT NULL DEFAULT 'GET',
        path VARCHAR(190) NOT NULL,
        ip VARCHAR(45) NULL,
        INDEX idx_ca_staff (staff_id, at),
        INDEX idx_ca_at (at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** Record this request for a signed-in coach. Repeat views of the same page within 2 minutes are skipped. */
function coach_activity_log(array $me, ?string $path = null): void
{
    try {
        coach_activity_table();
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $path = mb_substr($path ?? (string) ($_SERVER['REQUEST_URI'] ?? ''), 0, 190);
        if ($method === 'GET' && Db::value('SELECT id FROM coach_activity WHERE staff_id = ? AND path = ? AND at > NOW() - INTERVAL 2 MINUTE LIMIT 1', [(int) $me['id'], $path])) {
            return;
        }
        Db::insert('coach_activity', ['staff_id' => (int) $me['id'], 'method' => $method, 'path' => $path, 'ip' => mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);
    } catch (Throwable $ex) {
        error_log('coach_activity_log: ' . $ex->getMessage());
    }
}

/** A readable description of a logged request. */
function coach_activity_label(string $method, string $path): array
{
    static $cache = [];
    $p = (string) parse_url($path, PHP_URL_PATH);
    parse_str((string) parse_url($path, PHP_URL_QUERY), $q);
    $name = function (string $sql, int $id) use (&$cache): string {
        return $cache[$sql . $id] ??= (string) (Db::value($sql, [$id]) ?: '#' . $id);
    };
    if (preg_match('#^/coach/sessions/(\d+)#', $p, $m)) {
        return ['Session plan', $name('SELECT title FROM coaching_sessions WHERE id = ?', (int) $m[1])];
    }
    if (preg_match('#^/coach/topics/(\d+)#', $p, $m)) {
        return ['Session topic', $name('SELECT name FROM session_topics WHERE id = ?', (int) $m[1])];
    }
    if (preg_match('#^/coach/registers/(\d+)#', $p, $m)) {
        return [$method === 'POST' ? 'Submitted register' : 'Opened register', $name('SELECT name FROM programmes WHERE id = ?', (int) $m[1]) . (!empty($q['d']) ? ' · ' . fdate((string) $q['d'], 'D j M') : (!empty($q['date']) ? ' · ' . fdate((string) $q['date'], 'D j M') : ''))];
    }
    $map = [
        '/coach' => ['Home', 'Session plans'], '/coach/registers' => ['Registers', 'List'], '/coach/rota' => ['Rota', 'Grid / list'],
        '/coach/gaps' => ['Rota', 'Gaps'], '/coach/technique' => ['Technique guides', ''], '/coach/me' => ['My shifts', ''],
        '/coach/me/checkin' => ['Checked in', ''], '/coach/me (signed in)' => ['Signed in', ''], '/coach/me/out' => ['Signed out', ''], '/coach/me/invoice' => ['Created invoice', ''], '/coach/offer' => ['Offered to cover', ''],
    ];
    if (str_starts_with($p, '/coach/technique')) {
        return ['Technique guides', trim(substr($p, 16), '/') ?: (string) ($q['g'] ?? $q['id'] ?? '')];
    }
    if (preg_match('#^/coach/offer/\d+/withdraw#', $p)) {
        return ['Withdrew cover offer', ''];
    }
    return $map[$p] ?? [$method === 'POST' ? 'Action' : 'Page', $p];
}

/** GET /staffing/coach-activity */
function coach_activity_report(): void
{
    Auth::require();
    coach_activity_table();
    if (function_exists('rota_checkin_ready')) {
        rota_checkin_ready();
    }
    $from = (string) input('from', '');
    $to = (string) input('to', '');
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : date('Y-m-d', strtotime('-13 days'));
    $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $to : date('Y-m-d');
    $staffId = (int) input('staff', 0);
    $yesterday = min($to, date('Y-m-d', strtotime('-1 day')));

    if ($staffId) {
        $staff = Db::one('SELECT id, name FROM staff WHERE id = ?', [$staffId]) ?? not_found();
        $rows = Db::all('SELECT * FROM coach_activity WHERE staff_id = ? AND at BETWEEN ? AND ? ORDER BY at DESC LIMIT 1000', [$staffId, "$from 00:00:00", "$to 23:59:59"]);
        foreach ($rows as $i => $r) {
            [$rows[$i]['what'], $rows[$i]['detail']] = coach_activity_label((string) $r['method'], (string) $r['path']);
        }
        $registers = Db::all(
            "SELECT r.shift_date, r.start_time, p.id AS pid, p.name, s.submitted_at, s.source, s.coach_name, s.no_session
             FROM rota_shifts r JOIN programmes p ON p.id = r.programme_id LEFT JOIN rota_weeks w ON w.week_start = r.week_start
             LEFT JOIN sessions s ON s.programme_id = r.programme_id AND s.session_date = r.shift_date
             WHERE r.staff_id = ? AND r.role = 'lead' AND r.status = 'planned' AND r.shift_date BETWEEN ? AND ? AND (w.status IS NULL OR w.status <> 'draft')
             ORDER BY r.shift_date DESC, r.start_time",
            [$staffId, $from, $to]
        );
        render('staff/coach_activity_one', compact('staff', 'rows', 'registers', 'from', 'to') + ['title' => 'Coach activity · ' . $staff['name']]);
        return;
    }

    $coaches = Db::all(
        "SELECT s.id, s.name, s.coach_pin_hash IS NOT NULL AS has_pin, s.checkin_exempt
         FROM staff s WHERE s.active = 1 AND (s.coach_pin_hash IS NOT NULL OR EXISTS (SELECT 1 FROM rota_shifts r WHERE r.staff_id = s.id AND r.shift_date BETWEEN ? AND ?))
         ORDER BY s.name",
        [$from, $to]
    );
    foreach ($coaches as $i => $c) {
        $id = (int) $c['id'];
        $a = Db::one(
            "SELECT MAX(at) AS last_seen, SUM(method = 'GET') AS views, COUNT(DISTINCT DATE(at)) AS days,
                    COUNT(DISTINCT CASE WHEN path LIKE '/coach/sessions/%' THEN path END) AS plans,
                    COUNT(DISTINCT CASE WHEN path LIKE '/coach/technique%' AND path <> '/coach/technique' THEN path END) AS guides,
                    SUM(method = 'POST' AND path LIKE '/coach/registers/%') AS regs_posted,
                    SUM(method = 'POST' AND path = '/coach/offer') AS offers
             FROM coach_activity WHERE staff_id = ? AND at BETWEEN ? AND ?",
            [$id, "$from 00:00:00", "$to 23:59:59"]
        );
        $coaches[$i]['last_ever'] = Db::value('SELECT MAX(at) FROM coach_activity WHERE staff_id = ?', [$id]);
        $reg = Db::one(
            "SELECT COUNT(*) AS due, SUM(s.id IS NOT NULL) AS done,
                    SUM(s.id IS NOT NULL AND s.source = 'coach' AND s.submitted_at IS NOT NULL AND DATE(s.submitted_at) > r.shift_date) AS late
             FROM rota_shifts r LEFT JOIN rota_weeks w ON w.week_start = r.week_start
             LEFT JOIN sessions s ON s.programme_id = r.programme_id AND s.session_date = r.shift_date
             WHERE r.staff_id = ? AND r.role = 'lead' AND r.status = 'planned' AND r.programme_id IS NOT NULL
               AND r.shift_date BETWEEN ? AND ? AND (w.status IS NULL OR w.status <> 'draft')",
            [$id, $from, $yesterday]
        );
        $chk = Db::one(
            "SELECT COUNT(DISTINCT r.shift_date) AS days, COUNT(DISTINCT CASE WHEN r.checked_in_at IS NOT NULL THEN r.shift_date END) AS checked
             FROM rota_shifts r LEFT JOIN rota_weeks w ON w.week_start = r.week_start
             WHERE r.staff_id = ? AND r.status = 'planned' AND r.shift_date BETWEEN ? AND ? AND (w.status IS NULL OR w.status <> 'draft')",
            [$id, max($from, '2026-11-03'), min($to, date('Y-m-d'))]
        );
        $coaches[$i] += ['a' => $a, 'reg' => $reg, 'chk' => $chk];
    }
    render('staff/coach_activity', compact('coaches', 'from', 'to') + ['title' => 'Coach activity']);
}
