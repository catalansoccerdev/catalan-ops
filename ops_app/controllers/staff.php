<?php
declare(strict_types=1);

/* Staffing: staff list, weekly rota, wage bill and the rota grid import. */

const PAY_TYPES = ['freelance' => 'Freelance', 'salaried' => 'Salaried', 'trial' => 'Trial'];
const WEEK_DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

function setting(string $k, string $default = ''): string
{
    static $all = null;
    if ($all === null) {
        $all = [];
        foreach (Db::all('SELECT k, v FROM settings') as $r) {
            $all[$r['k']] = (string) $r['v'];
        }
    }
    return $all[$k] ?? $default;
}

/** Pay for one session in this role. Salaried and trial staff cost nothing; null = rate not set. */
function staff_rate(array $s, string $role): ?float
{
    if ($s['pay_type'] !== 'freelance') {
        return 0.0;
    }
    $r = $role === 'lead' ? $s['lead_rate'] : $s['assistant_rate'];
    return $r === null ? null : (float) $r;
}

function week_monday(string $date): string
{
    $t = strtotime($date) ?: time();
    return date('Y-m-d', strtotime('-' . ((int) date('N', $t) - 1) . ' days', $t));
}

/** Terms: Jan–Mar, Apr–Aug, Sep–Dec. */
function term_range(string $date): array
{
    $y = (int) substr($date, 0, 4);
    $m = (int) substr($date, 5, 2);
    if ($m <= 3) {
        return ["$y-01-01", "$y-03-31", "Jan–Mar $y"];
    }
    if ($m <= 8) {
        return ["$y-04-01", "$y-08-31", "Apr–Jul $y"];
    }
    return ["$y-09-01", "$y-12-31", "Sep–Dec $y"];
}

function time_label(?string $t): string
{
    if (!$t) {
        return '';
    }
    $ts = strtotime('2000-01-01 ' . $t);
    return strtolower(date('g.i', $ts) . date('a', $ts));
}

/** Day, time and pitch from a class name like "M1. 4.30 Monday (Sep-Dec 2026) Ollie2 P1 MINI". */
function class_slot(array $p): ?array
{
    $name = preg_replace('/^\s*[A-Za-z]{1,3}\d+\.*\s*/', '', $p['name']);
    if (!preg_match('/(?<!\d)(\d{1,2})[.:](\d{2})\s*(am|pm)?/i', $name, $m)) {
        return null;
    }
    $time = RotaImport::time($m[1] . '.' . $m[2] . ($m[3] ?? ''));
    $pitch = preg_match('/\bP(\d{1,3})\b/', $name, $pm) ? $pm[1] : '';
    return $time ? ['time' => $time, 'pitch' => $pitch] : null;
}

/**
 * Price any sessions that have no pay yet but whose person now has a rate (e.g. added before their rate
 * was set). Sessions that already have pay are never changed here.
 */
function fill_missing_rates(): void
{
    Db::run(
        "UPDATE rota_shifts r JOIN staff s ON s.id = r.staff_id
         SET r.rate = CASE WHEN s.pay_type <> 'freelance' THEN 0
                           WHEN r.role = 'lead' THEN s.lead_rate ELSE s.assistant_rate END
         WHERE r.rate IS NULL
           AND (s.pay_type <> 'freelance' OR (r.role = 'lead' AND s.lead_rate IS NOT NULL) OR (r.role = 'assistant' AND s.assistant_rate IS NOT NULL))"
    );
}

function staff_or_404(int $id): array
{
    $s = Db::one('SELECT * FROM staff WHERE id = ?', [$id]);
    if (!$s) {
        not_found();
    }
    return $s;
}

/** Staff pay pages (wage bill, coach invoices): full finance or the Staff pay permission. */
function require_staff_pay(): void
{
    Auth::require();
    if (!Auth::canSeeStaffPay()) {
        http_response_code(403);
        exit('Only people with staff pay access can see wages.');
    }
}

/** Staffing → Coach invoices: staff pay, or the coach invoice check on its own (Ollie2, 23 Dec 2026). */
function require_coach_invoices(): void
{
    Auth::require();
    if (!Auth::canSeeCoachInvoices()) {
        http_response_code(403);
        exit('Only people who check coach invoices can see this.');
    }
}

function require_finance(): void
{
    Auth::require();
    if (!Auth::canSeeFinance()) {
        http_response_code(403);
        exit('Only people with full finance access can see wages.');
    }
}

/* ---------- Staff ---------- */

function staff_index(): void
{
    Auth::require();
    $show = (string) input('show', 'active');
    $from = week_monday(date('Y-m-d'));
    $to = date('Y-m-d', strtotime($from . ' +6 days'));
    $where = $show === 'all' ? '1=1' : ($show === 'left' ? 's.active = 0' : 's.active = 1');
    $rows = Db::all(
        "SELECT s.*,
            (SELECT COUNT(*) FROM rota_shifts r WHERE r.staff_id = s.id AND r.status = 'planned' AND r.shift_date BETWEEN ? AND ?) AS week_sessions,
            (SELECT SUM(r.rate) FROM rota_shifts r WHERE r.staff_id = s.id AND r.status = 'planned' AND r.shift_date BETWEEN ? AND ?) AS week_cost,
            (SELECT COUNT(*) FROM rota_shifts r WHERE r.staff_id = s.id AND r.status = 'planned' AND r.rate IS NULL) AS missing_rate
         FROM staff s WHERE $where ORDER BY s.active DESC, FIELD(s.pay_type, 'salaried', 'freelance', 'trial'), s.name",
        [$from, $to, $from, $to]
    );
    $counts = Db::one("SELECT SUM(active = 1) AS active, SUM(active = 0) AS left_ FROM staff");
    render('staff/index', compact('rows', 'show', 'from', 'counts') + ['title' => 'Staff']);
}

