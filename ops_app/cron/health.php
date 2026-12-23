<?php
// Nightly health check (21 Dec 2026). Matt: "Ops would email you any new errors, failed scheduled jobs, or data that
// doesn't add up, so problems don't sit unnoticed until someone hits them."
// Started once a morning by cron/deploy.php (from config.php 'health_hour', default 7am), so it needs no cron line of
// its own. By hand: php cron/health.php --now (prints the report) or --email (prints and sends it). --dry: also
// leaves the state alone (where each log is up to, last counts), for an extra run that mustn't shift the morning's report.
// Email: config.php 'health_to' (default inbox@catalansoccer.com). Writes storage/health_last.json; deploy.php publishes
// it to the GitHub branch deploy-status as health.json.
//   Errors      new lines in the PHP error logs (Ops, parent portal, cards app, website folders) since the last check
//   Jobs        each scheduled job's heartbeat (cron/_beat.php): late, or crashed in the last 24 hours
//   Deploys     the last 24 hours of storage/deploy.log; the deploy job itself still running; autosave push failures
//   Data        the Data check page's counts, with the change since the last check
//   Disk        free space under /home/catalans when it's low
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
require dirname(__DIR__) . '/bootstrap.php';
foreach (glob(APP_ROOT . '/controllers/*.php') as $hlf) { require_once $hlf; }

const HL_JOBS = [ // job => [minutes between runs it may miss before it counts as stopped, label, how often it runs]
    'mail_sync' => [15, 'Mail sync', 'every 2 minutes'],
    'coach_push' => [20, 'Coach push reminders', 'every 5 minutes'],
    'autopilot' => [20, 'Autopilot', 'every 5 minutes'],
    'dd_mail' => [50, 'DD confirmation emails', 'every 15 minutes'],
    'git_autosave' => [50, 'GitHub autosave', 'every 15 minutes'],
    'payment_reminders' => [130, 'Payment reminders', 'hourly'],
    'sales_closedown' => [130, 'Sales closedown', 'hourly'],
    'dash_snapshot' => [1560, 'Dashboard history', 'nightly'],
];

$H = dirname(APP_ROOT);
$S = APP_ROOT . '/storage';
$args = $_SERVER['argv'] ?? [];
$dry = in_array('--dry', $args, true);
$send = in_array('--email', $args, true) && !$dry;
$stateFile = $S . '/health_state.json';
$st = is_file($stateFile) ? (json_decode((string) file_get_contents($stateFile), true) ?: []) : [];
$now = time();
$problems = [];
$sections = [];
$ago = function (int $t) use ($now): string {
    $m = (int) round(($now - $t) / 60);
    return $m < 2 ? 'just now' : ($m < 120 ? $m . ' min ago' : ($m < 2880 ? round($m / 60) . ' hours ago' : round($m / 1440) . ' days ago'));
};

