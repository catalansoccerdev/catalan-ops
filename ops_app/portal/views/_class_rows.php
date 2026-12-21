<?php /* One line per class with its term chips. Needs $classLines. */ ?>
<ul class="pa-rows" aria-label="Classes">
  <?php foreach ($classLines as $c): ?>
    <li class="pa-row">
      <?= pa_icon('calendar') ?>
      <span class="pa-row-main"><b><?= e(trim($c['day'] . ' ' . $c['time'])) ?></b><?php if ($c['group'] !== ''): ?><span class="pa-sub"><?= e($c['group']) ?></span><?php endif; ?></span>
      <span class="pa-chips">
        <?php foreach ($c['terms'] as $term): ?><span class="pa-chip<?= $term === 'Now' ? ' pa-chip-now' : '' ?>"><?= e($term) ?></span><?php endforeach; ?>
        <?php if ($c['leaving']): ?><span class="pa-chip pa-chip-leaving" title="Leaving at the end of term">Leaving</span><?php endif; ?>
      </span>
    </li>
  <?php endforeach; ?>
  <?php if (!$classLines): ?><li class="pa-row pa-muted"><?= pa_icon('calendar') ?><span>No class right now</span></li><?php endif; ?>
</ul>
