<?php
declare(strict_types=1);

/*
 * Lapsing an account (22 Oct 2026). "Lapse this account" on a family page opens a short form, like Process sale:
 *   1. the lapsed status they end up on (Lapsed member / Live DD etc.)
 *   2. which Lapsed Members class (soft / medium / hard) each child goes into
 *   3. when the lapse takes effect (today, or a later date such as the end of term)
 *   4. why
 * Pressing "Lapse this account":
 *   - every place in an upcoming (pending) class is removed now, and its unpaid invoices with no payments are voided;
 *   - takes effect today: the children leave their live classes, go into the chosen Lapsed Members class and
 *     the family gets the chosen status;
 *   - takes effect later: the family becomes "Not Renewing" and the children stay in their live class, greyed out
 *     with a Not renewing icon. On the date (hourly cron) they leave it, go into the Lapsed Members class and the
 *     family gets the chosen status.
 * "Renewing after all" cancels a lapse that hasn't happened yet.
 */

function lapse_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS family_lapses (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        family_id INT UNSIGNED NOT NULL,
        effective_on DATE NOT NULL,
        to_status VARCHAR(80) NOT NULL,
        prev_status VARCHAR(80) NULL,
        classes TEXT NULL,
        reason VARCHAR(255) NULL,
        user_id INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        done_at DATETIME NULL,
        cancelled_at DATETIME NULL,
        INDEX idx_fl_family (family_id),
        INDEX idx_fl_due (done_at, cancelled_at, effective_on)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** A lapse that is booked but hasn't happened yet. */
function lapse_pending(int $fid): ?array
{
    lapse_table();
    return Db::one('SELECT * FROM family_lapses WHERE family_id = ? AND done_at IS NULL AND cancelled_at IS NULL ORDER BY id DESC LIMIT 1', [$fid]);
}

/** Active places in classes that haven't finished, for a family's children. kind = live | pending. */
function lapse_places(int $fid): array
{
    return Db::all(
        "SELECT e.id, e.child_id, e.family_id, e.not_renewing, e.trial, p.id AS programme_id, p.name AS programme, p.status AS programme_status,
                p.starts_on, p.ends_on, c.first_name
         FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id
         WHERE c.family_id = ? AND e.status = 'active' AND p.archived = 0 AND p.status IN ('live','pending')
           AND (p.ends_on IS NULL OR p.ends_on >= CURDATE()) AND p.name NOT LIKE '%laps%'
         ORDER BY c.first_name, p.status = 'live' DESC, p.starts_on",
        [$fid]
    );
}

/** Lapsed Members classes that can be chosen (not finished yet), newest term first. */
function lapse_classes(): array
{
    $rows = Db::all(
        "SELECT id, name, status, ends_on FROM programmes
         WHERE archived = 0 AND name LIKE '%laps%' AND (status IN ('live','pending') OR (status = 'complete' AND (ends_on IS NULL OR ends_on >= CURDATE())))
         ORDER BY ends_on IS NULL, ends_on, name"
    );
    if (!$rows) {
        $rows = Db::all("SELECT id, name, status, ends_on FROM programmes WHERE archived = 0 AND name LIKE '%laps%' ORDER BY id DESC LIMIT 12");
    }
    foreach ($rows as &$r) {
        $r['level'] = preg_match('/\b(soft|medium|hard)\b/i', $r['name'], $m) ? ucfirst(strtolower($m[1])) : (stripos($r['name'], 'paid') !== false ? 'Paid' : '');
    }
    return $rows;
}

/** The lapsed statuses from Admin → Customer statuses. */
function lapse_statuses(): array
{
    $out = array_values(array_filter(customer_statuses(), fn($s) => stripos($s, 'lapse') !== false));
    return $out ?: ['Lapsed Member'];
}

/** Best lapsed status for their current one: "Active Member / Live DD" → "Lapsed member / Live DD". */
function lapse_default_status(string $current, array $options): string
{
    $suffix = membership_suffix($current);
    foreach ($options as $o) {
        if (stripos($o, 'lapsed member') === 0 && $suffix !== '' && strcasecmp(membership_suffix($o), $suffix) === 0) {
            return $o;
        }
    }
    foreach ($options as $o) {
        if (strcasecmp($o, 'Lapsed Member') === 0) {
            return $o;
        }
    }
    return $options[0] ?? 'Lapsed Member';
}

/** Child ids whose current places are all marked not renewing: [child id => true]. */
function lapse_children_not_renewing(array $childIds): array
{
    $childIds = array_values(array_filter(array_map('intval', $childIds)));
    if (!$childIds) {
        return [];
    }
    $out = [];
    foreach (Db::all(
        "SELECT e.child_id, COUNT(*) AS n, SUM(e.not_renewing = 1) AS nr
         FROM enrolments e JOIN programmes p ON p.id = e.programme_id
         WHERE e.child_id IN (" . implode(',', $childIds) . ") AND e.status = 'active' AND e.trial = 0 AND p.archived = 0
           AND p.status IN ('live','pending') AND (p.ends_on IS NULL OR p.ends_on >= CURDATE())
         GROUP BY e.child_id"
    ) as $r) {
        if ((int) $r['n'] > 0 && (int) $r['nr'] === (int) $r['n']) {
            $out[(int) $r['child_id']] = true;
        }
    }
    return $out;
}

/** The "Not renewing" badge with its icon. */
function not_renewing_badge(?string $reason = null): string
{
    return ' <span class="badge nr-badge" title="Not renewing' . ($reason ? ': ' . e($reason) : '') . '">⏏ Not renewing</span>';
}

/** Take a place out of a class (status left). Voids its unpaid invoices with no payments when $void. Returns voided ids. */
function lapse_leave(array $place, string $on, string $why, bool $void): array
{
    Db::run("UPDATE enrolments SET status = 'left', left_on = ?, left_reason = ?, not_renewing = 0 WHERE id = ?", [$on, mb_substr($why, 0, 190), $place['id']]);
    $voided = [];
    if ($void && function_exists('enrolment_invoices')) {
        foreach (enrolment_invoices($place) as $inv) {
            $hasPayments = (float) $inv['paid_amount'] > 0 || Db::value('SELECT COUNT(*) FROM invoice_payments WHERE invoice_id = ?', [$inv['id']]);
            if ($inv['status'] !== 'void' && $inv['status'] !== 'paid' && !$hasPayments) {
                Db::run("UPDATE invoices SET status = 'void', updated_at = NOW() WHERE id = ?", [$inv['id']]);
                audit('invoice_voided', 'invoice', (int) $inv['id'], ['reason' => 'Lapsing: removed from ' . $place['programme'], 'was' => $inv['status'], 'enrolment_id' => (int) $place['id']]);
                $voided[] = (int) $inv['id'];
            }
        }
    }
    enrolment_note((int) $place['child_id'], 'Left ' . $place['programme'] . ' on ' . fdate($on) . ' (lapsing).' . ($voided ? ' Unpaid invoice #' . implode(', #', $voided) . ' voided.' : ''));
    return $voided;
}

/** Put a child in a Lapsed Members class (no invoice). */
function lapse_enrol(int $childId, int $familyId, int $programmeId): ?string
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
    enrolment_note($childId, 'Moved into ' . $p['name'] . ' (lapsed).');
    return $p['name'];
}

