<?php
/* Smart Debit run review (21 Dec 2026). Controller: controllers/sdrecon.php */
$b = $batch;
$toSort = array_values(array_filter($lines, fn ($l) => in_array($l['outcome'], ['unmatched', 'not_ticked', 'over'], true) && (float) $l['left_amount'] > 0.004 && !$l['resolved_at']));
$sorted = array_values(array_filter($lines, fn ($l) => $l['resolved_at'] || ((float) $l['recorded_amount'] > 0.004 && $l['resolved_family_id'])));
$by = [];
foreach ($lines as $l) {
    $by[$l['outcome']] = ($by[$l['outcome']] ?? 0) + 1;
}
$paidLines = array_filter($lines, fn ($l) => (int) $l['paid'] === 1);
$o = $owing;
$name = fn ($l) => trim(($l['first_name'] ?? '') . ' ' . ($l['last_name'] ?? ''));
?>
<p class="crumbs"><a href="/invoices">Invoices</a> · <a href="/invoices/smart-debit">Smart Debit import</a></p>
<div class="card-head"><h1>Smart Debit run · <?= e(fdate($due, 'D j M Y')) ?></h1>
  <div class="inline-form">
    <?php if (count($runs) > 1): ?>
      <form method="get" action="/invoices/smart-debit/run" class="inline-form">
        <select aria-label="Another run" name="r">
          <?php foreach ($runs as $r): ?><option value="<?= (int) $r['id'] ?>"<?= (int) $r['id'] === (int) $b['id'] ? ' selected' : '' ?>><?= e((string) $r['note']) ?></option><?php endforeach; ?>
        </select> <button class="small">Show</button>
      </form>
    <?php endif; ?>
    <a class="btn small" href="/invoices/batches/<?= (int) $b['id'] ?>">Payments recorded (and Undo)</a>
  </div>
</div>
<p class="small muted">Imported <?= e(date('j M Y H:i', strtotime($b['created_at']))) ?><?= $b['user_name'] ? ' by ' . e($b['user_name']) : '' ?>.
  <?php if ($b['rows_n'] !== null): ?>The file had <?= (int) $b['rows_n'] ?> lines: <?= (int) $b['paid_n'] ?> collected (<?= money($b['paid_total']) ?>), <?= (int) $b['unpaid_n'] ?> unpaid (<?= money($b['unpaid_total']) ?>).<?php endif; ?>
  Each collection is recorded for exactly what was taken, oldest owing invoice first, so a £95 or £65 instalment leaves a £185 invoice part paid with the rest still to come.</p>
<?php if ($undone): ?><p class="flash bad">This run was undone, so its payments are no longer on the invoices.</p><?php endif; ?>

<div class="stats">
  <div class="stat"><b><?= money($b['total']) ?></b><span>Recorded on <?= (int) $b['invoice_count'] ?> invoices</span></div>
  <?php if ($lines): ?>
  <div class="stat"><b><?= (int) ($by['already'] ?? 0) ?></b><span>Already recorded before</span></div>
  <div class="stat"><b><?= count($toSort) ?></b><span>To sort (<?= money(array_sum(array_map(fn ($l) => (float) $l['left_amount'], $toSort))) ?>)</span></div>
  <div class="stat"><b><?= (int) (($by['failed'] ?? 0) + ($by['failed_nothing_owed'] ?? 0)) ?></b><span>Failed (unpaid)</span></div>
  <?php endif; ?>
  <div class="stat"><b><?= count($o['rows']) ?></b><span>Families still owing (<?= money($o['total']) ?>)</span></div>
</div>

