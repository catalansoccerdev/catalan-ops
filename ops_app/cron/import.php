<?php
// Command-line import (for testing, or a cron job): php app/cron/import.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../bootstrap.php';
$_SESSION = [];
do {
    $r = LegacyImporter::runBatch(25);
    echo json_encode($r), PHP_EOL;
} while (empty($r['finished']) && empty($r['error']));
