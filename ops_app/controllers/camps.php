<?php
declare(strict_types=1);

/*
 * Camps: weeks of day bookings (Mon–Fri), daily registers, payments and each family's camp account.
 * Data first came from the old Camp CRM (_team); see campsync.php.
 * camp_bookings.paid = what has been paid for that day. families.camp_credit = the family's camp account
 * (positive = credit they can use, negative = they owe).
 */

const CAMP_PAY_METHODS = ['cash' => 'Cash', 'card' => 'Card', 'ccv' => 'Childcare voucher', 'account' => 'From account balance'];

/**
 * 22 Dec 2026 (Matt): camps before December 2026 were paid through the old system, before payments were taken in Ops,
 * so their days never show as owed: not on the family's camp account / Take payment, the register, the quick editor or
 * the money breakdown. Setting camp_pay_from (a date) moves it; default 1 Dec 2026.
 */
function camp_pay_from(): string
{
    static $from = null;
    if ($from === null) {
        $s = (string) bk_get('camp_pay_from', '');
        $from = valid_date($s) ? $s : '2026-12-01';
    }
    return $from;
}

/** Does Ops take payment for this camp day? (No for days before camp_pay_from.) */
function camp_pay_applies(string $day): bool
{
    return $day >= camp_pay_from();
}

function camp_items(): array
{
    static $items = null;
    if ($items === null) {
        $items = [];
        foreach (Db::all('SELECT code, title, cost FROM camp_pos_items ORDER BY sort, id') as $i) {
            $items[strtolower($i['code'])] = $i;
        }
    }
    return $items;
}

/**
 * Camp prices (10am–3pm day). Non-members: card or childcare vouchers £30, cash £27.50. Members: card £27.50, cash £25 (21 Dec 2026);
 * a full week (every open day Mon–Fri booked) £125, i.e. £25 a day. Early KO and Extra Time on top.
 * Each can be changed with a setting (camp_day_card, camp_day_cash, camp_day_member, camp_day_member_cash, camp_week, camp_addon_am, camp_addon_pm).
 */
function camp_rates(): array
{
    return [
        'card' => (float) setting('camp_day_card', '30'),
        'cash' => (float) setting('camp_day_cash', '27.50'),
        'member' => (float) setting('camp_day_member', '27.50'),
        'member_cash' => (float) setting('camp_day_member_cash', '25'),
        'week' => (float) setting('camp_week', '125'),
        'am' => (float) setting('camp_addon_am', '4'),
        'pm' => (float) setting('camp_addon_pm', '6'),
    ];
}

/** True when the child has all five days Mon–Fri of that week booked (the only time the full-week price applies). */
function camp_full_week(int $childId, string $day): bool
{
    static $cache = [];
    $mon = date('Y-m-d', strtotime($day . (date('N', strtotime($day)) == 1 ? '' : ' last monday')));
    $key = $childId . '|' . $mon;
    if (!isset($cache[$key])) {
        $fri = date('Y-m-d', strtotime($mon . ' +4 days'));
        $booked = (int) Db::value(
            'SELECT COUNT(DISTINCT day) FROM camp_bookings WHERE child_id = ? AND cancelled = 0 AND day BETWEEN ? AND ?',
            [$childId, $mon, $fri]
        );
        $cache[$key] = $booked >= 5;
    }
    return $cache[$key];
}

/** Children who count as members: flagged in the camp system or in a class now. */
function camp_is_member(array $child): bool
{
    // 22 Dec 2026 (Matt): "if the family is a member they get the member price". A child counts as a member when
    // they or any brother or sister is in a live class, or any of them is marked as a camp member.
    static $byFamily = [];
    if (!empty($child['camp_member'])) {
        return true;
    }
    $cid = (int) ($child['id'] ?? 0);
    $fid = (int) (Db::value('SELECT family_id FROM children WHERE id = ?', [$cid]) ?: 0);
    if ($fid && isset($byFamily[$fid])) {
        return $byFamily[$fid];
    }
    $member = (bool) Db::value(
        "SELECT 1 FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children cm ON cm.id = e.child_id
         WHERE (cm.id = ? OR (? > 0 AND cm.family_id = ?)) AND e.status = 'active' AND p.status IN ('live','pending') AND p.type = 'class' LIMIT 1",
        [$cid, $fid, $fid]
    ) || ($fid && (bool) Db::value('SELECT 1 FROM children WHERE family_id = ? AND camp_member = 1 LIMIT 1', [$fid]));
    if ($fid) {
        $byFamily[$fid] = $member;
    }
    return $member;
}

