<?php
declare(strict_types=1);

/*
 * Change how a camp payment was paid (21 Dec 2026, Matt): e.g. ticked Cash when the parent paid by card.
 * POST /families/{id}/camp-ledger/{lid}/method  (from the receipts list on the family's Camps page).
 * Changes the receipt's method, the "paid by" on the days that payment covered (found from the payment's audit entry),
 * and adds an "adjust" line to the receipts. The amount paid doesn't change; if the new method has a different day
 * price (cash vs card), the day then shows as owing or overpaid by the difference.
 */
const CAMP_METHOD_FIXABLE = ['cash', 'card', 'ccv'];

function families_camp_method(int $id, int $lid): void
{
    Auth::require();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
    $l = Db::one('SELECT * FROM camp_ledger WHERE id = ? AND family_id = ?', [$lid, $id]) ?? not_found();
    $new = (string) input('method', '');
    $old = (string) $l['method'];
    if (!in_array($new, CAMP_METHOD_FIXABLE, true) || !in_array($old, CAMP_METHOD_FIXABLE, true) || (float) $l['value'] <= 0 || !empty($l['legacy_id'])) {
        flash('That payment type can\'t be changed here.', 'bad');
        camp_back("/families/$id/camps");
    }
    if ($new === $old) {
        flash('It\'s already recorded as ' . CAMP_PAY_METHODS[$new] . '.', 'warn');
        camp_back("/families/$id/camps");
    }
    // Which days did this payment cover? The audit entry written with it lists them.
    $bookingIds = [];
    foreach (Db::all("SELECT details FROM audit_log WHERE action = 'camp_payment' AND entity = 'family' AND entity_id = ?
        AND created_at BETWEEN ? - INTERVAL 10 SECOND AND ? + INTERVAL 10 SECOND ORDER BY id", [$id, $l['at'], $l['at']]) as $a) {
        $d = json_decode((string) $a['details'], true) ?: [];
        if (($d['method'] ?? '') === $old && abs((float) ($d['amount'] ?? 0) - (float) $l['value']) < 0.005) {
            $bookingIds = array_values(array_filter(array_map('intval', (array) ($d['bookings'] ?? []))));
            break;
        }
    }
    $me = (string) Db::value('SELECT name FROM users WHERE id = ?', [Auth::id()]) ?: 'Ops';
    $items = (string) $l['items'];
    $parts = explode("\n", $items);
    $last = count($parts) - 1;
    if ($last >= 0 && (preg_match('/^(Cash received:|Card$|Childcare voucher$)/', $parts[$last]))) {
        $parts[$last] = $new === 'cash' ? 'Cash received: ' . money((float) $l['value']) . ', change ' . money(0) : CAMP_PAY_METHODS[$new];
    }
    $items = implode("\n", $parts) . "\n(Changed from " . CAMP_PAY_METHODS[$old] . ' to ' . CAMP_PAY_METHODS[$new] . ' by ' . $me . ' on ' . date('j M Y') . ')';
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    Db::run('UPDATE camp_ledger SET method = ?, items = ? WHERE id = ?', [$new, mb_substr($items, 0, 60000), $lid]);
    $fixed = 0;
    if ($bookingIds) {
        $in = implode(',', $bookingIds);
        $fixed = Db::run("UPDATE camp_bookings SET pay_method = ?, updated_at = NOW() WHERE family_id = ? AND id IN ($in) AND pay_method = ?", [$new, $id, $old])->rowCount();
    }
    Db::insert('camp_ledger', ['family_id' => $id, 'at' => date('Y-m-d H:i:s'), 'value' => 0, 'method' => 'adjust', 'user_id' => Auth::id(),
        'items' => 'Payment type changed: ' . money((float) $l['value']) . ' paid ' . date('j M', strtotime($l['at'])) . ', ' . CAMP_PAY_METHODS[$old] . ' → ' . CAMP_PAY_METHODS[$new]]);
    $pdo->commit();
    audit('camp_payment_method_changed', 'family', $id, ['ledger_id' => $lid, 'from' => $old, 'to' => $new, 'bookings' => $bookingIds]);
    // Did the day price change with the method (cash and card prices differ)?
    $diff = 0.0;
    if ($bookingIds) {
        foreach (Db::all('SELECT b.*, c.camp_member FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id WHERE b.id IN (' . implode(',', $bookingIds) . ') AND b.cancelled = 0') as $b) {
            $member = $b['child_id'] ? camp_is_member(['id' => $b['child_id'], 'camp_member' => $b['camp_member']]) : false;
            $fw = $b['child_id'] ? camp_full_week((int) $b['child_id'], $b['day']) : false;
            $diff += camp_booking_price($b, $member, $new, $fw) - (float) $b['paid'];
        }
    }
    $msg = 'Payment of ' . money((float) $l['value']) . ' changed from ' . CAMP_PAY_METHODS[$old] . ' to ' . CAMP_PAY_METHODS[$new] . '.';
    if (!$bookingIds) {
        $msg .= ' The days it paid for couldn\'t be found, so only the receipt was changed.';
    } elseif ($diff > 0.004) {
        $msg .= ' ' . CAMP_PAY_METHODS[$new] . ' costs more, so ' . money($diff) . ' is now still to pay.';
    } elseif ($diff < -0.004) {
        $msg .= ' ' . CAMP_PAY_METHODS[$new] . ' costs less, so they\'ve paid ' . money(-$diff) . ' more than the price (add it to their camp account if you want to keep it as credit).';
    }
    flash($msg, $diff > 0.004 || !$bookingIds ? 'warn' : 'ok');
    camp_back("/families/$id/camps");
}

/*
 * Correct the amount of a camp payment (22 Dec 2026, Matt): e.g. the Smalls paid £75 by card, £37.50 for each child,
 * but Ops recorded £77.50 (£40 + £37.50). POST /families/{id}/camp-ledger/{lid}/amount, from the receipts list.
 * Staff put in what was really paid on each day the payment covered. The days' "paid" and the receipt's amount change
 * by the difference (so the cash-up follows), and "Make that the day's price" (ticked) sets the day's price to what was
 * paid when that's less, so it doesn't show as owing. Needs a reason; written to the receipts and the audit log.
 */

/** The camp days a receipt paid for (from the payment's audit entry, or an earlier correction of it). */
function camp_ledger_booking_ids(int $fid, array $l): array
{
    $c = Db::one("SELECT details FROM audit_log WHERE action = 'camp_payment_amount_corrected' AND entity = 'family' AND entity_id = ?
        AND JSON_UNQUOTE(JSON_EXTRACT(details, '$.ledger_id')) = ? ORDER BY id DESC LIMIT 1", [$fid, (string) $l['id']]);
    if ($c) {
        $d = json_decode((string) $c['details'], true) ?: [];
        return array_values(array_filter(array_map(fn ($x) => (int) ($x['id'] ?? 0), (array) ($d['bookings'] ?? []))));
    }
    $best = [];
    foreach (Db::all("SELECT details FROM audit_log WHERE action = 'camp_payment' AND entity = 'family' AND entity_id = ?
        AND created_at BETWEEN ? - INTERVAL 10 SECOND AND ? + INTERVAL 10 SECOND ORDER BY id", [$fid, $l['at'], $l['at']]) as $a) {
        $d = json_decode((string) $a['details'], true) ?: [];
        $ids = array_values(array_filter(array_map('intval', (array) ($d['bookings'] ?? []))));
        if (abs((float) ($d['amount'] ?? 0) - (float) $l['value']) < 0.005) {
            return $ids;
        }
        $best = $best ?: $ids;
    }
    return $best;
}

/** For the receipts list: the days each recent cash/card/voucher receipt paid for, keyed by ledger id. */
function camp_ledger_fixable_days(int $fid, array $ledger): array
{
    $out = [];
    foreach ($ledger as $l) {
        if (!empty($l['legacy_id']) || (float) $l['value'] <= 0 || !in_array((string) $l['method'], CAMP_METHOD_FIXABLE, true)
            || strtotime((string) $l['at']) < strtotime('-45 days')) {
            continue;
        }
        $ids = camp_ledger_booking_ids($fid, $l);
        if (!$ids) {
            continue;
        }
        $out[(int) $l['id']] = Db::all('SELECT b.id, b.day, b.paid, b.addon_am, b.addon_pm, c.first_name FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id
            WHERE b.family_id = ? AND b.cancelled = 0 AND b.id IN (' . implode(',', $ids) . ') ORDER BY b.day, c.first_name', [$fid]);
    }
    return $out;
}

function families_camp_amount(int $id, int $lid): void
{
    Auth::require();
    Db::one('SELECT id FROM families WHERE id = ?', [$id]) ?? not_found();
    $l = Db::one('SELECT * FROM camp_ledger WHERE id = ? AND family_id = ?', [$lid, $id]) ?? not_found();
    $back = "/families/$id/camps#receipts";
    if (!empty($l['legacy_id']) || (float) $l['value'] <= 0 || !in_array((string) $l['method'], CAMP_METHOD_FIXABLE, true)) {
        flash('That payment\'s amount can\'t be corrected here.', 'bad');
        camp_back($back);
    }
    $reason = mb_substr(trim((string) input('reason', '')), 0, 200);
    if ($reason === '') {
        flash('Say why the amount is being corrected (e.g. "card machine took £75").', 'bad');
        camp_back($back);
    }
    $ids = camp_ledger_booking_ids($id, $l);
    $rows = $ids ? Db::all('SELECT b.*, c.first_name, c.camp_member FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id
        WHERE b.family_id = ? AND b.cancelled = 0 AND b.id IN (' . implode(',', $ids) . ')', [$id]) : [];
    if (!$rows) {
        flash('The days this payment covered couldn\'t be found, so it can\'t be corrected here.', 'bad');
        camp_back($back);
    }
    $setPrice = input('set_price') === '1';
    $changes = [];
    $delta = 0.0;
    foreach ($rows as $b) {
        $raw = (string) ($_POST['paid'][$b['id']] ?? '');
        if (trim($raw) === '') {
            continue;
        }
        $new = parse_money($raw);
        if ($new === null || $new < 0) {
            flash('Enter each day\'s amount in pounds, e.g. 37.50.', 'bad');
            camp_back($back);
        }
        $old = round((float) $b['paid'], 2);
        $new = round($new, 2);
        if (abs($new - $old) >= 0.005) {
            $changes[] = ['b' => $b, 'from' => $old, 'to' => $new];
            $delta += $new - $old;
        }
    }
    $delta = round($delta, 2);
    if (!$changes) {
        flash('Nothing changed.', 'warn');
        camp_back($back);
    }
    $was = round((float) $l['value'], 2);
    $now = round($was + $delta, 2);
    if ($now < 0.005) {
        flash('That would make the payment £0. To undo a payment, cancel the day and put the money on their account instead.', 'bad');
        camp_back($back);
    }
    $me = (string) Db::value('SELECT name FROM users WHERE id = ?', [Auth::id()]) ?: 'Ops';
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    $log = [];
    $priced = 0;
    foreach ($changes as $c) {
        $b = $c['b'];
        Db::run('UPDATE camp_bookings SET paid = ?, updated_at = NOW() WHERE id = ?', [$c['to'], (int) $b['id']]);
        $member = $b['child_id'] ? camp_is_member(['id' => $b['child_id'], 'camp_member' => $b['camp_member']]) : false;
        $fw = $b['child_id'] ? camp_full_week((int) $b['child_id'], $b['day']) : false;
        $price = camp_booking_price($b, $member, (string) ($b['pay_method'] ?: $l['method']), $fw);
        if ($setPrice && $c['to'] < $price - 0.004) {
            Db::run('UPDATE camp_bookings SET price_override = ?, price_reason = ?, price_note = ?, price_set_by = ?, price_set_at = NOW() WHERE id = ?',
                [$c['to'], 'Other', mb_substr('Amount paid corrected: ' . $reason, 0, 255), Auth::id(), (int) $b['id']]);
            $priced++;
        }
        $log[] = ['id' => (int) $b['id'], 'day' => $b['day'], 'child' => $b['first_name'], 'from' => $c['from'], 'to' => $c['to'], 'price_before' => $price];
    }
    foreach (array_diff($ids, array_column($log, 'id')) as $keep) {
        $log[] = ['id' => (int) $keep];
    }
    Db::run('UPDATE camp_ledger SET value = ?, items = ? WHERE id = ?', [$now, mb_substr((string) $l['items'] . "\n(Amount corrected from " . money($was) . ' to ' . money($now)
        . ' by ' . $me . ' on ' . date('j M Y') . ': ' . $reason . ')', 0, 60000), $lid]);
    Db::insert('camp_ledger', ['family_id' => $id, 'at' => date('Y-m-d H:i:s'), 'value' => 0, 'method' => 'adjust', 'user_id' => Auth::id(),
        'items' => 'Payment amount corrected: ' . money($was) . ' → ' . money($now) . ' (' . CAMP_PAY_METHODS[$l['method']] . ', ' . date('j M', strtotime($l['at'])) . '). '
            . implode('; ', array_map(fn ($c) => ($c['b']['first_name'] ?: 'Day') . ' ' . fdate($c['b']['day'], 'D j M') . ' ' . money($c['from']) . ' → ' . money($c['to']), $changes))
            . '. Reason: ' . $reason]);
    $pdo->commit();
    audit('camp_payment_amount_corrected', 'family', $id, ['ledger_id' => $lid, 'method' => $l['method'], 'from' => $was, 'to' => $now, 'reason' => $reason,
        'bookings' => $log, 'price_set' => $priced]);
    flash('Payment corrected: ' . money($was) . ' → ' . money($now) . '.' . ($priced ? ' ' . $priced . ' day' . ($priced === 1 ? '\'s' : 's\'') . ' price set to what was paid.' : '')
        . (strtotime((string) $l['at']) < strtotime('today') ? ' If that day\'s cash-up was signed off, it will show the change.' : ''));
    camp_back($back);
}
