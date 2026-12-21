<?php
declare(strict_types=1);

// Where the private app folder lives. On cPanel: /home/catalans/ops_app
// (outside public_html). Locally it sits next to this folder.
$candidates = [
    __DIR__ . '/../app',
    dirname(__DIR__, 3) . '/ops_app',
];
$appDir = null;
foreach ($candidates as $c) {
    if (is_file($c . '/bootstrap.php')) {
        $appDir = $c;
        break;
    }
}
if ($appDir === null) {
    http_response_code(500);
    exit('Ops app folder not found.');
}

require $appDir . '/bootstrap.php';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-src https://www.youtube-nocookie.com; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'");

Auth::startSession();

$router = new Router();
require APP_ROOT . '/routes.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = preg_replace('#^/index\.php#', '', $path) ?: '/';
try {
    $router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $path);
} catch (Throwable $ex) {
    error_log((string) $ex);
    http_response_code(500);
    if (config('debug')) {
        echo '<pre>' . e((string) $ex) . '</pre>';
    } else {
        echo 'Something went wrong. The error has been logged.';
    }
}
