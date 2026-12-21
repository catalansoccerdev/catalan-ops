<?php
/* Camp money breakdown for a day or a week (21 Dec 2026). */
$m2 = fn ($v) => money(round((float) $v, 2));
$sumBy = function (array $by): array {
    $o = ['prior' => 0.0, 'today' => 0.0];
    foreach ($by as $x) { $o['prior'] += $x['prior']; $o['today'] += $x['today']; }
    return $o;
};
$t = $tot;
$all = $sumBy($t['by']);
$link = fn ($s, $d) => '/camps/register/money?' . http_build_query(['day' => $d, 'span' => $s]);
$prevD = date('Y-m-d', strtotime($day . (date('N', strtotime($day)) == 1 ? ' -3 days' : ' -1 day')));
$nextD = date('Y-m-d', strtotime($day . (date('N', strtotime($day)) == 5 ? ' +3 days' : ' +1 day')));
$step = $span === 'week' ? 7 : 0;
?>
<div class="cc cc-page">
<p class="cc-crumbs"><a href="/camps">Camps</a><?= $camp ? ' · <a href="/camps/' . (int) $camp['id'] . '">' . e($camp['title']) . '</a>' : '' ?> · <a href="/camps/register?day=<?= e($day) ?>">Register</a></p>
<div class="cc-head">
  <h1 class="cc-title">Money · <?= $span === 'week' ? 'week of ' . e(fdate($from, 'j M')) : e(fdate($day, 'D j M')) ?></h1>
  <div class="cc-head-actions">
    <nav class="cc-daynav" aria-label="Period">
      <?php if ($span === 'week'): ?>
        <a href="<?= e($link('week', date('Y-m-d', strtotime($mon . ' -7 days')))) ?>">&larr; Week before</a>
        <a href="<?= e($link('day', $day)) ?>">Just <?= e(fdate($day, 'D j')) ?></a>
        <a href="<?= e($link('week', date('Y-m-d', strtotime($mon . ' +7 days')))) ?>">Next week &rarr;</a>
      <?php else: ?>
        <a href="<?= e($link('day', $prevD)) ?>">&larr; <?= e(fdate($prevD, 'D j')) ?></a>
        <a href="<?= e($link('week', $day)) ?>" class="now">Whole week</a>
        <a href="<?= e($link('day', $nextD)) ?>"><?= e(fdate($nextD, 'D j')) ?> &rarr;</a>
      <?php endif; ?>
    </nav>
    <a class="cc-btn" href="/camps/register?day=<?= e($day) ?>">Back to register</a>
  </div>
</div>

<div class="cc-stats">
  <div class="cc-stat"><b><?= (int) $t['days'] ?></b><span>Days booked<?= $span === 'week' ? '' : ' (children)' ?></span></div>
  <div class="cc-stat"><b><?= $m2($t['value']) ?></b><span>Value of the days</span></div>
  <div class="cc-stat go"><b><?= $m2($t['paid']) ?></b><span>Paid</span></div>
  <div class="cc-stat<?= $t['owed'] > 0.004 ? ' owe' : '' ?>"><b><?= $m2($t['owed']) ?></b><span>Still to pay (<?= (int) $t['unpaid_days'] ?> unpaid<?= $t['part_days'] ? ', ' . (int) $t['part_days'] . ' part paid' : '' ?>)</span></div>
  <div class="cc-stat"><b><?= $m2($all['prior']) ?></b><span>Paid before the day</span></div>
  <div class="cc-stat"><b><?= (int) $t['free'] ?></b><span>Free days<?= $t['free'] ? ' (' . $m2($t['free_value']) . ')' : '' ?></span></div>
</div>

<section class="card">
  <h2>How the days were paid</h2>
  <p class="small muted">For the days booked<?= $span === 'week' ? ' this week' : '' ?>. "Before the day" = paid in advance; "On the day" = paid on the day or later.</p>
  <div class="table-wrap"><table class="list">
    <thead><tr><th></th><th class="num">Days</th><th class="num">Before the day</th><th class="num">On the day</th><th class="num">Total</th></tr></thead>
    <tbody>
    <?php foreach ($methods as $k => $label): $x = $t['by'][$k]; ?>
      <tr><td><?= e($label) ?></td><td class="num"><?= (int) $x['days'] ?></td><td class="num"><?= $m2($x['prior']) ?></td><td class="num"><?= $m2($x['today']) ?></td><td class="num"><b><?= $m2($x['prior'] + $x['today']) ?></b></td></tr>
    <?php endforeach; ?>
      <tr><td>Not paid yet</td><td class="num"><?= (int) $t['unpaid_days'] ?></td><td></td><td></td><td class="num bad-text"><?= $m2($t['owed']) ?> owed</td></tr>
    </tbody>
    <tfoot><tr><th>Total paid</th><th></th><th class="num"><?= $m2($all['prior']) ?></th><th class="num"><?= $m2($all['today']) ?></th><th class="num"><?= $m2($t['paid']) ?></th></tr></tfoot>
  </table></div>
</section>

