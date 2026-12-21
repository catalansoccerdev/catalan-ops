<form method="post" action="/login" class="card">
  <?= csrf_field() ?>
  <h1>Sign in</h1>
  <?php if ($error): ?><div class="flash bad"><?= e($error) ?></div><?php endif; ?>
  <label>Email <input type="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username"></label>
  <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
  <button class="primary">Sign in</button>
</form>
