<?php
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../bootstrap.php';
$_SESSION = [];
foreach (glob(APP_ROOT . '/controllers/*.php') as $f) { require_once $f; }
$r = [];
try {
  $from = lapse_term_start(); $r['term_start'] = $from;
  $rows = lapse_report_rows($from, date('Y-m-d'));
  $r['rows'] = count($rows);
  $r['states'] = array_count_values(array_column($rows, 'state'));
  $r['sample'] = array_map(fn($x) => [$x['family_name'], $x['effective_on'], $x['state'], array_values($x['kids'])], array_slice($rows, 0, 3));
  $r['incoming'] = [];
  foreach (lapse_classes() as $c) { $r['incoming'][$c['name']] = count(lapse_incoming((int) $c['id'])); }
  $from2 = $from; $to = date('Y-m-d'); ob_start(); extract(['rows' => $rows, 'from' => $from2, 'to' => $to]); $_SERVER['REQUEST_URI'] = '/reports/lapses'; require APP_ROOT . '/views/reports/lapses.php'; $html = ob_get_clean(); $r['view_len'] = strlen($html);
  $r['ok'] = true;
} catch (Throwable $e) { $r['err'] = $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine(); }
echo json_encode($r);
