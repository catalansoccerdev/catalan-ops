<?php
declare(strict_types=1);

/*
 * Failed Direct Debits: flag the invoice and family, create a chase task, and track it until it's sorted.
 * A failure closes itself when a payment is recorded on that invoice.
 */

const DD_FAIL_REASONS = [
    'Insufficient funds',
    'Direct Debit cancelled by the parent',
    'No Direct Debit in place',
    'Account closed or transferred',
    'Payment disputed (indemnity claim)',
    'Other',
];
const DD_RESOLUTIONS = [
    'Will be collected in the next DD run',
    'New Direct Debit set up',
    'Written off',
    'Child left — invoice voided',
    'Other',
];
const DD_TASK_BOARD = 'Failed payments';

/** Open (unresolved) failures for some invoices, keyed by invoice id. */
function dd_open_failures(array $invoiceIds): array
{
    if (!$invoiceIds) {
        return [];
    }
    $rows = Db::all('SELECT * FROM dd_failures WHERE resolved_at IS NULL AND invoice_id IN (' . implode(',', array_fill(0, count($invoiceIds), '?')) . ')', array_values($invoiceIds));
    $out = [];
    foreach ($rows as $r) {
        $out[(int) $r['invoice_id']] = $r;
    }
    return $out;
}

/** Close any open failure on an invoice once money comes in, and tick off its chase task if nothing else is open on it. */
function dd_failures_paid(int $invoiceId, float $amount, string $date): void
{
    $open = Db::all('SELECT * FROM dd_failures WHERE invoice_id = ? AND resolved_at IS NULL', [$invoiceId]);
    foreach ($open as $f) {
        dd_failure_close($f, 'Paid ' . money($amount) . ' on ' . fdate($date));
    }
}

function dd_failure_close(array $f, string $resolution): void
{
    Db::run('UPDATE dd_failures SET resolved_at = NOW(), resolved_by = ?, resolution = ? WHERE id = ?', [Auth::id(), mb_substr($resolution, 0, 255), $f['id']]);
    audit('dd_failure_resolved', 'invoice', (int) $f['invoice_id'], ['failure_id' => (int) $f['id'], 'resolution' => $resolution]);
    if ($f['task_id'] && !Db::value('SELECT COUNT(*) FROM dd_failures WHERE task_id = ? AND resolved_at IS NULL', [$f['task_id']])) {
        Db::run('UPDATE tasks SET done_at = NOW(), done_by = ? WHERE id = ? AND done_at IS NULL', [Auth::id(), $f['task_id']]);
    }
}

/**
 * Record failures on a set of invoices. One chase task per family.
 * Returns [recorded, skipped, families].
 */
function dd_record_failures(array $ids, string $date, ?string $reason, ?string $note, bool $cancelDd, ?int $assignTo): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) {
        return [0, 0, 0];
    }
    $invoices = Db::all(
        "SELECT i.*, f.name AS family, f.dd_status, COALESCE(p.name, i.description) AS what
         FROM invoices i LEFT JOIN families f ON f.id = i.family_id LEFT JOIN programmes p ON p.id = i.programme_id
         WHERE i.id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')',
        $ids
    );
    $open = dd_open_failures($ids);
    $byFamily = [];
    $skipped = 0;
    foreach ($invoices as $inv) {
        $owed = round((float) $inv['total'] - (float) $inv['paid_amount'], 2);
        if ($inv['status'] === 'void' || $owed <= 0 || isset($open[(int) $inv['id']])) {
            $skipped++;
            continue;
        }
        $byFamily[(int) $inv['family_id']][] = $inv + ['owed' => $owed];
    }
    $recorded = 0;
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        foreach ($byFamily as $familyId => $list) {
            $sum = array_sum(array_column($list, 'owed'));
            $first = $list[0];
            $title = 'Chase failed Direct Debit — ' . ($first['family'] ?: 'family') . ' owes ' . money($sum)
                . ($reason ? ' (' . $reason . ')' : '') . '. Invoice' . (count($list) > 1 ? 's' : '') . ' #'
                . implode(', #', array_column($list, 'id')) . '.';
            $taskId = Db::insert('tasks', [
                'title' => $title, 'board' => DD_TASK_BOARD, 'assigned_to' => $assignTo ?: null,
                'due_on' => date('Y-m-d', strtotime('+2 days')),
                'related_type' => $familyId ? 'family' : null, 'related_id' => $familyId ?: null, 'created_by' => Auth::id(),
            ]);
            foreach ($list as $inv) {
                $fid = Db::insert('dd_failures', ['invoice_id' => $inv['id'], 'family_id' => $familyId ?: null, 'owed' => $inv['owed'],
                    'failed_on' => $date, 'reason' => $reason, 'note' => $note ?: null, 'task_id' => $taskId, 'user_id' => Auth::id()]);
                audit('dd_failed', 'invoice', (int) $inv['id'], ['failure_id' => $fid, 'failed_on' => $date, 'reason' => $reason]);
                $recorded++;
            }
            if ($familyId) {
                Db::insert('notes', ['related_type' => 'family', 'related_id' => $familyId, 'user_id' => Auth::id(),
                    'body' => 'Direct Debit failed on ' . fdate($date) . ($reason ? ' (' . $reason . ')' : '') . '. Owes ' . money($sum) . '.'
                        . ($note ? ' ' . $note : '') . ($cancelDd ? ' Direct Debit marked as cancelled.' : '')]);
                if ($cancelDd && $first['dd_status'] !== 'CXL') {
                    Db::run("UPDATE families SET dd_status = 'CXL' WHERE id = ?", [$familyId]);
                    audit('family_dd_cancelled', 'family', $familyId, ['was' => $first['dd_status'], 'via' => 'failed DD']);
                }
            }
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    return [$recorded, $skipped, count($byFamily)];
}

