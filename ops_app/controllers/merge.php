<?php
declare(strict_types=1);

/*
 * Merging duplicate family records (often two 6B records for the same parent:
 * classes on one CS number, invoices on the other).
 * Everything on the "drop" record moves onto the "keep" record, then the empty
 * drop record is removed. Admin only, and staff must type MERGE to confirm.
 */

/** Base tables (not views) that have a given column. */
function merge_tables_with(string $col, array $except = []): array
{
    $rows = Db::all(
        "SELECT c.TABLE_NAME AS t FROM information_schema.COLUMNS c
         JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME AND t.TABLE_TYPE = 'BASE TABLE'
         WHERE c.TABLE_SCHEMA = DATABASE() AND c.COLUMN_NAME = ?",
        [$col]
    );
    return array_values(array_diff(array_column($rows, 't'), $except));
}

/** Find the other family from what staff typed: "CS17951", "17951" (a CS number) or "#4180" (an Ops id). */
function merge_find_family(string $q, int $not): ?array
{
    $q = trim($q);
    if ($q === '') {
        return null;
    }
    if (preg_match('/^#\s*(\d+)$/', $q, $m)) {
        $f = Db::one('SELECT * FROM families WHERE id = ?', [(int) $m[1]]);
    } else {
        $n = (int) preg_replace('/\D/', '', $q);
        $f = $n ? Db::one('SELECT * FROM families WHERE legacy_id = ?', [$n]) : null;
    }
    return $f && (int) $f['id'] !== $not ? $f : null;
}

/** Other families sharing this family's email or phone number. */
function merge_possible_dupes(array $fam): array
{
    $conds = [];
    $args = [];
    foreach (['email', 'email2'] as $c) {
        $e = trim((string) ($fam[$c] ?? ''));
        if ($e !== '' && str_contains($e, '@')) {
            $conds[] = '(email = ? OR email2 = ?)';
            array_push($args, $e, $e);
        }
    }
    foreach (['phone', 'phone2'] as $c) {
        $d = preg_replace('/\D/', '', (string) ($fam[$c] ?? ''));
        if (strlen($d) >= 10) {
            $conds[] = "(REPLACE(phone, ' ', '') LIKE ? OR REPLACE(phone2, ' ', '') LIKE ?)";
            $t = '%' . substr($d, -10);
            array_push($args, $t, $t);
        }
    }
    if (!$conds) {
        return [];
    }
    $args[] = (int) $fam['id'];
    return Db::all(
        'SELECT id, legacy_id, name, email, phone, membership_status FROM families
         WHERE (' . implode(' OR ', $conds) . ') AND id <> ? ORDER BY id LIMIT 10',
        $args
    );
}

/** What each record holds, for the side-by-side comparison. */
function merge_summary(array $f): array
{
    $id = (int) $f['id'];
    $kids = Db::all('SELECT id, first_name, last_name, date_of_birth FROM children WHERE family_id = ? ORDER BY first_name', [$id]);
    $kin = $kids ? implode(',', array_map(fn($k) => (int) $k['id'], $kids)) : '0';
    $one = fn(string $sql, array $a = []) => (int) Db::value($sql, $a);
    return [
        'children' => $kids,
        'classes' => $one("SELECT COUNT(*) FROM enrolments WHERE family_id = ? OR child_id IN ($kin)", [$id]),
        'live' => $one("SELECT COUNT(*) FROM enrolments e JOIN programmes p ON p.id = e.programme_id WHERE (e.family_id = ? OR e.child_id IN ($kin)) AND p.status = 'live' AND e.status = 'active'", [$id]),
        'invoices' => $one("SELECT COUNT(*) FROM invoices WHERE family_id = ? AND status <> 'void'", [$id]),
        'unpaid' => $one("SELECT COUNT(*) FROM invoices WHERE family_id = ? AND status IN ('not_paid','part_paid')", [$id]),
        'calls' => $one('SELECT COUNT(*) FROM calls WHERE family_id = ?', [$id]),
        'notes' => $one("SELECT COUNT(*) FROM notes WHERE related_type = 'family' AND related_id = ?", [$id]),
        'camps' => $one('SELECT COUNT(*) FROM camp_bookings WHERE family_id = ?', [$id]),
    ];
}

