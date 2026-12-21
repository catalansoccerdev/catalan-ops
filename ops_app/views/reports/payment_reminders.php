<?php require __DIR__ . '/_tabs.php'; ?>
<?php $kinds = ['card' => '💳 Card scheduled', 'rc' => '💳 Monthly card', 'cash' => '💷 Cash in person']; ?>
<h1>Payment reminders</h1>
<p class="muted">The day before a payment is due, parents get a reminder email at <?= PAYREM_HOUR ?>am: card payments scheduled on an invoice, recurring card families (their monthly card day) who still owe, and sales logged as "Paying cash in person" with a due date. Each reminder goes once, and a note is added to the family.</p>

<section class="card">
  <div class="card-head"><h2>Automatic emails are <?= $on ? '<span class="badge good">On</span>' : '<span class="badge bad">Off</span>' ?></h2></div>
  <?php if (Auth::isAdmin()): ?>
  <form method="post" action="/reports/payment-reminders" class="inline-form"><?= csrf_field() ?>
    <?php if ($on): ?><button name="action" value="off">Turn off</button><?php else: ?><button class="primary" name="action" value="on">Turn on</button><?php endif; ?>
  </form>
  <?php endif; ?>
</section>

<section class="card">
  <div class="card-head"><h2>Due <?= e(fdate($day, 'l j M Y')) ?></h2><span class="muted"><?= count($items) ?></span></div>
  <form method="get" action="/reports/payment-reminders" class="inline-form">
    <label>Payments due on <input type="date" name="day" value="<?= e($day) ?>"></label> <button>Show</button>
    <?php if ($day !== $tomorrow): ?><a href="/reports/payment-reminders">Back to tomorrow</a><?php endif; ?>
  </form>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Type</th><th>Family</th><th>Child</th><th class="num">Amount</th><th>Email</th><th>Reminder</th></tr></thead>
    <?php foreach ($items as $it): ?>
      <tr>
        <td class="nowrap"><?= e($kinds[$it['kind']]) ?></td>
        <td><a href="/families/<?= (int) $it['family_id'] ?>"><?= e($it['name']) ?></a><?= $it['class'] ? '<div class="small muted">' . e($it['class']) . '</div>' : '' ?></td>
        <td><?= e($it['child']) ?></td>
        <td class="num"><?= $it['amount'] !== null ? money($it['amount']) : '<span class="muted small">monthly</span>' ?></td>
        <td><?= $it['email'] !== '' ? e($it['email']) : '<span class="badge bad">No email</span>' ?></td>
        <td class="nowrap"><?= $it['sent'] ? '<span class="badge good">Sent ' . e(fdate($it['sent'], 'j M H:i')) . '</span>' : '<span class="muted small">Not sent yet</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$items): ?><tr><td colspan="6" class="muted">No card or cash payments due that day.</td></tr><?php endif; ?>
  </table>
  </div>
  <?php if ($items && Auth::isAdmin() && $day >= date('Y-m-d')): ?>
  <form method="post" action="/reports/payment-reminders" class="inline-form" data-confirm="Email the parents above now? (Anyone already sent a reminder for this date is skipped.)"><?= csrf_field() ?>
    <input type="hidden" name="day" value="<?= e($day) ?>">
    <button name="action" value="send">Send these reminders now</button>
    <span class="small muted">Normally they go automatically at <?= PAYREM_HOUR ?>am the day before.</span>
  </form>
  <?php endif; ?>
</section>

<?php if ($preview): ?>
<section class="card">
  <h2>What parents receive</h2>
  <?php foreach ($preview as $k => [$subject, $body]): ?>
    <details><summary><?= e($kinds[$k]) ?>: <b><?= e($subject) ?></b></summary><pre class="closedown"><?= e($body) ?></pre></details>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<section class="card">
  <h2>Recently sent</h2>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Sent</th><th>Type</th><th>Family</th><th>Due</th><th class="num">Amount</th><th>Email</th></tr></thead>
    <?php foreach ($log as $l): ?>
      <tr>
        <td class="nowrap"><?= e(fdate($l['sent_at'], 'j M H:i')) ?></td>
        <td class="nowrap"><?= e($kinds[$l['kind']] ?? $l['kind']) ?></td>
        <td><?php if ($l['family_id']): ?><a href="/families/<?= (int) $l['family_id'] ?>"><?= e($l['name'] ?? '') ?></a><?php endif; ?></td>
        <td class="nowrap"><?= e(fdate($l['due_on'])) ?></td>
        <td class="num"><?= $l['amount'] !== null ? money($l['amount']) : '' ?></td>
        <td><?= (int) $l['ok'] ? e($l['email']) : '<span class="badge bad">' . ($l['email'] ? 'Failed' : 'No email') . '</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$log): ?><tr><td colspan="6" class="muted">No reminders sent yet.</td></tr><?php endif; ?>
  </table>
  </div>
</section>