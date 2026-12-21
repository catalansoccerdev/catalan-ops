<?php
declare(strict_types=1);

define('MC_ROOT', dirname(__DIR__));
define('MC_VIEWS', MC_ROOT . '/views');

$MC_CONFIG = require MC_ROOT . '/config.php';
if (is_file(MC_ROOT . '/config.local.php')) {
    $MC_CONFIG = array_replace($MC_CONFIG, require MC_ROOT . '/config.local.php');
}

// In the Ops admin (PHP 8.3), load Ops first: Mega Cards shares its database connection and staff login.
// The public shop runs on the main website's PHP 7.4, so it skips this and reads Ops's database settings instead.
$mcOpsBoot = $MC_CONFIG['ops_bootstrap'] ?? null;
if ($mcOpsBoot && PHP_VERSION_ID >= 80000 && is_file($mcOpsBoot) && !defined('APP_ROOT')) {
    require_once $mcOpsBoot;
}
unset($mcOpsBoot);

date_default_timezone_set('Europe/London');

require __DIR__ . '/helpers.php';
require __DIR__ . '/ops_adapter.php';
require __DIR__ . '/megacards.php';
require __DIR__ . '/stripe.php';
require __DIR__ . '/images.php';
require __DIR__ . '/mail.php';