/** GET /families/{id}/merge — pick the duplicate and compare the two records. */
function families_merge_form(int $id): void
{
    Auth::requireAdmin();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
    $other = null;
    $q = (string) input('other', '');
    if (($with = (int) input('with', 0)) && $with !== $id) {
        $other = Db::one('SELECT * FROM families WHERE id = ?', [$with]);
    } elseif ($q !== '') {
        $other = merge_find_family($q, $id);
        if (!$other) {
            flash('No other family found for "' . $q . '". Type a CS number, or # and the Ops number.', 'bad');
        }
    }
    render('families/merge', [
        'family' => $family,
        'other' => $other,
        'q' => $q,
        'dupes' => merge_possible_dupes($family),
        'sumA' => merge_summary($family),
        'sumB' => $other ? merge_summary($other) : null,
        'title' => 'Merge — ' . $family['name'],
    ]);
}

/** POST /families/{id}/merge */
function families_merge(int $id): void
{
    Auth::requireAdmin();
    $otherId = (int) input('other_id', 0);
    $keep = (int) input('keep', 0);
    $back = "/families/$id/merge?with=$otherId";
    if (!$otherId || $otherId === $id || !in_array($keep, [$id, $otherId], true)) {
        flash('Choose which record to keep.', 'bad');
        redirect($back);
    }
    if (strtoupper(trim((string) input('confirm_merge', ''))) !== 'MERGE') {
        flash('Nothing changed: type MERGE in the box to confirm.', 'bad');
        redirect($back);
    }
    $drop = $keep === $id ? $otherId : $id;
    try {
        $msg = merge_families($keep, $drop);
    } catch (Throwable $ex) {
        error_log("Family merge $drop into $keep: " . $ex->getMessage());
        flash('Merge stopped, nothing was changed: ' . mb_substr($ex->getMessage(), 0, 160), 'bad');
        redirect($back);
    }
    flash($msg);
    redirect("/families/$keep");
}

/** Copy the drop row's values into blank fields on the keep row. */
function merge_fill_blanks(string $table, array $keepRow, array $dropRow, array $skip): void
{
    $set = [];
    $args = [];
    foreach ($dropRow as $col => $val) {
        if (in_array($col, $skip, true) || !array_key_exists($col, $keepRow)) {
            continue;
        }
        $kv = $keepRow[$col];
        if (($kv === null || trim((string) $kv) === '') && $val !== null && trim((string) $val) !== '') {
            $set[] = "`$col` = ?";
            $args[] = $val;
        }
    }
    if ($set) {
        $args[] = (int) $keepRow['id'];
        Db::run("UPDATE `$table` SET " . implode(', ', $set) . ' WHERE id = ?', $args);
    }
}

/** Move one child's records onto another child (the same child entered twice). */
function merge_child(int $keepChild, int $dropChild, int $keepFam): void
{
    // Register marks: keep the kept child's mark when both were marked for the same session.
    Db::run('UPDATE IGNORE attendance SET child_id = ? WHERE child_id = ?', [$keepChild, $dropChild]);
    Db::run('DELETE FROM attendance WHERE child_id = ?', [$dropChild]);

    // Classes: the same class twice becomes one place, and anything pointing at the spare place follows it.
    $enrRefs = merge_tables_with('enrolment_id', ['enrolments']);
    foreach (Db::all('SELECT id, programme_id FROM enrolments WHERE child_id = ?', [$dropChild]) as $en) {
        $same = (int) Db::value('SELECT id FROM enrolments WHERE child_id = ? AND programme_id = ?', [$keepChild, $en['programme_id']]);
        if ($same) {
            foreach ($enrRefs as $t) {
                Db::run("UPDATE `$t` SET enrolment_id = ? WHERE enrolment_id = ?", [$same, $en['id']]);
            }
            Db::run('DELETE FROM enrolments WHERE id = ?', [$en['id']]);
        } else {
            Db::run('UPDATE enrolments SET child_id = ?, family_id = ? WHERE id = ?', [$keepChild, $keepFam, $en['id']]);
        }
    }

    foreach (merge_tables_with('child_id', ['children', 'attendance', 'enrolments']) as $t) {
        Db::run("UPDATE IGNORE `$t` SET child_id = ? WHERE child_id = ?", [$keepChild, $dropChild]);
        if ((int) Db::value("SELECT COUNT(*) FROM `$t` WHERE child_id = ?", [$dropChild])) {
            throw new RuntimeException("$t has records for both children that clash");
        }
    }
    foreach (['notes', 'tasks'] as $t) {
        Db::run("UPDATE $t SET related_id = ? WHERE related_type = 'child' AND related_id = ?", [$keepChild, $dropChild]);
    }
    Db::run("UPDATE IGNORE taggings SET related_id = ? WHERE related_type = 'child' AND related_id = ?", [$keepChild, $dropChild]);
    Db::run("DELETE FROM taggings WHERE related_type = 'child' AND related_id = ?", [$dropChild]);

    $k = Db::one('SELECT * FROM children WHERE id = ?', [$keepChild]);
    $d = Db::one('SELECT * FROM children WHERE id = ?', [$dropChild]);
    merge_fill_blanks('children', $k, $d, ['id', 'legacy_id', 'family_id', 'first_name', 'created_at', 'updated_at']);
    Db::run('DELETE FROM children WHERE id = ?', [$dropChild]);
}

