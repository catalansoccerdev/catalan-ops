<?php
declare(strict_types=1);

/*
 * A family's payment history: every payment on every invoice, newest first, with a running total.
 * Payments come from three places: taken in Ops (invoice_payments), the dated payment lines in the
 * 6B export (invoice_6b_payments), and, for invoices imported before those lines were kept, the
 * amount 6B said was paid with no breakdown.
 */

/** GET /families/{id}/payments */
function families_payments(int $id): void
{
    Auth::require();
    $family = Db::one('SELECT id, name, email, phone FROM families WHERE id = ?', [$id]) ?? not_found();
    $invoices = Db::all(
        'SELECT i.id, i.total, i.paid_amount, i.status, i.method, i.paid_on, i.issued_on, i.description, i.notes, p.name AS programme
         FROM invoices i LEFT JOIN programmes p ON p.id = i.programme_id
         WHERE i.family_id = ? ORDER BY i.issued_on, i.id',
        [$id]
    );
    $byId = [];
    foreach ($invoices as $i) {
        $i['label'] = $i['programme'] ?: ($i['description'] ?: ($i['notes'] ?: 'Invoice #' . $i['id']));
        $byId[(int) $i['id']] = $i;
    }

    $rows = [];
    $ops = [];
    $sixb = [];
    if ($byId) {
        $in = implode(',', array_keys($byId));
        foreach (Db::all("SELECT ip.*, u.name AS author FROM invoice_payments ip LEFT JOIN users u ON u.id = ip.user_id WHERE ip.invoice_id IN ($in)") as $p) {
            $ops[(int) $p['invoice_id']][] = $p;
        }
        foreach (Db::all("SELECT * FROM invoice_6b_payments WHERE invoice_id IN ($in) ORDER BY n") as $p) {
            $sixb[(int) $p['invoice_id']][] = $p;
        }
    }
    foreach ($byId as $iid => $i) {
        $opsSum = 0.0;
        foreach ($ops[$iid] ?? [] as $p) {
            $opsSum += (float) $p['amount'];
            $rows[] = ['date' => $p['paid_on'], 'amount' => (float) $p['amount'], 'method' => $p['method'], 'invoice' => $i,
                'source' => 'Ops', 'who' => $p['author'], 'note' => $p['note'], 'sort' => (int) $p['id']];
        }
        // 6B's own lines, capped at what 6B is counted for on the invoice (Ops payments come on top).
        $sixbRoom = max(0.0, round((float) $i['paid_amount'] - $opsSum, 2));
        $sixbSum = 0.0;
        foreach ($sixb[$iid] ?? [] as $p) {
            $sixbSum += (float) $p['amount'];
            $rows[] = ['date' => $p['paid_on'] ?: ($i['paid_on'] ?: $i['issued_on']), 'amount' => (float) $p['amount'], 'method' => $p['method'],
                'invoice' => $i, 'source' => '6B', 'who' => null, 'note' => $p['paid_on'] ? null : 'No date in 6B', 'sort' => 0];
        }
        $rest = round($sixbRoom - $sixbSum, 2);
        if ($rest > 0.005) {
            $rows[] = ['date' => $i['paid_on'] ?: $i['issued_on'], 'amount' => $rest, 'method' => $i['method'], 'invoice' => $i,
                'source' => '6B', 'who' => null, 'note' => 'Paid in 6B (no breakdown yet: re-import the 6B invoices export)', 'sort' => 0];
        }
    }
    usort($rows, fn($a, $b) => [(string) $a['date'], $a['sort']] <=> [(string) $b['date'], $b['sort']]);
    $running = 0.0;
    foreach ($rows as &$r) {
        if ($r['invoice']['status'] !== 'void') {
            $running += $r['amount'];
        }
        $r['running'] = round($running, 2);
    }
    unset($r);
    $rows = array_reverse($rows);

    $live = array_filter($byId, fn($i) => $i['status'] !== 'void');
    $totals = [
        'invoiced' => array_sum(array_map(fn($i) => (float) $i['total'], $live)),
        'paid' => array_sum(array_map(fn($i) => (float) $i['paid_amount'], $live)),
        'invoices' => count($live),
        'payments' => count($rows),
        'last' => $rows ? $rows[0]['date'] : null,
    ];
    $totals['owed'] = max(0.0, round($totals['invoiced'] - $totals['paid'], 2));
    $year = (string) input('year', '');
    $years = array_values(array_unique(array_map(fn($r) => substr((string) $r['date'], 0, 4), $rows)));
    if ($year !== '' && in_array($year, $years, true)) {
        $rows = array_values(array_filter($rows, fn($r) => str_starts_with((string) $r['date'], $year)));
    } else {
        $year = '';
    }

    render('families/payments', compact('family', 'rows', 'totals', 'years', 'year') + ['title' => 'Payment history · ' . $family['name']]);
}

