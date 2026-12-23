<?php
declare(strict_types=1);

/*
 * Rota, part 2 (26 Oct 2026): building the week, cover, publishing to coaches, coaches' own shifts and pay,
 * and checking coach invoices against the rota.
 *   - Build week (button): lead = the coach named in each class's name (e.g. "... Charlie P2 NINO"), assistants carried
 *     over from the last time that class was on the rota. Anyone booked off (Staff > Holidays & sickness) goes in as
 *     "needs cover". Built weeks start as a draft; Publish shows them to coaches.
 *   - Cover: on any name in the grid, "Off / find cover" marks them off (not paid) and puts the cover coach in their place.
 *   - Coach area (/coach/rota): the published grid for everyone with the coach PIN, no pay shown.
 *     /coach/me: each coach's own shifts and pay, behind their personal PIN (set on their staff page).
 *   - Wages > Invoice check: each coach's sessions and pay for the month from the rota against what they invoiced.
 */

const ROTA_COVER_REASONS = ['sickness' => 'Off sick', 'holiday' => 'On holiday', 'other' => 'Off', 'swap' => 'Swapped'];
const COACH_ME_COOKIE = 'cl_me';
const COACH_ME_DAYS = 365;

function rotaplus_tables(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS rota_weeks (
        week_start DATE NOT NULL PRIMARY KEY,
        status VARCHAR(10) NOT NULL DEFAULT 'draft',
        built_at DATETIME NULL, built_by INT UNSIGNED NULL,
        published_at DATETIME NULL, published_by INT UNSIGNED NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    Db::run("CREATE TABLE IF NOT EXISTS coach_invoices (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        staff_id INT UNSIGNED NOT NULL,
        month CHAR(7) NOT NULL,
        amount DECIMAL(8,2) NOT NULL,
        ref VARCHAR(60) NULL,
        note VARCHAR(255) NULL,
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_coach_invoice (staff_id, month)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $cols = array_column(Db::all('SHOW COLUMNS FROM staff'), 'Field');
    if (!in_array('coach_pin_hash', $cols, true)) {
        Db::run('ALTER TABLE staff ADD COLUMN coach_pin_hash VARCHAR(255) NULL');
    }
    $ready = true;
}

/** draft | published | null (no row: weeks from before this existed count as published). */
function rota_week_status(string $week): ?string
{
    rotaplus_tables();
    $s = Db::value('SELECT status FROM rota_weeks WHERE week_start = ?', [$week]);
    return $s === false || $s === null ? null : (string) $s;
}

function rota_week_visible_to_coaches(string $week): bool
{
    return rota_week_status($week) !== 'draft';
}

/** The coach named in a class name: "M1. 4.30 Monday (Sep-Dec 2026) Ollie2 P1 MINI" -> staff id. */
function rota_class_coach(string $name, array $idx): ?int
{
    $rest = preg_match('/\)\s*(.*)$/', $name, $m) ? $m[1] : (preg_match('/\d{4}\s+(.*)$/', $name, $m) ? $m[1] : '');
    $rest = preg_replace('/\b(SP|P\d{1,3}|NINOS?|SUPER|MINI|MAESTROS?|TOTS)\b|[\/,]/i', ' ', $rest);
    $rest = trim(preg_replace('/\s+/', ' ', (string) $rest));
    if ($rest === '') {
        return null;
    }
    $words = explode(' ', $rest);
    for ($n = count($words); $n >= 1; $n--) {
        $k = RotaImport::key(implode(' ', array_slice($words, 0, $n)));
        if (isset($idx[$k])) {
            return $idx[$k];
        }
    }
    return null;
}

/** Live classes that run on each day of the week: [date => [programme rows]]. */
function rota_week_classes(string $week): array
{
    $out = [];
    $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
    $rows = Db::all("SELECT * FROM programmes WHERE archived = 0 AND type = 'class' AND status = 'live' AND name NOT LIKE '%holding credit%' AND name NOT LIKE '%lapse%'");
    for ($i = 0; $i < 7; $i++) {
        $date = date('Y-m-d', strtotime("$week +$i days"));
        if (function_exists('class_closed') && class_closed($date)) {
            continue; // camp week / closed day: no classes
        }
        foreach ($rows as $p) {
            $day = strtolower(trim((string) $p['day_of_week']));
            if (!in_array($day, $days, true)) {
                $day = '';
                foreach ($days as $d) {
                    if (stripos((string) $p['name'], $d) !== false) {
                        $day = $d;
                        break;
                    }
                }
            }
            if ($day !== $days[$i]) {
                continue;
            }
            if (($p['starts_on'] && $p['starts_on'] > $date) || ($p['ends_on'] && $p['ends_on'] < $date)) {
                continue;
            }
            $out[$date][] = $p;
        }
    }
    return $out;
}

/** POST /rota/build — build a week's rota from the classes. Returns to the rota page. */
function rota_build_week(): void
{
    Auth::requireAdmin();
    rotaplus_tables();
    $week = week_monday((string) input('w', ''));
    [$added, $cover, $noLead] = rota_build_core($week);
    audit('rota.build', null, null, ['week' => $week, 'added' => $added, 'needs_cover' => $cover, 'no_lead' => count($noLead)]);
    flash("Built the week: $added sessions added" . ($cover ? ", $cover need cover (booked off)" : '') . ($noLead ? ', ' . count($noLead) . ' classes have no lead coach (listed below)' : '')
        . '. It is a draft: coaches see it once you press Publish.', ($cover || $noLead) ? 'bad' : 'ok');
    redirect('/rota?w=' . $week);
}

/** Build one week from the classes (keeps anyone already on it). Returns [added, needs cover, classes with no lead]. */
function rota_build_core(string $week): array
{
    rotaplus_tables();
    $staff = [];
    foreach (Db::all('SELECT * FROM staff') as $s) {
        $staff[(int) $s['id']] = $s;
    }
    $idx = RotaImport::staffIndex();
    $leave = function_exists('leave_between') ? leave_between($week, date('Y-m-d', strtotime("$week +6 days"))) : [];
    $ins = function (array $row) {
        return Db::run(
            'INSERT IGNORE INTO rota_shifts (week_start, shift_date, start_time, pitch, programme_id, staff_id, role, rate, status, note, source, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$row['week'], $row['date'], $row['time'], $row['pitch'], $row['pid'], $row['sid'], $row['role'], $row['rate'], $row['status'], $row['note'], 'copy', Auth::id()]
        )->rowCount();
    };
    $added = 0;
    $cover = 0;
    $noLead = [];
    foreach (rota_week_classes($week) as $date => $classes) {
        foreach ($classes as $p) {
            $slot = class_slot($p);
            if (!$slot) {
                continue;
            }
            // Only fill classes that are completely empty: anyone already on it (or marked off) means it's been set up, so leave it alone
            if ((int) Db::value('SELECT COUNT(*) FROM rota_shifts WHERE shift_date = ? AND (programme_id = ? OR (start_time = ? AND pitch = ?))',
                [$date, (int) $p['id'], $slot['time'], mb_substr((string) $slot['pitch'], 0, 10)])) {
                continue;
            }
            // Last time this class was on the rota
            $lastWeek = Db::value("SELECT MAX(week_start) FROM rota_shifts WHERE programme_id = ? AND week_start < ?", [(int) $p['id'], $week]);
            $last = $lastWeek ? Db::all("SELECT * FROM rota_shifts WHERE programme_id = ? AND week_start = ?", [(int) $p['id'], $lastWeek]) : [];
            $lead = rota_class_coach((string) $p['name'], $idx);
            if (!$lead) {
                foreach ($last as $r) {
                    if ($r['role'] === 'lead' && $r['status'] === 'planned' && !str_starts_with((string) $r['note'], 'Cover for')) {
                        $lead = (int) $r['staff_id'];
                        break;
                    }
                }
            }
            $people = [];
            if ($lead && !empty($staff[$lead]['active'])) {
                $people[$lead] = 'lead';
            } else {
                $noLead[] = $p['name'];
            }
            foreach ($last as $r) {
                $sid = (int) $r['staff_id'];
                if ($r['role'] === 'assistant' && !isset($people[$sid]) && !empty($staff[$sid]['active']) && !str_starts_with((string) $r['note'], 'Cover for')) {
                    $people[$sid] = 'assistant';
                }
            }
            foreach ($people as $sid => $role) {
                $off = function_exists('leave_covering') ? leave_covering($leave, $sid, $date) : null;
                $n = $ins(['week' => $week, 'date' => $date, 'time' => $slot['time'], 'pitch' => mb_substr((string) $slot['pitch'], 0, 10), 'pid' => (int) $p['id'],
                    'sid' => $sid, 'role' => $role, 'rate' => staff_rate($staff[$sid], $role),
                    'status' => $off ? 'absent' : 'planned', 'note' => $off ? (ROTA_COVER_REASONS[$off['kind']] ?? 'Off') . ' – needs cover' : null]);
                $added += $n;
                $cover += ($n && $off) ? 1 : 0;
            }
        }
    }
    Db::run("INSERT INTO rota_weeks (week_start, status, built_at, built_by) VALUES (?, 'draft', NOW(), ?)
             ON DUPLICATE KEY UPDATE built_at = NOW(), built_by = VALUES(built_by)", [$week, Auth::id()]);
    return [$added, $cover, $noLead];
}

/** POST /rota/publish — show (or hide again) a week on the coaches' rota. */
function rota_publish(): void
{
    Auth::requireAdmin();
    rotaplus_tables();
    $week = week_monday((string) input('w', ''));
    $draft = input('draft') === '1';
    Db::run("INSERT INTO rota_weeks (week_start, status, published_at, published_by) VALUES (?, ?, NOW(), ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status), published_at = NOW(), published_by = VALUES(published_by)", [$week, $draft ? 'draft' : 'published', Auth::id()]);
    audit($draft ? 'rota.unpublish' : 'rota.publish', null, null, ['week' => $week]);
    flash($draft ? 'Hidden from coaches again (draft).' : 'Published: coaches can see this week in the coach area. Changes you make now show straight away.');
    redirect('/rota?w=' . $week);
}

/** Who is free for a session: active, not already working at that time, not booked off. [id => name] */
function rota_free_staff(string $date, string $time, array $leave): array
{
    $busy = array_flip(array_map('intval', array_column(Db::all("SELECT staff_id FROM rota_shifts WHERE shift_date = ? AND start_time = ? AND status = 'planned'", [$date, $time]), 'staff_id')));
    $out = [];
    foreach (Db::all('SELECT id, name, pay_type FROM staff WHERE active = 1 ORDER BY name') as $s) {
        $sid = (int) $s['id'];
        if (isset($busy[$sid]) || (function_exists('leave_covering') && leave_covering($leave, $sid, $date))) {
            continue;
        }
        $out[$sid] = $s['name'] . ($s['pay_type'] === 'trial' ? ' (trial)' : '');
    }
    return $out;
}

/** For the rota page: free people per day+time, for the cover pickers. [date|time => [id => name]] */
function rota_free_by_slot(string $week, array $shifts): array
{
    $leave = function_exists('leave_between') ? leave_between($week, date('Y-m-d', strtotime("$week +6 days"))) : [];
    $out = [];
    foreach ($shifts as $r) {
        $k = $r['shift_date'] . '|' . $r['start_time'];
        if (!isset($out[$k])) {
            $out[$k] = rota_free_staff((string) $r['shift_date'], (string) $r['start_time'], $leave);
        }
    }
    return $out;
}

/** POST /rota/shifts/{id}/cover — take someone off a session (not paid) and put the cover coach in their place. */
function rota_cover(int $id): void
{
    Auth::requireAdmin();
    $r = Db::one('SELECT r.*, s.name FROM rota_shifts r JOIN staff s ON s.id = r.staff_id WHERE r.id = ?', [$id]) ?? not_found();
    $back = '/rota?w=' . $r['week_start'] . '#d-' . $r['shift_date'];
    $err = (string) input('reason', '') === 'error'; // "On in error": remove them completely, no record left
    $reason = (string) input('reason', 'other');
    $reason = isset(ROTA_COVER_REASONS[$reason]) ? $reason : 'other';
    $cover = (int) input('cover_id', 0) ? Db::one('SELECT * FROM staff WHERE id = ? AND active = 1', [(int) input('cover_id', 0)]) : null;
    if ($cover && (int) $cover['id'] === (int) $r['staff_id']) {
        $cover = null;
    }
    if ($cover && Db::value("SELECT COUNT(*) FROM rota_shifts WHERE shift_date = ? AND start_time = ? AND staff_id = ? AND status = 'planned'", [$r['shift_date'], $r['start_time'], $cover['id']])) {
        flash($cover['name'] . ' is already working at that time.', 'bad');
        redirect($back);
    }
    $label = ROTA_COVER_REASONS[$reason];
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        if ($err) {
            Db::run('DELETE FROM rota_shifts WHERE id = ?', [$id]);
        } else {
            Db::run("UPDATE rota_shifts SET status = 'absent', note = ? WHERE id = ?", [mb_substr($label . ($cover ? ' – covered by ' . $cover['name'] : ' – needs cover'), 0, 255), $id]);
        }
        if ($cover) {
            $existing = Db::one('SELECT id FROM rota_shifts WHERE shift_date = ? AND start_time = ? AND pitch = ? AND staff_id = ?', [$r['shift_date'], $r['start_time'], $r['pitch'], $cover['id']]);
            if ($existing) {
                Db::run("UPDATE rota_shifts SET status = 'planned', role = ?, rate = ?, note = ? WHERE id = ?",
                    [$r['role'], staff_rate($cover, $r['role']), ($err ? null : 'Cover for ' . $r['name']), $existing['id']]);
            } else {
                Db::insert('rota_shifts', ['week_start' => $r['week_start'], 'shift_date' => $r['shift_date'], 'start_time' => $r['start_time'], 'pitch' => $r['pitch'],
                    'programme_id' => $r['programme_id'], 'staff_id' => (int) $cover['id'], 'role' => $r['role'], 'rate' => staff_rate($cover, $r['role']),
                    'note' => ($err ? null : 'Cover for ' . $r['name']), 'source' => 'manual', 'created_by' => Auth::id()]);
            }
        }
        // Holidays and sickness also go on the leave list (one day), unless already there
        if (in_array($reason, ['sickness', 'holiday'], true)
            && !Db::value('SELECT COUNT(*) FROM staff_leave WHERE staff_id = ? AND starts_on <= ? AND ends_on >= ?', [$r['staff_id'], $r['shift_date'], $r['shift_date']])) {
            Db::insert('staff_leave', ['staff_id' => (int) $r['staff_id'], 'starts_on' => $r['shift_date'], 'ends_on' => $r['shift_date'], 'kind' => $reason,
                'note' => 'From the rota', 'created_by' => Auth::id()]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        flash('Could not change it: ' . $ex->getMessage(), 'bad');
        redirect($back);
    }
    audit('rota.cover', 'rota_shift', $id, ['off' => $r['name'], 'reason' => $reason, 'cover' => $cover['name'] ?? null]);
    if ($err) {
        flash($r['name'] . ' taken off ' . fdate($r['shift_date'], 'D j M') . ' ' . time_label($r['start_time']) . ' (on in error, removed)' . ($cover ? '. ' . $cover['name'] . ' is on instead.' : '.'));
        redirect($back);
    }
    flash($r['name'] . ' off ' . fdate($r['shift_date'], 'D j M') . ' ' . time_label($r['start_time']) . ' (' . strtolower($label) . ', not paid)'
        . ($cover ? '. ' . $cover['name'] . ' is covering.' : '. Still needs cover.'), $cover ? 'ok' : 'bad');
    redirect($back);
}

/* ---------- Coach area: the published rota, and each coach's own shifts and pay ---------- */

/** GET /coach/rota */
function coach_rota(): void
{
    sesscat_coach_require();
    rotaplus_tables();
    $week = week_monday((string) input('w', date('Y-m-d')));
    $visible = rota_week_visible_to_coaches($week);
    $shifts = $visible ? Db::all(
        "SELECT r.shift_date, r.start_time, r.pitch, r.role, r.status, r.note, s.name AS staff_name, p.name AS class_name
         FROM rota_shifts r JOIN staff s ON s.id = r.staff_id LEFT JOIN programmes p ON p.id = r.programme_id
         WHERE r.week_start = ? ORDER BY r.shift_date, r.start_time, r.pitch + 0, r.pitch, r.role = 'assistant', s.name",
        [$week]
    ) : [];
    $grid = [];
    foreach ($shifts as $r) {
        $slot = &$grid[$r['shift_date']][$r['start_time'] . '|' . $r['pitch']];
        $slot = $slot ?? ['time' => $r['start_time'], 'pitch' => $r['pitch'], 'class' => null, 'people' => []];
        $slot['class'] = $slot['class'] ?? $r['class_name'];
        $slot['people'][] = $r;
        unset($slot);
    }
    render('sessioncat/coach_rota', ['week' => $week, 'grid' => $grid, 'visible' => $visible, 'me' => coach_me(), 'title' => 'Rota', 'coachTab' => 'rota'], 'layout/coach');
}

function coach_me_value(array $s, int $exp): string
{
    return $s['id'] . '.' . $exp . '.' . hash_hmac('sha256', 'me|' . $s['id'] . '|' . $exp, (string) $s['coach_pin_hash']);
}

/** The coach signed in with their personal PIN on this phone, or null. */
function coach_me(): ?array
{
    rotaplus_tables();
    $c = (string) ($_COOKIE[COACH_ME_COOKIE] ?? '');
    $p = explode('.', $c);
    if (count($p) !== 3 || (int) $p[1] < time()) {
        return null;
    }
    $s = Db::one('SELECT * FROM staff WHERE id = ? AND active = 1 AND coach_pin_hash IS NOT NULL', [(int) $p[0]]);
    return $s && hash_equals(coach_me_value($s, (int) $p[1]), $c) ? $s : null;
}

function coach_me_cookie(string $value, int $expires): void
{
    $secure = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    setcookie(COACH_ME_COOKIE, $value, ['expires' => $expires, 'path' => '/coach', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
}

/** GET /coach/me — my shifts and pay (personal PIN). */
function coach_me_page(): void
{
    sesscat_coach_require(false);
    rotaplus_tables();
    $me = coach_me();
    if (!$me) {
        $coaches = Db::all('SELECT id, name FROM staff WHERE active = 1 AND coach_pin_hash IS NOT NULL ORDER BY name');
        render('sessioncat/coach_me_login', ['coaches' => $coaches, 'error' => null, 'title' => 'My shifts', 'coachTab' => 'me'], 'layout/coach');
        return;
    }
    if (function_exists('onb_gate')) {
        onb_gate($me);
    }
    if (function_exists('coach_activity_log')) {
        coach_activity_log($me);
    }
    $month = preg_match('/^\d{4}-\d{2}$/', (string) input('m', '')) ? (string) input('m') : date('Y-m');
    $from = "$month-01";
    $to = date('Y-m-t', strtotime($from));
    $shifts = Db::all(
        "SELECT r.*, p.name AS class_name, w.status AS week_status FROM rota_shifts r LEFT JOIN programmes p ON p.id = r.programme_id
         LEFT JOIN rota_weeks w ON w.week_start = r.week_start
         WHERE r.staff_id = ? AND r.shift_date BETWEEN ? AND ? AND (w.status IS NULL OR w.status <> 'draft') ORDER BY r.shift_date DESC, r.start_time DESC",
        [(int) $me['id'], $from, $to]
    );
    $done = array_filter($shifts, fn($r) => $r['status'] === 'planned');
    $pay = array_sum(array_map(fn($r) => (float) $r['rate'], $done));
    $extras = function_exists('staff_extras_between') ? staff_extras_between((int) $me['id'], $from, $to) : [];
    $pay += array_sum(array_map(fn($x) => (float) $x['amount'], $extras));
    // Earned so far (sessions up to today) and a forecast for the whole month (29 Oct 2026)
    $today = date('Y-m-d');
    $soFar = array_sum(array_map(fn($r) => (float) $r['rate'], array_filter($done, fn($r) => $r['shift_date'] <= $today)))
        + array_sum(array_map(fn($x) => (float) $x['amount'], array_filter($extras, fn($x) => $x['paid_for'] <= $today)));
    // Weeks of the month with nothing on the rota yet (and not closed): estimate them at this coach's average week
    $estWeeks = 0;
    for ($w = week_monday($from); $w <= $to; $w = date('Y-m-d', strtotime("$w +7 days"))) {
        if ($w < week_monday($today) || (int) Db::value('SELECT COUNT(*) FROM rota_shifts WHERE week_start = ?', [$w])) {
            continue;
        }
        $open = 0;
        for ($d = 0; $d < 7; $d++) {
            $day = date('Y-m-d', strtotime("$w +$d days"));
            if ($day >= $from && $day <= $to && !(function_exists('class_closed') && class_closed($day))) {
                $open++;
            }
        }
        $estWeeks += $open / 7;
    }
    $avgWeek = 0.0;
    if ($estWeeks > 0) {
        $recent = Db::all("SELECT r.week_start, SUM(r.rate) AS p FROM rota_shifts r LEFT JOIN rota_weeks w ON w.week_start = r.week_start
            WHERE r.staff_id = ? AND r.status = 'planned' AND r.shift_date BETWEEN ? AND ? AND (w.status IS NULL OR w.status <> 'draft') GROUP BY r.week_start",
            [(int) $me['id'], date('Y-m-d', strtotime('-42 days')), date('Y-m-d', strtotime('+42 days'))]);
        $avgWeek = $recent ? array_sum(array_map(fn($r) => (float) $r['p'], $recent)) / count($recent) : 0.0;
    }
    $forecast = round($pay + $avgWeek * $estWeeks, 2);
    render('sessioncat/coach_me', ['me' => $me, 'month' => $month, 'shifts' => $shifts, 'count' => count($done),
        'lead' => count(array_filter($done, fn($r) => $r['role'] === 'lead')), 'pay' => $pay, 'extras' => $extras,
        'soFar' => $soFar, 'forecast' => $forecast, 'estWeeks' => $estWeeks, 'title' => 'My shifts', 'coachTab' => 'me'], 'layout/coach');
}

/** POST /coach/me — sign in with name + personal PIN. */
function coach_me_login(): void
{
    sesscat_coach_require(false);
    rotaplus_tables();
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $recent = (int) Db::value("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND email = 'coach-me' AND attempted_at > NOW() - INTERVAL 15 MINUTE", [$ip]);
    $s = Db::one('SELECT * FROM staff WHERE id = ? AND active = 1 AND coach_pin_hash IS NOT NULL', [(int) input('staff_id', 0)]);
    $pin = preg_replace('/\D+/', '', (string) input('pin', ''));
    $error = null;
    if ($recent >= 8) {
        $error = 'Too many tries. Wait 15 minutes and try again.';
    } elseif (!$s || !password_verify($pin, (string) $s['coach_pin_hash'])) {
        Db::insert('login_attempts', ['ip' => $ip, 'email' => 'coach-me']);
        $error = 'That name and PIN don\'t match.';
    }
    if ($error) {
        $coaches = Db::all('SELECT id, name FROM staff WHERE active = 1 AND coach_pin_hash IS NOT NULL ORDER BY name');
        render('sessioncat/coach_me_login', ['coaches' => $coaches, 'error' => $error, 'title' => 'My shifts', 'coachTab' => 'me'], 'layout/coach');
        return;
    }
    $exp = time() + COACH_ME_DAYS * 86400;
    coach_me_cookie(coach_me_value($s, $exp), $exp);
    if (function_exists('coach_activity_log')) {
        coach_activity_log($s, '/coach/me (signed in)');
    }
    redirect('/coach/me');
}

/** POST /coach/me/out */
function coach_me_logout(): void
{
    coach_me_cookie('', time() - 3600);
    redirect('/coach/me');
}

/** POST /staff/{id}/coach-pin — give a coach a new personal PIN (shown once). */
function staff_coach_pin(int $id): void
{
    Auth::requireAdmin();
    rotaplus_tables();
    $s = staff_or_404($id);
    if (input('clear') === '1') {
        Db::run('UPDATE staff SET coach_pin_hash = NULL WHERE id = ?', [$id]);
        audit('staff.coach_pin_cleared', 'staff', $id);
        flash($s['name'] . ' can no longer sign in to My shifts.');
        redirect("/staff/$id");
    }
    $want = preg_replace('/\D+/', '', (string) input('pin', ''));
    if ($want !== '' && (strlen($want) < 4 || strlen($want) > 8)) {
        flash('A PIN is 4 to 8 numbers.', 'bad');
        redirect("/staff/$id");
    }
    $pin = $want !== '' ? $want : (string) random_int(1000, 9999);
    Db::run('UPDATE staff SET coach_pin_hash = ? WHERE id = ?', [password_hash($pin, PASSWORD_DEFAULT), $id]);
    audit('staff.coach_pin_set', 'staff', $id);
    flash($s['name'] . "'s personal PIN is $pin. Send it to them now: it won't be shown again. They use it under My shifts in the coach area.");
    redirect("/staff/$id");
}

/* ---------- Coach invoices against the rota ---------- */

/** GET /wages/invoices?m=2026-10 */
function wages_invoices(): void
{
    require_coach_invoices();
    rotaplus_tables();
    $month = preg_match('/^\d{4}-\d{2}$/', (string) input('m', '')) ? (string) input('m') : date('Y-m', strtotime('first day of last month'));
    $from = "$month-01";
    $to = date('Y-m-t', strtotime($from));
    $rows = Db::all(
        "SELECT s.id, s.name, s.pay_type,
            SUM(r.status = 'planned') AS sessions, SUM(r.status = 'planned' AND r.role = 'lead') AS leads,
            SUM(CASE WHEN r.status = 'planned' THEN COALESCE(r.rate, 0) ELSE 0 END) AS pay,
            SUM(r.status = 'planned' AND r.rate IS NULL) AS no_rate, SUM(r.status = 'absent') AS off
         FROM staff s JOIN rota_shifts r ON r.staff_id = s.id AND r.shift_date BETWEEN ? AND ?
         WHERE s.pay_type = 'freelance' GROUP BY s.id, s.name, s.pay_type ORDER BY s.name",
        [$from, $to]
    );
    // Ad-hoc payments (1-1s, admin days, bonuses) count towards what the coach should invoice
    if (function_exists('staff_extras_totals')) {
        $ext = staff_extras_totals($from, $to);
        foreach ($rows as &$rr) {
            $rr['extras'] = $ext[(int) $rr['id']] ?? 0.0;
            $rr['pay'] = (float) $rr['pay'] + $rr['extras'];
            unset($ext[(int) $rr['id']]);
        }
        unset($rr);
        foreach ($ext as $sid => $amt) {
            $sx = Db::one("SELECT id, name, pay_type FROM staff WHERE id = ? AND pay_type = 'freelance'", [$sid]);
            if ($sx) {
                $rows[] = $sx + ['sessions' => 0, 'leads' => 0, 'pay' => $amt, 'extras' => $amt, 'no_rate' => 0, 'off' => 0];
            }
        }
    }
    $inv = [];
    foreach (Db::all('SELECT * FROM coach_invoices WHERE month = ?', [$month]) as $i) {
        $inv[(int) $i['staff_id']] = $i;
    }
    $detail = (int) input('staff', 0);
    $shifts = $detail ? Db::all(
        "SELECT r.*, p.name AS class_name FROM rota_shifts r LEFT JOIN programmes p ON p.id = r.programme_id
         WHERE r.staff_id = ? AND r.shift_date BETWEEN ? AND ? ORDER BY r.shift_date, r.start_time", [$detail, $from, $to]) : [];
    $extrasDetail = $detail && function_exists('staff_extras_between') ? staff_extras_between($detail, $from, $to) : [];
    render('staff/invoices', compact('month', 'rows', 'inv', 'detail', 'shifts', 'extrasDetail') + ['title' => 'Coach invoices']);
}

/** POST /wages/invoices — record what a coach invoiced for the month. */
function wages_invoices_save(): void
{
    require_coach_invoices();
    rotaplus_tables();
    $month = preg_match('/^\d{4}-\d{2}$/', (string) input('m', '')) ? (string) input('m') : date('Y-m');
    $sid = (int) input('staff_id', 0);
    $amt = trim((string) input('amount', ''));
    if ($amt === '') {
        Db::run('DELETE FROM coach_invoices WHERE staff_id = ? AND month = ?', [$sid, $month]);
        flash('Invoice amount cleared.');
    } else {
        Db::run('INSERT INTO coach_invoices (staff_id, month, amount, ref, note, created_by) VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE amount = VALUES(amount), ref = VALUES(ref), note = VALUES(note), created_by = VALUES(created_by)',
            [$sid, $month, round((float) str_replace([',', '£'], '', $amt), 2), mb_substr(trim((string) input('ref', '')), 0, 60) ?: null, mb_substr(trim((string) input('note', '')), 0, 255) ?: null, Auth::id()]);
        audit('coach_invoice.saved', 'staff', $sid, ['month' => $month, 'amount' => $amt]);
        flash('Invoice recorded.');
    }
    redirect('/wages/invoices?m=' . $month . '#s' . $sid);
}


/* ---------- Drag and drop on the rota grid (26 Oct 2026) ---------- */

/** A shift row as it is now, for undo. */
function rota_snap(int $id): ?array
{
    return Db::one('SELECT id, week_start, shift_date, start_time, pitch, programme_id, staff_id, role, rate, status, note FROM rota_shifts WHERE id = ?', [$id]);
}

/** Is there a planned lead in this slot (other than $except)? */
function rota_slot_has_lead(string $date, string $time, string $pitch, int $except = 0): bool
{
    return (bool) Db::value("SELECT COUNT(*) FROM rota_shifts WHERE shift_date = ? AND start_time = ? AND pitch = ? AND role = 'lead' AND status = 'planned' AND id <> ?", [$date, $time, $pitch, $except]);
}

function rota_busy(int $staffId, string $date, string $time, int $except = 0): bool
{
    return (bool) Db::value("SELECT COUNT(*) FROM rota_shifts WHERE staff_id = ? AND shift_date = ? AND start_time = ? AND status = 'planned' AND id <> ?", [$staffId, $date, $time, $except]);
}

/** POST /rota/drop — add / move / replace from a drag on the grid. Answers JSON; the page then reloads. */
function rota_drop(): void
{
    Auth::requireAdmin();
    $act = (string) input('act', '');
    $undo = ['inserted' => [], 'restore' => [], 'leave' => [], 'deleted' => []];
    $fail = function (string $m) {
        flash($m, 'bad');
        api_json(['ok' => false, 'message' => $m]);
    };
    $date = (string) input('date', '');
    $time = (string) input('time', '');
    $pitch = mb_substr(preg_replace('/[^0-9A-Za-z]/', '', (string) input('pitch', '')), 0, 10);
    $pid = (int) input('programme_id', 0) ?: null;
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        if ($act === 'add' || $act === 'move') {
            if (!valid_date($date) || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time)) {
                throw new RuntimeException('Drop them onto a class on the grid.');
            }
            $time = strlen($time) === 5 ? "$time:00" : $time;
        }
        if ($act === 'add') {
            $s = Db::one('SELECT * FROM staff WHERE id = ? AND active = 1', [(int) input('staff_id', 0)]);
            if (!$s) {
                throw new RuntimeException('Pick someone from the list.');
            }
            if (rota_busy((int) $s['id'], $date, $time)) {
                throw new RuntimeException($s['name'] . ' is already working at that time.');
            }
            $want = (string) input('role', '');
            $role = in_array($want, ['lead', 'assistant'], true) ? $want : (rota_slot_has_lead($date, $time, $pitch) ? 'assistant' : 'lead');
            if ($want === 'lead' && rota_slot_has_lead($date, $time, $pitch)) {
                throw new RuntimeException('That class already has a lead coach. Drop onto their block to replace them.');
            }
            $ex = Db::one('SELECT id FROM rota_shifts WHERE shift_date = ? AND start_time = ? AND pitch = ? AND staff_id = ?', [$date, $time, $pitch, $s['id']]);
            if ($ex) {
                $undo['restore'][] = rota_snap((int) $ex['id']);
                Db::run("UPDATE rota_shifts SET status = 'planned', role = ?, rate = ?, note = NULL WHERE id = ?", [$role, staff_rate($s, $role), $ex['id']]);
            } else {
                $undo['inserted'][] = (int) Db::insert('rota_shifts', ['week_start' => week_monday($date), 'shift_date' => $date, 'start_time' => $time, 'pitch' => $pitch,
                    'programme_id' => $pid, 'staff_id' => (int) $s['id'], 'role' => $role, 'rate' => staff_rate($s, $role), 'source' => 'manual', 'created_by' => Auth::id()]);
            }
            $msg = $s['name'] . ' added to ' . fdate($date, 'D j M') . ' ' . time_label($time) . ($role === 'lead' ? ' as lead coach.' : ' as assistant.');
        } elseif ($act === 'move') {
            $src = rota_snap((int) input('shift_id', 0));
            if (!$src) {
                throw new RuntimeException('That session has gone. Refresh the page.');
            }
            $s = Db::one('SELECT * FROM staff WHERE id = ?', [$src['staff_id']]);
            if ($src['shift_date'] === $date && $src['start_time'] === $time && $src['pitch'] === $pitch) {
                throw new RuntimeException('They are already there.');
            }
            if (rota_busy((int) $src['staff_id'], $date, $time, (int) $src['id'])) {
                throw new RuntimeException($s['name'] . ' is already working at that time.');
            }
            if (Db::value('SELECT id FROM rota_shifts WHERE shift_date = ? AND start_time = ? AND pitch = ? AND staff_id = ? AND id <> ?', [$date, $time, $pitch, $src['staff_id'], $src['id']])) {
                throw new RuntimeException($s['name'] . ' is already on that class (maybe marked off). Use their name menu there instead.');
            }
            $want = (string) input('role', '');
            if ($want === 'lead' && rota_slot_has_lead($date, $time, $pitch)) {
                throw new RuntimeException('That class already has a lead coach. Drop onto their block to replace them.');
            }
            $role = in_array($want, ['lead', 'assistant'], true) ? $want
                : ($src['role'] === 'lead' && rota_slot_has_lead($date, $time, $pitch) ? 'assistant'
                : ($src['role'] === 'assistant' && !rota_slot_has_lead($date, $time, $pitch) ? 'lead' : $src['role']));
            $undo['restore'][] = $src;
            Db::run('UPDATE rota_shifts SET week_start = ?, shift_date = ?, start_time = ?, pitch = ?, programme_id = ?, role = ?, rate = ?, status = ?, note = NULL WHERE id = ?',
                [week_monday($date), $date, $time, $pitch, $pid, $role, staff_rate($s, $role), 'planned', $src['id']]);
            $msg = $s['name'] . ' moved to ' . fdate($date, 'D j M') . ' ' . time_label($time) . ($role === 'lead' ? ' (lead).' : ' (assistant).');
        } elseif ($act === 'swap') {
            // Two people already on the grid swap places (and roles); nobody is marked off
            $a = rota_snap((int) input('shift_id', 0));
            $b = rota_snap((int) input('target_id', 0));
            if (!$a || !$b) {
                throw new RuntimeException('That session has gone. Refresh the page.');
            }
            if ((int) $a['id'] === (int) $b['id'] || (int) $a['staff_id'] === (int) $b['staff_id']) {
                throw new RuntimeException('Drop them onto someone else.');
            }
            if ($a['status'] !== 'planned' || $b['status'] !== 'planned') {
                throw new RuntimeException('Only people who are working can be swapped. Use the menu for anyone marked off.');
            }
            $sa = Db::one('SELECT * FROM staff WHERE id = ?', [$a['staff_id']]);
            $sb = Db::one('SELECT * FROM staff WHERE id = ?', [$b['staff_id']]);
            $sameTime = $a['shift_date'] === $b['shift_date'] && $a['start_time'] === $b['start_time'];
            if (!$sameTime && rota_busy((int) $a['staff_id'], $b['shift_date'], $b['start_time'], (int) $a['id'])) {
                throw new RuntimeException($sa['name'] . ' is already working at ' . time_label($b['start_time']) . ' that day.');
            }
            if (!$sameTime && rota_busy((int) $b['staff_id'], $a['shift_date'], $a['start_time'], (int) $b['id'])) {
                throw new RuntimeException($sb['name'] . ' is already working at ' . time_label($a['start_time']) . ' that day.');
            }
            foreach ([[$a, $b, $sa], [$b, $a, $sb]] as [$x, $y, $sx]) {
                if (Db::value('SELECT id FROM rota_shifts WHERE shift_date = ? AND start_time = ? AND pitch = ? AND staff_id = ? AND id NOT IN (?, ?)',
                    [$y['shift_date'], $y['start_time'], $y['pitch'], $x['staff_id'], $a['id'], $b['id']])) {
                    throw new RuntimeException($sx['name'] . ' is already on that class (maybe marked off). Use their menu there instead.');
                }
            }
            $undo['restore'][] = $a;
            $undo['restore'][] = $b;
            $set = 'UPDATE rota_shifts SET week_start = ?, shift_date = ?, start_time = ?, pitch = ?, programme_id = ?, role = ?, rate = ? WHERE id = ?';
            Db::run($set, [$b['week_start'], $b['shift_date'], $b['start_time'], $b['pitch'], $b['programme_id'], $b['role'], staff_rate($sa, $b['role']), $a['id']]);
            Db::run($set, [$a['week_start'], $a['shift_date'], $a['start_time'], $a['pitch'], $a['programme_id'], $a['role'], staff_rate($sb, $a['role']), $b['id']]);
            $date = $a['shift_date'];
            $msg = 'Swapped ' . $sa['name'] . ' and ' . $sb['name'] . ($sameTime && $a['pitch'] === $b['pitch'] ? ' (lead and assistant).' : '.');
        } elseif ($act === 'replace') {
            $t = rota_snap((int) input('target_id', 0));
            if (!$t) {
                throw new RuntimeException('That session has gone. Refresh the page.');
            }
            $tName = (string) Db::value('SELECT name FROM staff WHERE id = ?', [$t['staff_id']]);
            $err = (string) input('reason', '') === 'error'; // "On in error": remove them completely, no record left
            $reason = (string) input('reason', 'swap');
            $reason = isset(ROTA_COVER_REASONS[$reason]) ? $reason : 'swap';
            $src = (int) input('shift_id', 0) ? rota_snap((int) input('shift_id', 0)) : null;
            $s = Db::one('SELECT * FROM staff WHERE id = ? AND active = 1', [$src ? (int) $src['staff_id'] : (int) input('staff_id', 0)]);
            if (!$s || (int) $s['id'] === (int) $t['staff_id']) {
                throw new RuntimeException('Drop a different person onto them.');
            }
            if (rota_busy((int) $s['id'], $t['shift_date'], $t['start_time'], $src ? (int) $src['id'] : 0)) {
                throw new RuntimeException($s['name'] . ' is already working at that time.');
            }
            if ($err) {
                $undo['deleted'][] = $t;
                Db::run('DELETE FROM rota_shifts WHERE id = ?', [$t['id']]);
            } else {
                $undo['restore'][] = $t;
                Db::run("UPDATE rota_shifts SET status = 'absent', note = ? WHERE id = ?", [mb_substr(ROTA_COVER_REASONS[$reason] . ' – covered by ' . $s['name'], 0, 255), $t['id']]);
            }
            $ex = Db::one('SELECT id FROM rota_shifts WHERE shift_date = ? AND start_time = ? AND pitch = ? AND staff_id = ?' . ($src ? ' AND id <> ' . (int) $src['id'] : ''), [$t['shift_date'], $t['start_time'], $t['pitch'], $s['id']]);
            if ($src && !$ex) { // someone already on the grid: move their session here
                $undo['restore'][] = $src;
                Db::run('UPDATE rota_shifts SET week_start = ?, shift_date = ?, start_time = ?, pitch = ?, programme_id = ?, role = ?, rate = ?, status = ?, note = ? WHERE id = ?',
                    [$t['week_start'], $t['shift_date'], $t['start_time'], $t['pitch'], $t['programme_id'], $t['role'], staff_rate($s, $t['role']), 'planned', ($err ? null : 'Cover for ' . $tName), $src['id']]);
            } elseif ($ex) {
                $undo['restore'][] = rota_snap((int) $ex['id']);
                Db::run("UPDATE rota_shifts SET status = 'planned', role = ?, rate = ?, note = ? WHERE id = ?", [$t['role'], staff_rate($s, $t['role']), ($err ? null : 'Cover for ' . $tName), $ex['id']]);
            } else {
                $undo['inserted'][] = (int) Db::insert('rota_shifts', ['week_start' => $t['week_start'], 'shift_date' => $t['shift_date'], 'start_time' => $t['start_time'], 'pitch' => $t['pitch'],
                    'programme_id' => $t['programme_id'], 'staff_id' => (int) $s['id'], 'role' => $t['role'], 'rate' => staff_rate($s, $t['role']),
                    'note' => ($err ? null : 'Cover for ' . $tName), 'source' => 'manual', 'created_by' => Auth::id()]);
            }
            if (in_array($reason, ['sickness', 'holiday'], true)
                && !Db::value('SELECT COUNT(*) FROM staff_leave WHERE staff_id = ? AND starts_on <= ? AND ends_on >= ?', [$t['staff_id'], $t['shift_date'], $t['shift_date']])) {
                $undo['leave'][] = (int) Db::insert('staff_leave', ['staff_id' => (int) $t['staff_id'], 'starts_on' => $t['shift_date'], 'ends_on' => $t['shift_date'],
                    'kind' => $reason, 'note' => 'From the rota', 'created_by' => Auth::id()]);
            }
            $date = $t['shift_date'];
            $msg = $err ? $tName . ' taken off ' . fdate($t['shift_date'], 'D j M') . ' ' . time_label($t['start_time']) . ' (on in error, removed). ' . $s['name'] . ' is on instead.' : $tName . ' off ' . fdate($t['shift_date'], 'D j M') . ' ' . time_label($t['start_time']) . ' (' . strtolower(ROTA_COVER_REASONS[$reason]) . ', not paid). ' . $s['name'] . ' is covering.';
        } else {
            throw new RuntimeException('Not sure what to do with that.');
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        $fail($ex->getMessage());
        return;
    }
    $_SESSION['rota_undo'] = $undo + ['week' => week_monday($date), 'label' => $msg];
    audit('rota.drop', null, null, ['act' => $act, 'what' => $msg]);
    flash($msg);
    api_json(['ok' => true, 'message' => $msg]);
}

/** POST /rota/undo — put back the last drag-and-drop change. */
function rota_undo(): void
{
    Auth::requireAdmin();
    $u = $_SESSION['rota_undo'] ?? null;
    unset($_SESSION['rota_undo']);
    if (!$u) {
        flash('Nothing to undo.', 'bad');
        redirect('/rota');
    }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        foreach ($u['inserted'] as $id) {
            Db::run('DELETE FROM rota_shifts WHERE id = ?', [$id]);
        }
        foreach ($u['deleted'] ?? [] as $r) { // put back anyone taken off as "on in error"
            Db::insert('rota_shifts', $r);
        }
        foreach (array_reverse($u['restore']) as $r) {
            Db::run('UPDATE rota_shifts SET week_start = ?, shift_date = ?, start_time = ?, pitch = ?, programme_id = ?, staff_id = ?, role = ?, rate = ?, status = ?, note = ? WHERE id = ?',
                [$r['week_start'], $r['shift_date'], $r['start_time'], $r['pitch'], $r['programme_id'], $r['staff_id'], $r['role'], $r['rate'], $r['status'], $r['note'], $r['id']]);
        }
        foreach ($u['leave'] as $id) {
            Db::run('DELETE FROM staff_leave WHERE id = ?', [$id]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        flash('Could not undo: ' . $ex->getMessage(), 'bad');
        redirect('/rota?w=' . $u['week']);
    }
    audit('rota.undo', null, null, ['what' => $u['label']]);
    flash('Undone: ' . $u['label']);
    redirect('/rota?w=' . $u['week']);
}
