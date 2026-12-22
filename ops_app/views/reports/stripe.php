<?php require __DIR__ . '/_tabs.php'; ?>
<?php
/* Reports → Stripe (22 Dec 2026, controllers/stripecheck.php): every Stripe card payment matched to Ops. */
$months = [];
for ($i = 0; $i < 8; $i++) {
    $months[] = date('Y-m', strtotime(date('Y-m-01') . " -$i months"));
}
$label = date('F Y', strtotime($month . '-01'));
$tot = ['n' => 0, 'gross' => 0.0, 'fee' => 0.0, 'refunded' => 0.0, 'net' => 0.0];
foreach ($byKind as $k) {
    foreach ($tot as $f => $_) {
        $tot[$f] += $k[$f];
    }
}
$who = function (array $t): string {
    if (!empty($t['family_id'])) {
        return '<a href="/families/' . (int) $t['family_id'] . '">' . e((string) $t['family']) . '</a>' . (!empty($t['legacy_id']) ? ' <span class="muted small">CS' . (int) $t['legacy_id'] . '</span>' : '');
    }
    $s = e((string) ($t['name'] ?: $t['email'] ?: 'No name in Stripe'));
    if (!empty($t['email']) && $t['name']) {
        $s .= ' <span class="muted small">' . e((string) $t['email']) . '</span>';
    }
    if (!empty($t['guess_family_id'])) {
        $s .= '<br><span class="small">Same email as <a href="/families/' . (int) $t['guess_family_id'] . '">' . e((string) $t['guess']) . '</a>'
            . (!empty($t['guess_cs']) ? ' (CS' . (int) $t['guess_cs'] . ')' : '') . '</span>';
    }
    return $s;
};
$amount = fn (array $t): string => money((float) ($t['captured'] ? $t['captured_amount'] : $t['amount']));
?>
<h1>Stripe payments: <?= e($label) ?></h1>
<form method="get" class="filters">
  <label>Month <select name="month"><?php foreach ($months as $m): ?><option value="<?= e($m) ?>" <?= $m === $month ? 'selected' : '' ?>><?= e(date('F Y', strtotime($m . '-01'))) ?></option><?php endforeach; ?></select></label>
  <button>Show</button>
  <a class="btn small" href="/reports/stripe/csv?month=<?= e($month) ?>">Download CSV</a>
</form>
<p class="muted small">Every card payment taken through Stripe (online class bookings, the parent account, Masterclass links, Mega Cards, the kit shop) matched to what Ops recorded for it.
  Read only: nothing here changes anything in Stripe.
  <?php if ($checkedAt): ?>Last checked with Stripe <?= e(fdate($checkedAt, 'D j M, H:i')) ?>.<?php else: ?>Not checked with Stripe yet.<?php endif; ?></p>
<?php if (!$accounts): ?>
  <p class="card strc-warn">Stripe isn't set up in Ops yet: add the secret key on <a href="/admin/booking">Admin → Online booking</a>.</p>
<?php elseif (!empty($sync) && !$sync['ok']): ?>
  <p class="card strc-warn">Couldn't check Stripe just now: <?= e((string) ($sync['error'] ?? '')) ?></p>
<?php endif; ?>
<form method="post" action="/reports/stripe/sync" class="inline-form"><?= csrf_field() ?><input type="hidden" name="month" value="<?= e($month) ?>">
  <button class="small">Check Stripe now</button>
  <?php if (count($accounts) > 1): ?><span class="hint">Checks Ops' Stripe account and the Mega Cards one.</span><?php endif; ?>
</form>

<div class="stats">
  <div class="stat"><b><?= money($tot['gross']) ?></b><span><?= (int) $tot['n'] ?> payment<?= $tot['n'] === 1 ? '' : 's' ?> taken in <?= e(date('M', strtotime($month . '-01'))) ?></span></div>
  <div class="stat"><b><?= money($tot['fee']) ?></b><span>Stripe fees</span></div>
  <div class="stat"><b><?= money($tot['refunded']) ?></b><span>Refunded</span></div>
  <div class="stat"><b><?= money(array_sum(array_map(fn ($p) => $p['status'] === 'paid' ? (float) $p['amount'] : 0, $payouts))) ?></b><span>Paid into the bank this month</span></div>
  <div class="stat"><b class="<?= $toSort ? 'bad-text' : '' ?>"><?= count($toSort) ?></b><span>To sort (all months)</span></div>
</div>