/** Merge family $drop into family $keep. Returns a summary for the flash message. */
function merge_families(int $keep, int $drop): string
{
    $K = Db::one('SELECT * FROM families WHERE id = ?', [$keep]);
    $D = Db::one('SELECT * FROM families WHERE id = ?', [$drop]);
    if (!$K || !$D) {
        throw new RuntimeException('one of the records no longer exists');
    }
    $kKids = Db::all('SELECT * FROM children WHERE family_id = ?', [$keep]);
    $dKids = Db::all('SELECT * FROM children WHERE family_id = ?', [$drop]);
    $norm = fn($s) => mb_strtolower(trim((string) $s));

    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $combined = 0;
        $moved = 0;
        foreach ($dKids as $c) {
            $match = null;
            foreach ($kKids as $k) {
                $sameDob = !$k['date_of_birth'] || !$c['date_of_birth'] || $k['date_of_birth'] === $c['date_of_birth'];
                if ($norm($k['first_name']) === $norm($c['first_name']) && $sameDob) {
                    $match = $k;
                    break;
                }
            }
            if ($match) {
                merge_child((int) $match['id'], (int) $c['id'], $keep);
                $combined++;
            } else {
                Db::run('UPDATE children SET family_id = ? WHERE id = ?', [$keep, $c['id']]);
                $moved++;
            }
        }

        foreach (merge_tables_with('family_id', ['children']) as $t) {
            Db::run("UPDATE IGNORE `$t` SET family_id = ? WHERE family_id = ?", [$keep, $drop]);
            if ((int) Db::value("SELECT COUNT(*) FROM `$t` WHERE family_id = ?", [$drop])) {
                throw new RuntimeException("$t has records for both families that clash");
            }
        }
        foreach (['notes', 'tasks'] as $t) {
            Db::run("UPDATE $t SET related_id = ? WHERE related_type = 'family' AND related_id = ?", [$keep, $drop]);
        }
        Db::run("UPDATE IGNORE taggings SET related_id = ? WHERE related_type = 'family' AND related_id = ?", [$keep, $drop]);
        Db::run("DELETE FROM taggings WHERE related_type = 'family' AND related_id = ?", [$drop]);

        merge_fill_blanks('families', $K, $D, ['id', 'legacy_id', 'name', 'created_at', 'updated_at']);
        Db::run(
            'UPDATE families SET hot_lead = GREATEST(hot_lead, ?), created_at = LEAST(created_at, ?), updated_at = NOW() WHERE id = ?',
            [(int) $D['hot_lead'], $D['created_at'], $keep]
        );
        Db::run('DELETE FROM families WHERE id = ?', [$drop]);

        if ($D['legacy_id']) {
            tag_add('family', $keep, 'CS' . (int) $D['legacy_id']);
        }
        Db::insert('notes', [
            'related_type' => 'family',
            'related_id' => $keep,
            'user_id' => Auth::id(),
            'body' => 'Merged duplicate record ' . ($D['legacy_id'] ? 'CS' . (int) $D['legacy_id'] . ' ' : '') . '"' . $D['name'] . '" (Ops #' . $drop . ') into this one.',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('family_merged', 'family', $keep, ['dropped_id' => $drop, 'dropped_cs' => $D['legacy_id'], 'dropped_name' => $D['name'], 'children_combined' => $combined, 'children_moved' => $moved]);
    return 'Merged ' . ($D['legacy_id'] ? 'CS' . (int) $D['legacy_id'] : '#' . $drop) . ' into this record'
        . ($combined ? "; $combined matching " . ($combined === 1 ? 'child' : 'children') . ' combined' : '')
        . ($moved ? "; $moved " . ($moved === 1 ? 'child' : 'children') . ' moved across' : '') . '.';
}
