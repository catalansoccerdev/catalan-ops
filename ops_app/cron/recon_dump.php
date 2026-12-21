<?php
// One-off read-only dump of Camp CRM money for a day, for the cash-up check (26 Oct 2026). CLI only.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../bootstrap.php';
$_SESSION = [];
foreach (glob(APP_ROOT . '/controllers/*.php') as $cf) { require_once $cf; }
$db = camp_db();
$d = '2026-10-26';
$a = strtotime("$d 00:00:00 Europe/London");
$out = ['ledger_cols' => array_column($db->query('SHOW COLUMNS FROM ledger')->fetchAll(), 'Field')];
$st = $db->prepare('SELECT * FROM ledger WHERE date BETWEEN ? AND ? ORDER BY idx');
$st->execute([$a, $a + 86399]);
$out['ledger'] = $st->fetchAll(PDO::FETCH_ASSOC);
$st = $db->prepare('SELECT * FROM ledger WHERE date >= ? ORDER BY idx DESC LIMIT 5');
$st->execute([$a - 3 * 86400]);
$out['ledger_recent'] = $st->fetchAll(PDO::FETCH_ASSOC);
$st = $db->prepare('SELECT FROM_UNIXTIME(bdate, "%Y-%m-%d") d, paymethod, paidwhen, COUNT(*) n, SUM(paid) paid FROM camps_bookings WHERE bdate BETWEEN ? AND ? AND flag <> 1 GROUP BY d, paymethod, paidwhen');
$st->execute([$a, $a + 5 * 86400]);
$out['week_bookings'] = $st->fetchAll(PDO::FETCH_ASSOC);
$st = $db->prepare('SELECT player, paymethod, paidwhen, paid, addon_am, addon_pm FROM camps_bookings WHERE bdate BETWEEN ? AND ? AND flag <> 1');
$st->execute([$a, $a + 86399]);
$out['day_rows'] = $st->fetchAll(PDO::FETCH_ASSOC);
file_put_contents(APP_ROOT . '/storage/recon-' . $d . '.json', json_encode($out, JSON_PRETTY_PRINT));