/* ---- Errors ---- */
$logs = [
    'Ops' => APP_ROOT . '/storage/error.log',
    'Parent portal' => APP_ROOT . '/storage/portal_error.log',
    'Cards app' => APP_ROOT . '/storage/cardsapp_error.log',
    'Ops (folder log)' => APP_ROOT . '/error_log',
    'Ops (PHP log)' => $H . '/logs/php.error.log',
    'Website' => $H . '/public_html/error_log',
    'Parent portal folder' => $H . '/public_html/account/error_log',
    'Cards folder' => $H . '/public_html/cards/error_log',
    'Ops web folder' => $H . '/public_html/ops/public/error_log',
];
foreach (glob(APP_ROOT . '/storage/*error*.log') ?: [] as $extra) {
    if (!in_array($extra, $logs, true) && basename($extra) !== 'deploy_smoke.log') {
        $logs[basename($extra)] = $extra;
    }
}
$off = $st['offsets'] ?? [];
$first = !isset($st['offsets']);
$groups = [];
$perLog = [];
foreach ($logs as $label => $path) {
    if (!is_file($path)) {
        unset($off[$path]); // gone (deleted or rotated away): if it comes back, it's read from its start
        continue;
    }
    clearstatcache(true, $path);
    $size = (int) filesize($path);
    $ino = (int) fileinode($path);
    [$was, $wasIno] = $off[$path] ?? [null, null];
    $off[$path] = [$size, $ino];
    if ($was === null && $first) {
        continue; // the very first check: every log is watched from now on
    }
    // A log that appeared since the last check is read from its start; a rotated or emptied one too
    $from = ($was === null || $wasIno !== $ino || $size < $was) ? 0 : (int) $was;
    if ($size <= $from) {
        continue;
    }
    $fh = fopen($path, 'r');
    fseek($fh, max($from, $size - 3 * 1048576));
    $data = (string) stream_get_contents($fh);
    fclose($fh);
    $n = 0;
    foreach (preg_split('/\R/', $data) as $line) {
        if (!preg_match('/^\[[^\]]{8,40}\]\s*(.+)$/', $line, $m)) {
            continue; // stack trace lines etc. belong to the entry above
        }
        $n++;
        $msg = (string) preg_replace('/^PHP\s+/', '', trim($m[1]));
        $where = preg_match('/ in (\/\S+?\.php)(?: on line |:)(\d+)/', $msg, $w) ? basename($w[1]) . ':' . $w[2] : '';
        $text = trim((string) preg_replace('/ in \/\S+?\.php(?: on line |:)\d+.*$/s', '', $msg));
        $serious = (bool) preg_match('/Fatal|Uncaught|Exception|Error:|Parse error/i', $text) && !preg_match('/^(Warning|Notice|Deprecated)/i', $text);
        $key = $label . '|' . preg_replace(['/"[^"]*"/', "/'[^']*'/", '/\d+/'], ['"…"', "'…'", '#'], $text) . '|' . $where; // same message, other values: one group
        $groups[$key] ??= ['log' => $label, 'text' => mb_substr($text, 0, 220), 'where' => $where, 'n' => 0, 'serious' => $serious];
        $groups[$key]['n']++;
    }
    if ($n) {
        $perLog[$label] = $n;
    }
}
uasort($groups, fn($a, $b) => [$b['serious'], $b['n']] <=> [$a['serious'], $a['n']]);
$errTotal = array_sum($perLog);
$serious = array_sum(array_map(fn($g) => $g['serious'] ? $g['n'] : 0, $groups));
$lines = [];
if ($first) {
    $lines[] = 'First check: the error logs are watched from now on, so tomorrow shows what\'s new.';
} elseif (!$errTotal) {
    $lines[] = 'No new errors.';
} else {
    $lines[] = $errTotal . ' new error log entr' . ($errTotal === 1 ? 'y' : 'ies') . ($serious ? ' (' . $serious . ' serious)' : '') . ': '
        . implode(', ', array_map(fn($k, $v) => "$k $v", array_keys($perLog), $perLog)) . '.';
    foreach (array_slice($groups, 0, 8) as $g) {
        $lines[] = '  ' . $g['n'] . '× ' . ($g['serious'] ? '[serious] ' : '') . $g['text'] . ($g['where'] ? ' @' . $g['where'] : '') . ' (' . $g['log'] . ')';
    }
    if (count($groups) > 8) {
        $lines[] = '  … and ' . (count($groups) - 8) . ' other kinds.';
    }
    if ($serious) {
        $problems[] = $serious . ' serious error' . ($serious === 1 ? '' : 's') . ' in the logs';
    }
}
$sections['ERRORS'] = $lines;