/**
 * What a day costs. $method is how it's being paid: cash gets the cash price, card / childcare vouchers /
 * account balance pay the card price. Members always get the member price; a full week is £25 a day.
 */
function camp_booking_price(array $b, bool $member, string $method = 'card', bool $fullWeek = false): float
{
    if (!empty($b['cancelled'])) {
        return 0.0;
    }
    // 8 Dec 2026: a price changed by hand with a reason (campprice.php) wins over every rate
    if (isset($b['price_override']) && $b['price_override'] !== null && $b['price_override'] !== '') {
        return round((float) $b['price_override'], 2);
    }
    if (!empty($b['legacy_id']) && ((float) $b['paid'] > 0.004 || (string) ($b['day'] ?? '') < '2026-10-06')) {
        // Copied from the Camp CRM: past days, and days already paid there, count as settled at what was paid
        // (its weekly discounts and voucher rates aren't known here). Unpaid days from the copy date on are priced normally.
        return round((float) $b['paid'], 2);
    }
    $r = camp_rates();
    if (!empty($b['free_gift'])) {
        $day = 0.0;
    } elseif ($fullWeek) {
        $day = round($r['week'] / 5, 2);
    } elseif ($member) {
        $day = $method === 'cash' ? $r['member_cash'] : $r['member'];
    } else {
        $day = $method === 'cash' ? $r['cash'] : $r['card'];
    }
    return round($day + (!empty($b['addon_am']) ? $r['am'] : 0) + (!empty($b['addon_pm']) ? $r['pm'] : 0), 2);
}

/** Mon–Fri days of a camp, with closed days marked. */
function camp_days(int $campId): array
{
    $closed = array_flip(array_column(Db::all('SELECT day FROM camp_closed_dates'), 'day'));
    $days = [];
    foreach (Db::all('SELECT week_start FROM camp_weeks WHERE camp_id = ? ORDER BY week_start', [$campId]) as $w) {
        for ($i = 0; $i < 5; $i++) {
            $d = date('Y-m-d', strtotime($w['week_start'] . " +$i days"));
            $days[$d] = ['day' => $d, 'week' => $w['week_start'], 'closed' => isset($closed[$d])];
        }
    }
    return $days;
}

function camp_for_day(string $day): ?array
{
    return Db::one(
        "SELECT c.* FROM camps c JOIN camp_weeks w ON w.camp_id = c.id
         WHERE ? BETWEEN w.week_start AND DATE_ADD(w.week_start, INTERVAL 4 DAY) ORDER BY c.live DESC, c.id DESC LIMIT 1",
        [$day]
    );
}

function camp_age(?string $dob, string $on = 'today'): ?int
{
    return $dob ? (int) (new DateTime($dob))->diff(new DateTime($on))->y : null;
}

/** GET /camps */
function camps_index(): void
{
    Auth::require();
    $camps = Db::all(
        "SELECT c.*, MIN(w.week_start) AS first_week, MAX(w.week_start) AS last_week, COUNT(DISTINCT w.id) AS weeks,
            (SELECT COUNT(*) FROM camp_bookings b JOIN camp_weeks w2 ON b.day BETWEEN w2.week_start AND DATE_ADD(w2.week_start, INTERVAL 4 DAY)
              WHERE w2.camp_id = c.id AND b.cancelled = 0) AS bookings
         FROM camps c LEFT JOIN camp_weeks w ON w.camp_id = c.id
         GROUP BY c.id ORDER BY (MAX(w.week_start) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)) DESC, MAX(w.week_start) DESC, c.id DESC LIMIT 100"
    );
    $today = date('Y-m-d');
    $todayCamp = camp_for_day($today);
    render('camps/index', compact('camps', 'todayCamp', 'today') + ['title' => 'Camps']);
}

