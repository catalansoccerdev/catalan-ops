<h1>My account</h1>
<form method="post" action="/account" class="card narrow">
  <?= csrf_field() ?>
  <h2>Change password</h2>
  <?php foreach ($errors as $err): ?><div class="flash bad"><?= e($err) ?></div><?php endforeach; ?>
  <label>Current password <input type="password" name="current_password" required autocomplete="current-password"></label>
  <label>New password (12+ characters) <input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
  <label>New password again <input type="password" name="password_confirm" required minlength="12" autocomplete="new-password"></label>
  <button class="primary">Change password</button>
</form>

<?php [$curT, $curM] = ui_theme(); ?>
<form method="post" action="/account/theme" class="card theme-card"><?= csrf_field() ?>
  <h2>Look and feel</h2>
  <p class="hint">Pick your colours. Only you see your theme; everyone else keeps their own.</p>
  <div class="theme-picks">
    <?php foreach (UI_THEMES as $k => [$lbl, $desc]): ?>
      <label class="theme-pick">
        <span class="swatch sw-<?= e($k) ?>"><i></i><i></i><i></i></span>
        <span><input type="radio" name="theme" value="<?= e($k) ?>" <?= $curT === $k ? 'checked' : '' ?>> <b><?= e($lbl) ?></b></span>
        <span class="small muted"><?= e($desc) ?></span>
      </label>
    <?php endforeach; ?>
  </div>
  <label>Light or dark
    <select name="mode"><?php foreach (UI_MODES as $k => $lbl): ?><option value="<?= e($k) ?>" <?= $curM === $k ? 'selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?></select>
  </label>
  <p class="hint">You can also flip between light and dark any time with the ☾ / ☀ button in the top bar.</p>
  <button class="primary">Save look</button>
</form>