/* ---- Scheduled jobs ---- */
$st['beat_since'] ??= date('Y-m-d H:i:s');
$beatOld = $now - strtotime((string) $st['beat_since']) > 86400; // a job with no heartbeat after a day isn't running
$lines = [];
foreach (HL_JOBS as $job => [$late, $label, $every]) {
    $f = $S . '/cron/' . $job . '.json';
    $b = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
    if (!$b) {
        $lines[] = sprintf('  %-24s %s', $label, $beatOld ? 'NO REPORT since ' . $st['beat_since'] . ' (runs ' . $every . ')' : 'no report yet');
        if ($beatOld) {
            $problems[] = $label . ' hasn\'t reported since the heartbeat was added';
        }
        continue;
    }
    $t = (int) strtotime((string) $b['last_run']);
    $err1 = (string) strtok((string) ($b['last_error'] ?? ''), "\n");
    $msg = ($b['ok'] ?? true) ? 'ok, ' . $ago($t) : 'CRASHED ' . $ago($t) . ': ' . $err1;
    if ($now - $t > $late * 60) {
        $msg = 'LATE: last ran ' . $ago($t) . ' (runs ' . $every . ')';
        $problems[] = $label . ' last ran ' . $ago($t);
    } elseif (!($b['ok'] ?? true)) {
        $problems[] = $label . ' crashed on its last run';
    } elseif (!empty($b['last_fail']) && $now - strtotime((string) $b['last_fail']) < 86400) {
        $msg .= '; crashed at ' . date('H:i', (int) strtotime((string) $b['last_fail'])) . ': ' . $err1;
        $problems[] = $label . ' crashed at ' . date('j M H:i', (int) strtotime((string) $b['last_fail']));
    }
    $lines[] = sprintf('  %-24s %s', $label, $msg);
}
$ds = is_file($S . '/deploy_status.json') ? (json_decode((string) file_get_contents($S . '/deploy_status.json'), true) ?: []) : [];
$dt = isset($ds['checked_at']) ? (int) strtotime((string) $ds['checked_at']) : 0;
$lines[] = sprintf('  %-24s %s', 'Deploys from GitHub', $dt && $now - $dt < 600 ? 'ok, ' . $ago($dt) : 'LATE: last ran ' . ($dt ? $ago($dt) : 'never'));
if (!$dt || $now - $dt >= 600) {
    $problems[] = $dt ? 'the deploy job last ran ' . $ago($dt) : 'the deploy job has never run';
}
$sections['SCHEDULED JOBS'] = $lines;

/* ---- Deploys and autosave, last 24 hours ---- */
$since = date('Y-m-d H:i:s', $now - 86400);
$lines = [];
$dep = ['deployed' => 0, 'failed' => []];
foreach (is_file($S . '/deploy.log') ? (array) file($S . '/deploy.log', FILE_IGNORE_NEW_LINES) : [] as $l) {
    if (substr($l, 0, 19) < $since) {
        continue;
    }
    if (str_contains($l, ' deployed ')) {
        $dep['deployed']++;
    } elseif (str_contains($l, ' FAILED ')) {
        $dep['failed'][] = mb_substr($l, 0, 240);
    }
}
$lines[] = $dep['deployed'] . ' deployed, ' . count($dep['failed']) . ' refused or rolled back.';
foreach ($dep['failed'] as $l) {
    $lines[] = '  ' . $l;
}
if ($dep['failed']) {
    $problems[] = count($dep['failed']) . ' deploy' . (count($dep['failed']) === 1 ? '' : 's') . ' refused or rolled back';
}
$pushFails = 0;
foreach (is_file($S . '/git_autosave.log') ? (array) file($S . '/git_autosave.log', FILE_IGNORE_NEW_LINES) : [] as $l) {
    if (substr($l, 0, 19) >= $since && str_contains($l, 'push:') && !str_contains($l, 'push ok') && !str_contains($l, 'Permanently added')) {
        $pushFails++;
    }
}
if ($pushFails) {
    $lines[] = 'GitHub autosave: ' . $pushFails . ' push' . ($pushFails === 1 ? '' : 'es') . ' to main failed (normal for a minute or two while a GitHub change waits to deploy).';
    if ($pushFails > 4) {
        $problems[] = 'the GitHub autosave failed to push ' . $pushFails . ' times';
    }
}
$sections['DEPLOYS (last 24 hours)'] = $lines;

