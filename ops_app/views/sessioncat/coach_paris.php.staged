<?php /* Paris 2027 in the coach area (6 Nov 2026). Needs $sessions, $plans, $show, $mineCount, $allCount, $role, $start, $end. */ ?>
<header class="cl-top">
  <div>
    <h1>Paris 2027</h1>
    <p class="cl-muted"><?= $role ? 'You\'re on the Paris roster as ' . e($role) . '.' : 'Paris 2027 sessions.' ?>
      <?php if ($start): ?> <?= e(fdate($start, 'D j M')) ?><?= $end ? '–' . e(fdate($end, 'D j M Y')) : '' ?><?php endif; ?></p>
  </div>
</header>

<main class="cl-wrap">
  <nav class="cl-chips" aria-label="Which sessions">
    <a href="/coach/paris?show=mine" class="<?= $show === 'mine' ? 'on' : '' ?>">My sessions <small><?= (int) $mineCount ?></small></a>
    <a href="/coach/paris?show=all" class="<?= $show === 'all' ? 'on' : '' ?>">Full schedule <small><?= (int) $allCount ?></small></a>
    <a href="#plans">Session plans <small><?= count($plans) ?></small></a>
  </nav>

  <?php if (!$sessions): ?>
    <div class="cl-card paris-sess"><p class="cl-muted"><?= $show === 'mine' ? 'You haven\'t been put on any Paris sessions yet.' : 'No Paris sessions on the schedule yet.' ?></p></div>
  <?php endif; ?>

  <?php $day = null; foreach ($sessions as $s): ?>
    <?php if ($s['day'] !== $day): $day = $s['day']; ?><h2 class="cl-h"><?= e(fdate($day, 'l j F')) ?></h2><?php endif; ?>
    <div class="cl-card paris-sess<?= $s['mine'] ? ' mine' : '' ?>">
      <div class="paris-sess-top">
        <b class="paris-time"><?= e(paris_t($s['start_time'])) ?><?= $s['end_time'] ? '–' . e(paris_t($s['end_time'])) : '' ?></b>
        <span class="paris-team"><?= e($s['team'] ?: 'All teams') ?></span>
        <?php if ($s['mine']): ?><span class="paris-you">You</span><?php endif; ?>
      </div>
      <p class="paris-where"><?= e($s['school'] ?: '') ?><?= $s['school'] && $s['children'] ? ' · ' . (int) $s['children'] . ' children' : '' ?><?= $s['venue'] ? ($s['school'] ? ' · ' : '') . e($s['venue']) : '' ?></p>
      <?php if ($s['coach_names']): ?><p class="cl-muted small">Coaches: <?= e($s['coach_names']) ?></p><?php endif; ?>
      <?php if ($s['notes']): ?><p class="small"><?= e($s['notes']) ?></p><?php endif; ?>
      <?php if ($s['plan_id'] && ($s['plan_status'] ?? '') === 'published'): ?>
        <a class="cl-btn primary" href="/coach/sessions/<?= (int) $s['plan_id'] ?>">Open the session plan: <?= e($s['plan_title']) ?></a>
      <?php elseif ($s['plan_id']): ?>
        <p class="cl-muted small">Session plan coming soon.</p>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>

  <h2 class="cl-h" id="plans">Paris session plans</h2>
  <?php if (!$plans): ?>
    <p class="cl-muted">No Paris session plans published yet.</p>
  <?php else: ?>
    <div class="cl-list">
      <?php foreach ($plans as $p): ?>
        <a class="cl-sess" href="/coach/sessions/<?= (int) $p['id'] ?>">
          <span class="t"><?= e($p['title']) ?><?php if ($p['subtitle']): ?> <em><?= e($p['subtitle']) ?></em><?php endif; ?></span>
          <?php if ($p['summary']): ?><span class="d"><?= e(mb_strimwidth($p['summary'], 0, 140, '…')) ?></span><?php endif; ?>
          <span class="m"><?= (int) $p['stage_count'] ?> stages<?= $p['minutes'] ? ' · ' . (int) $p['minutes'] . ' mins' : '' ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>
