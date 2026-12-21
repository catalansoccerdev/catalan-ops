<?php /* Cards app page frame (14 Nov 2026). */ $flash = ca_flash(); ?>
<!doctype html>
<html lang="en-GB">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e(isset($title) && $title !== '' && $title !== 'Catalan Dream Team' ? $title . ' · Catalan Dream Team' : 'Catalan Dream Team') ?></title>
<meta name="theme-color" content="#0f3d21">
<meta name="robots" content="noindex">
<link rel="manifest" href="<?= e(ca_url('/assets/manifest.json')) ?>">
<link rel="apple-touch-icon" href="<?= e(ca_url('/assets/icon-180.png')) ?>">
<meta name="apple-mobile-web-app-title" content="Dream Team">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<link rel="stylesheet" href="<?= e(ca_url('/assets/cards.css?v=24')) ?>">
</head>
<body class="<?= e(trim(($bodyClass ?? '') . (!empty($tabs) && $family ? ' has-tabs' : ''))) ?>">
<header class="top">
  <a class="brand" href="<?= e(ca_url('/')) ?>"><img src="<?= e(ca_url('/assets/icon-180.png')) ?>" alt="" width="34" height="34"><span>Catalan<b>Dream Team</b></span></a>
  <?php if ($family): ?><a class="top-add" href="<?= e(ca_url('/add')) ?>">+ Add a card</a><?php elseif (!empty($coach)): ?><a class="top-add" href="<?= e(ca_url('/coach')) ?>">Coach <?= e($coach['first_name']) ?></a><?php endif; ?>
</header>
<main>
  <?php if ($flash): ?><div class="flash <?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div><?php endif; ?>
  <?= $content ?>
</main>
<footer class="foot">
  <p>Questions? Email <a href="mailto:inbox@catalansoccer.com">inbox@catalansoccer.com</a></p>
  <p><a href="<?= e(ca_url('/help')) ?>">How it works</a> · <a href="<?= e(ca_url('/privacy')) ?>">Your information</a></p>
  <?php if ($family): ?>
    <form method="post" action="<?= e(ca_url('/logout')) ?>"><?= ca_csrf_field() ?><button class="linkish">Log out of this phone</button></form>
  <?php endif; ?>
  <?php if (!empty($coach)): ?>
    <form method="post" action="<?= e(ca_url('/coach/logout')) ?>"><?= ca_csrf_field() ?><button class="linkish">Sign this phone out as a coach</button></form>
  <?php endif; ?>
</footer>
<?php if (!empty($tabs) && $family): require CA_APP . '/views/_tabbar.php'; endif; ?>
<?php if (!empty($tour) && $family): require CA_APP . '/views/_tour.php'; endif; ?>
</body>
</html>
