<?php
/* Top of a child's report pages: crumbs, name, status, Scores / Report tabs and previous / next child.
   Needs $b, $c, $status, $nav, $roster and $tab ('scores', 'report' or 'text'). */
[$prevId, $nextId, $pos, $count] = $nav;
$byId = [];
foreach ($roster as $r) { $byId[(int) $r['id']] = trim($r['first_name'] . ' ' . $r['last_name']); }
$base = '/player-reports/' . (int) $b['id'] . '/child/';
$suffix = $tab === 'scores' ? '' : '/report';
?>
<p class="crumbs"><a href="/player-reports">Player reports</a> › <a href="/player-reports/<?= (int) $b['id'] ?>"><?= e($b['label']) ?></a></p>
<div class="card-head prp-child-head">
  <h1><?= e(trim($c['first_name'] . ' ' . $c['last_name'])) ?> <?php $st = $status; require __DIR__ . '/_badges.php'; ?></h1>
  <nav class="prp-step" aria-label="Children in this class">
    <?php if ($prevId): ?><a class="btn small" href="<?= $base . $prevId . $suffix ?>" title="<?= e($byId[$prevId] ?? '') ?>">‹ Previous</a><?php endif; ?>
    <span class="small muted"><?= $pos ?> of <?= $count ?></span>
    <?php if ($nextId): ?><a class="btn small" href="<?= $base . $nextId . $suffix ?>" title="<?= e($byId[$nextId] ?? '') ?>">Next ›</a><?php endif; ?>
  </nav>
</div>
<nav class="tabs">
  <a href="<?= $base . (int) $c['id'] ?>" class="<?= $tab === 'scores' ? 'active' : '' ?>">Scores</a>
  <a href="<?= $base . (int) $c['id'] ?>/report" class="<?= $tab === 'report' ? 'active' : '' ?>">Report</a>
  <?php if ($c['report']): ?><a href="<?= $base . (int) $c['id'] ?>/text" class="<?= $tab === 'text' ? 'active' : '' ?>">Edit wording</a><?php endif; ?>
</nav>
