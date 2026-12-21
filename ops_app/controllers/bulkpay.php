<?php
declare(strict_types=1);

/*
 * Bulk payments, e.g. on Direct Debit day: tick a batch of invoices and record a payment on each.
 * Every run is saved as a batch so it can be checked afterwards, or undone if it was a mistake.
 */

const BULK_RULES = [
    'full' => 'Pay the full balance',
    'split' => 'Pay one instalment',
    'fixed' => 'Pay a set amount',
];

/** Amount to record on one invoice under a rule. Never more than is owed. */
function bulk_amount(array $inv, string $rule, int $instalments, ?float $fixed): float
{
    $owed = round((float) $inv['total'] - (float) $inv['paid_amount'], 2);
    if ($owed <= 0) {
        return 0.0;
    }
    $amount = match ($rule) {
        'split' => round((float) $inv['total'] / max(1, $instalments), 2),
        'fixed' => (float) $fixed,
        default => $owed,
    };
    // If what would be left is just pennies (rounding on the last instalment), take it all.
    if ($owed - $amount < 1.00) {
        $amount = $owed;
    }
    return round(min($amount, $owed), 2);
}

function bulk_filters(): array
{
    $method = (string) input('method', 'DIRECT_DEBIT');
    return [
        'method' => isset(PAY_METHODS[$method]) || $method === 'any' ? $method : 'DIRECT_DEBIT',
        'q' => mb_substr((string) input('q', ''), 0, 100),
        'from' => valid_date((string) input('from', '')) ? (string) input('from') : '',
        'to' => valid_date((string) input('to', '')) ? (string) input('to') : '',
    ];
}

/** Unpaid and part-paid invoices matching the filters. */
function bulk_invoices(array $f, ?array $ids = null): array
{
    $where = ["i.status IN ('not_paid','part_paid')", 'i.total > i.paid_amount'];
    $params = [];
    if ($f['method'] === 'DIRECT_DEBIT') {
        // Imported invoices often have no method of their own: count them as Direct Debit when the family pays by DD.
        $where[] = "(i.method = 'DIRECT_DEBIT' OR (i.method IS NULL AND f.dd_status = 'DD'))";
    } elseif ($f['method'] !== 'any') {
        $where[] = 'i.method = ?';
        $params[] = $f['method'];
    }
    if ($f['q'] !== '') {
        $where[] = '(p.name LIKE ? OR f.name LIKE ? OR i.description LIKE ?)';
        array_push($params, "%{$f['q']}%", "%{$f['q']}%", "%{$f['q']}%");
    }
    if ($f['from'] !== '') {
        $where[] = 'i.issued_on >= ?';
        $params[] = $f['from'];
    }
    if ($f['to'] !== '') {
        $where[] = 'i.issued_on <= ?';
        $params[] = $f['to'];
    }
    if ($ids !== null) {
        if (!$ids) {
            return [];
        }
        $where[] = 'i.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
        array_push($params, ...$ids);
    }
    return Db::all(
        "SELECT i.id, i.total, i.paid_amount, i.status, i.method, i.issued_on, i.family_id,
                f.name AS family, f.dd_status, COALESCE(p.name, i.description) AS what,
                (SELECT COUNT(*) FROM invoice_payments ip WHERE ip.invoice_id = i.id) AS payments
         FROM invoices i LEFT JOIN families f ON f.id = i.family_id LEFT JOIN programmes p ON p.id = i.programme_id
         WHERE " . implode(' AND ', $where) . ' ORDER BY f.name, i.issued_on LIMIT 3000',
        $params
    );
}

function bulk_pay_page(): void
{
    require_finance();
    $f = bulk_filters();
    $rows = bulk_invoices($f);
    $batches = Db::all(
        'SELECT b.*, u.name AS user_name FROM payment_batches b LEFT JOIN users u ON u.id = b.user_id ORDER BY b.id DESC LIMIT 10'
    );
    $failed = dd_open_failures(array_map('intval', array_column($rows, 'id')));
    $ddSkipped = function_exists('dd_skip_invoices') ? dd_skip_invoices(array_map('intval', array_column($rows, 'id'))) : [];
    $staffUsers = Db::all('SELECT id, name FROM users WHERE active = 1 ORDER BY name');
    render('invoices/bulk', compact('f', 'rows', 'batches', 'failed', 'staffUsers', 'ddSkipped') + ['title' => 'Bulk payments']);
}

