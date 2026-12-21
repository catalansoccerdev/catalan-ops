<?php
/* Printable Masterclass invoice / receipt. Needs $e, $fam, $link, $biz. */
$paid = mc_paid($e);
$date = mc_setting('event_date');
$issued = $e['created_at'] ? substr((string) $e['created_at'], 0, 10) : date('Y-m-d');
$addr = $fam ? array_filter([$fam['address1'] ?? '', $fam['address2'] ?? '', $fam['city'] ?? '', $fam['postcode'] ?? '']) : [];
?>
<main class="mc-doc">
  <div class="mc-doc-top">
    <img src="/assets/masterclass-badge.png" alt="Catalan Soccer" width="72" height="82">
    <div class="mc-doc-biz"><b><?= e($biz['legal_name'] ?? $biz['name']) ?></b><br><?= e($biz['address']) ?><br><?= e($biz['phone']) ?> · <?= e($biz['email']) ?>
      <br>Ofsted registered, URN <?= e($biz['ofsted_urn'] ?? '2679623') ?></div>
  </div>
  <h1><?= $paid ? 'Receipt' : 'Invoice' ?> <?= e(mc_invoice_no($e)) ?></h1>
  <div class="mc-doc-meta">
    <div><span>Billed to</span><b><?= e($e['parent_name'] ?? '') ?></b><?php foreach ($addr as $a): ?><br><?= e($a) ?><?php endforeach; ?><?= $e['email'] ? '<br>' . e($e['email']) : '' ?></div>
    <div><span>Date</span><b><?= e(fdate($issued, 'j F Y')) ?></b><?php if (!$paid && mc_setting('deadline')): ?><br><span>Pay by</span><b><?= e(mc_setting('deadline')) ?></b><?php endif; ?></div>
  </div>
  <table class="mc-doc-lines">
    <thead><tr><th>Description</th><th class="num">Amount</th></tr></thead>
    <tbody>
      <tr><td><b><?= e(mc_setting('title')) ?></b> for <?= e($e['child_name']) ?><br><span><?= $date ? e(fdate($date, 'l j F Y')) . ' · ' : '' ?><?= e(mc_setting('times')) ?></span></td>
        <td class="num"><?= money($e['price']) ?></td></tr>
    </tbody>
    <tfoot>
      <tr><td>Total</td><td class="num"><b><?= money($e['price']) ?></b></td></tr>
      <?php if ((float) $e['paid_amount'] > 0): ?><tr><td>Paid <?= e(fdate($e['paid_at'], 'j M Y')) ?> (<?= e(MC_METHODS[$e['pay_method']] ?? 'payment') ?>)</td><td class="num">− <?= money($e['paid_amount']) ?></td></tr><?php endif; ?>
      <tr class="mc-doc-due"><td><?= $paid ? 'Paid in full, thank you' : 'To pay' ?></td><td class="num"><b><?= money(max(0, (float) $e['price'] - (float) $e['paid_amount'])) ?></b></td></tr>
    </tfoot>
  </table>
  <?php if (!$paid && $link): ?><p class="mc-doc-pay">Pay online: <a href="<?= e($link) ?>"><?= e(strtok($link, '?')) ?></a></p><?php endif; ?>
  <p class="mc-doc-foot"><?= e($biz['legal_name'] ?? 'Catalan Soccer LLP') ?> · <?= e($biz['website'] ?? 'catalansoccer.com') ?></p>
</main>
