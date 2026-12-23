<?php
declare(strict_types=1);

/* A child's place in a class: enrol, move to another class, remove, and "not renewing next term". */

// The same reasons as the parent account's Leaving, plus staff-only ones (23 Dec 2026, leavereasons.php LR_REASONS)
const NOT_RENEWING_REASONS = ['Cost', "Day or time doesn't suit", 'Needs a break', 'Not enjoying it', 'Joined a club team', 'Doing another activity',
    'Wants more of a challenge', 'Friends have left', 'Injury or illness', 'Moving away', "Didn't say", 'Other'];
const LEAVING_REASONS = ['Cost', "Day or time doesn't suit", 'Needs a break', 'Not enjoying it', 'Joined a club team', 'Doing another activity',
    'Wants more of a challenge', 'Friends have left', 'Injury or illness', 'Moving away', "Didn't say", 'Joined by mistake', 'Failed trial', 'Other'];

function enrolment_or_404(int $id): array
{
    return Db::one(
        "SELECT e.*, p.name AS programme, p.price, c.first_name, c.last_name, c.family_id AS child_family
         FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id
         WHERE e.id = ?",
        [$id]
    ) ?? not_found();
}

function child_name(array $e): string
{
    return trim($e['first_name'] . ' ' . $e['last_name']);
}

/** Record what happened on the child's notes so the history is visible on their page. */
function enrolment_note(int $childId, string $text): void
{
    Db::insert('notes', ['related_type' => 'child', 'related_id' => $childId, 'body' => $text, 'user_id' => Auth::id()]);
    // The same note on the family's Comms record, so class changes, swaps and lapses show on the account.
    $c = Db::one('SELECT first_name, family_id FROM children WHERE id = ?', [$childId]);
    if ($c && $c['family_id']) {
        $into = '';
        if (preg_match('/moved from .+ to (.+?) on /i', $text, $m) || preg_match('/^enrolled in (.+?)(\.| on |$)/i', $text, $m)) {
            $into = $m[1];
        }
        $label = '';
        if (stripos($into, 'paid lapse') !== false) {
            $label = 'PAID LAPSE: ';
        } elseif (stripos($into, 'lapse') !== false) {
            $label = 'LAPSED: ';
        }
        Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $c['family_id'],
            'body' => $label . $c['first_name'] . ' ' . lcfirst($text), 'user_id' => Auth::id()]);
    }
}

/** Pick a reason from the list, or the "other" text. */
function reason_input(array $allowed): ?string
{
    $r = (string) input('reason', '');
    $other = mb_substr((string) input('reason_other', ''), 0, 200);
    if ($r === 'Other' || $r === '') {
        return $other !== '' ? $other : ($r ?: null);
    }
    return in_array($r, $allowed, true) ? $r . ($other !== '' ? ' — ' . $other : '') : null;
}

/** Invoices for this place in the class. Falls back to family + class when the invoice wasn't linked to the enrolment. */
function enrolment_invoices(array $e): array
{
    $rows = Db::all("SELECT * FROM invoices WHERE enrolment_id = ?", [$e['id']]);
    if ($rows || !$e['family_id']) {
        return $rows;
    }
    $siblings = (int) Db::value('SELECT COUNT(*) FROM enrolments WHERE programme_id = ? AND family_id = ?', [$e['programme_id'], $e['family_id']]);
    if ($siblings !== 1) {
        return []; // two children from the family in the class: can't tell whose invoice it is
    }
    return Db::all("SELECT * FROM invoices WHERE enrolment_id IS NULL AND programme_id = ? AND family_id = ?", [$e['programme_id'], $e['family_id']]);
}

function back_to_child(array $e): never
{
    if (function_exists('fam_back') && ($fb = fam_back('')) !== '') {
        redirect($fb);
    }
    redirect('/children/' . (int) $e['child_id'] . '#classes');
}

/* ---------- Enrol an existing child ---------- */

