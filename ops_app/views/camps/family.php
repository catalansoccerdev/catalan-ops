<div class="cc cc-page cc-skin"><?php /* Catalan Camps look (5 Nov 2026): assets/camp.css */ ?>
<?php $credit = (float) $family['camp_credit']; $owedTotal = array_sum(array_column($owing, 'owed')); $owedCash = array_sum(array_column($owing, 'owed_cash')); ?>
<p class="crumbs"><a href="/camps">Camps</a> · <a href="/families/<?= (int) $family['id'] ?>"><?= e($family['name']) ?></a></p>
<div class="card-head"><h1>Camp account: <?= e($family['name']) ?></h1>
  <div class="row">
    <?php if ($backDay !== ''): ?><a class="btn" href="/camps/register?day=<?= e($backDay) ?>">← Register: <?= fdate($backDay, 'D j M') ?></a><?php endif; ?>
    <?php if ($backCamp): ?><a class="btn" href="/camps/<?= (int) $backCamp['id'] ?>">← <?= e($backCamp['title']) ?></a><?php endif; ?>
  </div></div>
<?php $cfText = function_exists('camp_confirm_text') ? camp_confirm_text($family) : null; $cfTo = (string) ($family['email'] ?: $family['email2']); ?>
<section class="card camp-confirm">
  <div class="card-head"><h2>Booking confirmation</h2>
    <?php if ($cfText !== null && $cfTo !== ''): ?>
      <form method="post" action="/families/<?= (int) $family['id'] ?>/camp-email" class="inline-form" data-confirm="Email the camp confirmation to <?= e($cfTo) ?>?"><?= csrf_field() ?><button class="primary">&#9993; Email confirmation to parent</button></form>
    <?php endif; ?>
  </div>
  <?php if ($cfText === null): ?><p class="small muted">No upcoming camp days to confirm.</p>
  <?php elseif ($cfTo === ''): ?><p class="small bad-text">No email address on this family, so a confirmation can't be sent.</p>
  <?php else: ?><details><summary class="small">Preview the email to <?= e($cfTo) ?> (a copy goes to the team inbox)</summary><pre class="closedown"><?= e($cfText) ?></pre></details><?php endif; ?>
</section>
<div class="card dash-figures">
  <div><b class="<?= $credit < -0.004 ? 'bad-text' : '' ?>"><?= $credit < -0.004 ? '−' . money(-$credit) : money($credit) ?></b><span><?= $credit < -0.004 ? 'owed on account' : 'account credit' ?></span></div>
  <div><b class="<?= $owedTotal > 0 ? 'bad-text' : '' ?>"><?= money($owedTotal) ?></b><span>unpaid days (<?= count($owing) ?>)</span></div>
  <div><b><?= count(array_filter($bookings, fn($b) => !$b['cancelled'])) ?></b><span>days booked (all time)</span></div>
  <div><b><?= $family['medical_consent_at'] ? 'Yes' : 'No' ?></b><span>medical consent<?= $family['camp_terms_at'] ? ' · T&Cs agreed' : '' ?></span></div>
</div>
<?php if (trim((string) $family['camp_notes']) !== ''): ?><details class="card small"><summary>Camp notes (from the Camp CRM)</summary><?= nl2br(e($family['camp_notes'])) ?></details><?php endif; ?>

<section class="card">
  <div class="card-head"><h2>Book days</h2></div>
  <p class="small">10am–3pm: non-members <?= money($rates['card']) ?> a day by card or childcare vouchers, <?= money($rates['cash']) ?> cash · members <?= money($rates['member']) ?> card, <?= money($rates['member_cash']) ?> cash · <?= money($rates['week']) ?> for a full week (Mon–Fri) · Early KO +<?= money($rates['am']) ?> · Extra Time +<?= money($rates['pm']) ?></p>
  <div class="row"><?php foreach ($upcoming as $u): ?><a class="btn small primary" href="/camps/<?= (int) $u['id'] ?>/book?family=<?= (int) $family['id'] ?>">Book <?= e($u['title']) ?></a><?php endforeach; ?>
    <?php if (!$upcoming): ?><span class="muted small">No upcoming camps set up.</span><?php endif; ?></div>
</section>

