<?php
/** Add a family by hand. */
$err = fn(string $k) => isset($errors[$k]) && is_string($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
?>
<p class="crumbs"><a href="/families">Families</a></p>
<h1>New family</h1>

<?php if ($dupes): ?>
  <div class="flash bad">
    <b>This might already be in Ops.</b> These families use the same email or phone number:
    <ul>
      <?php foreach ($dupes as $d): ?>
        <li><a href="/families/<?= (int) $d['id'] ?>"><?= e($d['name']) ?></a><?= $d['legacy_id'] ? ' · CS' . (int) $d['legacy_id'] : '' ?><?= $d['membership_status'] ? ' · ' . e($d['membership_status']) : '' ?></li>
      <?php endforeach; ?>
    </ul>
    Open one of them instead, or tick “Save as a new family anyway” below.
  </div>
<?php endif; ?>

<form method="post" action="/families/new" class="card child-form">
  <?= csrf_field() ?>

  <h2>Family</h2>
  <div class="row">
    <label>Parent name *<input name="name" value="<?= e($family['name']) ?>" required maxlength="190" autocomplete="off" autofocus placeholder="First and last name"><?= $err('name') ?></label>
    <label>Type
      <select name="kind"><?php foreach (FAMILY_KINDS as $k => $label): ?><option value="<?= e($k) ?>" <?= $family['kind'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
    </label>
  </div>

  <h2>Contact</h2>
  <div class="row">
    <label>Email<input type="email" name="email" value="<?= e($family['email']) ?>" maxlength="190" autocomplete="off"><?= $err('email') ?></label>
    <label>Phone<input type="tel" name="phone" value="<?= e($family['phone']) ?>" maxlength="40" autocomplete="off"><?= $err('phone') ?></label>
  </div>
  <details <?= $family['email2'] || $family['phone2'] || $family['address1'] || $family['postcode'] ? 'open' : '' ?>><summary class="small">Second email / phone and address</summary>
    <div class="row gap-top">
      <label>Email 2<input type="email" name="email2" value="<?= e($family['email2']) ?>" maxlength="190" autocomplete="off"><?= $err('email2') ?></label>
      <label>Phone 2<input type="tel" name="phone2" value="<?= e($family['phone2']) ?>" maxlength="40" autocomplete="off"><?= $err('phone2') ?></label>
    </div>
    <div class="row">
      <label>Address line 1<input name="address1" value="<?= e($family['address1']) ?>" maxlength="190" autocomplete="off"></label>
      <label>Address line 2<input name="address2" value="<?= e($family['address2']) ?>" maxlength="190" autocomplete="off"></label>
    </div>
    <div class="row">
      <label>Town/city<input name="city" value="<?= e($family['city']) ?>" maxlength="120" autocomplete="off"></label>
      <label>Postcode<input name="postcode" value="<?= e($family['postcode']) ?>" maxlength="20" autocomplete="off"></label>
    </div>
  </details>

  <h2>Status</h2>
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

  <h2>First child <span class="muted small">(optional — you can add more children on the family page)</span></h2>
  <div class="row">
    <label>First name<input name="child_first_name" value="<?= e($child['first_name']) ?>" maxlength="120" autocomplete="off"></label>
    <label>Last name<input name="child_last_name" value="<?= e($child['last_name']) ?>" maxlength="120" autocomplete="off" placeholder="Same as parent if blank"></label>
    <label>Date of birth<input type="date" name="date_of_birth" value="<?= e($child['date_of_birth']) ?>"><?= $err('child_date_of_birth') ?></label>
  </div>

  <?php if ($dupes): ?>
    <label class="inline"><input type="checkbox" name="confirm_duplicate" value="1"> Save as a new family anyway</label>
  <?php endif; ?>

  <p class="hint">A CS number is given automatically when you save, and a note records who added the family.</p>
  <div class="row actions">
    <button class="primary">Add family</button>
    <a class="btn" href="/families">Cancel</a>
  </div>
</form>