<section class="card" id="to-sort">
  <div class="card-head"><h2>To sort</h2></div>
  <?php if (!$toSort): ?>
    <p class="good-text">Nothing to sort: every Stripe payment is in Ops.</p>
  <?php else: ?>
    <p class="hint">Sort each one in Ops (record the payment on the right invoice, take off a refunded payment, link the order to the family), then mark it sorted with a short note. A family's CS number adds the note to their account.</p>
    <table class="list">
      <tr><th>Date</th><th>Who</th><th>What</th><th class="num">Amount</th><th>Problem</th><th></th></tr>
      <?php foreach ($toSort as $t): ?>
        <tr>
          <td class="small"><?= e(fdate((string) $t['created_at'], 'D j M Y H:i')) ?></td>
          <td><?= $who($t) ?></td>
          <td class="small"><?= e(STRC_KINDS[$t['kind']] ?? $t['kind']) ?><?= $t['ops_ref'] ? '<br><span class="muted">' . e((string) $t['ops_ref']) . '</span>' : '' ?><?= $t['description'] ? '<br><span class="muted">' . e((string) $t['description']) . '</span>' : '' ?></td>
          <td class="num"><?= $amount($t) ?><?= (float) $t['refunded_amount'] > 0 ? '<br><span class="small muted">' . money((float) $t['refunded_amount']) . ' refunded</span>' : '' ?>
            <?= $t['ops_amount'] !== null && abs((float) $t['ops_amount'] - (float) ($t['captured'] ? $t['captured_amount'] : $t['amount'])) >= 0.01 ? '<br><span class="small">Ops: ' . money((float) $t['ops_amount']) . '</span>' : '' ?></td>
          <td class="small"><span class="badge <?= in_array($t['state'], ['dispute', 'unknown', 'missing'], true) ? 'bad' : 'warn' ?>"><?= e(STRC_PROBLEMS[$t['state']] ?? $t['state']) ?></span>
            <?= $t['state_note'] ? '<br>' . e((string) $t['state_note']) : '' ?></td>
          <td class="small">
            <a href="<?= e(strc_dash_url($t)) ?>" target="_blank" rel="noopener">Open in Stripe</a>
            <form method="post" action="/reports/stripe/sort" class="stack strc-sort"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e((string) $t['id']) ?>">
              <input name="note" placeholder="How was it sorted?" maxlength="500" required>
              <?php if (!$t['family_id']): ?><input name="cs" placeholder="CS number (optional)" size="12" value="<?= !empty($t['guess_cs']) ? 'CS' . (int) $t['guess_cs'] : '' ?>"><?php endif; ?>
              <button class="small">Mark sorted</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
</section>

<?php if ($held): ?>
<section class="card">
  <h2>Cards held, not taken yet (<?= count($held) ?>)</h2>
  <p class="hint">Online class bookings hold the booking fee on the parent's card. It's taken when the booking is confirmed on <a href="/bookings">Bookings</a>; Stripe lets a hold go after 7 days.</p>
  <table class="list small">
    <?php foreach ($held as $t): ?>
      <tr><td><?= e(fdate((string) $t['created_at'], 'D j M H:i')) ?></td><td><?= $t['family_id'] ? '<a href="/families/' . (int) $t['family_id'] . '">' . e((string) $t['family']) . '</a>' : e((string) ($t['name'] ?: $t['email'])) ?></td>
        <td><?= e((string) ($t['state_note'] ?: '')) ?></td><td class="num"><?= money((float) $t['amount']) ?></td></tr>
    <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>

<div class="grid2">
<section class="card">
  <h2>What it was for: <?= e($label) ?></h2>
  <?php if (!$byKind): ?><p class="muted">No Stripe payments this month.</p><?php else: ?>
  <table class="list">
    <tr><th>Type</th><th class="num">Payments</th><th class="num">Taken</th><th class="num">Fees</th><th class="num">Refunded</th><th class="num">Net</th></tr>
    <?php foreach ($byKind as $k => $v): ?>
      <tr><td><?= e(STRC_KINDS[$k] ?? $k) ?></td><td class="num"><?= (int) $v['n'] ?></td><td class="num"><?= money($v['gross']) ?></td><td class="num"><?= money($v['fee']) ?></td>
        <td class="num"><?= $v['refunded'] > 0 ? money($v['refunded']) : '-' ?></td><td class="num"><?= money($v['net']) ?></td></tr>
    <?php endforeach; ?>
    <tr><td><b>All</b></td><td class="num"><b><?= (int) $tot['n'] ?></b></td><td class="num"><b><?= money($tot['gross']) ?></b></td><td class="num"><b><?= money($tot['fee']) ?></b></td>
      <td class="num"><b><?= money($tot['refunded']) ?></b></td><td class="num"><b><?= money($tot['net']) ?></b></td></tr>
  </table>
  <p class="small muted">Card payments Ops recorded on invoices from Stripe this month: <?= money($opsStripe) ?>. That's less than the total above because camp days, Mega Cards, kit shop orders and Masterclass payments aren't invoice payments.</p>
  <?php endif; ?>
