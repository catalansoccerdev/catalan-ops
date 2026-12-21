<?php
$void = $inv['status'] === 'void';
$owed = $void ? 0.0 : round((float) $inv['total'] - (float) $inv['paid_amount'], 2);
$what = $inv['programme'] ?: ($inv['description'] ?: ($inv['notes'] ?: 'Invoice'));
$labels = ['invoice_created' => 'Raised', 'invoice_updated' => 'Edited', 'payment_recorded' => 'Payment recorded',
           'payment_removed' => 'Payment removed', 'invoice_voided' => 'Voided', 'dd_failed' => 'Direct Debit failed', 'dd_failure_resolved' => 'Failed Direct Debit sorted', 'invoice_restored' => 'Restored', 'invoice_pdf' => 'PDF downloaded'];
?>
<p class="crumbs"><a href="/invoices">Invoices</a><?php if ($inv['family_id']): ?> · <a href="/families/<?= (int) $inv['family_id'] ?>"><?= e($inv['family']) ?></a><?php endif; ?></p>
<div class="card-head">
  <h1>Invoice #<?= (int) $inv['id'] ?> <?= status_badge($inv['status']) ?></h1>
  <div class="row">
    <a class="btn primary" href="/invoices/<?= (int) $inv['id'] ?>/pdf"><?= $inv['status'] === 'paid' ? 'Download receipt (PDF)' : 'Download invoice (PDF)' ?></a>
    <a class="btn" href="/invoices/<?= (int) $inv['id'] ?>/pdf?view=1" target="_blank" rel="noopener">Preview</a>
    <?php $pmFam = $inv['family_id'] ? Db::one('SELECT id, email, email2 FROM families WHERE id = ?', [$inv['family_id']]) : null; $pmTo = ($pmFam && function_exists('proof_to')) ? proof_to($pmFam) : ''; ?>
    <?php if ($pmTo !== '' && $inv['status'] !== 'void'): ?><form method="post" action="/invoices/<?= (int) $inv['id'] ?>/email" class="inline-form" data-confirm="Email this <?= $inv['status'] === 'paid' ? 'receipt' : 'invoice' ?> (PDF) to <?= e($pmTo) ?>?"><?= csrf_field() ?><button class="btn">&#9993; Email to parent</button></form><?php endif; ?>
    <?php if (!$void): ?><a class="btn" href="/invoices/<?= (int) $inv['id'] ?>/edit">Edit</a><?php endif; ?>
  </div>
</div>

<?php foreach ($ddFailures as $d): if ($d['resolved_at']) continue; ?>
  <div class="flash bad dd-fail-banner">
    <b>Direct Debit failed on <?= fdate($d['failed_on']) ?></b><?= $d['reason'] ? ' — ' . e($d['reason']) : '' ?>. Owed <?= money($d['owed']) ?> at the time.<?= $d['note'] ? ' ' . e($d['note']) : '' ?>
    <?php if ($d['task_id']): ?><a href="/tasks?board=<?= e(urlencode(DD_TASK_BOARD)) ?>">Chase task</a><?php endif; ?>
    <div class="small">Recording a payment here closes it automatically. Otherwise:</div>
    <form method="post" action="/dd-failures/<?= (int) $d['id'] ?>/resolve" class="inline-form">
      <?= csrf_field() ?><input type="hidden" name="back" value="invoice">
      <select name="resolution" required aria-label="How it was sorted"><option value="">Sorted how?</option><?php foreach (DD_RESOLUTIONS as $r): ?><option><?= e($r) ?></option><?php endforeach; ?></select>
      <input name="resolution_note" maxlength="200" placeholder="Note" aria-label="Note">
      <button class="small">Mark sorted</button>
    </form>
  </div>