/* ---- Data check ---- */
$lines = ['https://ops.catalansoccer.com/reports/data-check'];
$counts = [];
try {
    $counts = dc_counts();
} catch (Throwable $e) {
    $lines[] = 'The data check couldn\'t run: ' . $e->getMessage();
    $problems[] = 'the data check couldn\'t run';
}
$prev = $st['counts'] ?? [];
$newData = 0;
foreach ($counts as $k => $n) {
    if ($n === null) {
        $lines[] = sprintf('  %-52s %s', DC_SECTIONS[$k], 'couldn\'t run');
        continue;
    }
    $d = isset($prev[$k]) && $prev[$k] !== null ? $n - (int) $prev[$k] : null;
    $newData += max(0, (int) $d);
    $lines[] = sprintf('  %-52s %d%s', DC_SECTIONS[$k], $n, $d ? ' (' . ($d > 0 ? '+' : '') . $d . ' since the last check)' : '');
}
$sections['DATA CHECK'] = $lines;

/* ---- Camp cash-up (controllers/campcashup.php): the last few days with camp money taken ---- */
if (function_exists('cashup_health')) {
    $lines = [];
    try {
        for ($i = 4; $i >= 1; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            if ($d < '2026-12-22') { // the cash-up screen started on 21 Dec 2026
                continue;
            }
            foreach (cashup_health($d) as $l) {
                $lines[] = '  ' . $l;
                if (str_contains($l, 'not signed off') || str_contains($l, 'changed after')) {
                    $problems[] = lcfirst($l);
                }
            }
        }
    } catch (Throwable $e) {
        $lines[] = '  The cash-up check couldn\'t run: ' . $e->getMessage();
    }
    if ($lines) {
        array_unshift($lines, 'https://ops.catalansoccer.com/camps/cashup');
        $sections['CAMP CASH-UP'] = $lines;
    }
}

/* ---- Smart Debit (controllers/sdrecon.php): collections not on an invoice yet, and who still owes after the latest run ---- */
if (function_exists('sd_to_sort_count')) {
    $lines = [];
    try {
        $ts = sd_to_sort_count();
        if ($ts['n']) {
            $lines[] = '  ' . $ts['n'] . ' collection' . ($ts['n'] === 1 ? '' : 's') . ' (' . money($ts['total']) . ') not on an invoice yet: Invoices > Smart Debit import > Review';
            $problems[] = $ts['n'] . ' Smart Debit collection' . ($ts['n'] === 1 ? '' : 's') . ' not on an invoice yet';
        }
        $last = Db::one("SELECT id FROM payment_batches WHERE rule = 'Smart Debit import' AND created_at >= NOW() - INTERVAL 40 DAY ORDER BY id DESC LIMIT 1");
        if ($last) {
            $rd = sd_run_data((int) $last['id']);
            $ow = sd_owing($rd['due'], (int) $last['id'], $rd['lines']);
            $lines[] = '  Still owing after the ' . fdate($rd['due'], 'j M') . ' run: ' . count($ow['rows']) . ' famil' . (count($ow['rows']) === 1 ? 'y' : 'ies') . ', ' . money($ow['total'])
                . ' (' . implode(', ', array_map(fn ($k) => $ow['counts'][$k] . ' ' . lcfirst(SD_OWING_WHY[$k]), array_keys(array_filter($ow['counts'])))) . ')';
        }
    } catch (Throwable $e) {
        $lines[] = '  The Smart Debit check couldn\'t run: ' . $e->getMessage();
    }
    if ($lines) {
        array_unshift($lines, 'https://ops.catalansoccer.com/invoices/smart-debit/run');
        $sections['SMART DEBIT'] = $lines;
    }
}

