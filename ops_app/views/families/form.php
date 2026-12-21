<?php
/** Edit a family's contact details. */
$err = fn(string $k) => isset($errors[$k]) && is_string($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
$fid = (int) $family['id'];
?>
<p class="crumbs"><a href="/families">Families</a> › <a href="/families/<?= $fid ?>"><?= e($family['name'] ?: 'Family') ?></a></p>
<h1>Edit contact details</h1>

<?php if (!empty($errors['duplicate'])): ?>
<div class="flash bad">Another family already uses <?= e($family['email']) ?>:
  <a href="/families/<?= (int) $errors['duplicate']['id'] ?>"><?= e($errors['duplicate']['name']) ?></a>.
  It may be the same family twice. Tick “Save anyway” below if that's fine.</div>
<?php endif; ?>

<form method="post" action="/families/<?= $fid ?>" class="card child-form">
  <?= csrf_field() ?>

  <h2>Family</h2>
  <div class="row">
    <label>Name *<input name="name" value="<?= e($family['name']) ?>" required maxlength="190" autocomplete="off"><?= $err('name') ?></label>
    <label>Type
      <select name="kind"><?php foreach (FAMILY_KINDS as $k => $label): ?><option value="<?= e($k) ?>" <?= $family['kind'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
    </label>
    <label>CS Ref (6B)<input name="legacy_id" value="<?= e($family['legacy_id']) ?>" inputmode="numeric" maxlength="12" autocomplete="off" placeholder="e.g. 22536"><?= $err('legacy_id') ?></label>
  </div>

  <h2>Contact</h2>
  <div class="row">
    <label>Email<input type="email" name="email" value="<?= e($family['email']) ?>" maxlength="190" autocomplete="off"><?= $err('email') ?></label>
    <label>Email 2<input type="email" name="email2" value="<?= e($family['email2']) ?>" maxlength="190" autocomplete="off"><?= $err('email2') ?></label>
  </div>
  <div class="row">
    <label>Phone<input type="tel" name="phone" value="<?= e($family['phone']) ?>" maxlength="40" autocomplete="off"><?= $err('phone') ?></label>
    <label>Phone 2<input type="tel" name="phone2" value="<?= e($family['phone2']) ?>" maxlength="40" autocomplete="off"><?= $err('phone2') ?></label>
  </div>

  <h2>Address</h2>
  <div class="row">
    <label>Address line 1<input name="address1" value="<?= e($family['address1']) ?>" maxlength="190" autocomplete="off"></label>
    <label>Address line 2<input name="address2" value="<?= e($family['address2']) ?>" maxlength="190" autocomplete="off"></label>
  </div>
  <div class="row">
    <label>Town/city<input name="city" value="<?= e($family['city']) ?>" maxlength="120" autocomplete="off"></label>
    <label>Postcode<input name="postcode" value="<?= e($family['postcode']) ?>" maxlength="20" autocomplete="off"></label>
  </div>

  <h2>Membership</h2>
  <div class="row">
    <label>Membership status
      <select name="membership_status"><option value="">Not set</option>
        <?php foreach ($statuses as $s): ?><option <?= $family['membership_status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Direct Debit
      <select name="dd_status"><option value="">Not set</option>
        <?php foreach ($ddOptions as $s): ?><option <?= $family['dd_status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
      </select>
    </label>
  </div>
  <label class="inline"><input type="checkbox" name="privacy_consent" value="1" <?= (string) $family['privacy_consent'] === '1' ? 'checked' : '' ?>> Privacy consent given</label>

  <?php if (!empty($errors['duplicate'])): ?>
  <label class="inline"><input type="checkbox" name="confirm_duplicate" value="1"> Save anyway</label>
  <?php endif; ?>

  <p class="hint">Changes are added to the family's notes so there's a record of what was changed and by whom.</p>
  <div class="row actions">
    <button class="primary">Save changes</button>
    <a class="btn" href="/families/<?= $fid ?>">Cancel</a>
  </div>
</form>