<?php endforeach; ?>
<div class="grid2">
  <section class="card">
    <h2><?= e($what) ?></h2>
    <dl class="facts">
      <?php if ($inv['child_id']): ?><dt>Child</dt><dd><a href="/children/<?= (int) $inv['child_id'] ?>"><?= e(trim($inv['child'])) ?></a></dd><?php endif; ?>
      <?php if ($inv['programme_id']): ?><dt>Class</dt><dd><a href="/classes/<?= (int) $inv['programme_id'] ?>"><?= e($inv['programme']) ?></a></dd><?php endif; ?>
      <?php if ($inv['description'] && $inv['programme']): ?><dt>Description</dt><dd><?= e($inv['description']) ?></dd><?php endif; ?>
      <dt>Issued</dt><dd><?= fdate($inv['issued_on']) ?: '—' ?></dd>
      <dt>Paying by</dt><dd><?= e(method_label($inv['method']) ?: '—') ?><?php if ($inv['method'] === 'DIRECT_DEBIT'): ?> <span class="muted">(family DD: <?= e($inv['dd_status'] === 'DD' ? 'live' : ($inv['dd_status'] === 'CXL' ? 'cancelled' : 'none')) ?>)</span><?php endif; ?></dd>
      <?php if ($inv['phone']): ?><dt>Phone</dt><dd><a href="tel:<?= e($inv['phone']) ?>"><?= e($inv['phone']) ?></a></dd><?php endif; ?>
      <?php if ($inv['notes'] && $inv['notes'] !== $what): ?><dt>Notes</dt><dd><?= nl2br(e($inv['notes'])) ?></dd><?php endif; ?>
    </dl>
  </section>
  <section class="card">
    <h2>Balance</h2>
    <div class="money-sum">
      <div><span>Total</span><b><?= money($inv['total']) ?></b></div>
      <div><span>Paid</span><b><?= money($inv['paid_amount']) ?></b></div>
      <div class="<?= $owed > 0.005 ? 'owed' : 'clear' ?>"><span><?= $void ? 'Void' : 'Owed' ?></span><b><?= money(max(0, $owed)) ?></b></div>
    </div>
    <?php $famCredit = $inv['family_id'] ? credit_balance((int) $inv['family_id']) : 0.0; ?>
<?php if (!$void && $owed > 0.005 && $famCredit > 0.004): $use = min($famCredit, $owed); ?>
<form method="post" action="/invoices/<?= (int) $inv['id'] ?>/apply-credit" class="credit-box" data-confirm="Use <?= e(money($use)) ?> of the family's credit on this invoice?">
  <?= csrf_field() ?>
  <span>This family has <b><?= money($famCredit) ?></b> credit.</span>
  <input name="amount" class="short" inputmode="decimal" value="<?= e(number_format($use, 2, '.', '')) ?>" aria-label="Credit to use">
  <button class="primary small">Apply credit</button>
</form>
<?php endif; ?>
<?php if ($void): ?>
      <p class="muted">This invoice is void, so it isn't counted as owed anywhere.</p>
      <form method="post" action="/invoices/<?= (int) $inv['id'] ?>/restore"><?= csrf_field() ?><button>Restore invoice</button></form>
    <?php elseif ($owed > 0.005): ?>
      <form method="post" action="/invoices/<?= (int) $inv['id'] ?>/payments" class="stack pay-form">
        <?= csrf_field() ?>
        <div class="row">
          <label>Amount received (£)<input id="amount" name="amount" inputmode="decimal" value="<?= e(number_format($owed, 2, '.', '')) ?>" required></label>
          <label>Date<input id="paid_on" type="date" name="paid_on" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></label>
          <label>Method<select id="pay_method" name="method"><?php foreach (PAY_METHODS as $k => $l): ?><option value="<?= $k ?>" <?= ($inv['method'] ?: 'CARD') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        </div>
        <input id="pay_note" name="note" maxlength="255" placeholder="Note (optional), e.g. 2nd instalment">
        <div class="row actions">
          <button class="primary">Record payment</button>
          <button name="full" value="1" title="Record a payment for the full <?= e(money($owed)) ?> owed, dated today">Mark paid in full</button>
        </div>
      </form>
      <?php $openFail = array_values(array_filter($ddFailures, fn($d) => !$d['resolved_at'])); ?>
      <?php if (!$openFail): ?>
      <details class="fail-panel gap-top">
        <summary>Direct Debit failed?</summary>
        <form method="post" action="/invoices/<?= (int) $inv['id'] ?>/dd-failed" class="stack">
          <?= csrf_field() ?>
          <?php require __DIR__ . '/_dd_fail_fields.php'; ?>
          <button class="danger">Record failed Direct Debit</button>
        </form>
      </details>
      <?php endif; ?>
    <?php else: ?>
      <p class="good-note">Paid in full<?= $inv['paid_on'] ? ' on ' . fdate($inv['paid_on']) : '' ?>.</p>
    <?php endif; ?>
  </section>
