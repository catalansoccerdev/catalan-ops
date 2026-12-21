<form method="post" action="/setup" class="card">
  <?= csrf_field() ?>
  <input type="hidden" name="token" value="<?= e($token) ?>">
  <h1>Set up Ops</h1>
  <p class="muted">This creates the database tables and your admin login. Type your own password here — nobody else sees it.</p>
  <?php foreach ($errors as $err): ?><div class="flash bad"><?= e($err) ?></div><?php endforeach; ?>
  <label>Your name <input name="name" value="<?= e($old['name'] ?? '') ?>" required></label>
  <label>Your email <input type="email" name="email" value="<?= e($old['email'] ?? '') ?>" required autocomplete="username"></label>
  <label>Password (12+ characters) <input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
  <label>Password again <input type="password" name="password_confirm" required minlength="12" autocomplete="new-password"></label>
  <button class="primary">Create tables and admin login</button>
</form>
