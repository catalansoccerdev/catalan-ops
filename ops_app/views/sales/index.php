<?php
$prev = date('Y-m-d', strtotime($week . ' -7 days'));
$next = date('Y-m-d', strtotime($week . ' +7 days'));
$thisWeek = sales_monday(date('Y-m-d'));
$q = fn(array $extra) => '/sales?' . http_build_query(array_filter(array_merge(['week' => $week, 'seller' => $seller], $extra), fn($v) => $v !== ''));
$back = $q([]);
$shownPeople = $seller !== '' ? [$seller] : $people;
$outcomeBadge = ['converted' => 'good', 'trial' => 'warn', 'failed_trial' => 'bad', 'lost' => 'bad'];
$payBadge = ['full' => 'good', 'part' => 'warn', 'link' => 'warn', 'cash' => 'warn', 'none' => ''];
?>
<div class="card-head">
  <h1>Sales</h1>
  <div class="inline-form">
    <a class="btn primary" href="/sales/new">+ Log a sale</a>
    <?php if (Auth::isAdmin()): ?><a class="btn" href="/sales/import">Import from Sales Master</a><?php endif; ?>
  </div>
</div>

<div class="card-head">
  <div class="inline-form">
    <a class="btn small" href="<?= e($q(['week' => $prev])) ?>">&larr; Previous week</a>
    <b>Week of <?= fdate($week, 'D j M') ?> – <?= fdate($end, 'D j M Y') ?></b>
    <?php if ($week !== $thisWeek): ?><a class="btn small" href="<?= e($q(['week' => $next])) ?>">Next week &rarr;</a> <a class="small" href="<?= e($q(['week' => $thisWeek])) ?>">This week</a><?php endif; ?>
  </div>
  <nav class="audiences">
    <a href="<?= e($q(['seller' => ''])) ?>" class="<?= $seller === '' ? 'active' : '' ?>">Everyone</a>
    <?php foreach ($people as $p): ?><a href="<?= e($q(['seller' => $p])) ?>" class="<?= $seller === $p ? 'active' : '' ?>"><?= e($p) ?></a><?php endforeach; ?>
  </nav>
</div>

<div class="stats">
  <div class="stat"><b><?= (int) $total['converted'] ?></b><span>New members this week<br><?= (int) $total['trial'] ?> trials booked<?= $total['lost'] + $total['failed_trial'] ? ' · ' . ($total['lost'] + $total['failed_trial']) . ' lost' : '' ?></span></div>
  <div class="stat"><b><?= money($total['taken']) ?></b><span>Taken on the day<br>of <?= money($total['value']) ?> sold</span></div>
  <div class="stat <?= $total['owing'] > 0 ? '' : 'quiet' ?>"><b><?= money($total['owing']) ?></b><span>Still to come in<br><?= (int) $total['links'] ?> payment link<?= $total['links'] === 1 ? '' : 's' ?> sent</span></div>
  <div class="stat quiet"><b><?= (int) ($month['converted'] ?? 0) ?></b><span><?= fdate($monthStart, 'F') ?> so far: members<br><?= (int) ($month['trial'] ?? 0) ?> trials · <?= money($month['taken'] ?? 0) ?> taken</span></div>
</div>

<div class="grid2">
<section class="card">
  <h2>By salesperson</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th></th><th class="num">Members</th><th class="num">Trials</th><th class="num">Lost</th><th class="num">Taken</th><th class="num">Sold</th><th class="num">Owing</th></tr></thead>
    <tbody>
    <?php foreach ($bySeller as $who => $b): if ($seller !== '' && $who !== $seller) continue; ?>
      <tr><td><a href="<?= e($q(['seller' => $who])) ?>"><b><?= e($who) ?></b></a></td>
        <td class="num"><b><?= (int) $b['converted'] ?></b></td><td class="num"><?= (int) $b['trial'] ?></td>
        <td class="num"><?= (int) ($b['lost'] + $b['failed_trial']) ?: '' ?></td>
        <td class="num"><?= money($b['taken']) ?></td><td class="num"><?= money($b['value']) ?></td>
        <td class="num"><?= $b['owing'] > 0 ? money($b['owing']) : '' ?></td></tr>
    <?php endforeach; ?>
    <?php if ($seller === ''): ?>
      <tr class="total"><td><b>Total</b></td><td class="num"><b><?= (int) $total['converted'] ?></b></td><td class="num"><?= (int) $total['trial'] ?></td>
        <td class="num"><?= (int) ($total['lost'] + $total['failed_trial']) ?: '' ?></td><td class="num"><?= money($total['taken']) ?></td>
        <td class="num"><?= money($total['value']) ?></td><td class="num"><?= $total['owing'] > 0 ? money($total['owing']) : '' ?></td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
