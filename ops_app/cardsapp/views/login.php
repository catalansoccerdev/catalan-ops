<?php /* Cards app: ask for the parent's email (14 Nov 2026). */ ?>
<section class="panel narrow">
  <?php if (!empty($pending)): ?>
    <img class="mystery" src="<?= e(ca_url('/assets/fx/card-back.webp?v=4')) ?>" alt="">
    <h1>You’ve got a new card!</h1>
    <p>Log in to add it to your Dream Team. It only takes a minute, and this phone remembers you next time.</p>
  <?php else: ?>
    <h1>Log in</h1>
    <p>Enter the email address you use with Catalan Soccer. We’ll email you a 6-digit code. No password needed.</p>
  <?php endif; ?>
  <?php if ($error): ?><div class="flash bad"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="<?= e(ca_url('/login')) ?>" class="stack">
    <?= ca_csrf_field() ?>
    <label>Grown-up’s email address
      <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email" inputmode="email" autocapitalize="off" spellcheck="false" placeholder="you@example.com">
    </label>
    <button class="btn big">Email me a code</button>
  </form>
  <p class="small muted">Use the email we have for you at Catalan Soccer. If it doesn’t arrive, check your junk folder or ask us at class.</p>
</section>
