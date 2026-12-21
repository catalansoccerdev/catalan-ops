<?php
$ages = sesscat_ages();
$backAge = isset($ages[$age]) ? $age : '';
$bits = array_filter([
    $s['ages_label'] ? 'Ages <b>' . e($s['ages_label']) . '</b>' : e(sesscat_age_labels($s['age_groups'])),
    $s['minutes'] ? '<b>' . (int) $s['minutes'] . '</b> min' : '',
    $s['players'] ? '<b>' . e($s['players']) . '</b> players' : '',
]);
?>
<?php if ($s['status'] !== 'published'): ?><div class="cl-flash warn">Draft: coaches can't see this session yet.</div><?php endif; ?>
<header class="cl-top cl-top-session"><meta charset="utf-8">
  <div>
    <a class="cl-back" href="<?= $s['topic_id'] ? '/coach/topics/' . (int) $s['topic_id'] . ($backAge ? '?age=' . e($backAge) : '') : '/coach' ?>">← <?= e($s['topic_name'] ?? 'Topics') ?></a>
    <div class="cl-eyebrow">Catalan Soccer / Coaching Lab</div>
    <h1><?= e($s['title']) ?><?php if ($s['subtitle']): ?> <span>/ <?= e($s['subtitle']) ?></span><?php endif; ?></h1>
  </div>
  <div class="cl-top-actions">
    <div class="cl-pill"><?= implode(' · ', $bits) ?></div>
    <a class="cl-link cl-pdf" href="/coach/sessions/<?= (int) $s['id'] ?>/print" target="_blank" rel="noopener">PDF</a>
    <button type="button" class="cl-ps-open" id="pitchside"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="13.5" r="7.5"/><path d="M12 13.5V9.5M9.5 2.5h5M12 2.5V6M18.5 6.5l1.5-1.5"/></svg>Pitchside mode</button>
  </div>
</header>

<?php foreach (function_exists('prog_for_session') ? prog_for_session((int) $s['id'], (int) input('p', 0)) : [] as $pg): $pw = prog_step_word($pg['p']); $pq = '?p=' . (int) $pg['p']['id']; ?>
<nav class="cl-pgm" aria-label="Programme">
  <a class="cl-pgm-name" href="/coach/programmes/<?= (int) $pg['p']['id'] ?>"><?= e($pg['p']['name']) ?></a>
  <span class="cl-pgm-step"><?= e($pw) ?> <?= (int) $pg['pos'] ?> of <?= (int) $pg['total'] ?></span>
  <span class="cl-pgm-nav">
    <?php if ($pg['prev']): ?><a href="/coach/sessions/<?= (int) $pg['prev']['id'] . $pq ?>">← <?= e($pw) ?> <?= (int) $pg['prev']['position'] ?></a><?php endif; ?>
    <?php if ($pg['next']): ?><a href="/coach/sessions/<?= (int) $pg['next']['id'] . $pq ?>"><?= e($pw) ?> <?= (int) $pg['next']['position'] ?> →</a><?php endif; ?>
  </span>
  <?php if ($pg['note'] !== ''): ?><span class="cl-pgm-note"><?= e($pg['note']) ?></span><?php endif; ?>
</nav>
<?php endforeach; ?>

<main class="cl-wrap cl-session" id="viewer">
  <section class="cl-card cl-demo" aria-label="Pitch demonstration">
    <div class="cl-demo-head"><span>Top-down tactical demonstration</span><b id="stage-of"></b><button type="button" class="cl-enlarge cl-play" id="play" aria-pressed="false" hidden>▶ Play</button><button type="button" class="cl-enlarge" id="enlarge" aria-label="Show the pitch full screen">⤢ Full screen</button></div>
    <div class="cl-pitch" id="pitch"></div>
    <div class="cl-controls">
      <div class="cl-btn-row">
        <button class="cl-btn" id="prev" type="button">← Previous</button>
        <button class="cl-btn primary" id="next" type="button">Next →</button>
        <span class="cl-org" id="org"></span>
      </div>
      <div class="cl-track" id="track"></div>
    </div>
  </section>

  <div class="cl-side">
    <section class="cl-card cl-stage" aria-live="polite">
      <div class="cl-kicker" id="kicker"></div>
      <h2 id="s-title"></h2>
      <div id="s-desc" class="cl-desc"></div>
      <div id="cue-wrap"><h3>Coaching cue</h3><div class="cl-cue" id="s-cue"></div></div>
      <div id="qs-wrap"><h3>Ask the players</h3><ul class="cl-qs" id="s-qs"></ul></div>
      <div class="cl-legend">
        <span><i class="dot-a"></i>Attackers</span>
        <span><i class="dot-d"></i>Defenders</span>
        <span><i class="dot-n"></i>Neutral</span>
        <span><i class="dot-b"></i>Ball</span>
      </div>
    </section>

    <nav class="cl-card cl-prog" aria-label="Session progressions">
      <h3>Session progressions</h3>
      <div id="list" class="cl-prog-list"></div>
    </nav>

    <?php if ($s['summary'] || $s['area'] || $s['equipment']): ?>
    <section class="cl-card cl-info">
      <h3>Session info</h3>
      <?php if ($s['summary']): ?><p><?= nl2br(e($s['summary'])) ?></p><?php endif; ?>
      <dl>
        <?php if ($s['area']): ?><dt>Area</dt><dd><?= e($s['area']) ?></dd><?php endif; ?>
        <?php if ($s['equipment']): ?><dt>Equipment</dt><dd><?= e($s['equipment']) ?></dd><?php endif; ?>
        <dt>Age groups</dt><dd><?= e(sesscat_age_labels($s['age_groups'])) ?></dd>
      </dl>
    </section>
    <?php endif; ?>
  </div>
</main>

<nav class="cl-dock" aria-label="Stage navigation">
  <button class="cl-btn" id="dock-prev" type="button" aria-label="Previous stage">←</button>
  <span id="dock-label"></span>
  <button class="cl-btn primary" id="dock-next" type="button" aria-label="Next stage">Next →</button>
</nav>

<script type="application/json" id="session-data"><?= sesscat_json(['id' => (int) $s['id'], 'title' => $s['title'], 'stages' => array_values($stages)]) ?></script>
