<?php
/** @var string $title @var string $content @var array $flash @var string $page @var array $user @var string $stripeMode */
$tabs = ['orders' => 'Orders', 'unfinished' => 'Unfinished checkouts', 'print' => 'Print run', 'handout' => 'Hand-out list', 'cards' => 'Cards', 'settings' => 'Settings'];
$active = $page === 'order' ? 'orders' : $page;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title) ?> · Mega Cards · Ops</title>
<link rel="icon" type="image/png" href="assets/badge.png">
<link rel="stylesheet" href="assets/admin.css?v=7">
</head>
<body class="mca">
<header class="mca-top">
  <div class="mca-top-row">
    <a class="mca-back" href="<?= e(mc_cfg('ops_home_url')) ?>">← Ops</a>
    <p class="mca-brand"><img src="assets/badge.png" alt="" width="30" height="34">Mega Cards</p>
    <a class="mca-shop" href="<?= e(mc_shop_base()) ?>" target="_blank" rel="noopener">View the shop ↗</a>
    <p class="mca-who"><?= e($user['name'] ?? $user['email']) ?></p>
  </div>
  <nav class="mca-tabs" aria-label="Mega Cards">
    <?php foreach ($tabs as $k => $label): ?>
      <a href="?p=<?= $k ?>"<?= $active === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
</header>
<main class="mca-main">
  <?php if ($stripeMode === 'test'): ?><p class="mca-flash mca-flash-info">Stripe is in test mode: payments are not real.</p><?php endif; ?>
  <?php foreach ($flash as [$type, $msg]): ?>
    <p class="mca-flash mca-flash-<?= $type === 'err' ? 'err' : 'ok' ?>" role="<?= $type === 'err' ? 'alert' : 'status' ?>"><?= e($msg) ?></p>
  <?php endforeach; ?>
  <?= $content ?>
</main>
<script src="assets/admin.js?v=1" defer></script>
</body>
</html>
