<?php require __DIR__ . '/_tabs.php'; ?>
<?php
/* Reports → Profit and loss (23 Dec 2026, controllers/profitloss.php). Ben and Matt only. */
$months = $d['months'];
$now = date('Y-m');
$gbp = function ($v): string {
    $v = (float) $v;
    if (abs($v) < 0.5) {
        return '<span class="muted">–</span>';
    }
    return ($v < 0 ? '−' : '') . '£' . number_format(abs($v), 0);
};
$sum = fn (array $vals) => array_sum(array_map(fn ($m) => (float) ($vals[$m] ?? 0), $months));
$profit = [];
foreach ($months as $m) {
    $profit[$m] = ($d['tot']['income'][$m] ?? 0) - ($d['tot']['cost'][$m] ?? 0);
}
$row = function (string $label, array $vals, string $cls = '', string $sub = '') use ($months, $gbp, $sum, $now): string {
    $h = '<tr class="' . $cls . '"><th scope="row">' . e($label) . ($sub !== '' ? ' <span class="muted small">' . e($sub) . '</span>' : '') . '</th>';
    foreach ($months as $m) {
        $h .= '<td class="num' . ($m > $now ? ' pl-future' : '') . '">' . $gbp($vals[$m] ?? 0) . '</td>';
    }
    return $h . '<td class="num pl-total">' . $gbp($sum($vals)) . '</td></tr>';
};
$q = fn (array $x) => '/reports/pl?' . http_build_query($x);
$prev = date('Y-m', strtotime($months[0] . '-01 -6 months'));
$last = end($months);
$opts = '';
foreach (PL_AREAS as $k => $n) {
    $opts .= '<option value="' . $k . '"' . ($k === 'classes' ? ' selected' : '') . '>' . e($n) . '</option>';
}
?>
<h1>Profit and loss</h1>
<p class="hint">What each month earned and what it cost, by area. Class fees are spread over the months each term runs, by its sessions.
  Only Ben and Matt can see this page. <?= $last > $now ? 'Months after this one only show what\'s booked so far.' : '' ?></p>

<form method="get" action="/reports/pl" class="inline-form">
  <label>From <input type="month" name="from" value="<?= e($months[0]) ?>" min="<?= e(pl_start()) ?>"></label>
  <label>To <input type="month" name="to" value="<?= e($last) ?>"></label>
  <button>Show</button>
  <a href="<?= e($q(['from' => max(pl_start(), $prev), 'to' => date('Y-m', strtotime($months[0] . '-01 -1 month'))])) ?>"<?= $months[0] <= pl_start() ? ' hidden' : '' ?>>← Earlier</a>
  <a class="btn small" href="/reports/pl/csv?<?= e(http_build_query(['from' => $months[0], 'to' => $last])) ?>">Download CSV</a>
</form>

<?php if ($d['checks']): ?>
<div class="card small pl-checks"><?php foreach ($d['checks'] as $c): ?><div>⚠ <?= e($c) ?></div><?php endforeach; ?></div>
<?php endif; ?>

<section class="card">
  <div class="table-wrap"><table class="list pl-table">
    <thead><tr><th></th><?php foreach ($months as $m): ?><th class="num<?= $m > $now ? ' pl-future' : '' ?>"><?= e(date('M Y', strtotime("$m-01"))) ?><?= $m === $now ? '<br><span class="small muted">so far</span>' : ($m > $now ? '<br><span class="small muted">booked</span>' : '') ?></th><?php endforeach; ?><th class="num">Total</th></tr></thead>
    <tbody>
      <tr class="pl-head"><th colspan="<?= count($months) + 2 ?>">Income</th></tr>
      <?php foreach ($d['income'] as $l): ?><?= $row($l['label'], $l['m']) ?><?php endforeach; ?>
      <?= $row('Total income', $d['tot']['income'], 'pl-sum') ?>
      <tr class="pl-head"><th colspan="<?= count($months) + 2 ?>">Costs</th></tr>
      <?php foreach ($d['costs'] as $l): ?><?= $row($l['label'], $l['m'], '', PL_AREAS[$l['area']]) ?><?php endforeach; ?>
      <?= $row('Total costs', $d['tot']['cost'], 'pl-sum') ?>
      <?= $row('Profit', $profit, 'pl-profit') ?>
      <tr class="pl-margin"><th scope="row">Margin</th>
        <?php foreach ($months as $m): $inc = (float) ($d['tot']['income'][$m] ?? 0); ?><td class="num<?= $m > $now ? ' pl-future' : '' ?>"><?= $inc > 0 ? round($profit[$m] / $inc * 100) . '%' : '' ?></td><?php endforeach; ?>
        <?php $ti = $sum($d['tot']['income']); ?><td class="num pl-total"><?= $ti > 0 ? round($sum($profit) / $ti * 100) . '%' : '' ?></td></tr>
      <?php if (array_filter($d['owing'], fn ($v) => $v >= 0.5)): ?>
      <?= $row('Class fees still to collect', $d['owing'], 'pl-note', 'part of class fees above') ?>
      <?php endif; ?>
    </tbody>
  </table></div>
