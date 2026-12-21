<?php
// Command-line database update: php app/cron/migrate.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../bootstrap.php';
print_r(Migrator::run());
