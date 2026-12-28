<?php
$isNew = $mode === 'new';
$fin = Auth::canSeeStaffPay();
$err = fn(string $k) => isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
$days = array_filter(explode(',', (string) $staff['available_days']));
$rate = fn($v) => $v === null || $v === '' ? '' : number_format((float) $v, 2, '.', '');
?>
<p class="crumbs"><a href="/staff">Staff</a><?php if (!$isNew): ?> · <a href="/staff/<?= (int) $staff['id'] ?>"><?= e($staff['name']) ?></a><?php endif; ?></p>
<h1><?= $isNew ? 'Add staff' : 'Edit ' . e($staff['name']) ?></h1>

<form method="post" action="<?= $isNew ? '/staff' : '/staff/' . (int) $staff['id'] ?>" class="card child-form">
  <?= csrf_field() ?>
  <div class="row">
    <label>Name *<input name="name" value="<?= e($staff['name']) ?>" required maxlength="120"><?= $err('name') ?></label>
    <label>Other names on the rota sheet<input name="aliases" value="<?= e($staff['aliases']) ?>" maxlength="500" placeholder="e.g. Ben K, BEN KELLY">
      <span class="hint">Comma separated. Used to match names when importing the grid.</span></label>
  </div>

  <?php if ($fin): ?>
  <h2>Pay</h2>
  <div class="row">
    <label>Pay type
      <select name="pay_type"><?php foreach (PAY_TYPES as $k => $v): ?><option value="<?= $k ?>" <?= $staff['pay_type'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
      <span class="hint">Salaried and trial staff are on the rota but cost £0 in the wage bill.</span>
    </label>
    <label>Lead coach rate (per session)<input name="lead_rate" inputmode="decimal" value="<?= e($rate($staff['lead_rate'])) ?>" placeholder="15.00"><?= $err('lead_rate') ?></label>
    <label>Assistant rate (per session)<input name="assistant_rate" inputmode="decimal" value="<?= e($rate($staff['assistant_rate'])) ?>" placeholder="12.50"><?= $err('assistant_rate') ?></label>
    <label>Camp day rate (per camp day)<input name="camp_rate" inputmode="decimal" value="<?= e($rate($staff['camp_rate'] ?? null)) ?>" placeholder="e.g. 65.00"><?= $err('camp_rate') ?></label>
  </div>
  <label>Pay note<input name="rate_note" value="<?= e($staff['rate_note']) ?>" maxlength="255" placeholder="e.g. Enhanced rate — travel costs"></label>
  <?php if (!$isNew): ?>
    <label class="narrow-field">Apply rate changes to sessions from
      <input type="date" name="rates_from" value="<?= e(input('rates_from', date('Y-m-d'))) ?>"><?= $err('rates_from') ?>
      <span class="hint">Sessions before this date keep the pay they had. Pick the start of term (or month) to re-price it, even if the rates were already changed.</span></label>
  <?php endif; ?>
  <?php endif; ?>

  <h2>Details</h2>
  <div class="row">
    <label>Email<input type="email" name="email" value="<?= e($staff['email']) ?>" maxlength="190"></label>
    <label>Phone<input name="phone" value="<?= e($staff['phone']) ?>" maxlength="40"></label>
  </div>
  <div class="row">
    <label>Coaching qualification<input name="qualification" value="<?= e($staff['qualification']) ?>" maxlength="60" placeholder="e.g. LVL 1"></label>
    <label>DBS<input name="dbs" value="<?= e($staff['dbs']) ?>" maxlength="60" placeholder="e.g. Yes, renewed Mar 2026"></label>
    <label>First aid<input name="first_aid" value="<?= e($staff['first_aid']) ?>" maxlength="60"></label>
  </div>
  <fieldset class="days"><legend>Days they can work</legend>
    <?php foreach (WEEK_DAYS as $d): ?><label class="inline"><input type="checkbox" name="available_days[]" value="<?= $d ?>" <?= in_array($d, $days, true) ? 'checked' : '' ?>> <?= $d ?></label><?php endforeach; ?>
    <span class="hint">Leave all unticked if you don't track it. The rota warns when someone is put on a day they can't do.</span>
  </fieldset>
  <label>Notes<textarea name="notes" rows="3"><?= e($staff['notes']) ?></textarea></label>
  <?php if (!$isNew): ?>
    <label class="inline"><input type="checkbox" name="active" value="1" <?= $staff['active'] ? 'checked' : '' ?>> Still working for us</label>
  <?php else: ?><input type="hidden" name="active" value="1"><?php endif; ?>

  <div class="row actions">
    <button class="primary"><?= $isNew ? 'Add' : 'Save changes' ?></button>
    <a class="btn" href="<?= $isNew ? '/staff' : '/staff/' . (int) $staff['id'] ?>">Cancel</a>
  </div>
</form>