function dd_fail_input(): array
{
    $date = (string) input('failed_on', date('Y-m-d'));
    $r = (string) input('fail_reason', '');
    return [
        'date' => valid_date($date) && $date <= date('Y-m-d') ? $date : null,
        'reason' => in_array($r, DD_FAIL_REASONS, true) ? $r : null,
        'note' => mb_substr((string) input('fail_note', ''), 0, 255),
        'cancel' => input('cancel_dd') === '1',
        'assign' => (int) input('assign_to', 0) ?: null,
    ];
}

/** From one invoice's page. */
function invoices_dd_failed(int $id): void
{
    Auth::require();
    $in = dd_fail_input();
    if (!$in['date']) {
        flash('Enter the date it failed (not in the future).', 'bad');
        redirect("/invoices/$id");
    }
    [$n, $skipped] = dd_record_failures([$id], $in['date'], $in['reason'], $in['note'], $in['cancel'], $in['assign']);
    flash($n ? 'Failed Direct Debit recorded and a chase task created on the "' . DD_TASK_BOARD . '" board.'
        : 'Nothing recorded — the invoice is already flagged, paid or void.', $n ? 'ok' : 'bad');
    redirect("/invoices/$id");
}

/** From the bulk payments page: the ticked invoices. */
function bulk_dd_failed(): void
{
    require_finance();
    $f = bulk_filters();
    $back = url('/invoices/bulk-pay', ['method' => $f['method'], 'q' => $f['q'], 'from' => $f['from'], 'to' => $f['to']]);
    $in = dd_fail_input();
    $ids = (array) ($_POST['ids'] ?? []);
    if (!$ids || !$in['date']) {
        flash(!$ids ? 'Tick the invoices whose payment failed.' : 'Enter the date it failed (not in the future).', 'bad');
        redirect($back);
    }
    [$n, $skipped, $families] = dd_record_failures($ids, $in['date'], $in['reason'], $in['note'], $in['cancel'], $in['assign']);
    flash("Recorded $n failed Direct Debits for $families families, with a chase task for each." . ($skipped ? " $skipped skipped (already flagged, paid or void)." : '')
        . ' They now start unticked here.', $n ? 'ok' : 'bad');
    redirect($back);
}

function report_failed_dd(): void
{
    Auth::require();
    $show = input('show') === 'resolved' ? 'resolved' : 'open';
    $rows = Db::all(
        "SELECT d.*, i.total, i.paid_amount, i.status AS inv_status, f.name AS family, f.phone, f.dd_status,
                COALESCE(p.name, i.description) AS what, t.done_at AS task_done, COALESCE(u.name, t.assignee_name) AS assignee,
                rb.name AS resolved_name
         FROM dd_failures d JOIN invoices i ON i.id = d.invoice_id
         LEFT JOIN families f ON f.id = d.family_id LEFT JOIN programmes p ON p.id = i.programme_id
         LEFT JOIN tasks t ON t.id = d.task_id LEFT JOIN users u ON u.id = t.assigned_to LEFT JOIN users rb ON rb.id = d.resolved_by
         WHERE " . ($show === 'open' ? 'd.resolved_at IS NULL' : 'd.resolved_at >= NOW() - INTERVAL 60 DAY') . '
         ORDER BY ' . ($show === 'open' ? 'd.failed_on, f.name' : 'd.resolved_at DESC') . ' LIMIT 500'
    );
    $counts = Db::one("SELECT SUM(resolved_at IS NULL) AS open_n, COALESCE(SUM(IF(resolved_at IS NULL, owed, 0)), 0) AS open_owed,
        SUM(resolved_at >= NOW() - INTERVAL 60 DAY) AS resolved_n FROM dd_failures");
    render('reports/failed_dd', compact('rows', 'show', 'counts') + ['title' => 'Failed Direct Debits']);
}

function dd_failure_resolve(int $id): void
{
    Auth::require();
    $f = Db::one('SELECT * FROM dd_failures WHERE id = ?', [$id]) ?? not_found();
    if ($f['resolved_at']) {
        flash('Already sorted.', 'bad');
        redirect('/reports/failed-dd');
    }
    $r = (string) input('resolution', '');
    $note = mb_substr((string) input('resolution_note', ''), 0, 200);
    if (!in_array($r, DD_RESOLUTIONS, true) || ($r === 'Other' && $note === '')) {
        flash('Pick how it was sorted' . ($r === 'Other' ? ' and add a note' : '') . '.', 'bad');
        redirect('/reports/failed-dd');
    }
    dd_failure_close($f, $r . ($note !== '' ? ' — ' . $note : ''));
    if ($f['family_id']) {
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $f['family_id'], 'user_id' => Auth::id(),
            'body' => 'Failed Direct Debit on invoice #' . (int) $f['invoice_id'] . ' sorted: ' . $r . ($note !== '' ? ' — ' . $note : '') . '.']);
    }
    flash('Marked as sorted.');
    redirect((string) input('back', '/reports/failed-dd') === '/reports/failed-dd' ? '/reports/failed-dd' : '/invoices/' . (int) $f['invoice_id']);
}
