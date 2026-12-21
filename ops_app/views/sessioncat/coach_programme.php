<?php
$word = prog_step_word($p);
$total = count($items);
$bands = prog_age_list($items);
$ages = sesscat_ages();
?>
<?php if ($p['status'] !== 'published'): ?><div class="cl-flash warn">Draft: coaches can't see this programme yet.</div><?php endif; ?>
<header class="cl-top cl-top-session"><meta charset="utf-8">
  <div>
    <a class="cl-back" href="/coach/programmes">← Programmes</a>
    <div class="cl-eyebrow">Catalan Soccer / Coaching Lab</div>
    <h1><?= e($p['name']) ?> <span>/ <?= $total ?> <?= strtolower($word) ?><?= $total === 1 ? '' : 's' ?></span></h1>
  </div>
  <?php if ($bands): ?><div class="cl-pill"><?= e(implode(' · ', array_map(fn($g) => ($ages[$g]['label'] ?? $g) . ' ' . ($ages[$g]['ages'] ?? ''), $bands))) ?></div><?php endif; ?>
</header>

<main class="cl-wrap">
  <?php if (!empty($p['summary'])): ?><p class="cl-pgm-summary"><?= nl2br(e($p['summary'])) ?></p><?php endif; ?>
  <div class="cl-list cl-pgm-weeks">
    <?php foreach ($items as $it): ?>
      <?php $hidden = $it['status'] !== 'published'; if ($hidden && !$staff) { continue; } ?>
      <a class="cl-sess" href="/coach/sessions/<?= (int) $it['id'] ?>?p=<?= (int) $p['id'] ?>">
        <span class="w"><?= e($word) ?> <?= (int) $it['position'] ?></span>
        <span class="t"><?= e($it['title']) ?><?php if ($it['subtitle']): ?> <em><?= e($it['subtitle']) ?></em><?php endif; ?><?php if ($hidden): ?> <em>(draft)</em><?php endif; ?></span>
        <span class="m"><?= e($it['ages_label'] ? 'Ages ' . $it['ages_label'] : sesscat_age_labels($it['age_groups'])) ?><?= $it['minutes'] ? ' · ' . (int) $it['minutes'] . ' min' : '' ?><?= !empty($it['note']) ? ' · ' . e($it['note']) : '' ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</main>
