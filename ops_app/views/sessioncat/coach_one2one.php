<?php
/* Coach adds a 1-1 for the office to approve (18 Dec 2026). Needs $me, $q, $matches, $requests. */
$statusLabel = ['pending' => 'Waiting for the office', 'approved' => 'Approved: on the grid and your pay', 'declined' => 'Not approved', 'withdrawn' => 'Withdrawn'];
?>
<header class="cl-top">
  <div>
    <div class="cl-eyebrow">Catalan Soccer / Coaching Lab</div>
    <h1>Add a <span>1-1</span></h1>
  </div>
  <a class="cl-btn" href="/coach/me">&larr; My shifts</a>
</header>
<main class="cl-wrap">
  <div class="cl-card cl-hol-rules">
    <h2 class="cl-h">How it works</h2>
    <ul>
      <li>Use this for a 1-1 that isn't on your shifts: one a parent booked with you directly, or one you've done that never got added.</li>
      <li><b>It isn't on your pay yet.</b> The office checks the customer, payment and invoice, then approves it. It then shows on your shifts and goes into that month's pay.</li>
      <li>You'll see the answer below (and get a notification if reminders are on).</li>
    </ul>
  </div>

  <div class="cl-card cl-hol-box">
    <h2 class="cl-h">1. Who is it with?</h2>
    <form method="get" action="/coach/one2one" class="cl-hol-form">
      <label>Search by the child's or parent's name<input name="q" value="<?= e($q) ?>" placeholder="e.g. Leo Walker"></label>
      <button class="cl-btn">Search</button>
    </form>
  </div>

  <div class="cl-card cl-hol-box">
    <h2 class="cl-h">2. The 1-1</h2>
    <form method="post" action="/coach/one2one" class="cl-hol-form"><?= csrf_field() ?>
      <?php if ($q !== '' && mb_strlen($q) < 3): ?><p class="cl-muted">Type at least 3 letters to search.</p><?php endif; ?>
      <?php if ($matches): ?>
        <fieldset class="cl-o2o-pick"><legend>Pick the child</legend>
          <?php foreach ($matches as $m): ?>
            <label class="cl-o2o-opt"><input type="radio" name="child" value="<?= (int) $m['family_id'] ?>:<?= (int) $m['child_id'] ?>"<?= count($matches) === 1 ? ' checked' : '' ?>> <span><b><?= e(trim($m['first_name'] . ' ' . $m['last_name'])) ?></b> <span class="cl-muted">· <?= e($m['family']) ?></span></span></label>
          <?php endforeach; ?>
          <label class="cl-o2o-opt"><input type="radio" name="child" value=""> <span>Not in the list: I'll type their details below</span></label>
        </fieldset>
      <?php elseif (mb_strlen($q) >= 3): ?>
        <p class="cl-muted">Nobody found for "<?= e($q) ?>". Type their details below.</p>
      <?php endif; ?>
      <div class="cl-o2o-typed">
        <p class="small cl-muted"><?= $matches ? 'Only if they\'re not in the list above:' : 'Can\'t find them, or new to Catalan?' ?> type the details and the office will match them up.</p>
        <label>Child's name<input name="child_name" maxlength="120"></label>
        <label>Parent's name<input name="parent_name" maxlength="120"></label>
        <label>Parent's phone<input name="parent_phone" maxlength="40" inputmode="tel"></label>
      </div>
      <div class="cl-hol-dates">
        <label>Date<input type="date" name="session_date" required value="<?= e(date('Y-m-d')) ?>"></label>
        <label>Starts<input type="time" name="start_time" required></label>
        <label>Ends <small class="cl-muted">(blank = 1 hour)</small><input type="time" name="end_time"></label>
      </div>
      <label>Note for the office <small class="cl-muted">(optional)</small><textarea name="note" rows="2" maxlength="500" placeholder="e.g. Parent texted me directly; they said they'd pay Catalan by card"></textarea></label>
      <button class="cl-btn primary">Send to the office</button>
    </form>
  </div>

  <h2 class="cl-h">Your 1-1 requests</h2>
  <?php if (!$requests): ?><p class="cl-muted">You haven't added any yet.</p><?php endif; ?>
  <div class="cl-list">
    <?php foreach ($requests as $r): ?>
      <div class="cl-reg cl-hol-<?= e($r['status']) ?>">
        <span class="t"><?= e(fdate($r['session_date'], 'D j M Y')) ?> · <?= e(o2o_hours($r['start_time'], $r['end_time'])) ?></span>
        <span class="m"><?= e(o2oreq_who($r)) ?><?= $r['note'] ? ' · ' . e($r['note']) : '' ?></span>
        <span class="s"><b><?= e($statusLabel[$r['status']] ?? $r['status']) ?></b><?= $r['decision_note'] ? '<br><span class="cl-muted">' . e($r['decision_note']) . '</span>' : '' ?></span>
        <?php if ($r['status'] === 'pending'): ?>
          <form method="post" action="/coach/one2one/<?= (int) $r['id'] ?>/withdraw"><?= csrf_field() ?><button class="cl-btn small">Withdraw</button></form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</main>
