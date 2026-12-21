<?php
/* One child's report as parents will see it, with Write with AI, Edit wording, PDF, Checked and Release (26 Nov 2026). */
require __DIR__ . '/_head.php';
$tab = 'report';
require __DIR__ . '/_childnav.php';
$base = '/player-reports/' . (int) $b['id'] . '/child/' . (int) $c['id'];
$r = $c['report'];
?>
<?php if (!$m['topics']): ?>
  <section class="card"><p>Nothing scored yet. <a href="<?= $base ?>">Score <?= e($c['first_name']) ?></a> and the report appears here.</p></section>
<?php else: ?>
  <?php if ($status['wording'] === 'stale'): ?>
    <div class="flash bad prp-stale">The scores or the class settings changed after this wording was written, so it may not match.
      <?php if ($hasKey): ?><form method="post" action="<?= $base ?>/ai" class="inline-form"><?= csrf_field() ?><button class="small">Rewrite with AI</button></form><?php endif; ?>
      <form method="post" action="<?= $base ?>/text" class="inline-form"><?= csrf_field() ?><input type="hidden" name="reset" value="1"><button class="small">Use the standard wording</button></form>
    </div>
  <?php endif; ?>
  <?php if (!empty($m['young'])): ?>
    <p class="hint prp-young">Read-aloud report: <?= e($c['first_name']) ?> is <?= (int) $m['info']['age'] ?>, so it talks to them as "you", for a parent to read to them.</p>
  <?php endif; ?>
  <div class="actions prp-report-actions">
    <?php if ($hasKey): ?>
      <form method="post" action="<?= $base ?>/ai" data-busy="Writing… (about 20 seconds)"><?= csrf_field() ?><button class="<?= $status['wording'] === 'standard' ? 'primary' : '' ?>"><?= $status['wording'] === 'standard' ? 'Write with AI' : 'Rewrite with AI' ?></button></form>
    <?php endif; ?>
    <a class="btn" href="<?= $base ?>/text">Edit wording</a>
    <a class="btn" href="<?= $base ?>/pdf" target="_blank" rel="noopener">PDF</a>
    <?php if ($status['checked']): ?>
      <form method="post" action="<?= $base ?>/check"><?= csrf_field() ?><input type="hidden" name="on" value="0"><button title="Checked <?= e(fdate($r['checked_at'], 'j M H:i')) ?>">✓ Checked · undo</button></form>
      <?php if ($status['released']): ?>
        <form method="post" action="<?= $base ?>/release" data-confirm="Take this report back? Parents won't see it until it's released again."><?= csrf_field() ?><input type="hidden" name="on" value="0"><button>With parents since <?= e(fdate($r['released_at'], 'j M')) ?> · take back</button></form>
      <?php else: ?>
        <form method="post" action="<?= $base ?>/release" data-confirm="Release <?= e($c['first_name']) ?>'s report to their parents now?"><?= csrf_field() ?><input type="hidden" name="on" value="1"><button>Release to parents</button></form>
      <?php endif; ?>
    <?php else: ?>
      <form method="post" action="<?= $base ?>/check"><?= csrf_field() ?><input type="hidden" name="on" value="1"><button class="primary">I've read it: mark as checked</button></form>
      <?php if ($nav[1]): ?><form method="post" action="<?= $base ?>/check"><?= csrf_field() ?><input type="hidden" name="on" value="1"><input type="hidden" name="go" value="next"><button>Checked, next child ›</button></form><?php endif; ?>
    <?php endif; ?>
  </div>
  <?php if (!$hasKey): ?><p class="small muted">This uses the builder's standard wording. An admin can add an AI key on <a href="/player-reports">Player reports</a> so reports can be written with AI.</p><?php endif; ?>
  <?php if ($status['released'] && !$status['checked']): ?><p class="small bad-text">This report was changed after it went to parents. They see the changes straight away. Read it again and mark it as checked.</p><?php endif; ?>
  <?php require __DIR__ . '/_preview.php'; ?>
<?php endif; ?>