<section class="card" id="to-sort">
  <h2>To sort: money that isn't on an invoice yet</h2>
  <?php if (!$lines): ?>
    <p class="small muted">Lines are kept from imports made after 21 Dec 2026. For this run, see "Payments recorded"; the still-owing list below works for any run.</p>
  <?php elseif (!$toSort): ?>
    <p class="good-text">Nothing to sort: every collection is on an invoice.</p>
  <?php else: ?>
    <p class="small muted">Collected by Smart Debit but not put on anyone's invoice: no family found, the CS number's family didn't fit the payer's name, or more than the family owes. Put it on the right family by CS number, or mark it sorted with a note (e.g. refunded).</p>
    <div class="table-wrap"><table class="list">
      <thead><tr><th>DD ref</th><th>Payer</th><th>Why</th><th class="num">Amount</th><th>Put it on a family</th><th>Or</th></tr></thead>
      <tbody>
      <?php foreach ($toSort as $l): ?>
        <tr>
          <td><?= e($l['ref']) ?></td>
          <td><?= e($name($l)) ?><?= $l['family_id'] ? '<br><a class="small" href="/families/' . (int) $l['family_id'] . '">' . e((string) $l['family']) . '</a>' : '' ?></td>
          <td class="small"><?= e(SD_OUTCOMES[$l['outcome']] ?? $l['outcome']) ?><?= (float) $l['recorded_amount'] > 0.004 ? '<br>' . money($l['recorded_amount']) . ' already put on invoices' : '' ?></td>
          <td class="num"><b><?= money($l['left_amount']) ?></b><?= abs((float) $l['left_amount'] - (float) $l['amount']) > 0.004 ? '<br><span class="small muted">of ' . money($l['amount']) . '</span>' : '' ?></td>
          <td><form method="post" action="/invoices/smart-debit/line/<?= (int) $l['id'] ?>/assign" class="inline-form"><?= csrf_field() ?>
            <input name="cs" size="9" placeholder="CS number" aria-label="CS number" value="<?= $l['outcome'] === 'over' ? '' : ($l['legacy_id'] ? 'CS' . (int) $l['legacy_id'] : '') ?>" required>
            <button class="small">Put it on</button></form></td>
          <td><details class="confirm"><summary class="small">Mark sorted</summary>
            <form method="post" action="/invoices/smart-debit/line/<?= (int) $l['id'] ?>/sorted" class="inline-form"><?= csrf_field() ?>
              <input name="note" maxlength="500" placeholder="How? e.g. refunded" aria-label="How it was sorted" required><button class="small">Save</button></form></details></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
  <?php if ($sorted): ?>
    <details class="add"><summary>Sorted from this list (<?= count($sorted) ?>)</summary>
      <ul class="small"><?php foreach ($sorted as $l): ?>
        <li><?= e($l['ref']) ?> · <?= money($l['amount']) ?> · <?= e((string) ($l['resolved_note'] ?? '')) ?><?= $l['resolved_name'] ? ' (' . e($l['resolved_name']) . ', ' . e(date('j M H:i', strtotime($l['resolved_at']))) . ')' : '' ?></li>
      <?php endforeach; ?></ul></details>
  <?php endif; ?>
</section>

