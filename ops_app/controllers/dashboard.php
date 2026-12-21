<?php
declare(strict_types=1);

/** The full dashboard (everything). Your own dashboard is dashboard() in mydash.php. */
function dashboard_full(): void
{
    Auth::require();
    membership_daily_check();

    $stats = [
        'active_families' => (int) Db::value("SELECT COUNT(*) FROM families WHERE kind = 'parent' AND membership_status LIKE 'Active%'"),
        'class_places' => (int) Db::value("SELECT COUNT(*) FROM enrolments e JOIN programmes p ON p.id = e.programme_id WHERE e.status = 'active' AND p.status = 'live' AND p.archived = 0 AND p.type = 'class' AND p.name NOT LIKE '%holding credit%'"),
        'children_in_classes' => (int) Db::value("SELECT COUNT(DISTINCT e.child_id) FROM enrolments e JOIN programmes p ON p.id = e.programme_id WHERE e.status = 'active' AND p.status = 'live' AND p.archived = 0 AND p.type = 'class' AND p.name NOT LIKE '%holding credit%'"),
        'live_classes' => (int) Db::value("SELECT COUNT(*) FROM programmes WHERE status = 'live' AND archived = 0"),
        'open_tasks' => (int) Db::value('SELECT COUNT(*) FROM tasks WHERE done_at IS NULL'),
        'unpaid' => unpaid_summary(),
        'dd_failed' => Db::one('SELECT COUNT(*) AS n, COALESCE(SUM(owed), 0) AS owed FROM dd_failures WHERE resolved_at IS NULL'),
    ];

    $myTasks = Db::all(
        'SELECT * FROM tasks WHERE done_at IS NULL AND assigned_to = ? ORDER BY due_on IS NULL, due_on LIMIT 10',
        [Auth::id()]
    );
    $boards = Db::all(
        "SELECT board, COUNT(*) AS open_count,
                SUM(due_on IS NOT NULL AND due_on < CURDATE()) AS overdue
         FROM tasks WHERE done_at IS NULL GROUP BY board ORDER BY overdue DESC, open_count DESC"
    );
    $today = strtolower(date('l'));
    $todaysClasses = Db::all(
        "SELECT p.id, p.name,
                (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p.id AND e.status = 'active') AS enrolled,
                (SELECT COUNT(*) FROM sessions s WHERE s.programme_id = p.id AND s.session_date = CURDATE()) AS taken
         FROM programmes p
         WHERE p.status = 'live' AND p.archived = 0 AND (LOWER(p.day_of_week) = ? OR LOWER(p.name) LIKE ?)
         ORDER BY p.name",
        [$today, '%' . substr($today, 0, 3) . '%']
    );

    $birthdays = upcoming_birthdays();
    $kitReady = kit_to_collect();
    $absences = repeat_absences();
    $missingRegs = registers_missing();

    render('dashboard', compact('stats', 'myTasks', 'boards', 'todaysClasses', 'birthdays', 'kitReady', 'absences', 'missingRegs') + ['title' => 'Dashboard']);
}
