<p class="crumbs"><a href="/families">Families</a> · <a href="/families/<?= (int) $family['id'] ?>"><?= e($family['name']) ?></a></p>
<h1>Payment history: <?= e($family['name']) ?></h1>

<div class="card dash-figures">
  <div><b><?= money($totals['paid']) ?></b><span>paid in total</span></div>
  <div><b><?= money($totals['invoiced']) ?></b><span>invoiced (<?= (int) $totals['invoices'] ?> invoices)</span></div>
  <div><b class="<?= $totals['owed'] > 0.005 ? 'bad-text' : '' ?>"><?= money($totals['owed']) ?></b><span>owed now</span></div>
  <div><b><?= $totals['last'] ? fdate($totals['last']) : '—' ?></b><span>last payment</span></div>
</div>

<?php if (count($years) > 1): ?>
<nav class="audiences">
  <a href="/families/<?= (int) $family['id'] ?>/payments" class="<?= $year === '' ? 'active' : '' ?>">All years</a>
  <?php foreach ($years as $y): if ($y === '') continue; ?>
    <a href="/families/<?= (int) $family['id'] ?>/payments?year=<?= e($y) ?>" class="<?= $year === $y ? 'active' : '' ?>"><?= e($y) ?></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<section class="card">
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Date</th><th class="num">Amount</th><th>Method</th><th>For</th><th>Recorded</th><th class="num">Running total</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $void = $r['invoice']['status'] === 'void'; ?>
      <tr class="<?= $void ? 'faded' : '' ?>">
        <td class="nowrap"><?= $r['date'] ? fdate($r['date']) : '—' ?></td>
        <td class="num"><b><?= money($r['amount']) ?></b></td>
        <td><?= e(method_label($r['method'])) ?></td>
        <td><a href="/invoices/<?= (int) $r['invoice']['id'] ?>"><?= e($r['invoice']['label']) ?></a><?= $void ? ' <span class="badge">Void</span>' : '' ?>
          <?= $r['note'] ? '<div class="small muted">' . e($r['note']) . '</div>' : '' ?></td>
        <td class="small"><?= $r['source'] === 'Ops' ? 'Ops' . ($r['who'] ? ' · ' . e($r['who']) : '') : '6B' ?></td>
        <td class="num small muted"><?= money($r['running']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">No payments recorded for this family.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</section>