/* ---- Leavers and the sales funnel (leavereasons.php, salesfunnel.php): counts only, no names ---- */
if (function_exists('lr_leavers') && function_exists('sf_rows')) {
    try {
        $lines = [];
        $terms = lr_terms();
        foreach ($terms as $t) {
            if (lr_term_class_ids(term_range(date('Y-m-d', strtotime($t[1] . ' +1 day'))))) {
                $lv = lr_leavers($t)['rows'];
                $none = count(array_filter($lv, fn ($r) => $r['key'] === 'unknown' || $r['from'] === 'none'));
                $top = lr_count(array_filter($lv, fn ($r) => $r['key'] !== 'unknown'), 'key');
                $lines[] = '  Leaving after ' . $t[2] . ': ' . count($lv) . ' children, ' . $none . ' with no reason yet'
                    . ($top ? '; top reasons: ' . implode(', ', array_map(fn ($k, $v) => lr_label((string) $k) . ' ' . $v, array_keys(array_slice($top, 0, 3, true)), array_slice($top, 0, 3, true))) : '') . '.';
                break;
            }
        }
        $sf = sf_sum(sf_rows(date('Y-m-d', strtotime('-30 days')), date('Y-m-d')));
        $lines[] = '  Sales funnel, last 30 days: ' . $sf['n'] . ' new enquiries, ' . $sf['texted'] . ' texted automatically, ' . $sf['contacted'] . ' called, ' . $sf['trial'] . ' trial or booked, ' . $sf['member'] . ' members'
            . ($sf['hours'] !== null ? '; first call in ' . round($sf['hours'], 1) . ' h (median)' : '') . '.';
        array_unshift($lines, 'https://ops.catalansoccer.com/reports/leavers and /reports/funnel');
        $sections['LEAVERS AND SALES'] = $lines;
    } catch (Throwable $e) {
        $sections['LEAVERS AND SALES'] = ['  Couldn\'t work these out: ' . $e->getMessage()];
    }
}

/* ---- Profit and loss (profitloss.php): who can see it and what's missing. No money: this goes to inbox@ and GitHub ---- */
if (function_exists('pl_health')) {
    try {
        $h = pl_health();
        $lines = ['  Seen by: ' . implode(', ', $h['who']) . '. Costs added: ' . $h['costs'] . '. Kit items on sale with no cost price: ' . $h['kit_no_cost']
            . '. Mega Card print cost set: ' . ($h['mega_cost'] ? 'yes' : 'no') . '.'];
        if (in_array('someone else', $h['who'], true)) {
            $problems[] = 'the profit and loss page is open to someone other than Ben and Matt';
        }
        $sections['PROFIT AND LOSS'] = $lines;
    } catch (Throwable $e) {
        $sections['PROFIT AND LOSS'] = ['  Couldn\'t check: ' . $e->getMessage()];
    }
}

