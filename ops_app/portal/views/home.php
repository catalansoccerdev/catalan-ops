<?php
/** £ tab (26 Nov 2026): a card per child with their payment pills for this term and next. */
$plans = PILLS_PLANS;
$planName = isset($plans[$home['plan']['key']]) ? $plans[$home['plan']['key']] : '';
$pill = function (array $p) {
    $state = $p['state'] === 'paid' ? 'paid' : ($p['state'] === 'failed' ? 'missed' : 'to come');
    $text = $p['label'] . ' payment: ' . $state . ($p['due'] && $p['state'] !== 'paid' ? ', due ' . pills_short_date($p['due']) : '');
    return '<span class="pp pp-' . e($p['state']) . '" title="' . e($text) . '" aria-label="' . e($text) . '">'
        . ($p['state'] === 'paid' ? '<span class="pp-tick" aria-hidden="true">✓</span>' : ($p['state'] === 'failed' ? '<span class="pp-tick" aria-hidden="true">!</span>' : '')) . e($p['label']) . '</span>';
};
$payRows = function (array $rows) use ($pill, $planName) {
    $out = '<ul class="pa-rows pa-pays" aria-label="Payments' . ($planName !== '' ? ' (' . e($planName) . ')' : '') . '">';
    $missed = false;
    // A child in two classes has two rows for the term: add the class day so they can tell them apart (11 Dec 2026)
    $perTerm = array_count_values(array_map(function ($r) { return (string) $r['term']; }, $rows));
    foreach ($rows as $row) {
        $s = pa_pay_status($row);
        $missed = $missed || $s['state'] === 'failed';
        $day = $perTerm[(string) $row['term']] > 1 ? pa_short_day(pa_class_day((string) $row['class'], null)) : '';
        $out .= '<li class="pa-row pa-pay">' . pa_icon('card') . '<span class="pa-term-lbl">' . e(pa_short_term($row['term']) . ($day !== '' ? ' · ' . $day : '')) . '</span>'
            . '<span class="pa-status pa-status-' . e($s['state']) . '"' . (isset($s['title']) ? ' title="' . e($s['title']) . '"' : '') . '>' . pa_icon($s['icon']) . e($s['text']) . '</span>'
            . '<span class="pp-row">' . implode('', array_map($pill, $row['pills'])) . '</span></li>';
    }
    $out .= '</ul>';
    if ($missed) {
        $out .= '<a class="pa-alert" href="tel:07378342588">' . pa_icon('alert') . '<span>Payment didn’t go through</span><span class="pa-alert-cta">' . pa_icon('phone') . 'Call us</span></a>';
    }
    return $out;
};
?>
<h1 class="pa-vh">Payments</h1>
<?php if (!empty($topay)): ?>
  <section class="pa-card pa-topay" aria-label="To pay">
    <h2><?= pa_icon('card') ?> To pay</h2>
    <ul class="pa-rows">
      <?php foreach ($topay as $it): ?>
        <li class="pa-row pa-topay-row">
          <span class="pa-row-main"><b><?= e($it['title']) ?></b><br><span class="pa-small pa-muted"><?= e($it['detail']) ?></span></span>
          <form method="post" action="<?= pa_url('/pay/' . (int) $it['invoice_id']) ?>"><?= pa_csrf_field() ?>
            <button class="pa-btn">Pay <?= e(ppay_money((float) $it['owed'])) ?></button></form>
        </li>
      <?php endforeach; ?>
    </ul>
    <p class="pa-note pa-small pa-muted"><?= pa_icon('clock') ?>Pay by card now, safely through Stripe. Term fees by Direct Debit are collected as usual.</p>
  </section>
<?php endif; ?>
<?php if (!$home['tiles']): ?>
  <section class="pa-card"><p><?= pa_icon('alert') ?> No children on your account yet. Call or WhatsApp us and we'll sort it.</p></section>
<?php endif; ?>

<?php foreach ($home['tiles'] as $t): ?>
  <section class="pa-card pa-kid">
    <div class="pa-kid-head">
      <span class="pa-avatar" aria-hidden="true"><?= e(pa_initial($t['name'])) ?></span>
      <h2><?= e($t['name']) ?></h2>
    </div>
    <?php if ($t['pills']): ?>
      <?= $payRows($t['pills']) ?>
    <?php else: ?>
      <ul class="pa-rows"><li class="pa-row pa-muted"><?= pa_icon('card') ?><span>No payments yet</span></li></ul>
    <?php endif; ?>
  </section>
<?php endforeach; ?>

<?php if ($home['loose']): ?>
  <section class="pa-card"><h2>Other payments</h2><?= $payRows($home['loose']) ?></section>
<?php endif; ?>

<ul class="pa-key" aria-label="What the colours mean">
  <li><span class="pp pp-paid"><span class="pp-tick" aria-hidden="true">✓</span>Paid</span></li>
  <li><span class="pp pp-todo">To come</span></li>
  <li><span class="pp pp-failed"><span class="pp-tick" aria-hidden="true">!</span>Missed</span></li>
  <li class="pa-muted pa-small"><?= pa_icon('clock') ?>Updates a few days after each payment</li>
</ul>
