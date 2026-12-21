<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Sales closedown</h1>
<p class="muted">Emailed automatically to <b><?= e($to) ?></b> at 4pm every day. Figures come from the Sales log: today's and this week's conversions, what was collected and invoiced, the ages of today's new members, and the class totals.<?= $last ? ' Last sent for ' . e(fdate($last)) . '.' : '' ?></p>
<section class="card">
  <form method="get" action="/reports/sales-closedown" class="inline-form">
    <label>Day <input type="date" name="day" value="<?= e($day) ?>" max="<?= date('Y-m-d') ?>"></label>
    <button>Show</button>
  </form>
  <pre class="closedown"><?= e($text) ?></pre>
  <form method="post" action="/reports/sales-closedown" class="inline-form"><?= csrf_field() ?>
    <input type="hidden" name="day" value="<?= e($day) ?>">
    <label>Send to <input type="email" name="to" value="<?= e($to) ?>" size="28"></label>
    <button class="primary">Send this now</button>
  </form>
</section>
