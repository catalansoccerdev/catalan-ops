<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Data check</h1>
<p class="hint">Things in Ops that don't add up, worked out fresh each time this page opens. Fix each one on the family, sale or camp page, then refresh: it drops off the list.</p>
<nav class="audiences">
<?php foreach (DC_SECTIONS as $k => $label): $n = count($checks[$k]['rows']); ?>
  <a href="#<?= e($k) ?>" class="<?= $checks[$k]['error'] ? 'inv-not_paid' : ($n ? 'inv-part_paid' : 'inv-paid') ?>"><?= e($label) ?> <span><?= $checks[$k]['error'] ? '!' : $n ?></span></a>
<?php endforeach; ?>
</nav>

<?php $sec = function (string $k, string $hint) use ($checks) { ?>
  <h2 id="<?= e($k) ?>"><?= e(DC_SECTIONS[$k]) ?> <span class="muted small">(<?= count($checks[$k]['rows']) ?>)</span></h2>
  <p class="small muted"><?= $hint ?></p>
  <?php if ($checks[$k]['error']): ?><section class="card"><p class="bad-text"><?= e($checks[$k]['error']) ?></p></section><?php endif; ?>
  <?php if (!$checks[$k]['error'] && !$checks[$k]['rows']): ?><section class="card"><p class="muted">Nothing to fix.</p></section><?php endif; ?>
<?php }; ?>
<?php $fam = fn($id, $name) => $id ? '<a href="/families/' . (int) $id . '">' . e($name ?: 'Family #' . $id) . '</a>' : '<span class="muted">No family</span>'; ?>

<?php $sec('ddref', 'Smart Debit puts a run line on the family whose CS number is in the reference. A reference with someone else\'s number sends the money to them, so fix the reference on the family (or the CS number) before the next run. A number nobody has is only listed for families with a child in a class now (the DD run is built from classes).'); ?>
<?php if ($checks['ddref']['rows']): ?>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Family</th><th>CS number</th><th>DD reference</th><th>Problem</th><th>Status</th></tr></thead>
  <tbody>
  <?php foreach ($checks['ddref']['rows'] as $r): ?>
    <tr>
      <td><?= $fam($r['id'], $r['name']) ?></td>
      <td><?= $r['legacy_id'] ? 'CS' . (int) $r['legacy_id'] : '<span class="muted">none</span>' ?></td>
      <td><b><?= e($r['ref']) ?></b></td>
      <td class="small"><?= implode('<br>', $r['why']) ?></td>
      <td class="small"><?= $r['membership_status'] ? status_badge($r['membership_status']) : '' ?><?= $r['dd_status'] ? ' <span class="muted">DD: ' . e($r['dd_status']) . '</span>' : '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