/** Carry out a booked lapse: leave live classes, join the Lapsed Members class, set the status. */
function lapse_apply(array $l): void
{
    $fid = (int) $l['family_id'];
    $on = min((string) $l['effective_on'], date('Y-m-d'));
    $why = 'Lapsed' . ($l['reason'] ? ' — ' . $l['reason'] : '');
    $done = [];
    foreach (lapse_places($fid) as $p) {
        if ($p['programme_status'] === 'live' || (string) $p['starts_on'] <= $on) {
            lapse_leave($p, $on, $why, false);
            $done[] = $p['first_name'] . ' left ' . $p['programme'];
        } else {
            lapse_leave($p, date('Y-m-d'), $why, true);
            $done[] = $p['first_name'] . ' removed from ' . $p['programme'];
        }
    }
    foreach ((array) json_decode((string) $l['classes'], true) as $cid => $pid) {
        if ((int) $pid > 0 && ($n = lapse_enrol((int) $cid, $fid, (int) $pid))) {
            $done[] = Db::value('SELECT first_name FROM children WHERE id = ?', [(int) $cid]) . ' into ' . $n;
        }
    }
    $from = (string) Db::value('SELECT membership_status FROM families WHERE id = ?', [$fid]);
    Db::run('UPDATE families SET membership_status = ?, updated_at = NOW() WHERE id = ?', [$l['to_status'], $fid]);
    Db::run('UPDATE family_lapses SET done_at = NOW() WHERE id = ?', [$l['id']]);
    Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'author_name' => 'Ops',
        'body' => 'LAPSED (from ' . fdate($l['effective_on']) . '): status ' . $from . ' → ' . $l['to_status'] . '.'
            . ($done ? ' ' . implode('; ', $done) . '.' : '')]);
    audit('family_lapsed', 'family', $fid, ['lapse_id' => (int) $l['id'], 'to' => $l['to_status']]);
}

