<section class="pa-card pa-narrow">
  <?php if ($ok): ?>
    <h1>Log in</h1>
    <form method="post" action="/account/l/<?= e($token) ?>" class="pa-form"><?= pa_csrf_field() ?><?php if (($to ?? '/') !== '/'): ?><input type="hidden" name="to" value="<?= e(ltrim($to, '/')) ?>"><?php endif; ?><button class="pa-btn pa-btn-big">Log me in <?= pa_icon('arrow') ?></button></form>
  <?php else: ?>
    <h1>That link has run out</h1>
    <p class="pa-small">Each link works once, for a limited time. Log in again and you'll get a new one.</p>
    <p><a class="pa-btn" href="/account/login">Get a new one <?= pa_icon('arrow') ?></a></p>
  <?php endif; ?>
</section>
