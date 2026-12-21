<?php $ages = sesscat_ages(); $total = array_sum(array_map(fn($t) => (int) $t['n'], $topics)); ?>
<header class="cl-top">
  <div>
    <div class="cl-eyebrow">Catalan Soccer / Coaching Lab</div>
    <h1>Session <span>catalogue</span></h1>
  </div>
  <?php if (!Auth::user()): ?>
  <form method="post" action="/coach/lock"><?= csrf_field() ?><button class="cl-link">Lock</button></form>
  <?php else: ?>
  <a class="cl-link" href="/plans">Back to Ops</a>
  <?php endif; ?>
</header>

<main class="cl-wrap">
  <form class="cl-search" method="get" action="/coach" role="search">
    <?php if ($age): ?><input type="hidden" name="age" value="<?= e($age) ?>"><?php endif; ?>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search sessions" aria-label="Search sessions">
    <button class="cl-btn">Search</button>
  </form>

  <nav class="cl-chips" aria-label="Age group">
    <a href="<?= e(url('/coach', ['q' => $q])) ?>" class="<?= $age === '' ? 'on' : '' ?>">All ages</a>
    <?php foreach ($ages as $k => $g): ?>
      <a href="<?= e(url('/coach', ['age' => $k, 'q' => $q])) ?>" class="<?= $age === $k ? 'on' : '' ?>"><?= e($g['label']) ?> <small><?= e($g['ages']) ?></small></a>
    <?php endforeach; ?>
  </nav>

  <?php if ($q !== ''): ?>
    <h2 class="cl-h">Results for “<?= e($q) ?>”</h2>
    <div class="cl-list">
      <?php foreach ($found as $s): ?>
        <a class="cl-sess" href="/coach/sessions/<?= (int) $s['id'] ?><?= $age ? '?age=' . e($age) : '' ?>">
          <span class="t"><?= e($s['title']) ?><?php if ($s['subtitle']): ?> <em><?= e($s['subtitle']) ?></em><?php endif; ?></span>
          <span class="m"><?= e($s['topic_name'] ?? '') ?> · <?= e(sesscat_age_labels($s['age_groups'])) ?> · <?= (int) $s['stage_count'] ?> stages<?= $s['minutes'] ? ' · ' . (int) $s['minutes'] . ' min' : '' ?></span>
        </a>
      <?php endforeach; ?>
      <?php if (!$found): ?><p class="cl-muted">No sessions match that search.</p><?php endif; ?>
    </div>
  <?php endif; ?>

  <h2 class="cl-h">Topics<?= $age ? ' for ' . e($ages[$age]['label']) . ' (' . e($ages[$age]['ages']) . ')' : '' ?></h2>
  <div class="cl-topics">
    <?php foreach ($topics as $i => $t): ?>
      <a class="cl-topic" href="/coach/topics/<?= (int) $t['id'] ?><?= $age ? '?age=' . e($age) : '' ?>">
        <span class="n"><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?></span>
        <span class="t"><?= e($t['name']) ?></span>
        <span class="c"><?= (int) $t['n'] ?> session<?= (int) $t['n'] === 1 ? '' : 's' ?></span>
      </a>
    <?php endforeach; ?>
  </div>
  <?php if (!$topics): ?><p class="cl-muted">No published sessions<?= $age ? ' for this age group' : '' ?> yet.</p><?php endif; ?>
  <p class="cl-muted small cl-foot"><?= $total ?> published session<?= $total === 1 ? '' : 's' ?>. Tip: add this page to your home screen.</p>
</main>