/** Run every booked lapse whose date has come (hourly cron, and when a family page is opened). */
function lapse_run_due(?int $familyId = null): int
{
    lapse_table();
    $rows = Db::all(
        'SELECT * FROM family_lapses WHERE done_at IS NULL AND cancelled_at IS NULL AND effective_on <= CURDATE()' . ($familyId ? ' AND family_id = ' . (int) $familyId : '')
    );
    foreach ($rows as $l) {
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            lapse_apply($l);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            error_log('lapse_apply ' . $l['id'] . ': ' . $ex->getMessage());
        }
    }
    if ($familyId === null && function_exists('nr_run_due')) {
        try {
            nr_run_due();
        } catch (Throwable $ex) {
            error_log('nr_run_due: ' . $ex->getMessage());
        }
    }
    return count($rows);
}

/** GET /families/{id}/lapse */
function families_lapse(int $id): void
{
    Auth::require();
    lapse_table();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
    $children = Db::all('SELECT id, first_name, last_name, status FROM children WHERE family_id = ? ORDER BY first_name', [$id]);
    $places = lapse_places($id);
    $statuses = lapse_statuses();
    $termEnd = null;
    foreach ($places as $p) {
        if ($p['programme_status'] === 'live' && $p['ends_on'] && (!$termEnd || $p['ends_on'] > $termEnd)) {
            $termEnd = $p['ends_on'];
        }
    }
    render('families/lapse', [
        'family' => $family, 'children' => $children, 'places' => $places, 'statuses' => $statuses,
        'defaultStatus' => lapse_default_status((string) $family['membership_status'], $statuses),
        'classes' => lapse_classes(), 'termEnd' => $termEnd, 'pending' => lapse_pending($id),
        'prefill' => function_exists('lr_lapse_prefill') ? lr_lapse_prefill($id) : [],
        'title' => 'Lapse — ' . $family['name'],
    ]);
}

