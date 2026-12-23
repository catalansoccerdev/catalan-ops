<p class="crumbs"><a href="/">My dashboard</a></p>
<h1>Customise my dashboard</h1>
<form method="post" action="/dashboard/customise" class="card stack">
  <?= csrf_field() ?>
  <label>My job
    <select name="preset">
      <?php foreach (DASH_PRESETS as $k => $label): ?><option value="<?= $k ?>" <?= $preset === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select></label>
  <p class="small muted">Choose "The full dashboard" to go back to the original page with everything on it.</p>

  <h2>Panels to show</h2>
  <?php $groups = []; foreach (DASH_PANELS as $k => $p) { if (Auth::isDaily() && !in_array($k, DASH_DAILY_PANELS, true)) { continue; } $groups[$p[1]][$k] = $p; } ?>
  <div class="dash-choose">
  <?php foreach ($groups as $group => $items): ?>
    <fieldset><legend><?= e($group) ?></legend>
    <?php foreach ($items as $k => $p): if ((($k === 'money' && !Auth::canSeeFinance()) || ($k === 'wages' && !Auth::canSeeStaffPay()))) continue; ?>
      <label class="inline"><input type="checkbox" name="panels[]" value="<?= $k ?>" <?= in_array($k, $panels, true) ? 'checked' : '' ?>> <?= e($p[0]) ?></label>
    <?php endforeach; ?>
    </fieldset>
  <?php endforeach; ?>
  </div>

  <div class="row actions">
    <button class="primary">Save</button>
    <button name="reset" value="1" class="small">Use the standard panels for my job</button>
    <a href="/">Cancel</a>
  </div>
</form>
