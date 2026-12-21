<?php
declare(strict_types=1);

/*
 * Customer statuses (20 Oct 2026): the list behind the Status drop-down on families.
 * Admin → Customer statuses adds, renames, reorders and deletes them. Deleting a status that
 * families still have moves those families to another status first (with a note on each).
 */

function customer_statuses_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS customer_statuses (name VARCHAR(80) NOT NULL PRIMARY KEY, sort INT NOT NULL DEFAULT 0)
             ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (!(int) Db::value('SELECT COUNT(*) FROM customer_statuses')) {
        $i = 0;
        foreach (Db::all("SELECT membership_status AS s FROM families WHERE membership_status IS NOT NULL AND membership_status <> ''
                          GROUP BY membership_status ORDER BY COUNT(*) DESC") as $r) {
            Db::run('INSERT IGNORE INTO customer_statuses (name, sort) VALUES (?, ?)', [mb_substr($r['s'], 0, 80), $i++]);
        }
        Db::run('INSERT IGNORE INTO customer_statuses (name, sort) VALUES (?, ?)', ['New Enquiry', $i]);
    }
    $ready = true;
}

/** The status list in order, plus the family's current status if it isn't on the list. */
function customer_statuses(?string $current = null): array
{
    customer_statuses_table();
    $list = array_column(Db::all('SELECT name FROM customer_statuses ORDER BY name'), 'name');
    $current = trim((string) $current);
    if ($current !== '' && !in_array($current, $list, true)) {
        $list[] = $current;
    }
    return $list;
}

/** GET /admin/statuses */
function admin_statuses(): void
{
    Auth::requireAdmin();
    customer_statuses_table();
    $counts = [];
    foreach (Db::all("SELECT membership_status AS s, COUNT(*) AS n FROM families GROUP BY membership_status") as $r) {
        $counts[(string) $r['s']] = (int) $r['n'];
    }
    $listed = array_column(Db::all('SELECT name FROM customer_statuses ORDER BY name'), 'name');
    // Statuses families have that aren't on the list (e.g. typed in by hand or from 6B)
    $unlisted = [];
    foreach ($counts as $s => $n) {
        if ($s !== '' && !in_array($s, $listed, true)) {
            $unlisted[$s] = $n;
        }
    }
    render('admin/statuses', ['listed' => $listed, 'counts' => $counts, 'unlisted' => $unlisted, 'title' => 'Customer statuses']);
}

/** POST /admin/statuses */
function admin_statuses_save(): void
{
    Auth::requireAdmin();
    customer_statuses_table();
    $action = (string) input('action', '');
    $name = mb_substr(trim((string) input('name', '')), 0, 80);
    $back = '/admin/statuses';
    $listed = array_column(Db::all('SELECT name FROM customer_statuses ORDER BY name'), 'name');
    $countOf = fn(string $s) => (int) Db::value('SELECT COUNT(*) FROM families WHERE membership_status = ?', [$s]);

    if ($action === 'add') {
        if ($name === '') {
            flash('Type the new status.', 'bad');
            redirect($back);
        }
        if (in_array($name, $listed, true)) {
            flash($name . ' is already on the list.', 'bad');
            redirect($back);
        }
        Db::run('INSERT INTO customer_statuses (name, sort) VALUES (?, ?)', [$name, count($listed)]);
        audit('status_added', null, null, ['name' => $name]);
        flash('Added "' . $name . '".');
        redirect($back);
    }

    if ($action === 'rename') {
        $old = (string) input('old', '');
        if ($name === '' || $old === '' || $name === $old) {
            flash('Type the new name.', 'bad');
            redirect($back);
        }
        $n = $countOf($old);
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            if (in_array($name, $listed, true)) {
                Db::run('DELETE FROM customer_statuses WHERE name = ?', [$old]); // merging into an existing status
            } else {
                Db::run('UPDATE customer_statuses SET name = ? WHERE name = ?', [$name, $old]);
                if (!in_array($old, $listed, true)) {
                    Db::run('INSERT IGNORE INTO customer_statuses (name, sort) VALUES (?, ?)', [$name, count($listed)]);
                }
            }
            Db::run('UPDATE families SET membership_status = ?, updated_at = NOW() WHERE membership_status = ?', [$name, $old]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        audit('status_renamed', null, null, ['from' => $old, 'to' => $name, 'families' => $n]);
        flash('"' . $old . '" is now "' . $name . '"' . ($n ? " ($n " . ($n === 1 ? 'family' : 'families') . ' updated).' : '.'));
        redirect($back);
    }

    if ($action === 'delete') {
        $n = $countOf($name);
        $to = (string) input('move_to', '');
        if ($n && ($to === '' || $to === $name || !in_array($to, $listed, true))) {
            flash($n . ' ' . ($n === 1 ? 'family has' : 'families have') . ' "' . $name . '". Pick the status to move them to first.', 'bad');
            redirect($back);
        }
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            if ($n) {
                Db::run(
                    "INSERT INTO notes (related_type, related_id, body, user_id, created_at)
                     SELECT 'family', id, ?, ?, NOW() FROM families WHERE membership_status = ?",
                    ['Status changed from "' . $name . '" to "' . $to . '" (the "' . $name . '" status was removed).', Auth::id(), $name]
                );
                Db::run('UPDATE families SET membership_status = ?, updated_at = NOW() WHERE membership_status = ?', [$to, $name]);
            }
            Db::run('DELETE FROM customer_statuses WHERE name = ?', [$name]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        audit('status_deleted', null, null, ['name' => $name, 'moved_to' => $to, 'families' => $n]);
        flash('Deleted "' . $name . '"' . ($n ? " and moved $n " . ($n === 1 ? 'family' : 'families') . ' to "' . $to . '".' : '.'));
        redirect($back);
    }

    if ($action === 'up' || $action === 'down') {
        $i = array_search($name, $listed, true);
        $j = $action === 'up' ? $i - 1 : $i + 1;
        if ($i !== false && isset($listed[$j])) {
            [$listed[$i], $listed[$j]] = [$listed[$j], $listed[$i]];
            foreach ($listed as $k => $s) {
                Db::run('UPDATE customer_statuses SET sort = ? WHERE name = ?', [$k, $s]);
            }
        }
        redirect($back . '#st-' . md5($name));
    }

    flash('Nothing changed.', 'bad');
    redirect($back);
}