/* ---- One-off (23 Dec 2026): parent portal launch check. Counts and camp dates only, no names ---- */
try {
    $v = fn (string $sql, array $p = []) => Db::value($sql, $p);
    $lines = ['  Switches: portal_camps=' . bk_get('portal_camps', '') . ', portal_pay=' . (bk_get('portal_pay', '') ?: '(unset = test)') . ', pay test families=' . bk_get('portal_pay_families', '')
        . ', portal_requests_to=' . (setting('portal_requests_to', '') !== '' ? 'set' : 'unset')];
    foreach (Db::all("SELECT c.id, c.title, c.live, MIN(w.week_start) a, MAX(w.week_start) b, COUNT(*) weeks FROM camps c JOIN camp_weeks w ON w.camp_id = c.id
                      GROUP BY c.id, c.title, c.live HAVING b >= CURDATE() - INTERVAL 4 DAY ORDER BY a") as $c) {
        $lines[] = '  Camp ' . (int) $c['id'] . ' "' . $c['title'] . '" live=' . (int) $c['live'] . ' weeks ' . $c['a'] . ' to ' . $c['b'] . ' (' . (int) $c['weeks'] . '), days booked ' . (int) $v('SELECT COUNT(*) FROM camp_bookings WHERE cancelled = 0 AND day BETWEEN ? AND ? + INTERVAL 4 DAY', [$c['a'], $c['b']]);
    }
    $lines[] = '  Closed camp days from today: ' . implode(', ', array_column(Db::all('SELECT day FROM camp_closed_dates WHERE day >= CURDATE() ORDER BY day LIMIT 15'), 'day'));
    $lines[] = '  Portal camp orders: ' . implode(', ', array_map(fn ($r) => $r['status'] . ' ' . $r['n'], pl_try(fn () => Db::all('SELECT status, COUNT(*) n FROM portal_camp_orders GROUP BY status'))));
    $jan = "SELECT DISTINCT f.id FROM families f JOIN children c ON c.family_id = f.id JOIN enrolments e ON e.child_id = c.id AND e.status = 'active' AND e.trial = 0
            JOIN programmes p ON p.id = e.programme_id AND p.type = 'class' AND p.status IN ('live', 'pending') AND p.archived = 0 AND p.name LIKE '%Jan-Mar 2027%' AND p.name NOT LIKE 'Lapsed%' AND p.name NOT LIKE 'New Members%'";
    $lines[] = '  Families with a Jan-Mar 2027 class place: ' . (int) $v("SELECT COUNT(*) FROM ($jan) x") . ', with an email: ' . (int) $v("SELECT COUNT(*) FROM families WHERE id IN ($jan) AND COALESCE(email, '') LIKE '%@%'")
        . ', with a second email: ' . (int) $v("SELECT COUNT(*) FROM families WHERE id IN ($jan) AND COALESCE(email2, '') LIKE '%@%'");
    $lines[] = '  Families with a camp day since 1 Jan 2026 and no Jan-Mar class place, with an email: ' . (int) $v("SELECT COUNT(DISTINCT b.family_id) FROM camp_bookings b JOIN families f ON f.id = b.family_id WHERE b.cancelled = 0 AND b.day >= '2026-01-01' AND b.family_id NOT IN ($jan) AND COALESCE(f.email, '') LIKE '%@%'");
    $lines[] = '  Families signed in to the parent account or cards (code used) in the last 30 days: ' . (int) $v('SELECT COUNT(DISTINCT family_id) FROM dt_login_codes WHERE used_at >= NOW() - INTERVAL 30 DAY')
        . ', ever: ' . (int) $v('SELECT COUNT(DISTINCT family_id) FROM dt_login_codes WHERE used_at IS NOT NULL');
    $lines[] = '  Parent requests open: ' . (int) pl_try(fn () => $v("SELECT COUNT(*) FROM parent_requests WHERE status NOT IN ('done', 'declined', 'cancelled')"), 0) . ', all: ' . (int) pl_try(fn () => $v('SELECT COUNT(*) FROM parent_requests'), 0);
    $sections['PORTAL LAUNCH (one-off)'] = $lines;
} catch (Throwable $e) {
    $sections['PORTAL LAUNCH (one-off)'] = ['  ' . $e->getMessage()];
}

/* ---- One-off (23 Dec 2026): how camps are stored in the old Camp CRM, to set up Feb and Easter 2027. No customer data ---- */
try {
    $cdb = camp_db();
    $cols = $cdb->query('SHOW COLUMNS FROM camps')->fetchAll(PDO::FETCH_ASSOC);
    $lines = ['  Camp CRM camps columns: ' . implode(', ', array_map(fn ($c) => $c['Field'] . ' ' . $c['Type'] . ($c['Default'] !== null ? '=' . $c['Default'] : ''), $cols))];
    foreach ($cdb->query('SELECT * FROM camps ORDER BY idx DESC LIMIT 5')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out = [];
        foreach ($r as $k => $val) {
            $out[] = $k . '=' . (preg_match('/^week\d$/', $k) && (int) $val > 0 ? $val . ' (' . date('D Y-m-d H:i', (int) $val) . ')' : mb_substr((string) $val, 0, 40));
        }
        $lines[] = '  ' . implode(' | ', $out);
    }
    $lines[] = '  Ops camps: ' . implode('; ', array_map(fn ($c) => $c['id'] . ' legacy ' . $c['legacy_id'] . ' ' . $c['title'] . ' live ' . $c['live'], Db::all('SELECT id, legacy_id, title, live FROM camps ORDER BY id DESC LIMIT 4')));
    $sections['CAMP CRM CAMPS (one-off)'] = $lines;
} catch (Throwable $e) {
    $sections['CAMP CRM CAMPS (one-off)'] = ['  ' . $e->getMessage()];
}

/* ---- Birthday present email (birthdaymail.php): counts only, no names ---- */
if (function_exists('bday_cfg')) {
    try {
        bday_tables();
        $cfg = bday_cfg();
        $today = date('Y-m-d');
        $due = bday_due($today, $cfg);
        $week = (array) Db::one('SELECT SUM(ok = 1) ok, SUM(ok = 0) bad FROM bday_sent WHERE test = 0 AND sent_at >= NOW() - INTERVAL 7 DAY');
        $lines = ['https://ops.catalansoccer.com/admin/birthday-email',
            '  ' . ($cfg['on'] ? 'On' : 'Off (nothing sent)') . '. ' . ($cfg['on'] ? 'Due on the next morning run' : 'Would go today') . ': ' . array_sum(array_map('count', $due)) . ' children in ' . count($due) . ' families'
            . '. Sent in the last 7 days: ' . (int) ($week['ok'] ?? 0) . ((int) ($week['bad'] ?? 0) ? ', ' . (int) $week['bad'] . ' didn\'t send' : '')
            . '. Stopped: ' . (int) Db::value('SELECT COUNT(*) FROM bday_optout') . '. Children in a class with no date of birth: ' . bday_missing_dob() . '.'];
        if ((int) ($week['bad'] ?? 0)) {
            $problems[] = 'some birthday emails didn\'t send';
        }
        $sections['BIRTHDAY EMAIL'] = $lines;
    } catch (Throwable $e) {
        $sections['BIRTHDAY EMAIL'] = ['  Couldn\'t work this out: ' . $e->getMessage()];
    }
}

/* ---- Stripe (controllers/stripecheck.php): check with Stripe, then what's still to sort ---- */
if (function_exists('strc_sync') && function_exists('ops_is_test') && !ops_is_test()) {
    $lines = [];
    try {
        if (strc_accounts()) {
            $sync = strc_sync();
            if (!$sync['ok']) {
                $lines[] = '  Couldn\'t check Stripe: ' . ($sync['error'] ?? '');
                $problems[] = 'the Stripe check couldn\'t run';
            }
            $day = (array) Db::one("SELECT COUNT(*) n, COALESCE(SUM(captured_amount), 0) t FROM stripe_txn WHERE status = 'succeeded' AND captured = 1 AND created_at >= NOW() - INTERVAL 1 DAY");
            $lines[] = '  Taken through Stripe in the last day: ' . (int) ($day['n'] ?? 0) . ' (' . money((float) ($day['t'] ?? 0)) . ').';
            $open = strc_to_sort();
            if ($open) {
                $lines[] = '  To sort: ' . count($open) . ' (Reports > Stripe)';
                foreach (array_slice($open, 0, 8) as $t) {
                    // No names here: this report is also kept on GitHub (deploy-status, health.json)
                    $lines[] = '    ' . fdate((string) $t['created_at'], 'j M') . ' ' . money((float) ($t['captured'] ? $t['captured_amount'] : $t['amount'])) . ' '
                        . (STRC_KINDS[$t['kind']] ?? $t['kind']) . ($t['family_id'] ? ' (CS' . (int) $t['legacy_id'] . ')' : '') . ': ' . (STRC_PROBLEMS[$t['state']] ?? $t['state']);
                }
                $serious = array_filter($open, fn ($t) => in_array($t['state'], ['dispute', 'unknown', 'missing'], true));
                if ($serious) {
                    $problems[] = count($serious) . ' Stripe payment' . (count($serious) === 1 ? '' : 's') . ' to sort';
                }
            }
        }
    } catch (Throwable $e) {
        $lines[] = '  The Stripe check couldn\'t run: ' . $e->getMessage();
    }
    if ($lines) {
        array_unshift($lines, 'https://ops.catalansoccer.com/reports/stripe');
        $sections['STRIPE'] = $lines;
    }
}

/* ---- Parent account payments (controllers/portalpay.php): switch, what would show, paid in the last day ---- */
if (function_exists('portal_pay_preview')) {
    try {
        $pv = portal_pay_preview();
        $paidDay = (array) Db::one("SELECT COUNT(*) n, COALESCE(SUM(amount), 0) t FROM portal_invoice_pays WHERE status = 'paid' AND paid_at >= NOW() - INTERVAL 1 DAY");
        $sections['PARENT ACCOUNT PAYMENTS'] = ['  Switch: ' . (bk_get('portal_pay', '') ?: 'test') . '. Payable now: ' . count($pv) . ' famil' . (count($pv) === 1 ? 'y' : 'ies') . ', '
            . money(array_sum(array_column($pv, 'total'))) . ' (' . count(array_filter($pv, fn ($f) => $f['live'])) . ' can see it). Paid in the last day: '
            . (int) ($paidDay['n'] ?? 0) . ' (' . money((float) ($paidDay['t'] ?? 0)) . ').'];
    } catch (Throwable $e) {
        $sections['PARENT ACCOUNT PAYMENTS'] = ['  The check couldn\'t run: ' . $e->getMessage()];
    }
}

/* ---- Disk ---- */
$free = @disk_free_space($H);
if ($free !== false && $free < 2 * 1024 ** 3) {
    $sections['DISK'] = ['Only ' . round($free / 1024 ** 3, 1) . ' GB free on the server.'];
    $problems[] = 'disk space is low';
}

/* ---- Report ---- */
$subject = 'Ops nightly check: ' . ($problems ? count($problems) . ' to look at' : 'all clear') . ($newData ? ', ' . $newData . ' new data item' . ($newData === 1 ? '' : 's') : '');
$text = 'Ops nightly check, ' . date('D j M Y H:i') . "\n\n" . 'TO LOOK AT' . "\n" . ($problems ? implode("\n", array_map(fn($p) => '- ' . ucfirst($p) . '.', $problems)) : 'Nothing.') . "\n";
foreach ($sections as $title => $ls) {
    $text .= "\n" . $title . "\n" . implode("\n", $ls) . "\n";
}
$text .= "\n(Sent by ops_app/cron/health.php each morning. Errors are counted since the previous check.)\n";
$details = [];
try {
    $details = dc_breakdown(); // counts only, no names: why each data check finds what it finds
} catch (Throwable $e) {
    $details = ['error' => $e->getMessage()];
}
$report = ['at' => date('Y-m-d H:i:s'), 'dry' => $dry, 'subject' => $subject, 'problems' => $problems, 'errors' => $errTotal, 'serious' => $serious,
    'error_groups' => array_slice(array_values($groups), 0, 15), 'data' => $counts, 'data_details' => $details, 'deploys' => $dep, 'text' => $text];
file_put_contents($S . '/health_last.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
if (!$dry) {
    $st['offsets'] = $off;
    $st['counts'] = $counts;
    $st['last_run'] = $report['at'];
    file_put_contents($stateFile, json_encode($st, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}
echo $subject . "\n\n" . $text;
if ($send && $first) {
    echo "\n(First check: it only records where each log is up to. The first email goes out on the next check.)\n";
    $send = false;
}
if ($send) {
    $to = (string) config('health_to', 'inbox@catalansoccer.com');
    $from = (string) config('deploy_alert_from', 'bookings@catalansoccer.com');
    $headers = "From: Catalan Ops <$from>\r\nReply-To: $from\r\nContent-Type: text/plain; charset=UTF-8\r\nMIME-Version: 1.0";
    if (!@mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $text, $headers, '-f' . $from)) {
        fwrite(STDERR, "mail to $to was not accepted\n");
        exit(2);
    }
}
