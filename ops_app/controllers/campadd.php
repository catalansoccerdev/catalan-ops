<?php
declare(strict_types=1);

/*
 * Quick add from the register: add more days in the same Mon–Fri week to a child who is already booked,
 * e.g. a parent at the check-in desk asking "can she come Tuesday too?".
 */

/** POST /camps/bookings/{id}/add-days */
function camps_booking_add_days(int $id): void
{
    Auth::require();
    $b = Db::one('SELECT * FROM camp_bookings WHERE id = ?', [$id]) ?? not_found();
    if (!$b['child_id']) {
        not_found();
    }
    $cid = (int) $b['child_id'];
    $mon = date('Y-m-d', strtotime($b['day'] . (date('N', strtotime($b['day'])) == 1 ? '' : ' last monday')));
    $fri = date('Y-m-d', strtotime($mon . ' +4 days'));
    // Early KO / Extra Time are ticked per day; ticking either books that day too.
    $amDays = array_flip(array_map('strval', (array) ($_POST['am'] ?? [])));
    $pmDays = array_flip(array_map('strval', (array) ($_POST['pm'] ?? [])));
    $today = date('Y-m-d');
    $added = [];
    $ids = [];
    $picked = array_unique(array_merge(array_map('strval', (array) ($_POST['day'] ?? [])), array_keys($amDays), array_keys($pmDays)));
    sort($picked);
    foreach ($picked as $d) {
        $d = (string) $d;
        $am = isset($amDays[$d]) ? 1 : 0;
        $pm = isset($pmDays[$d]) ? 1 : 0;
        if (!valid_date($d) || $d < $mon || $d > $fri || $d < $today) {
            continue;
        }
        if (Db::value('SELECT 1 FROM camp_closed_dates WHERE day = ?', [$d])
            || Db::value('SELECT 1 FROM camp_bookings WHERE child_id = ? AND day = ? AND cancelled = 0', [$cid, $d])) {
            continue;
        }
        $old = Db::one('SELECT id FROM camp_bookings WHERE child_id = ? AND day = ? AND cancelled = 1 AND legacy_id IS NULL ORDER BY id DESC LIMIT 1', [$cid, $d]);
        if ($old) {
            Db::run('UPDATE camp_bookings SET cancelled = 0, addon_am = ?, addon_pm = ?, family_id = ?, arrived_at = NULL, absent = 0, updated_at = NOW() WHERE id = ?',
                [$am, $pm, $b['family_id'], $old['id']]);
            $ids[] = (int) $old['id'];
        } else {
            $ids[] = (int) Db::insert('camp_bookings', ['day' => $d, 'child_id' => $cid, 'family_id' => $b['family_id'],
                'addon_am' => $am, 'addon_pm' => $pm, 'created_by' => Auth::id()]);
        }
        $added[] = fdate($d, 'D j M') . ($am ? ' +Early KO' : '') . ($pm ? ' +Extra Time' : '');
    }
    if (!$added) {
        flash('No days added (tick a day that is still open).', 'bad');
        camp_back('/camps/register?day=' . $b['day'] . '#b' . $id);
    }
    $name = (string) Db::value('SELECT first_name FROM children WHERE id = ?', [$cid]);
    enrolment_note($cid, 'Camp days added: ' . implode(', ', $added) . '.');
    audit('camp_booked', 'child', $cid, ['added_from_register' => $ids]);
    flash($name . ' added on ' . implode(', ', $added) . '.' . ($b['family_id'] ? ' Take payment from their camp account.' : ''));
    camp_back('/camps/register?day=' . $b['day'] . '#b' . $id);
}
