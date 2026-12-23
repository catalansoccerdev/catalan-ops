<?php
declare(strict_types=1);

/*
 * 1-1 sessions (6 Nov 2026). Replaces the 1-1 spreadsheet.
 *
 * - Coaches have regular weekly 1-1 slots (one2one_slots). On the schedule (/one2one) each slot shows,
 *   week by week, Booked (child + price), A = available to book, or U = coach not available (one2one_blocks).
 * - The sales team books a 1-1 from the customer's account: child, date/time, coach, cost to the parent
 *   and the coach's pay (optionally repeating weekly). Each 1-1 is one row in one2one_sessions.
 * - Each 1-1 raises its own invoice dated ON THE DAY OF THE 1-1 (Matt: it belongs to the month it's
 *   scheduled, not the day it was booked), and adds the coach's pay as a "1-1 session" staff extra on
 *   the same date, so it lands in that month's wage bill and coach invoice.
 * - 1-1s show in the coach's My shifts, check-in and check-in push reminders.
 */

const O2O_DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
const O2O_DEFAULT_PRICE = 50.00;

function o2o_ready(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS one2one_slots (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        staff_id INT UNSIGNED NOT NULL,
        dow TINYINT UNSIGNED NOT NULL,
        start_time TIME NOT NULL,
        end_time TIME NULL,
        price DECIMAL(8,2) NOT NULL DEFAULT 50.00,
        coach_pay DECIMAL(8,2) NULL,
        active TINYINT(1) NOT NULL DEFAULT 1,
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_o2o_slot_staff (staff_id, active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    Db::run("CREATE TABLE IF NOT EXISTS one2one_blocks (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        slot_id INT UNSIGNED NOT NULL,
        day DATE NOT NULL,
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_o2o_block (slot_id, day)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    Db::run("CREATE TABLE IF NOT EXISTS one2one_sessions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        family_id INT UNSIGNED NOT NULL,
        child_id INT UNSIGNED NULL,
        staff_id INT UNSIGNED NOT NULL,
        slot_id INT UNSIGNED NULL,
        session_date DATE NOT NULL,
        start_time TIME NOT NULL,
        end_time TIME NULL,
        price DECIMAL(8,2) NOT NULL DEFAULT 0,
        coach_pay DECIMAL(8,2) NOT NULL DEFAULT 0,
        status VARCHAR(12) NOT NULL DEFAULT 'booked',
        note VARCHAR(255) NULL,
        invoice_id INT UNSIGNED NULL,
        extra_id INT UNSIGNED NULL,
        checked_in_at DATETIME NULL,
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        cancelled_at DATETIME NULL,
        KEY idx_o2o_date (session_date),
        KEY idx_o2o_family (family_id),
        KEY idx_o2o_staff (staff_id, session_date),
        KEY idx_o2o_slot (slot_id, session_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (function_exists('staff_extras_table')) {
        staff_extras_table();
    }
    $ready = true;
}

/* ---------- small helpers ---------- */

/** 'HH:MM' (from <input type=time>) -> 'HH:MM:00', or null. */
function o2o_time(?string $t): ?string
{
    $t = trim((string) $t);
    if (!preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $t, $m) || (int) $m[1] > 23 || (int) $m[2] > 59) {
        return null;
    }
    return sprintf('%02d:%02d:00', (int) $m[1], (int) $m[2]);
}

function o2o_money_in(string $key): ?float
{
    $v = str_replace(['£', ','], '', (string) input($key, ''));
    if ($v === '' || !is_numeric($v)) {
        return null;
    }
    $f = round((float) $v, 2);
    return ($f < 0 || $f > 5000) ? null : $f;
}

function o2o_date_ok(string $d): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
}

function o2o_monday(string $d): string
{
    return date('Y-m-d', strtotime($d . ' -' . ((int) date('N', strtotime($d)) - 1) . ' days'));
}

/** "9am", "3:45pm" */
function o2o_t(?string $t): string
{
    if (!$t) {
        return '';
    }
    $ts = strtotime('2000-01-01 ' . $t);
    return date('i', $ts) === '00' ? date('ga', $ts) : date('g:ia', $ts);
}

function o2o_hours(?string $start, ?string $end): string
{
    return o2o_t($start) . ($end ? '–' . o2o_t($end) : '');
}

function o2o_staff_list(): array
{
    return Db::all('SELECT id, name FROM staff WHERE active = 1 ORDER BY name');
}

/** The coach's regular slot this 1-1 sits in (same weekday and start time), if any. */
function o2o_slot_for(int $staffId, string $date, string $start): ?array
{
    return Db::one('SELECT * FROM one2one_slots WHERE staff_id = ? AND dow = ? AND start_time = ? AND active = 1 LIMIT 1',
        [$staffId, (int) date('N', strtotime($date)), $start]);
}

function o2o_session_full(int $id): ?array
{
    o2o_ready();
    return Db::one(
        "SELECT o.*, s.name AS staff_name, f.name AS family_name,
            TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS child_name
         FROM one2one_sessions o JOIN staff s ON s.id = o.staff_id JOIN families f ON f.id = o.family_id
         LEFT JOIN children c ON c.id = o.child_id WHERE o.id = ?",
        [$id]
    );
}

function o2o_label(array $o): string
{
    $who = trim((string) ($o['child_name'] ?? '')) ?: (string) ($o['family_name'] ?? '');
    return '1-1 session: ' . $who . ' · ' . date('D j M', strtotime($o['session_date'])) . ' ' . o2o_t($o['start_time']) . ' · ' . ($o['staff_name'] ?? '');
}

/**
 * Keep the parent's invoice and the coach's pay in step with the 1-1.
 * Invoice and pay are both dated on the day of the 1-1.
 */
function o2o_sync(int $id): string
{
    $o = o2o_session_full($id);
    if (!$o) {
        return '';
    }
    $warn = '';
    $live = $o['status'] === 'booked';

    // Coach pay (staff extra, kind one_to_one)
    $extra = $o['extra_id'] ? Db::one('SELECT id FROM staff_extras WHERE id = ?', [(int) $o['extra_id']]) : null;
    $pay = (float) $o['coach_pay'];
    if (!$live || $pay <= 0) {
        if ($extra) {
            Db::run('DELETE FROM staff_extras WHERE id = ?', [(int) $o['extra_id']]);
        }
        Db::run('UPDATE one2one_sessions SET extra_id = NULL WHERE id = ?', [$id]);
    } else {
        $desc = mb_substr('1-1: ' . (trim((string) $o['child_name']) ?: $o['family_name']) . ' ' . o2o_hours($o['start_time'], $o['end_time']), 0, 255);
        if ($extra) {
            Db::run('UPDATE staff_extras SET staff_id = ?, paid_for = ?, kind = ?, description = ?, amount = ? WHERE id = ?',
                [(int) $o['staff_id'], $o['session_date'], 'one_to_one', $desc, $pay, (int) $o['extra_id']]);
        } else {
            $eid = Db::insert('staff_extras', ['staff_id' => (int) $o['staff_id'], 'paid_for' => $o['session_date'], 'kind' => 'one_to_one',
                'description' => $desc, 'amount' => $pay, 'created_by' => Auth::id()]);
            Db::run('UPDATE one2one_sessions SET extra_id = ? WHERE id = ?', [$eid, $id]);
        }
    }

    // Parent's invoice
    $inv = $o['invoice_id'] ? Db::one('SELECT * FROM invoices WHERE id = ?', [(int) $o['invoice_id']]) : null;
    $price = (float) $o['price'];
    $paid = $inv ? (float) $inv['paid_amount'] : 0.0;
    if (!$live || $price <= 0) {
        if ($inv && $inv['status'] !== 'void') {
            if ($paid > 0.004) {
                $warn = 'Its invoice has ' . money($paid) . ' paid on it, so it was left as it is. Give credit or a refund from the family page.';
            } else {
                Db::run("UPDATE invoices SET status = 'void', updated_at = NOW() WHERE id = ?", [(int) $inv['id']]);
                audit('invoice_voided', 'invoice', (int) $inv['id'], ['reason' => '1-1 cancelled', 'was' => $inv['status']]);
            }
        }
        return $warn;
    }
    $desc = mb_substr(o2o_label($o), 0, 255);
    if (!$inv || $inv['status'] === 'void') {
        $iid = invoice_create(['family_id' => (int) $o['family_id'], 'programme_id' => null, 'enrolment_id' => null, 'description' => $desc,
            'total' => $price, 'method' => null, 'issued_on' => $o['session_date'], 'notes' => null]);
        Db::run('UPDATE one2one_sessions SET invoice_id = ? WHERE id = ?', [$iid, $id]);
    } else {
        Db::run('UPDATE invoices SET description = ?, total = ?, issued_on = ?, status = ?, updated_at = NOW() WHERE id = ?',
            [$desc, $price, $o['session_date'], invoice_status_for($price, $paid, (string) $inv['status']), (int) $inv['id']]);
    }
    return $warn;
}

/* ---------- coach side: My shifts, check-in, push reminders ---------- */

/** 1-1s shaped like rota rows (src = one2one) for one coach or everyone. */
function o2o_shifts_between(?int $staffId, string $from, string $to): array
{
    static $exists = null;
    if ($exists === null) {
        $exists = (bool) Db::one("SHOW TABLES LIKE 'one2one_sessions'");
    }
    if (!$exists) {
        return [];
    }
    $rows = Db::all(
        "SELECT o.id, o.staff_id, o.session_date, o.start_time, o.end_time, o.checked_in_at, s.name AS staff_name, s.checkin_exempt,
            TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS child_name, c.date_of_birth AS child_dob, f.name AS family_name
         FROM one2one_sessions o JOIN staff s ON s.id = o.staff_id JOIN families f ON f.id = o.family_id
         LEFT JOIN children c ON c.id = o.child_id
         WHERE o.status = 'booked' AND o.session_date BETWEEN ? AND ? " . ($staffId !== null ? 'AND o.staff_id = ? ' : '') . "
         ORDER BY o.session_date, o.start_time",
        $staffId !== null ? [$from, $to, $staffId] : [$from, $to]
    );
    foreach ($rows as &$r) {
        $r['src'] = 'one2one';
        $r['shift_date'] = $r['session_date'];
        $r['pitch'] = '';
        $r['note'] = '';
        $r['role'] = 'lead';
        $r['role_label'] = '1-1 coach';
        // 30 Nov 2026 (Matt): show the child's age on the session date so the coach can plan for them
        $r['child_age'] = !empty($r['child_dob']) ? (int) (new DateTime($r['child_dob']))->diff(new DateTime($r['session_date']))->y : null;
        $r['class_name'] = '1-1: ' . (trim((string) $r['child_name']) ?: $r['family_name']) . ($r['child_age'] !== null ? ' (age ' . $r['child_age'] . ')' : '') . ' · ' . o2o_hours($r['start_time'], $r['end_time']);
    }
    unset($r);
    return $rows;
}

/* ---------- schedule page ---------- */

/** GET /one2one */
function o2o_index(): void
{
    Auth::require();
    o2o_ready();
    $weeks = max(1, min(12, (int) input('weeks', 6)));
    $start = (string) input('week', '');
    $from = o2o_monday(o2o_date_ok($start) ? $start : date('Y-m-d'));
    $to = date('Y-m-d', strtotime($from . ' +' . ($weeks * 7 - 1) . ' days'));
    $today = date('Y-m-d');

    $slots = Db::all(
        "SELECT sl.*, s.name AS staff_name FROM one2one_slots sl JOIN staff s ON s.id = sl.staff_id
         WHERE sl.active = 1 ORDER BY s.name, sl.dow, sl.start_time"
    );
    $sessions = Db::all(
        "SELECT o.*, s.name AS staff_name, f.name AS family_name,
            TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS child_name, i.status AS invoice_status, i.total - i.paid_amount AS invoice_owed
         FROM one2one_sessions o JOIN staff s ON s.id = o.staff_id JOIN families f ON f.id = o.family_id
         LEFT JOIN children c ON c.id = o.child_id LEFT JOIN invoices i ON i.id = o.invoice_id
         WHERE o.status = 'booked' AND o.session_date BETWEEN ? AND ? ORDER BY o.session_date, o.start_time",
        [$from, $to]
    );
    $blocks = [];
    foreach (Db::all('SELECT slot_id, day FROM one2one_blocks WHERE day BETWEEN ? AND ?', [$from, $to]) as $b) {
        $blocks[$b['slot_id'] . '|' . $b['day']] = true;
    }
    $bySlot = [];
    $other = [];
    foreach ($sessions as $s) {
        if ($s['slot_id']) {
            $bySlot[$s['slot_id'] . '|' . $s['session_date']][] = $s;
        } else {
            $other[] = $s;
        }
    }
    $mondays = [];
    for ($w = 0; $w < $weeks; $w++) {
        $mondays[] = date('Y-m-d', strtotime($from . " +$w weeks"));
    }

    // Per coach: slots with a cell per week, free count and revenue per week.
    $coaches = [];
    $weekTotals = array_fill_keys($mondays, ['revenue' => 0.0, 'free' => 0, 'booked' => 0]);
    foreach ($slots as $sl) {
        $sid = (int) $sl['staff_id'];
        if (!isset($coaches[$sid])) {
            $coaches[$sid] = ['id' => $sid, 'name' => $sl['staff_name'], 'slots' => [], 'free' => 0,
                'revenue' => array_fill_keys($mondays, 0.0)];
        }
        $cells = [];
        foreach ($mondays as $mon) {
            $day = date('Y-m-d', strtotime($mon . ' +' . ((int) $sl['dow'] - 1) . ' days'));
            $k = $sl['id'] . '|' . $day;
            $booked = $bySlot[$k] ?? [];
            if ($booked) {
                $state = 'booked';
            } elseif (isset($blocks[$k])) {
                $state = 'off';
            } elseif ($day < $today) {
                $state = 'past';
            } else {
                $state = 'free';
            }
            $rev = array_sum(array_map(fn($b) => (float) $b['price'], $booked));
            $coaches[$sid]['revenue'][$mon] += $rev;
            $weekTotals[$mon]['revenue'] += $rev;
            if ($state === 'free') {
                $coaches[$sid]['free']++;
                $weekTotals[$mon]['free']++;
            }
            if ($booked) {
                $weekTotals[$mon]['booked'] += count($booked);
            }
            $cells[$mon] = ['day' => $day, 'state' => $state, 'sessions' => $booked, 'revenue' => $rev];
        }
        $coaches[$sid]['slots'][] = $sl + ['cells' => $cells];
    }
    foreach ($other as $s) {
        $mon = o2o_monday($s['session_date']);
        if (isset($weekTotals[$mon])) {
            $weekTotals[$mon]['revenue'] += (float) $s['price'];
            $weekTotals[$mon]['booked']++;
            if (isset($coaches[(int) $s['staff_id']])) {
                $coaches[(int) $s['staff_id']]['revenue'][$mon] += (float) $s['price'];
            }
        }
    }

    render('staff/one2one', [
        'title' => '1-1 sessions',
        'coaches' => array_values($coaches),
        'mondays' => $mondays,
        'weekTotals' => $weekTotals,
        'other' => $other,
        'from' => $from,
        'weeks' => $weeks,
        'staffList' => o2o_staff_list(),
        'allSlots' => $slots,
    ]);
}

/** POST /one2one/slots — add a regular weekly slot for a coach. */
function o2o_slot_add(): void
{
    Auth::require();
    o2o_ready();
    $staffId = (int) input('staff_id', 0);
    $dow = (int) input('dow', 0);
    $start = o2o_time((string) input('start_time', ''));
    $end = o2o_time((string) input('end_time', ''));
    $price = o2o_money_in('price');
    $pay = Auth::canSeeStaffPay() ? o2o_money_in('coach_pay') : null; // 23 Dec 2026: pay set by Ben, Matt or Shelley
    if (!$staffId || !isset(O2O_DAYS[$dow]) || !$start || $price === null) {
        flash('Choose the coach, day, start time and price for the slot.', 'bad');
        redirect('/one2one#slots');
    }
    if (!$end) {
        $end = date('H:i:s', strtotime("2000-01-01 $start +1 hour"));
    }
    if (Db::one('SELECT id FROM one2one_slots WHERE staff_id = ? AND dow = ? AND start_time = ? AND active = 1', [$staffId, $dow, $start])) {
        flash('That coach already has a 1-1 slot then.', 'warn');
        redirect('/one2one#slots');
    }
    $id = Db::insert('one2one_slots', ['staff_id' => $staffId, 'dow' => $dow, 'start_time' => $start, 'end_time' => $end,
        'price' => $price, 'coach_pay' => $pay, 'active' => 1, 'created_by' => Auth::id()]);
    // Link any 1-1s already booked at that time
    Db::run("UPDATE one2one_sessions SET slot_id = ? WHERE (slot_id IS NULL OR slot_id IN (SELECT id FROM one2one_slots WHERE active = 0)) AND staff_id = ? AND start_time = ? AND WEEKDAY(session_date) + 1 = ? AND status = 'booked'",
        [$id, $staffId, $start, $dow]);
    audit('one2one.slot_added', 'staff', $staffId, ['slot' => $id, 'dow' => $dow, 'start' => $start]);
    flash('Slot added: ' . O2O_DAYS[$dow] . ' ' . o2o_hours($start, $end) . '.');
    redirect('/one2one#slots');
}

/** POST /one2one/slots/{id} — change a slot's times, price or pay (future bookings keep their own price). */
function o2o_slot_update(int $id): void
{
    Auth::require();
    o2o_ready();
    $sl = Db::one('SELECT * FROM one2one_slots WHERE id = ?', [$id]) ?? not_found();
    $price = o2o_money_in('price');
    $pay = Auth::canSeeStaffPay() ? o2o_money_in('coach_pay') : ($sl['coach_pay'] !== null ? (float) $sl['coach_pay'] : null); // keep it unless they can see pay
    $end = o2o_time((string) input('end_time', '')) ?: $sl['end_time'];
    if ($price === null) {
        flash('Enter a price.', 'bad');
        redirect('/one2one#slots');
    }
    Db::run('UPDATE one2one_slots SET price = ?, coach_pay = ?, end_time = ? WHERE id = ?', [$price, $pay, $end, $id]);
    flash('Slot updated. Prices on 1-1s already booked haven\'t changed.');
    redirect('/one2one#slots');
}

/** POST /one2one/slots/{id}/remove — stop offering a slot (bookings stay). */
function o2o_slot_remove(int $id): void
{
    Auth::require();
    o2o_ready();
    $sl = Db::one('SELECT * FROM one2one_slots WHERE id = ?', [$id]) ?? not_found();
    Db::run('UPDATE one2one_slots SET active = 0 WHERE id = ?', [$id]);
    // 18 Nov 2026: unlink every 1-1 in the removed slot (past ones too), so they show under "Other 1-1s" instead of disappearing
    Db::run("UPDATE one2one_sessions SET slot_id = NULL WHERE slot_id = ?", [$id]);
    audit('one2one.slot_removed', 'staff', (int) $sl['staff_id'], ['slot' => $id]);
    flash('Slot removed. Any 1-1s already booked in it are still booked.');
    redirect('/one2one#slots');
}

/** POST /one2one/slots/{id}/block — mark the coach not available (U) for one date, or free it again. */
function o2o_slot_block(int $id): void
{
    Auth::require();
    o2o_ready();
    Db::one('SELECT id FROM one2one_slots WHERE id = ?', [$id]) ?? not_found();
    $day = (string) input('day', '');
    $back = '/one2one?week=' . urlencode((string) input('week', '')) . '&weeks=' . (int) input('weeks', 6);
    if (!o2o_date_ok($day)) {
        redirect($back);
    }
    if (Db::one('SELECT id FROM one2one_blocks WHERE slot_id = ? AND day = ?', [$id, $day])) {
        Db::run('DELETE FROM one2one_blocks WHERE slot_id = ? AND day = ?', [$id, $day]);
        flash(fdate($day, 'D j M') . ' is available to book again.');
    } else {
        Db::insert('one2one_blocks', ['slot_id' => $id, 'day' => $day, 'created_by' => Auth::id()]);
        flash(fdate($day, 'D j M') . ' marked as not available.');
    }
    redirect($back);
}

/** GET /one2one/book?slot=&date= — find the customer for a free slot. */
function o2o_book_find(): void
{
    Auth::require();
    o2o_ready();
    $slotId = (int) input('slot', 0);
    $date = (string) input('date', '');
    $slot = $slotId ? Db::one('SELECT sl.*, s.name AS staff_name FROM one2one_slots sl JOIN staff s ON s.id = sl.staff_id WHERE sl.id = ?', [$slotId]) : null;
    $q = trim((string) input('q', ''));
    $results = [];
    if (mb_strlen($q) >= 2) {
        $like = '%' . $q . '%';
        $digits = preg_replace('/\D+/', '', $q);
        $results = Db::all(
            "SELECT DISTINCT f.id, f.name, f.legacy_id, f.membership_status FROM families f LEFT JOIN children c ON c.family_id = f.id
             WHERE f.name LIKE ? OR f.legacy_id LIKE ? OR f.email LIKE ? OR CONCAT(c.first_name, ' ', c.last_name) LIKE ?"
             . (strlen($digits) >= 6 ? ' OR REPLACE(f.phone, \' \', \'\') LIKE ?' : '') . " ORDER BY f.name LIMIT 30",
            strlen($digits) >= 6 ? [$like, $like, $like, $like, '%' . $digits . '%'] : [$like, $like, $like, $like]
        );
    }
    render('staff/one2one_find', ['title' => 'Book a 1-1', 'slot' => $slot, 'date' => o2o_date_ok($date) ? $date : '', 'q' => $q, 'results' => $results]);
}

/* ---------- booking from the customer's account ---------- */

function o2o_family_or_404(int $id): array
{
    return Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
}

/** GET /families/{id}/one2one/new */
function o2o_new(int $familyId): void
{
    Auth::require();
    o2o_ready();
    $family = o2o_family_or_404($familyId);
    $children = Db::all('SELECT * FROM children WHERE family_id = ? ORDER BY first_name', [$familyId]);
    $slot = ($sid = (int) input('slot', 0)) ? Db::one('SELECT * FROM one2one_slots WHERE id = ?', [$sid]) : null;
    $date = (string) input('date', '');
    $last = Db::one("SELECT * FROM one2one_sessions WHERE family_id = ? AND status = 'booked' ORDER BY session_date DESC, id DESC LIMIT 1", [$familyId]);
    $o = [
        'id' => 0,
        'child_id' => $last['child_id'] ?? (count($children) === 1 ? $children[0]['id'] : ''),
        'staff_id' => $slot['staff_id'] ?? ($last['staff_id'] ?? ''),
        'session_date' => o2o_date_ok($date) ? $date : '',
        'start_time' => $slot['start_time'] ?? ($last['start_time'] ?? ''),
        'end_time' => $slot['end_time'] ?? ($last['end_time'] ?? ''),
        'price' => $slot['price'] ?? ($last['price'] ?? O2O_DEFAULT_PRICE),
        'coach_pay' => $slot['coach_pay'] ?? ($last['coach_pay'] ?? ''),
        'note' => '',
    ];
    if (function_exists('o2oreq_prefill')) {
        $o = o2oreq_prefill($o, (int) input('req', 0)); // 18 Dec 2026: approving a coach's request
    }
    render('families/one2one_form', ['title' => 'Book a 1-1 · ' . $family['name'], 'family' => $family, 'children' => $children,
        'o' => $o, 'staffList' => o2o_staff_list(), 'slot' => $slot]);
}

/** Coach pay for a 1-1 booked by someone who can't see pay: the coach's slot at that time, else their last 1-1, else 0. */
function o2o_default_pay(int $staffId, string $date, string $start): float
{
    if (!$staffId) {
        return 0.0;
    }
    $dow = o2o_date_ok($date) ? (int) date('N', strtotime($date)) : 0;
    $v = $dow && $start !== '' ? Db::value('SELECT coach_pay FROM one2one_slots WHERE staff_id = ? AND dow = ? AND start_time = ? AND active = 1 AND coach_pay IS NOT NULL LIMIT 1', [$staffId, $dow, $start]) : null;
    if ($v === null) {
        $v = Db::value("SELECT coach_pay FROM one2one_slots WHERE staff_id = ? AND active = 1 AND coach_pay IS NOT NULL ORDER BY id DESC LIMIT 1", [$staffId]);
    }
    if ($v === null) {
        $v = Db::value("SELECT coach_pay FROM one2one_sessions WHERE staff_id = ? AND status = 'booked' ORDER BY session_date DESC, id DESC LIMIT 1", [$staffId]);
    }
    return $v === null ? 0.0 : (float) $v;
}

/** Read and check the booking form. Returns [data, error]. */
function o2o_form_input(array $family): array
{
    $childId = (int) input('child_id', 0);
    $staffId = (int) input('staff_id', 0);
    $date = (string) input('session_date', '');
    $start = o2o_time((string) input('start_time', ''));
    $end = o2o_time((string) input('end_time', ''));
    $price = o2o_money_in('price');
    $pay = Auth::canSeeStaffPay() ? o2o_money_in('coach_pay') : o2o_default_pay($staffId, $date, (string) $start); // 23 Dec 2026
    $note = mb_substr(trim((string) input('note', '')), 0, 255);
    if ($childId && !Db::one('SELECT id FROM children WHERE id = ? AND family_id = ?', [$childId, (int) $family['id']])) {
        $childId = 0;
    }
    $hasChildren = (bool) Db::one('SELECT id FROM children WHERE family_id = ? LIMIT 1', [(int) $family['id']]);
    $err = '';
    if ($hasChildren && !$childId) {
        $err = 'Choose which child the 1-1 is for.';
    } elseif (!$staffId || !Db::one('SELECT id FROM staff WHERE id = ?', [$staffId])) {
        $err = 'Choose the coach.';
    } elseif (!o2o_date_ok($date)) {
        $err = 'Choose the date.';
    } elseif (!$start) {
        $err = 'Enter the start time.';
    } elseif ($price === null) {
        $err = 'Enter the cost to the parent (0 if it\'s free).';
    } elseif ($pay === null) {
        $err = 'Enter what the coach is paid for it (0 if nothing).';
    } elseif ($end && $end <= $start) {
        $err = 'The end time must be after the start time.';
    }
    if (!$end && $start) {
        $end = date('H:i:s', strtotime("2000-01-01 $start +1 hour"));
    }
    return [['child_id' => $childId ?: null, 'staff_id' => $staffId, 'session_date' => $date, 'start_time' => $start, 'end_time' => $end,
        'price' => $price, 'coach_pay' => $pay, 'note' => $note ?: null], $err];
}

/** POST /families/{id}/one2one — book one 1-1, or the same time weekly for N weeks. */
function o2o_create(int $familyId): void
{
    Auth::require();
    o2o_ready();
    $family = o2o_family_or_404($familyId);
    [$d, $err] = o2o_form_input($family);
    $back = "/families/$familyId/one2one/new?" . http_build_query(['date' => (string) input('session_date', ''), 'slot' => (int) input('slot', 0), 'req' => (int) input('req', 0)]);
    if ($err) {
        flash($err, 'bad');
        redirect($back);
    }
    $repeat = max(1, min(12, (int) input('repeat', 1)));
    $made = [];
    $skipped = [];
    for ($w = 0; $w < $repeat; $w++) {
        $day = date('Y-m-d', strtotime($d['session_date'] . " +$w weeks"));
        $slot = o2o_slot_for($d['staff_id'], $day, $d['start_time']);
        if ($slot && Db::one('SELECT id FROM one2one_blocks WHERE slot_id = ? AND day = ?', [(int) $slot['id'], $day])) {
            $skipped[] = fdate($day, 'D j M') . ' (coach not available)';
            continue;
        }
        if ($d['child_id'] && Db::one("SELECT id FROM one2one_sessions WHERE child_id = ? AND session_date = ? AND start_time = ? AND status = 'booked'",
            [$d['child_id'], $day, $d['start_time']])) {
            $skipped[] = fdate($day, 'D j M') . ' (already booked)';
            continue;
        }
        // 26 Nov 2026: the week's date must win over the form's first date ($d + [...] kept $d's session_date, so every repeat landed on week 1)
        $id = Db::insert('one2one_sessions', ['family_id' => $familyId, 'slot_id' => $slot['id'] ?? null, 'session_date' => $day,
            'status' => 'booked', 'created_by' => Auth::id()] + $d);
        o2o_sync($id);
        $made[] = $id;
    }
    audit('one2one.booked', 'family', $familyId, ['sessions' => $made, 'skipped' => $skipped]);
    if (!$made) {
        flash('Nothing booked: ' . implode(', ', $skipped) . '.', 'warn');
        redirect($back);
    }
    if (function_exists('o2oreq_mark_booked')) {
        o2oreq_mark_booked((int) input('req', 0), (int) $made[0]);
    }
    $o = o2o_session_full($made[0]);
    $msg = count($made) === 1
        ? '1-1 booked: ' . (trim((string) $o['child_name']) ?: $family['name']) . ', ' . fdate($o['session_date'], 'D j M') . ' ' . o2o_t($o['start_time']) . ' with ' . $o['staff_name'] . '. Invoice of ' . money($o['price']) . ' raised for that date.'
        : count($made) . ' weekly 1-1s booked from ' . fdate($o['session_date'], 'D j M') . ' with ' . $o['staff_name'] . ', each with its own ' . money($o['price']) . ' invoice dated on the day.';
    if ($skipped) {
        $msg .= ' Skipped: ' . implode(', ', $skipped) . '.';
    }
    // 21 Dec 2026: "1-1 booked" email with a link to pay in the parent account (controllers/portalpay.php)
    if (input('email_parent') === '1' && function_exists('portal_o2o_send')) {
        try {
            [$sent, $how] = portal_o2o_send($familyId, $made);
            $msg .= $sent ? ' Confirmation ' . $how . '.' : ' The confirmation email wasn\'t sent (' . $how . ').';
        } catch (Throwable $ex) {
            error_log('1-1 email: ' . $ex->getMessage());
            $msg .= ' The confirmation email wasn\'t sent.';
        }
    }
    // 28 Nov 2026: missed 1-1s can be added on past dates from the schedule; remind staff the coach may already have invoiced that month
    if ($o['session_date'] < date('Y-m-d')) {
        $msg .= ' This was a past date, so the coach\'s pay counts in ' . fdate($o['session_date'], 'F') . '. If they\'ve already sent their invoice for that month, they\'ll need to send an updated one.';
    }
    flash($msg, $skipped ? 'warn' : 'ok');
    redirect("/families/$familyId#one2one");
}

/** GET /one2one/{id}/edit */
function o2o_edit(int $id): void
{
    Auth::require();
    $o = o2o_session_full($id) ?? not_found();
    $family = o2o_family_or_404((int) $o['family_id']);
    $children = Db::all('SELECT * FROM children WHERE family_id = ? ORDER BY first_name', [(int) $family['id']]);
    $inv = $o['invoice_id'] ? Db::one('SELECT * FROM invoices WHERE id = ?', [(int) $o['invoice_id']]) : null;
    render('families/one2one_form', ['title' => 'Change 1-1 · ' . $family['name'], 'family' => $family, 'children' => $children,
        'o' => $o, 'staffList' => o2o_staff_list(), 'slot' => null, 'invoice' => $inv]);
}

/** POST /one2one/{id} — change date, time, coach, cost or pay. Invoice and pay follow. */
function o2o_update(int $id): void
{
    Auth::require();
    $o = o2o_session_full($id) ?? not_found();
    $family = o2o_family_or_404((int) $o['family_id']);
    [$d, $err] = o2o_form_input($family);
    if ($err) {
        flash($err, 'bad');
        redirect("/one2one/$id/edit");
    }
    $slot = o2o_slot_for($d['staff_id'], $d['session_date'], $d['start_time']);
    // checked_in_at first: MySQL applies SET left to right, so it must compare against the old date/coach.
    Db::run('UPDATE one2one_sessions SET checked_in_at = IF(session_date = ? AND staff_id = ?, checked_in_at, NULL), child_id = ?, staff_id = ?, slot_id = ?, session_date = ?, start_time = ?, end_time = ?, price = ?, coach_pay = ?, note = ? WHERE id = ?',
        [$d['session_date'], $d['staff_id'], $d['child_id'], $d['staff_id'], $slot['id'] ?? null, $d['session_date'], $d['start_time'], $d['end_time'], $d['price'], $d['coach_pay'], $d['note'], $id]);
    $warn = o2o_sync($id);
    audit('one2one.changed', 'family', (int) $family['id'], ['session' => $id, 'was' => array_intersect_key($o, $d), 'now' => $d]);
    flash('1-1 updated. Its invoice and the coach\'s pay now match.' . ($warn ? ' ' . $warn : ''));
    redirect('/families/' . (int) $family['id'] . '#one2one');
}

/** POST /one2one/{id}/cancel — cancels the 1-1, voids its unpaid invoice and takes off the coach's pay. */
function o2o_cancel(int $id): void
{
    Auth::require();
    $o = o2o_session_full($id) ?? not_found();
    if ($o['status'] === 'booked') {
        Db::run("UPDATE one2one_sessions SET status = 'cancelled', cancelled_at = NOW() WHERE id = ?", [$id]);
        $warn = o2o_sync($id);
        audit('one2one.cancelled', 'family', (int) $o['family_id'], ['session' => $id, 'date' => $o['session_date']]);
        flash('1-1 on ' . fdate($o['session_date'], 'D j M') . ' cancelled. ' . ($warn ?: 'Its invoice was voided and the coach\'s pay taken off.'), $warn ? 'warn' : 'ok');
    }
    $back = (string) input('back', '');
    redirect(str_starts_with($back, '/') && !str_starts_with($back, '//') ? $back : '/families/' . (int) $o['family_id'] . '#one2one');
}

/** 1-1s for the family page tab. */
function o2o_family_sessions(int $familyId): array
{
    if (!Db::one("SHOW TABLES LIKE 'one2one_sessions'")) {
        return [];
    }
    return Db::all(
        "SELECT o.*, s.name AS staff_name, TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS child_name,
            i.status AS invoice_status, i.total AS invoice_total, i.paid_amount
         FROM one2one_sessions o JOIN staff s ON s.id = o.staff_id LEFT JOIN children c ON c.id = o.child_id
         LEFT JOIN invoices i ON i.id = o.invoice_id
         WHERE o.family_id = ? ORDER BY o.session_date >= CURDATE() DESC,
            CASE WHEN o.session_date >= CURDATE() THEN o.session_date END ASC, o.session_date DESC, o.start_time
         LIMIT 60",
        [$familyId]
    );
}