<?php if ($owing): ?>
<form method="post" action="/families/<?= (int) $family['id'] ?>/camp-pay" class="card stack" data-camp-pay>
  <?= csrf_field() ?><input type="hidden" name="back" value="/families/<?= (int) $family['id'] ?>/camps<?= $backDay !== '' ? '?day=' . e($backDay) : '' ?>">
  <h2>Take payment</h2>
  <table class="list">
    <?php foreach ($owing as $b): ?>
    <tr><td><label class="inline"><input type="checkbox" name="booking[]" value="<?= (int) $b['id'] ?>" <?= !$pre || in_array((int) $b['id'], $pre, true) ? 'checked' : '' ?>
        data-price="<?= e((string) $b['price']) ?>" data-price-cash="<?= e((string) $b['price_cash']) ?>" data-paid="<?= e((string) (float) $b['paid']) ?>">
      <?= e($b['first_name']) ?> · <?= fdate($b['day'], 'D j M Y') ?></label><?= isset($b['price_override']) && $b['price_override'] !== null ? ' <span class="badge warn" title="' . e((string) $b['price_note']) . '">' . e((string) $b['price_reason']) . '</span>' : '' ?><?= !empty($b['full_week']) ? ' <span class="badge good">Full week</span>' : (!empty($b['member']) ? ' <span class="badge good">Member</span>' : '') ?>
      <?= $b['addon_am'] ? ' <span class="badge">Early KO</span>' : '' ?><?= $b['addon_pm'] ? ' <span class="badge">Extra Time</span>' : '' ?></td>
      <td class="num"><?= money($b['owed']) ?><?= $b['owed_cash'] < $b['owed'] - 0.004 ? '<div class="small muted">' . money($b['owed_cash']) . ' cash</div>' : '' ?><?= (float) $b['paid'] > 0 ? '<div class="small good-text">' . money($b['paid']) . ' already paid</div>' : '' ?></td></tr>
    <?php endforeach; ?>
  </table>
  <div class="camp-subtotal" data-subtotal>
    <div><span data-st-count>0 days ticked</span></div>
    <table class="list small">
      <tr><td>Price of ticked days</td><td class="num" data-st-price>£0.00</td></tr>
      <tr><td>Already paid on these days</td><td class="num" data-st-paid>£0.00</td></tr>
      <tr class="total"><td><b>To charge now</b> <span class="muted" data-st-how></span></td><td class="num"><b data-st-due>£0.00</b></td></tr>
    </table>
  </div>
  <div class="row">
    <label>Paid by<select name="method"><?php foreach (CAMP_PAY_METHODS as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?><?= $k === 'account' ? ' (' . ($credit < 0 ? '−' . money(-$credit) : money($credit)) . ')' : '' ?></option><?php endforeach; ?></select></label>
    <label>Cash received (£)<input name="received" inputmode="decimal" placeholder="for cash only"></label>
    <label class="inline"><input type="checkbox" name="change_to_credit" value="1"> Put any change on their account</label>
  </div>
  <p class="small muted">The amount to charge changes with "Paid by": cash is <?= money($rates['cash']) ?> a day, card or vouchers <?= money($rates['card']) ?>. Members: cash <?= money($rates['member_cash']) ?>, card or vouchers <?= money($rates['member']) ?>. Full weeks (<?= money($rates['week']) ?>) cost the same either way.</p>
  <p class="small muted">"From account balance" takes it from their camp account (it can go below zero, which shows as owed).</p>
  <div class="row actions"><button class="primary" data-st-button>Record payment</button></div>
</form>
<?php endif; ?>

<section class="card">
  <h2>Days booked</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Day</th><th>Child</th><th>Booking · price · paid <span class="muted small">(tap to change)</span></th></tr></thead>
    <tbody>
    <?php foreach ($bookings as $b): ?>
      <tr class="<?= $b['cancelled'] || $b['day'] < date('Y-m-d') ? 'faded' : '' ?>">
        <td class="nowrap"><a href="/camps/register?day=<?= e($b['day']) ?>#b<?= (int) $b['id'] ?>"><?= fdate($b['day'], 'D j M Y') ?></a></td>
        <td><?= e($b['first_name'] ?? '') ?></td>
        <td id="b<?= (int) $b['id'] ?>"><?php $acBack = '/families/' . (int) $family['id'] . '/camps' . ($backDay !== '' ? '?day=' . $backDay : ''); ?>
          <?php if ($b['cancelled']): ?><span class="cc-chip cancelled">Cancelled</span>
            <form method="post" action="/camps/bookings/<?= (int) $b['id'] ?>/cancel" class="cc-inline"><?= csrf_field() ?><input type="hidden" name="action" value="restore"><input type="hidden" name="back" value="<?= e($acBack . '#b' . $b['id']) ?>"><button class="cc-btn small ghost">Put back</button></form>
          <?php else: $bk = $b; $bkBack = $acBack . '#b' . $b['id']; $bkLunch = false; $bkHead = false; require APP_ROOT . '/views/camps/_bk.php'; ?>
            <?= !empty($b['full_week']) ? '<span class="cc-chip member">Full week</span> ' : '' ?><?= !empty($b['member']) ? '<span class="cc-chip member">Member</span> ' : '' ?><?= $b['arrived_at'] ? '<span class="cc-chip arrived">Attended</span>' : ($b['absent'] ? '<span class="cc-chip">Absent</span>' : '') ?>
          <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$bookings): ?><tr><td colspan="3" class="muted">No camp days booked.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>