function staff_form_input(): array
{
    $days = array_values(array_intersect(WEEK_DAYS, (array) ($_POST['available_days'] ?? [])));
    $type = (string) input('pay_type', 'freelance');
    return [
        'name' => mb_substr((string) input('name', ''), 0, 120),
        'aliases' => mb_substr((string) input('aliases', ''), 0, 500) ?: null,
        'pay_type' => isset(PAY_TYPES[$type]) ? $type : 'freelance',
        'lead_rate' => parse_money(input('lead_rate', '')),
        'assistant_rate' => parse_money(input('assistant_rate', '')),
        'camp_rate' => parse_money(input('camp_rate', '')),
        'rate_note' => mb_substr((string) input('rate_note', ''), 0, 255) ?: null,
        'email' => mb_substr((string) input('email', ''), 0, 190) ?: null,
        'phone' => mb_substr((string) input('phone', ''), 0, 40) ?: null,
        'qualification' => mb_substr((string) input('qualification', ''), 0, 60) ?: null,
        'dbs' => mb_substr((string) input('dbs', ''), 0, 60) ?: null,
        'first_aid' => mb_substr((string) input('first_aid', ''), 0, 60) ?: null,
        'available_days' => $days ? implode(',', $days) : null,
        'notes' => (string) input('notes', '') ?: null,
        'active' => input('active', '') === '1' ? 1 : 0,
    ];
}

function staff_form_errors(array $s, ?int $id = null): array
{
    $errors = [];
    if ($s['name'] === '') {
        $errors['name'] = 'Enter a name.';
    } elseif (Db::value('SELECT id FROM staff WHERE name = ? AND id <> ?', [$s['name'], $id ?? 0])) {
        $errors['name'] = 'There is already someone called that. Add a surname or initial.';
    }
    foreach (['lead_rate', 'assistant_rate', 'camp_rate'] as $k) {
        $raw = (string) input($k, '');
        if ($raw !== '' && $s[$k] === null) {
            $errors[$k] = 'Enter an amount like 15.00, or leave it blank.';
        }
    }
    return $errors;
}

function staff_new(): void
{
    Auth::requireAdmin();
    $staff = ['name' => '', 'aliases' => '', 'pay_type' => 'freelance', 'lead_rate' => '15.00', 'assistant_rate' => '12.50', 'camp_rate' => '',
        'rate_note' => '', 'email' => '', 'phone' => '', 'qualification' => '', 'dbs' => '', 'first_aid' => '',
        'available_days' => '', 'notes' => '', 'active' => 1];
    render('staff/form', ['staff' => $staff, 'mode' => 'new', 'errors' => [], 'title' => 'Add staff']);
}

function staff_create(): void
{
    Auth::requireAdmin();
    $s = staff_form_input();
    $s['active'] = 1;
    $errors = staff_form_errors($s);
    if ($errors) {
        render('staff/form', ['staff' => $s, 'mode' => 'new', 'errors' => $errors, 'title' => 'Add staff']);
        return;
    }
    if (!Auth::canSeeStaffPay()) {
        unset($s['lead_rate'], $s['assistant_rate'], $s['camp_rate'], $s['rate_note']);
    }
    $id = Db::insert('staff', $s);
    audit('staff.create', 'staff', $id, ['name' => $s['name']]);
    flash($s['name'] . ' added.');
    redirect('/staff/' . $id);
}

function staff_show(int $id): void
{
    Auth::require();
    $staff = staff_or_404($id);
    [$from, $to, $termLabel] = term_range(date('Y-m-d'));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) input('from', ''))) {
        $from = (string) input('from');
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) input('to', '')) ? (string) input('to') : $to;
        $termLabel = fdate($from) . ' – ' . fdate($to);
    }
    // Month filter (29 Oct 2026): ?m=2026-10 shows just that month
    $month = preg_match('/^\d{4}-\d{2}$/', (string) input('m', '')) ? (string) input('m') : null;
    if ($month) {
        $from = "$month-01";
        $to = date('Y-m-t', strtotime($from));
        $termLabel = date('F Y', strtotime($from));
    }
    $shifts = Db::all(
        "SELECT r.*, p.name AS class_name FROM rota_shifts r LEFT JOIN programmes p ON p.id = r.programme_id
         WHERE r.staff_id = ? AND r.shift_date BETWEEN ? AND ? ORDER BY r.shift_date, r.start_time",
        [$id, $from, $to]
    );
    $weeks = [];
    foreach ($shifts as $r) {
        $w = &$weeks[$r['week_start']];
        $w = $w ?? ['sessions' => 0, 'cost' => 0.0, 'absent' => 0, 'missing' => 0];
        if ($r['status'] === 'absent') {
            $w['absent']++;
            continue;
        }
        $w['sessions']++;
        $w['cost'] += (float) $r['rate'];
        $w['missing'] += $r['rate'] === null ? 1 : 0;
        unset($w);
    }
    unset($w);
    $extras = function_exists('staff_extras_between') ? staff_extras_between($id, $from, $to) : [];
    render('staff/show', compact('staff', 'shifts', 'weeks', 'from', 'to', 'termLabel', 'extras') + ['title' => $staff['name']]);
}

function staff_edit(int $id): void
{
    Auth::requireAdmin();
    $staff = staff_or_404($id);
    render('staff/form', ['staff' => $staff, 'mode' => 'edit', 'errors' => [], 'title' => 'Edit ' . $staff['name']]);
}

