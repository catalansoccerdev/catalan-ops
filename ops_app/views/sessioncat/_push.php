<?php
/* Check-in reminders on this phone (5 Nov 2026). JS: /assets/coachpush.js. Needs $me. */
if (function_exists('coach_push_vapid') && empty($me['checkin_exempt'])):
    $pushKey = coach_push_vapid()['public'];
    $pushPhones = coach_push_count((int) $me['id']);
?>
<div class="cl-card cl-push" id="push-card" data-key="<?= e($pushKey) ?>">
  <h2 class="cl-h">&#128276; Check-in reminders</h2>
  <p data-push-msg>Get a reminder on this phone when you're on the rota and haven't checked in.</p>
  <p class="small cl-muted">On rota days we remind you at 9:30am, and again 2 hours before your session if you still haven't checked in. For early starts (before 9:30) it's 7:30pm the night before and 7:30am on the day.<?= $pushPhones ? ' Reminders are on for ' . $pushPhones . ' phone' . ($pushPhones === 1 ? '' : 's') . '.' : '' ?></p>
  <form id="push-form"><?= csrf_field() ?></form>
  <button type="button" class="cl-btn primary" data-push-on hidden>Turn on reminders</button>
  <button type="button" class="cl-btn" data-push-test hidden>Send me a test</button>
  <button type="button" class="cl-btn" data-push-off hidden>Turn off on this phone</button>
</div>
<?php endif; ?>
