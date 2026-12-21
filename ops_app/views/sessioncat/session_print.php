<?php
$ages = $s['ages_label'] ?: sesscat_age_labels($s['age_groups']);
$facts = array_filter([
    'Ages' => $ages,
    'Time' => $s['minutes'] ? (int) $s['minutes'] . ' min' : '',
    'Players' => $s['players'] ?? '',
    'Area' => $s['area'] ?? '',
]);
?>
<div class="pp-bar">
  <span>Save as PDF: choose <b>Save as PDF</b> (or Microsoft Print to PDF) as the printer.</span>
  <button type="button" id="pp-print">Download PDF</button>
</div>
<main class="pp-doc">
  <header class="pp-cover">
    <div class="pp-brand">
      <img src="/assets/catalan-icon-512.png" alt="" width="64" height="64">
      <div><div class="pp-eyebrow">Catalan Soccer · Coaching Lab</div><?php if (!empty($s['topic_name'])): ?><div class="pp-topic"><?= e($s['topic_name']) ?></div><?php endif; ?></div>
    </div>
    <h1><?= e($s['title']) ?><?php if (!empty($s['subtitle'])): ?> <span><?= e($s['subtitle']) ?></span><?php endif; ?></h1>
    <div class="pp-stripe"></div>
    <?php if ($facts): ?>
    <dl class="pp-facts">
      <?php foreach ($facts as $k => $val): ?><div><dt><?= e($k) ?></dt><dd><?= e((string) $val) ?></dd></div><?php endforeach; ?>
    </dl>
    <?php endif; ?>
    <?php if (!empty($s['summary'])): ?><p class="pp-summary"><?= nl2br(e($s['summary'])) ?></p><?php endif; ?>
    <?php if (!empty($s['equipment'])): ?><p class="pp-kit"><b>Equipment:</b> <?= e($s['equipment']) ?></p><?php endif; ?>
    <ol class="pp-toc">
      <?php foreach ($stages as $i => $st): ?><li><b><?= e($st['title'] ?: 'Stage ' . ($i + 1)) ?></b><?= !empty($st['minutes']) ? ' · ' . (int) $st['minutes'] . ' min' : '' ?></li><?php endforeach; ?>
    </ol>
  </header>
  <?php foreach ($stages as $i => $st): ?>
  <section class="pp-stage">
    <div class="pp-stage-head">
      <div class="pp-num"><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?></div>
      <div><?php if (!empty($st['word'])): ?><div class="pp-word"><?= e($st['word']) ?></div><?php endif; ?><h2><?= e($st['title'] ?: 'Stage ' . ($i + 1)) ?></h2></div>
      <?php if (!empty($st['minutes'])): ?><div class="pp-min"><?= (int) $st['minutes'] ?> min</div><?php endif; ?>
    </div>
    <div class="pp-pitch" data-stage="<?= (int) $i ?>"></div>
    <div class="pp-desc"><?= sesscat_print_desc((string) ($st['description'] ?? '')) ?></div>
    <?php if (!empty($st['cue'])): ?><div class="pp-cue"><h3>Coaching cue</h3><p><?= nl2br(e($st['cue'])) ?></p></div><?php endif; ?>
    <?php if (!empty($st['questions'])): ?>
    <div class="pp-qs"><h3>Ask the players</h3><ul>
      <?php foreach ($st['questions'] as $q): $m = []; $has = preg_match('/^(.*?)\s*\(Look for:\s*(.*)\)\s*$/su', (string) $q, $m); ?>
      <li><span class="q">“<?= e($has ? $m[1] : $q) ?>”</span><?php if ($has): ?><span class="lf"><b>Look for:</b> <?= e($m[2]) ?></span><?php endif; ?></li>
      <?php endforeach; ?>
    </ul></div>
    <?php endif; ?>
  </section>
  <?php endforeach; ?>
  <footer class="pp-foot">Catalan Soccer · Kirkstall, Leeds · catalansoccer.com</footer>
</main>
<script type="application/json" id="print-data"><?= sesscat_json(array_map(fn($st) => ['title' => $st['title'] ?? '', 'word' => $st['word'] ?? '', 'diagram' => $st['diagram'] ?? []], array_values($stages))) ?></script>
