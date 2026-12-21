<?php
// Ops Mail: keep the mail index in step with the server's mailboxes (see controllers/mailcore.php). Cron: every 2 minutes.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; } if (is_file(__DIR__ . '/_beat.php')) { require_once __DIR__ . '/_beat.php'; } // heartbeat for the nightly health check (cron/health.php)
require __DIR__ . '/../bootstrap.php';
$_SESSION = [];
foreach (glob(APP_ROOT . '/controllers/*.php') as $cf) { require_once $cf; }
try {
    $r = mx_sync(100, 4000);
    if (!empty($r['parsed']) || !empty($r['pending'])) {
        @file_put_contents(APP_ROOT . '/storage/mail_sync.log', date('Y-m-d H:i:s') . ' ' . json_encode($r) . "\n", FILE_APPEND);
    }
} catch (Throwable $ex) {
    error_log('mail sync: ' . $ex->getMessage());
}