/** GET /camps/{id} */
function camps_show(int $id): void
{
    Auth::require();
    $camp = Db::one('SELECT * FROM camps WHERE id = ?', [$id]) ?? not_found();
    // Closed days can also be changed in the old Camp CRM (the website form reads it), so match those first (campclose.php).
    camp_closed_pull(array_keys(camp_days($id)));
    $days = camp_days($id);
    $stats = [];
    if ($days) {
        $in = "'" . implode("','", array_keys($days)) . "'";
        foreach (Db::all(
            "SELECT b.day, SUM(b.cancelled = 0) AS booked, SUM(b.cancelled = 1) AS cancelled, SUM(b.cancelled = 0 AND b.addon_am = 1) AS am,
                SUM(b.cancelled = 0 AND b.addon_pm = 1) AS pm, SUM(b.arrived_at IS NOT NULL) AS arrived, SUM(b.paid) AS paid,
                SUM(b.cancelled = 0 AND COALESCE(c.camp_member, 0) = 1) AS members
             FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id WHERE b.day IN ($in) GROUP BY b.day"
        ) as $r) {
            $stats[$r['day']] = $r;
        }
    }
    $weeks = [];
    foreach ($days as $d) {
        $weeks[$d['week']][] = $d + ['s' => $stats[$d['day']] ?? null];
    }
    $totals = ['booked' => 0, 'paid' => 0.0, 'children' => 0];
    if ($days) {
        $in = "'" . implode("','", array_keys($days)) . "'";
        $t = Db::one("SELECT SUM(cancelled = 0) AS booked, COALESCE(SUM(paid), 0) AS paid, COUNT(DISTINCT CASE WHEN cancelled = 0 THEN child_id END) AS children FROM camp_bookings WHERE day IN ($in)");
        $totals = ['booked' => (int) $t['booked'], 'paid' => (float) $t['paid'], 'children' => (int) $t['children']];
    }
    render('camps/show', compact('camp', 'weeks', 'totals') + ['title' => $camp['title']]);
}

/** GET /camps/register?day=YYYY-MM-DD — the day's register. */
function camps_register(): void
{
    Auth::require();
    $day = (string) input('day', date('Y-m-d'));
    if (!valid_date($day)) {
        $day = date('Y-m-d');
    }
    $showCancelled = input('cancelled') === '1';
    $q = trim((string) input('q', ''));
    $camp = camp_for_day($day);
    $rows = Db::all(
        "SELECT b.*, c.first_name, c.last_name, c.date_of_birth, c.camp_member, c.camp_notes AS child_notes, c.id AS cid,
            f.id AS fid, f.name AS parent, f.phone, f.phone2, f.camp_credit, f.camp_notes AS family_notes, f.camp_risk, f.medical_consent_at,
            (SELECT COUNT(*) FROM camp_cancel_logs l WHERE l.family_id = f.id) AS cancels,
            (SELECT COUNT(*) FROM camp_bookings b2 WHERE b2.child_id = b.child_id AND b2.cancelled = 0 AND b2.day < b.day) AS days_before,
            EXISTS (SELECT 1 FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children cm ON cm.id = e.child_id
                    WHERE (cm.id = c.id OR cm.family_id = c.family_id) AND e.status = 'active' AND p.status IN ('live','pending') AND p.type = 'class')
            OR EXISTS (SELECT 1 FROM children cf WHERE cf.family_id = c.family_id AND cf.camp_member = 1) AS in_class
         FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id LEFT JOIN families f ON f.id = b.family_id
         WHERE b.day = ?" . ($showCancelled ? '' : ' AND b.cancelled = 0') . "
         ORDER BY b.cancelled, c.last_name, c.first_name",
        [$day]
    );
    $sum = ['booked' => 0, 'arrived' => 0, 'absent' => 0, 'am' => 0, 'pm' => 0, 'members' => 0, 'lunch' => 0, 'paid' => 0.0, 'owed' => 0.0, 'first' => 0];
    foreach ($rows as $i => $r) {
        $member = !empty($r['camp_member']) || !empty($r['in_class']);
        $rows[$i]['member'] = $member;
        // Priced the way it was paid (a day paid in cash is charged at the cash rate), otherwise at the card rate.
        $paidCash = (float) $r['paid'] > 0 && ($r['pay_method'] ?? '') === 'cash';
        $rows[$i]['price'] = camp_booking_price($r, $member, $paidCash ? 'cash' : 'card', $r['child_id'] ? camp_full_week((int) $r['child_id'], $r['day']) : false);
        $rows[$i]['pre_pay'] = !camp_pay_applies($r['day']);
        $rows[$i]['owed'] = $rows[$i]['pre_pay'] ? 0.0 : max(0, round($rows[$i]['price'] - (float) $r['paid'], 2));
        $rows[$i]['age'] = camp_age($r['date_of_birth'], $day);
        if ($r['cancelled']) {
            continue;
        }
        $sum['booked']++;
        $sum['arrived'] += $r['arrived_at'] ? 1 : 0;
        $sum['absent'] += $r['absent'] ? 1 : 0;
        $sum['am'] += (int) $r['addon_am'];
        $sum['pm'] += (int) $r['addon_pm'];
        $sum['members'] += $member ? 1 : 0;
        $sum['lunch'] += (int) $r['had_lunch'];
        $sum['paid'] += (float) $r['paid'];
        $sum['owed'] += $rows[$i]['owed'];
        $sum['first'] += (int) $r['days_before'] === 0 ? 1 : 0;
    }
    if ($q !== '') {
        $rows = array_values(array_filter($rows, fn($r) => stripos($r['first_name'] . ' ' . $r['last_name'] . ' ' . $r['parent'], $q) !== false));
    }
    // 22 Dec 2026 (Matt): sort the register. The choice is remembered for this login until changed.
    $sort = (string) input('sort', '');
    if (isset(CAMP_REGISTER_SORTS[$sort])) {
        $_SESSION['camp_register_sort'] = $sort;
    } else {
        $sort = (string) ($_SESSION['camp_register_sort'] ?? 'surname');
        $sort = isset(CAMP_REGISTER_SORTS[$sort]) ? $sort : 'surname';
    }
    $rows = camp_register_sort($rows, $sort);
    $closed = (bool) Db::value('SELECT 1 FROM camp_closed_dates WHERE day = ?', [$day]);
    $prev = date('Y-m-d', strtotime($day . (date('N', strtotime($day)) == 1 ? ' -3 days' : ' -1 day')));
    $next = date('Y-m-d', strtotime($day . (date('N', strtotime($day)) == 5 ? ' +3 days' : ' +1 day')));
    // This week's days for each child, for the quick "add days" strip on each row.
    $mon = date('Y-m-d', strtotime($day . (date('N', strtotime($day)) == 1 ? '' : ' last monday')));
    $week = [];
    for ($i = 0; $i < 5; $i++) {
        $week[] = date('Y-m-d', strtotime($mon . " +$i days"));
    }
    $weekClosed = array_flip(array_column(Db::all('SELECT day FROM camp_closed_dates WHERE day BETWEEN ? AND ?', [$week[0], $week[4]]), 'day'));
    $weekBooked = [];
    $weekBk = [];
    $kidIds = array_values(array_unique(array_filter(array_map(fn($r) => (int) $r['child_id'], $rows))));
    if ($kidIds) {
        foreach (Db::all('SELECT b.*, c.first_name, c.camp_member FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id WHERE b.cancelled = 0 AND b.day BETWEEN ? AND ? AND b.child_id IN (' . implode(',', $kidIds) . ')', [$week[0], $week[4]]) as $wb) {
            $weekBooked[(int) $wb['child_id']][$wb['day']] = true;
            $weekBk[(int) $wb['child_id']][$wb['day']] = function_exists('camp_bk_prep') ? camp_bk_prep($wb) : $wb; // 8 Dec 2026: tap a day on the strip to edit it
        }
    }
    render('camps/register', compact('day', 'camp', 'rows', 'sum', 'showCancelled', 'q', 'closed', 'prev', 'next', 'week', 'weekClosed', 'weekBooked', 'weekBk', 'sort') + ['title' => 'Camp register · ' . fdate($day, 'D j M')]);
}