function children_enrol(int $childId): void
{
    Auth::require();
    $child = Db::one('SELECT c.*, f.dd_status FROM children c LEFT JOIN families f ON f.id = c.family_id WHERE c.id = ?', [$childId]) ?? not_found();
    $programme = Db::one("SELECT * FROM programmes WHERE id = ? AND archived = 0 AND (status IN ('live','pending')
        OR (status = 'complete' AND name LIKE '%lapse%' AND (ends_on IS NULL OR ends_on >= CURDATE())) OR id IN (" . nm_ids_sql() . "))", [(int) input('programme_id', 0)]);
    if (!$programme) {
        flash('Pick a live or upcoming class.', 'bad');
        redirect(function_exists('fam_back') ? fam_back("/children/$childId#classes") : "/children/$childId#classes");
    }
    $existing = Db::one('SELECT * FROM enrolments WHERE programme_id = ? AND child_id = ?', [$programme['id'], $childId]);
    if ($existing && $existing['status'] === 'active') {
        flash($child['first_name'] . ' is already in ' . $programme['name'] . '.', 'bad');
        redirect(function_exists('fam_back') ? fam_back("/children/$childId#classes") : "/children/$childId#classes");
    }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        if ($existing) {
            Db::run("UPDATE enrolments SET status = 'active', left_on = NULL, left_reason = NULL, moved_to = NULL, not_renewing = 0,
                     not_renewing_reason = NULL, not_renewing_on = NULL, joined_on = ? WHERE id = ?", [date('Y-m-d'), $existing['id']]);
            $enrolmentId = (int) $existing['id'];
        } else {
            $enrolmentId = Db::insert('enrolments', ['programme_id' => $programme['id'], 'child_id' => $childId,
                'family_id' => $child['family_id'], 'status' => 'active', 'joined_on' => date('Y-m-d'), 'trial' => input('trial') === '1' ? 1 : 0]);
        }
        $trial = input('trial') === '1';
        $tOn = (string) input('trial_on', '');
        Db::run('UPDATE enrolments SET trial = ?, trial_on = ? WHERE id = ?', [$trial ? 1 : 0, $trial && valid_date($tOn) ? $tOn : null, $enrolmentId]);
        $invoiceId = null;
        $amount = enrol_invoice_amount($programme);
        if (!$trial && !nm_is($programme) && input('raise_invoice') === '1' && $amount !== null && $amount > 0 && $child['family_id']) {
            $invoiceId = invoice_create(['family_id' => $child['family_id'], 'programme_id' => $programme['id'], 'enrolment_id' => $enrolmentId,
                'description' => null, 'total' => $amount, 'method' => $child['dd_status'] === 'DD' ? 'DIRECT_DEBIT' : null,
                'issued_on' => date('Y-m-d'), 'notes' => enrol_invoice_note($programme, $amount)]);
        }
        enrolment_note($childId, ($trial ? 'Trial booked in ' : 'Enrolled in ') . $programme['name'] . ($trial && valid_date($tOn) ? ' on ' . fdate($tOn) : '') . '.');
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('enrolled', 'child', $childId, ['programme_id' => (int) $programme['id'], 'invoice_id' => $invoiceId]);
    flash($child['first_name'] . ($trial ? ' booked into ' . $programme['name'] . ' as a trialist.' : ' enrolled in ' . $programme['name'] . '.') . ($invoiceId ? ' Invoice raised for ' . money($amount) . '.' : ''));
    redirect(function_exists('fam_back') ? fam_back("/children/$childId#classes") : "/children/$childId#classes");
}


/** Red/amber "TRIALIST" badge for a trial place. */
function trial_badge(array $e): string
{
    if (empty($e['trial'])) {
        return '';
    }
    $on = $e['trial_on'] ?? null;
    $late = $on && $on < date('Y-m-d', strtotime('-7 days'));
    return '<span class="badge ' . ($late ? 'bad' : 'warn') . '" title="' . ($late ? 'Trial was over a week ago: make them a member or remove them' : 'Trial place: counts towards the class limit') . '">TRIALIST' . ($on ? ' · ' . e(date('j M', strtotime($on))) : '') . '</span>';
}

/** POST /enrolments/{id}/convert — a trialist joins: full member, optional term invoice. */
function enrolments_convert(int $id): void
{
    Auth::require();
    $e = enrolment_or_404($id);
    if ($e['status'] !== 'active' || empty($e['trial'])) {
        flash('That place isn\'t a trial.', 'bad');
        back_to_child($e);
    }
    $programme = Db::one('SELECT * FROM programmes WHERE id = ?', [$e['programme_id']]);
    $fid = (int) ($e['family_id'] ?: $e['child_family']);
    Db::run('UPDATE enrolments SET trial = 0, joined_on = ? WHERE id = ?', [date('Y-m-d'), $id]);
    $invoiceId = null;
    $amount = enrol_invoice_amount($programme);
    if (input('raise_invoice') === '1' && $amount !== null && $amount > 0 && $fid) {
        $dd = Db::value('SELECT dd_status FROM families WHERE id = ?', [$fid]);
        $invoiceId = invoice_create(['family_id' => $fid, 'programme_id' => $programme['id'], 'enrolment_id' => $id, 'description' => null,
            'total' => $amount, 'method' => $dd === 'DD' ? 'DIRECT_DEBIT' : null, 'issued_on' => date('Y-m-d'), 'notes' => enrol_invoice_note($programme, $amount)]);
    }
    if ($fid && function_exists('cs_auto_on') && cs_auto_on()) {
        cs_assign($fid);
    }
    enrolment_note((int) $e['child_id'], 'Trial converted: now a member of ' . $e['programme'] . '.');
    audit('trial_converted', 'enrolment', $id, ['invoice_id' => $invoiceId]);
    try {
        membership_sync_child((int) $e['child_id']);
    } catch (Throwable $ex) {
        error_log('membership sync: ' . $ex);
    }
    flash(child_name($e) . ' is now a full member of ' . $e['programme'] . '.' . ($invoiceId ? ' Invoice raised for ' . money($amount) . '.' : ''));
    back_to_child($e);
}

/* ---------- Not renewing ---------- */

function enrolments_not_renewing(int $id): void
{
    Auth::require();
    $e = enrolment_or_404($id);
    if (input('on', '1') === '0') {
        $nrPrev = Db::one('SELECT not_renewing_to, not_renewing_on FROM enrolments WHERE id = ?', [$id]);
        if ($nrPrev && (int) $nrPrev['not_renewing_to'] > 0 && function_exists('nr_leave_lapsed')) {
            nr_leave_lapsed((int) $e['child_id'], (int) $nrPrev['not_renewing_to'], (string) ($nrPrev['not_renewing_on'] ?: date('Y-m-d')));
        }
        Db::run('UPDATE enrolments SET not_renewing = 0, not_renewing_reason = NULL, not_renewing_on = NULL, not_renewing_until = NULL, not_renewing_to = NULL WHERE id = ?', [$id]);
        enrolment_note((int) $e['child_id'], 'Now renewing ' . $e['programme'] . ' after all.');
        if (function_exists('lr_cancel')) {
            lr_cancel("enrolment_id = ? AND source IN ('not_renewing', 'class_lapse', 'lapse')", [$id], 'Renewing after all');
        }
        audit('renewing_again', 'enrolment', $id, ['child_id' => (int) $e['child_id']]);
        $ms = membership_sync_child((int) $e['child_id']);
        flash(child_name($e) . ' is renewing after all.' . ($ms ? ' Family status is back to ' . $ms . '.' : ''));
        back_to_child($e);
    }
    if ($e['status'] !== 'active') {
        flash('They have already left that class.', 'bad');
        back_to_child($e);
    }
    $reason = reason_input(NOT_RENEWING_REASONS);
    if (function_exists('nr_ready')) {
        nr_ready();
    }
    $until = function_exists('nr_until_input') ? nr_until_input((string) Db::value('SELECT p.ends_on FROM enrolments x JOIN programmes p ON p.id = x.programme_id WHERE x.id = ?', [$id])) : null;
    $to = function_exists('nr_to_input') ? nr_to_input() : null;
    Db::run('UPDATE enrolments SET not_renewing = 1, not_renewing_reason = ?, not_renewing_on = ?, not_renewing_until = ?, not_renewing_to = ? WHERE id = ?', [$reason, date('Y-m-d'), $until, $to, $id]);
    $lastTxt = $until ? 'their last session on ' . fdate($until) : 'the end of this term';
    if ($to && function_exists('nr_join_lapsed')) {
        nr_join_lapsed((int) $e['child_id'], (int) Db::value('SELECT family_id FROM children WHERE id = ?', [(int) $e['child_id']]), $to, $until);
    }
    enrolment_note((int) $e['child_id'], 'Not renewing ' . $e['programme'] . ' next term' . ($reason ? ' (' . $reason . ')' : '') . '. Stays in the class until ' . $lastTxt . '.');
    if (function_exists('lr_after_not_renewing')) {
        lr_after_not_renewing($e, $reason, $until);
    }
    audit('not_renewing', 'enrolment', $id, ['child_id' => (int) $e['child_id'], 'reason' => $reason]);
    $ms = membership_sync_child((int) $e['child_id']);
    flash(child_name($e) . ' marked as not renewing. They stay in ' . $e['programme'] . ' until ' . $lastTxt . ', then comes off it' . ($to ? '. They\'re in ' . Db::value('SELECT name FROM programmes WHERE id = ?', [$to]) . ' from today' : '') . '. They won\'t be carried into next term.' . ($ms ? ' Family status changed to ' . $ms . ': it becomes Lapsed Member when their classes end.' : ''));
    back_to_child($e);
}

/* ---------- Remove from a class ---------- */

function enrolments_remove(int $id): void
{
    Auth::require();
    $e = enrolment_or_404($id);
    if ($e['status'] !== 'active') {
        flash('They have already left that class.', 'bad');
        back_to_child($e);
    }
    $date = (string) input('left_on', date('Y-m-d'));
    if (!valid_date($date)) {
        flash('Pick the date they left.', 'bad');
        back_to_child($e);
    }
    $reason = reason_input(LEAVING_REASONS);
    $voided = [];
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        Db::run("UPDATE enrolments SET status = 'left', left_on = ?, left_reason = ?, not_renewing = 0 WHERE id = ?", [$date, $reason, $id]);
        if (input('void_invoice') === '1') {
            foreach (enrolment_invoices($e) as $inv) {
                $hasPayments = (float) $inv['paid_amount'] > 0 || Db::value('SELECT COUNT(*) FROM invoice_payments WHERE invoice_id = ?', [$inv['id']]);
                if ($inv['status'] !== 'void' && !$hasPayments) {
                    Db::run("UPDATE invoices SET status = 'void', updated_at = NOW() WHERE id = ?", [$inv['id']]);
                    audit('invoice_voided', 'invoice', (int) $inv['id'], ['reason' => 'Left the class on ' . fdate($date), 'was' => $inv['status'], 'enrolment_id' => $id]);
                    $voided[] = (int) $inv['id'];
                }
            }
        }
        enrolment_note((int) $e['child_id'], 'Left ' . $e['programme'] . ' on ' . fdate($date) . ($reason ? ' (' . $reason . ')' : '') . '.'
            . ($voided ? ' Unpaid invoice #' . implode(', #', $voided) . ' voided.' : ''));
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    if (function_exists('lr_after_left_class')) {
        lr_after_left_class($e, $reason, $date);
    }
    audit('left_class', 'enrolment', $id, ['child_id' => (int) $e['child_id'], 'left_on' => $date, 'reason' => $reason, 'voided' => $voided]);
    $paidNote = '';
    if (input('void_invoice') === '1' && !$voided && enrolment_invoices($e)) {
        $paidNote = ' Their invoice has payments on it so it was left alone — refund or credit it from the invoice if needed.';
    }
    flash(child_name($e) . ' removed from ' . $e['programme'] . '.' . ($voided ? ' Unpaid invoice voided.' : '') . $paidNote);
    back_to_child($e);
}

/** Put a child back in a class they left. */
function enrolments_rejoin(int $id): void
{
    Auth::require();
    $e = enrolment_or_404($id);
    Db::run("UPDATE enrolments SET status = 'active', left_on = NULL, left_reason = NULL, moved_to = NULL WHERE id = ?", [$id]);
    enrolment_note((int) $e['child_id'], 'Back in ' . $e['programme'] . '.');
    if (function_exists('lr_cancel')) {
        lr_cancel('enrolment_id = ?', [$id], 'Back in the class');
    }
    audit('rejoined_class', 'enrolment', $id, ['child_id' => (int) $e['child_id']]);
    flash(child_name($e) . ' is back in ' . $e['programme'] . '. Check their invoice is still right.');
    back_to_child($e);
}

/* ---------- Move to another class ---------- */

function enrolments_move(int $id): void
{
    Auth::require();
    $e = enrolment_or_404($id);
    if ($e['status'] !== 'active') {
        flash('They have already left that class.', 'bad');
        back_to_child($e);
    }
    $to = Db::one("SELECT * FROM programmes WHERE id = ? AND archived = 0 AND (status IN ('live','pending')
        OR (status = 'complete' AND name LIKE '%lapse%' AND (ends_on IS NULL OR ends_on >= CURDATE())) OR id IN (" . nm_ids_sql() . "))", [(int) input('programme_id', 0)]);
    if (!$to || (int) $to['id'] === (int) $e['programme_id']) {
        flash('Pick the class they are moving to.', 'bad');
        back_to_child($e);
    }
    $date = (string) input('moved_on', date('Y-m-d'));
    if (!valid_date($date)) {
        flash('Pick the date of the move.', 'bad');
        back_to_child($e);
    }
    $already = Db::one('SELECT * FROM enrolments WHERE programme_id = ? AND child_id = ?', [$to['id'], $e['child_id']]);
    if ($already && $already['status'] === 'active') {
        flash(child_name($e) . ' is already in ' . $to['name'] . '. Remove them from ' . $e['programme'] . ' instead.', 'bad');
        back_to_child($e);
    }
    $movedInvoices = [];
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        if ($already) {
            Db::run("UPDATE enrolments SET status = 'active', left_on = NULL, left_reason = NULL, moved_to = NULL, joined_on = ?,
                     not_renewing = ?, not_renewing_reason = ?, not_renewing_on = ? WHERE id = ?",
                [$date, $e['not_renewing'], $e['not_renewing_reason'], $e['not_renewing_on'], $already['id']]);
            $newId = (int) $already['id'];
        } else {
            $newId = Db::insert('enrolments', ['programme_id' => $to['id'], 'child_id' => $e['child_id'], 'family_id' => $e['family_id'] ?: $e['child_family'],
                'status' => 'active', 'joined_on' => $date, 'not_renewing' => $e['not_renewing'],
                'not_renewing_reason' => $e['not_renewing_reason'], 'not_renewing_on' => $e['not_renewing_on']]);
        }
        Db::run("UPDATE enrolments SET status = 'left', left_on = ?, left_reason = ?, moved_to = ?, not_renewing = 0 WHERE id = ?",
            [$date, 'Moved to ' . $to['name'], $to['id'], $id]);
        if (input('move_invoice') === '1') {
            foreach (enrolment_invoices($e) as $inv) {
                if ($inv['status'] === 'void') {
                    continue;
                }
                Db::run('UPDATE invoices SET programme_id = ?, enrolment_id = ?, updated_at = NOW() WHERE id = ?', [$to['id'], $newId, $inv['id']]);
                audit('invoice_updated', 'invoice', (int) $inv['id'], ['moved_class' => [(int) $e['programme_id'], (int) $to['id']]]);
                $movedInvoices[] = $inv;
            }
        }
        enrolment_note((int) $e['child_id'], ((int) input('swap_id', 0) ? 'Class swap: moved from ' : 'Moved from ') . $e['programme'] . ' to ' . $to['name'] . ' on ' . fdate($date) . '.'
            . ($movedInvoices ? ' Invoice moved with them.' : ''));
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('moved_class', 'enrolment', $id, ['child_id' => (int) $e['child_id'], 'from' => (int) $e['programme_id'], 'to' => (int) $to['id'], 'new_enrolment' => $newId]);
    if ((int) input('swap_id', 0) && function_exists('swaps_mark_done')) {
        swaps_mark_done((int) input('swap_id'), $id, (int) $to['id']); // the move came from a swap request
    }
    $msg = child_name($e) . ' moved to ' . $to['name'] . '.';
    $priceNote = '';
    foreach ($movedInvoices as $inv) {
        if ($to['price'] !== null && abs((float) $inv['total'] - (float) $to['price']) > 0.005) {
            $priceNote = ' Their invoice is ' . money($inv['total']) . ' but the new class is ' . money($to['price']) . ' — edit the invoice if the price should change.';
        }
    }
    if ($movedInvoices) {
        $msg .= ' Invoice moved with them.' . $priceNote;
    }
    $full = $to['capacity'] && (int) Db::value("SELECT COUNT(*) FROM enrolments WHERE programme_id = ? AND status = 'active'", [$to['id']]) > (int) $to['capacity'];
    flash($msg . ($full ? ' Note: ' . $to['name'] . ' is now over its ' . (int) $to['capacity'] . ' places.' : ''), $priceNote || $full ? 'bad' : 'ok');
    back_to_child($e);
}