<section class="card" id="owing">
  <div class="card-head"><h2>Still owing after this run</h2>
    <?php if ($o['rows']): ?><a class="btn small" href="/invoices/smart-debit/run/<?= (int) $b['id'] ?>/owing.csv">Download CSV</a><?php endif; ?></div>
  <?php $spreadDone = (string) Db::value("SELECT created_at FROM audit_log WHERE action = 'smartdebit_respread' AND entity_id = ? ORDER BY id DESC LIMIT 1", [(int) $b['id']]);
    $multi = !$spreadDone && function_exists('sd_respread_candidates') && !$b['undone_at'] ? sd_respread_candidates((int) $b['id']) : 0;
    if ($spreadDone): ?><p class="small muted">Spread by instalment on <?= e(fdate(substr($spreadDone, 0, 10), 'j M')) ?>: each child's invoice has the instalment due on it.</p><?php endif;
    if ($multi): ?>
    <form method="post" action="/invoices/smart-debit/run/<?= (int) $b['id'] ?>/respread" class="inline-form" style="margin:0 0 10px"><?= csrf_field() ?>
      <span class="small"><?= (int) $multi ?> families had one collection put on more than one invoice.</span>
      <button class="btn small" type="submit">Spread by instalment</button>
      <span class="small muted">Gives each child's invoice the instalment due on it (£95 + £95, not £185 + £5). Family totals don't change; Undo still covers the run.</span>
    </form>
  <?php endif; ?>
  <p class="small muted">Families we expect a Direct Debit from (Live DD, or in this run's file) whose class invoices don't cover what was due by <?= e(fdate($due, 'j M')) ?>
    (Split: £95 then the rest; Pay in 3: £65 then the rest in two; Full term: all of it). Recurring card payers (<?= (int) $o['skipped']['monthly'] ?>) and cash payers (<?= (int) $o['skipped']['cash'] ?>)
    are left out, and so are invoices set to be paid by card or cash<?= $o['close'] ? ', and ' . (int) $o['close'] . ' collected within £' . number_format(SD_OWING_SHORT_MIN, 0) . ' of the plan (discounts)' : '' ?>. <?= (int) $o['checked'] ?> families checked.</p>
  <?php if (!$o['rows']): ?>
    <p class="good-text">Everyone on Direct Debit has paid what was due by this run.</p>
  <?php else: ?>
    <p class="small"><?php foreach (SD_OWING_WHY as $k => $lab): ?><span class="pill"><?= e($lab) ?>: <?= (int) $o['counts'][$k] ?></span> <?php endforeach; ?></p>
    <div class="table-wrap"><table class="list">
      <thead><tr><th>Family</th><th>Why</th><th>Plan</th><th>Child · class</th><th class="num">Due by the run</th><th class="num">Paid</th><th class="num">Still owing</th><th>Contact</th></tr></thead>
      <tbody>
      <?php $last = null; foreach ($o['rows'] as $r): ?>
        <?php if ($r['why'] !== $last): $last = $r['why']; ?><tr><th colspan="8"><?= e(SD_OWING_WHY[$r['why']]) ?></th></tr><?php endif; ?>
        <tr>
          <td><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family']) ?></a><br><span class="small muted"><?= e($r['cs']) ?><?= $r['dd_status'] !== '' ? ' · DD ' . e($r['dd_status']) : '' ?></span></td>
          <td class="small"><?= e(SD_OWING_WHY[$r['why']]) ?><?= $r['why'] === 'short' ? '<br>' . money($r['collected']) . ' collected' : '' ?><?= $r['why'] === 'pending' ? '<br><a href="#to-sort">Put it on them above</a>' : '' ?><?= $r['chasing'] ? '<br><span class="warn-text">On the failed DD board</span>' : '' ?></td>
          <td class="small"><?= e($r['plan']) ?></td>
          <td class="small"><?php foreach ($r['kids'] as $k): ?><div><?= e($k['child'] ?: '—') ?> · <?= e($k['class']) ?> <a href="/invoices/<?= (int) $k['invoice_id'] ?>">(<?= money($k['total']) ?> invoice)</a></div><?php endforeach; ?></td>
          <td class="num"><?= money($r['due_by']) ?></td>
          <td class="num"><?= money(array_sum(array_column($r['kids'], 'paid'))) ?></td>
          <td class="num"><b class="bad-text"><?= money($r['owing']) ?></b></td>
          <td class="small"><?= e($r['phone']) ?><?= $r['email'] !== '' ? '<br>' . e($r['email']) : '' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot><tr><th colspan="6">Total still owing</th><th class="num"><?= money($o['total']) ?></th><th></th></tr></tfoot>
    </table></div>
  <?php endif; ?>
</section>

<?php if ($paidLines): ?>
<section class="card">
  <details class="add"><summary>Every collected line (<?= count($paidLines) ?>): what it paid</summary>
    <div class="table-wrap"><table class="list small">
      <thead><tr><th>DD ref</th><th>Family</th><th class="num">Collected</th><th>What happened</th><th>Invoices now</th></tr></thead>
      <tbody>
      <?php foreach ($paidLines as $l): ?>
        <tr><td><?= e($l['ref']) ?></td>
          <td><?= $l['family_id'] ? '<a href="/families/' . (int) $l['family_id'] . '">' . e((string) $l['family']) . '</a>' : e($name($l)) ?></td>
          <td class="num"><?= money($l['amount']) ?></td>
          <td><?= e(SD_OUTCOMES[$l['outcome']] ?? $l['outcome']) ?><?= $l['resolved_note'] ? ' · ' . e($l['resolved_note']) : '' ?></td>
          <td><?php foreach (json_decode((string) $l['invoices'], true) ?: [] as $x): $i = $invoices[(int) $x['id']] ?? null; if (!$i) { continue; } $left = round((float) $i['total'] - (float) $i['paid_amount'], 2); ?>
            <div><a href="/invoices/<?= (int) $i['id'] ?>"><?= e((string) $i['what']) ?></a>: <?= money($x['amount']) ?> of <?= money($i['total']) ?>
              → <?= $left > 0.004 ? '<span class="warn-text">part paid, ' . money($left) . ' to come</span>' : '<span class="good-text">paid</span>' ?></div>
          <?php endforeach; ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </details>
</section>
<?php endif; ?>
