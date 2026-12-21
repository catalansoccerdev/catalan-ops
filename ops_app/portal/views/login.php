<section class="pa-card pa-narrow">
  <h1>Log in</h1>
  <?php if ($error !== ''): ?><p class="pa-error"><?= pa_icon('alert') ?> <?= e($error) ?></p><?php endif; ?>
  <form method="post" action="/account/login" class="pa-form">
    <?= pa_csrf_field() ?>
    <label for="email">Your email</label>
    <div class="pa-field"><?= pa_icon('mail') ?><input id="email" type="email" name="email" value="<?= e($email) ?>" autocomplete="email" inputmode="email" placeholder="The one we have for you" required></div>
    <button class="pa-btn">Email me a code <?= pa_icon('arrow') ?></button>
  </form>
  <p class="pa-muted pa-small">No password needed. <a href="/account/help#signin">Trouble signing in?</a></p>
</section>