</section>

<section class="card">
  <h2>Day by day</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th></th><?php foreach ($shownPeople as $p): ?><th class="num"><?= e($p) ?></th><?php endforeach; ?><th class="num">Members</th><th class="num">Trials</th><th class="num">Taken</th></tr></thead>
    <tbody>
    <?php foreach ($days as $d => $day): $isToday = $d === date('Y-m-d'); ?>
      <tr class="<?= $d > date('Y-m-d') ? 'faded' : '' ?>"><td class="nowrap"><?= $isToday ? '<b>Today</b>' : fdate($d, 'D j M') ?></td>
        <?php foreach ($shownPeople as $p): ?><td class="num"><?= (int) ($day['seller'][$p] ?? 0) ?: '<span class="muted">–</span>' ?></td><?php endforeach; ?>
        <td class="num"><b><?= (int) $day['all']['converted'] ?: '' ?></b></td><td class="num"><?= (int) $day['all']['trial'] ?: '' ?></td>
        <td class="num"><?= $day['all']['taken'] > 0 ? money($day['all']['taken']) : '' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="small muted">Salesperson columns count new members.</p>
</section>
</div>

<section class="card">
  <h2>Last 12 weeks</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Week of</th><?php foreach ($shownPeople as $p): ?><th class="num"><?= e($p) ?></th><?php endforeach; ?><th class="num">Members</th><th class="num">Trials</th><th class="num">Taken</th><th class="num">Sold</th><th class="bar-col"></th></tr></thead>
    <tbody>
    <?php $maxW = max(1, ...array_values(array_map(fn($w) => $w['converted'], $weeks))); foreach (array_reverse($weeks, true) as $wk => $w): ?>
      <tr class="<?= $wk === $week ? 'current' : '' ?>"><td class="nowrap"><a href="<?= e($q(['week' => $wk])) ?>"><?= fdate($wk, 'j M') ?></a><?= $wk === $thisWeek ? ' <span class="badge">This week</span>' : '' ?></td>
        <?php foreach ($shownPeople as $p): ?><td class="num"><?= (int) ($w['seller'][$p] ?? 0) ?: '<span class="muted">–</span>' ?></td><?php endforeach; ?>
        <td class="num"><b><?= (int) $w['converted'] ?></b></td><td class="num"><?= (int) $w['trial'] ?: '' ?></td>
        <td class="num"><?= money($w['taken']) ?></td><td class="num"><?= money($w['value']) ?></td>
        <td class="bar-col"><progress class="sales-bar" max="<?= $maxW ?>" value="<?= (int) $w['converted'] ?>"></progress></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<section class="card">
  <div class="card-head"><h2>Sales this week <span class="muted small"><?= count($sales) ?></span></h2><a class="btn small" href="/sales/new">+ Log a sale</a></div>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Date</th><th>Who</th><th>Family / child</th><th>Class</th><th>Source</th><th>Outcome</th><th>Payment</th><th class="num">Paid</th><th class="num">Invoice</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($sales as $s): ?>
      <tr>
        <td class="nowrap small"><?= fdate($s['sale_date'], 'D j M') ?></td>
        <td><?= e($s['seller']) ?></td>
        <td><?php if ($s['family_id']): ?><a href="/families/<?= (int) $s['family_id'] ?>"><?= e($s['family']) ?></a><?php else: ?><?= e($s['parent_name'] ?? '') ?><?php endif; ?>
          <?php if ($s['child_name']): ?><div class="small muted"><?= $s['child_id'] ? '<a href="/children/' . (int) $s['child_id'] . '">' . e($s['child_name']) . '</a>' : e($s['child_name']) ?></div><?php endif; ?></td>
        <td class="small"><?= $s['programme_id'] ? '<a href="/classes/' . (int) $s['programme_id'] . '">' . e($s['programme'] ?? $s['class_label']) . '</a>' : e($s['class_label'] ?? '') ?></td>
        <td class="small"><?= e($s['source'] ?? '') ?></td>
        <td><span class="badge <?= $outcomeBadge[$s['outcome']] ?>"><?= e(SALE_OUTCOMES[$s['outcome']]) ?></span><?php if (!empty($s['trial_on'])): ?><div class="small muted">from trial<?= !empty($s['converted_on']) ? ', joined ' . fdate($s['converted_on'], 'j M') . (!empty($s['converted_by']) && $s['converted_by'] !== $s['seller'] ? ' (' . e($s['converted_by']) . ')' : '') : '' ?></div><?php endif; ?></td>
        <td><span class="badge <?= $payBadge[$s['payment']] ?>"><?= e(SALE_PAYMENTS[$s['payment']]) ?></span>
          <?php if ($s['payment'] === 'link' && $s['link_due_on']): ?><div class="small muted">due <?= fdate($s['link_due_on'], 'j M') ?></div><?php endif; ?></td>
        <td class="num"><?= money((float) $s['paid_now'] + (float) $s['next_paid']) ?></td>
        <td class="num"><?= $s['invoice_id'] ? '<a href="/invoices/' . (int) $s['invoice_id'] . '">' . money((float) $s['invoice_total'] + (float) $s['next_invoice']) . '</a>' : money((float) $s['invoice_total'] + (float) $s['next_invoice']) ?><?php if ((float) $s['owing'] > 0): ?><div class="small bad-text"><?= money($s['owing']) ?> owing</div><?php endif; ?></td>
        <td class="nowrap"><?php if ($s['outcome'] === 'trial' && $s['family_id']): ?><a class="btn small primary" href="/sales/new?family=<?= (int) $s['family_id'] ?>&amp;convert=<?= (int) $s['id'] ?>" title="They've joined after the trial: log it as this trial becoming a member (counted once)">Convert to member</a> <?php endif; ?><a class="btn small" href="/sales/<?= (int) $s['id'] ?>/edit">Edit</a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$sales): ?><tr><td colspan="10" class="muted">No sales logged this week<?= $seller !== '' ? ' for ' . e($seller) : '' ?>.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>

