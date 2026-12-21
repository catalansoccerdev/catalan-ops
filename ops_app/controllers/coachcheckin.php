<?php
declare(strict_types=1);

/*
 * Coach check-in (3 Nov 2026). On My shifts (/coach/me, their personal PIN login) a coach sees today's shifts
 * and the next 7 days, and presses "Check in" to confirm they've seen the grid and are working today.
 * The office sees a tick on the rota grid and a "Today's check-ins" card on /rota.
 * 5 Nov 2026: camp days (camp_shifts, from the camp staffing grid) are included too, so camp staff check in
 * the same way and get the same push reminders (controllers/coachpush.php).
 *   POST /coach/me/checkin
 */

function rota_checkin_ready(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    if (!Db::one("SHOW COLUMNS FROM rota_shifts LIKE 'checked_in_at'")) {
        Db::run('ALTER TABLE rota_shifts ADD COLUMN checked_in_at DATETIME NULL');
    }
    if (!Db::one("SHOW COLUMNS FROM staff LIKE 'checkin_exempt'")) {
        Db::run('ALTER TABLE staff ADD COLUMN checkin_exempt TINYINT(1) NOT NULL DEFAULT 0');
    }
    if (function_exists('camp_shifts_table')) {
        camp_shifts_table();
    }
    if (Db::one("SHOW TABLES LIKE 'camp_shifts'") && !Db::one("SHOW COLUMNS FROM camp_shifts LIKE 'checked_in_at'")) {
        Db::run('ALTER TABLE camp_shifts ADD COLUMN checked_in_at DATETIME NULL');
    }
    $ready = true;
}

/** A coach's published, planned shifts from $from to $to (dates), earliest first. */
function coach_shifts_between(int $staffId, string $from, string $to): array
{
    rota_checkin_ready();
    return Db::all(
        "SELECT r.*, p.name AS class_name FROM rota_shifts r LEFT JOIN programmes p ON p.id = r.programme_id
         LEFT JOIN rota_weeks w ON w.week_start = r.week_start
         WHERE r.staff_id = ? AND r.shift_date BETWEEN ? AND ? AND r.status = 'planned' AND (w.status IS NULL OR w.status <> 'draft')
         ORDER BY r.shift_date, r.start_time",
        [$staffId, $from, $to]
    );
}

/** Camp days for one coach (or everyone when $staffId is null), shaped like rota rows: shift_date, start_time, class_name, role_label, src=camp. */
function coach_camp_shifts_between(?int $staffId, string $from, string $to): array
{
    rota_checkin_ready();
    if (!Db::one("SHOW TABLES LIKE 'camp_shifts'")) {
        return [];
    }
    $roles = defined('CAMP_ROLES') ? CAMP_ROLES : ['lead' => 'Camp lead', 'coach' => 'Coach', 'assistant' => 'Assistant'];
    $rows = Db::all(
        "SELECT cs.*, c.title AS camp_title, s.name AS staff_name, s.checkin_exempt FROM camp_shifts cs
         JOIN camps c ON c.id = cs.camp_id JOIN staff s ON s.id = cs.staff_id
         WHERE cs.day BETWEEN ? AND ? " . ($staffId !== null ? 'AND cs.staff_id = ? ' : '') . "
           AND cs.day NOT IN (SELECT day FROM camp_closed_dates)
         ORDER BY cs.day, cs.start_time",
        $staffId !== null ? [$from, $to, $staffId] : [$from, $to]
    );
    foreach ($rows as &$r) {
        $hours = function_exists('camp_hours_label') ? camp_hours_label($r['start_time'], $r['end_time']) : '';
        $r['src'] = 'camp';
        $r['shift_date'] = $r['day'];
        $r['start_time'] = $r['start_time'] ?: '08:30:00';
        $r['pitch'] = '';
        $r['class_name'] = trim(($r['camp_title'] ?? 'Camp') . ($hours !== '' ? ' · ' . $hours : '') . (!empty($r['late']) ? ' (incl. 3–5pm)' : ''));
        $r['role_label'] = $roles[$r['role']] ?? 'Coach';
    }
    unset($r);
    return $rows;
}

