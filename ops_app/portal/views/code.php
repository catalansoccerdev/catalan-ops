<section class="pa-card pa-narrow">
  <h1>Check your email</h1>
  <p class="pa-small">Code sent to <b><?= e($email) ?></b> (if it's the one we have).</p>
  <?php if ($error !== ''): ?><p class="pa-error"><?= pa_icon('alert') ?> <?= e($error) ?></p><?php endif; ?>
  <form method="post" action="/account/code" class="pa-form">
    <?= pa_csrf_field() ?>
    <label for="code">6-digit code</label>
    <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" pattern="[0-9 ]*" required class="pa-code">
    <button class="pa-btn">Log in <?= pa_icon('arrow') ?></button>
  </form>
  <p class="pa-muted pa-small">Nothing? Check junk · <a href="/account/login">Try another email</a></p>
</section>
