<?php
declare(strict_types=1);

/*
 * Removing a child from a family account (26 Oct 2026), mainly for duplicates.
 *   - Merge into another child on the account: everything (classes, registers, invoices, camp days, notes) moves onto the
 *     child you keep, then this record goes (uses merge_child from merge.php).
 *   - Delete: only when nothing hangs off the child (no classes, registers, invoices, camp days...). Notes and tasks about
 *     the child move to the family so nothing written is lost.
 * GET/POST /children/{id}/remove. Staff must tick to confirm. Audited.
 */

/** Tables that may point at a child but don't stop a delete (cleared instead). */
const CHILDRM_SOFT = ['online_booking_children', 'camp_player_map'];

/** What's on the child: [table => count] for every table with a child_id column, plus notes/tasks. */
function childrm_links(int $cid): array
{
    $out = [];
    foreach (merge_tables_with('child_id', ['children']) as $t) {
        $n = (int) Db::value("SELECT COUNT(*) FROM `$t` WHERE child_id = ?", [$cid]);
        if ($n) {
            $out[$t] = $n;
        }
    }
    foreach (['notes', 'tasks'] as $t) {
        $n = (int) Db::value("SELECT COUNT(*) FROM $t WHERE related_type = 'child' AND related_id = ?", [$cid]);
        if ($n) {
            $out[$t] = $n;
        }
    }
    return $out;
}

function childrm_blocking(array $links): array
{
    return array_diff_key($links, array_flip(array_merge(CHILDRM_SOFT, ['notes', 'tasks'])));
}

function childrm_label(string $t): string
{
    return [
        'enrolments' => 'class places', 'attendance' => 'register marks', 'camp_bookings' => 'camp days', 'invoices' => 'invoices',
        'notes' => 'notes', 'tasks' => 'tasks', 'online_booking_children' => 'online bookings', 'camp_player_map' => 'Camp CRM link',
        'sales' => 'sales', 'swap_requests' => 'swap requests', 'kit_orders' => 'kit orders',
    ][$t] ?? str_replace('_', ' ', $t);
}

/** GET /children/{id}/remove */
function children_remove_form(int $id): void
{
    Auth::require();
    $child = Db::one('SELECT c.*, f.name AS family_name FROM children c LEFT JOIN families f ON f.id = c.family_id WHERE c.id = ?', [$id]) ?? not_found();
    $others = $child['family_id'] ? Db::all('SELECT * FROM children WHERE family_id = ? AND id <> ? ORDER BY first_name', [(int) $child['family_id'], $id]) : [];
    $suggest = 0;
    foreach ($others as $o) {
        if (strcasecmp(trim((string) $o['first_name']), trim((string) $child['first_name'])) === 0
            || ($child['date_of_birth'] && $o['date_of_birth'] === $child['date_of_birth'])) {
            $suggest = (int) $o['id'];
            break;
        }
    }
    $links = childrm_links($id);
    $classes = Db::all("SELECT p.name, e.status FROM enrolments e JOIN programmes p ON p.id = e.programme_id WHERE e.child_id = ? ORDER BY p.starts_on DESC LIMIT 10", [$id]);
    render('children/remove', ['child' => $child, 'others' => $others, 'suggest' => $suggest, 'links' => $links,
        'blocking' => childrm_blocking($links), 'classes' => $classes, 'title' => 'Remove ' . $child['first_name']]);
}

/** POST /children/{id}/remove */
function children_remove(int $id): void
{
    Auth::require();
    $child = Db::one('SELECT * FROM children WHERE id = ?', [$id]) ?? not_found();
    $fid = (int) $child['family_id'];
    $back = $fid ? "/families/$fid" : '/families';
    $name = trim($child['first_name'] . ' ' . $child['last_name']);
    if (!input('confirm')) {
        flash('Tick the box to confirm first.', 'bad');
        redirect("/children/$id/remove");
    }
    $pdo = Db::pdo();
    if (input('do') === 'merge') {
        $keep = Db::one('SELECT * FROM children WHERE id = ? AND family_id = ? AND id <> ?', [(int) input('into', 0), $fid, $id]);
        if (!$keep) {
            flash('Pick the child to keep.', 'bad');
            redirect("/children/$id/remove");
        }
        $pdo->beginTransaction();
        try {
            // Camp CRM link: point it at the kept child (or drop it if the kept child already has one)
            try {
                Db::run('UPDATE camp_player_map SET child_id = ? WHERE child_id = ?', [(int) $keep['id'], $id]);
            } catch (Throwable $ex) {
                Db::run('DELETE FROM camp_player_map WHERE child_id = ?', [$id]);
            }
            merge_child((int) $keep['id'], $id, $fid);
            Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'user_id' => Auth::id(),
                'body' => "Duplicate child record for $name (#$id) merged into " . trim($keep['first_name'] . ' ' . $keep['last_name']) . ' (#' . $keep['id'] . ').']);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            flash('Could not merge: ' . $ex->getMessage(), 'bad');
            redirect("/children/$id/remove");
        }
        audit('child_merged', 'child', (int) $keep['id'], ['dropped' => $id, 'name' => $name]);
        flash("$name merged into " . $keep['first_name'] . ': everything on the duplicate is now on the record you kept.');
        redirect($back);
    }
    // Delete
    $blocking = childrm_blocking(childrm_links($id));
    if ($blocking) {
        flash("$name still has " . implode(', ', array_map(fn($t, $n) => "$n " . childrm_label($t), array_keys($blocking), $blocking)) . '. Merge them into the other record instead.', 'bad');
        redirect("/children/$id/remove");
    }
    $pdo->beginTransaction();
    try {
        Db::run('UPDATE online_booking_children SET child_id = NULL WHERE child_id = ?', [$id]);
        Db::run('DELETE FROM camp_player_map WHERE child_id = ?', [$id]);
        if ($fid) {
            Db::run("UPDATE notes SET related_type = 'family', related_id = ?, body = CONCAT(?, body) WHERE related_type = 'child' AND related_id = ?", [$fid, "(About $name) ", $id]);
            Db::run("UPDATE tasks SET related_type = 'family', related_id = ? WHERE related_type = 'child' AND related_id = ?", [$fid, $id]);
            Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'user_id' => Auth::id(),
                'body' => "Child record deleted: $name" . ($child['date_of_birth'] ? ', born ' . fdate($child['date_of_birth']) : '') . " (#$id)."]);
        }
        Db::run("DELETE FROM taggings WHERE related_type = 'child' AND related_id = ?", [$id]);
        Db::run('DELETE FROM children WHERE id = ?', [$id]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        flash('Could not delete: ' . $ex->getMessage(), 'bad');
        redirect("/children/$id/remove");
    }
    audit('child_deleted', 'child', $id, ['name' => $name, 'family' => $fid, 'dob' => $child['date_of_birth']]);
    flash("$name deleted from the account.");
    redirect($back);
}
