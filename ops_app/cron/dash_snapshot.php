<?php
// Dashboard history (20 Nov 2026): saves every member of staff's dashboard as it looks now. Cron: 11:55pm daily.
// With a user id: saves just that person's (called by dash_snapshot_all, one process each).
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; } if (is_file(__DIR__ . '/_beat.php')) { require_once __DIR__ . '/_beat.php'; } // heartbeat for the nightly health check (cron/health.php)
require __DIR__ . '/../bootstrap.php';
$_SESSION = [];
$_GET = [];
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';
foreach (glob(APP_ROOT . '/controllers/*.php') as $cf) { require_once $cf; }
$uid = (int) ($argv[1] ?? 0);
if ($uid > 0) {
    echo dash_snapshot_user($uid) ? 'ok' : 'fail';
    exit;
}
echo json_encode(dash_snapshot_all()) . "\n";
