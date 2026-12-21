<?php
$stateLabel = ['done' => 'Submitted', 'off' => 'Didn\'t run', 'todo' => 'To do'];
$isToday = $date === $today;
?>
<header class="cl-top">
  <div>
    <div class="cl-eyebrow">Catalan Soccer / Coaching Lab</div>
    <h1>Class <span>registers</span></h1>
  </div>
  <form class="cl-datepick" method="get" action="/coach/registers">
    <label for="reg-date">Date</label>
    <input id="reg-date" type="date" name="date" value="<?= e($date) ?>" max="<?= e($today) ?>" min="<?= e(date('Y-m-d', strtotime('-' . CREG_DAYS . ' days'))) ?>">
    <button class="cl-btn">Show</button>
  </form>
</header>

<main class="cl-wrap">
  <h2 class="cl-h"><?= $isToday ? 'Today' : e(fdate($date, 'l')) ?> <span><?= e(fdate($date, 'j F Y')) ?></span></h2>
  <?php if (!$classes): ?><p class="cl-muted">No classes on <?= $isToday ? 'today' : e(fdate($date, 'l j M')) ?>.</p><?php endif; ?>
  <div class="cl-list">
    <?php foreach ($classes as $c): ?>
      <a class="cl-reg <?= e($c['state']) ?>" href="/coach/registers/<?= (int) $c['id'] ?>?date=<?= e($date) ?>">
        <span class="t"><?= e($c['name']) ?></span>
        <span class="m"><?= (int) $c['enrolled'] ?> enrolled<?= $c['coaches'] ? ' · ' . e($c['coaches']) : '' ?></span>
        <span class="s">
          <?php if ($c['state'] === 'done'): ?><b class="cl-tag good">Submitted</b> <?= (int) $c['present'] ?> here<?= $c['coach_name'] ? ' · by ' . e($c['coach_name']) : ($c['source'] === 'ops' ? ' · by the office' : '') ?>
          <?php elseif ($c['state'] === 'off'): ?><b class="cl-tag">Didn't run</b> <?= e($c['no_session_reason'] ?? '') ?>
          <?php else: ?><b class="cl-tag todo">Take register →</b><?php endif; ?>
        </span>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if ($outstanding): ?>
    <h2 class="cl-h">Still to submit <span>last <?= CREG_DAYS ?> days</span></h2>
    <div class="cl-list">
      <?php foreach ($outstanding as $d => $rows): ?>
        <?php foreach ($rows as $c): ?>
          <a class="cl-reg todo" href="/coach/registers/<?= (int) $c['id'] ?>?date=<?= e($d) ?>">
            <span class="t"><?= e($c['name']) ?></span>
            <span class="m"><?= e(fdate($d, 'l j M')) ?> · <?= (int) $c['enrolled'] ?> enrolled<?= $c['coaches'] ? ' · ' . e($c['coaches']) : '' ?></span>
            <span class="s"><b class="cl-tag todo">Submit late →</b></span>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <p class="cl-muted small cl-foot">All caught up: no older registers waiting.</p>
  <?php endif; ?>
</main>
