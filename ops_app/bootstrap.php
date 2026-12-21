<?php
declare(strict_types=1);

define('APP_ROOT', __DIR__);

$configFile = APP_ROOT . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Ops is not configured yet: copy app/config.sample.php to app/config.php and fill it in.');
}
$GLOBALS['config'] = require $configFile;

date_default_timezone_set(config('timezone', 'Europe/London'));
error_reporting(E_ALL);
ini_set('display_errors', config('debug') ? '1' : '0');
ini_set('log_errors', '1');
if (!is_dir(APP_ROOT . '/storage')) {
    @mkdir(APP_ROOT . '/storage', 0750, true);
}
ini_set('error_log', APP_ROOT . '/storage/error.log');

require APP_ROOT . '/src/helpers.php';
require APP_ROOT . '/src/features.php';
require APP_ROOT . '/src/Db.php';
require APP_ROOT . '/src/Auth.php';
require APP_ROOT . '/src/Router.php';
require APP_ROOT . '/src/Migrator.php';
require APP_ROOT . '/src/Pdf.php';
require APP_ROOT . '/src/LegacyImporter.php';
require APP_ROOT . '/src/CsvImporter.php';
require APP_ROOT . '/src/RotaImport.php';

function config(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['config'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}