function staff_update(int $id): void
{
    Auth::requireAdmin();
    $old = staff_or_404($id);
    $s = staff_form_input();
    $errors = staff_form_errors($s, $id);
    $from = (string) input('rates_from', date('Y-m-d'));
    if (!valid_date($from)) {
        $errors['rates_from'] = 'Pick a date.';
    }
    if ($errors) {
        render('staff/form', ['staff' => $s + ['id' => $id], 'mode' => 'edit', 'errors' => $errors, 'title' => 'Edit ' . $old['name']]);
        return;
    }
    if (!Auth::canSeeStaffPay()) {
        foreach (['lead_rate', 'assistant_rate', 'camp_rate', 'rate_note', 'pay_type'] as $k) {
            $s[$k] = $old[$k];
        }
    }
    $sets = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($s)));
    Db::run("UPDATE staff SET $sets, updated_at = NOW() WHERE id = ?", [...array_values($s), $id]);

    $norm = fn($v) => $v === null ? '-' : number_format((float) $v, 2);
    $ratesChanged = $s['pay_type'] !== $old['pay_type']
        || $norm($s['lead_rate']) !== $norm($old['lead_rate'])
        || $norm($s['assistant_rate']) !== $norm($old['assistant_rate']);
    $updated = 0;
    // 28 Dec 2026 (Matt, Calum's December invoice): picking an earlier "apply from" date re-prices those sessions at the
    // person's current rates even when the rates themselves didn't change in this save (e.g. the new pay was saved
    // earlier from a later date, so past sessions kept the old pay).
    $reapply = !$ratesChanged && $from < date('Y-m-d') && Auth::canSeeStaffPay();
    if ($ratesChanged || $reapply) {
        $lead = staff_rate($s, 'lead');
        $assist = staff_rate($s, 'assistant');
        $updated = Db::run(
            "UPDATE rota_shifts SET rate = CASE role WHEN 'lead' THEN ? ELSE ? END WHERE staff_id = ? AND shift_date >= ?",
            [$lead, $assist, $id, $from]
        )->rowCount();
    }
    fill_missing_rates();
    // Camp day rate (2 Nov 2026): re-price this person's camp days from today
    if (function_exists('camp_shift_sync_extra') && ($norm($s['camp_rate'] ?? null) !== $norm($old['camp_rate'] ?? null) || $s['pay_type'] !== $old['pay_type'])) {
        camp_shifts_table();
        foreach (Db::all('SELECT id FROM camp_shifts WHERE staff_id = ? AND day >= CURDATE()', [$id]) as $cs) {
            camp_shift_sync_extra((int) $cs['id']);
        }
    }
    audit('staff.update', 'staff', $id, array_filter([
        'pay_type' => $s['pay_type'] !== $old['pay_type'] ? [$old['pay_type'], $s['pay_type']] : null,
        'rates' => $ratesChanged || $reapply ? ['from' => $from, 'lead' => $s['lead_rate'], 'assistant' => $s['assistant_rate'], 'shifts' => $updated, 'reapplied' => $reapply] : null,
        'active' => (int) $old['active'] !== $s['active'] ? $s['active'] : null,
    ], fn($v) => $v !== null));
    flash('Saved.' . ($ratesChanged ? " New pay applied to $updated rota sessions from " . fdate($from) . '.'
        : ($reapply ? " Current pay re-applied to $updated rota sessions from " . fdate($from) . '.' : '')));
    redirect('/staff/' . $id);
}

/* ---------- Rota ---------- */

