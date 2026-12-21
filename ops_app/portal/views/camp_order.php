<?php
/** Pay for camp days (21 Dec 2026): card now (card price), on the day (cash £2.50 a day cheaper), or vouchers / Tax-Free Childcare. No deposits. */
$lines = $o['lines'];
$by = [];
foreach ($lines as $l) {
    $by[$l['name']][] = $l;
}
$sib = !empty($o['sibling']);
$cardFull = round(array_sum(array_column($lines, 'card_full')), 2);
$card = (float) $o['card_total'];
$cash = (float) $o['cash_total'];
$cashOnDay = $sib ? round($cash * (100 - $rates['sibling']) / 100, 2) : $cash;
$perDay = $rates['card'] - $rates['cash'];
$scheme = $m['ccv'] || $m['tfc'];
?>
<a class="pa-back" href="/account/camps/<?= (int) $o['camp_id'] ?>"><?= pa_icon('back') ?>Change days</a>
<h1 class="pa-h2 pa-camp-title">Your booking<?= $camp ? ': ' . e($camp['title']) : '' ?></h1>
<?php if ($error !== ''): ?><p class="pa-error" role="alert"><?= pa_icon('alert') ?> <?= e($error) ?></p><?php endif; ?>

<?php if ($stale): ?>
  <section class="pa-card"><p><?= pa_icon('alert') ?> These days have started, so this booking can’t be paid for now.</p>
    <a class="pa-btn pa-btn-line" href="/account/camps">Pick your days again</a></section>
<?php else: ?>

<section class="pa-card pa-camp-sum">
  <?php foreach ($by as $name => $ls): ?>
    <h2 class="pa-camp-who"><?= e($name) ?></h2>
    <ul class="pa-rows">
      <?php foreach ($ls as $l): ?>
        <li class="pa-row"><span class="pa-row-main"><?= e(pcamp_line_label($l)) ?><?php if (!empty($l['full_week'])): ?><span class="pa-sub">Full week price</span><?php endif; ?></span><span class="pa-camp-price"><?= e(pcamp_money((float) $l['card_full'])) ?></span></li>
      <?php endforeach; ?>
    </ul>
  <?php endforeach; ?>
  <?php if ($sib): ?>
    <div class="pa-row pa-camp-disc"><span class="pa-row-main">Brothers and sisters: <?= e(rtrim(rtrim(number_format($rates['sibling'], 2), '0'), '.')) ?>% off</span><span class="pa-camp-price">−<?= e(pcamp_money(round($cardFull - $card, 2))) ?></span></div>
  <?php endif; ?>
  <div class="pa-row pa-camp-total"><span class="pa-row-main"><b>Total by card</b></span><span class="pa-camp-price"><b><?= e(pcamp_money($card)) ?></b></span></div>
</section>

<?php if ($m['card']): ?>
  <form method="post" action="/account/camps/order/<?= e($o['ref']) ?>/pay" class="pa-camp-pay">
    <?= pa_csrf_field() ?>
    <input type="hidden" name="how" value="card">
    <button class="pa-btn pa-btn-big pa-camp-paybtn"><?= pa_icon('card') ?>Pay <?= e(pcamp_money($card)) ?> by card</button>
  </form>
  <?php if ($m['day'] && $perDay > 0.004 && $cashOnDay + 0.004 < $card): ?>
    <p class="pa-camp-tip"><?= pa_icon('alert') ?><span><b>Cash on the day is <?= e(pcamp_money($perDay)) ?> a day cheaper</b>: <?= e(pcamp_money($cashOnDay)) ?> for these days.</span></p>
  <?php endif; ?>
<?php endif; ?>

<?php if ($m['day']): ?>
  <form method="post" action="/account/camps/order/<?= e($o['ref']) ?>/pay" class="pa-camp-pay">
    <?= pa_csrf_field() ?>
    <input type="hidden" name="how" value="day">
    <button class="pa-btn pa-btn-line">Book now, pay on the day</button>
    <p class="pa-sub pa-center"><?= e(pcamp_money($cash)) ?> in cash or <?= e(pcamp_money($cardFull)) ?> by card on the day<?= $sib ? ', with ' . e(rtrim(rtrim(number_format($rates['sibling'], 2), '0'), '.')) . '% off for brothers and sisters' : '' ?></p>
  </form>
<?php elseif (!$m['known']): ?>
  <p class="pa-note pa-muted pa-small"><?= pa_icon('clock') ?><span>As this is your first camp with us, please pay in advance: by card, or by childcare vouchers or Tax-Free Childcare.</span></p>
<?php endif; ?>

<details class="pa-card pa-camp-scheme"<?= !$m['card'] ? ' open' : '' ?>>
  <summary><?= pa_icon('book') ?><span>Paying by childcare vouchers or Tax-Free Childcare?</span></summary>
  <?php if (!$scheme): ?>
    <p class="pa-muted pa-small">Camp is too soon for these: vouchers need 48 hours to clear, and Tax-Free Childcare 3 working days. Please pay by card<?= $m['day'] ? ' or on the day' : '' ?>.</p>
  <?php else: ?>
    <form method="post" action="/account/camps/order/<?= e($o['ref']) ?>/pay" class="pa-form">
      <?= pa_csrf_field() ?>
      <input type="hidden" name="how" value="scheme">
      <fieldset class="pa-camp-schemes">
        <legend class="pa-vh">How you’re paying</legend>
        <label class="pa-radio<?= $m['ccv'] ? '' : ' is-off' ?>"><input type="radio" name="scheme" value="ccv"<?= $m['ccv'] ? ' checked' : ' disabled' ?>><span><b>Childcare vouchers</b><span class="pa-sub">Send the payment at least 48 hours before camp<?= $m['ccv'] ? '' : ' (too late for these days)' ?></span></span></label>
        <label class="pa-radio<?= $m['tfc'] ? '' : ' is-off' ?>"><input type="radio" name="scheme" value="tfc"<?= $m['tfc'] ? (!$m['ccv'] ? ' checked' : '') : ' disabled' ?>><span><b>Tax-Free Childcare</b><span class="pa-sub">Send the payment at least 3 working days before camp<?= $m['tfc'] ? '' : ' (too late for these days)' ?></span></span></label>
      </fieldset>
      <?php if ($m['tfc']): ?>
        <label for="scheme_ref">Tax-Free Childcare payment reference (if you have it)</label>
        <input id="scheme_ref" name="scheme_ref" maxlength="60" autocomplete="off" placeholder="For Tax-Free Childcare only">
      <?php endif; ?>
      <p class="pa-small">You’ll send <b><?= e(pcamp_money($card)) ?></b> (the card price). We’ll email you how to pay. These payments can’t be refunded.</p>
      <button class="pa-btn pa-btn-line">Book now, paying this way</button>
    </form>
  <?php endif; ?>
</details>

<p class="pa-note pa-muted pa-small"><?= pa_icon('clock') ?><span>Camp runs <?= e(PA_CAMP_TIMES) ?> at <?= e(PA_CAMP_PLACE) ?>. Moving a day in the same week is free, and so is cancelling with 5 or more working days’ notice.</span></p>
<?php endif; ?>
