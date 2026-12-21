<p class="crumbs"><a href="/invoices">Invoices</a></p>
<h1>Direct Debit upload file</h1>
<p class="muted">Builds the Smart Debit upload from next term's unpaid invoices for children in next term's classes. Full term payers pay the full amount owed; 3-way split (Option 3) customers pay <?= e(money($split)) ?> per invoice; everyone else pays <?= e(money($half)) ?> per invoice for the first half term (never more than they owe). Recurring card (RC), cash, childcare voucher (CCV), HSM / HFSM and DO NOT BILL families, and anyone without a DD reference, are left out. Annual payers are listed on their own and always need checking by hand. Making the file doesn't record anything in Ops.</p>

<form method="get" action="/invoices/dd-export" class="filters">
  <label>Next term starts <input type="date" name="term" value="<?= e($termStart) ?>"></label>
  <label>Collection date <input type="date" name="due" value="<?= e($due) ?>"></label>
  <label>First half term (£) <input name="half" value="<?= e(number_format($half, 2, '.', '')) ?>" size="6" inputmode="decimal"></label>
  <label>Option 3 (£) <input name="split" value="<?= e(number_format($split, 2, '.', '')) ?>" size="6" inputmode="decimal"></label>
  <label class="inline"><input type="checkbox" name="test" value="1" <?= $test ? 'checked' : '' ?>> Dummy run on this term's classes</label>
  <button>Update</button>
  <?php if ($lines): ?>
    <button class="primary" name="download" value="1">Download upload file (<?= count($lines) ?> lines, <?= e(money($total)) ?>)</button>
  <?php endif; ?>
</form>

<?php if ($test): ?><p class="flash bad">Dummy run: using this term's live classes and what's still owed on them, just to check the file. Don't upload this one.</p><?php endif; ?>
<?php if (!$progs): ?>
  <section class="card"><p class="bad-text">No upcoming (pending) classes start then, so there's nothing to collect for. Check the term date, or roll the classes over to next term first.</p></section>
<?php return; endif; ?>

<?php $ddTypes = ['full' => ['Full term payers', 'purple', 'the full amount owed'], 'half' => ['Half term payers', '', money($half) . ' per invoice (first half term)'], 'split' => ['Pay in 3 payers (Option 3)', 'blue', money($split) . ' per invoice (£65, £65, £60)'], 'annual' => ['Annual payers', 'warn', 'check each one by hand before uploading']]; ?>
<?php
$ncCats = ['rc' => 'Recurring card payers (RC)', 'cash' => 'Cash payers', 'ccv' => 'Childcare voucher payers (CCV)', 'hsm' => 'HSM / HFSM classes', 'nobill' => 'Marked DO NOT BILL', 'skip' => 'Left out at their request', 'noref' => 'No DD reference saved', 'hot' => 'Hot leads: not fully signed up yet (not counted)'];
$nc = [];
foreach ($excluded as $x) { $c = $x['cat'] ?? 'noref'; $nc[$c][] = $x; }
// 20 Nov 2026: hot leads (cat 'hot') are listed but not counted in the totals
$leftOutCount = count(array_filter($excluded, fn ($x) => empty($x['partial']) && ($x['cat'] ?? '') !== 'hot'));
$ncTotal = array_sum(array_column(array_filter($excluded, fn ($x) => ($x['cat'] ?? '') !== 'hot'), 'owed'));
?>
<div class="card dash-figures">
  <div><b><?= count($lines) ?></b><span>lines in the file</span></div>
  <div><b><?= e(money($total)) ?></b><span>to collect on <?= e(fdate($due)) ?></span></div>
  <div class="<?= $leftOutCount ? '' : 'quiet' ?>"><b><?= $leftOutCount ?></b><span>left out</span></div>
  <div class="<?= $ncTotal > 0 ? '' : 'quiet' ?>"><b><?= e(money($ncTotal)) ?></b><span>owed but not collected by DD</span></div>
</div>
<section class="card dd-breakdown">
  <h2>Breakdown</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Payers</th><th>How much each</th><th class="num">Families</th><th class="num">Total</th></tr></thead>
    <?php foreach ($ddTypes as $k => [$label, $badge, $how]): ?>
      <tr><td><span class="badge <?= $badge ?>"><?= e($label) ?></span></td><td class="small muted"><?= e($how) ?></td><td class="num"><?= (int) ($by_type[$k][0] ?? 0) ?></td><td class="num"><b><?= e(money($by_type[$k][1] ?? 0)) ?></b></td></tr>
    <?php endforeach; ?>
    <tr class="dd-total"><td colspan="2"><b>Total to collect</b></td><td class="num"><b><?= count($rows) ?></b></td><td class="num"><b><?= e(money($total)) ?></b></td></tr>
  </table></div>
