<?php
declare(strict_types=1);
// Coach check-in push reminders. Cron: every 5 minutes.
if (PHP_SAPI !== 'cli') { exit; }
require dirname(__DIR__) . '/bootstrap.php';
foreach (glob(APP_ROOT . '/controllers/*.php') as $f) { require_once $f; }
try {
    $sent = coach_push_run();
    if ($sent) {
        file_put_contents(APP_ROOT . '/storage/coach_push.log', date('Y-m-d H:i') . ' ' . implode('; ', $sent) . "\n", FILE_APPEND);
    }
} catch (Throwable $ex) {
    error_log('coach_push: ' . $ex);
}