/** Register sort orders (22 Dec 2026). Cancelled days always go last. */
const CAMP_REGISTER_SORTS = [
    'surname' => 'Surname', 'first' => 'First name', 'arrived' => 'Arrived, earliest first', 'arrived_late' => 'Arrived, latest first',
    'age' => 'Age, youngest first', 'owes' => 'Still to pay first',
];

function camp_register_sort(array $rows, string $sort): array
{
    $name = fn (array $r) => [mb_strtolower(trim((string) $r['last_name'])), mb_strtolower(trim((string) $r['first_name']))];
    $first = fn (array $r) => [mb_strtolower(trim((string) $r['first_name'])), mb_strtolower(trim((string) $r['last_name']))];
    usort($rows, function (array $a, array $b) use ($sort, $name, $first) {
        $key = function (array $r) use ($sort, $name, $first) {
            $k = [(int) $r['cancelled']];
            switch ($sort) {
                case 'first':
                    return array_merge($k, $first($r));
                case 'arrived':
                case 'arrived_late':
                    // Arrived (by time), then not arrived yet, then absent
                    $state = !empty($r['arrived_at']) ? 0 : (empty($r['absent']) ? 1 : 2);
                    $t = !empty($r['arrived_at']) ? strtotime((string) $r['arrived_at']) : 0;
                    return array_merge($k, [$state, $sort === 'arrived_late' ? -$t : $t], $name($r));
                case 'age':
                    $dob = !empty($r['date_of_birth']) && $r['date_of_birth'] !== '0000-00-00' ? (int) str_replace('-', '', (string) $r['date_of_birth']) : 0;
                    return array_merge($k, [$dob ? 0 : 1, -$dob], $name($r)); // youngest (latest birthday) first, unknown age last
                case 'owes':
                    return array_merge($k, [-(float) ($r['owed'] ?? 0)], $name($r));
                default:
                    return array_merge($k, $name($r));
            }
        };
        return $key($a) <=> $key($b);
    });
    return $rows;
}

