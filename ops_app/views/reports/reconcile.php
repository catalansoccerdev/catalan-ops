<?php require __DIR__ . '/_tabs.php'; ?>
<?php
$months = [];
for ($i = 0; $i < 8; $i++) { $months[] = date('Y-m', strtotime(date('Y-m-01') . " -$i months")); }
$s = $r['stmt'];
$diff = function (?float $a, float $b): string {
    if ($a === null) { return '<span class="muted">enter the statement total</span>'; }
    $d = round($a - $b, 2);
    return abs($d) < 0.01 ? '<span class="badge good">Matches</span>' : '<span class="badge bad">' . ($d > 0 ? money($d) . ' more on the statement' : money(-$d) . ' more in Ops') . '</span>';
};
?>
<h1>Money reconciliation: <?= e(date('F Y', strtotime($r['from']))) ?></h1>
<form method="get" class="filters"><label>Month <select name="month"><?php foreach ($months as $m): ?><option value="<?= e($m) ?>" <?= $m === $r['month'] ? 'selected' : '' ?>><?= e(date('F Y', strtotime($m . '-01'))) ?></option><?php endforeach; ?></select></label><button>Show</button></form>
<p class="muted small">What Ops has recorded for the month, next to what Breathe and Smart Debit say. Type the totals from the Breathe and Smart Debit statements (what actually landed) to check them against Ops.</p>
<div class="stats">
  <div class="stat"><b><?= money($r['ops_total']) ?></b><span>Recorded in Ops (not credits)</span></div>
  <div class="stat"><b><?= money($r['ops_card']) ?></b><span>Card payments in Ops</span></div>
  <div class="stat"><b><?= money($r['ops_dd']) ?></b><span>Direct Debit in Ops</span></div>
  <div class="stat"><b><?= money((float) $r['fails']['t']) ?></b><span><?= (int) $r['fails']['n'] ?> failed Direct Debits</span></div>
</div>
<div class="grid2">
<section class="card">
  <h2>Breathe (card)</h2>
  <table class="list">
    <tr><td>Successful card emails from Breathe</td><td class="num"><?= money($r['breathe_total']) ?></td></tr>
    <tr><td>Card payments recorded in Ops (not Stripe)</td><td class="num"><?= money($r['ops_card']) ?></td></tr>
    <tr><td>Breathe statement total</td><td class="num"><?= isset($s['breathe']) ? money((float) $s['breathe']) : '-' ?></td></tr>
    <tr><td><b>Statement vs Ops</b></td><td class="num"><?= $diff(isset($s['breathe']) ? (float) $s['breathe'] : null, $r['ops_card']) ?></td></tr>
  </table>
  <?php if ($r['breathe']): ?><p class="small muted">Breathe emails by what Ops did: <?php foreach ($r['breathe'] as $b) { echo e(str_replace('_', ' ', (string) $b['action'])) . ' ' . (int) $b['n'] . ' (' . money((float) $b['t']) . ') · '; } ?></p><?php else: ?><p class="small muted">Breathe emails are read from 16 Nov 2026 onwards.</p><?php endif; ?>
  <?php $open = array_filter($r['breathe_open'], fn ($c) => !$c['now_in_ops']); ?>
  <?php if ($open): ?>
  <h3>Paid on Breathe, not found in Ops (<?= count($open) ?>)</h3>
  <table class="list"><?php foreach ($open as $c): ?>
    <tr><td><?= $c['family_id'] ? '<a href="/families/' . (int) $c['family_id'] . '">' . e($c['family']) . '</a>' : e((string) $c['name']) . ' <span class="small muted">no customer match</span>' ?></td>
      <td class="small muted"><?= e(fdate(substr((string) $c['paid_at'], 0, 10), 'j M')) ?></td><td class="num"><?= money((float) $c['amount']) ?></td></tr>
  <?php endforeach; ?></table>
  <?php elseif ($r['breathe_open']): ?><p class="small good-text">Every Breathe payment that needed checking is now in Ops.</p><?php endif; ?>