<?php $sec('ddlive', 'The family\'s DD status isn\'t Live (DD), but they look like a Direct Debit payer: a DD payment in the last 100 days, a DD set-up email matched to them in the last 180 days, or a membership status that says Live DD. Cancelled DDs and lapsed families are left out.'); ?>
<?php if ($checks['ddlive']['rows']): ?>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Family</th><th>CS number</th><th>DD status</th><th>Membership</th><th>Why it looks like a DD payer</th></tr></thead>
  <tbody>
  <?php foreach ($checks['ddlive']['rows'] as $r): ?>
    <tr>
      <td><?= $fam($r['id'], $r['name']) ?></td>
      <td><?= $r['legacy_id'] ? 'CS' . (int) $r['legacy_id'] : '' ?></td>
      <td><?= $r['dd_status'] !== null && $r['dd_status'] !== '' ? e($r['dd_status']) : '<span class="muted">not set</span>' ?></td>
      <td class="small"><?= $r['membership_status'] ? status_badge($r['membership_status']) : '' ?></td>
      <td class="small"><?= e(implode(' · ', $r['why'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

<?php $sec('sales', 'The same child logged as a new member twice in one term, or as a trial twice within 45 days (sales in the last 6 months). Both count in the sales numbers: edit or remove the extra one. Same-day ones are almost always the same sale logged twice; others can be a second class.'); ?>
<?php if ($checks['sales']['rows']): ?>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Child</th><th>Family</th><th>Logged as</th><th>Sales</th></tr></thead>
  <tbody>
  <?php foreach ($checks['sales']['rows'] as $g): ?>
    <tr>
      <td><?= e($g['child'] ?: '—') ?></td>
      <td><?= $fam($g['family_id'], $g['family']) ?></td>
      <td><?= e($g['kind']) ?> × <?= count($g['sales']) ?><?= $g['same_day'] ? ' <span class="badge warn">same day</span>' : '' ?></td>
      <td class="small"><?php foreach ($g['sales'] as $s): ?><div><a href="/sales/<?= (int) $s['id'] ?>/edit"><?= fdate($s['sale_date']) ?></a> · <?= e($s['seller']) ?> · <?= e($s['class'] ?: $s['class_label'] ?: 'no class') ?></div><?php endforeach; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

<?php $sec('campover', 'Days from the last 120 days (and booked ahead) where more has been paid than the day costs at the card price (the dearest way to pay): member price for members, £25 a day for a full week, plus any price change. The extra usually belongs on the family\'s camp account.'); ?>
<?php if ($checks['campover']['rows']): ?>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Day</th><th>Child</th><th>Family</th><th>Paid by</th><th class="num">Costs</th><th class="num">Paid</th><th class="num">Over by</th></tr></thead>
  <tbody>
  <?php foreach ($checks['campover']['rows'] as $r): ?>
    <tr>
      <td><a href="/camps/register?day=<?= e($r['day']) ?>#b<?= (int) $r['id'] ?>"><?= fdate($r['day'], 'D j M Y') ?></a></td>
      <td><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?><?= $r['member'] ? ' <span class="muted small">member</span>' : '' ?></td>
      <td><?= $r['family_id'] ? '<a href="/families/' . (int) $r['family_id'] . '/camps">' . e($r['family']) . '</a>' : '' ?></td>
      <td><?= e(CAMP_PAY_METHODS[$r['pay_method'] ?? ''] ?? (string) $r['pay_method']) ?></td>
      <td class="num"><?= money($r['price']) ?></td>
      <td class="num"><?= money($r['paid']) ?></td>
      <td class="num bad-text"><?= money($r['over']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

<?php $sec('campacct', 'Until 21 Dec 2026, a day paid from the family\'s camp balance was recorded as cash, so it was counted in that day\'s cash. These days were paid from the balance (the payment record says so). From now on they\'re recorded as "From account balance".'); ?>
<?php if ($checks['campacct']['rows']): ?>
<?php if ($canFix): ?>
<form method="post" action="/reports/data-check/camp-account" class="inline-form">
  <?= csrf_field() ?>
  <button>Record these <?= count($checks['campacct']['rows']) ?> days as paid from the account balance</button>
</form>
<?php else: ?><p class="small muted">A finance login or an admin can fix these in one go here.</p><?php endif; ?>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Day</th><th>Child</th><th>Family</th><th>Recorded as</th><th class="num">Paid</th></tr></thead>
  <tbody>
  <?php foreach ($checks['campacct']['rows'] as $r): ?>
    <tr>
      <td><a href="/camps/register?day=<?= e($r['day']) ?>#b<?= (int) $r['id'] ?>"><?= fdate($r['day'], 'D j M Y') ?></a></td>
      <td><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></td>
      <td><?= $r['family_id'] ? '<a href="/families/' . (int) $r['family_id'] . '/camps">' . e($r['family']) . '</a>' : '' ?></td>
      <td>Cash</td>
      <td class="num"><?= money($r['paid']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

<?php $sec('twoclass', 'Booked into two classes on the same day at the same time, in terms that overlap (live and pending classes). Usually a move where the old place wasn\'t taken off.'); ?>
<?php if ($checks['twoclass']['rows']): ?>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Child</th><th>Family</th><th>When</th><th>Classes</th></tr></thead>
  <tbody>
  <?php foreach ($checks['twoclass']['rows'] as $r): ?>
    <tr>
      <td><a href="/children/<?= (int) $r['child_id'] ?>"><?= e($r['child']) ?></a></td>
      <td><?= $fam($r['family_id'], $r['family']) ?></td>
      <td><?= e($r['day'] . ' ' . $r['time']) ?></td>
      <td class="small"><?php foreach ($r['classes'] as $c): ?><div><a href="/classes/<?= (int) $c['pid'] ?>"><?= e($c['name']) ?></a><?= $c['trial'] ? ' <span class="badge neutral">trial</span>' : '' ?></div><?php endforeach; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

<?php $sec('invoices', 'Invoices made in Ops in the last 18 months (not void) whose status doesn\'t match the amounts (e.g. marked paid but less than the total paid), or, for invoices made from 1 Nov 2026, where "paid" isn\'t the total of the payments on the invoice (invoices from the October 6B import carry 6B\'s paid amounts without payment lines). Open the invoice and check it.'); ?>
<?php if ($checks['invoices']['rows']): ?>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Invoice</th><th>Family</th><th class="num">Total</th><th class="num">Paid says</th><th class="num">Payments add up to</th><th>Status</th></tr></thead>
  <tbody>
  <?php foreach ($checks['invoices']['rows'] as $r): ?>
    <tr>
      <td><a href="/invoices/<?= (int) $r['id'] ?>">#<?= (int) $r['id'] ?></a> <span class="small muted"><?= e(mb_strimwidth((string) $r['what'], 0, 40, '…')) ?> · <?= fdate($r['issued_on']) ?></span></td>
      <td><?= $fam($r['family_id'], $r['family']) ?></td>
      <td class="num"><?= money($r['total']) ?></td>
      <td class="num<?= abs((float) $r['paid_amount'] - (float) $r['payments']) > 0.009 ? ' bad-text' : '' ?>"><?= money($r['paid_amount']) ?></td>
      <td class="num"><?= money($r['payments']) ?></td>
      <td class="small"><?= e(str_replace('_', ' ', (string) $r['status'])) ?><?= $r['status'] !== $r['expected'] ? ' <span class="bad-text">(should be ' . e(str_replace('_', ' ', (string) $r['expected'])) . ')</span>' : '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

<?php $sec('contact', 'Families with a child in a class now who have no phone number we can call or text (10 digits or more) or no email address that looks valid, on either parent.'); ?>
<?php if ($checks['contact']['rows']): ?>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Family</th><th>CS number</th><th>Missing</th><th>Phone</th><th>Email</th></tr></thead>
  <tbody>
  <?php foreach ($checks['contact']['rows'] as $r): ?>
    <tr>
      <td><?= $fam($r['id'], $r['name']) ?></td>
      <td><?= $r['legacy_id'] ? 'CS' . (int) $r['legacy_id'] : '' ?></td>
      <td class="bad-text"><?= e(implode(' and ', $r['missing'])) ?></td>
      <td class="small"><?= e(trim($r['phone'] . ' ' . $r['phone2'])) ?></td>
      <td class="small"><?= e(trim($r['email'] . ' ' . $r['email2'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