</section>
<section class="card">
  <h2>Paid into the bank: <?= e($label) ?></h2>
  <?php if (!$payouts): ?><p class="muted">No Stripe payouts arrived this month.</p><?php else: ?>
    <?php foreach ($payouts as $p): ?>
      <details class="mx-boxset">
        <summary><b><?= money((float) $p['amount']) ?></b> on <?= e(fdate((string) $p['arrival_date'], 'D j M')) ?>
          <?= $p['status'] !== 'paid' ? '<span class="badge warn">' . e(str_replace('_', ' ', (string) $p['status'])) . '</span>' : '' ?>
          <span class="muted small"><?= (int) count($p['lines']) ?> payment<?= count($p['lines']) === 1 ? '' : 's' ?>, <?= money((float) $p['gross']) ?> taken, <?= money((float) $p['fees']) ?> fees<?= (float) $p['refunds'] != 0 ? ', ' . money(abs((float) $p['refunds'])) . ' refunded' : '' ?><?= (float) $p['other'] != 0 ? ', ' . money(abs((float) $p['other'])) . ((float) $p['other'] < 0 ? ' other Stripe charges' : ' other') : '' ?></span></summary>
        <table class="list small">
          <?php foreach ($p['lines'] as $t): ?>
            <tr><td><?= e(fdate((string) $t['created_at'], 'j M')) ?></td><td><?= $t['family_id'] ? '<a href="/families/' . (int) $t['family_id'] . '">' . e((string) $t['family']) . '</a>' : e((string) ($t['name'] ?: $t['email'])) ?></td>
              <td><?= e(STRC_KINDS[$t['kind']] ?? $t['kind']) ?></td><td class="num"><?= money((float) $t['captured_amount']) ?></td><td class="num muted"><?= money((float) $t['fee']) ?></td></tr>
          <?php endforeach; ?>
        </table>
      </details>
    <?php endforeach; ?>
  <?php endif; ?>
</section>
</div>

<section class="card">
  <details>
    <summary><b>Every Stripe payment in <?= e($label) ?></b> (<?= count($rows) ?>)</summary>
    <table class="list small">
      <tr><th>Date</th><th>Who</th><th>What</th><th>In Ops</th><th class="num">Amount</th><th class="num">Fee</th><th>Check</th></tr>
      <?php foreach ($rows as $t): ?>
        <tr><td><?= e(fdate((string) $t['created_at'], 'j M H:i')) ?></td><td><?= $who($t) ?></td><td><?= e(STRC_KINDS[$t['kind']] ?? $t['kind']) ?></td>
          <td><?= e((string) ($t['ops_ref'] ?: '-')) ?></td><td class="num"><?= $amount($t) ?><?= !$t['captured'] ? ' <span class="muted">held</span>' : '' ?></td><td class="num muted"><?= money((float) $t['fee']) ?></td>
          <td><?php if (in_array($t['state'], STRC_FINE, true)): ?><span class="badge good"><?= $t['state'] === 'refunded' ? 'refunded in full' : 'ok' ?></span><?php elseif ($t['sorted_at']): ?><span class="badge">sorted</span><?php else: ?><span class="badge warn"><?= e(STRC_PROBLEMS[$t['state']] ?? $t['state']) ?></span><?php endif; ?></td></tr>
      <?php endforeach; ?>
    </table>
  </details>
</section>

<?php if ($sorted): ?>
<section class="card">
  <details>
    <summary><b>Sorted recently</b> (<?= count($sorted) ?>)</summary>
    <table class="list small">
      <?php foreach ($sorted as $t): ?>
        <tr><td><?= e(fdate((string) $t['created_at'], 'j M')) ?></td><td><?= e((string) ($t['family'] ?: $t['name'] ?: $t['email'])) ?></td><td class="num"><?= $amount($t) ?></td>
          <td><?= e(STRC_PROBLEMS[$t['sorted_state'] ?? ''] ?? (string) $t['sorted_state']) ?></td><td><?= e((string) $t['sorted_note']) ?> <span class="muted">(<?= e((string) $t['who']) ?>, <?= e(fdate((string) $t['sorted_at'], 'j M')) ?>)</span></td>
          <td><form method="post" action="/reports/stripe/sort" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e((string) $t['id']) ?>"><input type="hidden" name="undo" value="1"><button class="small">Put back</button></form></td></tr>
      <?php endforeach; ?>
    </table>
  </details>
</section>
<?php endif; ?>
