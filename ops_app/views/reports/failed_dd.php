<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Failed Direct Debits</h1>
<nav class="audiences">
  <a href="/reports/failed-dd" class="<?= $show === 'open' ? 'active' : '' ?> inv-not_paid">To chase <span><?= (int) $counts['open_n'] ?></span></a>
  <a href="/reports/failed-dd?show=resolved" class="<?= $show === 'resolved' ? 'active' : '' ?> inv-paid">Sorted in the last 60 days <span><?= (int) $counts['resolved_n'] ?></span></a>
</nav>
<?php if ($show === 'open'): ?>
  <p class="hint"><?= money($counts['open_owed']) ?> owed across these when they failed. Record failures from an invoice, or in bulk on the <a href="/invoices/bulk-pay">Bulk payments</a> page. Recording a payment on the invoice closes it automatically.</p>
<?php endif; ?>

<?php if (!$rows): ?>
  <section class="card"><p class="muted"><?= $show === 'open' ? 'Nothing to chase.' : 'Nothing sorted in the last 60 days.' ?></p></section>
<?php else: ?>
<div class="table-wrap">
<table class="list">
  <thead><tr><th>Family</th><th>Invoice</th><th>Failed</th><th class="num">Owed now</th>
    <?php if ($show === 'open'): ?><th>Chasing</th><th>Sort it</th><?php else: ?><th>How it was sorted</th><?php endif; ?></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $owedNow = max(0, (float) $r['total'] - (float) $r['paid_amount']); $days = (int) floor((time() - strtotime($r['failed_on'])) / 86400); ?>
    <tr>
      <td><?php if ($r['family_id']): ?><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family']) ?></a><?php else: ?>—<?php endif; ?>
        <?php if ($r['phone']): ?><div class="small"><a href="tel:<?= e($r['phone']) ?>"><?= e($r['phone']) ?></a></div><?php endif; ?>
        <?php if ($r['dd_status'] === 'CXL'): ?> <span class="badge neutral">DD cancelled</span><?php endif; ?></td>
      <td class="small"><a href="/invoices/<?= (int) $r['invoice_id'] ?>">#<?= (int) $r['invoice_id'] ?></a> <?= e(mb_strimwidth((string) $r['what'], 0, 50, '…')) ?></td>
      <td class="small"><?= fdate($r['failed_on']) ?><?= $show === 'open' ? ' · <span class="' . ($days > 7 ? 'bad-text' : '') . '">' . $days . ' days ago</span>' : '' ?>
        <?= $r['reason'] ? '<div class="muted">' . e($r['reason']) . '</div>' : '' ?><?= $r['note'] ? '<div class="muted">' . e($r['note']) . '</div>' : '' ?></td>
      <td class="num"><?= money($owedNow) ?></td>
      <?php if ($show === 'open'): ?>
        <td class="small"><?= $r['task_id'] ? '<a href="/tasks?board=' . e(urlencode(DD_TASK_BOARD)) . '">' . e($r['assignee'] ?: 'Anyone') . '</a>' : '—' ?></td>
        <td>
          <form method="post" action="/dd-failures/<?= (int) $r['id'] ?>/resolve" class="inline-form">
            <?= csrf_field() ?>
            <select name="resolution" required aria-label="How it was sorted"><option value="">Sorted how?</option><?php foreach (DD_RESOLUTIONS as $x): ?><option><?= e($x) ?></option><?php endforeach; ?></select>
            <input name="resolution_note" maxlength="200" placeholder="Note" aria-label="Note" size="10">
            <button class="small">Done</button>
          </form>
        </td>
      <?php else: ?>
        <td class="small"><?= e($r['resolution']) ?><div class="muted"><?= e($r['resolved_name'] ?? '') ?> · <?= fdate($r['resolved_at']) ?></div></td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
