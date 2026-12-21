<p class="crumbs"><a href="/invoices">Invoices</a> · <a href="/invoices/bulk-pay">Bulk payments</a></p>
<div class="card-head">
  <h1>Bulk payment #<?= (int) $batch['id'] ?> <?= $batch['undone_at'] ? '<span class="badge neutral">undone</span>' : '' ?></h1>
  <?php if (!$batch['undone_at']): ?>
    <form method="post" action="/invoices/batches/<?= (int) $batch['id'] ?>/undo" data-confirm="Take back all <?= count($rows) ?> payments in this batch? Each invoice goes back to what it owed before.">
      <?= csrf_field() ?><button class="danger">Undo this batch</button></form>
  <?php endif; ?>
</div>
<div class="stats">
  <div class="stat"><b><?= money($batch['total']) ?></b><span>recorded on <?= (int) $batch['invoice_count'] ?> invoices</span></div>
  <div class="stat"><b><?= fdate($batch['paid_on']) ?></b><span><?= e(method_label($batch['method'])) ?> · <?= e($batch['rule']) ?></span></div>
  <div class="stat quiet"><b><?= e($batch['user_name'] ?? '—') ?></b><span><?= fdate($batch['created_at'], 'j M Y H:i') ?><?= $batch['note'] ? ' · ' . e($batch['note']) : '' ?></span></div>
</div>
<?php if ($batch['undone_at']): ?><p class="flash bad">Undone by <?= e($batch['undone_name'] ?? '') ?> on <?= fdate($batch['undone_at'], 'j M Y H:i') ?>. The payments below were taken back.</p><?php endif; ?>
<?php if ($rows): ?>
<div class="table-wrap">
<table class="list">
  <thead><tr><th>Family</th><th>Invoice</th><th class="num">Recorded</th><th class="num">Still owed</th><th>Now</th></tr></thead>
  <tbody><?php foreach ($rows as $r): ?>
    <tr>
      <td><?= e($r['family'] ?: '—') ?></td>
      <td class="small"><a href="/invoices/<?= (int) $r['invoice_id'] ?>">#<?= (int) $r['invoice_id'] ?></a> <?= e(mb_strimwidth((string) $r['what'], 0, 60, '…')) ?></td>
      <td class="num"><?= money($r['amount']) ?></td>
      <td class="num"><?= money((float) $r['total'] - (float) $r['paid_amount']) ?></td>
      <td><?= status_badge($r['status']) ?></td>
    </tr>
  <?php endforeach; ?></tbody>
</table>
</div>
<?php elseif (!$batch['undone_at']): ?><p class="muted">No payments left in this batch — they were removed one by one from the invoices.</p><?php endif; ?>
