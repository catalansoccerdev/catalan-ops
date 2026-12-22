<?php
declare(strict_types=1);

/*
 * Camp money breakdown (21 Dec 2026, Matt): from the register, a day's or a week's figures.
 *   GET /camps/register/money?day=YYYY-MM-DD[&span=week]
 * Days booked: value, paid, still to pay, how they were paid (cash / card / childcare vouchers) and whether that was
 * before the day or on it, free days, price changes by reason, Early KO / Extra Time.
 * Money taken: what was actually received on those dates (the receipts), whatever days it was for, so it includes
 * pre-payments for later days. "From account balance" is credit being used, not new money.
 * Prices are worked out the same way as the register (cash rate if paid cash, otherwise card rate).
 * Who: full finance logins and admins.
 */
function camp_money_allowed(): bool
{
    return Auth::canSeeFinance() || (string) (Auth::user()['role'] ?? '') === 'admin';
}

function camp_money_data(string $from, string $to): array
{
    $rows = Db::all(
        "SELECT b.*, c.first_name, c.last_name, c.camp_member,
            EXISTS (SELECT 1 FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children cm ON cm.id = e.child_id
                    WHERE (cm.id = c.id OR cm.family_id = c.family_id) AND e.status = 'active' AND p.status IN ('live','pending') AND p.type = 'class')
            OR EXISTS (SELECT 1 FROM children cf WHERE cf.family_id = c.family_id AND cf.camp_member = 1) AS in_class
         FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id
         WHERE b.day BETWEEN ? AND ? AND b.cancelled = 0 ORDER BY b.day",
        [$from, $to]
    );
    // 21 Dec 2026: days paid from the camp balance have their own row (they were recorded as cash before; see Reports > Data check)
    $methods = ['cash' => 'Cash', 'card' => 'Card', 'ccv' => 'Childcare vouchers', 'account' => 'From account balance'];
    $blank = fn () => ['days' => 0, 'value' => 0.0, 'paid' => 0.0, 'owed' => 0.0, 'free' => 0, 'free_value' => 0.0, 'members' => 0,
        'am' => 0, 'pm' => 0, 'by' => array_fill_keys(array_keys($methods), ['prior' => 0.0, 'today' => 0.0, 'days' => 0]), 'unpaid_days' => 0, 'part_days' => 0];
    $tot = $blank();
    $perDay = [];
    $reasons = [];
    foreach ($rows as $r) {
        $member = !empty($r['camp_member']) || !empty($r['in_class']);
        $paid = (float) $r['paid'];
        $cashPaid = $paid > 0 && ($r['pay_method'] ?? '') === 'cash';
        $fw = $r['child_id'] ? camp_full_week((int) $r['child_id'], $r['day']) : false;
        $price = camp_booking_price($r, $member, $cashPaid ? 'cash' : 'card', $fw);
        $plain = $r;
        $plain['price_override'] = null;
        $plain['free_gift'] = 0;
        $normal = camp_booking_price($plain, $member, $cashPaid ? 'cash' : 'card', $fw);
        $owed = camp_pay_applies((string) $r['day']) ? max(0, round($price - $paid, 2)) : 0.0; // before Ops took camp payments: not owed
        $d = $r['day'];
        $perDay[$d] ??= $blank();
        foreach ([&$tot, &$perDay[$d]] as &$t) {
            $t['days']++;
            $t['value'] += $price;
            $t['paid'] += $paid;
            $t['owed'] += $owed;
            $t['members'] += $member ? 1 : 0;
            $t['am'] += (int) $r['addon_am'];
            $t['pm'] += (int) $r['addon_pm'];
            if (!empty($r['free_gift'])) {
                $t['free']++;
                $t['free_value'] += $normal;
            }
            if ($paid > 0.004) {
                $m = isset($methods[$r['pay_method'] ?? '']) ? $r['pay_method'] : 'cash';
                $when = ($r['paid_when'] ?? '') === 'prior' ? 'prior' : 'today';
                $t['by'][$m][$when] += $paid;
                $t['by'][$m]['days']++;
                if ($owed > 0.004) {
                    $t['part_days']++;
                }
            } elseif ($owed > 0.004) {
                $t['unpaid_days']++;
            }
        }
        unset($t);
        if ($r['price_override'] !== null && $r['price_override'] !== '' && empty($r['free_gift'])) {
            $k = (string) ($r['price_reason'] ?: 'Price changed');
            $reasons[$k] ??= ['days' => 0, 'off' => 0.0];
            $reasons[$k]['days']++;
            $reasons[$k]['off'] += $normal - $price;
        }
    }
    ksort($perDay);
    // Money actually received on these dates (receipts), for any days
    $taken = [];
    foreach (Db::all("SELECT method, COUNT(*) n, COALESCE(SUM(value), 0) v FROM camp_ledger
        WHERE at >= ? AND at < ? + INTERVAL 1 DAY AND method IN ('cash','card','ccv','account') AND value > 0 GROUP BY method", [$from, $to]) as $l) {
        $taken[$l['method']] = ['n' => (int) $l['n'], 'v' => (float) $l['v']];
    }
    $r = camp_rates();
    return ['tot' => $tot, 'perDay' => $perDay, 'reasons' => $reasons, 'taken' => $taken, 'methods' => $methods,
        'amValue' => $tot['am'] * $r['am'], 'pmValue' => $tot['pm'] * $r['pm']];
}

/** GET /camps/register/money */
function camps_register_money(): void
{
    Auth::require();
    if (!camp_money_allowed()) {
        flash('The money breakdown is for finance logins.', 'bad');
        redirect('/camps/register');
    }
    $day = (string) input('day', date('Y-m-d'));
    if (!valid_date($day)) {
        $day = date('Y-m-d');
    }
    $span = (string) input('span', 'day') === 'week' ? 'week' : 'day';
    $mon = date('Y-m-d', strtotime($day . (date('N', strtotime($day)) == 1 ? '' : ' last monday')));
    [$from, $to] = $span === 'week' ? [$mon, date('Y-m-d', strtotime($mon . ' +4 days'))] : [$day, $day];
    $camp = camp_for_day($day);
    render('camps/money', camp_money_data($from, $to) + compact('day', 'span', 'from', 'to', 'camp', 'mon')
        + ['title' => 'Camp money · ' . ($span === 'week' ? 'w/c ' . fdate($mon, 'j M') : fdate($day, 'D j M'))]);
}
