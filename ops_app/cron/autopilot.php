<?php
// Autopilot (16 Nov 2026): speed-to-lead texts, Direct Debit chase texts, daily status updates, Monday email to Ben.
// See controllers/autopilot.php. Cron: every 5 minutes.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../bootstrap.php';
$_SESSION = [];
foreach (glob(APP_ROOT . '/controllers/*.php') as $cf) { require_once $cf; }
if (function_exists('ap_cron')) {
    $r = ap_cron();
    if ($r) {
        echo date('Y-m-d H:i') . ' ' . json_encode($r) . "\n";
    }
}
