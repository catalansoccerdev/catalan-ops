<section class="pa-card pa-narrow">
  <h1><?= e($heading) ?></h1>
  <?php if ($text !== ''): ?><p><?= e($text) ?></p><?php endif; ?>
  <p><a class="pa-btn" href="/account<?= isset($back) ? e($back) : '/' ?>"><?= pa_icon('back') ?> Back</a></p>
</section>
