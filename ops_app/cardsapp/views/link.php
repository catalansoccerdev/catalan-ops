<?php /* Cards app: the emailed link asks for one tap (14 Nov 2026). */ ?>
<section class="panel narrow">
  <?php if ($ok): ?>
    <h1>Log in to Dream Team</h1>
    <p>Tap below to log in on this phone. It’ll remember you next time.</p>
    <form method="post" action="<?= e(ca_url('/l/' . $token)) ?>">
      <?= ca_csrf_field() ?>
      <button class="btn big">Log me in</button>
    </form>
  <?php else: ?>
    <h1>This link has run out</h1>
    <p>Login links work once, for 20 minutes. Ask for a new one and we’ll email it straight away.</p>
    <a class="btn big" href="<?= e(ca_url('/login')) ?>">Send me a new code</a>
  <?php endif; ?>
</section>
