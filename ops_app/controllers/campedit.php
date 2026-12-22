<?php
declare(strict_types=1);

/*
 * Camp quick edits (8 Dec 2026, Matt): every booked camp day, on every screen, can be changed in one tap:
 * Early KO / Extra Time / lunch / free day on and off (this file), price (campprice.php) and cancel (camps.php).
 * Shared editor: views/camps/_bk.php. Changes that move the price are written to the camp account history.
 */
function camp_bk_prep(array $b): array
{
    $member = $b['child_id'] ? camp_is_member(['id' => $b['child_id'], 'camp_member' => $b['camp_member'] ?? 0]) : false;
    $fw = $b['child_id'] ? camp_full_week((int) $b['child_id'], $b['day']) : false;
    $paidCash = (float) $b['paid'] > 0 && ($b['pay_method'] ?? '') === 'cash';
    $b['member'] = $member;
    $b['price'] = camp_booking_price($b, $member, $paidCash ? 'cash' : 'card', $fw);
    $b['pre_pay'] = !camp_pay_applies((string) $b['day']); // before Ops took camp payments (camps.php)
    $b['owed'] = $b['pre_pay'] ? 0.0 : max(0, round($b['price'] - (float) $b['paid'], 2));
    return $b;
}

function camps_booking_toggle(int $id): void
{
    Auth::require();
    $b = Db::one('SELECT b.*, c.first_name, c.camp_member FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id WHERE b.id = ?', [$id]) ?? not_found();
    $field = ['am' => 'addon_am', 'pm' => 'addon_pm', 'lunch' => 'had_lunch', 'free' => 'free_gift'][(string) input('field', '')] ?? null;
    $fallback = $b['family_id'] ? '/families/' . (int) $b['family_id'] . '/camps#b' . $id : '/camps/register?day=' . $b['day'] . '#b' . $id;
    if (!$field || (int) $b['cancelled']) {
        camp_back($fallback);
    }
    $before = camp_bk_prep($b);
    $on = (int) $b[$field] ? 0 : 1;
    Db::run("UPDATE camp_bookings SET $field = ?, updated_at = NOW() WHERE id = ?", [$on, $id]);
    if ($field !== 'had_lunch') {
        $b[$field] = $on;
        $after = camp_bk_prep($b);
        $what = ['addon_am' => 'Early KO', 'addon_pm' => 'Extra Time', 'free_gift' => 'Free day'][$field];
        $label = trim(($b['first_name'] ?? '') . ' ' . fdate($b['day'], 'D j M'));
        $priceTxt = abs($after['price'] - $before['price']) > 0.004 ? ' (' . money($before['price']) . ' → ' . money($after['price']) . ')' : '';
        if ($b['family_id']) {
            Db::insert('camp_ledger', ['family_id' => (int) $b['family_id'], 'child_id' => $b['child_id'], 'booking_id' => $id, 'at' => date('Y-m-d H:i:s'),
                'items' => "$what " . ($on ? 'added' : 'taken off') . ": $label$priceTxt", 'value' => 0, 'method' => 'adjust', 'user_id' => Auth::id()]);
        }
        audit('camp_booking_changed', 'child', (int) $b['child_id'], ['booking' => $id, $field => $on]);
        $set = $b['price_override'] !== null && $b['price_override'] !== '';
        flash("$what " . ($on ? 'added' : 'taken off') . " for $label." . ($priceTxt !== '' ? ' Now ' . money($after['price']) . '.' : '')
            . ($set ? ' The price is set by hand at ' . money((float) $b['price_override']) . ', so it didn\'t change: tap £ to adjust it.' : ''));
    }
    camp_back($fallback);
}