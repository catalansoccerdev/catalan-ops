<?php
declare(strict_types=1);

/*
 * Open and close camp days from Ops (30 Nov 2026).
 * A closed day can't be booked: the website camp form (sections/current-camp-dates.php) greys it out,
 * Ops booking skips it, and the inbox@ camp email auto-booker leaves it alone.
 * Both systems hold closed days, so a change here is written to the old Camp CRM first
 * (camps_closed_dates: a Unix time at 08:30 UTC, the way the Camp CRM stores dates) and then to Ops
 * (camp_closed_dates). If the Camp CRM can't be updated, nothing changes, so the two never disagree.
 * Children already booked on a day stay booked; staff are told so they can move or cancel them.
 * The camp page also copies the Camp CRM's closed days for that camp, so a change made there shows here.
 */

/** The Camp CRM's time for a day: 08:30 UTC (its DEFAULT_HRS / DEFAULT_MINS, timezone UTC). */
function camp_crm_daytime(string $day): int
{
    return (int) gmmktime(8, 30, 0, (int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4));
}

/** First and last second of a day in Camp CRM time (UTC), to catch any stored time on that day. */
function camp_crm_daybounds(string $day): array
{
    $start = (int) gmmktime(0, 0, 0, (int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4));
    return [$start, $start + 86399];
}

/** Make Ops' closed days match the Camp CRM's for these days. Does nothing if the Camp CRM can't be reached. */
function camp_closed_pull(array $days): void
{
    $days = array_values(array_filter($days, 'valid_date'));
    if (!$days) {
        return;
    }
    sort($days);
    try {
        $st = camp_db()->prepare('SELECT closeddate FROM camps_closed_dates WHERE closeddate BETWEEN ? AND ?');
        $st->execute([camp_crm_daybounds($days[0])[0], camp_crm_daybounds(end($days))[1]]);
        $crm = [];
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $crm[gmdate('Y-m-d', (int) $t)] = true;
        }
    } catch (Throwable $e) {
        error_log('camp_closed_pull: ' . $e->getMessage());
        return;
    }
    $ops = array_flip(array_column(Db::all('SELECT day FROM camp_closed_dates WHERE day BETWEEN ? AND ?', [$days[0], end($days)]), 'day'));
    foreach ($days as $d) {
        if (isset($crm[$d]) && !isset($ops[$d])) {
            Db::run('INSERT IGNORE INTO camp_closed_dates (day) VALUES (?)', [$d]);
        } elseif (!isset($crm[$d]) && isset($ops[$d])) {
            Db::run('DELETE FROM camp_closed_dates WHERE day = ?', [$d]);
        }
    }
}

/** Close (or open) one camp day in the Camp CRM and in Ops. Throws if the Camp CRM can't be updated; nothing changes then. */
function camp_day_set_closed(string $day, bool $closed): void
{
    [$from, $to] = camp_crm_daybounds($day);
    $db = camp_db();
    if ($closed) {
        $st = $db->prepare('SELECT COUNT(*) FROM camps_closed_dates WHERE closeddate BETWEEN ? AND ?');
        $st->execute([$from, $to]);
        if ((int) $st->fetchColumn() === 0) {
            $db->prepare('INSERT INTO camps_closed_dates (closeddate) VALUES (?)')->execute([camp_crm_daytime($day)]);
        }
        Db::run('INSERT IGNORE INTO camp_closed_dates (day) VALUES (?)', [$day]);
    } else {
        $db->prepare('DELETE FROM camps_closed_dates WHERE closeddate BETWEEN ? AND ?')->execute([$from, $to]);
        Db::run('DELETE FROM camp_closed_dates WHERE day = ?', [$day]);
    }
}

/** POST /camps/{id}/day: day=YYYY-MM-DD, action=close|open */
function camps_day_toggle(int $id): void
{
    Auth::require();
    Db::one('SELECT id FROM camps WHERE id = ?', [$id]) ?? not_found();
    $day = (string) input('day', '');
    $days = camp_days($id);
    if (!valid_date($day) || !isset($days[$day])) {
        flash("That day isn't part of this camp.", 'bad');
        redirect("/camps/$id");
    }
    if ($day < date('Y-m-d')) {
        flash('That day has already been.', 'bad');
        redirect("/camps/$id");
    }
    $close = (string) input('action', '') === 'close';
    $label = fdate($day, 'D j M');
    try {
        camp_day_set_closed($day, $close);
    } catch (Throwable $e) {
        error_log('camps_day_toggle: ' . $e);
        flash("Couldn't update the old Camp CRM (the website booking form reads it), so $label hasn't been changed. Try again in a minute.", 'bad');
        redirect("/camps/$id");
    }
    audit($close ? 'camp_day_closed' : 'camp_day_opened', 'camp', $id, ['day' => $day]);
    if ($close) {
        $booked = (int) Db::value('SELECT COUNT(*) FROM camp_bookings WHERE day = ? AND cancelled = 0', [$day]);
        flash("$label is closed: it can't be booked in Ops or on the website."
            . ($booked ? ' ' . $booked . ($booked === 1 ? ' child is' : ' children are') . ' still booked on it, so move or cancel them from the register.' : ''),
            $booked ? 'bad' : 'good');
    } else {
        flash("$label is open: it can be booked in Ops and on the website.", 'good');
    }
    redirect("/camps/$id#d$day");
}
