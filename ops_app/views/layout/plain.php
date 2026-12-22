<!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= function_exists('ops_is_test') && ops_is_test() ? 'TEST · ' : '' ?><?= e($title ?? '') ?> · Ops</title>
<link rel="stylesheet" href="/assets/app.css">
</head>
<body class="plain">
<?php if (function_exists('ops_is_test') && ops_is_test()): ?><div class="test-copy-banner" role="status">TEST COPY: practice here freely. Nothing is sent: no emails, texts, coach notifications or card payments. Live Ops is ops.catalansoccer.com</div><?php endif; ?>
<main class="narrow">
  <div class="brand big">Catalan Soccer <span>Ops</span></div>
  <?= $content ?>
</main>
</body>
</html>
