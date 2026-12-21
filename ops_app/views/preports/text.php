<?php
/* Edit the report's wording, part by part (26 Nov 2026). The coach's note and the home challenge are set on the Scores tab. */
require __DIR__ . '/_head.php';
$tab = 'text';
require __DIR__ . '/_childnav.php';
$base = '/player-reports/' . (int) $b['id'] . '/child/' . (int) $c['id'];
?>
<form method="post" action="<?= $base ?>/text" class="card stack prp-text">
  <?= csrf_field() ?>
  <p class="small muted">Change anything that doesn't sound right. Scores, observations, the coach's note and the home challenge are on the Scores tab.</p>
  <label>Introduction<textarea name="intro" rows="4"><?= e($parts['intro']) ?></textarea></label>
  <label>Effort &amp; attitude<textarea name="effort" rows="4"><?= e($parts['effort']) ?></textarea></label>
  <?php foreach ($parts['topics'] as $t => $labels): ?>
    <?php foreach ($labels as $label => $v): ?>
      <label><?= e($t) ?>: <?= e(strtolower($label)) ?><textarea name="part[<?= e($t) ?>][<?= e($label) ?>]" rows="4"><?= e($v) ?></textarea></label>
    <?php endforeach; ?>
  <?php endforeach; ?>
  <label><?= e($m['final']['label']) ?><textarea name="final" rows="4"><?= e($parts['final']) ?></textarea></label>
  <div class="actions"><button class="primary">Save wording</button> <a class="btn" href="<?= $base ?>/report">Cancel</a></div>
</form>
<?php if ($c['report']['text']): ?>
  <form method="post" action="<?= $base ?>/text" data-confirm="Throw away the AI or edited wording and go back to the builder's standard wording?"><?= csrf_field() ?><input type="hidden" name="reset" value="1"><button class="small">Go back to the standard wording</button></form>
<?php endif; ?>