function rota_week(): void
{
    Auth::require();
    fill_missing_rates();
    $week = week_monday((string) input('w', date('Y-m-d')));
    $end = date('Y-m-d', strtotime($week . ' +6 days'));
    $shifts = Db::all(
        "SELECT r.*, s.name AS staff_name, s.pay_type, s.available_days, p.name AS class_name,
            (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = r.programme_id AND e.status = 'active') AS kids
         FROM rota_shifts r JOIN staff s ON s.id = r.staff_id LEFT JOIN programmes p ON p.id = r.programme_id
         WHERE r.week_start = ? ORDER BY r.shift_date, r.start_time, r.pitch + 0, r.pitch, r.role = 'assistant', s.name",
        [$week]
    );

    // Group into day → time → pitch
    $grid = [];
    $people = [];
    foreach ($shifts as $r) {
        $slot = &$grid[$r['shift_date']][$r['start_time']][$r['pitch']];
        $slot = $slot ?? ['lead' => [], 'assistant' => [], 'class' => null, 'class_id' => null, 'kids' => 0, 'staffed' => 0];
        $slot[$r['role']][] = $r;
        if ($r['programme_id']) {
            $slot['class'] = $r['class_name'];
            $slot['class_id'] = (int) $r['programme_id'];
            $slot['kids'] = (int) $r['kids'];
        }
        if ($r['status'] === 'planned') {
            $slot['staffed']++;
            $p = &$people[$r['staff_id']];
            $p = $p ?? ['name' => $r['staff_name'], 'pay_type' => $r['pay_type'], 'lead' => 0, 'assistant' => 0, 'cost' => 0.0, 'missing' => 0, 'unavailable' => []];
            $p[$r['role']]++;
            $p['cost'] += (float) $r['rate'];
            $p['missing'] += $r['rate'] === null ? 1 : 0;
            $dow = WEEK_DAYS[(int) date('N', strtotime($r['shift_date'])) - 1];
            if ($r['available_days'] && !in_array($dow, explode(',', $r['available_days']), true)) {
                $p['unavailable'][$dow] = true;
            }
            unset($p);
        }
        unset($slot);
    }
    uasort($people, fn($a, $b) => strcmp($a['name'], $b['name']));

    // Classes running this week that have nobody leading them
    // A class counts as covered when a lead is linked to it, or a lead is on its day, time and pitch
    // (two groups sharing a pitch are coached together but only one is linked).
    $covered = [];
    $coveredSlot = [];
    foreach ($shifts as $r) {
        if ($r['role'] === 'lead' && $r['status'] === 'planned') {
            if ($r['programme_id']) {
                $covered[$r['programme_id'] . '|' . $r['shift_date']] = true;
            }
            $coveredSlot[$r['shift_date'] . '|' . $r['start_time'] . '|' . $r['pitch']] = true;
        }
    }
    $classes = Db::all(
        "SELECT p.id, p.name, p.day_of_week, p.starts_on, p.ends_on,
            (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p.id AND e.status = 'active') AS kids
         FROM programmes p WHERE p.archived = 0 AND p.type = 'class' AND p.status IN ('live','pending')
           AND p.day_of_week IN ('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday')
           AND (p.starts_on IS NULL OR p.starts_on <= ?) AND (p.ends_on IS NULL OR p.ends_on >= ?)",
        [$end, $week]
    );
    $gaps = [];
    foreach ($classes as $c) {
        $date = date('Y-m-d', strtotime($week . ' +' . array_search($c['day_of_week'], RotaImport::DAY_NAMES, true) . ' days'));
        if (($c['starts_on'] && $c['starts_on'] > $date) || ($c['ends_on'] && $c['ends_on'] < $date) || isset($covered[$c['id'] . '|' . $date])) {
            continue;
        }
        if ((int) $c['kids'] === 0 && !preg_match('/\bP\d/', $c['name'])) {
            continue; // invoicing-only "classes" with nobody in them
        }
        $slot = class_slot($c);
        if ($slot && isset($coveredSlot[$date . '|' . $slot['time'] . '|' . $slot['pitch']])) {
            continue;
        }
        $gaps[] = $c + ['date' => $date, 'time' => $slot['time'] ?? null, 'pitch' => $slot['pitch'] ?? ''];
    }
    usort($gaps, fn($a, $b) => [$a['date'], $a['time']] <=> [$b['date'], $b['time']]);

    $staffList = Db::all("SELECT id, name, pay_type FROM staff WHERE active = 1 ORDER BY name");
    $weekClasses = $classes;
    usort($weekClasses, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
    // Budget worked out from the week's classes (29 Oct 2026); "on budget" = within the tolerance either side
    $budgetCalc = function_exists('rota_week_budget') ? rota_week_budget($week) : null;
    $tol = (float) setting('wage_budget_tolerance', '5') / 100;
    $budget = $budgetCalc ? ['min' => round($budgetCalc['amount'] * (1 - $tol), 2), 'max' => round($budgetCalc['amount'] * (1 + $tol), 2), 'calc' => $budgetCalc]
        : ['min' => (float) setting('wage_budget_min', '0'), 'max' => (float) setting('wage_budget_max', '0')];
    $maxSessions = (int) setting('max_sessions_week', '10');
    $maxKids = (int) setting('max_kids_per_coach', '12');
    $prevCount = (int) Db::value('SELECT COUNT(*) FROM rota_shifts WHERE week_start = ?', [date('Y-m-d', strtotime($week . ' -7 days'))]);

    // Holidays and sickness: flag anyone on the rota who is booked off
    $leave = leave_between($week, $end);
    $offClashes = [];
    foreach ($shifts as $r) {
        if ($r['status'] === 'planned' && ($off = leave_covering($leave, (int) $r['staff_id'], $r['shift_date']))) {
            $offClashes[] = $r + ['off' => $off];
        }
    }
    $offWeek = [];
    foreach ($leave as $sid => $ls) {
        foreach ($ls as $l) {
            $offWeek[] = $l + ['name' => (string) Db::value('SELECT name FROM staff WHERE id = ?', [$sid])];
        }
    }

    render('staff/rota', compact('week', 'end', 'grid', 'people', 'gaps', 'staffList', 'weekClasses', 'budget', 'maxSessions', 'maxKids', 'prevCount', 'shifts', 'leave', 'offClashes', 'offWeek')
        + ['title' => 'Rota w/c ' . fdate($week, 'j M')]);
}

function rota_add(): void
{
    Auth::requireAdmin();
    $back = '/rota?w=' . week_monday((string) input('date', date('Y-m-d')));
    $date = (string) input('date', '');
    $staff = Db::one('SELECT * FROM staff WHERE id = ?', [(int) input('staff_id', 0)]);
    $role = input('role', 'lead') === 'assistant' ? 'assistant' : 'lead';
    $programmeId = (int) input('programme_id', 0) ?: null;
    $time = null;
    $pitch = preg_replace('/[^0-9A-Za-z]/', '', (string) input('pitch', ''));
    if ($programmeId && ($p = Db::one('SELECT id, name FROM programmes WHERE id = ?', [$programmeId]))) {
        $slot = class_slot($p);
        $time = $slot['time'] ?? null;
        $pitch = $pitch !== '' ? $pitch : ($slot['pitch'] ?? '');
    }
    $t = (string) input('time', '');
    if ($t !== '') {
        $time = RotaImport::time(str_replace(':', '.', $t)) ?? (preg_match('/^\d{2}:\d{2}$/', $t) ? $t . ':00' : null);
    }
    if (!valid_date($date) || !$staff || !$time) {
        flash('Pick a day, a person and a class or time.', 'bad');
        redirect($back);
    }
    $cache = null;
    $programmeId = $programmeId ?? RotaImport::matchClass($date, $time, $pitch, $cache, RotaImport::namesFor($staff));
    $exists = Db::value('SELECT id FROM rota_shifts WHERE shift_date = ? AND start_time = ? AND pitch = ? AND staff_id = ?', [$date, $time, mb_substr($pitch, 0, 10), $staff['id']]);
    if ($exists) {
        flash($staff['name'] . ' is already on that session.', 'bad');
        redirect($back);
    }
    $clash = Db::value("SELECT COUNT(*) FROM rota_shifts WHERE shift_date = ? AND start_time = ? AND staff_id = ? AND status = 'planned'", [$date, $time, $staff['id']]);
    $id = Db::insert('rota_shifts', [
        'week_start' => week_monday($date), 'shift_date' => $date, 'start_time' => $time, 'pitch' => mb_substr($pitch, 0, 10),
        'programme_id' => $programmeId, 'staff_id' => (int) $staff['id'], 'role' => $role,
        'rate' => staff_rate($staff, $role), 'source' => 'manual', 'created_by' => Auth::id(),
    ]);
    audit('rota.add', 'rota_shift', $id, ['staff' => $staff['name'], 'date' => $date, 'time' => $time, 'role' => $role]);
    $off = leave_covering(leave_between($date, $date), (int) $staff['id'], $date);
    $offMsg = $off ? ' Heads up: ' . $staff['name'] . ' is booked off that day (' . strtolower(LEAVE_KINDS[$off['kind']]) . ($off['note'] ? ': ' . $off['note'] : '') . ').' : '';
    flash($staff['name'] . ' added to ' . fdate($date, 'D j M') . ' ' . time_label($time) . ($clash ? ' — note they are already on another pitch at that time.' : '.') . $offMsg, ($clash || $off) ? 'bad' : 'ok');
    redirect($back . '#d-' . $date);
}

function rota_remove(int $id): void
{
    Auth::requireAdmin();
    $r = Db::one('SELECT r.*, s.name FROM rota_shifts r JOIN staff s ON s.id = r.staff_id WHERE r.id = ?', [$id]) ?? not_found();
    Db::run('DELETE FROM rota_shifts WHERE id = ?', [$id]);
    audit('rota.remove', 'rota_shift', $id, ['staff' => $r['name'], 'date' => $r['shift_date'], 'time' => $r['start_time'], 'role' => $r['role']]);
    flash($r['name'] . ' taken off ' . fdate($r['shift_date'], 'D j M') . ' ' . time_label($r['start_time']) . '.');
    redirect('/rota?w=' . $r['week_start'] . '#d-' . $r['shift_date']);
}

function rota_toggle_absent(int $id): void
{
    Auth::requireAdmin();
    $r = Db::one('SELECT r.*, s.name FROM rota_shifts r JOIN staff s ON s.id = r.staff_id WHERE r.id = ?', [$id]) ?? not_found();
    $new = input('absent', '') === '1' ? 'absent' : 'planned';
    Db::run('UPDATE rota_shifts SET status = ?, note = ? WHERE id = ?', [$new, $new === 'absent' ? (mb_substr((string) input('note', ''), 0, 255) ?: null) : null, $id]);
    audit('rota.' . $new, 'rota_shift', $id, ['staff' => $r['name'], 'date' => $r['shift_date']]);
    flash($new === 'absent' ? $r['name'] . ' marked absent — not paid for that session. Add whoever covers it.' : $r['name'] . ' back on the rota.');
    redirect('/rota?w=' . $r['week_start'] . '#d-' . $r['shift_date']);
}

function rota_copy_week(): void
{
    Auth::requireAdmin();
    $week = week_monday((string) input('w', ''));
    $from = date('Y-m-d', strtotime($week . ' -7 days'));
    $staffById = [];
    foreach (Db::all('SELECT * FROM staff') as $s) {
        $staffById[(int) $s['id']] = $s;
    }
    $added = 0;
    $skipped = 0;
    foreach (Db::all("SELECT r.* FROM rota_shifts r JOIN staff s ON s.id = r.staff_id WHERE r.week_start = ? AND r.status = 'planned' AND s.active = 1", [$from]) as $r) {
        $date = date('Y-m-d', strtotime($r['shift_date'] . ' +7 days'));
        $p = $r['programme_id'] ? Db::one('SELECT ends_on FROM programmes WHERE id = ?', [$r['programme_id']]) : null;
        if ($p && $p['ends_on'] && $p['ends_on'] < $date) {
            $skipped++;
            continue;
        }
        $n = Db::run(
            'INSERT IGNORE INTO rota_shifts (week_start, shift_date, start_time, pitch, programme_id, staff_id, role, rate, source, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$week, $date, $r['start_time'], $r['pitch'], $r['programme_id'], $r['staff_id'], $r['role'],
                staff_rate($staffById[(int) $r['staff_id']], $r['role']), 'copy', Auth::id()]
        )->rowCount();
        $added += $n;
    }
    audit('rota.copy', null, null, ['from' => $from, 'to' => $week, 'added' => $added]);
    flash("Copied $added sessions from the week before." . ($skipped ? " $skipped skipped because the class has finished." : '') . ' Check holidays and changes before it goes out.');
    redirect('/rota?w=' . $week);
}

