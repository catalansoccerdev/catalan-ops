<?php
/* Today + next 7 days with check-in, at the top of My shifts (3 Nov 2026). Needs $me. */
$ckToday = date('Y-m-d');
$ckList = function_exists('coach_day_shifts_between') ? coach_day_shifts_between((int) $me['id'], $ckToday, date('Y-m-d', strtotime('+7 days'))) : [];
$ckTodays = array_values(array_filter($ckList, fn($s) => $s['shift_date'] === $ckToday));
$ckLater = array_values(array_filter($ckList, fn($s) => $s['shift_date'] > $ckToday));
$ckPending = array_filter($ckTodays, fn($s) => empty($s['checked_in_at']));
$ckDone = array_filter(array_column($ckTodays, 'checked_in_at'));
?>
<div class="cl-card cl-checkin">
  <h2 class="cl-h">Today, <?= e(date('l j F')) ?></h2>
  <?php if (($_GET['checked'] ?? '') === '1'): ?><p><b>&#10003; Thanks, you're checked in.</b></p><?php endif; ?>
  <?php if (!$ckTodays): ?>
    <p class="cl-muted">You're not on the rota today.</p>
  <?php else: ?>
    <div class="cl-list">
      <?php foreach ($ckTodays as $s): ?>
        <div class="cl-reg<?= empty($s['checked_in_at']) ? '' : ' done' ?>">
          <span class="t"><?= e(time_label($s['start_time'])) ?><?= $s['pitch'] !== '' ? ' · Pitch ' . e($s['pitch']) : '' ?></span>
          <span class="m"><?= e($s['class_name'] ?? '') ?> · <?= e($s['role_label'] ?? ($s['role'] === 'lead' ? 'Lead' : 'Assistant')) ?><?= $s['note'] ? ' · ' . e($s['note']) : '' ?></span>
          <span class="s"><?= empty($s['checked_in_at']) ? '' : '&#10003; ' . e(date('H:i', strtotime($s['checked_in_at']))) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if (!empty($me['checkin_exempt'])): ?>
      <p class="cl-muted">You don't need to check in. <a href="/coach/rota">See the grid</a></p>
    <?php elseif ($ckPending): ?>
      <form method="post" action="/coach/me/checkin"><?= csrf_field() ?>
        <button class="cl-btn primary">&#10003; Check in: I've seen the grid and I'm working today</button></form>
      <p class="small cl-muted">Can't make it? Tell the office straight away so your sessions can be covered.</p>
    <?php else: ?>
      <p><b>&#10003; Checked in<?= $ckDone ? ' at ' . e(date('H:i', strtotime(min($ckDone)))) : '' ?>.</b> <a href="/coach/rota">See the grid</a></p>
    <?php endif; ?>
  <?php endif; ?>
  <h2 class="cl-h">Next 7 days</h2>
  <?php if (!$ckLater): ?><p class="cl-muted">Nothing on the published rota for you in the next 7 days.</p><?php else: ?>
    <div class="cl-list">
      <?php foreach ($ckLater as $s): ?>
        <div class="cl-reg"><span class="t"><?= e(fdate($s['shift_date'], 'D j M')) ?> · <?= e(time_label($s['start_time'])) ?><?= $s['pitch'] !== '' ? ' · Pitch ' . e($s['pitch']) : '' ?></span>
          <span class="m"><?= e($s['class_name'] ?? '') ?> · <?= e($s['role_label'] ?? ($s['role'] === 'lead' ? 'Lead' : 'Assistant')) ?><?= $s['note'] ? ' · ' . e($s['note']) : '' ?></span></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
