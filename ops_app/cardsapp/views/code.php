<?php /* Cards app: enter the emailed code (14 Nov 2026). */ ?>
<section class="panel narrow">
  <h1>Check your email</h1>
  <p>If <b><?= e($email) ?></b> is the email we have for you, we’ve just sent a 6-digit code to it. Type it below, or tap the link in the email.</p>
  <?php if ($error): ?><div class="flash bad"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="<?= e(ca_url('/code')) ?>" class="stack">
    <?= ca_csrf_field() ?>
    <label>Your code
      <input class="code-input" name="code" required inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" placeholder="123456" autofocus>
    </label>
    <button class="btn big">Log in</button>
  </form>
  <p class="small muted">Nothing there? Check your junk folder. The code works for 20 minutes. <a href="<?= e(ca_url('/login')) ?>">Use a different email or send a new code</a></p>
</section>
