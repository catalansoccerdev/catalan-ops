<?php
declare(strict_types=1);

/*
 * Not renewing, child by child (3 Nov 2026).
 *   - A not-renewing child stays in their class and in this term's numbers until their last session.
 *   - Each not-renewing place has a last session date (enrolments.not_renewing_until; blank = the class's end date)
 *     and optionally the Lapsed Members class to move into (enrolments.not_renewing_to).
 *   - The day after the last session (run with the lapse job, see lapse_run_due) the child leaves the class, which frees
 *     the space, and moves into the chosen Lapsed Members class. Family statuses follow the existing daily check.
 *   - Places belonging to a family lapse that's booked are left to that lapse.
 */

function nr_ready(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $cols = array_column(Db::all('SHOW COLUMNS FROM enrolments'), 'Field');
    if (!in_array('not_renewing_until', $cols, true)) {
        Db::run('ALTER TABLE enrolments ADD COLUMN not_renewing_until DATE NULL');
    }
    if (!in_array('not_renewing_to', $cols, true)) {
        Db::run('ALTER TABLE enrolments ADD COLUMN not_renewing_to INT UNSIGNED NULL');
    }
    $ready = true;
}

/** Last session date posted from a form: a valid date, not after the class ends; null = end of term. */
function nr_until_input(?string $endsOn): ?string
{
    $d = (string) input('last_session', '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !strtotime($d)) {
        return null;
    }
    if ($endsOn && $d >= $endsOn) {
        return null;
    }
    return $d;
}

/** Lapsed Members class chosen on a form, if it's one that can be chosen. */
function nr_to_input(): ?int
{
    $to = (int) input('lapse_to', 0);
    if ($to <= 0 || !function_exists('lapse_classes')) {
        return null;
    }
    return in_array($to, array_map('intval', array_column(lapse_classes(), 'id')), true) ? $to : null;
}

/** Take not-renewing children off their class after their last session. Returns how many places were closed. */
function nr_run_due(): int
{
    nr_ready();
    if (function_exists('lapse_table')) {
        lapse_table();
    }
    $rows = Db::all(
        "SELECT e.id, e.child_id, e.family_id, e.not_renewing_reason, e.not_renewing_until, e.not_renewing_to, p.name AS programme, p.ends_on,
                c.family_id AS child_family
         FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id
         WHERE e.status = 'active' AND e.not_renewing = 1 AND p.name NOT LIKE '%laps%'
           AND COALESCE(e.not_renewing_until, p.ends_on) IS NOT NULL AND COALESCE(e.not_renewing_until, p.ends_on) < CURDATE()
           AND NOT EXISTS (SELECT 1 FROM family_lapses l WHERE l.family_id = c.family_id AND l.done_at IS NULL AND l.cancelled_at IS NULL)
         LIMIT 200"
    );
    $n = 0;
    foreach ($rows as $r) {
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $on = (string) ($r['not_renewing_until'] ?: $r['ends_on']);
            lapse_leave(['id' => (int) $r['id'], 'child_id' => (int) $r['child_id'], 'family_id' => $r['family_id'], 'programme' => $r['programme']],
                $on, 'Not renewing' . ($r['not_renewing_reason'] ? ' — ' . $r['not_renewing_reason'] : ''), false);
            if ((int) $r['not_renewing_to'] > 0) {
                lapse_enrol((int) $r['child_id'], (int) $r['child_family'], (int) $r['not_renewing_to']);
            }
            $pdo->commit();
            audit('not_renewing_done', 'enrolment', (int) $r['id'], ['child_id' => (int) $r['child_id'], 'last_session' => $on]);
            $n++;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            error_log('nr_run_due ' . $r['id'] . ': ' . $ex->getMessage());
        }
    }
    return $n;
}

/**
 * Put a lapsing child in a Lapsed Members class straight away (3 Nov 2026). They keep their current class until
 * their last session, so for a while they're in both; member numbers leave Lapsed Members classes out so they
 * only count once.
 */
