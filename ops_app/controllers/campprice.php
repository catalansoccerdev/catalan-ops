<?php
declare(strict_types=1);

/*
 * Change a camp day's price with a reason (8 Dec 2026, Matt): manager discretion, sibling discount, early bird offer…
 * Stored on the booking (price_override + price_reason/price_note); camp_booking_price() uses it instead of the normal
 * rate (cash or card alike), so owed amounts, Take payment, receipts and reports all follow. Clearing it goes back to normal.
 */
const CAMP_PRICE_REASONS = ['Manager discretion', 'Sibling discount', 'Early bird offer', 'Staff child', 'Loyalty / regular', 'Voucher', 'Other'];

function camps_booking_price_save(int $id): void
{
    Auth::require();
    $b0 = Db::one('SELECT * FROM camp_bookings WHERE id = ?', [$id]) ?? not_found();
    $fid = (int) $b0['family_id'];
    $back = (string) input('back', '');
    if (!str_starts_with($back, '/') || str_starts_with($back, '//')) {
        $back = "/families/$fid/camps#b$id";
    }
    // 21 Dec 2026 (Matt): the same change can go on several of the family's days at once (ticked under "Also change").
    // This day is always included. "Take off" knocks an amount off each day's current price (e.g. a £5 voucher).
    $ids = array_values(array_unique(array_filter(array_merge([$id], array_map('intval', (array) ($_POST['also'] ?? []))))));
    $rows = Db::all('SELECT b.*, c.first_name, c.camp_member FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id
        WHERE b.id IN (' . implode(',', $ids) . ') AND b.family_id = ? AND b.cancelled = 0 ORDER BY b.day, c.first_name', [$fid]);
    if (!$rows) {
        flash('That day is cancelled.', 'bad');
        redirect($back);
    }
    $clear = (string) input('clear', '') === '1';
    $mode = (string) input('mode', 'set') === 'off' ? 'off' : 'set';
    $amount = 0.0;
    $reason = '';
    $note = '';
    if (!$clear) {
        $amt = parse_money((string) input('amount', ''));
        $reason = (string) input('reason', '');
        $note = mb_substr(trim((string) input('note', '')), 0, 255);
        if ($amt === null || $amt < 0) {
            flash($mode === 'off' ? 'Enter how much to take off each day.' : 'Enter the new price for the day (0 for free).', 'bad');
            redirect($back);
        }
        if (!in_array($reason, CAMP_PRICE_REASONS, true)) {
            flash('Choose a reason for the price change.', 'bad');
            redirect($back);
        }
        if ($reason === 'Other' && $note === '') {
            flash('Say why in the note when the reason is "Other".', 'bad');
            redirect($back);
        }
        $amount = round($amt, 2);
    }
    $done = [];
    $over = 0.0;
    foreach ($rows as $b) {
        $bid = (int) $b['id'];
        $member = $b['child_id'] ? camp_is_member(['id' => $b['child_id'], 'camp_member' => $b['camp_member']]) : false;
        $fw = $b['child_id'] ? camp_full_week((int) $b['child_id'], $b['day']) : false;
        $old = camp_booking_price($b, $member, 'card', $fw);
        $label = trim(($b['first_name'] ?? '') . ' ' . fdate($b['day'], 'D j M'));
        if ($clear) {
            if ($b['price_override'] === null) {
                continue;
            }
            Db::run('UPDATE camp_bookings SET price_override = NULL, price_reason = NULL, price_note = NULL, price_set_by = ?, price_set_at = NOW(), updated_at = NOW() WHERE id = ?', [Auth::id(), $bid]);
            $b2 = Db::one('SELECT * FROM camp_bookings WHERE id = ?', [$bid]);
            $new = camp_booking_price($b2, $member, 'card', $fw);
            Db::insert('camp_ledger', ['family_id' => $fid, 'child_id' => $b['child_id'], 'booking_id' => $bid, 'at' => date('Y-m-d H:i:s'),
                'items' => "Price change removed: $label back to the normal price (" . money($new) . ')', 'value' => 0, 'method' => 'adjust', 'user_id' => Auth::id()]);
            $done[] = "$label " . money($new);
            continue;
        }
        $new = $mode === 'off' ? max(0.0, round($old - $amount, 2)) : $amount;
        Db::run('UPDATE camp_bookings SET price_override = ?, price_reason = ?, price_note = ?, price_set_by = ?, price_set_at = NOW(), updated_at = NOW() WHERE id = ?',
            [$new, $reason, $note ?: null, Auth::id(), $bid]);
        Db::insert('camp_ledger', ['family_id' => $fid, 'child_id' => $b['child_id'], 'booking_id' => $bid, 'at' => date('Y-m-d H:i:s'),
            'items' => "Price changed: $label " . money($old) . ' → ' . money($new) . ($mode === 'off' ? ', ' . money($amount) . ' off' : '') . " ($reason" . ($note !== '' ? ": $note" : '') . ')',
            'value' => 0, 'method' => 'adjust', 'user_id' => Auth::id()]);
        $done[] = "$label " . money($new);
        $paid = (float) $b['paid'];
        if ($paid > $new + 0.004) {
            $over += $paid - $new;
        }
    }
    audit($clear ? 'camp_price_cleared' : 'camp_price_changed', 'family', $fid, ['bookings' => array_column($rows, 'id'), 'mode' => $clear ? 'clear' : $mode, 'amount' => $amount, 'reason' => $reason, 'note' => $note]);
    if (!$done) {
        flash('Nothing to change: those days are already at the normal price.', 'warn');
        redirect($back);
    }
    $msg = $clear ? 'Back to the normal price: ' : (count($done) === 1 ? 'Price changed' . ($reason !== '' ? " ($reason)" : '') . ': ' : count($done) . ' days changed' . ($reason !== '' ? " ($reason)" : '') . ': ');
    flash($msg . implode(', ', $done) . '.' . ($over > 0.004 ? ' They\'d already paid ' . money($over) . ' more than the new price: add it to their camp account if you want to keep it as credit.' : ''));
    redirect($back);
}

/** Every unpaid camp day for a family (all children), for the register's "Take payment" box (8 Dec 2026). Cached per request. */
function camp_family_unpaid(int $fid): array
{
    static $cache = [];
    if (isset($cache[$fid])) {
        return $cache[$fid];
    }
    $out = [];
    foreach (Db::all('SELECT b.*, c.first_name, c.camp_member FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id
        WHERE b.family_id = ? AND b.cancelled = 0 ORDER BY b.day, c.first_name', [$fid]) as $b) {
        if (!camp_pay_applies((string) $b['day'])) {
            continue; // 29 Dec 2026 (Matt): camps before December were paid in the old system, so never offered for payment
        }
        $member = $b['child_id'] ? camp_is_member(['id' => $b['child_id'], 'camp_member' => $b['camp_member']]) : false;
        $fw = $b['child_id'] ? camp_full_week((int) $b['child_id'], $b['day']) : false;
        $card = camp_booking_price($b, $member, 'card', $fw);
        $cash = camp_booking_price($b, $member, 'cash', $fw);
        $paid = (float) $b['paid'];
        if ($card - $paid > 0.004 || $cash - $paid > 0.004) {
            $out[] = ['id' => (int) $b['id'], 'first_name' => (string) $b['first_name'], 'day' => $b['day'], 'price' => $card, 'price_cash' => $cash, 'paid' => $paid,
                'am' => (int) $b['addon_am'], 'pm' => (int) $b['addon_pm'], 'reason' => $b['price_override'] !== null ? (string) $b['price_reason'] : ''];
        }
    }
    return $cache[$fid] = $out;
}
