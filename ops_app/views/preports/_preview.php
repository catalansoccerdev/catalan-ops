<?php
/* The report as the builder previews it and as it goes in the PDF. Needs $m (prp_model()). No inline styles (Ops' CSP). */
$bars = function (array $list): string {
    $h = '<div class="rp-skills">';
    foreach ($list as $s) {
        $h .= '<div class="rp-skill ' . prp_band_class($s['b']) . '"><span>' . e($s['l']) . '</span><div class="rp-track"><i class="' . prp_width_class($s['v'] * 10) . '"></i></div><span class="rp-badge">' . (int) $s['v'] . '/10</span></div>';
    }
    return $h . '</div>';
};
$sec = fn(string $label, string $text, string $cls = '') => '<div class="rp-sec"><div class="rp-label">' . e($label) . '</div><div class="rp-text' . ($cls ? ' ' . $cls : '') . '">' . nl2br(e($text)) . '</div></div>';
?>
<article class="rp">
  <div class="rp-head">  <?php /* a div, not a header tag: cPanel adds a meta tag after a header tag when saving */ ?>
    <div class="rp-main">
      <div class="rp-brand"><img src="/player-reports/crest.png" alt="" width="34" height="40"><div><b>CATALAN SOCCER</b><small>Player development report</small></div></div>
      <h3 class="rp-name"><?= e($m['fullName']) ?></h3>
      <div class="rp-badges"><?php foreach ($m['badges'] as $bd): ?><span><?= e($bd) ?></span><?php endforeach; ?></div>
      <div class="rp-date"><?= e($m['dateStr']) ?></div>
    </div>
    <?php if ($m['narrative']): ?>
      <div class="rp-side big"><img src="/player-reports/crest.png" alt="" width="70" height="81"></div>
    <?php else: ?>
      <div class="rp-side"><img src="/player-reports/crest.png" alt="" width="28" height="32"><div class="rp-score"><?= (int) $m['overall'] ?></div><div class="rp-den">/ 100</div><span class="rp-pill <?= prp_band_class($m['overallBand']) ?>"><?= e($m['overallBand']['l']) ?></span></div>
    <?php endif; ?>
  </div>
  <div class="rp-body">
    <?= $sec('Introduction', $m['intro']) ?>
    <?php if (!$m['narrative'] && count($m['topics']) > 1): ?>
      <div class="rp-sec"><div class="rp-label">Score summary</div><div class="rp-tiles">
        <?php foreach ($m['topics'] as $tp): ?>
          <div class="rp-tile <?= prp_band_class($tp['b']) ?>"><b><?= e($tp['t']) ?></b><div class="rp-tile-row"><span class="rp-tile-num"><?= (int) $tp['tot'] ?><small>/100</small></span><span class="rp-tile-band"><?= e($tp['b']['l']) ?></span></div><div class="rp-mini"><i class="<?= prp_width_class($tp['tot']) ?>"></i></div></div>
        <?php endforeach; ?>
      </div></div>
    <?php endif; ?>
    <div class="rp-sec"><div class="rp-label">Effort &amp; attitude</div><?= $m['narrative'] ? '' : $bars($m['effort']['items']) ?><div class="rp-text"><?= nl2br(e($m['effort']['text'])) ?></div></div>
    <?php foreach ($m['topics'] as $tp): ?>
      <div class="rp-topic">
        <div class="rp-topic-head"><span class="rp-topic-title"><?= e($tp['t']) ?></span>
          <?php if (!$m['narrative']): ?><span class="rp-topic-score <?= prp_band_class($tp['b']) ?>"><?= (int) $tp['tot'] ?><small>/100</small> <span class="rp-pill"><?= e($tp['b']['l']) ?></span></span><?php endif; ?>
        </div>
        <?= $m['narrative'] ? '' : $bars($tp['skills']) ?>
        <?php foreach ($tp['sections'] as $s): ?><?= $sec($s['label'], $s['text']) ?><?php endforeach; ?>
      </div>
    <?php endforeach; ?>
    <?= $sec($m['final']['label'], $m['final']['text'], 'rp-final') ?>
  </div>
</article>
