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
