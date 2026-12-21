<?php /* 26 Nov 2026: tell the coach when the invoice they downloaded no longer matches the rota. Needs $me, $month, $paid. */
if (!empty($paid) && function_exists('coach_invoice_lines')):
    $ciRow = Db::one('SELECT amount, note FROM coach_invoices WHERE staff_id = ? AND month = ?', [(int) $me['id'], $month]);
    if ($ciRow && str_starts_with((string) $ciRow['note'], 'Created in the coach area')):
        [$ciS, $ciX] = coach_invoice_lines((int) $me['id'], $month);
        $ciNow = round(array_sum(array_map(fn ($r) => (float) ($r['rate'] ?? 0), $ciS)) + array_sum(array_map(fn ($x) => (float) $x['amount'], $ciX)), 2);
        if (abs($ciNow - (float) $ciRow['amount']) >= 0.01): ?>
  <div class="cl-card cl-inv-stale"><b>Your invoice for <?= e(date('F', strtotime("$month-01"))) ?> is out of date.</b>
    You made it for <?= e(money((float) $ciRow['amount'])) ?>, but the rota has changed since and it now comes to <b><?= e(money($ciNow)) ?></b>.
    Download it again below and send the office the new one.</div>
<?php endif; endif; endif; ?>