function nr_join_lapsed(int $childId, int $familyId, int $programmeId, ?string $until = null): ?string
{
    $p = Db::one('SELECT id, name FROM programmes WHERE id = ?', [$programmeId]);
    if (!$p) {
        return null;
    }
    $ex = Db::one('SELECT id, status FROM enrolments WHERE programme_id = ? AND child_id = ?', [$programmeId, $childId]);
    if ($ex && $ex['status'] === 'active') {
        return $p['name'];
    }
    if ($ex) {
        Db::run("UPDATE enrolments SET status = 'active', left_on = NULL, left_reason = NULL, moved_to = NULL, not_renewing = 0,
                 not_renewing_reason = NULL, not_renewing_on = NULL, trial = 0, joined_on = ? WHERE id = ?", [date('Y-m-d'), $ex['id']]);
    } else {
        Db::insert('enrolments', ['programme_id' => $programmeId, 'child_id' => $childId, 'family_id' => $familyId ?: null,
            'status' => 'active', 'joined_on' => date('Y-m-d'), 'trial' => 0]);
    }
    enrolment_note($childId, 'Added to ' . $p['name'] . ' (lapsing). Still attends their current class' . ($until ? ' until ' . fdate($until) : ' until the end of term') . '.');
    return $p['name'];
}

/** Undo nr_join_lapsed when they renew after all: take them back out of the Lapsed Members class if it was added since $since. */
function nr_leave_lapsed(int $childId, int $programmeId, string $since): bool
{
    $n = Db::run("UPDATE enrolments SET status = 'left', left_on = CURDATE(), left_reason = 'Renewing after all'
                  WHERE child_id = ? AND programme_id = ? AND status = 'active' AND joined_on >= ?", [$childId, $programmeId, $since]);
    return (bool) (is_object($n) ? $n->rowCount() : $n);
}

/** Children in (or booked into) a Lapsed Members class who are still attending a current class. */
function nr_incoming(int $programmeId): array
{
    nr_ready();
    return array_map(fn($r) => ['child_id' => (int) $r['child_id'], 'child' => trim($r['first_name'] . ' ' . ($r['last_name'] ?? '')),
        'family_id' => (int) $r['family_id'], 'family' => (string) $r['family'], 'effective_on' => date('Y-m-d', strtotime(($r['until'] ?: date('Y-m-d')) . ' +1 day')),
        'last_session' => $r['until'], 'reason' => $r['not_renewing_reason'], 'booked_on' => $r['not_renewing_on'], 'from' => [$r['programme']]],
        Db::all(
            "SELECT e.child_id, c.first_name, c.last_name, c.family_id, f.name AS family, e.not_renewing_reason, e.not_renewing_on,
                    COALESCE(e.not_renewing_until, p.ends_on) AS until, p.name AS programme
             FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id LEFT JOIN families f ON f.id = c.family_id
             WHERE e.status = 'active' AND e.not_renewing = 1 AND p.name NOT LIKE '%laps%' AND p.archived = 0 AND p.status IN ('live','pending')
               AND (e.not_renewing_to = ? OR EXISTS (SELECT 1 FROM enrolments x WHERE x.child_id = e.child_id AND x.programme_id = ? AND x.status = 'active'))
             ORDER BY until, c.first_name",
            [$programmeId, $programmeId]
        ));
}

/** Every child not renewing a live class this term (child by child), for the Lapses report. */
function nr_report_rows(): array
{
    nr_ready();
    return Db::all(
        "SELECT e.id, e.child_id, c.first_name, c.last_name, c.family_id, f.name AS family, f.legacy_id, f.membership_status,
                p.name AS programme, COALESCE(e.not_renewing_until, p.ends_on) AS last_session, e.not_renewing_reason, e.not_renewing_on,
                (SELECT name FROM programmes WHERE id = e.not_renewing_to) AS lapse_to,
                (SELECT GROUP_CONCAT(p2.name SEPARATOR ', ') FROM enrolments e2 JOIN programmes p2 ON p2.id = e2.programme_id
                  WHERE e2.child_id = e.child_id AND e2.status = 'active' AND p2.name LIKE '%laps%') AS already_in
         FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id LEFT JOIN families f ON f.id = c.family_id
         WHERE e.status = 'active' AND e.not_renewing = 1 AND p.archived = 0 AND p.status IN ('live','pending') AND p.name NOT LIKE '%laps%'
         ORDER BY last_session, f.name, c.first_name"
    );
}
