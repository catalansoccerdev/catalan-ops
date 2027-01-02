<?php require __DIR__ . '/_tabs.php'; ?>
<?php
/* Reports → Breathe (2 Jan 2027, controllers/breathecheck.php): every Breathe card payment checked against Ops. */
$months = [];
for ($i = 0; $i < 3; $i++) {
    $m = date('Y-m', strtotime(date('Y-m-01') . " -$i months"));
    if ($m >= substr(BRC_FROM, 0, 7)) {
        $months[] = $m;
    }
}
$label = date('F Y', strtotime($month . '-01'));
$payer = function (array $c): string {
    $s = e((string) ($c['name'] ?: 'No name on the payment'));
    $bits = array_filter([(string) $c['email'], (string) $c['postcode']]);
    if ($bits) {
        $s .= '<br><span class="muted small">' . e(implode(' · ', $bits)) . '</span>';
    }
    return $s;
};
$fam = fn (array $c): string => $c['match_family']
    ? '<a href="/families/' . (int) $c['match_family'] . '">' . e((string) $c['family']) . '</a>' . ($c['legacy_id'] ? ' <span class="muted small">CS' . (int) $c['legacy_id'] . '</span>' : '')
    : '<span class="muted">No customer match</span>';
$tot = ['n' => 0, 't' => 0.0, 'ok' => 0, 'okt' => 0.0];
foreach ($monthRows as $r) {
    $tot['n']++;
    $tot['t'] += (float) $r['amount'];
    if (in_array($r['state'], ['ok', 'sorted', 'staff'], true)) {
        $tot['ok']++;
        $tot['okt'] += (float) $r['amount'];
    }
}
$kinds = ['auto' => 'Recorded by Ops', 'staff_card' => 'Recorded by staff', 'masterclass' => 'Masterclass', 'camp' => 'Camp', 'other_method' => 'Check the method',
    'task_done' => 'Ticked off by staff', 'sorted' => 'Sorted', 'no_payment' => 'Nothing in Ops', 'no_customer' => 'No customer match'];
?>
<h1>Breathe card payments: <?= e($label) ?></h1>
<form method="get" class="filters">
  <label>Month <select name="month"><?php foreach ($months as $m): ?><option value="<?= e($m) ?>" <?= $m === $month ? 'selected' : '' ?>><?= e(date('F Y', strtotime($m . '-01'))) ?></option><?php endforeach; ?></select></label>
  <button>Show</button>
</form>
<p class="muted small">Every successful card payment from the Breathe payment emails (read from 16 Nov 2026) checked against Ops: invoices, Masterclass places and camp payments.
  When one is in Ops, its "record it" task is ticked off with a note saying where.
  <?php if ($checkedAt): ?>Last checked <?= e(fdate($checkedAt, 'D j M, H:i')) ?> (every 15 minutes).<?php endif; ?></p>
<form method="post" action="/reports/breathe/check" class="inline-form"><?= csrf_field() ?><input type="hidden" name="month" value="<?= e($month) ?>"><button class="small">Check now</button></form>

<div class="stats">
  <div class="stat"><b><?= money($tot['t']) ?></b><span><?= (int) $tot['n'] ?> payment<?= $tot['n'] === 1 ? '' : 's' ?> in <?= e(date('M', strtotime($month . '-01'))) ?></span></div>
  <div class="stat"><b><?= money($tot['okt']) ?></b><span><?= (int) $tot['ok'] ?> in Ops or handled</span></div>
  <div class="stat"><b class="<?= $toSort ? 'bad-text' : '' ?>"><?= count($toSort) ?></b><span>To sort (all months)</span></div>
  <div class="stat"><b><?= count($staff) ?></b><span>Ticked off by staff, not found in Ops (all months)</span></div>
  <div class="stat"><b><?= (int) ($failed['n'] ?? 0) ?></b><span>Failed in <?= e(date('M', strtotime($month . '-01'))) ?> (no money in)</span></div>
</div>

