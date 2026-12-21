<?php
declare(strict_types=1);

/*
 * Days classes don't run (26 Oct 2026): camp weeks, Christmas, closed weekends, from the Catalan annual calendar.
 * The rota build skips them, registers don't ask for them, and online booking never offers them as a first session.
 * Staff > Weekly rota > "Closed days" to view, add or remove.
 */

function closures_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS class_closures (
        day DATE NOT NULL PRIMARY KEY,
        reason VARCHAR(80) NOT NULL DEFAULT 'Closed',
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (!(int) Db::value('SELECT COUNT(*) FROM class_closures')) {
        // Catalan annual calendar 2026/27 (camp weeks and closed days: no classes)
        $ranges = [
            ['2026-10-26', '2026-11-01', 'October half term camp'],
            ['2026-12-21', '2026-12-22', 'Christmas camp'],
            ['2026-12-23', '2026-12-27', 'Christmas break'],
            ['2026-12-28', '2026-12-29', 'Christmas camp'],
            ['2026-12-30', '2027-01-03', 'Christmas break'],
            ['2027-02-15', '2027-02-21', 'February half term camp'],
            ['2027-04-05', '2027-04-18', 'Easter camp'],
            ['2027-06-01', '2027-06-06', 'May half term camp'],
            ['2027-07-26', '2027-08-31', 'Summer camps'],
        ];
        foreach ($ranges as [$a, $b, $why]) {
            closures_add_range($a, $b, $why);
        }
    }
    $ready = true;
}

function closures_add_range(string $from, string $to, string $reason): int
{
    $n = 0;
    for ($d = $from; $d <= $to && $n < 400; $d = date('Y-m-d', strtotime("$d +1 day"))) {
        $n += Db::run('INSERT IGNORE INTO class_closures (day, reason, created_by) VALUES (?, ?, ?)', [$d, mb_substr($reason, 0, 80), Auth::id()])->rowCount();
    }
    return $n;
}

/** Why classes don't run on a date (e.g. "Christmas break"), or null when they do. */
function class_closed(string $date): ?string
{
    static $all = null;
    if ($all === null) {
        closures_table();
        $all = array_column(Db::all('SELECT day, reason FROM class_closures'), 'reason', 'day');
    }
    return $all[$date] ?? null;
}

/** GET /rota/closed */
function closures_page(): void
{
    Auth::require();
    closures_table();
    $rows = Db::all('SELECT day, reason FROM class_closures WHERE day >= ? ORDER BY day', [date('Y-m-d', strtotime('-60 days'))]);
    // Group consecutive days with the same reason
    $groups = [];
    foreach ($rows as $r) {
        $n = count($groups);
        if ($n && $groups[$n - 1]['reason'] === $r['reason'] && date('Y-m-d', strtotime($groups[$n - 1]['to'] . ' +1 day')) === $r['day']) {
            $groups[$n - 1]['to'] = $r['day'];
        } else {
            $groups[] = ['from' => $r['day'], 'to' => $r['day'], 'reason' => $r['reason']];
        }
    }
    render('staff/closures', ['groups' => $groups, 'title' => 'Closed days']);
}

/** POST /rota/closed — add a date range, or remove one. */
function closures_save(): void
{
    Auth::requireAdmin();
    closures_table();
    $from = (string) input('from', '');
    $to = (string) input('to', '') ?: $from;
    if (!valid_date($from) || !valid_date($to) || $to < $from) {
        flash('Pick the first and last day.', 'bad');
        redirect('/rota/closed');
    }
    if (input('remove') === '1') {
        $n = Db::run('DELETE FROM class_closures WHERE day BETWEEN ? AND ?', [$from, $to])->rowCount();
        audit('closures.removed', null, null, ['from' => $from, 'to' => $to]);
        flash("Classes back on for $n day" . ($n === 1 ? '' : 's') . '.');
    } else {
        $n = closures_add_range($from, $to, trim((string) input('reason', '')) ?: 'Closed');
        audit('closures.added', null, null, ['from' => $from, 'to' => $to]);
        flash("$n day" . ($n === 1 ? '' : 's') . ' marked as no classes.');
    }
    redirect('/rota/closed');
}
