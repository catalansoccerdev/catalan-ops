<?php $ages = sesscat_ages(); ?>
<header class="cl-top"><meta charset="utf-8">
  <div>
    <div class="cl-eyebrow">Catalan Soccer / Coaching Lab</div>
    <h1>Programmes <span>week by week</span></h1>
  </div>
  <?php if (Auth::user()): ?><a class="cl-link" href="/plans/programmes">Back to Ops</a><?php endif; ?>
</header>

<main class="cl-wrap">
  <p class="cl-muted">Ready-made blocks of sessions. Run them in order, one a week: each session builds on the one before.</p>
  <div class="cl-topics">
    <?php foreach ($rows as $i => $p): ?>
      <a class="cl-topic cl-pgm-card" href="/coach/programmes/<?= (int) $p['id'] ?>">
        <span class="n"><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?></span>
        <span class="t"><?= e($p['name']) ?><?php if ($p['status'] !== 'published'): ?> <em>(draft)</em><?php endif; ?></span>
        <span class="c"><?= (int) $p['n'] ?> <?= ($p['kind'] ?? '') === 'series' ? 'part' : 'week' ?><?= (int) $p['n'] === 1 ? '' : 's' ?> · <?= e(implode(', ', array_map(fn($g) => $ages[$g]['label'] ?? $g, $p['bands']))) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
  <?php if (!$rows): ?><p class="cl-muted">No programmes yet.</p><?php endif; ?>
</main>
