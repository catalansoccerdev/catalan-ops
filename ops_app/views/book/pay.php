<h1>Reserve your place</h1>
<div class="bk-card">
  <table class="bk-summary">
    <?php foreach ($kids as $k): ?>
      <tr><td><b><?= e($k['first_name']) ?></b></td><td><?= e($classes[$k['id']] ?? '') ?><br><small>First session <?= e(date('l j F', strtotime($k['first_session']))) ?></small></td><td class="bk-num"><?= money($b['fee']) ?></td></tr>
    <?php endforeach; ?>
    <tr class="bk-total"><td colspan="2">Booking fee, held on your card</td><td class="bk-num"><?= money($total) ?></td></tr>
  </table>
  <p>We won't take the money yet: it's held on your card until we confirm your booking, usually within 24 hours. Once confirmed, the booking fee comes off the term fee
    and a member of our team will be in touch to arrange the remaining amount owed and to set up your payments.</p>
</div>
<?php if ($error): ?>
  <div class="bk-error"><?= e($error) ?></div>
<?php else: ?>
  <p><a class="bk-btn" href="<?= e($url) ?>">Continue to secure card payment</a></p>
  <p class="bk-small">Card payments are handled by Stripe. We hold your place for 30 minutes while you pay.</p>
<?php endif; ?>
<p><a href="/book/classes?ref=<?= e($b['ref']) ?>">Change class</a></p>
