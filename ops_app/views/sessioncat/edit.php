<?php
$v = fn($f) => @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . $f) ?: 1;
$ages = sesscat_ages();
$picked = sesscat_age_list($session['age_groups'] ?? '');
$id = $session['id'] ?? null;
?>
<link rel="stylesheet" href="/assets/session-editor.css?v=<?= $v('/assets/session-editor.css') ?>">
<script src="/assets/pitch.js?v=<?= $v('/assets/pitch.js') ?>" defer></script>
<script src="/assets/session-editor.js?v=<?= $v('/assets/session-editor.js') ?>" defer></script>

<p class="crumbs"><a href="/plans">Sessions</a> › <?= $id ? e($session['title']) : 'New session' ?></p>
<div class="card-head">
  <h1><?= $id ? 'Edit session' : 'New session' ?></h1>
  <?php if ($id): ?>
  <div class="actions">
    <a class="btn" href="/coach/sessions/<?= (int) $id ?>">View as coach</a>
    <a class="btn" href="/coach/sessions/<?= (int) $id ?>/print" target="_blank" rel="noopener">Download PDF</a> <a class="btn" href="/plans/<?= (int) $id ?>/export">Download JSON</a>
    <form method="post" action="/plans/<?= (int) $id ?>/copy"><?= csrf_field() ?><button>Copy</button></form>
    <details class="confirm"><summary>Delete</summary>
      <form method="post" action="/plans/<?= (int) $id ?>/delete"><?= csrf_field() ?><span>Delete this session and all its stages?</span> <button class="danger small">Delete</button></form>
    </details>
  </div>
  <?php endif; ?>
</div>

<?php if ($errors): ?><div class="flash bad"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>

<form method="post" action="<?= $id ? '/plans/' . (int) $id : '/plans' ?>" id="session-form" class="se-form">
  <?= csrf_field() ?>
  <input type="hidden" name="stages_json" id="stages-json" value="">
  <input type="hidden" name="then" id="then" value="">

  <section class="card">
    <h2>Session details</h2>
    <div class="se-grid">
      <label class="se-wide">Title <input name="title" value="<?= e($session['title'] ?? '') ?>" maxlength="150" required placeholder="Passing &amp; Dribbling"></label>
      <label class="se-wide">Subtitle (shows in gold) <input name="subtitle" value="<?= e($session['subtitle'] ?? '') ?>" maxlength="150" placeholder="Rice, Saka &amp; Bellingham"></label>
      <label>Topic
        <select name="topic_id">
          <option value="">Choose…</option>
          <?php foreach ($topics as $t): ?><option value="<?= (int) $t['id'] ?>" <?= (int) ($session['topic_id'] ?? 0) === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>…or a new topic <input name="new_topic" maxlength="80" placeholder="e.g. Finishing"></label>
      <?php if (function_exists('sesscat_links_ready') && sesscat_links_ready()): $alsoIds = sesscat_also_ids((int) ($session['id'] ?? 0)); ?>
      <fieldset class="se-ages se-wide">
        <legend>Also show in these topics</legend>
        <input type="hidden" name="also_topics_present" value="1">
        <?php foreach ($topics as $t): if (($t['kind'] ?? 'session') !== 'session') continue; ?>
          <label class="inline"><input type="checkbox" name="also_topics[]" value="<?= (int) $t['id'] ?>" <?= in_array((int) $t['id'], $alsoIds, true) ? 'checked' : '' ?>> <?= e($t['name']) ?></label>
        <?php endforeach; ?>
      </fieldset>
      <?php endif; ?>
      <fieldset class="se-ages se-wide">
        <legend>Age groups</legend>
        <?php foreach ($ages as $k => $g): ?>
          <label class="inline"><input type="checkbox" name="age_groups[]" value="<?= e($k) ?>" <?= in_array($k, $picked, true) ? 'checked' : '' ?>> <?= e($g['label']) ?> <span class="muted"><?= e($g['ages']) ?></span></label>
        <?php endforeach; ?>
      </fieldset>
      <label>Ages shown to coaches <input name="ages_label" value="<?= e($session['ages_label'] ?? '') ?>" maxlength="40" placeholder="6–13"></label>
      <label>Total minutes <input name="minutes" type="number" min="0" max="600" value="<?= e($session['minutes'] ?? '') ?>" placeholder="Adds up the stages if blank"></label>
      <label>Players <input name="players" value="<?= e($session['players'] ?? '') ?>" maxlength="40" placeholder="14"></label>
      <label>Area <input name="area" value="<?= e($session['area'] ?? '') ?>" maxlength="60" placeholder="20 × 25m"></label>
      <label class="se-wide">Equipment <input name="equipment" value="<?= e($session['equipment'] ?? '') ?>" maxlength="255" placeholder="Balls, 12 gate poles, bibs ×7, 4 cones"></label>
      <label class="se-wide">Summary (what the session is for) <textarea name="summary" rows="2" maxlength="3000"><?= e($session['summary'] ?? '') ?></textarea></label>
      <label class="se-wide">YouTube video (technique guides) <input name="video_url" value="<?= e($session['video_url'] ?? '') ?>" maxlength="255" placeholder="https://www.youtube.com/watch?v=…"></label>
    </div>
  </section>

  <section class="card gap-top">
    <div class="card-head"><h2>Stages and diagrams</h2><span class="muted small">Each stage is one progression. Coaches step through them in order.</span></div>
    <noscript><p class="flash bad">The stage editor needs JavaScript switched on.</p></noscript>
    <div id="stage-editor"></div>
  </section>

  <div class="se-save card gap-top">
    <label class="inline"><input type="radio" name="status" value="draft" <?= ($session['status'] ?? 'draft') !== 'published' ? 'checked' : '' ?>> Draft (only staff can see it)</label>
    <label class="inline"><input type="radio" name="status" value="published" <?= ($session['status'] ?? '') === 'published' ? 'checked' : '' ?>> Published (coaches can see it)</label>
    <span class="se-spacer"></span>
    <button class="primary big" type="submit">Save session</button>
    <button type="submit" data-then="view">Save and view as coach</button>
  </div>
</form>

<script type="application/json" id="stages-data"><?= sesscat_json(array_values($stages)) ?></script>
