<?php
declare(strict_types=1);

/*
 * Permanently deleting families (Families list → tick → "Delete permanently", then type DELETE).
 * Admins only. A family with any recorded payment or account credit is never deleted (money records are kept);
 * it's skipped and named in the message. Everything else about the family goes: children, class places,
 * attendance, invoices without payments, notes, tasks, tags, calls, camp bookings.
 * Website / Meta enquiry logs are kept but unlinked, so a deleted Meta lead isn't pulled back in by "Fetch".
 */

const FAMILY_DELETE_MAX = 200;

/** Why this family can't be deleted, or null if it can. */
function family_delete_blocker(int $id): ?string
{
    $paid = (int) Db::value('SELECT COUNT(*) FROM invoice_payments p JOIN invoices i ON i.id = p.invoice_id WHERE i.family_id = ?', [$id])
        + (int) Db::value('SELECT COUNT(*) FROM invoice_6b_payments p JOIN invoices i ON i.id = p.invoice_id WHERE i.family_id = ?', [$id]);
    if ($paid) {
        return 'has payments recorded';
    }
    if ((int) Db::value('SELECT COUNT(*) FROM family_credits WHERE family_id = ?', [$id])) {
        return 'has account credit history';
    }
    return null;
}

/** Delete one family and everything hanging off it, in its own transaction. Returns null on success, or the reason it was skipped. */
function family_delete_hard(int $id): ?string
{
    $fam = Db::one('SELECT id, name, legacy_id FROM families WHERE id = ?', [$id]);
    if (!$fam) {
        return 'already gone';
    }
    if ($why = family_delete_blocker($id)) {
        return $why;
    }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $kids = array_map('intval', array_column(Db::all('SELECT id FROM children WHERE family_id = ?', [$id]), 'id'));
        $kin = $kids ? implode(',', $kids) : '0';
        Db::run("DELETE FROM attendance WHERE child_id IN ($kin)");
        Db::run("DELETE FROM invoices WHERE family_id = ?", [$id]); // lines, DD failures go with them (no payments: checked above)
        Db::run("DELETE FROM enrolments WHERE child_id IN ($kin) OR family_id = ?", [$id]);
        Db::run("DELETE FROM notes WHERE (related_type = 'family' AND related_id = ?) OR (related_type = 'child' AND related_id IN ($kin))", [$id]);
        Db::run("DELETE FROM tasks WHERE (related_type = 'family' AND related_id = ?) OR (related_type = 'child' AND related_id IN ($kin))", [$id]);
        Db::run("DELETE FROM taggings WHERE (related_type = 'family' AND related_id = ?) OR (related_type = 'child' AND related_id IN ($kin))", [$id]);
        Db::run('DELETE FROM dd_failures WHERE family_id = ?', [$id]);
        foreach (['camp_bookings', 'camp_ledger', 'camp_cancel_logs', 'camp_vouchers', 'camp_customer_map'] as $t) {
            Db::run("DELETE FROM $t WHERE family_id = ?", [$id]);
        }
        Db::run("DELETE FROM camp_player_map WHERE child_id IN ($kin)");
        Db::run('UPDATE web_enquiries SET family_id = NULL, child_id = NULL WHERE family_id = ?', [$id]);
        Db::run('UPDATE aircall_calls SET family_id = NULL WHERE family_id = ?', [$id]);
        Db::run("DELETE FROM children WHERE family_id = ?", [$id]);
        Db::run('DELETE FROM families WHERE id = ?', [$id]); // calls and credits cascade; sales, kit, bookings keep a record but lose the link
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        error_log('Family delete ' . $id . ': ' . $ex->getMessage());
        return 'could not be deleted (' . mb_substr($ex->getMessage(), 0, 80) . ')';
    }
    audit('family_deleted', 'family', $id, ['name' => $fam['name'], 'cs_ref' => $fam['legacy_id'], 'children' => count($kids)]);
    return null;
}

/** The "delete" action of the Families bulk bar. */
function families_bulk_delete(array $ids, string $back): never
{
    Auth::requireAdmin();
    if (input('all_matching') === '1') {
        flash('Delete only works on families you tick one by one, not "all matching".', 'bad');
        redirect($back);
    }
    if ((string) input('confirm_delete', '') !== 'DELETE') {
        flash('Nothing deleted: type DELETE in the box to confirm.', 'bad');
        redirect($back);
    }
    if (count($ids) > FAMILY_DELETE_MAX) {
        flash('Delete at most ' . FAMILY_DELETE_MAX . ' families at a time.', 'bad');
        redirect($back);
    }
    $done = 0;
    $skipped = [];
    foreach ($ids as $id) {
        $name = (string) Db::value('SELECT name FROM families WHERE id = ?', [$id]);
        $why = family_delete_hard((int) $id);
        if ($why === null) {
            $done++;
        } elseif ($why !== 'already gone') {
            $skipped[] = ($name ?: '#' . $id) . ' (' . $why . ')';
        }
    }
    $msg = ($done ? "Permanently deleted $done " . ($done === 1 ? 'family' : 'families') . '.' : 'Nothing deleted.')
        . ($skipped ? ' Not deleted: ' . implode('; ', array_slice($skipped, 0, 10)) . (count($skipped) > 10 ? ' and ' . (count($skipped) - 10) . ' more' : '') . '.' : '');
    $skipped ? flash($msg, 'bad') : flash($msg);
    redirect($back);
}