/* ---------- Wage bill ---------- */

/** The wage bill only counts from this date (w/c 2 Nov 2026: when the Ops rota took over). */
function wages_start(): string
{
    $s = (string) setting('wages_start', '2026-11-02');
    return valid_date($s) ? $s : '2026-11-02';
}

/** Wage bill date range, never earlier than wages_start(). */
function wages_range(): array
{
    $r = wages_range_raw();
    $start = wages_start();
    if ($r[0] < $start) {
        $r[0] = $start;
        $r[3] .= ' · counted from ' . fdate($start, 'j M Y');
    }
    return $r;
}

function wages_range_raw(): array
{
    $preset = (string) input('range', 'term');
    $today = date('Y-m-d');
    switch ($preset) {
        case 'week':
            $from = week_monday((string) input('w', $today));
            return [$from, date('Y-m-d', strtotime($from . ' +6 days')), 'week', 'Week of ' . fdate($from)];
        case 'month':
            $m = preg_match('/^\d{4}-\d{2}$/', (string) input('m', '')) ? (string) input('m') : date('Y-m');
            return ["$m-01", date('Y-m-t', strtotime("$m-01")), 'month', date('F Y', strtotime("$m-01"))];
        case 'custom':
            $from = (string) input('from', '');
            $to = (string) input('to', '');
            if (valid_date($from) && valid_date($to) && $from <= $to) {
                return [$from, $to, 'custom', fdate($from) . ' – ' . fdate($to)];
            }
            // fall through to term
        default:
            [$from, $to, $label] = term_range((string) (valid_date((string) input('d', '')) ? input('d') : $today));
            return [$from, $to, 'term', $label];
    }
}

