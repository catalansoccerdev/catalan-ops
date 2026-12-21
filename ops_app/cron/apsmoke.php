<?php
if (PHP_SAPI !== 'cli') { exit; }
$app = dirname(__DIR__);
@unlink("$app/storage/apsmoke.json");
require "$app/bootstrap.php";
$_SESSION = ['user_id' => (int) ($argv[1] ?? 1)];
$_GET = [];
foreach (glob("$app/controllers/*.php") as $cf) { require_once $cf; }
$out = ['err' => [], 'warn' => []];
set_error_handler(function ($no, $str, $file, $line) use (&$out) {
    if ($no & (E_WARNING | E_NOTICE | E_USER_WARNING)) { $out['warn'][] = $str . ' @' . basename($file) . ':' . $line; }
    return true;
});
$t = function (string $name, callable $f) use (&$out) {
    try { $out[$name] = $f(); } catch (Throwable $e) { $out['err'][] = "$name: " . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine(); }
};
$t('tables', function () { ap_tables(); return true; });
$t('status', function () {
    $by = [];
    foreach (ap_status_changes() as $x) { $by[$x['rule']][] = $x['name'] . ': ' . $x['from'] . ' -> ' . $x['to']; }
    return array_map(fn ($l) => ['n' => count($l), 'sample' => array_slice($l, 0, 15)], $by);
});
$t('dd', function () {
    $c = ap_dd_candidates();
    return ['n' => count($c), 'owed' => array_sum(array_column($c, 'owed')),
        'list' => array_map(fn ($r) => $r['name'] . ' CS' . $r['legacy_id'] . ' | ' . $r['kids'] . ' | ' . $r['owed'] . ' | first ' . $r['first_class'] . ' | ' . $r['membership_status'] . ' | mob ' . (ap_mobile($r) !== '' ? 'y' : 'n'), array_values($c))];
});
$t('speed', function () { $s = ap_lead_speed(30); return ['stats' => $s['stats'], 'waiting' => count($s['waiting'])]; });
$t('risk', function () { $r = ap_at_risk(); return ['total' => $r['total'], 'high' => $r['high'], 'members' => $r['members'], 'top' => array_slice(array_map(fn ($x) => $x['name'] . ' ' . $x['score'] . ' ' . implode('; ', $x['why']), $r['rows']), 0, 10)]; });
$t('recon', function () { $r = ap_recon(date('Y-m')); unset($r['ops']); $r['breathe_open'] = count($r['breathe_open']); $r['sd'] = count($r['sd']); return $r; });
$t('forecast', fn () => ap_forecast());
$t('weekly', function () { [$s, $txt] = ap_weekly_build(date('Y-m-d', strtotime('monday this week -7 days')), ['at' => '', 'outstanding' => 1, 'nodd' => 2, 'nodd_fams' => 3]); return $s . "\n" . $txt; });
$page = function (string $fn) {
    ob_start();
    try { $fn(); } finally { $h = (string) ob_get_clean(); }
    if (preg_match('/(Fatal error|Warning:|Notice:|Uncaught)[^<]{0,200}/', $h, $m)) { throw new RuntimeException('page shows: ' . $m[0]); }
    return strlen($h);
};
foreach (['report_autopilot', 'report_at_risk', 'report_reconcile', 'report_forecast', 'dashboard', 'dashboard_overview'] as $fn) {
    $t('page_' . $fn, fn () => $page($fn));
}
$t('panels', function () {
    $fam = fn (array $r, string $idKey = 'id', string $nameKey = 'name') => '<a href="/families/' . (int) $r[$idKey] . '">' . e($r[$nameKey] ?? '') . '</a>';
    $len = [];
    foreach (['at_risk', 'lead_speed', 'forecast'] as $key) {
        $d = ('dash_panel_' . $key)();
        ob_start();
        include APP_ROOT . '/views/mydash/_ap_panel.php';
        $len[$key] = strlen((string) ob_get_clean());
        $len[$key . '_count'] = dash_panel_count($key, $d);
    }
    return $len;
});
$t('mx', fn () => function_exists('mx_send'));
file_put_contents("$app/storage/apsmoke.json", json_encode($out, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