function bulk_pay_run(): void
{
    require_finance();
    $f = bulk_filters();
    $ids = array_values(array_unique(array_map('intval', (array) ($_POST['ids'] ?? []))));
    $rule = (string) input('rule', 'split');
    $rule = isset(BULK_RULES[$rule]) ? $rule : 'split';
    $instalments = max(1, min(12, (int) input('instalments', 3)));
    $fixed = parse_money(input('fixed', ''));
    $date = (string) input('paid_on', date('Y-m-d'));
    $method = (string) input('pay_method', 'DIRECT_DEBIT');
    $note = mb_substr((string) input('note', ''), 0, 255);
    $back = url('/invoices/bulk-pay', ['method' => $f['method'], 'q' => $f['q'], 'from' => $f['from'], 'to' => $f['to']]);

    if (!$ids) {
        flash('Tick at least one invoice.', 'bad');
        redirect($back);
    }
    if (!valid_date($date) || $date > date('Y-m-d')) {
        flash('Enter the date the money came in (not in the future).', 'bad');
        redirect($back);
    }
    if ($rule === 'fixed' && ($fixed === null || $fixed <= 0)) {
        flash('Enter the amount to record on each invoice.', 'bad');
        redirect($back);
    }
    if (!isset(PAY_METHODS[$method])) {
        $method = 'DIRECT_DEBIT';
    }
    $ruleLabel = match ($rule) {
        'split' => "1 of $instalments instalments",
        'fixed' => money($fixed) . ' each',
        default => 'Full balance',
    };

    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $batchId = Db::insert('payment_batches', ['paid_on' => $date, 'method' => $method, 'rule' => $ruleLabel,
            'note' => $note ?: null, 'user_id' => Auth::id()]);
        $count = 0;
        $total = 0.0;
        $skipped = 0;
        // Re-read each invoice inside the transaction so nothing is paid twice or overpaid.
        foreach (bulk_invoices(['method' => 'any', 'q' => '', 'from' => '', 'to' => ''], $ids) as $inv) {
            $amount = bulk_amount($inv, $rule, $instalments, $fixed);
            // Guard against running the same day twice (or a double click): skip anything already paid this way on this date.
            $dup = Db::value('SELECT COUNT(*) FROM invoice_payments WHERE invoice_id = ? AND paid_on = ? AND method = ?', [$inv['id'], $date, $method]);
            if ($amount <= 0 || $dup) {
                $skipped += $dup ? 1 : 0;
                continue;
            }
            Db::insert('invoice_payments', ['invoice_id' => $inv['id'], 'amount' => $amount, 'paid_on' => $date, 'method' => $method,
                'note' => $note ?: ('Bulk payment #' . $batchId), 'user_id' => Auth::id(), 'batch_id' => $batchId]);
            invoice_apply_payment_change((int) $inv['id'], $amount);
            dd_failures_paid((int) $inv['id'], $amount, $date);
            $count++;
            $total += $amount;
        }
        if ($count === 0) {
            $pdo->rollBack();
            flash('Nothing recorded.' . ($skipped ? " All $skipped already had a " . method_label($method) . ' payment on ' . fdate($date) . '.' : ' Nothing was owed on the ticked invoices.'), 'bad');
            redirect($back);
        }
        Db::run('UPDATE payment_batches SET invoice_count = ?, total = ? WHERE id = ?', [$count, round($total, 2), $batchId]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('bulk_payment', 'payment_batch', $batchId, ['invoices' => $count, 'total' => round($total, 2), 'paid_on' => $date, 'rule' => $ruleLabel]);
    flash(money($total) . " recorded on $count invoices (" . method_label($method) . ', ' . fdate($date) . ').'
        . ($skipped ? " $skipped skipped because they already had a " . method_label($method) . ' payment on that date.' : ''));
    redirect("/invoices/batches/$batchId");
}

function bulk_batch_show(int $id): void
{
    require_finance();
    $batch = Db::one('SELECT b.*, u.name AS user_name, x.name AS undone_name FROM payment_batches b
        LEFT JOIN users u ON u.id = b.user_id LEFT JOIN users x ON x.id = b.undone_by WHERE b.id = ?', [$id]) ?? not_found();
    $rows = Db::all(
        "SELECT ip.*, i.total, i.paid_amount, i.status, f.name AS family, COALESCE(p.name, i.description) AS what
         FROM invoice_payments ip JOIN invoices i ON i.id = ip.invoice_id
         LEFT JOIN families f ON f.id = i.family_id LEFT JOIN programmes p ON p.id = i.programme_id
         WHERE ip.batch_id = ? ORDER BY f.name",
        [$id]
    );
    render('invoices/batch', compact('batch', 'rows') + ['title' => 'Bulk payment #' . $id]);
}

/** Take back every payment a batch recorded (those not already removed by hand). */
function bulk_batch_undo(int $id): void
{
    require_finance();
    $batch = Db::one('SELECT * FROM payment_batches WHERE id = ?', [$id]) ?? not_found();
    if ($batch['undone_at']) {
        flash('That batch was already undone.', 'bad');
        redirect("/invoices/batches/$id");
    }
    $n = 0;
    $total = 0.0;
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        foreach (Db::all('SELECT * FROM invoice_payments WHERE batch_id = ?', [$id]) as $p) {
            Db::run('DELETE FROM invoice_payments WHERE id = ?', [$p['id']]);
            invoice_apply_payment_change((int) $p['invoice_id'], -(float) $p['amount']);
            $n++;
            $total += (float) $p['amount'];
        }
        Db::run('UPDATE payment_batches SET undone_at = NOW(), undone_by = ? WHERE id = ?', [Auth::id(), $id]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('bulk_payment_undone', 'payment_batch', $id, ['payments' => $n, 'total' => round($total, 2)]);
    flash("Batch undone: " . money($total) . " taken off $n invoices.");
    redirect("/invoices/batches/$id");
}