function camp_booking_or_404(int $id): array
{
    return Db::one('SELECT * FROM camp_bookings WHERE id = ?', [$id]) ?? not_found();
}

function camp_back(string $fallback): void
{
    $back = (string) input('back', $fallback);
    redirect(str_starts_with($back, '/') && !str_starts_with($back, '//') ? $back : $fallback);
}

/** POST /camps/bookings/{id}/arrival — action in | absent | undo */
function camps_booking_arrival(int $id): void
{
    Auth::require();
    $b = camp_booking_or_404($id);
    $action = (string) input('action', 'in');
    if ($action === 'in') {
        Db::run('UPDATE camp_bookings SET arrived_at = NOW(), absent = 0, updated_at = NOW() WHERE id = ?', [$id]);
    } elseif ($action === 'absent') {
        Db::run('UPDATE camp_bookings SET arrived_at = NULL, absent = 1, updated_at = NOW() WHERE id = ?', [$id]);
    } else {
        Db::run('UPDATE camp_bookings SET arrived_at = NULL, absent = 0, updated_at = NOW() WHERE id = ?', [$id]);
    }
    audit('camp_arrival', 'child', (int) $b['child_id'], ['booking' => $id, 'action' => $action]);
    camp_back('/camps/register?day=' . $b['day'] . '#b' . $id);
}

/** POST /camps/bookings/{id}/lunch */
function camps_booking_lunch(int $id): void
{
    Auth::require();
    $b = camp_booking_or_404($id);
    Db::run('UPDATE camp_bookings SET had_lunch = 1 - had_lunch, updated_at = NOW() WHERE id = ?', [$id]);
    camp_back('/camps/register?day=' . $b['day'] . '#b' . $id);
}

/** POST /camps/bookings/{id}/addons — set Early KO / Extra Time / free day */
function camps_booking_addons(int $id): void
{
    Auth::require();
    $b = camp_booking_or_404($id);
    Db::run('UPDATE camp_bookings SET addon_am = ?, addon_pm = ?, free_gift = ?, updated_at = NOW() WHERE id = ?',
        [input('addon_am') ? 1 : 0, input('addon_pm') ? 1 : 0, input('free_gift') ? 1 : 0, $id]);
    audit('camp_booking_changed', 'child', (int) $b['child_id'], ['booking' => $id]);
    flash('Booking updated.');
    camp_back('/camps/register?day=' . $b['day'] . '#b' . $id);
}

/** POST /camps/bookings/{id}/cancel — cancel (or restore) a day; money paid can go to their account. */
function camps_booking_cancel(int $id): void
{
    Auth::require();
    $b = camp_booking_or_404($id);
    if ((string) input('action', 'cancel') === 'restore') {
        Db::run('UPDATE camp_bookings SET cancelled = 0, updated_at = NOW() WHERE id = ?', [$id]);
        flash('Booking put back.');
        camp_back('/camps/register?day=' . $b['day']);
    }
    $charge = max(0, parse_money((string) input('charge', '0')) ?? 0);
    $toCredit = input('to_credit') === '1' ? max(0, round((float) $b['paid'] - $charge, 2)) : 0.0;
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    Db::run('UPDATE camp_bookings SET cancelled = 1, paid = paid - ?, updated_at = NOW() WHERE id = ?', [$toCredit, $id]);
    if ($b['family_id']) {
        if ($toCredit > 0) {
            Db::run('UPDATE families SET camp_credit = camp_credit + ? WHERE id = ?', [$toCredit, $b['family_id']]);
            Db::insert('camp_ledger', ['family_id' => $b['family_id'], 'child_id' => $b['child_id'], 'booking_id' => $id, 'at' => date('Y-m-d H:i:s'),
                'items' => 'Cancelled ' . fdate($b['day'], 'D j M') . ': ' . money($toCredit) . ' moved to account credit', 'value' => 0, 'method' => 'credit', 'user_id' => Auth::id()]);
        }
        Db::insert('camp_cancel_logs', ['family_id' => $b['family_id'], 'logged_at' => date('Y-m-d H:i:s'), 'booking_day' => $b['day'], 'charge' => $charge,
            'note' => mb_substr(trim((string) input('note', '')), 0, 2000) ?: null]);
    }
    $pdo->commit();
    audit('camp_cancelled', 'child', (int) $b['child_id'], ['booking' => $id, 'to_credit' => $toCredit]);
    flash('Day cancelled' . ($toCredit > 0 ? ', ' . money($toCredit) . ' added to their camp account.' : '.'));
    camp_back('/camps/register?day=' . $b['day']);
}