</section>

<section class="card">
  <h2>Profit by area</h2>
  <p class="small muted">Each area's income less its own costs (coach pay, kit and card costs, and costs added for that area). Running costs are shared costs not tied to one area.</p>
  <div class="table-wrap"><table class="list pl-table">
    <thead><tr><th></th><?php foreach ($months as $m): ?><th class="num<?= $m > $now ? ' pl-future' : '' ?>"><?= e(date('M', strtotime("$m-01"))) ?></th><?php endforeach; ?><th class="num">Total</th></tr></thead>
    <tbody>
      <?php foreach (PL_AREAS as $k => $n): if (!isset($d['area'][$k])) continue; ?><?= $row($n, $d['area'][$k]) ?><?php endforeach; ?>
      <?= $row('Profit', $profit, 'pl-profit') ?>
    </tbody>
  </table></div>
</section>

<section class="card" id="costs">
  <h2>Add a cost</h2>
  <p class="small muted">Anything Ops doesn't know about: pitch hire, salaries, insurance, ads, software, a staff night out. Coach bonuses entered on a coach's page (Staff → extra payment) are already counted.</p>
  <form method="post" action="/reports/pl/cost" class="stack pl-form"><?= csrf_field() ?>
    <input type="hidden" name="from_m" value="<?= e($months[0]) ?>"><input type="hidden" name="to_m" value="<?= e($last) ?>">
    <div class="row">
      <label>What <input name="label" maxlength="120" required placeholder="e.g. Goals pitch hire"></label>
      <label>Amount (£) <input name="amount" inputmode="decimal" required size="9" placeholder="0.00"></label>
      <label>Area <select name="area"><?= $opts ?></select></label>
    </div>
    <fieldset class="pl-kind">
      <label class="inline"><input type="radio" name="kind" value="once" checked> One-off on <input type="date" name="on" value="<?= e(date('Y-m-d')) ?>"></label>
      <label class="inline"><input type="radio" name="kind" value="spread"> Spread over <input type="date" name="from"> to <input type="date" name="to"> <span class="small muted">e.g. six weeks of pitches paid at half term</span></label>
      <label class="inline"><input type="radio" name="kind" value="monthly"> Every month from <input type="month" name="month_from" value="<?= e($now) ?>"> until <input type="month" name="month_to"> <span class="small muted">(leave empty if it carries on)</span></label>
    </fieldset>
    <label>Note (optional) <input name="note" maxlength="255"></label>
    <button class="primary">Add cost</button>
  </form>

  <?php if ($costList): ?>
  <h3>Costs added</h3>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>What</th><th>Area</th><th class="num">Amount</th><th>When</th><th>Added</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($costList as $c): ?>
      <tr><td><?= e($c['label']) ?><?= $c['note'] ? '<br><span class="small muted">' . e($c['note']) . '</span>' : '' ?></td><td class="small"><?= e(PL_AREAS[$c['area']] ?? $c['area']) ?></td>
        <td class="num"><?= money((float) $c['amount']) ?><?= $c['kind'] === 'monthly' ? ' <span class="small muted">a month</span>' : '' ?></td>
        <td class="small"><?php if ($c['kind'] === 'spread'): ?><?= e(fdate((string) $c['from_date'], 'j M') . ' – ' . fdate((string) $c['to_date'], 'j M Y')) ?><?php elseif ($c['kind'] === 'monthly'): ?>From <?= e(date('M Y', strtotime((string) $c['from_date']))) ?><?= $c['to_date'] ? ' to ' . e(date('M Y', strtotime((string) $c['to_date']))) : ', ongoing' ?><?php else: ?><?= e(fdate((string) $c['from_date'], 'j M Y')) ?><?php endif; ?></td>
        <td class="small muted"><?= e((string) ($c['who'] ?? '')) ?> <?= e(fdate((string) $c['created_at'], 'j M')) ?></td>
        <td><form method="post" action="/reports/pl/cost/<?= (int) $c['id'] ?>/delete" onsubmit="return confirm('Remove this cost?')"><?= csrf_field() ?><button class="small">Remove</button></form></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<section class="card" id="prices">
  <h2>Cost prices</h2>
  <p class="small muted">What we pay, so the profit on what's sold is worked out. Kit: the adult and junior cost from the Reebok order book, and how many badges go on each item.
    Kids' sizes (Y…) use the junior cost. Leave a box empty if you don't know it yet: the item then counts as free, and the page says so.</p>
  <form method="post" action="/reports/pl/prices" class="stack"><?= csrf_field() ?>
    <div class="row">
      <label>Mega Card print cost per card (£) <input name="mega_cost" inputmode="decimal" size="8" value="<?= e((string) $megaCost) ?>"> <span class="small muted">sells for <?= money($megaPrice / 100) ?></span></label>
      <label>Cost per badge (£) <input name="badge_cost" inputmode="decimal" size="6" value="<?= e(number_format($badgeCost, 2, '.', '')) ?>"></label>
    </div>
    <?php if ($products): ?>
    <div class="table-wrap"><table class="list">
      <thead><tr><th>Kit item</th><th class="num">Sells for</th><th class="num">Adult cost (£)</th><th class="num">Junior cost (£)</th><th class="num">Badges</th><th class="num">Costs us each</th></tr></thead>
      <tbody>
      <?php foreach ($products as $p): $sell = array_filter([$p['price'], $p['youth_price']], fn ($v) => $v !== null);
        $ad = pl_kit_cost($p, 'M', $badgeCost); $jr = $p['cost_youth'] !== null ? pl_kit_cost($p, 'YM', $badgeCost) : null; ?>
        <tr<?= (int) $p['active'] ? '' : ' class="muted"' ?>><td><?= e(preg_replace('/^Catalan\s+/i', '', (string) $p['name'])) ?><?= (int) $p['active'] ? '' : ' <span class="small">(off sale)</span>' ?></td>
          <td class="num small"><?= $sell ? e(implode(' / ', array_map(fn ($v) => money((float) $v), $sell))) : '' ?></td>
          <td class="num"><input name="cost[<?= (int) $p['id'] ?>]" inputmode="decimal" size="7" value="<?= $p['cost_price'] !== null ? e(number_format((float) $p['cost_price'], 2, '.', '')) : '' ?>"></td>
          <td class="num"><input name="cost_youth[<?= (int) $p['id'] ?>]" inputmode="decimal" size="7" value="<?= $p['cost_youth'] !== null ? e(number_format((float) $p['cost_youth'], 2, '.', '')) : '' ?>"></td>
          <td class="num"><input name="badges[<?= (int) $p['id'] ?>]" inputmode="numeric" size="2" value="<?= $p['badges'] !== null ? (int) $p['badges'] : '' ?>"></td>
          <td class="num small"><?= $ad !== null ? money($ad) : '<span class="muted">not set</span>' ?><?= $jr !== null ? ' / ' . money($jr) . ' <span class="muted">kids</span>' : '' ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="small muted">Badge numbers are a first guess from the kit branding (crest and CATALAN on the tee, ¼ zip and tracksuit; one on the hat, cap, bag and bottle; none on shorts, socks and the base layer). Change any that are wrong.
      Bundles are costed from the items in them, since each item goes on the order.</p>
    <?php endif; ?>
    <button class="primary">Save cost prices</button>
  </form>
</section>

<section class="card">
  <h2>What's counted</h2>
  <ul class="small">
    <li><b>Classes:</b> class invoices (not void), spread over the term by the class's sessions in each month, skipping closed dates. Fees carried over from 6B with a term in the description are spread over that term.</li>
    <li><b>Camps:</b> what was paid for each camp day, in the month of the camp. <b>1-1s:</b> booked sessions, on the day. <b>Kit:</b> online shop orders (when paid) and orders through the office (when ordered). <b>Mega Cards</b> when paid. <b>Masterclass</b> payments when paid. <b>Other:</b> any other invoice, on its date.</li>
    <li><b>Coach pay:</b> the class rota (from <?= e(fdate(function_exists('wages_start') ? wages_start() : '2026-11-02', 'j M Y')) ?>), camp days and 1-1s, plus bonuses, admin days and other extra payments, as on the Wages page. Salaried pay isn't in Ops: add it as a monthly cost.</li>
    <li><b>Card fees</b> come from Stripe. Direct Debit and bank charges aren't in Ops: add them as costs.</li>
  </ul>
</section>
