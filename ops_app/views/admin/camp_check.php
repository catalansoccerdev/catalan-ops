<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Camp cross-check</h1>
<p class="hint">Compares camp day bookings in the old Camp CRM with Ops while both are in use. Nothing is changed here: fix things in the right system, then press Check again.</p>

<form method="get" action="/admin/camp-check" class="filters">
  <label>From <input type="date" name="from" value="<?= e($from) ?>"></label>
  <label>To <input type="date" name="to" value="<?= e($to) ?>"></label>
  <button class="primary">Check</button>
  <a class="btn" href="/admin/camp-import">Copy camps from the Camp CRM…</a>
</form>

<?php if ($error): ?><p class="card bad-text">Can't reach the Camp CRM database: <?= e($error) ?></p><?php return; endif; ?>

<?php
$sections = [
    'only_in_ops' => ['Made in Ops, not in the Camp CRM', 'Add these to the Camp CRM (or cancel them in Ops if they shouldn\'t be there).', 'bad'],
    'gone_from_crm' => ['Cancelled in the Camp CRM, still booked in Ops', 'Cancel these in Ops.', 'bad'],
    'diffs' => ['Booked in both, but different', 'Make the two match.', 'warn'],
    'missing_in_ops' => ['In the Camp CRM, not in Ops yet', 'Fixed by running "Copy camps from the Camp CRM".', 'neutral'],
    'new_children' => ['In the Camp CRM for children not in Ops yet', 'Fixed by running "Copy camps from the Camp CRM" (it adds the children too).', 'neutral'],
];
$total = 0;
foreach (array_keys($sections) as $k) { $total += count($check[$k]); }
$crmT = array_sum(array_column($check['per_day'], 'crm'));
$opsT = array_sum(array_column($check['per_day'], 'ops'));
?>

<div class="card dash-figures">
  <div><b><?= number_format($crmT) ?></b><span>booked in the Camp CRM</span></div>
  <div><b><?= number_format($opsT) ?></b><span>booked in Ops</span></div>
  <div><b><?= number_format($check['matched']) ?></b><span>match exactly</span></div>
  <div class="<?= $total ? '' : 'quiet' ?>"><b><?= number_format($total) ?></b><span>to sort out</span></div>
</div>

<?php if ($check['per_day']): ?>
<section class="card">
  <h2>By day</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Day</th><th class="num">Camp CRM</th><th class="num">Ops</th><th class="num">Difference</th></tr></thead>
    <?php foreach ($check['per_day'] as $d => $n): $diff = $n['ops'] - $n['crm']; ?>
      <tr><td><?= e(date('D j M Y', strtotime($d))) ?></td><td class="num"><?= (int) $n['crm'] ?></td><td class="num"><?= (int) $n['ops'] ?></td>
        <td class="num"><?= $diff ? '<span class="badge ' . ($diff < 0 ? 'bad' : 'warn') . '">' . ($diff > 0 ? '+' : '') . $diff . '</span>' : '<span class="badge good">✓</span>' ?></td></tr>
    <?php endforeach; ?>
  </table></div>
</section>
<?php else: ?>
<p class="card muted">No camp bookings in either system between these dates.</p>
<?php endif; ?>

<?php if (!$total && $check['per_day']): ?><p class="card good-text"><b>All clear.</b> Every booking matches in both systems.</p><?php endif; ?>

<?php foreach ($sections as $k => [$secTitle, $fix, $tone]): if (!$check[$k]) continue; ?>
<section class="card">
  <div class="card-head"><h2><?= e($secTitle) ?> <span class="badge <?= $tone ?>"><?= count($check[$k]) ?></span></h2></div>
  <p class="hint"><?= e($fix) ?></p>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Day</th><th>Child</th><th>Parent</th><th>Add-ons</th><th class="num">Paid</th><th>CRM ref</th><th>Ops ref</th><?= $k === 'diffs' || $k === 'only_in_ops' ? '<th>What\'s different</th>' : '' ?></tr></thead>
    <?php foreach ($check[$k] as $r): ?>
      <tr>
        <td class="nowrap"><?= e(date('D j M', strtotime($r['day']))) ?></td>
        <td><?= e($r['child'] ?: '—') ?></td>
        <td><?= $r['family_id'] ? '<a href="/families/' . (int) $r['family_id'] . '">' . e($r['parent'] ?: 'Family') . '</a>' : e($r['parent'] ?: '—') ?></td>
        <td class="small"><?= e(trim($r['addons']) ?: '—') ?></td>
        <td class="num"><?= $r['paid'] > 0.004 ? e(money($r['paid'])) . ($r['method'] ? ' <span class="small muted">' . e($r['method']) . '</span>' : '') : '<span class="muted">£0</span>' ?></td>
        <td class="small"><?= $r['crm'] ? '#' . (int) $r['crm'] : '—' ?></td>
        <td class="small"><?= $r['ops'] ? '#' . (int) $r['ops'] : '—' ?></td>
        <?php if ($k === 'diffs' || $k === 'only_in_ops'): ?><td class="small"><?= e($r['note']) ?></td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
  </table></div>
</section>
<?php endforeach; ?>