/** GET /families/{id}/camps — the family's camp account: bookings, owed, credit, payments. */
function families_camps(int $id): void
{
    Auth::require();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
    $bookings = Db::all(
        'SELECT b.*, c.first_name, c.camp_member, c.id AS cid FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id
         WHERE b.family_id = ? ORDER BY b.day DESC, c.first_name LIMIT 400',
        [$id]
    );
    $memberOf = [];
    $owing = [];
    foreach ($bookings as $i => $b) {
        $cid = (int) $b['cid'];
        $memberOf[$cid] ??= $cid ? camp_is_member(['id' => $cid, 'camp_member' => $b['camp_member']]) : false;
        $fw = $cid ? camp_full_week($cid, $b['day']) : false;
        $bookings[$i]['full_week'] = $fw && empty($b['legacy_id']);
        $bookings[$i]['member'] = $memberOf[$cid];
        $paidCash = (float) $b['paid'] > 0 && ($b['pay_method'] ?? '') === 'cash';
        $bookings[$i]['price'] = camp_booking_price($b, $memberOf[$cid], $paidCash ? 'cash' : 'card', $fw);
        $bookings[$i]['price_cash'] = camp_booking_price($b, $memberOf[$cid], 'cash', $fw);
        $bookings[$i]['pre_pay'] = !camp_pay_applies($b['day']); // before Ops took camp payments: never owed
        $bookings[$i]['owed'] = $bookings[$i]['pre_pay'] ? 0.0 : max(0, round($bookings[$i]['price'] - (float) $b['paid'], 2));
        $bookings[$i]['owed_cash'] = $bookings[$i]['pre_pay'] ? 0.0 : max(0, round($bookings[$i]['price_cash'] - (float) $b['paid'], 2));
        if ($bookings[$i]['owed'] > 0.004) {
            $owing[] = $bookings[$i];
        }
    }
    $ledger = Db::all('SELECT l.*, u.name AS who FROM camp_ledger l LEFT JOIN users u ON u.id = l.user_id WHERE l.family_id = ? ORDER BY l.at DESC, l.id DESC LIMIT 60', [$id]);
    $vouchers = Db::all('SELECT * FROM camp_vouchers WHERE family_id = ? ORDER BY issued_on DESC', [$id]);
    $children = Db::all('SELECT id, first_name FROM children WHERE family_id = ? ORDER BY first_name', [$id]);
    $pre = array_map('intval', (array) ($_GET['book'] ?? []));
    $upcoming = Db::all(
        'SELECT c.id, c.title FROM camps c JOIN camp_weeks w ON w.camp_id = c.id
         GROUP BY c.id HAVING MAX(w.week_start) >= DATE_SUB(CURDATE(), INTERVAL 4 DAY) ORDER BY MIN(w.week_start) LIMIT 6'
    );
    // Where the "back" buttons go: the register day they came from, else today / their next camp day.
    $backDay = (string) input('day', '');
    if (!valid_date($backDay)) {
        $live = array_values(array_filter($bookings, fn($b) => !$b['cancelled']));
        $future = array_values(array_filter($live, fn($b) => $b['day'] >= date('Y-m-d')));
        $backDay = $future ? end($future)['day'] : ($live[0]['day'] ?? '');
    }
    $backCamp = $backDay !== '' ? camp_for_day($backDay) : null;
    $fixDays = function_exists('camp_ledger_fixable_days') ? camp_ledger_fixable_days($id, $ledger) : []; // 22 Dec 2026: correct a payment's amount
    render('camps/family', compact('family', 'bookings', 'owing', 'ledger', 'vouchers', 'children', 'pre', 'upcoming', 'backDay', 'backCamp', 'fixDays') + ['title' => 'Camps · ' . $family['name'], 'rates' => camp_rates()]);
}

