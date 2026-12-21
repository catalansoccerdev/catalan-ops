<?php
/**
 * One player report for a parent's phone (26 Nov 2026). $m is the same model Ops checks and prints (rp_parent_model).
 * Read-aloud reports (6 and under) put each sentence on its own line, in bigger type. No inline styles (CSP).
 */
$band = function (array $b): string {
    return 'pa-b' . rp_parent_band($b);
};
$width = function (float $pct): string {
    return 'pa-w' . (int) (round(max(0, min(100, $pct)) / 5) * 5);
};
$text = function (string $t) use ($m): string {
    if (!empty($m['young'])) {
        $out = '';
        foreach (preg_split('/\n+/u', trim($t)) as $line) {
            if (trim($line) !== '') {
                $out .= '<p>' . e($line) . '</p>';
            }
        }
        return '<div class="pa-rp-text pa-rp-lines">' . $out . '</div>';
    }
    return '<div class="pa-rp-text"><p>' . nl2br(e($t)) . '</p></div>';
};
$bars = function (array $list) use ($band, $width): string {
    $h = '<ul class="pa-rp-bars">';
    foreach ($list as $s) {
        $h .= '<li class="' . $band($s['b']) . '"><span class="pa-rp-bar-l">' . e($s['l']) . '</span><span class="pa-rp-track"><i class="' . $width($s['v'] * 10) . '"></i></span><b>' . (int) $s['v'] . '</b></li>';
    }
    return $h . '</ul>';
};
$pdf = pa_url('/reports/' . (int) $id . '/pdf?dl=1');
?>
<a class="pa-back" href="<?= e(pa_url('/reports')) ?>"><?= pa_icon('back') ?>Reports</a>

<article class="pa-rp<?= !empty($m['young']) ? ' pa-rp-young' : '' ?>">
  <section class="pa-card pa-rp-hero">
    <div class="pa-rp-brand"><img src="/cards/assets/fx/catalan-badge.webp" alt="" width="30" height="34"><span>Player development report<?= $term !== '' ? ' · ' . e($term) : '' ?></span></div>
    <div class="pa-rp-who">
      <div class="pa-rp-who-main">
        <h1><?= e($m['fullName']) ?></h1>
        <div class="pa-chips">
          <?php foreach ($m['badges'] as $bd): if ($bd === $m['styleLabel']) { continue; } ?><span class="pa-chip"><?= e($bd) ?></span><?php endforeach; ?>
        </div>
        <span class="pa-sub"><?= e($m['dateStr']) ?></span>
      </div>
      <?php if (!$m['narrative']): ?>
        <div class="pa-rp-overall <?= $band($m['overallBand']) ?>"><b><?= (int) $m['overall'] ?></b><small>/100</small><span><?= e($m['overallBand']['l']) ?></span></div>
      <?php endif; ?>
    </div>
  </section>

  <?php if (!empty($m['young'])): ?>
    <p class="pa-rp-tip"><?= pa_icon('book') ?><span>This report is written to <?= e($m['name']) ?>, for you to read together.</span></p>
  <?php endif; ?>

  <section class="pa-card pa-rp-sec">
    <h2 class="pa-rp-h">Introduction</h2>
    <?= $text($m['intro']) ?>
  </section>

  <?php if (!$m['narrative'] && count($m['topics']) > 1): ?>
    <section class="pa-card pa-rp-sec">
      <h2 class="pa-rp-h">Score summary</h2>
      <ul class="pa-rp-tiles">
        <?php foreach ($m['topics'] as $tp): ?>
          <li class="<?= $band($tp['b']) ?>"><span class="pa-rp-tile-t"><?= e((RP_ICON[$tp['t']] ?? '') . ' ' . $tp['t']) ?></span><b><?= (int) $tp['tot'] ?><small>/100</small></b><span class="pa-rp-band"><?= e($tp['b']['l']) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>

  <section class="pa-card pa-rp-sec">
    <h2 class="pa-rp-h">Effort &amp; attitude</h2>
    <?= $m['narrative'] ? '' : $bars($m['effort']['items']) ?>
    <?= $text($m['effort']['text']) ?>
  </section>

  <?php foreach ($m['topics'] as $tp): ?>
    <section class="pa-card pa-rp-topic">
      <div class="pa-rp-topic-head">
        <span class="pa-rp-emoji" aria-hidden="true"><?= e(RP_ICON[$tp['t']] ?? '⚽') ?></span>
        <h2><?= e($tp['t']) ?></h2>
        <?php if (!$m['narrative']): ?><span class="pa-rp-score <?= $band($tp['b']) ?>"><?= (int) $tp['tot'] ?><small>/100</small></span><?php endif; ?>
      </div>
      <?= $m['narrative'] ? '' : $bars($tp['skills']) ?>
      <?php foreach ($tp['sections'] as $s): ?>
        <div class="pa-rp-part<?= stripos($s['label'], 'challenge') !== false ? ' pa-rp-challenge' : '' ?>">
          <h3><?= e($s['label']) ?></h3>
          <?= $text($s['text']) ?>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>

  <section class="pa-card pa-rp-final">
    <h2 class="pa-rp-h"><?= e($m['final']['label']) ?></h2>
    <?= $text($m['final']['text']) ?>
  </section>
</article>

<a class="pa-btn pa-btn-line pa-rp-pdf" href="<?= e($pdf) ?>"><?= pa_icon('download') ?>Download the PDF</a>