<section class="card" id="waiting">
  <h2>Payment links and part payments waiting <span class="muted small"><?= count($waiting) ?> · <?= money(array_sum(array_map(fn($w) => (float) $w['owing'], $waiting))) ?></span></h2>
  <p class="hint">Sales where a link was sent or only part was paid, one line per family. The amount is never more than the family still owes on its invoices, so a link drops off by itself once the family is paid up in Ops. If the money came in another way, press <b>Paid</b>.</p>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Sold</th><th>Who</th><th>Family / child</th><th>Payment</th><th class="num">Owing</th><th>Due</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($waiting as $s): $late = $s['link_due_on'] ? $s['link_due_on'] < date('Y-m-d') : $s['sale_date'] < date('Y-m-d', strtotime('-7 days')); ?>
      <tr>
        <td class="nowrap small"><?= fdate($s['sale_date'], 'j M') ?></td>
        <td><?= e($s['seller']) ?></td>
        <td><?= $s['family_id'] ? '<a href="/families/' . (int) $s['family_id'] . '">' . e($s['family']) . '</a>' : e($s['parent_name'] ?? '') ?><?php if ($s['child_name']): ?><div class="small muted"><?= e($s['child_name']) ?></div><?php endif; ?><?php if (($s['links'] ?? 1) > 1): ?><div class="small muted"><?= (int) $s['links'] ?> sales</div><?php endif; ?></td>
        <td><span class="badge warn"><?= e(SALE_PAYMENTS[$s['payment']]) ?></span></td>
        <td class="num"><b><?= money($s['owing']) ?></b></td>
        <td class="small <?= $late ? 'bad-text' : '' ?>"><?= $s['link_due_on'] ? fdate($s['link_due_on'], 'j M') : '' ?><?= $late ? ' overdue' : '' ?></td>
        <td class="nowrap"><div class="inline-form">
          <form method="post" action="/sales/<?= (int) $s['id'] ?>/paid"><?= csrf_field() ?><input type="hidden" name="method" value="<?= $s['payment'] === 'cash' ? 'CASH' : 'CARD' ?>"><input type="hidden" name="back" value="<?= e($back) ?>#waiting"><?php foreach (array_slice($s['ids'] ?? [], 1) as $aid): ?><input type="hidden" name="also[]" value="<?= (int) $aid ?>"><?php endforeach; ?><button class="small primary">Paid</button></form>
          <a class="btn small" href="/sales/<?= (int) $s['id'] ?>/edit">Edit</a></div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$waiting): ?><tr><td colspan="7" class="muted">Nothing waiting.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>