/** POST /families/{id}/camp-pay — pay for chosen days. */
function families_camp_pay(int $id): void
{
    Auth::require();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['booking'] ?? [])))));
    $method = (string) input('method', 'cash');
    if (!isset(CAMP_PAY_METHODS[$method])) {
        $method = 'cash';
    }
    if (!$ids) {
        flash('Tick the days being paid for.', 'bad');
        camp_back("/families/$id/camps");
    }
    $in = implode(',', $ids);
    $rows = Db::all("SELECT b.*, c.camp_member, c.first_name FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id WHERE b.family_id = ? AND b.id IN ($in) AND b.cancelled = 0", [$id]);
    $due = 0.0;
    $lines = [];
    foreach ($rows as $i => $b) {
        $member = $b['child_id'] ? camp_is_member(['id' => $b['child_id'], 'camp_member' => $b['camp_member']]) : false;
        $owed = !camp_pay_applies($b['day']) ? 0.0 : max(0, round(camp_booking_price($b, $member, $method, $b['child_id'] ? camp_full_week((int) $b['child_id'], $b['day']) : false) - (float) $b['paid'], 2));
        $rows[$i]['owed'] = $owed;
        $due += $owed;
        if ($owed > 0) {
            $lines[] = $b['first_name'] . ' ' . fdate($b['day'], 'D j M') . ($b['addon_am'] ? ' +Early KO' : '') . ($b['addon_pm'] ? ' +Extra Time' : '') . ' ' . money($owed);
        }
    }
    $due = round($due, 2);
    if ($due <= 0) {
        flash('Those days are already paid.', 'bad');
        camp_back("/families/$id/camps");
    }
    $received = $method === 'cash' ? (parse_money((string) input('received', '')) ?? $due) : $due;
    if ($received + 0.004 < $due) {
        flash('Cash received is less than the ' . money($due) . ' due.', 'bad');
        camp_back("/families/$id/camps");
    }
    $change = round($received - $due, 2);
    $changeToCredit = $method === 'cash' && $change > 0 && input('change_to_credit') === '1';
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    foreach ($rows as $b) {
        if ($b['owed'] > 0) {
            Db::run('UPDATE camp_bookings SET paid = paid + ?, pay_method = ?, paid_when = ?, updated_at = NOW() WHERE id = ?',
                [$b['owed'], $method, $b['day'] <= date('Y-m-d') ? 'today' : 'prior', $b['id']]); // 21 Dec 2026: 'account' stays 'account' (was stored as cash)
        }
    }
    $creditDelta = ($method === 'account' ? -$due : 0) + ($changeToCredit ? $change : 0);
    if (abs($creditDelta) > 0.004) {
        Db::run('UPDATE families SET camp_credit = camp_credit + ? WHERE id = ?', [$creditDelta, $id]);
    }
    $newCredit = (float) Db::value('SELECT camp_credit FROM families WHERE id = ?', [$id]);
    $receipt = implode("\n", $lines) . "\n\nTotal due: " . money($due) . "\n" . match ($method) {
        'account' => 'Taken from account, new balance ' . money($newCredit),
        'cash' => 'Cash received: ' . money($received) . ', change ' . money($change) . ($changeToCredit ? ' (added to account, new balance ' . money($newCredit) . ')' : ''),
        default => CAMP_PAY_METHODS[$method],
    };
    Db::insert('camp_ledger', ['family_id' => $id, 'at' => date('Y-m-d H:i:s'), 'items' => $receipt, 'value' => $due, 'method' => $method, 'user_id' => Auth::id()]);
    $pdo->commit();
    audit('camp_payment', 'family', $id, ['amount' => $due, 'method' => $method, 'bookings' => $ids]);
    flash(money($due) . ' paid' . ($method === 'cash' && $change > 0 ? ($changeToCredit ? ', ' . money($change) . ' change added to their account.' : '. Change to give: ' . money($change) . '.') : '.'));
    camp_back("/families/$id/camps");
}

