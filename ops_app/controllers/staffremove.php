<?php
declare(strict_types=1);

/*
 * Taking someone off the staff list (26 Oct 2026).
 * "They've left": hidden from the rota, the drag list, rota builds and the coach area; their future shifts come off;
 * past shifts, pay and invoices stay so the wage bill and history still add up. Can be undone ("Back on the team").
 * "Delete permanently": only for someone with no history at all (e.g. added by mistake or a duplicate).
 */

/** How many rows in other tables point at this person (table => count), future shifts counted separately. */
function staff_history(int $id): array
{
    $out = [];
    $tables = Db::all("SELECT DISTINCT TABLE_NAME AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'staff_id'");
    foreach ($tables as $t) {
        $name = (string) $t['t'];
        if (!preg_match('/^\w+$/', $name)) {
            continue;
        }
        $n = (int) Db::value("SELECT COUNT(*) FROM `$name` WHERE staff_id = ?", [$id]);
        if ($n) {
            $out[$name] = $n;
        }
    }
    return $out;
}

function staff_future_shifts(int $id): int
{
    return (int) Db::value("SELECT COUNT(*) FROM rota_shifts WHERE staff_id = ? AND shift_date > ?", [$id, date('Y-m-d')]);
}

/** POST /staff/{id}/left — act = left | back | delete */
function staff_left(int $id): void
{
    Auth::requireAdmin();
    $s = staff_or_404($id);
    $act = (string) input('act', '');
    if ($act === 'left') {
        $future = (int) Db::run("DELETE FROM rota_shifts WHERE staff_id = ? AND shift_date > ?", [$id, date('Y-m-d')])->rowCount();
        $cols = array_column(Db::all('SHOW COLUMNS FROM staff'), 'Field');
        Db::run('UPDATE staff SET active = 0' . (in_array('coach_pin_hash', $cols, true) ? ', coach_pin_hash = NULL' : '') . ' WHERE id = ?', [$id]);
        audit('staff.left', 'staff', $id, ['future_shifts_removed' => $future]);
        flash($s['name'] . ' is marked as left. ' . ($future ? "$future future session" . ($future === 1 ? '' : 's') . ' came off the rota (check the rota for gaps). ' : '')
            . 'Their past sessions and pay are kept. They no longer show on the rota or in the coach area.');
        redirect("/staff/$id");
    }
    if ($act === 'back') {
        Db::run('UPDATE staff SET active = 1 WHERE id = ?', [$id]);
        audit('staff.back', 'staff', $id);
        flash($s['name'] . ' is back on the team. Give them a new PIN if they need the coach area.');
        redirect("/staff/$id");
    }
    if ($act === 'delete') {
        $hist = staff_history($id);
        if ($hist) {
            flash($s['name'] . ' has history (' . implode(', ', array_map(fn($t, $n) => "$n in $t", array_keys($hist), $hist)) . '), so they can only be marked as left.', 'bad');
            redirect("/staff/$id");
        }
        if (trim((string) input('confirm', '')) !== 'DELETE') {
            flash('Type DELETE to confirm.', 'bad');
            redirect("/staff/$id");
        }
        try {
            Db::run('DELETE FROM staff WHERE id = ?', [$id]);
        } catch (Throwable $e) {
            flash('Could not delete ' . $s['name'] . ' (they are linked to other records). Mark them as left instead.', 'bad');
            redirect("/staff/$id");
        }
        audit('staff.deleted', 'staff', $id, ['name' => $s['name']]);
        flash($s['name'] . ' has been deleted.');
        redirect('/staff');
    }
    redirect("/staff/$id");
}
