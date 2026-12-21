<?php
// Scheduled-job heartbeat (21 Dec 2026). Each cron job includes this file, so the nightly health check (cron/health.php)
// can tell a job that ran and finished from one that crashed or stopped running. Writes storage/cron/<job>.json:
// last_run, seconds, ok, and for the last crash: last_fail + last_error. Never stops the job it's in.
if (PHP_SAPI === 'cli' && !defined('OPS_BEAT')) {
    define('OPS_BEAT', 1);
    $GLOBALS['__ops_beat'] = ['name' => preg_replace('/[^a-z0-9_]/i', '', basename((string) ($_SERVER['argv'][0] ?? 'cron'), '.php')) ?: 'cron', 'start' => microtime(true)];
    register_shutdown_function(function () {
        try {
            $b = $GLOBALS['__ops_beat'];
            $dir = dirname(__DIR__) . '/storage/cron';
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            $e = error_get_last();
            $fatal = $e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR], true);
            $f = $dir . '/' . $b['name'] . '.json';
            $old = is_file($f) ? (json_decode((string) @file_get_contents($f), true) ?: []) : [];
            $r = ['last_run' => date('Y-m-d H:i:s', (int) $b['start']), 'seconds' => round(microtime(true) - $b['start'], 1), 'ok' => !$fatal,
                'last_fail' => $old['last_fail'] ?? null, 'last_error' => $old['last_error'] ?? null];
            if ($fatal) {
                $r['last_fail'] = $r['last_run'];
                $r['last_error'] = substr((string) $e['message'], 0, 300) . ' @' . basename((string) $e['file']) . ':' . (int) $e['line'];
            }
            @file_put_contents($f . '.tmp', json_encode($r));
            @rename($f . '.tmp', $f);
        } catch (Throwable $x) {
            // a heartbeat must never break the job
        }
    });
}
