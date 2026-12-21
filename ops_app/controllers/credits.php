<?php
declare(strict_types=1);

/*
 * Family credits: money a family has with us that isn't on an invoice yet
 * (e.g. paid into the "Holding Credits" class, or a refund kept as credit).
 * Staff choose when to use it: "Apply credit" on an unpaid invoice records a payment
 * by Credit and takes it off the family's balance. Removing that payment gives the credit back.
 */

/** POST /families/{id}/credits — add credit, or take some off (e.g. refunded in cash). */
function families_credit_add(int $id): void
{
    Auth::require();
    Db::one('SELECT id FROM families WHERE id = ?', [$id]) ?? not_found();
    $amount = parse_money(input('amount', ''));
    $reason = mb_substr(trim((string) input('reason', '')), 0, 255);
    $take = input('direction') === 'remove';
    if ($amount === null || $amount <= 0) {
        flash('Enter an amount, e.g. 40 or 40.00.', 'bad');
        redirect("/families/$id#credit");
    }
    if ($reason === '') {
        flash('Say why, so everyone knows where the credit came from.', 'bad');
        redirect("/families/$id#credit");
    }
    $balance = credit_balance($id);
    if ($take && $amount > $balance + 0.005) {
        flash('They only have ' . money($balance) . ' credit.', 'bad');
        redirect("/families/$id#credit");
    }
    credit_add($id, $take ? -$amount : $amount, $reason);
    audit($take ? 'credit_removed' : 'credit_added', 'family', $id, ['amount' => $amount, 'reason' => $reason]);
    flash(($take ? money($amount) . ' credit taken off. ' : money($amount) . ' credit added. ') . 'Balance now ' . money(credit_balance($id)) . '.');
    redirect("/families/$id#credit");
}

/** POST /invoices/{id}/apply-credit — pay (some of) an invoice from the family's credit. */
function invoices_apply_credit(int $id): void
{
    Auth::require();
    $inv = invoice_or_404($id);
    if (!$inv['family_id'] || $inv['status'] === 'void') {
        flash('Credit can only go on a live invoice that belongs to a family.', 'bad');
        redirect("/invoices/$id");
    }
    $familyId = (int) $inv['family_id'];
    $owed = round((float) $inv['total'] - (float) $inv['paid_amount'], 2);
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        // Lock the family's credit rows so two clicks can't spend the same credit twice.
        Db::all('SELECT id FROM family_credits WHERE family_id = ? FOR UPDATE', [$familyId]);
        $balance = credit_balance($familyId);
        $amount = parse_money(input('amount', '')) ?? min($balance, $owed);
        $amount = round(min($amount, $balance, $owed), 2);
        if ($amount <= 0) {
            throw new InvalidArgumentException($balance <= 0 ? 'This family has no credit.' : 'Nothing left to pay on this invoice.');
        }
        $pid = Db::insert('invoice_payments', [
            'invoice_id' => $id, 'amount' => $amount, 'paid_on' => date('Y-m-d'), 'method' => 'CREDIT',
            'note' => 'Paid from family credit', 'user_id' => Auth::id(),
        ]);
        invoice_apply_payment_change($id, $amount);
        credit_add($familyId, -$amount, 'Used on invoice #' . $id, $id, $pid);
        $pdo->commit();
    } catch (InvalidArgumentException $ex) {
        $pdo->rollBack();
        flash($ex->getMessage(), 'bad');
        redirect("/invoices/$id");
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('credit_applied', 'invoice', $id, ['amount' => $amount, 'payment_id' => $pid]);
    dd_failures_paid($id, $amount, date('Y-m-d'));
    $after = Db::one('SELECT status, total, paid_amount FROM invoices WHERE id = ?', [$id]);
    flash(money($amount) . ' credit used. ' . ($after['status'] === 'paid' ? 'Invoice is now paid in full.' : money((float) $after['total'] - (float) $after['paid_amount']) . ' still owed.')
        . ' Credit left: ' . money(credit_balance($familyId)) . '.');
    redirect("/invoices/$id");
}

/** Called when a payment is removed from an invoice: a Credit payment goes back on the family's balance. */
function credit_payment_removed(array $payment, array $invoice): void
{
    if (($payment['method'] ?? '') !== 'CREDIT' || !$invoice['family_id']) {
        return;
    }
    credit_add((int) $invoice['family_id'], (float) $payment['amount'], 'Given back: credit payment removed from invoice #' . (int) $invoice['id'], (int) $invoice['id']);
}

/** "Holding Credits" classes that are still running (one per term). */
function holding_credit_classes(): array
{
    return Db::all("SELECT id, name, status FROM programmes WHERE name LIKE '%holding credit%' AND archived = 0 AND status IN ('live','pending') ORDER BY ends_on DESC, id DESC");
}

/** GET /credits — families with credit, and places in Holding Credits classes still to move over. */
function credits_index(): void
{
    Auth::require();
    $families = Db::all(
        'SELECT f.id, f.name, f.legacy_id, SUM(fc.amount) AS balance, MAX(fc.created_at) AS last_change
         FROM family_credits fc JOIN families f ON f.id = fc.family_id
         GROUP BY f.id, f.name, f.legacy_id HAVING ABS(balance) > 0.004 ORDER BY f.name'
    );
    $holding = [];
    foreach (holding_credit_classes() as $p) {
        $p['places'] = Db::all(
            "SELECT e.id AS enrolment_id, e.family_id, c.id AS child_id, c.first_name, c.last_name, f.name AS family,
                (SELECT COALESCE(SUM(i.paid_amount), 0) FROM invoices i WHERE i.programme_id = e.programme_id
                    AND i.family_id = e.family_id AND i.status <> 'void'
                    AND (i.enrolment_id = e.id OR i.enrolment_id IS NULL)) AS paid,
                (SELECT COUNT(*) FROM family_credits fc WHERE fc.enrolment_id = e.id) AS moved
             FROM enrolments e JOIN children c ON c.id = e.child_id LEFT JOIN families f ON f.id = e.family_id
             WHERE e.programme_id = ? AND e.status = 'active' ORDER BY f.name",
            [$p['id']]
        );
        $holding[] = $p;
    }
    render('credits/index', ['families' => $families, 'holding' => $holding, 'holdingInv' => holding_invoices(), 'title' => 'Credits']);
}

