<?php
declare(strict_types=1);

/*
 * Camp booking confirmation email (20 Oct 2026). On a family's camp account, staff press
 * "Email confirmation to parent": the parent gets their upcoming camp days with prices and what's
 * left to pay, and a copy goes to the team inbox (the Online booking notify address).
 */

/** Upcoming (not cancelled) camp days for a family, priced the same way as the camp account. */
function camp_confirm_days(int $fid): array
{
    $rows = Db::all(
        "SELECT b.*, c.first_name, c.camp_member, c.id AS cid FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id
         WHERE b.family_id = ? AND b.cancelled = 0 AND b.day >= CURDATE() ORDER BY c.first_name, b.day",
        [$fid]
    );
    $member = [];
    foreach ($rows as $i => $b) {
        $cid = (int) $b['cid'];
        $member[$cid] ??= $cid ? camp_is_member(['id' => $cid, 'camp_member' => $b['camp_member']]) : false;
        $fw = $cid ? camp_full_week($cid, $b['day']) : false;
        $cash = (float) $b['paid'] > 0 && ($b['pay_method'] ?? '') === 'cash';
        $rows[$i]['price'] = camp_booking_price($b, $member[$cid], $cash ? 'cash' : 'card', $fw && empty($b['legacy_id']));
        $rows[$i]['owed'] = max(0, round($rows[$i]['price'] - (float) $b['paid'], 2));
        $camp = camp_for_day($b['day']);
        $rows[$i]['camp'] = $camp ? $camp['title'] : '';
    }
    return $rows;
}

/** The email text, or null when there is nothing upcoming to confirm. */
function camp_confirm_text(array $family): ?string
{
    $days = camp_confirm_days((int) $family['id']);
    if (!$days) {
        return null;
    }
    $m = fn($v) => '£' . number_format((float) $v, 2);
    $first = explode(' ', trim((string) $family['name']))[0] ?: 'there';
    $out = "Hi $first,\n\nThank you for booking with Catalan Soccer. Here are your upcoming camp days:\n";
    $byChild = [];
    foreach ($days as $d) {
        $byChild[$d['first_name'] ?: 'Your child'][] = $d;
    }
    $total = $paid = $owed = 0.0;
    foreach ($byChild as $child => $list) {
        $out .= "\n" . $child . "\n";
        foreach ($list as $d) {
            $extras = ($d['addon_am'] ? ' + Early KO' : '') . ($d['addon_pm'] ? ' + Extra Time' : '');
            $out .= '  - ' . date('D j M', strtotime($d['day'])) . $extras . ($d['camp'] ? ' (' . $d['camp'] . ')' : '')
                . ': ' . $m($d['price']) . ($d['owed'] > 0.004 ? ($d['paid'] > 0.004 ? ', ' . $m($d['owed']) . ' left to pay' : ', not paid yet') : ', paid') . "\n";
            $total += $d['price'];
            $paid += min((float) $d['paid'], (float) $d['price']);
            $owed += $d['owed'];
        }
    }
    $out .= "\nTotal: " . $m($total) . "\nPaid: " . $m($paid) . "\nLeft to pay: " . $m($owed) . "\n";
    $credit = (float) ($family['camp_credit'] ?? 0);
    if ($credit > 0.004) {
        $out .= 'Credit on your camp account: ' . $m($credit) . "\n";
    }
    $out .= "\nCamp runs 10am to 3pm at Catalan Soccer, Redcote Lane, Kirkstall, Leeds LS4 2AW.\n"
        . "If anything needs changing, just reply to this email or call us on 07378 342588.\n\nSee you at camp!";
    return $out;
}

/** POST /families/{id}/camp-email */
function families_camp_email(int $id): void
{
    Auth::require();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
    $back = "/families/$id/camps";
    $to = trim((string) ($family['email'] ?: $family['email2']));
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        flash('This family has no email address. Add one on their page first.', 'bad');
        redirect($back);
    }
    $text = camp_confirm_text($family);
    if ($text === null) {
        flash('Nothing to confirm: they have no upcoming camp days.', 'bad');
        redirect($back);
    }
    $subject = 'Your Catalan Soccer camp booking';
    if (!bk_mail($to, $subject, $text)) {
        flash('The email could not be sent.', 'bad');
        redirect($back);
    }
    $team = bk_get('booking_notify', 'inbox@catalansoccer.com');
    if ($team !== '' && strcasecmp($team, $to) !== 0) {
        bk_mail($team, 'Camp confirmation sent: ' . $family['name'], "Sent to $to by " . ((string) Db::value('SELECT name FROM users WHERE id = ?', [Auth::id()]) ?: 'Ops') . ":\n\n" . $text);
    }
    Db::insert('notes', ['related_type' => 'family', 'related_id' => $id, 'user_id' => Auth::id(),
        'body' => 'Camp booking confirmation emailed to ' . $to . '.']);
    audit('camp_confirmation_sent', 'family', $id, ['to' => $to]);
    flash('Camp confirmation emailed to ' . $to . ($team !== '' ? ' (copy to ' . $team . ')' : '') . '.');
    redirect($back);
}