<section class="card" id="to-sort">
  <div class="card-head"><h2>To sort</h2></div>
  <?php if (!$toSort): ?>
    <p class="good-text">Nothing to sort: every Breathe payment is in Ops.</p>
  <?php else: ?>
    <p class="hint">Find where each payment belongs and record it in Ops (the invoice, the Masterclass place or the camp account). It drops off this list by itself within 15 minutes.
      If it doesn't belong anywhere in Ops (say a refund, or a payment for something else), mark it sorted with a short note. A CS number puts the note on that family's account.</p>
    <table class="list">
      <tr><th>Date</th><th>Payer</th><th>Family</th><th>For</th><th class="num">Amount</th><th>Problem</th><th></th></tr>
      <?php foreach ($toSort as $c): ?>
        <tr>
          <td class="small"><?= e(fdate((string) $c['paid_at'], 'D j M Y H:i')) ?></td>
          <td><?= $payer($c) ?></td>
          <td><?= $fam($c) ?>
            <?php if (!empty($c['guess'])): ?><br><span class="small">Same surname: <?= implode(', ', array_map(fn ($g) => '<a href="/families/' . (int) $g['id'] . '">' . e((string) $g['name']) . '</a>' . ($g['legacy_id'] ? ' (CS' . (int) $g['legacy_id'] . ')' : ''), $c['guess'])) ?></span><?php endif; ?></td>
          <td class="small"><?= e((string) ($c['order_ref'] ?: '')) ?></td>
          <td class="num"><?= money((float) $c['amount']) ?></td>
          <td class="small"><span class="badge <?= $c['kind'] === 'no_customer' ? 'bad' : 'warn' ?>"><?= e($kinds[$c['kind']] ?? $c['kind']) ?></span><br><?= e((string) $c['how']) ?></td>
          <td class="small">
            <form method="post" action="/reports/breathe/sort" class="stack strc-sort"><?= csrf_field() ?><input type="hidden" name="txref" value="<?= e((string) $c['txref']) ?>">
              <input name="note" placeholder="How was it sorted?" maxlength="500" required>
              <?php if (!$c['match_family']): ?><input name="cs" placeholder="CS number (optional)" size="12"><?php endif; ?>
              <button class="small">Mark sorted</button>
            </form>
            <span class="muted">Ref <?= e((string) $c['txref']) ?></span>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
</section>

<?php if ($staff): ?>
<details class="card">
  <summary><b>Ticked off by staff, but not found in Ops (<?= count($staff) ?>)</b></summary>
  <p class="hint">Someone ticked off the task, so these aren't on the list to sort. Ops couldn't find the payment on the family's invoices, Masterclass or camp account, so it may have gone on another family, a different date or amount. Worth a look when there's time.</p>
  <table class="list small">
    <tr><th>Date</th><th>Payer</th><th>Family</th><th>For</th><th class="num">Amount</th><th>Note</th></tr>
    <?php foreach ($staff as $c): ?>
      <tr><td><?= e(fdate((string) $c['paid_at'], 'j M Y')) ?></td><td><?= $payer($c) ?></td><td><?= $fam($c) ?></td><td><?= e((string) ($c['order_ref'] ?: '')) ?></td>
        <td class="num"><?= money((float) $c['amount']) ?></td><td><?= e((string) $c['how']) ?></td></tr>
    <?php endforeach; ?>
  </table>
</details>
<?php endif; ?>

<details class="card">
  <summary><b>Every Breathe payment in <?= e($label) ?> (<?= count($monthRows) ?>)</b></summary>
  <?php if (!$monthRows): ?><p class="muted">No Breathe payments this month.</p><?php else: ?>
  <table class="list small">
    <tr><th>Date</th><th>Payer</th><th>Family</th><th>For</th><th class="num">Amount</th><th>In Ops</th></tr>
    <?php foreach ($monthRows as $c): ?>
      <tr><td><?= e(fdate((string) $c['paid_at'], 'j M H:i')) ?></td><td><?= $payer($c) ?></td><td><?= $fam($c) ?></td><td><?= e((string) ($c['order_ref'] ?: '')) ?></td>
        <td class="num"><?= money((float) $c['amount']) ?></td>
        <td><span class="badge <?= $c['state'] === 'sort' ? 'bad' : ($c['state'] === 'ok' && $c['kind'] !== 'other_method' ? 'good' : 'warn') ?>"><?= e($kinds[$c['kind']] ?? $c['kind']) ?></span> <?= e((string) $c['how']) ?><?= $c['task_closed_at'] ? ' <span class="muted">· task ticked off ' . e(fdate((string) $c['task_closed_at'], 'j M')) . '</span>' : '' ?></td></tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
</details>

<?php if ($sorted): ?>
<details class="card">
  <summary><b>Sorted recently (<?= count($sorted) ?>)</b></summary>
  <table class="list small">
    <?php foreach ($sorted as $c): ?>
      <tr><td><?= e(fdate((string) $c['paid_at'], 'j M Y')) ?></td><td><?= $payer($c) ?></td><td class="num"><?= money((float) $c['amount']) ?></td>
        <td><?= e((string) $c['sorted_note']) ?> <span class="muted">(<?= e((string) ($c['sorted_name'] ?: 'staff')) ?>, <?= e(fdate((string) $c['sorted_at'], 'j M')) ?>)</span></td>
        <td><form method="post" action="/reports/breathe/sort" class="inline-form"><?= csrf_field() ?><input type="hidden" name="txref" value="<?= e((string) $c['txref']) ?>"><input type="hidden" name="undo" value="1"><button class="small">Put back</button></form></td></tr>
    <?php endforeach; ?>
  </table>
</details>
<?php endif; ?>
