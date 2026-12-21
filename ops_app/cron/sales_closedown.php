<?php
// Daily sales closedown email. Cron runs this hourly; it sends once a day at 4pm UK time.
// Send immediately (for a test): php cron/sales_closedown.php --now
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; } if (is_file(__DIR__ . '/_beat.php')) { require_once __DIR__ . '/_beat.php'; } // heartbeat for the nightly health check (cron/health.php)
require __DIR__ . '/../bootstrap.php';
$_SESSION = [];
require_once APP_ROOT . '/controllers/closedown.php';
// Booked lapses whose date has come (every hour)
foreach (glob(APP_ROOT . '/controllers/*.php') as $cf) { require_once $cf; }
if (function_exists('lapse_run_due')) {
    try { lapse_run_due(); } catch (Throwable $ex) { error_log('lapse_run_due: ' . $ex->getMessage()); }
}
$force = in_array('--now', $argv ?? [], true);
$today = date('Y-m-d');
if (!$force && (int) date('G') !== 16) { exit; }
if (!$force && closedown_setting('closedown_auto_sent') === $today) { exit; }
echo closedown_send($today, true) ? "sent\n" : "failed\n";
