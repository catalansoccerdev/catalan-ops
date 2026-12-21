<?php
$statusLabel = ['pending' => 'Waiting for the office', 'approved' => 'Approved', 'declined' => 'Not approved', 'withdrawn' => 'Withdrawn'];
?>
<header class="cl-top">
  <div>
    <div class="cl-eyebrow">Catalan Soccer / Coaching Lab</div>
    <h1>Request <span>time off</span></h1>
  </div>
  <a class="cl-btn" href="/coach/me">&larr; My shifts</a>
</header>
<main class="cl-wrap">
  <div class="cl-card cl-hol-rules">
    <h2 class="cl-h">Before you ask</h2>
    <ul>
      <li><b>Give at least 1 month's notice</b> before the shift you want off. For a day off on <?= e(fdate(date('Y-m-d', strtotime('+1 month')), 'D j M')) ?> or later, ask today.</li>
      <li><b>Requests aren't automatically accepted.</b> The office checks we can cover your sessions first, and may say no.</li>
      <li><b>You're still on the rota until it's approved.</b> You'll see the answer here (and get a notification if reminders are on).</li>
      <li>Off sick or it's an emergency? Call or message the office straight away instead.</li>
    </ul>
  </div>

  <div class="cl-card cl-hol-box">
    <h2 class="cl-h">New request</h2>
    <form method="post" action="/coach/holiday" class="cl-hol-form"><?= csrf_field() ?>
      <div class="cl-hol-dates">
        <label>First day off<input type="date" name="starts_on" required min="<?= e(date('Y-m-d')) ?>"></label>
        <label>Last day off <small class="cl-muted">(leave blank for one day)</small><input type="date" name="ends_on" min="<?= e(date('Y-m-d')) ?>"></label>
      </div>
      <label>Reason<textarea name="reason" rows="3" maxlength="500" required placeholder="e.g. Family holiday, wedding, exams"></textarea></label>
      <p class="small cl-muted">Dates before <?= e(fdate($noticeDate, 'D j M')) ?> are less than a month away and will be marked as <b>short notice</b>.</p>
      <button class="cl-btn primary">Send request</button>
    </form>
  </div>

  <h2 class="cl-h">Your requests</h2>
  <?php if (!$requests): ?><p class="cl-muted">You haven't asked for any time off yet.</p><?php endif; ?>
  <div class="cl-list">
    <?php foreach ($requests as $r): ?>
      <div class="cl-reg cl-hol-<?= e($r['status']) ?>">
        <span class="t"><?= e(holiday_dates_label($r)) ?><?= $r['short_notice'] ? ' · <b class="cl-tag">Short notice</b>' : '' ?></span>
        <span class="m"><?= e($r['reason']) ?><?= $r['shifts_affected'] ? ' · ' . (int) $r['shifts_affected'] . ' session' . ((int) $r['shifts_affected'] === 1 ? '' : 's') . ' on the rota' : '' ?></span>
        <span class="s"><b><?= e($statusLabel[$r['status']] ?? $r['status']) ?></b><?= $r['decision_note'] ? '<br><span class="cl-muted">' . e($r['decision_note']) . '</span>' : '' ?></span>
        <?php if ($r['status'] === 'pending'): ?>
          <form method="post" action="/coach/holiday/<?= (int) $r['id'] ?>/withdraw"><?= csrf_field() ?><button class="cl-btn small">Withdraw</button></form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</main>
