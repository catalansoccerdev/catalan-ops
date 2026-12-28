<?php
declare(strict_types=1);

/*
 * Smart Debit run review (21 Dec 2026, Ops improvement list "Money": Stripe and Smart Debit reconciliation).
 * GET /invoices/smart-debit/run (the latest run) and /invoices/smart-debit/run/{batch id}.
 *
 * 1. Every line of an imported run is kept (table sd_lines, written by sd_confirm) with what happened to it, so money
 *    that couldn't go on an invoice is never just mentioned once and forgotten:
 *      recorded / already (recorded before) / over (more than the family owes) / unmatched (no family) /
 *      not_ticked (the CS number's family didn't fit the payer's name, left unticked) / failed / failed_nothing_owed.
 *    "To sort" = unmatched, not ticked and over, with "Put it on a family" (records it as a Direct Debit payment,
 *    oldest owing invoices first, for exactly the amount, so a £95 instalment on a £185 invoice leaves it part paid)
 *    or "Mark sorted" with a note.
 * 2. Still owing after the run (Matt, 21 Dec): families we expect a Direct Debit from whose class invoices still don't
 *    cover what was due by the run date. Recurring card (Monthly plan / card payer) and cash payers are left out, and
 *    so are invoices set to be paid another way. Worked out from the payment plan pills (portal/pills.php):
 *    Split £95 then the rest, Pay in 3 £65 then the rest in two, Full term in one, on each term's payment dates.
 *      failed = an unpaid line in this run; short = collected, but less than was due; missing = not in the file.
 *    Download as CSV for chasing.
 */

const SD_OUTCOMES = [
    'recorded' => 'Recorded', 'already' => 'Already recorded', 'over' => 'More than they owe', 'unmatched' => 'No family found',
    'not_ticked' => 'Name didn\'t fit (not ticked)', 'failed' => 'Failed (unpaid)', 'failed_nothing_owed' => 'Failed, nothing owing',
];
const SD_OWING_WHY = ['failed' => 'Failed in this run', 'missing' => 'Not in the Smart Debit file', 'short' => 'Collected, but less than was due',
    'pending' => 'Collected, but the money is waiting under To sort'];
const SD_OWING_GRACE_DAYS = 5; // payments due up to this many days after the run's date count as due in this run
const SD_OWING_SHORT_MIN = 5.00; // collected but a little under the plan (sibling or loyalty discounts): only listed when £5 or more short

