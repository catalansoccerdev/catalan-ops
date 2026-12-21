<?php /** @var array $user */ ?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Mega Cards · Ops</title><link rel="icon" type="image/png" href="assets/badge.png">
<link rel="stylesheet" href="assets/admin.css?v=5"></head>
<body class="mca">
<main class="mca-main mca-narrow">
  <div class="mca-card">
    <h1>Mega Cards</h1>
    <p>Mega Cards is only open to Ben and Ollie2. You're signed in as <?= e($user['email'] ?? '') ?>.</p>
    <p><a class="mca-btn mca-btn-white" href="<?= e(mc_cfg('ops_home_url')) ?>">Back to Ops</a></p>
  </div>
</main>
</body>
</html>
