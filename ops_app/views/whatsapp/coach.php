<?php
/** Coach page: /coach/whatsapp. A page of its own (no Ops menu), for a phone. Needs $me, $allowed, $run, $board, $opt, $token. */
$baseUrl = '/coach/whatsapp';
$tickUrl = '/coach/whatsapp/tick';
$mode = 'coach';
$hidden = '<input type="hidden" name="_wa" value="' . e($token) . '">';
$pub = dirname(APP_ROOT) . '/public_html/ops/public/assets/';
$cssV = is_file($pub . 'whatsapp.css') ? (int) filemtime($pub . 'whatsapp.css') : 1;
$jsV = is_file($pub . 'whatsapp.js') ? (int) filemtime($pub . 'whatsapp.js') : 1;
?><!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<meta name="theme-color" content="#c8102e">
<title>WhatsApp groups · Catalan Coaching Lab</title>
<link rel="apple-touch-icon" sizes="180x180" href="/assets/catalan-icon-180.png?v=2">
<link rel="stylesheet" href="/assets/whatsapp.css?v=<?= $cssV ?>">
</head>
<body class="wa-coach">
<header class="wa-coach-top">
  <a href="/coach/me" class="wa-back">‹ My shifts</a>
  <span class="wa-coach-title">WhatsApp groups</span>
  <span class="wa-coach-me"><?= e($me['name'] ?? '') ?></span>
</header>
<main class="wa">
  <?php if (!$allowed): ?>
    <p class="wa-empty">This page isn't open to you. Ask Matt or Ben if you need it.</p>
  <?php elseif (!$run): ?>
    <p class="wa-empty">There's nothing to check yet.</p>
  <?php else: ?>
    <p class="wa-muted wa-intro">These parents weren't in their child's class WhatsApp group when we checked. Add them to the group shown above each class, then tap the box.</p>
    <?php require __DIR__ . '/_board.php'; ?>
  <?php endif; ?>
</main>
<script src="/assets/whatsapp.js?v=<?= $jsV ?>" defer></script>
</body>
</html>
