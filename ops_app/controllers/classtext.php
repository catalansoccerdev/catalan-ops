<?php
declare(strict_types=1);

/*
 * Text a class (23 Nov 2026, Matt): "Text this class" on a class page, and "Text everyone on a day" on the Classes list
 * (e.g. all the Sunday parents). Both open the normal bulk text screen (sms_compose): every parent with a child in the
 * class(es) is listed with their message before anything is sent, and a family with children in two of the classes
 * gets one text. Children in the class on a trial are included.
 */

const CT_DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

/** GET /classes/{id}/text */
function classes_text(int $id): void
{
    Auth::require();
    $class = Db::one('SELECT id, name FROM programmes WHERE id = ?', [$id]) ?? not_found();
    $ids = array_map('intval', array_column(Db::all(
        "SELECT DISTINCT c.family_id FROM enrolments e JOIN children c ON c.id = e.child_id
         WHERE e.programme_id = ? AND e.status = 'active' AND c.family_id IS NOT NULL",
        [$id]
    ), 'family_id'));
    if (!$ids) {
        flash('Nobody is in this class to text.', 'bad');
        redirect("/classes/$id");
    }
    sms_compose($ids, "/classes/$id", '');
}

/** GET /classes/text-day?day=Sunday&status=live — every parent with a child in that day's classes. */
function classes_text_day(): void
{
    Auth::require();
    $day = ucfirst(strtolower((string) input('day', '')));
    $status = (string) input('status', 'live');
    if (!in_array($day, CT_DAYS, true)) {
        flash('Pick a day first.', 'bad');
        redirect('/classes');
    }
    if (!in_array($status, ['live', 'pending'], true)) {
        $status = 'live';
    }
    $ids = array_map('intval', array_column(Db::all(
        "SELECT DISTINCT c.family_id FROM enrolments e JOIN children c ON c.id = e.child_id JOIN programmes p ON p.id = e.programme_id
         WHERE e.status = 'active' AND c.family_id IS NOT NULL AND p.archived = 0 AND p.type = 'class' AND p.status = ?
           AND p.day_of_week = ? AND p.name NOT LIKE 'New Member%' AND p.name NOT LIKE 'Lapsed Member%' AND p.name NOT LIKE '%Holding Credit%'
           AND p.name NOT LIKE 'Paid Lapse%'",
        [$status, $day]
    ), 'family_id'));
    if (!$ids) {
        flash('No one is in a ' . ($status === 'live' ? '' : 'next term ') . $day . ' class.', 'bad');
        redirect('/classes');
    }
    sms_compose($ids, '/classes?status=' . $status, '');
}
