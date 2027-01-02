<?php
// New Direct Debit confirmation emails → Ops (see controllers/ddmail.php). Cron: every 15 minutes.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; } if (is_file(__DIR__ . '/_beat.php')) { require_once __DIR__ . '/_beat.php'; } // heartbeat for the nightly health check (cron/health.php)
require __DIR__ . '/../bootstrap.php';
$_SESSION = [];
foreach (glob(APP_ROOT . '/controllers/*.php') as $cf) { require_once $cf; }
$r = ddmail_scan(3, true);
try {
    if (function_exists('custmail_scan')) {
        $c = custmail_scan(3);
        if ($c['task'] || $c['no customer']) {
            echo 'Customer emails: ' . json_encode($c) . "\n";
        }
    }
} catch (Throwable $ex) {
    error_log('custmail: ' . $ex->getMessage());
}
try {
    if (function_exists('campmail_scan')) {
        $k = campmail_scan(3);
        if ($k['book'] || $k['check']) {
            echo 'Camp emails: ' . json_encode($k) . "\n";
        }
    }
} catch (Throwable $ex) {
    error_log('campmail: ' . $ex->getMessage());
}
if ($r) {
    echo count($r) . " DD emails: " . implode(', ', array_map(fn($x) => $x['ref'] . '=' . $x['outcome'], $r)) . "\n";
}

// 16 Nov 2026: Breathe Payments card emails (accounts@) → payments, declined tags and chase tasks (controllers/cardmail.php)
try {
    if (function_exists('cardmail_scan')) {
        $cm = cardmail_scan(3, true);
        // 20 Nov 2026: re-check payments that couldn't be matched to a customer yet (for 7 days)
        $cr = function_exists('cardmail_recheck') ? cardmail_recheck(7) : ['matched' => 0];
        if (!empty($cr['matched'])) {
            echo 'Card payments matched later: ' . json_encode($cr['rows']) . "\n";
        }
        $cs = function_exists('cardmail_sms_run') ? cardmail_sms_run() : [];
        if (!empty($cs['sent']) || !empty($cs['failed'])) {
            echo 'Card fail texts: ' . json_encode($cs) . "\n";
        }
        if ($cm['recorded'] || $cm['declined'] || $cm['task_record']) {
            echo 'Card emails: ' . json_encode(array_diff_key($cm, ['rows' => 1])) . "\n";
        }
    }
} catch (Throwable $ex) {
    error_log('cardmail: ' . $ex->getMessage());
}

// 2 Jan 2027: check every Breathe payment against invoices, Masterclass and camps; tick off "record it" tasks that are covered
try {
    if (function_exists('brc_run')) {
        $bc = brc_run(true);
        if (!empty($bc['closed'])) {
            echo 'Breathe check: ' . json_encode($bc) . "\n";
        }
    }
} catch (Throwable $ex) {
    error_log('breathe check: ' . $ex->getMessage());
}
