<?php $ages = sesscat_ages(); $total = array_sum(array_map(fn($t) => count($t['guides']), $byTopic)); ?>
<header class="cl-top">
  <div>
    <div class="cl-eyebrow">Catalan Soccer / Coaching Lab</div>
    <h1>Technique <span>guides</span></h1>
    <p class="cl-muted">How to coach each technique: the key points, the mistakes to look for, and a challenge to practise it. Every guide comes with the video.</p>
  </div>
</header>

<main class="cl-wrap">
  <nav class="cl-chips" aria-label="Age group">
    <a href="/coach/technique" class="<?= $age === '' ? 'on' : '' ?>">All ages</a>
    <?php foreach ($ages as $k => $g): ?>
      <a href="/coach/technique?age=<?= e($k) ?>" class="<?= $age === $k ? 'on' : '' ?>"><?= e($g['label']) ?> <small><?= e($g['ages']) ?></small></a>
    <?php endforeach; ?>
  </nav>

  <?php foreach ($byTopic as $tid => $t): ?>
    <section class="cl-agegroup">
      <h2 class="cl-h"><?= e($t['name']) ?> <span><?= count($t['guides']) ?> guide<?= count($t['guides']) === 1 ? '' : 's' ?></span></h2>
      <div class="cl-list">
        <?php foreach ($t['guides'] as $g): ?>
          <a class="cl-sess cl-guide-card" href="/coach/sessions/<?= (int) $g['id'] ?><?= $age ? '?age=' . e($age) : '' ?>">
            <span class="t"><?= e($g['title']) ?><?php if ($g['subtitle']): ?> <em><?= e($g['subtitle']) ?></em><?php endif; ?></span>
            <?php if ($g['summary']): ?><span class="d"><?= e(mb_strimwidth($g['summary'], 0, 150, '…')) ?></span><?php endif; ?>
            <span class="m"><?= $g['video_url'] ? '▶ Video · ' : '' ?><?= e(sesscat_age_labels($g['age_groups'])) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endforeach; ?>
  <?php if (!$byTopic): ?><p class="cl-muted">No technique guides<?= $age ? ' for ' . e($ages[$age]['label']) : '' ?> yet.</p><?php endif; ?>
  <p class="cl-muted small cl-foot"><?= $total ?> technique guide<?= $total === 1 ? '' : 's' ?>.</p>
</main>
