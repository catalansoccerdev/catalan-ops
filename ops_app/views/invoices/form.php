<?php
$isNew = $mode === 'new';
$err = fn(string $k) => isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
?>
<p class="crumbs"><?php if ($family): ?><a href="/families/<?= (int) $family['id'] ?>"><?= e($family['name']) ?></a><?php endif; ?>
  <?php if (!$isNew): ?> · <a href="/invoices/<?= (int) $inv['id'] ?>">Invoice #<?= (int) $inv['id'] ?></a><?php endif; ?></p>
<h1><?= $isNew ? 'New invoice' : 'Edit invoice #' . (int) $inv['id'] ?></h1>

<form method="post" action="<?= $isNew ? '/invoices' : '/invoices/' . (int) $inv['id'] ?>" class="card child-form">
  <?= csrf_field() ?>
  <?php if ($isNew): ?><input type="hidden" name="family_id" value="<?= (int) $family['id'] ?>"><?php endif; ?>

  <label>For
    <select id="enrolment_id" name="enrolment_id">
      <option value="" data-price="">Something else (describe below)</option>
      <?php foreach ($options as $o): ?>
        <option value="<?= (int) $o['id'] ?>" data-price="<?= $o['price'] !== null ? e(number_format((float) $o['price'], 2, '.', '')) : '' ?>" <?= (int) $inv['enrolment_id'] === (int) $o['id'] ? 'selected' : '' ?>>
          <?= e(trim($o['child'])) ?> — <?= e($o['programme']) ?><?= $o['price'] !== null ? ' · ' . money($o['price']) : '' ?>
        </option>
      <?php endforeach; ?>
    </select>
    <?= $err('enrolment_id') ?>
    <?php if (!$options): ?><span class="hint">No children in this family are enrolled in a live or upcoming class. Describe what the invoice is for instead.</span><?php endif; ?>
  </label>
  <label id="description-field">Description
    <input id="description" name="description" value="<?= e($inv['description']) ?>" maxlength="255" placeholder="e.g. Summer camp week 2, kit, 1-to-1 session">
    <?= $err('description') ?>
  </label>

  <div class="row">
    <label>Amount (£) *<input id="total" name="total" value="<?= e($inv['total']) ?>" inputmode="decimal" required placeholder="0.00"><?= $err('total') ?></label>
    <label>Issued on<input id="issued_on" type="date" name="issued_on" value="<?= e($inv['issued_on']) ?>"><?= $err('issued_on') ?></label>
    <label>Paying by
      <select id="method" name="method"><option value="">Not set</option>
        <?php foreach (PAY_METHODS as $k => $l): ?><option value="<?= $k ?>" <?= $inv['method'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      <?php if ($isNew && $family && $family['dd_status'] === 'DD'): ?><span class="hint">This family has a live Direct Debit.</span><?php endif; ?>
    </label>
  </div>

  <?php if ($isNew): ?>
    <label>Already paid now (£)<input id="paid_now" name="paid_now" value="<?= e($inv['paid_now']) ?>" inputmode="decimal" placeholder="Leave blank if nothing paid yet">
      <span class="hint">For example a card payment taken at the same time. You can record more payments later.</span><?= $err('paid_now') ?></label>
  <?php else: ?>
    <p class="hint">Paid so far: <b><?= money($paid) ?></b>. To change what's been paid, record or remove a payment on the invoice page.</p>
  <?php endif; ?>

  <label>Notes<textarea id="notes" name="notes" rows="2" maxlength="5000"><?= e($inv['notes']) ?></textarea></label>

  <div class="row actions">
    <button class="primary"><?= $isNew ? 'Raise invoice' : 'Save changes' ?></button>
    <a class="btn" href="<?= $isNew ? '/families/' . (int) $family['id'] : '/invoices/' . (int) $inv['id'] ?>">Cancel</a>
  </div>
</form>