/** POST /families/{id}/lapse */
function families_lapse_save(int $id): void
{
    Auth::require();
    lapse_table();
    $family = Db::one('SELECT id, name, membership_status FROM families WHERE id = ?', [$id]) ?? not_found();
    $back = "/families/$id";
    $statuses = lapse_statuses();
    $to = (string) input('status', '');
    if (!in_array($to, $statuses, true)) {
        flash('Choose the lapsed status.', 'bad');
        redirect("/families/$id/lapse");
    }
    $on = (string) input('effective_on', date('Y-m-d'));
    if (!valid_date($on)) {
        flash('Pick the date the lapse takes effect.', 'bad');
        redirect("/families/$id/lapse");
    }
    $okClasses = array_map('intval', array_column(lapse_classes(), 'id'));
    $kids = array_map('intval', array_column(Db::all('SELECT id FROM children WHERE family_id = ?', [$id]), 'id'));
    $classes = [];
    foreach ((array) input('lapse_class', []) as $cid => $pid) {
        if (in_array((int) $cid, $kids, true) && in_array((int) $pid, $okClasses, true)) {
            $classes[(int) $cid] = (int) $pid;
        }
    }
    $reason = reason_input(NOT_RENEWING_REASONS);
    $from = (string) $family['membership_status'];
    $me = (string) Db::value('SELECT name FROM users WHERE id = ?', [Auth::id()]) ?: 'Ops';
    $now = $on <= date('Y-m-d');
    $places = lapse_places($id);
    // Only some classes ticked: lapse just those and keep the account's status (10 Nov 2026, lapsepartial.php)
    if (function_exists('lapse_partial_pick') && ($chosen = lapse_partial_pick($id, $places)) !== null) {
        lapse_partial_save($id, $family, $places, $chosen, $classes, $on, (string) $reason, $me);
    }

    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        Db::run('UPDATE family_lapses SET cancelled_at = NOW() WHERE family_id = ? AND done_at IS NULL AND cancelled_at IS NULL', [$id]);
        $lid = Db::insert('family_lapses', ['family_id' => $id, 'effective_on' => $on, 'to_status' => $to, 'prev_status' => mb_substr($from, 0, 80),
            'classes' => json_encode($classes), 'reason' => $reason, 'user_id' => Auth::id()]);
        $lines = [];
        // Next term's classes go now, whatever the date
        $voided = [];
        foreach ($places as $p) {
            if ($p['programme_status'] === 'pending' && (!$p['starts_on'] || $p['starts_on'] > date('Y-m-d'))) {
                $voided = array_merge($voided, lapse_leave($p, date('Y-m-d'), 'Lapsing' . ($reason ? ' — ' . $reason : ''), true));
                $lines[] = $p['first_name'] . ' removed from ' . $p['programme'];
            }
        }
        if ($now) {
            lapse_apply(Db::one('SELECT * FROM family_lapses WHERE id = ?', [$lid]) + []);
        } else {
            foreach (lapse_places($id) as $p) {
                if (!(int) $p['not_renewing']) {
                    Db::run('UPDATE enrolments SET not_renewing = 1, not_renewing_reason = ?, not_renewing_on = ? WHERE id = ?', [$reason ?: 'Lapsing', date('Y-m-d'), $p['id']]);
                    enrolment_note((int) $p['child_id'], 'Not renewing: lapsing from ' . fdate($on) . ($reason ? ' (' . $reason . ')' : '') . '. Stays in ' . $p['programme'] . ' until then.');
                }
                $lines[] = $p['first_name'] . ' stays in ' . $p['programme'] . ' until ' . fdate($on);
            }
            // In the Lapsed Members class straight away; they keep their current class until the date (3 Nov 2026)
            foreach ($classes as $cid => $pid) {
                if (function_exists('nr_join_lapsed')) {
                    nr_join_lapsed((int) $cid, $id, (int) $pid, date('Y-m-d', strtotime($on . ' -1 day')));
                }
            }
            $nr = stripos($from, 'not renewing') === 0 ? $from : membership_with('Not Renewing', $from);
            Db::run('UPDATE families SET membership_status = ?, updated_at = NOW() WHERE id = ?', [$nr, $id]);
        }
        $cn = [];
        foreach ($classes as $cid => $pid) {
            $cn[] = Db::value('SELECT first_name FROM children WHERE id = ?', [$cid]) . ' → ' . Db::value('SELECT name FROM programmes WHERE id = ?', [$pid]);
        }
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $id, 'user_id' => Auth::id(),
            'body' => "LAPSE booked by $me" . ($reason ? " ($reason)" : '') . '. Takes effect ' . ($now ? 'now' : 'on ' . fdate($on)) . ". Status $from → $to"
                . ($now ? '' : ' (Not Renewing until then)') . '.'
                . ($cn ? ' Lapsed class: ' . implode(', ', $cn) . '.' : ' No Lapsed Members class chosen.')
                . ($lines ? ' ' . implode('; ', $lines) . '.' : '')
                . ($voided ? ' Unpaid invoice #' . implode(', #', $voided) . ' voided.' : '')]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    if (function_exists('lr_after_lapse')) {
        lr_cancel("family_id = ? AND source = 'lapse' AND source_id <> ?", [$id, (int) $lid], 'Lapse booked again');
        lr_after_lapse($id, (int) $lid, $places, (string) $reason, $on);
    }
    audit('family_lapse_booked', 'family', $id, ['from' => $from, 'to' => $to, 'on' => $on, 'classes' => $classes, 'reason' => $reason]);
    flash($now
        ? $family['name'] . " has lapsed: status is now $to." . ($cn ? ' ' . implode(', ', $cn) . '.' : '')
        : $family['name'] . ' is marked Not Renewing and lapses on ' . fdate($on) . ". The children stay in their class until then, then move to their Lapsed Members class and the status becomes $to.");
    redirect($back);
}

