<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Unpaid invoices</h1>
<div class="stats">
  <?php foreach (['chase' => 'bad', 'not_paid' => '', 'no_dd' => '', 'instalment' => 'quiet'] as $key => $tone): $s = $summary[$key];
    if ($key === 'instalment' && !Auth::canSeeFinance()) continue; ?>
    <a class="stat <?= $group === $key ? 'selected' : '' ?> <?= $tone ?>" href="/reports/unpaid?group=<?= $key ?>">
      <b><?= money($s['owed']) ?></b>
      <span><?= e($groups[$key]) ?> · <?= number_format($s['n']) ?> invoice<?= $s['n'] === 1 ? '' : 's' ?></span>
    </a>
  <?php endforeach; ?>
</div>
<p class="muted">
  <?php if ($group === 'instalment'): ?>
    These families have a live Direct Debit, so the balance should be collected on the next run (including new Direct Debit invoices from the last 35 days). Nothing to chase unless a payment fails.
  <?php elseif ($group === 'no_dd'): ?>
    Part paid, but the family's Direct Debit is cancelled or was never set up, so the balance won't collect itself.
  <?php elseif ($group === 'not_paid'): ?>
    Nothing has been paid on these yet.
  <?php else: ?>
    Not paid at all, plus part-paid invoices with no live Direct Debit. Biggest balances first.
  <?php endif; ?>
</p>
<form method="get" class="filters">
  <input type="hidden" name="group" value="<?= e($group) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search family or class">
  <button>Search</button>
</form>
<table class="list">
  <thead><tr><th>Family</th><th>Class</th><th class="nowrap">Issued</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Owed</th><th>DD</th><th>Phone</th></tr></thead>
  <?php foreach ($rows as $r): $owed = (float) $r['total'] - (float) $r['paid_amount']; ?>
    <tr>
      <td><?php if ($r['family_id']): ?><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family']) ?></a><?php else: ?><span class="muted">No family</span><?php endif; ?></td>
      <td><?php if ($r['programme_id']): ?><a href="/classes/<?= (int) $r['programme_id'] ?>"><?= e($r['programme']) ?></a><?php else: ?><?= e($r['programme']) ?><?php endif; ?></td>
      <td class="nowrap"><?= fdate($r['issued_on']) ?><?= $r['grp'] === 'not_paid' && (int) $r['age_days'] > 14 ? ' <span class="badge bad">' . (int) $r['age_days'] . ' days</span>' : '' ?></td>
      <td class="num"><?= money($r['total']) ?></td>
      <td class="num"><?= money($r['paid_amount']) ?></td>
      <td class="num"><a href="/invoices/<?= (int) $r['id'] ?>"><b><?= money($owed) ?></b></a></td>
      <td><?= e($r['dd_status'] === 'DD' ? 'Live' : ($r['dd_status'] === 'CXL' ? 'Cancelled' : 'None')) ?></td>
      <td class="nowrap"><?= e($r['phone']) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="8" class="muted">Nothing here.</td></tr><?php endif; ?>
</table>
<?php if (count($rows) >= 1000): ?><p class="muted">Showing the first 1,000.</p><?php endif; ?>
