<?php
/** Add a child to a family, or edit an existing child. */
$isNew = $mode === 'new';
$err = fn(string $k) => isset($errors[$k]) && is_string($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
$action = $isNew ? '/families/' . (int) $family['id'] . '/children' : '/children/' . (int) $child['id'];
$back = $isNew ? '/families/' . (int) $family['id'] : '/children/' . (int) $child['id'];
?>
<p class="crumbs"><?php if ($family): ?><a href="/families/<?= (int) $family['id'] ?>"><?= e($family['name']) ?></a><?php endif; ?></p>
<h1><?= $isNew ? 'Add a child' : 'Edit ' . e(trim($child['first_name'] . ' ' . $child['last_name'])) ?></h1>

<?php if (!empty($errors['duplicate'])): ?>
  <div class="flash bad">This family already has a <?= e($child['first_name']) ?> with that date of birth.
    <a href="/children/<?= (int) $errors['duplicate'] ?>">Open the existing child</a>, or tick “Add anyway” below if this really is a different child.</div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" class="card child-form">
  <?= csrf_field() ?>
  <?php if ($isNew && $siblings): ?>
    <p class="muted">Already in this family: <?= e(implode(', ', array_map(fn($s) => trim($s['first_name'] . ' ' . $s['last_name']) . ($s['date_of_birth'] ? ' (' . fdate($s['date_of_birth']) . ')' : ''), $siblings))) ?></p>
  <?php endif; ?>

  <h2>Child</h2>
  <div class="row">
    <label>First name *<input id="first_name" name="first_name" value="<?= e($child['first_name']) ?>" required maxlength="120" autocomplete="off"><?= $err('first_name') ?></label>
    <label>Last name<input id="last_name" name="last_name" value="<?= e($child['last_name']) ?>" maxlength="120" autocomplete="off"></label>
  </div>
  <div class="row">
    <label>Date of birth<input id="date_of_birth" type="date" name="date_of_birth" value="<?= e($child['date_of_birth']) ?>" max="<?= date('Y-m-d') ?>"><span class="hint" id="age"></span><?= $err('date_of_birth') ?></label>
    <label>Status
      <select id="status" name="status"><?php foreach (CHILD_STATUSES as $s): ?><option <?= $child['status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
    </label>
  </div>
  <div class="row">
    <label>Ability
      <select id="ability" name="ability"><option value="">Not set</option>
        <?php foreach (CHILD_ABILITIES as $a): ?><option <?= $child['ability'] === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?>
        <?php if ($child['ability'] && !in_array($child['ability'], CHILD_ABILITIES, true)): ?><option selected><?= e($child['ability']) ?></option><?php endif; ?>
      </select>
    </label>
    <label>Kit<input id="kit" name="kit" value="<?= e($child['kit']) ?>" list="kit-options" maxlength="120" placeholder="e.g. Black, None">
      <datalist id="kit-options"><option value="None"><option value="Black"><option value="White"></datalist></label>
  </div>
  <label>Medical info, allergies, additional needs
    <textarea id="medical_info" name="medical_info" rows="3" maxlength="5000" placeholder="Leave blank if none"><?= e($child['medical_info']) ?></textarea>
  </label>

  <?php if ($isNew): ?>
    <h2>Class <span class="muted small">(optional)</span></h2>
    <label>Enrol in
      <select id="programme_id" name="programme_id">
        <option value="">Don't enrol yet</option>
        <?php foreach (['live' => 'Live classes', 'pending' => 'Upcoming classes'] as $st => $label): ?>
          <optgroup label="<?= e($label) ?>">
          <?php foreach ($classes as $c): if ($c['status'] !== $st) continue;
              $full = $c['capacity'] && $c['enrolled'] >= $c['capacity']; ?>
            <option value="<?= (int) $c['id'] ?>"<?= class_price_attrs($c) ?> <?= $programmeId === (int) $c['id'] ? 'selected' : '' ?>>
              <?= e($c['name']) ?> — <?= (int) $c['enrolled'] ?><?= $c['capacity'] ? '/' . (int) $c['capacity'] : '' ?><?= $full ? ' FULL' : '' ?><?= $c['price'] !== null ? ' · ' . money($c['price']) : '' ?>
            </option>
          <?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select>
      <?= $err('programme_id') ?>
    </label>
    <p class="hint" id="full-warning" hidden>This class is full. You can still enrol them, but they'll be over capacity.</p>
    <label class="inline" id="raise-invoice-field"><input type="checkbox" id="raise_invoice" name="raise_invoice" value="1" <?= input('raise_invoice', $_SERVER['REQUEST_METHOD'] === 'POST' ? '' : '1') === '1' ? 'checked' : '' ?>> Raise an invoice</label>
<div class="row" id="invoice-amount-field">
<label>Invoice amount (£)<input name="invoice_amount" class="enrol-amount" inputmode="decimal" value="<?= e((string) input('invoice_amount', '')) ?>" placeholder="Class price"><span class="hint enrol-hint"></span></label>
<label>Reason for a different price (optional)<input name="invoice_note" maxlength="200" value="<?= e((string) input('invoice_note', '')) ?>" placeholder="e.g. joined week 5, new member offer"></label>
</div>
    <span class="hint">Shows as not paid until you record a payment<?= $family['dd_status'] === 'DD' ? ', marked as paying by Direct Debit' : '' ?>. You can change the amount on the invoice afterwards.</span>
  <?php endif; ?>

  <?php if (!empty($errors['duplicate'])): ?>
    <label class="inline"><input type="checkbox" name="confirm_duplicate" value="1"> Add anyway — this is a different child</label>
  <?php endif; ?>

  <div class="row actions">
    <button class="primary"><?= $isNew ? 'Add child' : 'Save changes' ?></button>
    <a class="btn" href="<?= e($back) ?>">Cancel</a>
  </div>
</form>