</div>

<section class="card">
  <h2>Payments</h2>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Date</th><th class="num">Amount</th><th>Method</th><th>Note</th><th>Recorded by</th><th></th></tr></thead>
    <?php foreach ($payments as $p): ?>
      <tr><td class="nowrap"><?= fdate($p['paid_on']) ?></td><td class="num"><?= money($p['amount']) ?></td><td><?= e(method_label($p['method'])) ?></td>
        <td><?= e($p['note']) ?></td><td><?= e($p['author'] ?? '') ?></td>
        <td class="num">
          <details class="confirm"><summary>Remove</summary>
            <form method="post" action="/invoices/<?= (int) $inv['id'] ?>/payments/<?= (int) $p['id'] ?>/remove"><?= csrf_field() ?>
              <span>Remove this <?= money($p['amount']) ?> payment?</span> <button class="danger small">Yes, remove</button></form>
          </details>
        </td></tr>
    <?php endforeach; ?>
    <?php $sixbSum = 0.0; foreach ($sixb as $s): $sixbSum += (float) $s['amount']; ?>
<tr class="muted"><td class="nowrap"><?= $s['paid_on'] ? fdate($s['paid_on']) : '—' ?></td><td class="num"><?= money($s['amount']) ?></td><td><?= e(method_label($s['method'])) ?></td><td colspan="3">Recorded in 6B</td></tr>
<?php endforeach; $rest6b = round($before - $sixbSum, 2); ?>
<?php if ($rest6b > 0.005): ?>
<tr class="muted"><td class="nowrap"><?= fdate($inv['paid_on']) ?></td><td class="num"><?= money($rest6b) ?></td><td><?= e(method_label($inv['method'])) ?></td><td colspan="3">Paid before this invoice came over from 6B</td></tr>
<?php endif; ?>
    <?php if (!$payments && $before <= 0.005): ?><tr><td colspan="6" class="muted">No payments yet.</td></tr><?php endif; ?>
  </table>
  </div>
</section>

<div class="grid2">
  <section class="card">
    <h2>History</h2>
    <?php if (!$history): ?><p class="muted"><?= $inv['legacy_key'] ? 'Imported from 6B. No changes made in Ops yet.' : 'No changes yet.' ?></p><?php endif; ?>
    <?php foreach ($history as $h): $det = json_decode((string) $h['details'], true) ?: []; ?>
      <div class="note"><div class="meta"><?= e($labels[$h['action']] ?? $h['action']) ?> · <?= e($h['who'] ?? '') ?> · <?= fdate($h['created_at'], 'j M Y H:i') ?></div>
        <?php if (isset($det['amount'])): ?><?= money($det['amount']) ?><?php endif; ?>
        <?php if ($h['action'] === 'invoice_updated'): ?><?= e(implode(', ', array_map(fn($k) => str_replace('_', ' ', $k), array_keys($det)))) ?> changed<?php endif; ?>
        <?php if (!empty($det['reason'])): ?><?= e($det['reason']) ?><?php endif; ?></div>
    <?php endforeach; ?>
  </section>
  <?php if (!$void): ?>
  <section class="card">
    <h2>Void this invoice</h2>
    <p class="muted">Use this if the invoice was raised by mistake or the place was cancelled. It stays on record but stops counting as owed. You can restore it later.</p>
    <details class="confirm"><summary class="btn">Void invoice…</summary>
      <form method="post" action="/invoices/<?= (int) $inv['id'] ?>/void" class="stack"><?= csrf_field() ?>
        <input name="reason" maxlength="255" placeholder="Reason, e.g. place cancelled" required>
        <button class="danger">Void invoice</button></form>
    </details>
  </section>
  <?php endif; ?>
</div>