/**
 * Every payment on a family's invoices, oldest first, with a running total (13 Nov 2026).
 * Same rules as the Payment history page (Ops payments plus 6B's own lines). Used by the family page's Invoices tab.
 */
function family_payment_rows(int $id): array
{
    $invoices = Db::all(
        'SELECT i.id, i.total, i.paid_amount, i.status, i.method, i.paid_on, i.issued_on, i.description, i.notes, p.name AS programme
         FROM invoices i LEFT JOIN programmes p ON p.id = i.programme_id
         WHERE i.family_id = ? ORDER BY i.issued_on, i.id',
        [$id]
    );
    $byId = [];
    foreach ($invoices as $i) {
        $i['label'] = $i['programme'] ?: ($i['description'] ?: ($i['notes'] ?: 'Invoice #' . $i['id']));
        $byId[(int) $i['id']] = $i;
    }

    $rows = [];
    $ops = [];
    $sixb = [];
    if ($byId) {
        $in = implode(',', array_keys($byId));
        foreach (Db::all("SELECT ip.*, u.name AS author FROM invoice_payments ip LEFT JOIN users u ON u.id = ip.user_id WHERE ip.invoice_id IN ($in)") as $p) {
            $ops[(int) $p['invoice_id']][] = $p;
        }
        foreach (Db::all("SELECT * FROM invoice_6b_payments WHERE invoice_id IN ($in) ORDER BY n") as $p) {
            $sixb[(int) $p['invoice_id']][] = $p;
        }
    }
    foreach ($byId as $iid => $i) {
        $opsSum = 0.0;
        foreach ($ops[$iid] ?? [] as $p) {
            $opsSum += (float) $p['amount'];
            $rows[] = ['date' => $p['paid_on'], 'amount' => (float) $p['amount'], 'method' => $p['method'], 'invoice' => $i,
                'source' => 'Ops', 'who' => $p['author'], 'note' => $p['note'], 'sort' => (int) $p['id']];
        }
        // 6B's own lines, capped at what 6B is counted for on the invoice (Ops payments come on top).
        $sixbRoom = max(0.0, round((float) $i['paid_amount'] - $opsSum, 2));
        $sixbSum = 0.0;
        foreach ($sixb[$iid] ?? [] as $p) {
            $sixbSum += (float) $p['amount'];
            $rows[] = ['date' => $p['paid_on'] ?: ($i['paid_on'] ?: $i['issued_on']), 'amount' => (float) $p['amount'], 'method' => $p['method'],
                'invoice' => $i, 'source' => '6B', 'who' => null, 'note' => $p['paid_on'] ? null : 'No date in 6B', 'sort' => 0];
        }
        $rest = round($sixbRoom - $sixbSum, 2);
        if ($rest > 0.005) {
            $rows[] = ['date' => $i['paid_on'] ?: $i['issued_on'], 'amount' => $rest, 'method' => $i['method'], 'invoice' => $i,
                'source' => '6B', 'who' => null, 'note' => 'Paid in 6B (no breakdown yet: re-import the 6B invoices export)', 'sort' => 0];
        }
    }
    usort($rows, fn($a, $b) => [(string) $a['date'], $a['sort']] <=> [(string) $b['date'], $b['sort']]);
    $running = 0.0;
    foreach ($rows as &$r) {
        if ($r['invoice']['status'] !== 'void') {
            $running += $r['amount'];
        }
        $r['running'] = round($running, 2);
    }
    unset($r);
    return $rows;
}
