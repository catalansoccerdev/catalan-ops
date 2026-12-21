<?php /* Cards app: a simple message page (14 Nov 2026). */ ?>
<section class="panel narrow">
  <h1><?= e($heading) ?></h1>
  <?php if ($text !== ''): ?><p><?= e($text) ?></p><?php endif; ?>
  <?php if (($backUrl ?? null) !== ''): ?><a class="btn" href="<?= e($backUrl ?? ca_url('/')) ?>"><?= e($backLabel ?? 'Back to my Dream Team') ?></a><?php endif; ?>
</section>