<?php require APP_ROOT . '/views/families/_campreceipts.php'; ?>

<section class="card" id="receipts">
  <h2>Account &amp; receipts</h2>
  <details class="confirm"><summary class="small">Add to / take from their camp account…</summary>
    <form method="post" action="/families/<?= (int) $family['id'] ?>/camp-credit" class="row small"><?= csrf_field() ?>
      <select name="direction"><option value="add">Add credit</option><option value="take">Take off / charge</option></select>
      <input name="amount" placeholder="£" inputmode="decimal" style="width:6rem">
      <select name="method"><option value="">No money taken</option><option value="cash">Paid cash</option><option value="card">Paid card</option><option value="ccv">Childcare voucher</option></select>
      <input name="note" placeholder="Reason (required)" maxlength="200" required>
      <button class="small">Save</button></form>
  </details>
  <?php foreach ($vouchers as $v): ?><p class="small">Voucher <?= $v['issued_on'] ? fdate($v['issued_on']) : '' ?>: <?= money($v['credit_total']) ?> for <?= (int) $v['days_purchased'] ?> days at <?= money($v['rate_per_day']) ?><?= $v['notes'] ? ' · ' . e($v['notes']) : '' ?></p><?php endforeach; ?>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>When</th><th>Details</th><th class="num">Amount</th><th>By</th></tr></thead>
    <tbody>
    <?php foreach ($ledger as $l): ?>
      <tr><td class="nowrap small"><?= e(date('j M Y H:i', strtotime($l['at']))) ?></td><td class="small"><?= nl2br(e(mb_substr((string) $l['items'], 0, 600))) ?></td><td class="num"><?= money($l['value']) ?></td><td class="small muted"><?= e($l['who'] ?? ($l['legacy_id'] ? 'Camp CRM' : '')) ?>
        <?php if (empty($l['legacy_id']) && (float) $l['value'] > 0 && in_array((string) ($l['method'] ?? ''), ['cash', 'card', 'ccv'], true)): /* 21 Dec 2026: fix a wrong payment type */ ?>
          <details class="inline-edit"><summary class="small">Change type</summary>
            <form method="post" action="/families/<?= (int) $family['id'] ?>/camp-ledger/<?= (int) $l['id'] ?>/method" class="inline-form"><?= csrf_field() ?>
              <select name="method" aria-label="Paid by"><?php foreach (['cash' => 'Cash', 'card' => 'Card', 'ccv' => 'Childcare voucher'] as $mk => $ml): ?><option value="<?= $mk ?>"<?= $mk === $l['method'] ? ' selected' : '' ?>><?= $ml ?></option><?php endforeach; ?></select>
              <button class="small">Save</button></form></details>
          <?php if (!empty($fixDays[(int) $l['id']])): /* 22 Dec 2026: correct the amount taken */ ?>
          <details class="inline-edit"><summary class="small">Correct amount</summary>
            <form method="post" action="/families/<?= (int) $family['id'] ?>/camp-ledger/<?= (int) $l['id'] ?>/amount" class="stack small"><?= csrf_field() ?>
              <input type="hidden" name="back" value="/families/<?= (int) $family['id'] ?>/camps#receipts">
              <span class="muted">What was really paid for each day:</span>
              <?php foreach ($fixDays[(int) $l['id']] as $fd): ?>
                <label class="inline"><?= e((string) $fd['first_name']) ?> · <?= e(fdate($fd['day'], 'D j M')) ?><?= $fd['addon_am'] ? ' +Early KO' : '' ?><?= $fd['addon_pm'] ? ' +Extra Time' : '' ?>
                  £<input name="paid[<?= (int) $fd['id'] ?>]" value="<?= e(number_format((float) $fd['paid'], 2, '.', '')) ?>" inputmode="decimal" size="6" aria-label="Paid for <?= e((string) $fd['first_name']) ?> on <?= e(fdate($fd['day'], 'j M')) ?>"></label>
              <?php endforeach; ?>
              <label class="inline"><input type="checkbox" name="set_price" value="1" checked> Make that the day's price, if it's less (so it doesn't show as owing)</label>
              <input name="reason" maxlength="200" placeholder="Why? e.g. card machine took £75" required aria-label="Reason">
              <button class="small">Save the correction</button></form></details>
          <?php endif; ?>
        <?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$ledger): ?><tr><td colspan="4" class="muted">No receipts yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>

</div>
