<?php
declare(strict_types=1);

/*
 * Smart Debit (Access PaySuite) → Ops. Upload the "List Disbursement Payments" CSV from a DD run (or the newer
 * PaySuite export: Reports & Analytics → Disbursements → the disbursement's eye icon → Download CSV):
 * Paid lines are recorded as Direct Debit payments on the family's unpaid invoices (oldest first),
 * Unpaid lines are recorded as failed Direct Debits (chase task etc., see ddfail.php).
 * Families are matched on the 6B CS Ref inside the Direct Debit ref (CS12345, BCS12345, CCS12345 …),
 * otherwise on the parent's name. Money already recorded around that date (from 6B, bulk payments or an
 * earlier upload) is not recorded again. Each run is a payment batch, so it can be undone.
 */

const SD_WINDOW_DAYS = 7;

function sd_file(string $token): string
{
    return APP_ROOT . '/storage/smartdebit-' . $token . '.csv';
}

function sd_money(string $v): float
{
    return round((float) preg_replace('/[^\d.\-]/', '', $v), 2);
}

/** Read the CSV into lines: ref, name, due (Y-m-d), amount, paid (bool), first (bool). */
function sd_read(string $file): array
{
    $fh = fopen($file, 'r');
    if (!$fh) {
        return [];
    }
    $head = fgetcsv($fh);
    if (!$head) {
        return [];
    }
    $head = array_map(fn($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $head);
    $col = array_flip($head);
    // The newer Access PaySuite export (Reports & Analytics → Disbursements → a disbursement → Download CSV, Dec 2026)
    // calls the columns "Bank Reference" and "Payment Type"; the old Smart Debit list called them "Direct debit ref" and "Type".
    foreach (['bank reference' => 'direct debit ref', 'payment type' => 'type'] as $new => $old) {
        if (isset($col[$new]) && !isset($col[$old])) {
            $col[$old] = $col[$new];
        }
    }
    foreach (['direct debit ref', 'due', 'amount', 'status'] as $need) {
        if (!isset($col[$need])) {
            fclose($fh);
            return [];
        }
    }
    $out = [];
    while (($r = fgetcsv($fh)) !== false) {
        $ref = trim((string) ($r[$col['direct debit ref']] ?? ''));
        if ($ref === '') {
            continue;
        }
        $d = DateTime::createFromFormat('!d/m/Y', trim((string) ($r[$col['due']] ?? '')));
        $out[] = [
            'ref' => $ref,
            'first' => trim((string) ($r[$col['first name']] ?? '')),
            'last' => trim((string) ($r[$col['surname']] ?? '')),
            'due' => $d ? $d->format('Y-m-d') : null,
            'amount' => sd_money((string) ($r[$col['amount']] ?? '0')),
            'paid' => strcasecmp(trim((string) ($r[$col['status']] ?? '')), 'Paid') === 0,
            'type' => trim((string) ($r[$col['type']] ?? '')),
        ];
    }
    fclose($fh);
    return $out;
}

/** Does the payer's surname belong to this family (family name, or a child's surname)? */
function sd_name_fits(array $f, string $last): bool
{
    if ($last === '') {
        return true;
    }
    if (stripos((string) $f['name'], $last) !== false) {
        return true;
    }
    return (bool) Db::value('SELECT 1 FROM children WHERE family_id = ? AND LOWER(last_name) = LOWER(?) LIMIT 1', [$f['id'], $last]);
}

/**
 * Family for a line. The CS Ref in the DD ref is used when the payer's name fits that family. If it doesn't
 * (refs are sometimes mistyped in Smart Debit), look for the payer by name, including a CS Ref with the same
 * digits in a different order. Returns 'by' = CS…, 'name', 'corrected' (ref was wrong) or 'check' (ref family,
 * name doesn't fit, nothing better found: only recorded if ticked).
 */
function sd_family(array $l): ?array
{
    $refFam = null;
    $num = null;
    if (preg_match('/CS[A-Z]?(\d{3,})$/i', $l['ref'], $m)) {
        $num = $m[1];
        $refFam = Db::one('SELECT id, name, legacy_id FROM families WHERE legacy_id = ?', [(int) $num]);
        if ($refFam && sd_name_fits($refFam, $l['last'])) {
            return $refFam + ['by' => 'CS' . $num];
        }
    }
    $byName = null;
    if ($l['last'] !== '') {
        $rows = Db::all('SELECT id, name, legacy_id FROM families WHERE LOWER(name) = LOWER(?) LIMIT 2', [trim($l['first'] . ' ' . $l['last'])]);
        if (count($rows) === 1) {
            $byName = $rows[0];
        } elseif ($num !== null) {
            // Same digits in another order (e.g. CS21529 typed for CS21592) and the surname fits.
            $sorted = str_split($num);
            sort($sorted);
            $hits = [];
            foreach (Db::all('SELECT id, name, legacy_id FROM families WHERE name LIKE ? AND legacy_id IS NOT NULL LIMIT 50', ['%' . $l['last'] . '%']) as $c) {
                $d = str_split((string) $c['legacy_id']);
                sort($d);
                if ($d === $sorted) {
                    $hits[] = $c;
                }
            }
            if (count($hits) === 1) {
                $byName = $hits[0];
            }
        }
    }
    if ($byName) {
        return $byName + ['by' => $refFam || $num !== null ? 'corrected' : 'name', 'ref_family' => $refFam['name'] ?? null];
    }
    if ($refFam) {
        return $refFam + ['by' => 'check'];
    }
    return null;
}

/** Unpaid invoices for a family, Direct Debit ones first, oldest first. */
function sd_open_invoices(int $familyId): array
{
    return Db::all(
        "SELECT i.id, i.total, i.paid_amount, i.status, i.method, i.issued_on, COALESCE(p.name, i.description) AS what
         FROM invoices i LEFT JOIN programmes p ON p.id = i.programme_id
         WHERE i.family_id = ? AND i.status IN ('not_paid','part_paid') AND i.total > i.paid_amount + 0.004
         ORDER BY (i.method = 'DIRECT_DEBIT' OR i.method IS NULL) DESC, i.issued_on, i.id",
        [$familyId]
    );
}

/** What each of a family's invoices should have had paid by a run's date, from the payment plan pills: invoice id => amount. */
function sd_due_by(int $familyId, string $due): array
{
    require_once dirname(__DIR__) . '/portal/pills.php';
    $cutoff = date('Y-m-d', strtotime($due . ' +' . (defined('SD_OWING_GRACE_DAYS') ? SD_OWING_GRACE_DAYS : 5) . ' days'));
    try {
        $pf = pills_for_family(Db::pdo(), $familyId, $due);
    } catch (Throwable $ex) {
        error_log('sd_due_by: ' . $ex->getMessage());
        return [];
    }
    $out = [];
    foreach ($pf['terms'] ?? [] as $t) {
        foreach ($t['rows'] ?? [] as $r) {
            $cum = 0.0;
            foreach ($r['pills'] ?? [] as $pill) {
                $pd = $pill['due'] ?: ($t['start'] <= $cutoff ? $t['start'] : null);
                if ($pd && $pd <= $cutoff) {
                    $cum += (float) $pill['amount'];
                }
            }
            $iid = (int) $r['invoice_id'];
            $out[$iid] = round(($out[$iid] ?? 0) + $cum, 2);
        }
    }
    return $out;
}

/**
 * 28 Dec 2026 (Matt): spread one collection over a family's invoices. First each invoice gets what's due on it by the run
 * (so £190 for two children on Split puts £95 on each, not £185 on one and £5 on the other), then anything left over goes
 * on the oldest first, as before. $invoices: rows with id, total and paid_amount, in sd_open_invoices() order.
 * Returns [allocations (invoice, amount) in invoice order, the invoices with paid_amount moved on, amount left over].
 */
function sd_spread(int $familyId, float $amount, string $due, array $invoices): array
{
    $left = round($amount, 2);
    if ($left <= 0.004 || !$invoices) {
        return [[], $invoices, max(0, $left)];
    }
    $dueBy = sd_due_by($familyId, $due);
    $got = [];
    foreach ([true, false] as $instalmentsFirst) {
        foreach ($invoices as $i => $inv) {
            if ($left <= 0.004) {
                break 2;
            }
            $owed = round((float) $inv['total'] - (float) $inv['paid_amount'], 2);
            $room = $instalmentsFirst ? min($owed, round(($dueBy[(int) $inv['id']] ?? 0) - (float) $inv['paid_amount'], 2)) : $owed;
            if ($room <= 0.004) {
                continue;
            }
            $amt = round(min($room, $left), 2);
            $got[$i] = round(($got[$i] ?? 0) + $amt, 2);
            $invoices[$i]['paid_amount'] = round((float) $inv['paid_amount'] + $amt, 2);
            $left = round($left - $amt, 2);
        }
    }
    $alloc = [];
    ksort($got);
    foreach ($got as $i => $amt) {
        $inv = $invoices[$i];
        $inv['paid_amount'] = round((float) $inv['paid_amount'] - $amt, 2); // the row as it was before this money
        $alloc[] = ['invoice' => $inv, 'amount' => $amt];
    }
    return [$alloc, $invoices, max(0, $left)];
}

/** Money already recorded for a family around a DD date (6B payment lines and Ops payments). */
function sd_already(int $familyId, string $due, array $skipRefs): float
{
    $from = date('Y-m-d', strtotime($due . ' -' . SD_WINDOW_DAYS . ' days'));
    $to = date('Y-m-d', strtotime($due . ' +' . SD_WINDOW_DAYS . ' days'));
    $ops = (float) Db::value(
        "SELECT COALESCE(SUM(ip.amount), 0) FROM invoice_payments ip JOIN invoices i ON i.id = ip.invoice_id
         WHERE i.family_id = ? AND ip.method = 'DIRECT_DEBIT' AND ip.paid_on BETWEEN ? AND ?",
        [$familyId, $from, $to]
    );
    // 6B lines that aren't already counted as an Ops payment of the same amount and date.
    $sixB = (float) Db::value(
        "SELECT COALESCE(SUM(b.amount), 0) FROM invoice_6b_payments b JOIN invoices i ON i.id = b.invoice_id
         WHERE i.family_id = ? AND b.paid_on BETWEEN ? AND ?
           AND NOT EXISTS (SELECT 1 FROM invoice_payments ip WHERE ip.invoice_id = b.invoice_id AND ABS(ip.amount - b.amount) < 0.005
                           AND ABS(DATEDIFF(ip.paid_on, b.paid_on)) <= ?)",
        [$familyId, $from, $to, SD_WINDOW_DAYS]
    );
    return round($ops + $sixB, 2);
}

/** Work out what an upload would do. Nothing is written. */
function sd_plan(array $lines, array $include = []): array
{
    $plan = ['families' => [], 'unmatched' => [], 'checks' => [], 'bad' => 0, 'due' => null,
        'totals' => ['paid' => 0.0, 'unpaid' => 0.0, 'record' => 0.0, 'already' => 0.0, 'fail' => 0.0, 'over' => 0.0]];
    foreach ($lines as $l) {
        if (!$l['due'] || $l['amount'] <= 0) {
            $plan['bad']++;
            continue;
        }
        $plan['due'] = $plan['due'] ?? $l['due'];
        $plan['totals'][$l['paid'] ? 'paid' : 'unpaid'] += $l['amount'];
        $f = sd_family($l);
        if (!$f) {
            $plan['unmatched'][] = $l;
            continue;
        }
        if ($f['by'] === 'check') {
            $plan['checks'][] = $l + ['family' => $f];
            if (!in_array($l['ref'], $include, true)) {
                continue;
            }
        }
        $key = $f['id'] . '|' . $l['due'];
        $plan['families'][$key] ??= ['family' => $f, 'due' => $l['due'], 'lines' => [], 'paid' => 0.0, 'unpaid' => 0.0];
        $plan['families'][$key]['lines'][] = $l;
        $plan['families'][$key][$l['paid'] ? 'paid' : 'unpaid'] += $l['amount'];
    }
    foreach ($plan['families'] as $key => $g) {
        $fid = (int) $g['family']['id'];
        $refs = array_column($g['lines'], 'ref');
        $done = Db::value('SELECT COUNT(*) FROM invoice_payments WHERE ext_ref IN (' . implode(',', array_fill(0, count($refs), '?')) . ')',
            array_map(fn($r) => 'SD:' . $r . ':' . $g['due'], $refs));
        $already = $done ? $g['paid'] : min($g['paid'], sd_already($fid, $g['due'], $refs));
        $toRecord = round($g['paid'] - $already, 2);
        // each invoice's instalment first, then oldest first (sd_spread, 28 Dec 2026)
        [$alloc, $invoices, $left] = sd_spread($fid, $toRecord, (string) $g['due'], sd_open_invoices($fid));
        // Failed collections go against what's still owed after the paid money is applied.
        $fail = [];
        if ($g['unpaid'] > 0) {
            $need = $g['unpaid'];
            foreach ($invoices as $inv) {
                $owed = round((float) $inv['total'] - (float) $inv['paid_amount'], 2);
                if ($owed <= 0.004 || $need <= 0.004) {
                    continue;
                }
                $fail[] = $inv;
                $need = round($need - $owed, 2);
            }
        }
        $plan['families'][$key] += ['already' => round($already, 2), 'record' => round($toRecord - max(0, $left), 2),
            'over' => max(0, $left), 'alloc' => $alloc, 'fail' => $fail];
        $plan['totals']['already'] += $already;
        $plan['totals']['record'] += $toRecord - max(0, $left);
        $plan['totals']['over'] += max(0, $left);
        $plan['totals']['fail'] += $fail ? $g['unpaid'] : 0;
    }
    uasort($plan['families'], fn($a, $b) => [$b['unpaid'] > 0, $b['over'] > 0, $a['family']['name']] <=> [$a['unpaid'] > 0, $a['over'] > 0, $b['family']['name']]);
    $plan['totals'] = array_map(fn($v) => round($v, 2), $plan['totals']);
    return $plan;
}

/** GET /invoices/smart-debit */
function sd_page(): void
{
    require_finance();
    $recent = Db::all("SELECT b.*, u.name AS user_name FROM payment_batches b LEFT JOIN users u ON u.id = b.user_id
                       WHERE b.rule LIKE 'Smart Debit%' ORDER BY b.id DESC LIMIT 8");
    render('invoices/smartdebit', ['plan' => null, 'recent' => $recent, 'title' => 'Smart Debit import']);
}

/** POST /invoices/smart-debit — upload and preview. */
function sd_upload(): void
{
    require_finance();
    $f = $_FILES['csv'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5_000_000 || !preg_match('/\.csv$/i', (string) $f['name'])) {
        flash('Choose the disbursement payments CSV from Access PaySuite (Reports & Analytics → Disbursements → the run → Download CSV).', 'bad');
        redirect('/invoices/smart-debit');
    }
    $token = bin2hex(random_bytes(12));
    move_uploaded_file($f['tmp_name'], sd_file($token));
    $lines = sd_read(sd_file($token));
    if (!$lines) {
        @unlink(sd_file($token));
        flash("That doesn't look like the Smart Debit payments list (it needs Bank Reference or Direct debit ref, Due, Amount and Status columns).", 'bad');
        redirect('/invoices/smart-debit');
    }
    render('invoices/smartdebit', ['plan' => sd_plan($lines), 'token' => $token, 'filename' => (string) $f['name'], 'recent' => [],
        'title' => 'Smart Debit import']);
}

/** POST /invoices/smart-debit/confirm — record it. */
function sd_confirm(): void
{
    require_finance();
    $token = (string) input('token', '');
    if (!preg_match('/^[a-f0-9]{24}$/', $token) || !is_file(sd_file($token))) {
        flash('That upload has expired. Upload the file again.', 'bad');
        redirect('/invoices/smart-debit');
    }
    $plan = sd_plan(sd_read(sd_file($token)), array_map('strval', (array) ($_POST['include'] ?? [])));
    $due = $plan['due'] ?? date('Y-m-d');
    $paidOn = min($due, date('Y-m-d'));
    $assign = (int) input('assign_to', 0) ?: null;
    $recorded = 0;
    $total = 0.0;
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $batchId = (int) Db::insert('payment_batches', ['paid_on' => $paidOn, 'method' => 'DIRECT_DEBIT', 'rule' => 'Smart Debit import',
            'note' => 'Smart Debit run ' . fdate($due), 'user_id' => Auth::id()]);
        $failIds = [];
        foreach ($plan['families'] as $g) {
            $ref = 'SD:' . $g['lines'][0]['ref'] . ':' . $g['due'];
            foreach ($g['alloc'] as $a) {
                if ($a['amount'] <= 0) {
                    continue;
                }
                $iid = (int) $a['invoice']['id'];
                Db::insert('invoice_payments', ['invoice_id' => $iid, 'amount' => $a['amount'], 'paid_on' => $paidOn, 'method' => 'DIRECT_DEBIT',
                    'note' => 'Smart Debit ' . implode(', ', array_column($g['lines'], 'ref')), 'user_id' => Auth::id(), 'batch_id' => $batchId,
                    'source' => 'smartdebit', 'ext_ref' => $ref]);
                invoice_apply_payment_change($iid, $a['amount']);
                dd_failures_paid($iid, $a['amount'], $paidOn);
                $recorded++;
                $total += $a['amount'];
            }
            foreach ($g['fail'] as $inv) {
                $failIds[(int) $inv['id']] = 'SD:' . $g['lines'][0]['ref'] . ':' . $g['due'];
            }
        }
        Db::run('UPDATE payment_batches SET invoice_count = ?, total = ? WHERE id = ?', [$recorded, round($total, 2), $batchId]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    // Failures (their own transaction inside), skipping any already recorded from an earlier upload.
    $failed = 0;
    $familiesFailed = 0;
    if ($failIds) {
        $fresh = array_filter(array_keys($failIds), fn($iid) => !Db::value('SELECT 1 FROM dd_failures WHERE invoice_id = ? AND ext_ref = ?', [$iid, $failIds[$iid]]));
        if ($fresh) {
            [$failed, , $familiesFailed] = dd_record_failures($fresh, $paidOn, null, 'Returned unpaid by Smart Debit (run ' . fdate($due) . ')', false, $assign);
            foreach ($fresh as $iid) {
                Db::run('UPDATE dd_failures SET ext_ref = ? WHERE invoice_id = ? AND ext_ref IS NULL AND failed_on = ?', [$failIds[$iid], $iid, $paidOn]);
            }
        }
    }
    // 16 Nov 2026: keep the file's totals for the monthly reconciliation (autopilotrep.php)
    if (function_exists('ap_sd_run_log')) {
        try {
            ap_sd_run_log($batchId, sd_read(sd_file($token)), (string) $due);
        } catch (Throwable $ex) {
            error_log('sd_runs: ' . $ex->getMessage());
        }
    }
    // 21 Dec 2026: keep every line and what happened to it, for the run review (controllers/sdrecon.php)
    if (function_exists('sd_lines_save')) {
        try {
            sd_lines_save($batchId, $plan, array_map('strval', (array) ($_POST['include'] ?? [])));
        } catch (Throwable $ex) {
            error_log('sd_lines: ' . $ex->getMessage());
        }
    }
    @unlink(sd_file($token));
    audit('smartdebit_import', 'payment_batch', $batchId, ['payments' => $recorded, 'total' => round($total, 2), 'failed' => $failed, 'due' => $due]);
    if ($recorded === 0) {
        Db::run('UPDATE payment_batches SET undone_at = NOW(), undone_by = ?, note = CONCAT(note, " (nothing new)") WHERE id = ?', [Auth::id(), $batchId]);
    }
    flash(money($total) . " recorded on $recorded invoices from the Smart Debit run of " . fdate($due) . '.'
        . ($failed ? " $failed failed Direct Debits recorded for $familiesFailed families, with chase tasks." : '')
        . ($plan['unmatched'] ? ' ' . count($plan['unmatched']) . ' lines need matching by hand (listed under To sort).' : ''));
    redirect(function_exists('sd_run_page') ? "/invoices/smart-debit/run/$batchId" : ($recorded ? "/invoices/batches/$batchId" : '/invoices/smart-debit'));
}
