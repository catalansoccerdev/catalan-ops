<?php
declare(strict_types=1);

/*
 * Class check against 6B (19 Oct 2026).
 * Ops only ever ADDED class places from 6B uploads. A child moved between classes in 6B
 * before the final upload kept their old place in Ops, and their invoice stayed on the old class.
 * This lists every current place (made before the switch-over) that the child's final 6B class list
 * doesn't include, and lets staff end that place and move its invoice to the class 6B has them in.
 */

const CLASSCHECK_CUTOVER = '2026-10-17 00:00:00';

function cc_norm(string $s): string
{
    $s = html_entity_decode(html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return mb_strtolower(trim(preg_replace('/\s+/', ' ', str_replace(['‘', '’'], "'", $s))));
}

function cc_in_list(string $list, string $name): bool
{
    $l = ', ' . preg_replace('/\s*,\s*/', ', ', cc_norm($list)) . ', ';
    return str_contains($l, ', ' . cc_norm($name) . ', ');
}

/** Places in Ops that 6B no longer had, each with the classes 6B does have the child in and the invoices on the old class. */
function classcheck_rows(): array
{
    $places = Db::all(
        "SELECT e.id, e.child_id, e.programme_id, e.family_id, p.name AS programme, p.status AS pstatus,
                c.first_name, c.last_name, c.legacy_classes, COALESCE(e.family_id, c.family_id) AS fam, f.name AS family_name
         FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id
         LEFT JOIN families f ON f.id = COALESCE(e.family_id, c.family_id)
         WHERE e.status = 'active' AND e.trial = 0 AND p.archived = 0 AND p.status IN ('live','pending')
           AND p.legacy_id IS NOT NULL AND c.legacy_classes IS NOT NULL AND c.legacy_classes <> ''
           AND e.created_at < ?
         ORDER BY p.name, c.first_name",
        [CLASSCHECK_CUTOVER]
    );
    $rows = [];
    foreach ($places as $pl) {
        if (cc_in_list((string) $pl['legacy_classes'], (string) $pl['programme'])) {
            continue;
        }
        // Where 6B has them now: their other current places that ARE in the 6B list.
        $targets = array_values(array_filter(
            Db::all(
                "SELECT e.id, e.programme_id, p.name FROM enrolments e JOIN programmes p ON p.id = e.programme_id
                 WHERE e.child_id = ? AND e.id <> ? AND e.status = 'active' AND p.status IN ('live','pending') AND p.archived = 0",
                [$pl['child_id'], $pl['id']]
            ),
            fn($t) => cc_in_list((string) $pl['legacy_classes'], (string) $t['name'])
        ));
        $pl['targets'] = $targets;
        $pl['invoices'] = classcheck_invoices($pl);
        $rows[] = $pl;
    }
    return $rows;
}

/** Invoices for this place: linked to it, or on its class for its family with no place set. */
function classcheck_invoices(array $pl): array
{
    return Db::all(
        "SELECT id, total, paid_amount, status, issued_on FROM invoices
         WHERE status <> 'void' AND (enrolment_id = ? OR (enrolment_id IS NULL AND programme_id = ? AND family_id = ?
           AND NOT EXISTS (SELECT 1 FROM enrolments e2 JOIN children c2 ON c2.id = e2.child_id
                           WHERE e2.programme_id = ? AND e2.status = 'active' AND e2.id <> ? AND (e2.family_id = ? OR c2.family_id = ?))))
         ORDER BY issued_on",
        [$pl['id'], $pl['programme_id'], $pl['fam'], $pl['programme_id'], $pl['id'], $pl['fam'], $pl['fam']]
    );
}

/** GET /reports/class-check */
function report_class_check(): void
{
    Auth::require();
    $rows = classcheck_rows();
    render('reports/class_check', ['rows' => $rows, 'title' => 'Class check against 6B']);
}

/** POST /reports/class-check — fix the ticked places. */
function report_class_check_fix(): void
{
    Auth::require();
    $ids = array_map('intval', (array) ($_POST['fix'] ?? []));
    $targets = (array) ($_POST['target'] ?? []);
    if (!$ids) {
        flash('Tick the places to fix first.', 'bad');
        redirect('/reports/class-check');
    }
    $byId = [];
    foreach (classcheck_rows() as $r) {
        $byId[(int) $r['id']] = $r;
    }
    $today = date('Y-m-d');
    $ended = 0;
    $movedInv = 0;
    foreach ($ids as $eid) {
        $r = $byId[$eid] ?? null;
        if (!$r) {
            continue; // already fixed, or no longer a mismatch
        }
        $tid = (int) ($targets[$eid] ?? 0);
        $target = null;
        foreach ($r['targets'] as $t) {
            if ((int) $t['id'] === $tid) {
                $target = $t;
            }
        }
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            Db::run(
                "UPDATE enrolments SET status = 'left', left_on = ?, left_reason = ?, moved_to = ?, not_renewing = 0 WHERE id = ?",
                [$today, $target ? 'Moved to ' . $target['name'] . ' in 6B' : 'Not in this class in 6B', $target ? $target['programme_id'] : null, $eid]
            );
            $moved = [];
            if ($target) {
                foreach ($r['invoices'] as $inv) {
                    Db::run('UPDATE invoices SET programme_id = ?, enrolment_id = ?, updated_at = NOW() WHERE id = ?', [$target['programme_id'], $target['id'], $inv['id']]);
                    audit('invoice_updated', 'invoice', (int) $inv['id'], ['moved_class' => [(int) $r['programme_id'], (int) $target['programme_id']], 'via' => 'class check']);
                    $moved[] = (int) $inv['id'];
                }
            }
            Db::insert('notes', [
                'related_type' => 'child', 'related_id' => (int) $r['child_id'], 'user_id' => Auth::id(),
                'body' => 'Class check against 6B: left ' . $r['programme'] . ($target ? ', 6B has them in ' . $target['name'] : '') . '.'
                    . ($moved ? ' Invoice #' . implode(', #', $moved) . ' moved to ' . $target['name'] . '.' : ''),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        audit('left_class', 'enrolment', $eid, ['via' => 'class check', 'moved_to' => $target['programme_id'] ?? null, 'invoices' => $moved]);
        $ended++;
        $movedInv += count($moved);
    }
    flash("Fixed $ended " . ($ended === 1 ? 'place' : 'places') . " and moved $movedInv " . ($movedInv === 1 ? 'invoice' : 'invoices') . '.');
    redirect('/reports/class-check');
}