/** POST /families/{id}/camp-credit — add to or take from the camp account (e.g. refund, goodwill, money paid in advance). */
function families_camp_credit(int $id): void
{
    Auth::require();
    $family = Db::one('SELECT id FROM families WHERE id = ?', [$id]) ?? not_found();
    $amount = parse_money((string) input('amount', ''));
    $dir = (string) input('direction', 'add');
    $note = mb_substr(trim((string) input('note', '')), 0, 500);
    if (!$amount || $amount <= 0 || $note === '') {
        flash('Enter an amount and a reason.', 'bad');
        redirect("/families/$id/camps");
    }
    $delta = $dir === 'take' ? -$amount : $amount;
    $method = (string) input('method', '');
    Db::run('UPDATE families SET camp_credit = camp_credit + ? WHERE id = ?', [$delta, $id]);
    Db::insert('camp_ledger', ['family_id' => $id, 'at' => date('Y-m-d H:i:s'),
        'items' => ($delta > 0 ? 'Added to account: ' : 'Taken from account: ') . money($amount) . ' (' . $note . ')', 'value' => $delta > 0 && isset(CAMP_PAY_METHODS[$method]) && $method !== 'account' ? $amount : 0,
        'method' => isset(CAMP_PAY_METHODS[$method]) ? $method : 'credit', 'user_id' => Auth::id()]);
    audit('camp_credit', 'family', $id, ['delta' => $delta, 'note' => $note]);
    flash('Camp account ' . ($delta > 0 ? 'credited ' : 'charged ') . money($amount) . '.');
    redirect("/families/$id/camps");
}

/** GET /children/{id}/camp-book — choose days to book. */
function children_camp_book(int $id): void
{
    Auth::require();
    $child = Db::one('SELECT c.*, f.name AS family, f.camp_credit FROM children c LEFT JOIN families f ON f.id = c.family_id WHERE c.id = ?', [$id]) ?? not_found();
    $camps = Db::all(
        "SELECT c.* FROM camps c JOIN camp_weeks w ON w.camp_id = c.id
         GROUP BY c.id HAVING MAX(w.week_start) >= DATE_SUB(CURDATE(), INTERVAL 4 DAY) ORDER BY MIN(w.week_start)"
    );
    $campId = (int) input('camp', $camps[0]['id'] ?? 0);
    $camp = $campId ? Db::one('SELECT * FROM camps WHERE id = ?', [$campId]) : null;
    $days = $camp ? camp_days((int) $camp['id']) : [];
    $booked = $days ? array_column(Db::all(
        "SELECT day FROM camp_bookings WHERE child_id = ? AND cancelled = 0 AND day IN ('" . implode("','", array_keys($days)) . "')", [$id]
    ), 'day') : [];
    $member = camp_is_member($child);
    render('camps/book', compact('child', 'camps', 'camp', 'days', 'booked', 'member') + ['title' => 'Book camp · ' . $child['first_name'], 'rates' => camp_rates()]);
}

/** POST /children/{id}/camp-book */
function children_camp_book_save(int $id): void
{
    Auth::require();
    $child = Db::one('SELECT * FROM children WHERE id = ?', [$id]) ?? not_found();
    $camp = Db::one('SELECT * FROM camps WHERE id = ?', [(int) input('camp', 0)]) ?? not_found();
    $days = camp_days((int) $camp['id']);
    $picked = array_values(array_intersect(array_keys($days), (array) ($_POST['day'] ?? [])));
    $am = array_flip((array) ($_POST['am'] ?? []));
    $pm = array_flip((array) ($_POST['pm'] ?? []));
    $made = 0;
    foreach ($picked as $d) {
        if ($days[$d]['closed']) {
            continue;
        }
        $existing = Db::one('SELECT id, cancelled FROM camp_bookings WHERE child_id = ? AND day = ? ORDER BY cancelled LIMIT 1', [$id, $d]);
        if ($existing && !$existing['cancelled']) {
            continue;
        }
        if ($existing) {
            Db::run('UPDATE camp_bookings SET cancelled = 0, addon_am = ?, addon_pm = ?, updated_at = NOW() WHERE id = ?', [isset($am[$d]) ? 1 : 0, isset($pm[$d]) ? 1 : 0, $existing['id']]);
        } else {
            Db::insert('camp_bookings', ['day' => $d, 'child_id' => $id, 'family_id' => $child['family_id'], 'addon_am' => isset($am[$d]) ? 1 : 0,
                'addon_pm' => isset($pm[$d]) ? 1 : 0, 'created_by' => Auth::id()]);
        }
        $made++;
    }
    if ($made) {
        audit('camp_booked', 'child', $id, ['camp' => (int) $camp['id'], 'days' => $made]);
        if ($child['family_id']) {
            enrolment_note($id, 'Booked onto ' . $camp['title'] . ': ' . $made . ' day' . ($made === 1 ? '' : 's') . '.');
        }
    }
    flash($made ? $child['first_name'] . ' booked on ' . $made . ' day' . ($made === 1 ? '' : 's') . '. Take payment below.' : 'No new days picked.', $made ? 'good' : 'bad');
    redirect($child['family_id'] ? '/families/' . (int) $child['family_id'] . '/camps' : "/children/$id");
}