/** Class shifts and camp days together, earliest first (for My shifts). */
function coach_day_shifts_between(int $staffId, string $from, string $to): array
{
    $all = array_merge(coach_shifts_between($staffId, $from, $to), coach_camp_shifts_between($staffId, $from, $to),
        function_exists('o2o_shifts_between') ? o2o_shifts_between($staffId, $from, $to) : []); // 1-1s (6 Nov 2026)
    usort($all, fn($a, $b) => [$a['shift_date'], (string) $a['start_time']] <=> [$b['shift_date'], (string) $b['start_time']]);
    return $all;
}

/** POST /coach/me/checkin */
function coach_me_checkin(): void
{
    sesscat_coach_require();
    $me = coach_me();
    if (!$me) {
        redirect('/coach/me');
    }
    $today = date('Y-m-d');
    $todays = coach_shifts_between((int) $me['id'], $today, $today);
    $camps = coach_camp_shifts_between((int) $me['id'], $today, $today);
    $ones = function_exists('o2o_shifts_between') ? o2o_shifts_between((int) $me['id'], $today, $today) : [];
    $n = 0;
    foreach ($todays as $s) {
        if (empty($s['checked_in_at'])) {
            Db::run('UPDATE rota_shifts SET checked_in_at = NOW() WHERE id = ? AND checked_in_at IS NULL', [(int) $s['id']]);
            $n++;
        }
    }
    foreach ($camps as $s) {
        if (empty($s['checked_in_at'])) {
            Db::run('UPDATE camp_shifts SET checked_in_at = NOW() WHERE id = ? AND checked_in_at IS NULL', [(int) $s['id']]);
            $n++;
        }
    }
    foreach ($ones as $s) {
        if (empty($s['checked_in_at'])) {
            Db::run('UPDATE one2one_sessions SET checked_in_at = NOW() WHERE id = ? AND checked_in_at IS NULL', [(int) $s['id']]);
            $n++;
        }
    }
    if ($n) {
        audit('coach_checked_in', 'staff', (int) $me['id'], ['date' => $today, 'shifts' => $n]);
    }
    redirect('/coach/me?checked=' . ($todays || $camps || $ones ? '1' : '0'));
}

/** Today's shifts for the office card: everyone on the published rota or a camp today, with check-in times. */
function rota_today_checkins(): array
{
    rota_checkin_ready();
    $rows = Db::all(
        "SELECT r.*, s.name AS staff_name, s.checkin_exempt, p.name AS class_name FROM rota_shifts r JOIN staff s ON s.id = r.staff_id
         LEFT JOIN programmes p ON p.id = r.programme_id LEFT JOIN rota_weeks w ON w.week_start = r.week_start
         WHERE r.shift_date = CURDATE() AND r.status = 'planned' AND (w.status IS NULL OR w.status <> 'draft')
         ORDER BY r.start_time, s.name"
    );
    $today = date('Y-m-d');
    $rows = array_merge($rows, coach_camp_shifts_between(null, $today, $today),
        function_exists('o2o_shifts_between') ? o2o_shifts_between(null, $today, $today) : []);
    usort($rows, fn($a, $b) => [(string) $a['start_time'], (string) $a['staff_name']] <=> [(string) $b['start_time'], (string) $b['staff_name']]);
    return $rows;
}

/** POST /staff/{id}/checkin-exempt — some staff (e.g. salaried) don't need to check in for shifts. */
function staff_checkin_exempt(int $id): void
{
    Auth::requireAdmin();
    rota_checkin_ready();
    $s = Db::one('SELECT id, name FROM staff WHERE id = ?', [$id]) ?? not_found();
    $on = input('exempt') === '1' ? 1 : 0;
    Db::run('UPDATE staff SET checkin_exempt = ? WHERE id = ?', [$on, $id]);
    audit('staff.checkin_exempt', 'staff', $id, ['exempt' => $on]);
    flash($s['name'] . ($on ? " doesn't need to check in for shifts any more." : ' will be asked to check in for shifts.'));
    redirect("/staff/$id");
}