function sd_lines_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS sd_lines (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        batch_id INT UNSIGNED NOT NULL,
        due DATE NULL,
        ref VARCHAR(60) NOT NULL,
        first_name VARCHAR(100) NULL,
        last_name VARCHAR(100) NULL,
        amount DECIMAL(10,2) NOT NULL DEFAULT 0,
        paid TINYINT(1) NOT NULL DEFAULT 0,
        family_id INT UNSIGNED NULL,
        matched_by VARCHAR(20) NULL,
        outcome VARCHAR(24) NOT NULL,
        recorded_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
        already_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
        left_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
        invoices TEXT NULL,
        resolved_at DATETIME NULL,
        resolved_by INT UNSIGNED NULL,
        resolved_note VARCHAR(500) NULL,
        resolved_family_id INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY k_batch (batch_id), KEY k_family (family_id), KEY k_open (outcome, resolved_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** Called by sd_confirm after a run is recorded: keep every line and what happened to it. */
function sd_lines_save(int $batchId, array $plan, array $include): void
{
    sd_lines_table();
    $base = fn (array $l, ?int $fid, ?string $by, string $outcome) => [
        'batch_id' => $batchId, 'due' => $l['due'], 'ref' => mb_substr($l['ref'], 0, 60), 'first_name' => mb_substr((string) $l['first'], 0, 100) ?: null,
        'last_name' => mb_substr((string) $l['last'], 0, 100) ?: null, 'amount' => $l['amount'], 'paid' => $l['paid'] ? 1 : 0,
        'family_id' => $fid, 'matched_by' => $by, 'outcome' => $outcome,
    ];
    $saved = [];
    $insert = function (array $row) use (&$saved, $batchId) {
        // The same file uploaded again: a line already sorted from an earlier import stays sorted
        if ($row['left_amount'] ?? 0) {
            $prev = Db::one("SELECT l.id, l.resolved_at, l.resolved_note, b.undone_at, b.note FROM sd_lines l JOIN payment_batches b ON b.id = l.batch_id
                WHERE l.ref = ? AND l.due = ? AND l.amount = ? AND l.batch_id <> ? AND l.paid = 1 ORDER BY l.id DESC LIMIT 1",
                [$row['ref'], $row['due'], $row['amount'], $batchId]);
            $prevUndone = $prev && $prev['undone_at'] && !str_ends_with((string) $prev['note'], '(nothing new)');
            if ($prev && $prev['resolved_at']) {
                $row += ['resolved_at' => date('Y-m-d H:i:s'), 'resolved_by' => Auth::id(), 'resolved_note' => 'Sorted in an earlier import: ' . mb_substr((string) $prev['resolved_note'], 0, 400)];
            } elseif ($prev && !$prevUndone) {
                $row += ['resolved_at' => date('Y-m-d H:i:s'), 'resolved_by' => Auth::id(), 'resolved_note' => 'Also in an earlier import of this run: sort it there'];
            } elseif ($prev) {
                Db::run("UPDATE sd_lines SET resolved_at = NOW(), resolved_by = ?, resolved_note = 'Imported again after that run was undone' WHERE id = ?", [Auth::id(), $prev['id']]);
            }
        }
        $saved[] = Db::insert('sd_lines', $row);
    };
    foreach ($plan['families'] as $g) {
        $fid = (int) $g['family']['id'];
        $by = (string) ($g['family']['by'] ?? '');
        $inv = json_encode(array_values(array_map(fn ($a) => ['id' => (int) $a['invoice']['id'], 'amount' => round((float) $a['amount'], 2)],
            array_filter($g['alloc'], fn ($a) => $a['amount'] > 0.004))));
        $already = (float) $g['already'];
        $record = (float) $g['record'];
        foreach ($g['lines'] as $l) {
            if (!$l['paid']) {
                $insert($base($l, $fid, $by, $g['fail'] ? 'failed' : 'failed_nothing_owed'));
                continue;
            }
            $amt = (float) $l['amount'];
            $a = round(min($amt, $already), 2);
            $already = round($already - $a, 2);
            $r = round(min($amt - $a, $record), 2);
            $record = round($record - $r, 2);
            $o = round($amt - $a - $r, 2);
            $insert($base($l, $fid, $by, $o > 0.004 ? 'over' : ($r > 0.004 ? 'recorded' : 'already'))
                + ['recorded_amount' => $r, 'already_amount' => $a, 'left_amount' => max(0, $o), 'invoices' => $r > 0.004 ? $inv : null]);
        }
    }
    foreach ($plan['checks'] as $l) {
        if (!in_array($l['ref'], $include, true)) {
            $insert($base($l, (int) $l['family']['id'], 'check', 'not_ticked')
                + ['left_amount' => $l['paid'] ? $l['amount'] : 0]);
        }
    }
    foreach ($plan['unmatched'] as $l) {
        $insert($base($l, null, null, 'unmatched') + ['left_amount' => $l['paid'] ? $l['amount'] : 0]);
    }
}

/** A family from what staff type: CS12345, 12345, BCS12345 … (the CS number), or an Ops family id from the page. */
function sd_find_family(string $typed): ?array
{
    $typed = strtoupper(trim($typed));
    if (preg_match('/^(?:[A-H]?CS[A-Z]?)?\s*0*(\d{3,})$/', $typed, $m)) {
        return Db::one("SELECT id, name, legacy_id FROM families WHERE legacy_id = ?", [(int) $m[1]]);
    }
    return null;
}

/**
 * Families we expect a Direct Debit from who still owe what was due by the run's date, after the run.
 * $lines: this run's kept lines (may be empty for runs imported before 21 Dec 2026).
 */
function sd_owing(string $due, int $batchId, array $lines): array
{
    require_once dirname(__DIR__) . '/portal/pills.php';
    $pdo = Db::pdo();
    $cutoff = date('Y-m-d', strtotime($due . ' +' . SD_OWING_GRACE_DAYS . ' days'));
    // Who was in the file, and how it went for them
    $inFile = [];
    foreach ($lines as $l) {
        if (!$l['family_id']) {
            continue;
        }
        $f = (int) $l['family_id'];
        $inFile[$f] ??= ['paid' => 0.0, 'failed' => false, 'pending' => 0.0];
        if ($l['paid'] && $l['outcome'] === 'not_ticked') {
            // the CS number's family didn't fit the payer: their money only once it's been put on them
            if ((float) $l['recorded_amount'] > 0.004) {
                $inFile[$f]['paid'] += (float) $l['recorded_amount'];
            } elseif (!$l['resolved_at']) {
                $inFile[$f]['pending'] += (float) $l['left_amount'];
            }
        } elseif ($l['paid']) {
            $inFile[$f]['paid'] += (float) $l['amount'];
        } else {
            $inFile[$f]['failed'] = true;
        }
    }
    if (!$lines) { // older runs: from the payments and failures recorded for this run's date
        foreach (Db::all("SELECT i.family_id, SUM(ip.amount) t FROM invoice_payments ip JOIN invoices i ON i.id = ip.invoice_id
            WHERE ip.batch_id = ? GROUP BY i.family_id", [$batchId]) as $r) {
            $inFile[(int) $r['family_id']] = ['paid' => (float) $r['t'], 'failed' => false];
        }
        foreach (Db::all("SELECT DISTINCT i.family_id FROM dd_failures d JOIN invoices i ON i.id = d.invoice_id WHERE d.ext_ref LIKE ?", ['SD:%:' . $due]) as $r) {
            $inFile[(int) $r['family_id']] ??= ['paid' => 0.0, 'failed' => true];
            $inFile[(int) $r['family_id']]['failed'] = true;
        }
    }
    $ids = array_map('intval', array_column(Db::all("SELECT id FROM families WHERE dd_status = 'DD'"), 'id'));
    $ids = array_values(array_unique(array_merge($ids, array_keys($inFile))));
    $out = ['rows' => [], 'counts' => array_fill_keys(array_keys(SD_OWING_WHY), 0), 'total' => 0.0, 'checked' => count($ids), 'skipped' => ['monthly' => 0, 'cash' => 0], 'close' => 0];
    if (!$ids) {
        return $out;
    }
    $fam = [];
    foreach (array_chunk($ids, 500) as $chunk) {
        foreach (Db::all('SELECT id, name, legacy_id, email, phone, phone2, dd_status, pays_card FROM families WHERE id IN (' . implode(',', $chunk) . ')') as $f) {
            $fam[(int) $f['id']] = $f;
        }
    }
    $amounts = pills_amounts($pdo);
    foreach ($ids as $fid) {
        if (!isset($fam[$fid])) {
            continue;
        }
        $pf = pills_for_family($pdo, $fid, $due);
        $plan = $pf['plan']['key'];
        if ($plan === 'monthly' || $plan === 'cash') { // recurring card and cash payers aren't collected by Direct Debit
            $out['skipped'][$plan]++;
            continue;
        }
        $kids = [];
        $dueBy = 0.0;
        $paid = 0.0;
        foreach ($pf['terms'] as $t) {
            foreach ($t['rows'] as $r) {
                $m = (string) Db::value('SELECT method FROM invoices WHERE id = ?', [$r['invoice_id']]);
                if ($m !== '' && $m !== 'DIRECT_DEBIT') { // set to be paid another way (card, cash …)
                    continue;
                }
                $cum = 0.0;
                foreach ($r['pills'] as $p) {
                    $pd = $p['due'] ?: ($t['start'] <= $cutoff ? $t['start'] : null); // no date saved for a term that's already started: due
                    if ($pd && $pd <= $cutoff) {
                        $cum += (float) $p['amount'];
                    }
                }
                $cum = round($cum, 2);
                $short = $r['status'] === 'paid' ? 0.0 : round($cum - $r['paid'], 2);
                if ($short > 0.009) {
                    $dueBy += $cum;
                    $paid += min($r['paid'], $cum);
                    $kids[] = ['child' => $r['child'], 'class' => $r['class'], 'invoice_id' => $r['invoice_id'], 'total' => $r['total'], 'paid' => $r['paid'],
                        'due_by' => $cum, 'short' => $short];
                }
            }
        }
        if (!$kids) {
            continue;
        }
        $why = isset($inFile[$fid]) ? ($inFile[$fid]['failed'] ? 'failed' : (($inFile[$fid]['pending'] ?? 0) > 0.004 ? 'pending' : 'short')) : 'missing';
        $owing = round(array_sum(array_column($kids, 'short')), 2);
        if ($why === 'short' && $owing < SD_OWING_SHORT_MIN) {
            $out['close']++;
            continue;
        }
        $f = $fam[$fid];
        $out['rows'][] = ['family_id' => $fid, 'family' => $f['name'], 'cs' => $f['legacy_id'] ? 'CS' . $f['legacy_id'] : '', 'email' => (string) $f['email'],
            'phone' => (string) ($f['phone'] ?: $f['phone2']), 'dd_status' => (string) $f['dd_status'], 'plan' => PILLS_PLANS[$plan] ?? $plan, 'why' => $why,
            'collected' => round($inFile[$fid]['paid'] ?? 0, 2), 'due_by' => round($dueBy, 2), 'owing' => $owing, 'kids' => $kids,
            'chasing' => (bool) Db::value('SELECT 1 FROM dd_failures d JOIN invoices i ON i.id = d.invoice_id WHERE i.family_id = ? AND d.resolved_at IS NULL LIMIT 1', [$fid])];
        $out['counts'][$why]++;
        $out['total'] += $owing;
    }
    $order = array_flip(array_keys(SD_OWING_WHY));
    usort($out['rows'], fn ($a, $b) => [$order[$a['why']], -$a['owing'], $a['family']] <=> [$order[$b['why']], -$b['owing'], $b['family']]);
    $out['total'] = round($out['total'], 2);
    return $out;
}

/** The run (payment batch) and its kept lines. */
function sd_run_data(int $batchId): array
{
    sd_lines_table();
    $b = Db::one("SELECT b.*, u.name AS user_name, r.due AS run_due, r.rows_n, r.paid_n, r.paid_total, r.unpaid_n, r.unpaid_total
        FROM payment_batches b LEFT JOIN users u ON u.id = b.user_id LEFT JOIN sd_runs r ON r.batch_id = b.id
        WHERE b.id = ? AND b.rule = 'Smart Debit import'", [$batchId]) ?? not_found();
    $lines = Db::all("SELECT l.*, f.name AS family, f.legacy_id, rf.name AS resolved_family, u.name AS resolved_name FROM sd_lines l
        LEFT JOIN families f ON f.id = l.family_id LEFT JOIN families rf ON rf.id = l.resolved_family_id LEFT JOIN users u ON u.id = l.resolved_by
        WHERE l.batch_id = ? ORDER BY l.id", [$batchId]);
    $due = (string) ($b['run_due'] ?: ($lines[0]['due'] ?? $b['paid_on']));
    return ['batch' => $b, 'lines' => $lines, 'due' => $due,
        'undone' => $b['undone_at'] && !str_ends_with((string) $b['note'], '(nothing new)')];
}

/** GET /invoices/smart-debit/run — the latest run. */
function sd_run_latest(): void
{
    require_finance();
    $id = (int) input('r', 0) ?: (int) Db::value("SELECT MAX(id) FROM payment_batches WHERE rule = 'Smart Debit import'");
    if (!$id) {
        flash('No Smart Debit run has been imported yet.', 'bad');
        redirect('/invoices/smart-debit');
    }
    sd_run_page($id);
}

/** GET /invoices/smart-debit/run/{id} */
function sd_run_page(int $id): void
{
    require_finance();
    $d = sd_run_data($id);
    $d['owing'] = sd_owing($d['due'], $id, $d['lines']);
    $d['runs'] = Db::all("SELECT b.id, b.note, b.paid_on FROM payment_batches b WHERE b.rule = 'Smart Debit import' ORDER BY b.id DESC LIMIT 12");
    $d['invoices'] = [];
    $ids = [];
    foreach ($d['lines'] as $l) {
        foreach (json_decode((string) $l['invoices'], true) ?: [] as $x) {
            $ids[] = (int) $x['id'];
        }
    }
    if ($ids) {
        foreach (Db::all('SELECT i.id, i.total, i.paid_amount, i.status, COALESCE(p.name, i.description) AS what FROM invoices i
            LEFT JOIN programmes p ON p.id = i.programme_id WHERE i.id IN (' . implode(',', array_unique($ids)) . ')') as $i) {
            $d['invoices'][(int) $i['id']] = $i;
        }
    }
    render('invoices/sd_run', $d + ['title' => 'Smart Debit run · ' . fdate($d['due'])]);
}

/** GET /invoices/smart-debit/run/{id}/owing.csv — the still-owing list, for chasing. */
function sd_run_owing_csv(int $id): void
{
    require_finance();
    $d = sd_run_data($id);
    $o = sd_owing($d['due'], $id, $d['lines']);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="dd-still-owing-' . $d['due'] . '.csv"');
    $fh = fopen('php://output', 'w');
    fwrite($fh, "\xEF\xBB\xBF");
    fputcsv($fh, ['Family', 'CS number', 'Phone', 'Email', 'Why', 'Plan', 'Child', 'Class', 'Invoice', 'Invoice total', 'Due by the run', 'Paid', 'Still owing', 'Already on the failed DD board']);
    foreach ($o['rows'] as $r) {
        foreach ($r['kids'] as $k) {
            fputcsv($fh, [$r['family'], $r['cs'], $r['phone'], $r['email'], SD_OWING_WHY[$r['why']], $r['plan'], $k['child'], $k['class'], $k['invoice_id'],
                number_format($k['total'], 2, '.', ''), number_format($k['due_by'], 2, '.', ''), number_format($k['paid'], 2, '.', ''),
                number_format($k['short'], 2, '.', ''), $r['chasing'] ? 'Yes' : 'No']);
        }
    }
    fclose($fh);
    audit('sd_owing_export', 'payment_batch', $id, ['families' => count($o['rows']), 'total' => $o['total']]);
    exit;
}

/** POST /invoices/smart-debit/line/{id}/assign — put a line's money on a family (CS number). */
function sd_line_assign(int $id): void
{
    require_finance();
    sd_lines_table();
    $l = Db::one('SELECT * FROM sd_lines WHERE id = ?', [$id]) ?? not_found();
    $back = '/invoices/smart-debit/run/' . (int) $l['batch_id'] . '#to-sort';
    $f = sd_find_family((string) input('cs', ''));
    if (!$f) {
        flash('Type the family\'s CS number (e.g. CS12345).', 'bad');
        redirect($back);
    }
    $fid = (int) $f['id'];
    $batch = Db::one('SELECT * FROM payment_batches WHERE id = ?', [(int) $l['batch_id']]);
    $useBatch = $batch && !$batch['undone_at'];
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $l = Db::one('SELECT * FROM sd_lines WHERE id = ? FOR UPDATE', [$id]);
        $left = round((float) $l['left_amount'], 2);
        if ($l['resolved_at'] || $left <= 0.004 || !$l['paid']) {
            $pdo->rollBack();
            flash('That line has already been sorted.', 'bad');
            redirect($back);
        }
        $ref = 'SD:' . $l['ref'] . ':' . $l['due'];
        $paidOn = min((string) $l['due'], date('Y-m-d'));
        $done = [];
        [$spread, , $rest] = sd_spread($fid, $left, (string) $l['due'], sd_open_invoices($fid)); // each child's instalment first (28 Dec 2026)
        foreach ($spread as $a) {
            $inv = $a['invoice'];
            $amt = round((float) $a['amount'], 2);
            if ($amt <= 0.004) {
                continue;
            }
            Db::insert('invoice_payments', ['invoice_id' => (int) $inv['id'], 'amount' => $amt, 'paid_on' => $paidOn, 'method' => 'DIRECT_DEBIT',
                'note' => 'Smart Debit ' . $l['ref'] . ' (put on this family from the run review)', 'user_id' => Auth::id(),
                'batch_id' => $useBatch ? (int) $l['batch_id'] : null, 'source' => 'smartdebit', 'ext_ref' => $ref]);
            invoice_apply_payment_change((int) $inv['id'], $amt);
            dd_failures_paid((int) $inv['id'], $amt, $paidOn);
            $done[] = ['id' => (int) $inv['id'], 'amount' => $amt];
            $left = round($left - $amt, 2);
        }
        if (!$done) {
            $pdo->rollBack();
            flash($f['name'] . ' has nothing owing to put it on. Add their invoice first, or use "Mark sorted" with a note.', 'bad');
            redirect($back);
        }
        $put = round(array_sum(array_column($done, 'amount')), 2);
        $old = json_decode((string) $l['invoices'], true) ?: [];
        Db::run('UPDATE sd_lines SET recorded_amount = recorded_amount + ?, left_amount = ?, invoices = ?, resolved_family_id = ?,
            resolved_at = IF(? <= 0.004, NOW(), NULL), resolved_by = IF(? <= 0.004, ?, NULL), resolved_note = ? WHERE id = ?',
            [$put, $left, json_encode(array_merge($old, $done)), $fid, $left, $left, Auth::id(), 'Put on ' . $f['name'], $id]);
        if ($useBatch) {
            Db::run('UPDATE payment_batches SET invoice_count = invoice_count + ?, total = total + ? WHERE id = ?', [count($done), $put, (int) $l['batch_id']]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
    audit('sd_line_assign', 'family', $fid, ['line' => $id, 'ref' => $l['ref'], 'due' => $l['due'], 'amount' => $put, 'invoices' => $done, 'left' => $left]);
    flash(money($put) . ' put on ' . $f['name'] . ' (' . count($done) . ' invoice' . (count($done) === 1 ? '' : 's') . ')'
        . ($left > 0.004 ? '. ' . money($left) . ' is still more than they owe, so it stays on the list.' : '.'));
    redirect($back);
}

/** POST /invoices/smart-debit/line/{id}/sorted — sorted another way (refunded, camp money …), with a note. */
function sd_line_sorted(int $id): void
{
    require_finance();
    sd_lines_table();
    $l = Db::one('SELECT * FROM sd_lines WHERE id = ?', [$id]) ?? not_found();
    $back = '/invoices/smart-debit/run/' . (int) $l['batch_id'] . '#to-sort';
    $note = mb_substr(trim((string) input('note', '')), 0, 500);
    if ($note === '') {
        flash('Say how it was sorted (e.g. "refunded to the parent").', 'bad');
        redirect($back);
    }
    Db::run('UPDATE sd_lines SET resolved_at = NOW(), resolved_by = ?, resolved_note = ? WHERE id = ? AND resolved_at IS NULL', [Auth::id(), $note, $id]);
    audit('sd_line_sorted', 'payment_batch', (int) $l['batch_id'], ['line' => $id, 'ref' => $l['ref'], 'amount' => $l['left_amount'], 'note' => $note]);
    flash('Marked sorted.');
    redirect($back);
}

/** For the nightly check: Smart Debit money still to sort (lines from any run). */
function sd_to_sort_count(): array
{
    sd_lines_table();
    $r = Db::one("SELECT COUNT(*) n, COALESCE(SUM(left_amount), 0) t FROM sd_lines WHERE resolved_at IS NULL AND left_amount > 0.004
        AND outcome IN ('unmatched','not_ticked','over')");
    return ['n' => (int) ($r['n'] ?? 0), 'total' => round((float) ($r['t'] ?? 0), 2)];
}

/** Families in a run whose Smart Debit money went on more than one invoice (they may need re-spreading). */
function sd_respread_candidates(int $batchId): int
{
    return (int) Db::value("SELECT COUNT(*) FROM (SELECT i.family_id FROM invoice_payments ip JOIN invoices i ON i.id = ip.invoice_id
        WHERE ip.batch_id = ? AND ip.source = 'smartdebit' GROUP BY i.family_id HAVING COUNT(DISTINCT ip.invoice_id) > 1) x", [$batchId]);
}

/**
 * POST /invoices/smart-debit/run/{id}/respread (28 Dec 2026, Matt). For a run imported before sd_spread: where one collection
 * went on several of a family's invoices oldest first (£185 + £5), spread it again so each invoice gets the instalment due on it
 * by the run (£95 + £95). The family's total doesn't change; payments stay in the run's batch, so Undo still covers them.
 */
function sd_run_respread(int $id): void
{
    require_finance();
    sd_lines_table();
    $back = '/invoices/smart-debit/run/' . $id;
    $batch = Db::one('SELECT * FROM payment_batches WHERE id = ?', [$id]) ?? not_found();
    if ($batch['undone_at']) {
        flash('That run has been undone.', 'bad');
        redirect($back);
    }
    $pays = Db::all("SELECT ip.*, i.family_id FROM invoice_payments ip JOIN invoices i ON i.id = ip.invoice_id
        WHERE ip.batch_id = ? AND ip.source = 'smartdebit' ORDER BY i.family_id, ip.id", [$id]);
    $byFam = [];
    foreach ($pays as $p) {
        $byFam[(int) $p['family_id']][] = $p;
    }
    $changed = 0;
    $skipped = 0;
    $moved = 0.0;
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    $GLOBALS['invoice_note_quiet'] = true;
    try {
        foreach ($byFam as $fid => $rows) {
            $byInv = [];
            foreach ($rows as $p) {
                $byInv[(int) $p['invoice_id']] = round(($byInv[(int) $p['invoice_id']] ?? 0) + (float) $p['amount'], 2);
            }
            if (count($byInv) < 2) {
                continue;
            }
            $refs = array_values(array_unique(array_map(fn ($p) => (string) $p['ext_ref'], $rows)));
            if (count($refs) !== 1 || !preg_match('/^SD:(.+):(\d{4}-\d{2}-\d{2})$/', $refs[0], $m)) {
                $skipped++; // money from more than one line: leave it as it is
                continue;
            }
            $due = $m[2];
            $total = round(array_sum($byInv), 2);
            // The family's invoices as they were before this run: open now or touched by it, with this run's money taken back off
            $ids = implode(',', array_map('intval', array_keys($byInv)));
            $invs = Db::all("SELECT i.id, i.total, i.paid_amount, i.status, i.method, i.issued_on, COALESCE(p.name, i.description) AS what
                FROM invoices i LEFT JOIN programmes p ON p.id = i.programme_id
                WHERE i.family_id = ? AND (i.id IN ($ids) OR (i.status IN ('not_paid','part_paid') AND i.total > i.paid_amount + 0.004))
                ORDER BY (i.method = 'DIRECT_DEBIT' OR i.method IS NULL) DESC, i.issued_on, i.id", [$fid]);
            foreach ($invs as $k => $inv) {
                $invs[$k]['paid_amount'] = round((float) $inv['paid_amount'] - ($byInv[(int) $inv['id']] ?? 0), 2);
            }
            [$alloc, , $left] = sd_spread($fid, $total, $due, $invs);
            if ($left > 0.004) {
                $skipped++;
                continue;
            }
            $target = [];
            foreach ($alloc as $a) {
                $target[(int) $a['invoice']['id']] = round((float) $a['amount'], 2);
            }
            $all = array_unique(array_merge(array_keys($target), array_keys($byInv)));
            $diff = array_filter($all, fn ($iid) => abs(($target[$iid] ?? 0) - ($byInv[$iid] ?? 0)) > 0.004);
            if (!$diff) {
                continue;
            }
            $tpl = $rows[0];
            Db::run('DELETE FROM invoice_payments WHERE id IN (' . implode(',', array_map(fn ($p) => (int) $p['id'], $rows)) . ')');
            foreach ($target as $iid => $amt) {
                Db::insert('invoice_payments', ['invoice_id' => $iid, 'amount' => $amt, 'paid_on' => $tpl['paid_on'], 'method' => $tpl['method'],
                    'note' => $tpl['note'], 'user_id' => $tpl['user_id'], 'batch_id' => $id, 'source' => 'smartdebit', 'ext_ref' => $refs[0]]);
            }
            $parts = [];
            foreach ($all as $iid) {
                $delta = round(($target[$iid] ?? 0) - ($byInv[$iid] ?? 0), 2);
                if (abs($delta) > 0.004) {
                    invoice_apply_payment_change($iid, $delta);
                    if ($delta > 0) {
                        dd_failures_paid($iid, $delta, (string) $tpl['paid_on']);
                        $moved += $delta;
                    }
                }
                if (isset($target[$iid])) {
                    $parts[] = money($target[$iid]) . ' on invoice #' . $iid;
                }
            }
            Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'author_name' => Auth::user()['name'] ?? 'Ops',
                'body' => 'Smart Debit collection of ' . fdate($due) . ' (' . money($total) . ') spread again so each invoice has its own instalment: ' . implode(', ', $parts) . '.']);
            Db::run('UPDATE sd_lines SET invoices = ? WHERE batch_id = ? AND ref = ? AND paid = 1 AND outcome = ?',
                [json_encode(array_map(fn ($iid) => ['id' => $iid, 'amount' => $target[$iid]], array_keys($target))), $id, $m[1], 'recorded']);
            $changed++;
        }
        Db::run('UPDATE payment_batches SET invoice_count = (SELECT COUNT(*) FROM invoice_payments WHERE batch_id = ?) WHERE id = ?', [$id, $id]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    } finally {
        unset($GLOBALS['invoice_note_quiet']);
    }
    audit('smartdebit_respread', 'payment_batch', $id, ['families' => $changed, 'moved' => round($moved, 2), 'skipped' => $skipped]);
    flash($changed ? "Spread again for $changed families (" . money($moved) . ' moved between their invoices), so each child\'s invoice has its own instalment. Family totals are unchanged.'
        : 'Nothing to change: every family\'s money is already spread by instalment.');
    redirect($back . '#owing');
}
