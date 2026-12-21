<?php
declare(strict_types=1);

/*
 * Recurring Card payment day. Parents choose whichever day of the month suits them (payday etc.),
 * stored as the family tag "RC {day}/m" so it lines up with the 6B tags. Set from Ollie's
 * card schedules panel.
 */

function rc_ordinal(int $n): string
{
    $s = ($n % 100 >= 11 && $n % 100 <= 13) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');
    return $n . $s;
}

/** POST /families/{id}/rc-day — set (or clear, day 0) the card payment day. */
function families_rc_day(int $id): void
{
    Auth::require();
    $family = Db::one('SELECT id, name FROM families WHERE id = ?', [$id]) ?? not_found();
    $day = (int) input('day', 0);
    if ($day < 0 || $day > 31) {
        $day = 0;
    }
    // Swap out RC tags set in Ops; ones that came from 6B are left for the 6B import to manage
    // (the dashboard reads the Ops one first).
    $old = Db::all(
        "SELECT tg.tag_id FROM taggings tg JOIN tags t ON t.id = tg.tag_id
         WHERE tg.related_type = 'family' AND tg.related_id = ? AND t.name LIKE 'RC%' AND tg.source <> '6b'",
        [$id]
    );
    foreach ($old as $t) {
        tag_remove('family', $id, (int) $t['tag_id']);
    }
    if ($day) {
        tag_add('family', $id, "RC $day/m");
    }
    audit('rc_day_set', 'family', $id, ['day' => $day]);
    flash($day ? $family['name'] . ' pays by card on the ' . rc_ordinal($day) . ' of each month.' : $family['name'] . ': card payment day cleared.');
    $back = (string) input('back', '/');
    if (!str_starts_with($back, '/') || str_starts_with($back, '//')) {
        $back = '/';
    }
    redirect($back);
}
