<?php
// Payment reminder emails (card schedules, recurring card days, cash in person). Cron runs this hourly;
// it sends at 10am UK time for payments due tomorrow. Each reminder only ever goes once.
// Send now (for a test): php cron/payment_reminders.php --now
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; } if (is_file(__DIR__ . '/_beat.php')) { require_once __DIR__ . '/_beat.php'; } // heartbeat for the nightly health check (cron/health.php)
require __DIR__ . '/../bootstrap.php';
$_SESSION = [];
foreach (['booking', 'cardsched', 'rcday', 'mydash', 'sales', 'payreminders'] as $f) {
    require_once APP_ROOT . "/controllers/$f.php";
}
$force = in_array('--now', $argv ?? [], true);
if (!$force && (int) date('G') !== PAYREM_HOUR) { exit; }
if (!payrem_on()) { exit; }
[$sent, $noEmail, $failed] = payrem_send(date('Y-m-d', strtotime('+1 day')));
echo "sent $sent, no email $noEmail, failed $failed\n";