</section>
<?php if ($nc): ?>
<section class="card dd-breakdown">
  <h2>Not collected by Direct Debit</h2>
  <p class="small muted">What these families still owe on next term's invoices (the whole amount outstanding, not just a half term). This money has to come in another way. Click a row to see the families.</p>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Why</th><th class="num">Families</th><th class="num">Owed</th></tr></thead>
    <?php foreach ($ncCats as $k => $label): if (empty($nc[$k]) || $k === 'hot') { continue; } ?>
      <tr><td><a href="#nc-<?= e($k) ?>"><?= e($label) ?></a></td><td class="num"><?= count($nc[$k]) ?></td><td class="num"><b><?= e(money(array_sum(array_column($nc[$k], 'owed')))) ?></b></td></tr>
    <?php endforeach; ?>
    <tr class="dd-total"><td><b>Total not in the DD run</b></td><td class="num"><b><?= $leftOutCount ?></b></td><td class="num"><b><?= e(money($ncTotal)) ?></b></td></tr>
  </table></div>
</section>
<?php endif; ?>
<p class="small muted"><?= count($progs) ?> classes counted as next term (starting <?= e(fdate($termStart)) ?>).</p>

<?php if ($checks): ?>
<section class="card">
  <h2>Check these <span class="badge warn"><?= count($checks) ?></span></h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Family</th><th>DD ref</th><th class="num">Amount</th><th>Why</th></tr></thead>
    <?php foreach ($checks as $r): ?>
      <tr><td><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family']) ?></a></td><td><?= e($r['ref']) ?></td><td class="num"><?= e(money($r['amount'])) ?></td><td class="small"><?= e($r['note']) ?></td></tr>
    <?php endforeach; ?>
  </table></div>
</section>
<?php endif; ?>

<section class="card">
  <h2>In the file</h2>
  <p class="small muted">Click a group to see every payment line in it.</p>
  <?php if (!$rows): ?><p class="muted">Nobody to collect from: no unpaid invoices for next term's classes yet.</p><?php endif; ?>
  <?php foreach ($ddTypes as $k => [$label, $badge, $how]): $grp = array_values(array_filter($rows, fn($r) => $r['type'] === $k)); if (!$grp) { continue; } ?>
  <details class="dd-fold"<?= $k === 'annual' ? ' open' : '' ?>><summary><h3 class="dd-group"><span class="badge <?= $badge ?>"><?= e($label) ?></span> <span class="small muted"><?= count($grp) ?> famil<?= count($grp) === 1 ? 'y' : 'ies' ?> · <b><?= e(money(array_sum(array_column($grp, 'amount')))) ?></b> · <?= e($how) ?></span></h3></summary>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>DD ref</th><th>Family</th><th>Classes</th><th class="num">Invoices</th><th class="num">Owed</th><th class="num">Collect</th><th></th></tr></thead>
    <?php foreach ($grp as $r): ?>
      <tr><td class="nowrap"><?= e($r['ref']) ?></td><td><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family']) ?></a><?= $r['note'] !== '' ? '<div class="small muted">' . e($r['note']) . '</div>' : '' ?></td>
        <td class="small"><?= e($r['progs']) ?></td><td class="num"><?= (int) $r['invoices'] ?></td><td class="num"><?= e(money($r['owed'])) ?></td><td class="num"><b><?= e(money($r['amount'])) ?></b></td>
      <td><form method="post" action="/invoices/dd-export/skip" class="inline-form"><?= csrf_field() ?><?= dd_skip_hidden($termStart, $due, $half, $split, $test) ?><input type="hidden" name="family_id" value="<?= (int) $r['family_id'] ?>"><input name="reason" maxlength="200" size="14" placeholder="Why (optional)"> <button class="small">Leave out</button></form></td></tr>
    <?php endforeach; ?>
    <tr class="dd-total"><td colspan="5"><b><?= e($label) ?> total</b></td><td class="num"><b><?= e(money(array_sum(array_column($grp, 'amount')))) ?></b></td><td></td></tr>
  </table></div>
  </details>
  <?php endforeach; ?>
</section>

