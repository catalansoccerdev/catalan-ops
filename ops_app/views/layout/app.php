<?php $u = Auth::user(); $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH); $f = flash(); ?>
<?php [$uiT, $uiM] = function_exists('ui_theme') ? ui_theme() : ['ops', 'light']; ?>
<!doctype html>
<html lang="en-GB" data-theme="<?= e($uiT) ?>" data-mode="<?= e($uiM) ?>">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= function_exists('ops_is_test') && ops_is_test() ? 'TEST · ' : '' ?><?= e($title ?? '') ?> · Ops</title>
<?php $v = fn($f) => @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . $f) ?: 1; ?>
<link rel="stylesheet" href="/assets/app.css?v=<?= $v('/assets/app.css') ?>">
<link rel="stylesheet" href="/assets/themes.css?v=<?= $v('/assets/themes.css') ?>">
<link rel="stylesheet" href="/assets/camp.css?v=<?= $v('/assets/camp.css') ?>">
<script src="/assets/app.js?v=<?= $v('/assets/app.js') ?>" defer></script>
<link rel="apple-touch-icon" sizes="180x180" href="/assets/catalan-icon-180.png?v=2">
<meta name="apple-mobile-web-app-title" content="Catalan Ops">
</head>
<body>
<?php if (function_exists('ops_is_test') && ops_is_test()): ?><div class="test-copy-banner" role="status">TEST COPY: practice here freely. Nothing is sent: no emails, texts, coach notifications or card payments. Live Ops is ops.catalansoccer.com</div><?php endif; ?>
<header class="top">
  <a class="brand" href="/">Catalan Soccer <span>Ops</span></a>
  <nav>
    <?php $navHide = Auth::isDaily() ? ['/invoices' => 1, '/retention' => 1, '/reports/unpaid' => 1] : []; // day-to-day logins (23 Dec 2026)
    foreach (['/' => 'Dashboard', '/families' => 'Families', '/classes' => 'Classes', '/plans' => 'Sessions', '/camps' => 'Camps', '/one2one' => '1-1s' . (function_exists('coach_pending') ? coach_nav_count(coach_pending()['o2o'], 'coach 1-1 requests') : ''), '/sales' => 'Sales', '/bookings' => 'Bookings', '/calls' => 'Calls', '/kit' => 'Kit', '/invoices' => 'Invoices', '/tasks' => 'Tasks', '/mail' => 'Mail' . (function_exists('mail_nav_unread') && ($mxU = mail_nav_unread()) > 0 ? ' <span class="mx-navcount">' . $mxU . '</span>' : ''), '/rota' => 'Staffing' . (function_exists('coach_pending') ? coach_nav_count(coach_pending()['leave'] + coach_pending()['cover'], 'holiday requests and cover offers') : ''), '/retention' => 'Retention', '/reports/unpaid' => 'Reports'] as $href => $label):
      if (isset($navHide[$href])) { continue; }
      $active = $href === '/' ? $path === '/' : ($href === '/rota' ? (bool) preg_match('#^/(rota|staff|wages)(/|$)#', $path) : ($href === '/families' ? (bool) preg_match('#^/(families|children|tags|credits)(/|$)#', $path) : str_starts_with($path, $href === '/reports/unpaid' ? '/reports' : $href))); ?>
      <a href="<?= $href ?>" class="<?= $active ? 'active' : '' ?>"><?= $label ?></a>
    <?php endforeach; ?>
    <?php if (function_exists('prp_index')): ?>
      <a href="/player-reports" class="<?= str_starts_with($path, '/player-reports') ? 'active' : '' ?>">Player reports</a>
    <?php endif; ?>
    <?php if (function_exists('preq_open_count')): $preqN = preq_open_count(); ?>
      <a href="/parent-requests" class="<?= str_starts_with($path, '/parent-requests') ? 'active' : '' ?>">Parent requests<?= $preqN > 0 ? ' <span class="mx-navcount">' . $preqN . '</span>' : '' ?></a>
    <?php endif; ?>
    <?php if (function_exists('dtc_can') && dtc_can()): ?>
      <a href="/cards" class="<?= str_starts_with($path, '/cards') ? 'active' : '' ?>">Cards</a>
      <?php if (is_file('/home/catalans/ops_app/megacards/menu.php')) { include '/home/catalans/ops_app/megacards/menu.php'; } ?>
    <?php endif; ?>
    <?php if (function_exists('paris_can') && paris_can()): ?>
      <a href="/paris" class="<?= str_starts_with($path, '/paris') ? 'active' : '' ?>">Paris 2027</a>
    <?php endif; ?>
    <?php if (function_exists('mc_can') && mc_can()): ?>
      <a href="/masterclass" class="<?= str_starts_with($path, '/masterclass') ? 'active' : '' ?>">Masterclass</a>
    <?php endif; ?>
    <?php if (function_exists('wa_can') && wa_can()): ?>
      <a href="/whatsapp" class="<?= str_starts_with($path, '/whatsapp') ? 'active' : '' ?>">WhatsApp</a>
    <?php endif; ?>
    <?php if (Auth::isAdmin() && !Auth::isDaily()): ?>
      <a href="/admin/users" class="<?= str_starts_with($path, '/admin') ? 'active' : '' ?>">Admin</a>
    <?php endif; ?>
  </nav>
  <div class="me">
    <form method="post" action="/account/theme"><?= csrf_field() ?><input type="hidden" name="toggle" value="1"><input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '/') ?>"><button class="link mode-toggle" title="Switch between light and dark"><?= $uiM === 'dark' ? '☀' : '☾' ?></button></form>
<a href="/account"><?= e($u['name'] ?? '') ?></a>
    <form method="post" action="/logout"><?= csrf_field() ?><button class="link">Sign out</button></form>
  </div>
</header>
<main>
  <?php if ($f): ?><div class="flash <?= e($f['type']) ?>"><?= e($f['message']) ?></div><?php endif; ?>
  <?= $content ?>
</main>
</body>
</html>
