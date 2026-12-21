<?php
$isDD = $f['method'] === 'DIRECT_DEBIT';
$owedTotal = array_sum(array_map(fn($r) => (float) $r['total'] - (float) $r['paid_amount'], $rows));
?>
<p class="crumbs"><a href="/invoices">Invoices</a></p>
<div class="card-head"><h1>Bulk payments</h1><a class="btn primary" href="/invoices/smart-debit">Import from Smart Debit</a></div>
<p class="hint">For Direct Debit day: find the invoices, untick any that failed, choose how much to record on each, and record them all at once. Each run is saved so you can check it or undo it.</p>

<form method="get" class="filters">
  <select name="method" aria-label="Paying by">
    <?php foreach (PAY_METHODS as $k => $v): ?><option value="<?= $k ?>" <?= $f['method'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    <option value="any" <?= $f['method'] === 'any' ? 'selected' : '' ?>>Any method</option>
  </select>
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Class or family, e.g. Sep-Dec 2026">
  <label class="inline">Raised from <input type="date" name="from" value="<?= e($f['from']) ?>"></label>
  <label class="inline">to <input type="date" name="to" value="<?= e($f['to']) ?>"></label>
  <button>Find</button>
</form>

<?php if (!$rows): ?>
  <section class="card"><p class="muted">No unpaid or part-paid invoices match.</p></section>
<?php else: ?>
<form method="post" action="/invoices/bulk-pay" class="card bulk" id="bulk-form">
  <?= csrf_field() ?>
  <?php foreach (['method' => $f['method'], 'q' => $f['q'], 'from' => $f['from'], 'to' => $f['to']] as $k => $v): ?><input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>"><?php endforeach; ?>

  <h2>What to record</h2>
  <div class="row">
    <label>Each invoice gets
      <select name="rule" id="bp-rule">
        <?php foreach (BULK_RULES as $k => $v): ?><option value="<?= $k ?>" <?= $k === ($isDD ? 'fixed' : 'full') ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select></label>
    <label id="bp-inst-wrap" <?= $isDD ? 'hidden' : '' ?>>Instalments in the term<input type="number" name="instalments" id="bp-inst" value="3" min="1" max="12">
      <span class="hint">Each payment is the invoice total ÷ this, so a £180 invoice in 3 instalments gets £60. The last one clears whatever is left.</span></label>
    <label id="bp-fixed-wrap" <?= $isDD ? '' : 'hidden' ?>>Amount on each (£)<input name="fixed" id="bp-fixed" inputmode="decimal" placeholder="95.00" value="<?= $isDD ? '95.00' : '' ?>"></label>
  </div>
  <div class="row">
    <label>Paid on<input type="date" name="paid_on" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></label>
    <label>Paid by
      <select name="pay_method"><?php foreach (PAY_METHODS as $k => $v): ?><option value="<?= $k ?>" <?= $k === ($isDD || $f['method'] === 'any' ? 'DIRECT_DEBIT' : $f['method']) ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
    <label>Note (optional)<input name="note" maxlength="255" placeholder="e.g. DD run 30 Sep"></label>
  </div>

  <div class="stats gap-top">
    <div class="stat"><b id="bp-count">0</b><span>invoices ticked of <?= count($rows) ?><?= count($rows) >= 3000 ? ' (first 3,000 — narrow the search)' : '' ?></span></div>
    <div class="stat"><b id="bp-total">£0.00</b><span>will be recorded</span></div>
    <div class="stat quiet"><b><?= money($owedTotal) ?></b><span>owed on all of these</span></div>
  </div>
  <?php if ($isDD): ?><p class="hint">Families whose Direct Debit isn't live in Ops, and invoices already flagged as failed, start unticked. Families left out of the DD run at their request start unticked too. Untick anyone whose payment failed — or tick just the failed ones and use <b>Record failed Direct Debits</b> below.</p><?php endif; ?>

  <div class="table-wrap">
  <table class="list">
    <thead><tr><th><input type="checkbox" id="bp-all" aria-label="Tick all"></th><th>Family</th><th>For</th><th>Raised</th><th class="num">Total</th><th class="num">Owed</th><th class="num">Recording</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $owed = (float) $r['total'] - (float) $r['paid_amount']; $fail = $failed[(int) $r['id']] ?? null; $skip = ($ddSkipped ?? [])[(int) $r['id']] ?? null; $tick = (!$isDD || $r['dd_status'] === 'DD') && !$fail && !$skip; ?>
      <tr data-total="<?= e($r['total']) ?>" data-owed="<?= e(number_format($owed, 2, '.', '')) ?>">
        <td><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>" <?= $tick ? 'checked' : '' ?> aria-label="Invoice <?= (int) $r['id'] ?>"></td>
        <td><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family'] ?: '—') ?></a>
          <?php if ($fail): ?> <span class="badge bad" title="<?= e($fail['reason'] ?? '') ?>">DD failed <?= e(fdate($fail['failed_on'], 'j M')) ?></span><?php endif; ?>
          <?php if ($isDD && $r['dd_status'] !== 'DD'): ?> <span class="badge bad"><?= $r['dd_status'] === 'CXL' ? 'DD cancelled' : 'No DD' ?></span><?php endif; ?><?php if ($skip): ?> <span class="badge warn" title="<?= e($skip) ?>">Left out of the DD run</span><?php endif; ?></td>
        <td class="small"><a href="/invoices/<?= (int) $r['id'] ?>">#<?= (int) $r['id'] ?></a> <?= e(mb_strimwidth((string) $r['what'], 0, 60, '…')) ?></td>
        <td class="small"><?= fdate($r['issued_on'], 'j M y') ?></td>
        <td class="num"><?= money($r['total']) ?></td>
        <td class="num"><?= money($owed) ?></td>
        <td class="num bp-amt">—</td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <div class="row actions gap-top">
    <button class="primary" id="bp-go">Record payments</button>
    <span class="hint">Never records more than is owed on an invoice.</span>
  </div>

  <details class="fail-panel gap-top">
    <summary>Record failed Direct Debits for the ticked invoices instead</summary>
    <p class="hint">Flags each ticked invoice as failed, adds a note to the family and creates one chase task per family on the "<?= e(DD_TASK_BOARD) ?>" board. Nothing is paid.</p>
    <?php require __DIR__ . '/_dd_fail_fields.php'; ?>
    <button class="danger" formaction="/invoices/bulk-failed" id="bp-fail">Record as failed</button>
  </details>
</form>
<?php endif; ?>

<?php if ($batches): ?>
<section class="card">
  <h2>Recent bulk payments</h2>
  <table class="list">
    <thead><tr><th>#</th><th>Paid on</th><th>What</th><th class="num">Invoices</th><th class="num">Total</th><th>By</th><th></th></tr></thead>
    <tbody><?php foreach ($batches as $b): ?>
      <tr class="<?= $b['undone_at'] ? 'faded' : '' ?>">
        <td><a href="/invoices/batches/<?= (int) $b['id'] ?>">#<?= (int) $b['id'] ?></a></td>
        <td><?= fdate($b['paid_on']) ?></td>
        <td class="small"><?= e(method_label($b['method'])) ?> · <?= e($b['rule']) ?><?= $b['note'] ? ' · ' . e($b['note']) : '' ?></td>
        <td class="num"><?= (int) $b['invoice_count'] ?></td>
        <td class="num"><?= money($b['total']) ?></td>
        <td class="small"><?= e($b['user_name'] ?? '') ?></td>
        <td><?= $b['undone_at'] ? '<span class="badge neutral">undone</span>' : '' ?></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table>
</section>
<?php endif; ?>