<?php $askedOut = array_values(array_filter($excluded, fn ($x) => !empty($x['skipped']))); ?>
<?php if ($askedOut): ?>
<section class="card" id="nc-skip">
  <h2>Left out of this run at their request <span class="badge warn"><?= count($askedOut) ?></span></h2>
  <p class="muted small">They keep their status (e.g. Live DD), and the next term’s run includes them again. Collect this term’s payment another way, or put them back in.</p>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Family</th><th>CS ref</th><th class="num">Owed</th><th>Why</th><th></th></tr></thead>
    <?php foreach ($askedOut as $r): ?>
      <tr><td><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family']) ?></a></td><td><?= e($r['cs']) ?></td><td class="num"><?= e(money($r['owed'])) ?></td><td class="small"><?= e($r['why']) ?></td>
        <td><form method="post" action="/invoices/dd-export/unskip" class="inline-form"><?= csrf_field() ?><?= dd_skip_hidden($termStart, $due, $half, $split, $test) ?><input type="hidden" name="family_id" value="<?= (int) $r['family_id'] ?>"><button class="small">Put back in</button></form></td></tr>
    <?php endforeach; ?>
  </table></div>
</section>
<?php endif; ?>
<?php $ncShow = array_diff_key($nc, ['skip' => 1]); if ($ncShow): ?>
<?php $hotIds = []; $exIds = array_values(array_unique(array_map(fn ($x) => (int) $x['family_id'], $excluded)));
if ($exIds) { $hotIds = array_flip(array_map('intval', array_column(Db::all('SELECT id FROM families WHERE hot_lead = 1 AND id IN (' . implode(',', $exIds) . ')'), 'id'))); } ?>
<section class="card">
<form method="post" action="/invoices/dd-export/bulk" class="dd-bulk"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e((string) ($_SERVER['REQUEST_URI'] ?? '/invoices/dd-export')) ?>">
  <div class="card-head"><h2>Left out of the file</h2>
    <div class="inline-form"><button name="action" value="sms" class="small">Text ticked families…</button> <button name="action" value="ddlinks" class="small primary">Send DD link to ticked…</button></div></div>
  <p class="small muted">Tick families to text them all at once (you see the message and who gets it before anything is sent). <span class="badge hot">Hot lead</span> = still tagged as a new prospect, so they may not have finished joining yet.</p>
  <?php foreach ($ncCats as $k => $label): if (empty($ncShow[$k])) { continue; } $grp = $ncShow[$k]; ?>
  <details class="dd-fold" id="nc-<?= e($k) ?>"><summary><h3 class="dd-group"><?= e($label) ?> <span class="small muted"><?= count($grp) ?> famil<?= count($grp) === 1 ? 'y' : 'ies' ?> · <b><?= e(money(array_sum(array_column($grp, 'owed')))) ?></b> owed<?php $wt = count(array_filter($grp, fn ($x) => !empty($x['tasks']))); ?><?= $wt ? ' · ' . $wt . ' with an open task' : '' ?><?php $hc = count(array_filter($grp, fn ($x) => isset($hotIds[(int) $x['family_id']]))); ?><?= $hc ? ' · ' . $hc . ' hot lead' . ($hc === 1 ? '' : 's') : '' ?></span></h3></summary>
  <div class="table-wrap"><table class="list">
    <thead><tr><th class="dd-tick"><input type="checkbox" data-check-all="input[name='ids[]']" title="Tick all in this group" aria-label="Tick all in this group"></th><th>Family</th><th>CS ref</th><th class="num">Owed</th><th>Why</th></tr></thead>
    <?php foreach ($grp as $r): ?>
      <tr><td class="dd-tick"><input type="checkbox" name="ids[]" value="<?= (int) $r['family_id'] ?>" aria-label="Tick <?= e($r['family']) ?>"></td><td><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family']) ?></a><?= isset($hotIds[(int) $r['family_id']]) ? ' <span class="badge hot">Hot lead</span>' : '' ?></td><td><?= e($r['cs']) ?></td><td class="num"><?= e(money($r['owed'])) ?></td><td class="small"><?= e($r['why']) ?><?php foreach ($r['tasks'] ?? [] as $t): ?><div class="dd-task"><a href="/families/<?= (int) $r['family_id'] ?>">Task: <?= e(mb_strimwidth((string) $t['title'], 0, 90, '…')) ?></a><?= $t['due_on'] ? ' <span class="muted">due ' . e(fdate($t['due_on'], 'j M')) . '</span>' : '' ?></div><?php endforeach; ?></td></tr>
    <?php endforeach; ?>
  </table></div>
  </details>
  <?php endforeach; ?>
</form>
</section>
<?php endif; ?>

<?php if ($no_invoice): ?>
<section class="card">
  <details><summary><b>In next term's classes but no invoice raised</b> (<?= count($no_invoice) ?>) <span class="small muted">: they won't be in the file until they're invoiced</span></summary>
  <p class="small"><?= implode(', ', array_map(fn($r) => '<a href="/families/' . (int) $r['family_id'] . '">' . e($r['family']) . '</a>', $no_invoice)) ?></p>
  </details>
</section>
<?php endif; ?>
