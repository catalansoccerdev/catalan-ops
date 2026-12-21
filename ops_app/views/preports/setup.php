<?php /* Start a class's player reports (26 Nov 2026). */ require __DIR__ . '/_head.php'; ?>
<p class="crumbs"><a href="/player-reports">Player reports</a> › <a href="/classes/<?= (int) $class['id'] ?>"><?= e($class['name']) ?></a></p>
<h1>Start player reports <span class="badge"><?= e($term) ?></span></h1>
<form method="post" action="/player-reports/class/<?= (int) $class['id'] ?>" class="card stack">
  <?= csrf_field() ?>
  <p><?= (int) $inClass ?> child<?= $inClass === 1 ? '' : 'ren' ?> in this class (trials aren't included). Names, ages and boy/girl come from Ops.</p>
  <?php require __DIR__ . '/_settings.php'; ?>
  <div class="actions"><button class="primary">Start reports</button></div>
</form>