/**
 * POST /credits/holding/{enrolmentId} — move what a family paid into a Holding Credits class
 * onto their credit balance, and take the child off that class.
 */
function credits_from_holding(int $enrolmentId): void
{
    Auth::require();
    $en = Db::one(
        "SELECT e.*, p.name AS programme FROM enrolments e JOIN programmes p ON p.id = e.programme_id
         WHERE e.id = ? AND p.name LIKE '%holding credit%'",
        [$enrolmentId]
    ) ?? not_found();
    if (!$en['family_id']) {
        flash('That place isn\'t linked to a family.', 'bad');
        redirect('/credits');
    }
    if (Db::value('SELECT id FROM family_credits WHERE enrolment_id = ?', [$enrolmentId])) {
        flash('That one has already been moved to credit.', 'bad');
        redirect('/credits');
    }
    $amount = parse_money(input('amount', ''));
    if ($amount === null || $amount <= 0) {
        flash('Enter the credit amount.', 'bad');
        redirect('/credits');
    }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        Db::insert('family_credits', [
            'family_id' => $en['family_id'], 'amount' => round($amount, 2),
            'reason' => 'Moved from ' . mb_substr($en['programme'], 0, 200), 'enrolment_id' => $enrolmentId, 'user_id' => Auth::id(),
        ]);
        Db::run(
            "UPDATE enrolments SET status = 'left', left_on = CURDATE(), left_reason = 'Moved to family credit' WHERE id = ?",
            [$enrolmentId]
        );
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('credit_from_holding', 'family', (int) $en['family_id'], ['amount' => $amount, 'enrolment_id' => $enrolmentId]);
    flash(money($amount) . ' moved to family credit.');
    redirect('/credits');
}


/* ---------- Holding Credits invoices (money paid in to hold a credit, from 6B) ---------- */

/** Paid invoices on the current Holding Credits classes, with whether each has been moved to family credit yet. */
function holding_invoices(): array
{
    $ids = array_map(fn($p) => (int) $p['id'], holding_credit_classes());
    if (!$ids) {
        return [];
    }
    return Db::all(
        "SELECT i.id, i.family_id, i.total, i.paid_amount, i.issued_on, p.name AS programme, f.name AS family,
                (SELECT fc.amount FROM family_credits fc WHERE fc.invoice_id = i.id AND fc.amount > 0 LIMIT 1) AS moved,
                (SELECT COALESCE(SUM(fc.amount), 0) FROM family_credits fc WHERE fc.family_id = i.family_id) AS balance
         FROM invoices i JOIN programmes p ON p.id = i.programme_id LEFT JOIN families f ON f.id = i.family_id
         WHERE i.programme_id IN (" . implode(',', $ids) . ") AND i.status <> 'void' AND i.paid_amount > 0
         ORDER BY moved IS NOT NULL, f.name"
    );
}

/** POST /credits/holding-invoice/{id} — put what was paid on a Holding Credits invoice onto the family's credit. */
function credits_from_holding_invoice(int $id): void
{
    Auth::require();
    $inv = Db::one(
        "SELECT i.*, p.name AS programme FROM invoices i JOIN programmes p ON p.id = i.programme_id
         WHERE i.id = ? AND p.name LIKE '%holding credit%' AND i.status <> 'void'",
        [$id]
    ) ?? not_found();
    if (!$inv['family_id']) {
        flash('That invoice isn\'t linked to a family.', 'bad');
        redirect('/credits');
    }
    if (Db::value('SELECT id FROM family_credits WHERE invoice_id = ? AND amount > 0', [$id])) {
        flash('That one has already been moved to credit.', 'bad');
        redirect('/credits');
    }
    $amount = parse_money(input('amount', ''));
    if ($amount === null || $amount <= 0 || $amount > (float) $inv['paid_amount'] + 0.004) {
        flash('Enter a credit amount up to what was paid (' . money($inv['paid_amount']) . ').', 'bad');
        redirect('/credits');
    }
    $amount = round($amount, 2);
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        Db::insert('family_credits', [
            'family_id' => $inv['family_id'], 'amount' => $amount,
            'reason' => 'Paid into ' . mb_substr($inv['programme'], 0, 180) . ' (invoice #' . $id . ')',
            'invoice_id' => $id, 'user_id' => Auth::id(),
        ]);
        Db::insert('notes', [
            'related_type' => 'family', 'related_id' => (int) $inv['family_id'], 'user_id' => Auth::id(),
            'body' => 'CREDIT: ' . money($amount) . ' paid into ' . $inv['programme'] . ' (invoice #' . $id . ') moved to family credit. Use Apply credit on their next invoice.',
        ]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('credit_from_holding_invoice', 'family', (int) $inv['family_id'], ['amount' => $amount, 'invoice_id' => $id]);
    flash(money($amount) . ' moved to family credit.');
    redirect('/credits');
}