<section class="card">
  <h2>Money taken <?= $span === 'week' ? 'this week' : 'on ' . e(fdate($day, 'D j M')) ?></h2>
  <p class="small muted">What was actually received <?= $span === 'week' ? 'from ' . e(fdate($from, 'D j')) . ' to ' . e(fdate($to, 'D j M')) : 'on the day' ?>, whatever days it was for, so it includes pre-payments for later days. Use this for cashing up.</p>
  <div class="table-wrap"><table class="list">
    <thead><tr><th></th><th class="num">Payments</th><th class="num">Amount</th></tr></thead>
    <tbody>
    <?php $tk = 0.0; foreach (['cash' => 'Cash', 'card' => 'Card', 'ccv' => 'Childcare vouchers'] as $k => $label): $x = $taken[$k] ?? ['n' => 0, 'v' => 0]; $tk += $x['v']; ?>
      <tr><td><?= e($label) ?></td><td class="num"><?= (int) $x['n'] ?></td><td class="num"><b><?= $m2($x['v']) ?></b></td></tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th>New money in</th><th></th><th class="num"><?= $m2($tk) ?></th></tr>
    <?php if (!empty($taken['account'])): ?><tr><td class="muted">Paid from account balance (credit used, not new money)</td><td class="num"><?= (int) $taken['account']['n'] ?></td><td class="num muted"><?= $m2($taken['account']['v']) ?></td></tr><?php endif; ?></tfoot>
  </table></div>
</section>

<section class="card">
  <h2>Discounts, free days and extras</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th></th><th class="num">Days</th><th class="num">Amount</th></tr></thead>
    <tbody>
    <?php foreach ($reasons as $rs => $x): ?><tr><td>Price changed: <?= e($rs) ?></td><td class="num"><?= (int) $x['days'] ?></td><td class="num"><?= $x['off'] >= 0 ? '− ' . $m2($x['off']) : '+ ' . $m2(-$x['off']) ?></td></tr><?php endforeach; ?>
    <tr><td>Free days</td><td class="num"><?= (int) $t['free'] ?></td><td class="num"><?= $t['free'] ? '− ' . $m2($t['free_value']) : $m2(0) ?></td></tr>
    <tr><td>Early KO</td><td class="num"><?= (int) $t['am'] ?></td><td class="num">+ <?= $m2($amValue) ?></td></tr>
    <tr><td>Extra Time</td><td class="num"><?= (int) $t['pm'] ?></td><td class="num">+ <?= $m2($pmValue) ?></td></tr>
    <tr><td>Members / non-members</td><td class="num"><?= (int) $t['members'] ?> / <?= (int) $t['days'] - (int) $t['members'] ?></td><td></td></tr>
    </tbody>
  </table></div>
  <p class="small muted">Price changes are measured against the normal price for that day (member or non-member, cash or card as paid).</p>
</section>

<?php if ($span === 'week'): ?>
<section class="card">
  <h2>Day by day</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Day</th><th class="num">Booked</th><th class="num">Value</th><th class="num">Cash</th><th class="num">Card</th><th class="num">Vouchers</th><th class="num">Paid before</th><th class="num">Still to pay</th><th class="num">Free</th></tr></thead>
    <tbody>
    <?php foreach ($perDay as $d => $x): $sb = $sumBy($x['by']); ?>
      <tr><td class="nowrap"><a href="<?= e($link('day', $d)) ?>"><?= e(fdate($d, 'D j M')) ?></a></td><td class="num"><?= (int) $x['days'] ?></td><td class="num"><?= $m2($x['value']) ?></td>
        <td class="num"><?= $m2($x['by']['cash']['prior'] + $x['by']['cash']['today']) ?></td><td class="num"><?= $m2($x['by']['card']['prior'] + $x['by']['card']['today']) ?></td><td class="num"><?= $m2($x['by']['ccv']['prior'] + $x['by']['ccv']['today']) ?></td>
        <td class="num"><?= $m2($sb['prior']) ?></td><td class="num<?= $x['owed'] > 0.004 ? ' bad-text' : '' ?>"><?= $m2($x['owed']) ?></td><td class="num"><?= (int) $x['free'] ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$perDay): ?><tr><td colspan="9" class="muted">No camp days booked this week.</td></tr><?php endif; ?>
    </tbody>
    <tfoot><tr><th>Week</th><th class="num"><?= (int) $t['days'] ?></th><th class="num"><?= $m2($t['value']) ?></th>
      <th class="num"><?= $m2($t['by']['cash']['prior'] + $t['by']['cash']['today']) ?></th><th class="num"><?= $m2($t['by']['card']['prior'] + $t['by']['card']['today']) ?></th><th class="num"><?= $m2($t['by']['ccv']['prior'] + $t['by']['ccv']['today']) ?></th>
      <th class="num"><?= $m2($all['prior']) ?></th><th class="num"><?= $m2($t['owed']) ?></th><th class="num"><?= (int) $t['free'] ?></th></tr></tfoot>
  </table></div>
</section>
<?php endif; ?>
<p class="small muted">Days paid "from account balance" show under Cash in "How the days were paid" (that's how Ops records them on the day); "Money taken" shows them separately.</p>
</div>
