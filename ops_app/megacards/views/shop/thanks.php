<?php
/** @var array $settings @var ?array $order @var bool $paid */
$title = 'Thank you · Catalan Mega Cards';
$showNav = false;
$bodyAttrs = $paid ? 'data-clear-basket="1"' : '';
$stageClass = 'stage-short';
require __DIR__ . '/_head.php';
?>
</div>
<main id="main" class="wrap thanks">
<?php if (!$order): ?>
  <div class="panel thanks-panel">
    <h1>We couldn't find that order</h1>
    <p class="muted">The link may be incomplete. If you've paid, don't worry: your order is safe. Call or WhatsApp <a href="tel:07378342588">07378&nbsp;342588</a> and we'll check it for you.</p>
    <p><a class="btn btn-red" href="./">Back to Mega Cards</a></p>
  </div>
<?php else:
  $first = explode(' ', trim($order['parent_name']))[0] ?: 'there'; ?>
  <div class="panel thanks-panel">
    <p class="pill-green">Order <?= e($order['ref']) ?></p>
    <?php if ($paid): ?>
      <h1>Thank you, <?= e($first) ?>!</h1>
      <p class="lead">Payment has gone through and <?= e($order['child_name']) ?>'s Mega Cards are going to print. We've emailed a confirmation to <?= e($order['email']) ?>.</p>
    <?php elseif ($order['stripe_session_id']): ?>
      <h1>Nearly there, <?= e($first) ?></h1>
      <p class="lead">We're waiting for Stripe to confirm your payment. This usually takes a few seconds, so refresh this page in a moment. If it still says this, call us on <a href="tel:07378342588">07378&nbsp;342588</a>.</p>
    <?php else: ?>
      <h1>Thanks, <?= e($first) ?>. Your order is saved</h1>
      <p class="lead">We'll be in touch to take payment of <?= e(mc_money((int)$order['total_pence'])) ?>, then the cards go to print.</p>
    <?php endif; ?>
    <ul class="thanks-items">
      <?php foreach ($order['items'] as $it): ?>
        <li><span><?= e($it['card_name']) ?><?php if (($it['card_subtitle'] ?? '') !== ''): ?> <span class="muted">· <?= e($it['card_subtitle']) ?></span><?php endif; ?></span><span>×<?= (int)$it['qty'] ?></span></li>
      <?php endforeach; ?>
      <li class="thanks-total"><span>Total</span><span><?= e(mc_money((int)$order['total_pence'])) ?></span></li>
    </ul>
    <p class="muted"><?= e($settings['collection_text']) ?> We'll hand them <?= $order['handover'] === 'parent' ? 'to you at pick-up, so it stays a surprise' : 'to ' . e($order['child_name']) . ' at the end of class' ?>.</p>
    <p><?php if (!empty($parent)): ?><a class="btn btn-white" href="/account/shop">Back to your account</a> <?php endif; ?><a class="btn btn-white" href="./">Back to Mega Cards</a></p>
  </div>
<?php endif; ?>
</main>
<?php require __DIR__ . '/_foot.php'; ?>