</section>
<section class="card">
  <h2>Smart Debit (Direct Debit)</h2>
  <table class="list">
    <tr><td>Paid lines in the Smart Debit files uploaded</td><td class="num"><?= money($r['sd_file_paid']) ?></td></tr>
    <tr><td>Recorded on invoices from those uploads</td><td class="num"><?= money($r['sd_recorded']) ?></td></tr>
    <tr><td>All Direct Debit payments in Ops</td><td class="num"><?= money($r['ops_dd']) ?></td></tr>
    <tr><td>Smart Debit statement total</td><td class="num"><?= isset($s['smartdebit']) ? money((float) $s['smartdebit']) : '-' ?></td></tr>
    <tr><td><b>Statement vs Ops</b></td><td class="num"><?= $diff(isset($s['smartdebit']) ? (float) $s['smartdebit'] : null, $r['ops_dd']) ?></td></tr>
  </table>
  <?php if ($r['sd']): ?>
  <table class="list small"><tr><th>Upload</th><th class="num">File paid</th><th class="num">Recorded</th><th class="num">Returned unpaid</th></tr>
    <?php foreach ($r['sd'] as $b): ?>
    <tr><td><?= e(fdate((string) $b['paid_on'], 'j M')) ?> <span class="muted"><?= e((string) $b['note']) ?></span><?= $b['undone_at'] ? ' <span class="badge">nothing new / undone</span>' : '' ?></td>
      <td class="num"><?= $b['paid_total'] !== null ? money((float) $b['paid_total']) . ' (' . (int) $b['paid_n'] . ')' : '<span class="muted">not kept</span>' ?></td>
      <td class="num"><?= money((float) $b['total']) ?></td>
      <td class="num"><?= $b['unpaid_total'] !== null ? money((float) $b['unpaid_total']) . ' (' . (int) $b['unpaid_n'] . ')' : '-' ?></td></tr>
    <?php endforeach; ?>
  </table>
  <p class="small muted">File totals are kept for uploads from 16 Nov 2026. "File paid" more than "Recorded" = paid lines Ops couldn't match to a family or invoice.</p>
  <?php else: ?><p class="small muted">No Smart Debit uploads this month.</p><?php endif; ?>
</section>
</div>
<?php if (function_exists('strc_month_summary')): $st = strc_month_summary($r['month']); ?>
<section class="card">
  <h2>Stripe (card online)</h2>
  <table class="list">
    <tr><td>Taken through Stripe (<?= (int) ($st['n'] ?? 0) ?> payments)</td><td class="num"><?= money((float) ($st['gross'] ?? 0)) ?></td></tr>
    <tr><td>Stripe fees</td><td class="num"><?= money((float) ($st['fee'] ?? 0)) ?></td></tr>
    <tr><td>Refunded</td><td class="num"><?= money((float) ($st['refunded'] ?? 0)) ?></td></tr>
    <tr><td>Paid into the bank this month</td><td class="num"><?= money((float) ($st['paid_out'] ?? 0)) ?></td></tr>
    <tr><td>Recorded on invoices in Ops from Stripe</td><td class="num"><?= money($r['ops_stripe']) ?></td></tr>
    <tr><td><b>To sort</b></td><td class="num"><?= $st['to_sort'] ? '<span class="badge bad">' . (int) $st['to_sort'] . '</span>' : '<span class="badge good">None</span>' ?></td></tr>
  </table>
  <p class="small muted">Every Stripe payment matched to Ops, payouts and the CSV are on <a href="/reports/stripe?month=<?= e($r['month']) ?>">Reports → Stripe</a><?= !empty($st['checked_at']) ? ' (last checked ' . e(fdate((string) $st['checked_at'], 'j M H:i')) . ')' : '' ?>.</p>
</section>
<?php endif; ?>
<section class="card">
  <h2>Statement totals for <?= e(date('F Y', strtotime($r['from']))) ?></h2>
  <form method="post" action="/reports/reconcile" class="inline-form"><?= csrf_field() ?><input type="hidden" name="month" value="<?= e($r['month']) ?>">
    <label>Breathe £ <input name="breathe" size="9" value="<?= isset($s['breathe']) ? e(number_format((float) $s['breathe'], 2, '.', '')) : '' ?>"></label>
    <label>Smart Debit £ <input name="smartdebit" size="9" value="<?= isset($s['smartdebit']) ? e(number_format((float) $s['smartdebit'], 2, '.', '')) : '' ?>"></label>
    <label>Note <input name="note" size="30" value="<?= e((string) ($s['note'] ?? '')) ?>"></label>
    <button class="primary">Save</button>
  </form>
  <?php if (!empty($s['by'])): ?><p class="small muted">Saved by <?= e($s['by']) ?>, <?= e(fdate(substr((string) $s['at'], 0, 10), 'j M')) ?>.</p><?php endif; ?>
  <h3>Everything recorded in Ops this month</h3>
  <table class="list small"><?php foreach ($r['ops'] as $o): ?>
    <tr><td><?= e(function_exists('method_label') ? method_label((string) $o['method']) : (string) $o['method']) ?><?= $o['source'] !== '' ? ' <span class="muted">via ' . e($o['source']) . '</span>' : '' ?></td><td class="num"><?= (int) $o['n'] ?></td><td class="num"><?= money((float) $o['t']) ?></td></tr>
  <?php endforeach; ?></table>
</section>