/** POST /families/{id}/not-renewing with on=0 — renewing after all: cancel a booked lapse and clear the not-renewing marks. */
function families_not_renewing(int $id): void
{
    Auth::require();
    lapse_table();
    $family = Db::one('SELECT id, name, membership_status FROM families WHERE id = ?', [$id]) ?? not_found();
    if (input('on', '0') !== '0') {
        redirect("/families/$id/lapse");
    }
    $from = (string) $family['membership_status'];
    $l = lapse_pending($id);
    $prev = (string) ($l['prev_status'] ?? '');
    $to = $prev !== '' && stripos($prev, 'not renewing') !== 0 && stripos($prev, 'lapse') === false ? $prev : membership_with('Active Member', $from);
    $me = (string) Db::value('SELECT name FROM users WHERE id = ?', [Auth::id()]) ?: 'Ops';
    $n = 0;
    foreach (lapse_places($id) as $p) {
        if ((int) $p['not_renewing']) {
            Db::run('UPDATE enrolments SET not_renewing = 0, not_renewing_reason = NULL, not_renewing_on = NULL WHERE id = ?', [$p['id']]);
            enrolment_note((int) $p['child_id'], 'Now renewing ' . $p['programme'] . ' after all.');
            $n++;
        }
    }
    if ($l && function_exists('nr_leave_lapsed')) {
        foreach ((array) json_decode((string) $l['classes'], true) as $cid => $pid) {
            nr_leave_lapsed((int) $cid, (int) $pid, substr((string) $l['created_at'], 0, 10));
        }
    }
    Db::run('UPDATE family_lapses SET cancelled_at = NOW() WHERE family_id = ? AND done_at IS NULL AND cancelled_at IS NULL', [$id]);
    Db::run('UPDATE families SET membership_status = ?, updated_at = NOW() WHERE id = ?', [$to, $id]);
    Db::insert('notes', ['related_type' => 'family', 'related_id' => $id, 'user_id' => Auth::id(),
        'body' => "Renewing after all (set by $me): " . ($l ? 'lapse booked for ' . fdate($l['effective_on']) . ' cancelled; ' : '') . "status $from → $to"
            . ($n ? "; $n class place" . ($n === 1 ? '' : 's') . ' renewing again' : '') . '.']);
    if (function_exists('lr_cancel')) {
        lr_cancel("family_id = ? AND source IN ('lapse', 'not_renewing', 'class_lapse') AND (effective_on IS NULL OR effective_on >= CURDATE())", [$id], 'Renewing after all');
    }
    audit('family_renewing_again', 'family', $id, ['from' => $from, 'to' => $to, 'places' => $n]);
    flash($family['name'] . " is renewing after all. Status is back to $to." . ($l ? ' Any next-term classes they were taken out of need adding back.' : ''));
    redirect("/families/$id");
}
