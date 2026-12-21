<?php
declare(strict_types=1);

/*
 * Next term's class on Log a sale (10 Nov 2026). Under "Also sold next term" the salesperson picks next term's class.
 * It's picked for them when this term's class has a next-term version, e.g. "M1. 4.30 Monday (Sep-Dec 2026) …" →
 * "M1. 4.30 Monday (Jan-Mar 2027) …" (assets/app.js). Logging the sale then puts the child in that class too, and
 * raises next term's invoice for the "Next term invoice" amount, with anything "Paid towards next term" recorded on it.
 */

/** Put the child in next term's class picked on the sale, and raise next term's invoice. Returns messages. */
function sales_next_term_enrol(array $row, bool $checkTick = true, string $suffix = ''): array
{
    // $suffix '2' = the second class's next-term class (12 Nov 2026)
    $pid = (int) input('next_programme_id' . $suffix, 0);
    if (!$pid || $row['outcome'] !== 'converted' || !$row['family_id']) {
        return [];
    }
    if ($checkTick && input('enrol') !== '1') {
        return [];
    }
    if (!$row['child_id']) {
        return ['Not put in next term’s class: pick the child.'];
    }
    $p = Db::one("SELECT * FROM programmes WHERE id = ? AND archived = 0 AND status IN ('live','pending')", [$pid]);
    if (!$p) {
        return ['Not put in next term’s class: that class is no longer open.'];
    }
    $first = strtok((string) $row['child_name'], ' ') ?: 'Child';
    $joined = $p['starts_on'] && $p['starts_on'] > date('Y-m-d') ? (string) $p['starts_on'] : date('Y-m-d');
    $ex = Db::one('SELECT * FROM enrolments WHERE programme_id = ? AND child_id = ?', [$pid, $row['child_id']]);
    if ($ex && $ex['status'] === 'active') {
        $enrolId = (int) $ex['id'];
        $msgs = ["$first was already in {$p['name']}."];
    } else {
        if ($ex) {
            Db::run(
                "UPDATE enrolments SET status = 'active', left_on = NULL, left_reason = NULL, moved_to = NULL, not_renewing = 0,
                    not_renewing_reason = NULL, not_renewing_on = NULL, trial = 0, joined_on = ? WHERE id = ?",
                [$joined, $ex['id']]
            );
            $enrolId = (int) $ex['id'];
        } else {
            $enrolId = (int) Db::insert('enrolments', ['programme_id' => $pid, 'child_id' => $row['child_id'],
                'family_id' => $row['family_id'], 'status' => 'active', 'joined_on' => $joined, 'trial' => 0]);
        }
        enrolment_note((int) $row['child_id'], 'Enrolled in ' . $p['name'] . ' for next term (sale by ' . $row['seller'] . ').');
        $msgs = ["$first also put in {$p['name']} for next term."];
    }
    $total = (float) $row['next_invoice'];
    if ($total <= 0) {
        return $msgs;
    }
    if (Db::value("SELECT COUNT(*) FROM invoices WHERE enrolment_id = ? AND status <> 'void'", [$enrolId])) {
        $msgs[] = 'Next term’s invoice was already raised, so no new one.';
        return $msgs;
    }
    $family = Db::one('SELECT dd_status FROM families WHERE id = ?', [$row['family_id']]);
    $paid = min((float) $row['next_paid'], $total);
    $method = (string) input('pay_method', 'CARD');
    $method = isset(SALE_PAY_METHODS[$method]) ? $method : 'CARD';
    $invId = invoice_create([
        'family_id' => $row['family_id'], 'programme_id' => $pid, 'enrolment_id' => $enrolId,
        'description' => null, 'total' => $total,
        'method' => $paid > 0 ? $method : ((($family['dd_status'] ?? '') === 'DD') ? 'DIRECT_DEBIT' : ($row['payment'] === 'cash' ? 'CASH' : null)),
        'issued_on' => date('Y-m-d'),
        'notes' => mb_substr('Next term, sold by ' . $row['seller'] . ($row['note'] ? '. ' . $row['note'] : ''), 0, 1000),
    ]);
    if ($paid > 0) {
        Db::insert('invoice_payments', [
            'invoice_id' => $invId, 'amount' => $paid, 'paid_on' => min($row['sale_date'], date('Y-m-d')),
            'method' => $method, 'note' => 'Taken on the sale by ' . $row['seller'], 'user_id' => Auth::id(),
        ]);
        invoice_apply_payment_change($invId, $paid);
    }
    $msgs[] = 'Next term’s invoice raised for ' . money($total) . ($paid > 0 ? ', ' . money($paid) . ' paid' : '') . '.';
    return $msgs;
}
