<?php
declare(strict_types=1);

/*
 * Camp staffing grid (2 Nov 2026). For each open camp day: who's working, their role and their hours.
 * Pay for a day (2 Nov 2026): the amount typed for that day, else the person's own "Camp day" rate (staff page),
 * else the default for their role (set on the grid). Salaried staff with no Camp day rate cost nothing.
 * Ticking 3–5pm adds the late-cover amount (setting camp_late_extra, default £20) on top.
 * A freelance coach's camp day is also saved as a "Camp day" extra payment, so it counts in the wage bill,
 * the monthly coach invoice check and the coach's own My shifts page.
 */

const CAMP_ROLES = ['lead' => 'Camp lead', 'coach' => 'Coach', 'assistant' => 'Assistant'];

function camp_shifts_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS camp_shifts (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        camp_id INT UNSIGNED NOT NULL,
        day DATE NOT NULL,
        staff_id INT UNSIGNED NOT NULL,
        role VARCHAR(12) NOT NULL DEFAULT 'coach',
        start_time TIME NULL,
        end_time TIME NULL,
        rate DECIMAL(8,2) NULL,
        late TINYINT(1) NOT NULL DEFAULT 0,
        extra_id INT UNSIGNED NULL,
        note VARCHAR(255) NULL,
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_camp_shift (day, staff_id),
        INDEX idx_camp_shift_camp (camp_id, day)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** Day rate for a role, or null when it hasn't been set yet. */
function camp_role_rate(string $role): ?float
{
    $v = trim(setting('camp_rate_' . $role, ''));
    return $v === '' ? null : (float) $v;
}

function camp_setting_put(string $k, string $v): void
{
    if (Db::value('SELECT COUNT(*) FROM settings WHERE k = ?', [$k])) {
        Db::run('UPDATE settings SET v = ? WHERE k = ?', [$v, $k]);
    } else {
        Db::run('INSERT INTO settings (k, v) VALUES (?, ?)', [$k, $v]);
    }
}

/** Extra for staying 3–5pm. */
function camp_late_extra(): float
{
    return (float) setting('camp_late_extra', '20');
}

/** Where a day's base pay comes from: 'day' (typed for that day), 'staff' (their Camp day rate), 'salaried', 'role' or null (not set). */
function camp_shift_pay_source(array $shift, ?array $staff): ?string
{
    if ($shift['rate'] !== null && $shift['rate'] !== '') {
        return 'day';
    }
    if ($staff && ($staff['camp_rate'] ?? null) !== null && $staff['camp_rate'] !== '') {
        return 'staff';
    }
    if ($staff && ($staff['pay_type'] ?? 'freelance') !== 'freelance') {
        return 'salaried';
    }
    return camp_role_rate((string) $shift['role']) === null ? null : 'role';
}

/** What a camp day pays this person (null = no rate set yet). */
function camp_shift_pay(array $shift, ?array $staff): ?float
{
    $src = camp_shift_pay_source($shift, $staff);
    $base = match ($src) {
        'day' => (float) $shift['rate'],
        'staff' => (float) $staff['camp_rate'],
        'salaried' => 0.0,
        'role' => (float) camp_role_rate((string) $shift['role']),
        default => null,
    };
    if ($base === null) {
        return null;
    }
    return $src === 'salaried' ? 0.0 : round($base + (!empty($shift['late']) ? camp_late_extra() : 0), 2);
}

function camp_hours_label(?string $from, ?string $to): string
{
    $f = fn($t) => $t ? ltrim(date('g:i', strtotime($t)), '0') . (date('a', strtotime($t)) === 'am' ? 'am' : 'pm') : '';
    return $from || $to ? trim($f($from) . '–' . $f($to), '–') : '';
}

/** Keep the coach's "Camp day" extra payment in step with the shift. */
function camp_shift_sync_extra(int $shiftId): void
{
    camp_shifts_table();
    staff_extras_table();
    $s = Db::one('SELECT cs.*, c.title FROM camp_shifts cs JOIN camps c ON c.id = cs.camp_id WHERE cs.id = ?', [$shiftId]);
    if (!$s) {
        return;
    }
    $staff = Db::one('SELECT * FROM staff WHERE id = ?', [$s['staff_id']]);
    $pay = camp_shift_pay($s, $staff);
    $exists = $s['extra_id'] ? Db::one('SELECT id FROM staff_extras WHERE id = ?', [$s['extra_id']]) : null;
    if ($pay === null || $pay <= 0) {
        if ($exists) {
            Db::run('DELETE FROM staff_extras WHERE id = ?', [$s['extra_id']]);
        }
        Db::run('UPDATE camp_shifts SET extra_id = NULL WHERE id = ?', [$shiftId]);
        return;
    }
    $desc = mb_substr($s['title'] . ' · ' . (CAMP_ROLES[$s['role']] ?? 'Coach') . (($h = camp_hours_label($s['start_time'], $s['end_time'])) ? ' ' . $h : '') . (!empty($s['late']) ? ' (incl. 3–5pm)' : ''), 0, 255);
    if ($exists) {
        Db::run('UPDATE staff_extras SET staff_id = ?, paid_for = ?, kind = ?, description = ?, amount = ? WHERE id = ?', [$s['staff_id'], $s['day'], 'camp', $desc, $pay, $s['extra_id']]);
    } else {
        $eid = Db::insert('staff_extras', ['staff_id' => $s['staff_id'], 'paid_for' => $s['day'], 'kind' => 'camp', 'description' => $desc, 'amount' => $pay, 'created_by' => Auth::id()]);
        Db::run('UPDATE camp_shifts SET extra_id = ? WHERE id = ?', [$eid, $shiftId]);
    }
}

function camp_open_days(int $campId): array
{
    return array_values(array_filter(camp_days($campId), fn($d) => !$d['closed']));
}

/** GET /camps/{id}/staff */
function camps_staff(int $id): void
{
    Auth::require();
    camp_shifts_table();
    $camp = Db::one('SELECT * FROM camps WHERE id = ?', [$id]) ?? not_found();
    $days = camp_open_days($id);
    $staffAll = [];
    foreach (Db::all('SELECT * FROM staff ORDER BY name') as $s) {
        $staffAll[(int) $s['id']] = $s;
    }
    $order = array_flip(array_keys(CAMP_ROLES));
    $byDay = [];
    foreach (Db::all('SELECT * FROM camp_shifts WHERE camp_id = ? ORDER BY day, start_time, id', [$id]) as $s) {
        $s['staff'] = $staffAll[(int) $s['staff_id']] ?? null;
        $s['pay'] = camp_shift_pay($s, $s['staff']);
        $s['pay_src'] = camp_shift_pay_source($s, $s['staff']);
        $byDay[$s['day']][] = $s;
    }
    foreach ($byDay as &$list) {
        usort($list, fn($a, $b) => [$order[$a['role']] ?? 9, (string) $a['start_time'], (string) ($a['staff']['name'] ?? '')] <=> [$order[$b['role']] ?? 9, (string) $b['start_time'], (string) ($b['staff']['name'] ?? '')]);
    }
    unset($list);
    $booked = [];
    if ($days) {
        $in = "'" . implode("','", array_column($days, 'day')) . "'";
        foreach (Db::all("SELECT day, SUM(cancelled = 0) AS n FROM camp_bookings WHERE day IN ($in) GROUP BY day") as $r) {
            $booked[$r['day']] = (int) $r['n'];
        }
    }
    $rates = [];
    foreach (array_keys(CAMP_ROLES) as $r) {
        $rates[$r] = camp_role_rate($r);
    }
    $active = array_values(array_filter($staffAll, fn($s) => (int) $s['active'] === 1));
    $lateExtra = camp_late_extra();
    render('camps/staff', compact('camp', 'days', 'byDay', 'booked', 'rates', 'active', 'lateExtra') + ['title' => 'Staffing · ' . $camp['title']]);
}

/** POST /camps/{id}/staff — act = add | remove | copy | rates */
function camps_staff_save(int $id): void
{
    Auth::require();
    camp_shifts_table();
    $camp = Db::one('SELECT * FROM camps WHERE id = ?', [$id]) ?? not_found();
    $open = array_column(camp_open_days($id), 'day');
    $act = (string) input('act', '');
    $back = "/camps/$id/staff";
    $time = fn($v) => preg_match('/^\d{1,2}:\d{2}$/', (string) $v) ? $v . ':00' : null;

    if ($act === 'rates') {
        Auth::requireAdmin();
        if (!Auth::canSeeStaffPay()) {
            flash('Only Ben, Matt or Shelley can change camp pay.', 'bad'); // 23 Dec 2026
            redirect($back);
        }
        foreach (array_keys(CAMP_ROLES) as $r) {
            $v = trim(str_replace(['£', ','], '', (string) input('rate_' . $r, '')));
            camp_setting_put('camp_rate_' . $r, $v === '' ? '' : number_format(max(0, (float) $v), 2, '.', ''));
        }
        $lv = trim(str_replace(['£', ','], '', (string) input('late_extra', '20')));
        camp_setting_put('camp_late_extra', number_format(max(0, (float) ($lv === '' ? 0 : $lv)), 2, '.', ''));
        // Re-price camp days from today on (days already worked keep what was recorded)
        foreach (Db::all('SELECT id FROM camp_shifts WHERE day >= CURDATE()') as $s) {
            camp_shift_sync_extra((int) $s['id']);
        }
        audit('camp_rates', 'camp', $id, ['lead' => input('rate_lead'), 'coach' => input('rate_coach'), 'assistant' => input('rate_assistant')]);
        flash('Camp day rates saved.');
        redirect($back);
    }
    if ($act === 'add') {
        $day = (string) input('day', '');
        $sid = (int) input('staff_id', 0);
        $role = (string) input('role', 'coach');
        $role = isset(CAMP_ROLES[$role]) ? $role : 'coach';
        $staff = Db::one('SELECT * FROM staff WHERE id = ?', [$sid]);
        if (!in_array($day, $open, true) || !$staff) {
            flash('Pick a camp day and a member of staff.', 'bad');
            redirect($back);
        }
        $rateIn = trim(str_replace(['£', ','], '', (string) input('rate', '')));
        $rate = $rateIn === '' ? null : round(max(0, (float) $rateIn), 2);
        if (!Auth::canSeeStaffPay()) {
            // 23 Dec 2026: logins without staff pay can't see or set pay, so a day's own rate stays as it was
            $was = Db::value('SELECT rate FROM camp_shifts WHERE camp_id = ? AND day = ? AND staff_id = ?', [$id, $day, $sid]);
            $rate = $was === null ? null : (float) $was;
        }
        $late = input('late') === '1' ? 1 : 0;
        $start = $time(input('start_time')) ?? '08:30:00';
        $end = $time(input('end_time')) ?? '15:30:00';
        if ($late && $end < '17:00:00') {
            $end = '17:00:00'; // 3–5pm ticked: they finish at 5
        } elseif (!$late && $end > '15:30:00' && $end <= '17:00:00' && input('was_late') === '1') {
            $end = '15:30:00'; // 3–5pm unticked: back to the normal finish
        }
        $other = Db::one('SELECT cs.id, c.title FROM camp_shifts cs JOIN camps c ON c.id = cs.camp_id WHERE cs.day = ? AND cs.staff_id = ?', [$day, $sid]);
        if ($other && !Db::value('SELECT COUNT(*) FROM camp_shifts WHERE id = ? AND camp_id = ?', [$other['id'], $id])) {
            flash($staff['name'] . ' is already on ' . $other['title'] . ' that day.', 'bad');
            redirect($back);
        }
        if ($other) {
            Db::run('UPDATE camp_shifts SET role = ?, start_time = ?, end_time = ?, rate = ?, late = ? WHERE id = ?', [$role, $start, $end, $rate, $late, $other['id']]);
            $shiftId = (int) $other['id'];
            $msg = 'Updated ' . $staff['name'] . ' on ' . fdate($day, 'D j M') . '.';
        } else {
            $shiftId = (int) Db::insert('camp_shifts', ['camp_id' => $id, 'day' => $day, 'staff_id' => $sid, 'role' => $role, 'start_time' => $start, 'end_time' => $end, 'rate' => $rate, 'late' => $late, 'created_by' => Auth::id()]);
            $msg = $staff['name'] . ' added to ' . fdate($day, 'D j M') . ' as ' . strtolower(CAMP_ROLES[$role]) . '.';
        }
        camp_shift_sync_extra($shiftId);
        audit('camp_shift_set', 'camp', $id, ['day' => $day, 'staff' => $sid, 'role' => $role, 'start' => $start, 'end' => $end, 'rate' => $rate, 'late' => $late]);
        flash($msg);
        redirect($back . '#day-' . $day);
    }
    if ($act === 'remove') {
        $s = Db::one('SELECT cs.*, st.name FROM camp_shifts cs LEFT JOIN staff st ON st.id = cs.staff_id WHERE cs.id = ? AND cs.camp_id = ?', [(int) input('shift_id', 0), $id]);
        if ($s) {
            if ($s['extra_id']) {
                staff_extras_table();
                Db::run('DELETE FROM staff_extras WHERE id = ?', [$s['extra_id']]);
            }
            Db::run('DELETE FROM camp_shifts WHERE id = ?', [$s['id']]);
            audit('camp_shift_removed', 'camp', $id, $s);
            flash(($s['name'] ?? 'Staff member') . ' taken off ' . fdate($s['day'], 'D j M') . '.');
            redirect($back . '#day-' . $s['day']);
        }
        redirect($back);
    }
    if ($act === 'copy') {
        $from = (string) input('from_day', '');
        $to = array_values(array_intersect(array_map('strval', (array) ($_POST['to'] ?? [])), $open));
        if (!in_array($from, $open, true) || !$to) {
            flash('Tick the days to copy to.', 'bad');
            redirect($back);
        }
        $src = Db::all('SELECT * FROM camp_shifts WHERE camp_id = ? AND day = ?', [$id, $from]);
        $added = 0;
        foreach ($to as $d) {
            if ($d === $from) {
                continue;
            }
            foreach ($src as $s) {
                if (Db::value('SELECT COUNT(*) FROM camp_shifts WHERE day = ? AND staff_id = ?', [$d, $s['staff_id']])) {
                    continue;
                }
                $nid = (int) Db::insert('camp_shifts', ['camp_id' => $id, 'day' => $d, 'staff_id' => $s['staff_id'], 'role' => $s['role'], 'start_time' => $s['start_time'], 'end_time' => $s['end_time'], 'rate' => $s['rate'], 'late' => (int) $s['late'], 'created_by' => Auth::id()]);
                camp_shift_sync_extra($nid);
                $added++;
            }
        }
        audit('camp_shifts_copied', 'camp', $id, ['from' => $from, 'to' => $to, 'added' => $added]);
        flash($added ? "Copied: $added shift" . ($added === 1 ? '' : 's') . ' added.' : 'Nothing to copy (everyone was already on those days).');
        redirect($back);
    }
    redirect($back);
}
