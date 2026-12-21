<?php
$v = fn($f) => @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . $f) ?: 1;
$ages = sesscat_ages();
$backAge = isset($ages[$age]) ? $age : '';
$lines = fn(?string $t) => array_values(array_filter(array_map(fn($l) => trim(preg_replace('/^[-•*]\s*/u', '', $l)), preg_split('/\R/u', (string) $t))));
?>
<script src="/assets/techguide.js?v=<?= $v('/assets/techguide.js') ?>" defer></script>
<?php if ($s['status'] !== 'published'): ?><div class="cl-flash warn">Draft: coaches can't see this guide yet.</div><?php endif; ?>
<header class="cl-top">
  <div>
    <a class="cl-back" href="/coach/technique<?= $backAge ? '?age=' . e($backAge) : '' ?>">← Technique guides</a>
    <div class="cl-eyebrow"><?= e($s['topic_name'] ?? 'Technique') ?> · <?= e(sesscat_age_labels($s['age_groups'])) ?></div>
    <h1><?= e($s['title']) ?><?php if ($s['subtitle']): ?> <span>/ <?= e($s['subtitle']) ?></span><?php endif; ?></h1>
  </div>
</header>

<main class="cl-wrap tg">
  <?php if ($videoId): ?>
  <section class="tg-video">
    <div class="tg-frame"><iframe src="https://www.youtube-nocookie.com/embed/<?= e($videoId) ?>?rel=0&amp;modestbranding=1" title="<?= e($s['title']) ?> video" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>
    <a class="cl-link small" href="https://www.youtube.com/watch?v=<?= e($videoId) ?>" target="_blank" rel="noopener">Open in YouTube ↗</a>
  </section>
  <?php endif; ?>

  <?php if ($s['summary']): ?><p class="tg-summary"><?= nl2br(e($s['summary'])) ?></p><?php endif; ?>

  <?php foreach ($stages as $i => $st): $pts = $lines($st['cue']); $desc = $lines($st['description']); ?>
  <section class="cl-card tg-part">
    <div class="tg-kicker"><span><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?></span><?= e($st['word'] ?: '') ?></div>
    <h2><?= e($st['title']) ?><?= $st['minutes'] ? ' <small>' . (int) $st['minutes'] . ' min</small>' : '' ?></h2>
    <?php if (count($desc) > 1): ?>
      <ol class="tg-steps"><?php foreach ($desc as $d): ?><li><?= e(preg_replace('/^\d+[.)]\s*/', '', $d)) ?></li><?php endforeach; ?></ol>
    <?php elseif ($desc): ?>
      <p><?= e($desc[0]) ?></p>
    <?php endif; ?>
    <?php if (!empty($st['diagram']['items'])): ?><div class="tg-pitch" data-stage="<?= $i ?>"></div><?php endif; ?>
    <?php if ($pts): ?>
      <h3>Coaching points</h3>
      <ul class="tg-points"><?php foreach ($pts as $p): ?><li><?= e($p) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <?php if ($st['questions']): ?>
      <h3>Ask the players</h3>
      <ul class="cl-qs"><?php foreach ($st['questions'] as $q): ?><li><?= e($q) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
  </section>
  <?php endforeach; ?>

  <?php if ($s['equipment']): ?><p class="cl-muted small">Equipment: <?= e($s['equipment']) ?></p><?php endif; ?>
</main>

<script type="application/json" id="guide-data"><?= sesscat_json(array_map(fn($st) => ['title' => $st['title'], 'word' => $st['word'], 'diagram' => $st['diagram']], $stages)) ?></script>
