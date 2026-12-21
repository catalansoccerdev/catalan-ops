<?php $ages = sesscat_ages(); ?>
<header class="cl-top">
  <div>
    <?php $tech = ($topic['kind'] ?? '') === 'technique'; ?>
    <a class="cl-back" href="/coach<?= $tech ? '/technique' : '' ?><?= $age ? '?age=' . e($age) : '' ?>">← <?= $tech ? 'All technique guides' : 'All topics' ?></a>
    <h1><?= e($topic['name']) ?></h1>
  </div>
</header>

<main class="cl-wrap">
  <nav class="cl-chips" aria-label="Age group">
    <a href="/coach/topics/<?= (int) $topic['id'] ?>" class="<?= $age === '' ? 'on' : '' ?>">All ages</a>
    <?php foreach ($ages as $k => $g): ?>
      <a href="/coach/topics/<?= (int) $topic['id'] ?>?age=<?= e($k) ?>" class="<?= $age === $k ? 'on' : '' ?>"><?= e($g['label']) ?> <small><?= e($g['ages']) ?></small></a>
    <?php endforeach; ?>
  </nav>

  <?php foreach ($byAge as $k => $list): ?>
    <section class="cl-agegroup">
      <h2 class="cl-h"><?= e($ages[$k]['label']) ?> <span><?= e($ages[$k]['ages']) ?></span></h2>
      <div class="cl-list">
        <?php foreach ($list as $s): ?>
          <a class="cl-sess" href="/coach/sessions/<?= (int) $s['id'] ?>?age=<?= e($k) ?>">
            <span class="t"><?= e($s['title']) ?><?php if ($s['subtitle']): ?> <em><?= e($s['subtitle']) ?></em><?php endif; ?></span>
            <?php if ($s['summary']): ?><span class="d"><?= e(mb_strimwidth($s['summary'], 0, 140, '…')) ?></span><?php endif; ?>
            <span class="m"><?= (int) $s['stage_count'] ?> stages<?= $s['minutes'] ? ' · ' . (int) $s['minutes'] . ' min' : '' ?><?= $s['players'] ? ' · ' . e($s['players']) . ' players' : '' ?><?= $s['ages_label'] ? ' · ages ' . e($s['ages_label']) : '' ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endforeach; ?>
  <?php if (!$byAge): ?><p class="cl-muted">No published sessions here<?= $age ? ' for ' . e($ages[$age]['label']) : '' ?> yet.</p><?php endif; ?>
</main>