function wages_data(string $from, string $to): array
{
    $weeks = Db::all(
        "SELECT week_start, COUNT(*) AS sessions, COALESCE(SUM(rate), 0) AS cost, SUM(rate IS NULL) AS missing,
            COUNT(DISTINCT staff_id) AS people
         FROM rota_shifts WHERE status = 'planned' AND shift_date BETWEEN ? AND ? GROUP BY week_start ORDER BY week_start",
        [$from, $to]
    );
    $absent = [];
    foreach (Db::all("SELECT week_start, COUNT(*) n FROM rota_shifts WHERE status = 'absent' AND shift_date BETWEEN ? AND ? GROUP BY week_start", [$from, $to]) as $a) {
        $absent[$a['week_start']] = (int) $a['n'];
    }
    $staff = Db::all(
        "SELECT s.id, s.name, s.pay_type, s.lead_rate, s.assistant_rate,
            SUM(r.role = 'lead') AS lead_n, SUM(r.role = 'assistant') AS assistant_n, COALESCE(SUM(r.rate), 0) AS cost,
            SUM(r.rate IS NULL) AS missing
         FROM rota_shifts r JOIN staff s ON s.id = r.staff_id
         WHERE r.status = 'planned' AND r.shift_date BETWEEN ? AND ?
         GROUP BY s.id ORDER BY cost DESC, s.name",
        [$from, $to]
    );
    // Busiest week per person, to flag anyone over the weekly limit
    $busiest = [];
    foreach (Db::all(
        "SELECT staff_id, week_start, COUNT(*) n FROM rota_shifts WHERE status = 'planned' AND shift_date BETWEEN ? AND ?
         GROUP BY staff_id, week_start", [$from, $to]) as $b) {
        $busiest[$b['staff_id']] = max($busiest[$b['staff_id']] ?? 0, (int) $b['n']);
    }
    // Extra payments (1-1s, admin days, bonuses) for freelance staff count in the wage bill (29 Oct 2026)
    if (function_exists('staff_extras_table')) {
        staff_extras_table();
        $byWeek = [];
        $byStaff = [];
        foreach (Db::all("SELECT x.staff_id, x.paid_for, x.amount FROM staff_extras x JOIN staff s ON s.id = x.staff_id
                          WHERE s.pay_type = 'freelance' AND x.paid_for BETWEEN ? AND ?", [$from, $to]) as $x) {
            $wk = week_monday($x['paid_for']);
            $byWeek[$wk] = ($byWeek[$wk] ?? 0.0) + (float) $x['amount'];
            $byStaff[(int) $x['staff_id']] = ($byStaff[(int) $x['staff_id']] ?? 0.0) + (float) $x['amount'];
        }
        foreach ($weeks as &$w) {
            $w['extras'] = $byWeek[$w['week_start']] ?? 0.0;
            $w['cost'] = (float) $w['cost'] + $w['extras'];
            unset($byWeek[$w['week_start']]);
        }
        unset($w);
        foreach ($byWeek as $wk => $amt) {
            $weeks[] = ['week_start' => $wk, 'sessions' => 0, 'cost' => $amt, 'missing' => 0, 'people' => 0, 'extras' => $amt];
        }
        usort($weeks, fn($a, $b) => strcmp($a['week_start'], $b['week_start']));
        foreach ($staff as &$s) {
            $s['extras'] = $byStaff[(int) $s['id']] ?? 0.0;
            $s['cost'] = (float) $s['cost'] + $s['extras'];
            unset($byStaff[(int) $s['id']]);
        }
        unset($s);
        foreach ($byStaff as $sid => $amt) {
            $r = Db::one('SELECT id, name, pay_type, lead_rate, assistant_rate FROM staff WHERE id = ?', [$sid]);
            if ($r) {
                $staff[] = $r + ['lead_n' => 0, 'assistant_n' => 0, 'cost' => $amt, 'missing' => 0, 'extras' => $amt];
            }
        }
        usort($staff, fn($a, $b) => ((float) $b['cost'] <=> (float) $a['cost']) ?: strcmp((string) $a['name'], (string) $b['name']));
    }
    return [$weeks, $staff, $busiest, $absent];
}

function wages_index(): void
{
    require_staff_pay();
    fill_missing_rates();
    [$from, $to, $range, $label] = wages_range();
    [$weeks, $staff, $busiest, $absent] = wages_data($from, $to);
    $total = array_sum(array_map(fn($w) => (float) $w['cost'], $weeks));
    $sessions = array_sum(array_map(fn($w) => (int) $w['sessions'], $weeks));
    $missing = array_sum(array_map(fn($w) => (int) $w['missing'], $weeks));
    // Per-week budgets worked out from each week's classes (29 Oct 2026)
    $tol = (float) setting('wage_budget_tolerance', '5') / 100;
    $weekBudgets = [];
    foreach ($weeks as $wb) {
        if (function_exists('rota_week_budget')) {
            $c = rota_week_budget($wb['week_start']);
            $weekBudgets[$wb['week_start']] = ['min' => round($c['amount'] * (1 - $tol), 2), 'max' => round($c['amount'] * (1 + $tol), 2), 'calc' => $c];
        }
    }
    $avgBudget = $weekBudgets ? array_sum(array_map(fn($b) => (float) $b['calc']['amount'], $weekBudgets)) / count($weekBudgets) : 0.0;
    $budget = $weekBudgets ? ['min' => round($avgBudget * (1 - $tol), 2), 'max' => round($avgBudget * (1 + $tol), 2), 'avg' => round($avgBudget, 2)]
        : ['min' => (float) setting('wage_budget_min', '0'), 'max' => (float) setting('wage_budget_max', '0')];
    $maxSessions = (int) setting('max_sessions_week', '10');

    // Term forecast: weeks already on the rota + an average week for the weeks still to plan.
    $forecast = null;
    if ($range === 'term' && $weeks) {
        // Stop at the last class of the term rather than the end of December.
        $lastClass = (string) Db::value(
            "SELECT MAX(ends_on) FROM programmes WHERE archived = 0 AND type = 'class' AND status IN ('live','pending') AND ends_on BETWEEN ? AND ?",
            [$from, $to]
        );
        $until = $lastClass ?: $to;
        $allWeeks = [];
        for ($d = week_monday($from); $d <= $until; $d = date('Y-m-d', strtotime($d . ' +7 days'))) {
            $allWeeks[] = $d;
        }
        $planned = array_column($weeks, 'week_start');
        $full = array_filter($weeks, fn($w) => (int) $w['sessions'] >= 10);
        $avg = $full ? array_sum(array_map(fn($w) => (float) $w['cost'], $full)) / count($full) : $total / count($weeks);
        $unplanned = count(array_diff($allWeeks, $planned));
        $forecast = ['avg' => $avg, 'unplanned' => $unplanned, 'total' => $total + $avg * $unplanned];
    }
    // Quick summaries: this week, this month, this term (from wages_start)
    $start = wages_start();
    $ref = max(date('Y-m-d'), $start);
    $wk = week_monday($ref);
    [$tFrom, $tTo, $tLabel] = term_range($ref);
    $summ = [];
    foreach ([
        ['This week', 'w/c ' . fdate($wk, 'j M'), $wk, date('Y-m-d', strtotime("$wk +6 days")), '/wages?range=week&w=' . $wk],
        ['This month', date('F Y', strtotime($ref)), max(date('Y-m-01', strtotime($ref)), $start), date('Y-m-t', strtotime($ref)), '/wages?range=month&m=' . substr($ref, 0, 7)],
        ['This term', $tLabel, max($tFrom, $start), $tTo, '/wages'],
    ] as [$sLabel, $sSub, $sFrom, $sTo, $sLink]) {
        [$sw] = wages_data($sFrom, $sTo);
        $summ[] = ['label' => $sLabel, 'sub' => $sSub, 'link' => $sLink,
            'total' => array_sum(array_map(fn($x) => (float) $x['cost'], $sw)), 'sessions' => array_sum(array_map(fn($x) => (int) $x['sessions'], $sw)),
            'weeks' => count($sw)];
    }
    render('staff/wages', compact('from', 'to', 'range', 'label', 'weeks', 'staff', 'busiest', 'absent', 'total', 'sessions', 'missing', 'budget', 'maxSessions', 'forecast', 'summ', 'weekBudgets')
        + ['title' => 'Wage bill']);
}

function wages_export(): void
{
    require_staff_pay();
    [$from, $to] = wages_range();
    [, $staff] = wages_data($from, $to);
    audit('wages.export', null, null, ['from' => $from, 'to' => $to]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="wages-' . $from . '-to-' . $to . '.csv"');
    header('Cache-Control: no-store, private');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Name', 'Pay type', 'Lead sessions', 'Assistant sessions', 'Lead rate', 'Assistant rate', 'Total', 'Sessions with no rate'], ',', '"', '');
    foreach ($staff as $s) {
        fputcsv($out, [$s['name'], PAY_TYPES[$s['pay_type']], (int) $s['lead_n'], (int) $s['assistant_n'],
            $s['lead_rate'], $s['assistant_rate'], number_format((float) $s['cost'], 2, '.', ''), (int) $s['missing']], ',', '"', '');
    }
    fclose($out);
}

function wages_settings_save(): void
{
    require_staff_pay();
    $vals = [
        'wage_budget_min' => parse_money(input('wage_budget_min', '')),
        'wage_budget_max' => parse_money(input('wage_budget_max', '')),
        'max_sessions_week' => (int) input('max_sessions_week', 0) ?: null,
        'max_kids_per_coach' => (int) input('max_kids_per_coach', 0) ?: null,
    ];
    foreach ($vals as $k => $v) {
        if ($v !== null) {
            Db::run('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, (string) $v]);
        }
    }
    audit('wages.settings', null, null, $vals);
    flash('Budget settings saved.');
    redirect('/wages');
}

/* ---------- Import the rota grid from the Operations Master sheet ---------- */

function rota_import_page(): void
{
    Auth::requireAdmin();
    render('staff/import', ['preview' => null, 'title' => 'Import rota']);
}

function rota_import_file(string $token): string
{
    return APP_ROOT . '/storage/rota-import-' . $token . '.txt';
}

/** Parse the uploaded grid and work out what would be imported. */
function rota_import_plan(string $file, int $year): array
{
    $parsed = RotaImport::parse(RotaImport::readFile($file), $year);
    $idx = RotaImport::staffIndex();
    $unknown = [];
    $weeks = [];
    foreach ($parsed['slots'] as $s) {
        $w = &$weeks[$s['week']];
        $w = $w ?? ['shifts' => 0, 'unknown' => 0];
        if (isset($idx[RotaImport::key($s['name'])])) {
            $w['shifts']++;
        } else {
            $w['unknown']++;
            $u = &$unknown[RotaImport::key($s['name'])];
            $u = $u ?? ['name' => $s['name'], 'count' => 0, 'trial' => false, 'examples' => []];
            $u['count']++;
            $u['trial'] = $u['trial'] || $s['trial'];
            if (count($u['examples']) < 2) {
                $u['examples'][] = fdate($s['date'], 'D j M') . ' ' . time_label($s['time']) . ' P' . $s['pitch'];
            }
            unset($u);
        }
        unset($w);
    }
    ksort($weeks);
    foreach ($weeks as $wk => &$w) {
        $w['existing'] = (int) Db::value("SELECT COUNT(*) FROM rota_shifts WHERE week_start = ? AND source IN ('import','copy')", [$wk]);
        $w['manual'] = (int) Db::value("SELECT COUNT(*) FROM rota_shifts WHERE week_start = ? AND source = 'manual'", [$wk]);
    }
    unset($w);
    uasort($unknown, fn($a, $b) => $b['count'] <=> $a['count']);
    return ['slots' => $parsed['slots'], 'weeks' => $weeks, 'unknown' => $unknown];
}

function rota_import_upload(): void
{
    Auth::requireAdmin();
    $f = $_FILES['grid'] ?? null;
    $year = (int) input('year', date('Y'));
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5_000_000 || !preg_match('/\.(csv|tsv|txt)$/i', (string) $f['name'])) {
        flash('Choose the grid tab downloaded as a .csv or .tsv file (under 5 MB).', 'bad');
        redirect('/staff/import');
    }
    $token = bin2hex(random_bytes(12));
    move_uploaded_file($f['tmp_name'], rota_import_file($token));
    $plan = rota_import_plan(rota_import_file($token), $year);
    if (!$plan['weeks']) {
        @unlink(rota_import_file($token));
        flash("Couldn't find any weeks in that file. It needs the \"WC - 7th September\" headings from the grid tab.", 'bad');
        redirect('/staff/import');
    }
    render('staff/import', ['preview' => $plan, 'token' => $token, 'year' => $year, 'filename' => (string) $f['name'], 'title' => 'Import rota']);
}

function rota_import_confirm(): void
{
    Auth::requireAdmin();
    $token = (string) input('token', '');
    $year = (int) input('year', date('Y'));
    if (!preg_match('/^[a-f0-9]{24}$/', $token) || !is_file(rota_import_file($token))) {
        flash('That upload has expired. Upload the file again.', 'bad');
        redirect('/staff/import');
    }
    $file = rota_import_file($token);
    $plan = rota_import_plan($file, $year);
    $pickedWeeks = array_intersect(array_keys($plan['weeks']), (array) ($_POST['weeks'] ?? []));

    // New staff the user ticked
    $created = [];
    foreach ((array) ($_POST['create'] ?? []) as $key => $type) {
        if (!isset($plan['unknown'][$key]) || !isset(PAY_TYPES[$type])) {
            continue;
        }
        $name = mb_substr(ucwords(strtolower($plan['unknown'][$key]['name'])), 0, 120);
        if (!Db::value('SELECT id FROM staff WHERE name = ?', [$name])) {
            $id = Db::insert('staff', ['name' => $name, 'pay_type' => $type, 'lead_rate' => $type === 'freelance' ? null : 0,
                'assistant_rate' => $type === 'freelance' ? null : 0, 'rate_note' => $type === 'freelance' ? 'Rate not set yet' : 'Trial — unpaid',
                'aliases' => strcasecmp($name, $plan['unknown'][$key]['name']) ? $plan['unknown'][$key]['name'] : null]);
            $created[] = $name;
            audit('staff.create', 'staff', $id, ['name' => $name, 'from' => 'rota import']);
        }
    }

    $idx = RotaImport::staffIndex();
    $staffById = [];
    foreach (Db::all('SELECT * FROM staff') as $s) {
        $staffById[(int) $s['id']] = $s;
    }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    $added = 0;
    $replaced = 0;
    $classCache = [];
    try {
        foreach ($pickedWeeks as $wk) {
            $replaced += Db::run("DELETE FROM rota_shifts WHERE week_start = ? AND source IN ('import','copy')", [$wk])->rowCount();
        }
        foreach ($plan['slots'] as $s) {
            if (!in_array($s['week'], $pickedWeeks, true) || !isset($idx[RotaImport::key($s['name'])])) {
                continue;
            }
            $staff = $staffById[$idx[RotaImport::key($s['name'])]];
            $added += Db::run(
                'INSERT IGNORE INTO rota_shifts (week_start, shift_date, start_time, pitch, programme_id, staff_id, role, rate, source, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$s['week'], $s['date'], $s['time'], $s['pitch'], RotaImport::matchClass($s['date'], $s['time'], $s['pitch'], $classCache, RotaImport::namesFor($staff)),
                    (int) $staff['id'], $s['role'], staff_rate($staff, $s['role']), 'import', Auth::id()]
            )->rowCount();
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    @unlink($file);
    audit('rota.import', null, null, ['weeks' => array_values($pickedWeeks), 'added' => $added, 'replaced' => $replaced, 'new_staff' => $created]);
    flash("Imported $added sessions across " . count($pickedWeeks) . ' weeks.' . ($created ? ' Added ' . count($created) . ' new staff: ' . implode(', ', $created) . '.' : ''));
    redirect('/rota?w=' . ($pickedWeeks ? max($pickedWeeks) : week_monday(date('Y-m-d'))));
}
