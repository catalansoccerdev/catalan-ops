<?php
$base = dirname(__DIR__);
file_put_contents(__FILE__, "<?php // one-off, finished\n");
$o = [];
register_shutdown_function(function () use (&$o, $base) { $o['last_error'] = error_get_last(); file_put_contents("$base/storage/xmas_log.json", json_encode($o, JSON_PRETTY_PRINT)); });
try {
require "$base/bootstrap.php";
foreach (glob("$base/controllers/*.php") as $f) { require_once $f; }
$db = camp_db();
$o['crm_camp'] = $db->query("SELECT * FROM camps WHERE title = 'Christmas Camp 2026'")->fetchAll();
$o['crm_closed'] = array_map(fn($r) => date('Y-m-d D H:i', (int) $r['closeddate']), $db->query('SELECT closeddate FROM camps_closed_dates WHERE closeddate > ' . strtotime('2026-12-01'))->fetchAll());
$o['ops_camp'] = Db::all("SELECT * FROM camps WHERE title LIKE 'Christmas Camp 2026%'");
} catch (Throwable $e) { $o['ex'] = $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine(); }
