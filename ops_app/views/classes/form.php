<?php
$isNew = $mode === 'new';
$err = fn(string $k) => isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
$v = fn(string $k) => $class[$k] ?? '';
$price = $class['price'] === null || $class['price'] === '' ? '' : number_format((float) $class['price'], 2, '.', '');
?>
<p class="crumbs"><a href="/classes">Classes</a><?php if (!$isNew): ?> · <a href="/classes/<?= (int) $class['id'] ?>"><?= e($class['name']) ?></a><?php endif; ?></p>
<h1><?= $isNew ? 'New class' : 'Edit class' ?></h1>
<?php if ($copiedFrom): ?><p class="muted">Copied from <a href="/classes/<?= (int) $copiedFrom['id'] ?>"><?= e($copiedFrom['name']) ?></a>. Nobody is enrolled in the copy. Change the dates and name, then save.</p><?php endif; ?>

<form method="post" action="<?= $isNew ? '/classes' : '/classes/' . (int) $class['id'] ?>" class="card child-form class-form">
  <?= csrf_field() ?>
  <?php if ($copiedFrom): ?><input type="hidden" name="copied_from" value="<?= (int) $copiedFrom['id'] ?>"><?php endif; ?>

  <h2>When</h2>
  <div class="row">
    <label>Day
      <select name="day_of_week" id="cf-day"><option value="">—</option>
        <?php foreach (CLASS_DAYS as $d): ?><option <?= $v('day_of_week') === $d ? 'selected' : '' ?>><?= $d ?></option><?php endforeach; ?></select></label>
    <label>First session<input type="date" name="starts_on" id="cf-start" value="<?= e($v('starts_on')) ?>"><?= $err('starts_on') ?></label>
    <label>Last session<input type="date" name="ends_on" value="<?= e($v('ends_on')) ?>"><?= $err('ends_on') ?></label>
  </div>

  <details class="name-builder" <?= $isNew ? 'open' : '' ?>>
    <summary><?= $isNew ? 'Build the name' : 'Rebuild the name from its parts' ?></summary>
    <p class="hint">Names follow the usual pattern, e.g. <code>M1. 4.30 Monday (Sep-Dec 2026) Ollie2 P1 MINI</code>. The rota and the age buttons read the time, pitch and age group from the name, so keep to it.</p>
    <div class="row">
      <label>Code<input id="nb-code" value="<?= e($parts['code']) ?>" placeholder="M1" maxlength="6"></label>
      <label>Time<input id="nb-time" value="<?= e($parts['time']) ?>" placeholder="4.30" maxlength="8"></label>
      <label>Term<input id="nb-term" value="<?= e($parts['term']) ?>" data-auto="<?= $isNew ? '1' : '0' ?>" placeholder="Jan-Mar 2027" maxlength="30"></label>
    </div>
    <div class="row">
      <label>Coach<input id="nb-coach" value="<?= e($parts['coach']) ?>" list="nb-coaches" maxlength="40">
        <datalist id="nb-coaches"><?php foreach ($coaches as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist></label>
      <label>Pitch<input id="nb-pitch" value="<?= e($parts['pitch']) ?>" placeholder="1" inputmode="numeric" maxlength="3"></label>
    </div>
    <fieldset class="days"><legend>Age group</legend>
      <?php foreach (AGE_GROUPS as $k => $g): ?><label class="inline"><input type="checkbox" class="nb-age" value="<?= e(strtoupper($g['words'][0])) ?>" <?= in_array($k, $parts['ages'], true) ? 'checked' : '' ?>> <?= e($g['label']) ?> (<?= e($g['ages']) ?>)</label><?php endforeach; ?>
    </fieldset>
  </details>

  <label>Class name *<input name="name" id="cf-name" value="<?= e($v('name')) ?>" required maxlength="255" data-auto="<?= $isNew && !$copiedFrom ? '1' : '0' ?>"><?= $err('name') ?>
    <span class="hint">Fills in from the parts above. You can still type over it.</span></label>

  <h2>Details</h2>
  <div class="row">
    <label>Type
      <select name="type"><?php foreach (CLASS_TYPES as $k => $t): ?><option value="<?= $k ?>" <?= $v('type') === $k ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></label>
    <label>Status
      <select name="status"><?php foreach (CLASS_STATUSES as $k => $t): ?><option value="<?= $k ?>" <?= $v('status') === $k ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select>
      <span class="hint">Pending classes can take enrolments before they start.</span></label>
  </div>
  <div class="row">
    <label>Price for the term (£)<input name="price" inputmode="decimal" value="<?= e($price) ?>" placeholder="180.00"><?= $err('price') ?>
      <?php if (!$isNew): ?><span class="hint">Changing it only affects invoices raised from now on.</span><?php endif; ?></label>
    <label>Places<input name="capacity" inputmode="numeric" value="<?= e((string) $v('capacity')) ?>" placeholder="e.g. 16"><?= $err('capacity') ?></label>
    <label>Ages (optional)<input name="age_band" value="<?= e($v('age_band')) ?>" maxlength="60" placeholder="e.g. Age 7 & 8"></label>
  </div>

  <div class="row actions">
    <button class="primary"><?= $isNew ? 'Create class' : 'Save changes' ?></button>
    <a class="btn" href="<?= $isNew ? '/classes' : '/classes/' . (int) $class['id'] ?>">Cancel</a>
  </div>
</form>
