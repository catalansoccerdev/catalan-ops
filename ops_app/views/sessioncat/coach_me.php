<?php
$prev = date('Y-m', strtotime("$month-01 -1 month"));
$next = date('Y-m', strtotime("$month-01 +1 month"));
$paid = $me['pay_type'] === 'freelance';
?>
<header class="cl-top"><meta charset="utf-8">
  <div>
    <div class="cl-eyebrow">Catalan Soccer / Coaching Lab</div>
    <h1><?= e($me['name']) ?> <span>shifts</span></h1>
  </div>
  <form class="cl-datepick" method="get" action="/coach/me">
    <a class="cl-btn" href="/coach/me?m=<?= e($prev) ?>">&larr;</a>
    <span><?= e(date('F Y', strtotime("$month-01"))) ?></span>
    <a class="cl-btn" href="/coach/me?m=<?= e($next) ?>">&rarr;</a>
    <?php if ($paid && isset($forecast)): $isPast = $month < date('Y-m'); $isNow = $month === date('Y-m'); ?>
    <span class="cl-forecast">
      <?php if ($isNow): ?><span><small>So far</small><b><?= e(money((float) $soFar)) ?></b></span><?php endif; ?>
      <span><small><?= $isPast ? 'Month total' : 'Forecast' ?></small><b><?= e(money((float) $forecast)) ?></b></span>
      <?php if (!$isPast && $estWeeks > 0): ?><small class="cl-muted">incl. estimate for <?= e(rtrim(rtrim(number_format($estWeeks, 1), '0'), '.')) ?> week<?= $estWeeks > 1 ? 's' : '' ?> not on the rota yet</small><?php endif; ?>
    </span>
    <?php endif; ?>
  </form>
</header>
<main class="cl-wrap">
  <?php require __DIR__ . '/_checkin.php'; ?>
  <?php require __DIR__ . '/_push.php'; ?>
  <?php require __DIR__ . '/_holiday_link.php'; ?>
  <?php require __DIR__ . '/_o2o_link.php'; ?>
  <div class="cl-card">
    <b><?= (int) $count ?> sessions</b> in <?= e(date('F', strtotime("$month-01"))) ?> (<?= (int) $lead ?> leading, <?= (int) ($count - $lead) ?> assisting)
    <?php if ($paid): ?><br>Your invoice for <?= e(date('F', strtotime("$month-01"))) ?> should be <b><?= e(money($pay)) ?></b>, the total of the sessions<?= !empty($extras) ? ' and extra payments' : '' ?> below.<?php endif; ?>
  </div>
  <?php require __DIR__ . '/_invoice_stale.php'; ?>
  <?php if ($paid && ($count || !empty($extras))): ?>
  <details class="cl-invoice">
    <summary class="cl-btn primary">Create invoice for <?= e(date('F Y', strtotime("$month-01"))) ?> (PDF)</summary>
    <form method="post" action="/coach/me/invoice" class="cl-invoice-form" data-invoice-save><?= csrf_field() ?><input type="hidden" name="m" value="<?= e($month) ?>">
      <label>Your address (optional)<textarea name="address" rows="3" maxlength="300"></textarea></label>
      <label>Payment details (optional, e.g. bank and account to pay)<textarea name="pay_details" rows="2" maxlength="300"></textarea></label>
      <p class="small cl-muted">These go on the PDF only and aren't saved. The invoice lists every session on the rota for you this month (not the ones you were off for) plus any extra payments, and the total is recorded with the office.</p>
      <button class="cl-btn primary" data-invoice-go>Download invoice</button>
      <p class="small cl-muted" data-invoice-msg hidden></p>
      <div class="cl-inv-ready" data-invoice-ready hidden>
        <button type="button" class="cl-btn primary" data-invoice-share>Save or send the PDF</button>
        <a class="cl-btn" data-invoice-dl href="#" download>Download</a>
      </div>
    </form>
  </details>
  <p class="small cl-muted">Invoicing for last month? Use the &larr; arrow above to go back a month first.</p>
  <?php endif; ?>
  <?php if (!empty($extras)): ?>
  <h2 class="cl-h">Extra payments</h2>
  <div class="cl-list">
    <?php foreach ($extras as $x): ?>
      <div class="cl-reg done"><span class="t"><?= e(fdate($x['paid_for'], 'D j M')) ?> · <?= e(STAFF_EXTRA_KINDS[$x['kind']] ?? 'Other') ?></span>
        <span class="m"><?= e((string) $x['description']) ?></span><?php if ($paid): ?><span class="s"><?= e(money((float) $x['amount'])) ?></span><?php endif; ?></div>
    <?php endforeach; ?>
  </div>
  <h2 class="cl-h">Sessions</h2>
  <?php endif; ?>
  <?php if (!$shifts): ?><p class="cl-muted">No sessions on the rota for you this month.</p><?php endif; ?>
  <div class="cl-list">
    <?php foreach ($shifts as $r): $off = $r['status'] === 'absent'; ?>
      <div class="cl-reg<?= $off ? ' off' : '' ?>">
        <span class="t"><?= e(fdate($r['shift_date'], 'D j M')) ?> · <?= e(time_label($r['start_time'])) ?><?= $r['pitch'] !== '' ? ' · Pitch ' . e($r['pitch']) : '' ?></span>
        <span class="m"><?= e($r['class_name'] ?? '') ?> · <?= $r['role'] === 'lead' ? 'Lead' : 'Assistant' ?><?= $r['note'] ? ' · ' . e($r['note']) : '' ?></span>
        <span class="s"><?= $off ? '<b class="cl-tag">Off, not paid</b>' : ($paid ? e($r['rate'] === null ? 'rate to be confirmed' : money($r['rate'])) : '') ?></span>
      </div>
    <?php endforeach; ?>
  </div>
  <form method="post" action="/coach/me/out"><?= csrf_field() ?><button class="cl-btn">Sign out of My shifts</button></form>
</main>
