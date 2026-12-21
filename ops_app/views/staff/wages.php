<?php
$band = function (float $c, ?string $wk = null) use ($budget, $weekBudgets) {
    $b = ($wk !== null && isset($weekBudgets[$wk])) ? $weekBudgets[$wk] : $budget;
    if ($b['max'] > 0 && $c > $b['max']) return ['over', 'Over budget'];
    if ($c < $b['min']) return ['under', 'Under budget'];
    return ['on', 'On budget'];
};
$q = ['range' => $range] + ($range === 'custom' ? ['from' => $from, 'to' => $to] : []) + ($range === 'week' ? ['w' => $from] : []) + ($range === 'month' ? ['m' => substr($from, 0, 7)] : []);
$weekCount = count($weeks);
?>
<div class="card-head">
  <h1>Staffing</h1>
  <a class="btn" href="<?= e(url('/wages/export', $q)) ?>">Download CSV for payroll</a>
</div>
<?php require __DIR__ . '/_tabs.php'; ?>

<?php if (!empty($summ)): ?>
<div class="stats wage-summ">
  <?php foreach ($summ as $sm): ?><a class="stat" href="<?= e($sm['link']) ?>"><b><?= money($sm['total']) ?></b><span><b class="lbl"><?= e($sm['label']) ?></b> · <?= e($sm['sub']) ?><br><?= number_format($sm['sessions']) ?> sessions on the rota</span></a><?php endforeach; ?>
</div>
<p class="small muted">Freelance wages from the rota (plus extra payments), counted from w/c <?= e(fdate(wages_start(), 'j M Y')) ?>. Weeks not built yet aren't included.</p>
<?php endif; ?>
<nav class="audiences">
  <a href="/wages" class="<?= $range === 'term' ? 'active' : '' ?> wg-term">This term</a>
  <a href="/wages?range=month" class="<?= $range === 'month' ? 'active' : '' ?> wg-month">This month</a>
  <a href="/wages?range=week" class="<?= $range === 'week' ? 'active' : '' ?> wg-week">This week</a>
</nav>
<form method="get" class="filters">
  <input type="hidden" name="range" value="custom">
  <label class="inline">From <input type="date" name="from" value="<?= e($from) ?>"></label>
  <label class="inline">to <input type="date" name="to" value="<?= e($to) ?>"></label>
  <button>Show</button>
</form>

<h2><?= e($label) ?></h2>
<div class="stats">
  <div class="stat"><b><?= money($total) ?></b><span>wage bill (freelance)</span></div>
  <div class="stat"><b><?= number_format($sessions) ?></b><span>sessions staffed</span></div>
  <?php if ($weekCount): ?><div class="stat"><b><?= money($total / $weekCount) ?></b><span>average week · budget <?= !empty($budget['avg']) ? money($budget['avg']) . ' a week (worked out from the classes)' : money($budget['min']) . '–' . money($budget['max']) ?></span></div><?php endif; ?>
  <?php if ($forecast): ?><div class="stat"><b><?= money($forecast['total']) ?></b><span>term forecast<?= $forecast['unplanned'] ? ' · ' . (int) $forecast['unplanned'] . ' weeks not on the rota yet, counted at ' . money($forecast['avg']) : '' ?></span></div><?php endif; ?>
  <?php if ($missing): ?><div class="stat bad"><b><?= (int) $missing ?></b><span>sessions with no rate set — not in these totals</span></div><?php endif; ?>
</div>

<?php if (!$weeks): ?>
  <section class="card"><p class="muted">Nothing on the rota in these dates. <a href="/rota">Go to the rota</a>.</p></section>
<?php else: ?>
<div class="grid2">
<section class="card">
  <h2>By week</h2>
  <table class="list">
    <thead><tr><th>Week</th><th class="num">Sessions</th><th class="num">People</th><th class="num">Wages</th><th></th></tr></thead>
    <tbody><?php foreach ($weeks as $w): [$b, $bl] = $band((float) $w['cost'], $w['week_start']); ?>
      <tr>
        <td><a href="/rota?w=<?= e($w['week_start']) ?>">w/c <?= e(fdate($w['week_start'], 'j M')) ?></a></td>
        <td class="num"><?= (int) $w['sessions'] ?><?= !empty($absent[$w['week_start']]) ? ' <small class="muted">+' . (int) $absent[$w['week_start']] . ' absent</small>' : '' ?></td>
        <td class="num"><?= (int) $w['people'] ?></td>
        <td class="num"><?= money($w['cost']) ?><?= !empty($w['extras']) ? '<br><span class="small muted">incl. ' . money((float) $w['extras']) . ' extras</span>' : '' ?><?= $w['missing'] ? ' <span class="badge bad" title="Sessions with no rate">+' . (int) $w['missing'] . '</span>' : '' ?></td>
        <td><span class="pill band-<?= $b ?>"><?= $bl ?></span></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table>
</section>

<section class="card">
  <h2>By person</h2>
  <table class="list">
    <thead><tr><th>Name</th><th class="num">Lead</th><th class="num">Asst</th><th class="num">Pay</th></tr></thead>
    <tbody><?php foreach ($staff as $s): ?>
      <tr>
        <td><a href="<?= e(url('/staff/' . (int) $s['id'], ['from' => $from, 'to' => $to])) ?>"><?= e($s['name']) ?></a>
          <?php if ($s['pay_type'] !== 'freelance'): ?> <span class="pill pay-<?= e($s['pay_type']) ?>"><?= e(PAY_TYPES[$s['pay_type']]) ?></span><?php endif; ?>
          <?php if (($busiest[$s['id']] ?? 0) > $maxSessions): ?> <span class="badge warn" title="Busiest week"><?= (int) $busiest[$s['id']] ?> in a week</span><?php endif; ?>
        </td>
        <td class="num"><?= (int) $s['lead_n'] ?: '' ?></td><td class="num"><?= (int) $s['assistant_n'] ?: '' ?></td>
        <td class="num"><?= $s['pay_type'] === 'freelance' ? money($s['cost']) . (!empty($s['extras']) ? '<br><span class="small muted">incl. ' . money((float) $s['extras']) . ' extras</span>' : '') : '' ?><?= $s['missing'] ? ' <a class="badge bad" href="/staff/' . (int) $s['id'] . '/edit">set rate</a>' : '' ?></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table>
</section>
</div>
<?php endif; ?>

<details class="card add">
  <summary>Budget and warning settings</summary>
  <form method="post" action="/wages/settings" class="row">
    <?= csrf_field() ?>
    <label>Weekly budget from (£)<input name="wage_budget_min" inputmode="decimal" value="<?= e(setting('wage_budget_min')) ?>"></label>
    <label>Weekly budget up to (£)<input name="wage_budget_max" inputmode="decimal" value="<?= e(setting('wage_budget_max')) ?>"></label>
    <label>Flag anyone working more than (sessions a week)<input type="number" min="1" name="max_sessions_week" value="<?= e(setting('max_sessions_week')) ?>"></label>
    <label>Flag classes with more children per coach than<input type="number" min="1" name="max_kids_per_coach" value="<?= e(setting('max_kids_per_coach')) ?>"></label>
    <button class="primary">Save</button>
  </form>
</details>
