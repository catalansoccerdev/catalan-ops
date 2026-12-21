<?php
declare(strict_types=1);

/*
 * Convert a trial into a membership (30 Nov 2026, Matt). Logging "New member" for a family with a trial sale offers
 * "Converting a trial?": the trial sale itself becomes the member sale, so the family counts once, not as a trial
 * plus a brand new sale. Matt's rule: the converted sale stays on the ORIGINAL TRIAL DATE (and keeps the trial's seller);
 * trial_on / converted_on / converted_by record what happened. Enrolment and invoice work exactly as a normal member sale
 * (sales_enrol_and_invoice already turns the trial enrolment into a full one).
 */

/** Open trial sales for a family, newest first. */
function sales_open_trials(int $fid): array
{
    return Db::all("SELECT s.id, s.sale_date, s.seller, s.child_id, s.child_name, s.programme_id, s.source, COALESCE(p.name, s.class_label) AS class_name
        FROM sales s LEFT JOIN programmes p ON p.id = s.programme_id WHERE s.family_id = ? AND s.outcome = 'trial' ORDER BY s.sale_date DESC, s.id DESC", [$fid]);
}

/** Log a sale opened from "Convert" on a trial: pre-fill child, class and source. */
function sales_convert_prefill(?int $fid): array
{
    $cid = (int) input('convert', 0);
    if (!$fid || !$cid) {
        return [];
    }
    $t = Db::one("SELECT * FROM sales WHERE id = ? AND family_id = ? AND outcome = 'trial'", [$cid, $fid]);
    return $t ? ['child_id' => $t['child_id'], 'programme_id' => $t['programme_id'], 'source' => $t['source'], 'outcome' => 'converted', 'convert_id' => (int) $t['id']] : [];
}

/** Turn trial sale $trial into the member sale described by $row (from the Log a sale form). Redirects. */
function sales_convert_trial(array $row, array $trial): void
{
    $msgs = [];
    if ((int) input('programme_id2', 0)) {
        $msgs[] = 'The second class wasn\'t added: log it as its own sale.';
    }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        // child from the trial if the form didn't pick one
        if (!$row['child_id'] && $trial['child_id']) {
            $row['child_id'] = (int) $trial['child_id'];
            $row['child_name'] = $trial['child_name'];
        }
        $done = sales_enrol_and_invoice($row);
        $done = array_merge($done, function_exists('sales_next_term_enrol') ? sales_next_term_enrol($row) : []);
        $keep = ['child_id', 'child_name', 'programme_id', 'class_label', 'enrolment_id', 'invoice_id', 'payment', 'membership', 'paid_now', 'invoice_total',
            'next_paid', 'next_invoice', 'link_due_on', 'audit_ok'];
        $set = [];
        $vals = [];
        foreach ($keep as $k) {
            if (array_key_exists($k, $row)) {
                $set[] = "$k = ?";
                $vals[] = $row[$k];
            }
        }
        $note = trim(implode(' · ', array_filter([(string) $trial['note'], 'Trial converted by ' . $row['seller'] . ' on ' . fdate($row['sale_date']), (string) $row['note']])));
        $set[] = "outcome = 'converted'";
        $set[] = 'trial_on = ?';
        $vals[] = $trial['sale_date'];
        $set[] = 'converted_on = ?';
        $vals[] = $row['sale_date'];
        $set[] = 'converted_by = ?';
        $vals[] = $row['seller'];
        $set[] = 'source = COALESCE(source, ?)';
        $vals[] = $row['source'];
        $set[] = 'note = ?';
        $vals[] = mb_substr($note, 0, 255);
        $set[] = 'updated_at = NOW()';
        $vals[] = (int) $trial['id'];
        Db::run('UPDATE sales SET ' . implode(', ', $set) . ' WHERE id = ?', $vals);
        $statusRow = $row + ['outcome' => 'converted'];
        $statusChange = input('update_status') === '1' ? sales_update_family_status($statusRow) : null;
        if ($row['family_id'] && $row['payment'] === 'link' && function_exists('tag_add')) {
            tag_add('family', (int) $row['family_id'], SALE_LINK_TAG);
        }
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $row['family_id'], 'author_name' => $row['seller'],
            'body' => 'Trial converted to membership by ' . $row['seller'] . ': ' . implode(' · ', array_filter([
                $row['child_name'], $row['class_label'], $row['invoice_total'] > 0 ? money($row['paid_now']) . ' paid of ' . money($row['invoice_total']) : null,
                $row['payment'] === 'link' ? 'payment link sent' : null, 'trial ' . fdate($trial['sale_date']) . ' by ' . $trial['seller'],
                $statusChange ? 'status ' . $statusChange : null, $row['note']]))]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('sale_trial_converted', 'family', $row['family_id'], ['sale_id' => (int) $trial['id'], 'by' => $row['seller'], 'trial_on' => $trial['sale_date']]);
    flash('Trial converted to a membership' . ($row['child_name'] ? ' for ' . strtok((string) $row['child_name'], ' ') : '') . '. It counts once, as a new member in the week of the trial ('
        . fdate($trial['sale_date'], 'j M') . ').' . ($done ? ' ' . implode(' ', $done) : '') . ($msgs ? ' ' . implode(' ', $msgs) : '') . (!empty($statusChange) ? ' Family status: ' . $statusChange . '.' : ''),
        str_contains(implode(' ', $done), 'not enrolled') ? 'bad' : 'ok');
    redirect('/sales?week=' . sales_monday($trial['sale_date']));
}