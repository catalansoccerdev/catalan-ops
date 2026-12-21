<?php /* Parent account layout. The head tag is written by PHP and there's no header tag, so cPanel's file editor leaves the page alone. */ ?>
<!doctype html>
<html lang="en-GB">
<?= '<' . 'head>' ?>
<?= '<' . 'meta charset="utf-8">' ?>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e(isset($title) ? $title : 'Your Catalan Soccer account') ?> · Catalan Soccer</title>
<link rel="stylesheet" href="/account/assets/portal.css?v=8">
<link rel="icon" href="/cards/assets/icon-180.png">
<link rel="apple-touch-icon" href="/cards/assets/icon-180.png">
<?= '</' . 'head>' ?>
<body>
<div class="pa-top" role="banner">
  <a class="pa-brand" href="/account/"><img src="/cards/assets/fx/catalan-badge.webp" alt="" width="34" height="39"><span>Catalan Soccer</span></a>
  <?php if (!empty($family)): ?><span class="pa-me" title="<?= e((string) $family['name']) ?>"><?= e(pa_initial(pa_first_name((string) $family['name']))) ?></span><?php endif; ?>
</div>
<?php if (!empty($family) && isset($tab)):
    $tabs = [
        'pay' => ['/account/', '<span class="pa-pound" aria-hidden="true">£</span>', 'Payments', true],
        'swaps' => ['/account/swaps', pa_icon('swap'), 'Swaps', false],
        'reports' => ['/account/reports', pa_icon('report'), 'Reports', false],
        'cards' => ['/account/cards', pa_icon('cards'), 'Cards', false],
        'camps' => ['/account/camps', pa_icon('sun'), 'Camps', false],
        'shop' => ['/account/shop', pa_icon('bag'), 'Shop', false],
    ];
    if (!function_exists('pa_camps_on') || !pa_camps_on()) {
        unset($tabs['camps']);
    } ?>
<nav class="pa-tabs<?= count($tabs) > 5 ? ' pa-tabs-6' : '' ?>" aria-label="Your account">
  <?php foreach ($tabs as $key => $t): ?>
    <a class="pa-tab<?= $key === $tab ? ' is-on' : '' ?>" href="<?= $t[0] ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>><?= $t[1] ?><span<?= $t[3] ? ' class="pa-vh"' : '' ?>><?= e($t[2]) ?></span></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
<main class="pa-main">
<?php if (!empty($paHow)) { require __DIR__ . '/_how.php'; } ?>
<?= $content ?>
</main>
<footer class="pa-foot">
  <nav class="pa-contact" aria-label="Contact us">
    <a href="tel:07378342588"><?= pa_icon('phone') ?><span>Call</span></a>
    <a href="https://wa.me/447378342588"><?= pa_icon('chat') ?><span>WhatsApp</span></a>
    <a href="mailto:inbox@catalansoccer.com"><?= pa_icon('mail') ?><span>Email</span></a>
    <a href="/account/help"><?= pa_icon('help') ?><span>Help</span></a>
    <?php if (!empty($family)): ?>
      <form method="post" action="/account/logout"><?= pa_csrf_field() ?><button><?= pa_icon('exit') ?><span>Log out</span></button></form>
    <?php endif; ?>
  </nav>
</footer>
</body>
</html>
