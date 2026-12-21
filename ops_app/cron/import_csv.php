<?php
// Command-line CSV import: php app/cron/import_csv.php /path/to/export.csv
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || empty($argv[1])) { exit("usage: php import_csv.php file.csv\n"); }
require __DIR__ . '/../bootstrap.php';
$_SESSION = [];
print_r(CsvImporter::import($argv[1]));
