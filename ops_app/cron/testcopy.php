<?php
declare(strict_types=1);

/*
 * The test copy of Ops (22 Dec 2026): https://test.ops.catalansoccer.com
 *
 *   php cron/testcopy.php --setup     make (or bring up to date) the checkout and config, then copy live data in
 *   php cron/testcopy.php --refresh   copy live data in again (everything on the test copy is replaced)
 *   php cron/testcopy.php --status    print the last result
 *
 * Normally started by cron/deploy.php on live, from [test-setup] / [test-refresh] in a commit message. The result is
 * written to storage/testcopy.json on live, which deploy.php publishes to the GitHub branch deploy-status.
 *
 * Layout: checkout of the GitHub branch `test` in TC_HOME (git dir TC_GIT), served at test.ops.catalansoccer.com from
 * TC_HOME/public_html/ops/public. Its own config.php has 'env' => 'test' (src/helpers.php ops_is_test(): nothing is sent
 * from it) and the database TC_DB, which the live database user can use (granted in cPanel). Its own deploy cron line
 * runs live's cron/deploy.php with OPS_DEPLOY_HOME etc. pointing here, branch `test`, status branch deploy-status-test.
 *
 * Every copy of live data is scrubbed: email addresses and phone numbers everywhere except staff logins become
 * made-up ones (@test.invalid, 07700 900000), keys, tokens and passwords in settings are blanked, and coach push
 * subscriptions are removed. So even a mistake can't reach a parent, a coach, Stripe or Esendex.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

const TC_LIVE_HOME = '/home/catalans';
const TC_HOME = '/home/catalans/opstest';
const TC_GIT = '/home/catalans/.ops-test-git';
const TC_BRANCH = 'test';
const TC_DB = 'catalans_opstest';
const TC_URL = 'https://test.ops.catalansoccer.com';
// cPanel keeps subdomain folders inside public_html, so the subdomain's folder there is a link to the checkout's
const TC_DOCROOT = '/home/catalans/public_html/opstest/public_html/ops/public';

$home = rtrim(getenv('TC_LIVE_HOME') ?: TC_LIVE_HOME, '/');
$tc = [
    'live_app' => $home . '/ops_app',
    'live_git' => $home . '/.ops-git',
    'home' => rtrim(getenv('TC_HOME') ?: TC_HOME, '/'),
    'git' => getenv('TC_GIT') ?: TC_GIT,
    'db' => getenv('TC_DB') ?: TC_DB,
    'bin_mysql' => getenv('TC_MYSQL') ?: '/usr/bin/mysql',
    'bin_dump' => getenv('TC_MYSQLDUMP') ?: '/usr/bin/mysqldump',
];
$tc['app'] = $tc['home'] . '/ops_app';
$tc['status'] = $tc['live_app'] . '/storage/testcopy.json';
date_default_timezone_set('Europe/London');

$mode = $argv[1] ?? '';
if ($mode === '--status') {
    echo is_file($tc['status']) ? file_get_contents($tc['status']) : "{}\n";
    exit(0);
}
if (!in_array($mode, ['--setup', '--refresh'], true)) {
    fwrite(STDERR, "Usage: php testcopy.php --setup | --refresh | --status\n");
    exit(2);
}

$lock = fopen($tc['live_app'] . '/storage/testcopy.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "Another test copy run is going.\n");
    exit(1);
}

$result = ['action' => ltrim($mode, '-'), 'started' => date('Y-m-d H:i:s'), 'ok' => false, 'steps' => []];
$step = function (string $what) use (&$result) {
    $result['steps'][] = date('H:i:s') . ' ' . $what;
};
try {
    $live = require $tc['live_app'] . '/config.php';
    if (!is_array($live) || empty($live['db']['name'])) {
        throw new RuntimeException('live config.php has no database');
    }
    if ($live['db']['name'] === $tc['db']) {
        throw new RuntimeException('the test database name is the live one');
    }
    $test = tc_pdo($live['db'], $tc['db']); // fails here if the database or its grant hasn't been made in cPanel
    $step('test database ' . $tc['db'] . ' reachable');
    if ($mode === '--setup') {
        tc_checkout($tc, $step);
        tc_config($tc, $live, $step);
    } elseif (!is_file($tc['app'] . '/config.php')) {
        throw new RuntimeException('the test copy isn\'t set up yet: run --setup first');
    }
    tc_docroot($tc, $step);
    $result['copy'] = tc_copy_db($tc, $live['db'], $test, $step);
    $result['scrub'] = tc_scrub($test, $step);
    $result['head'] = trim((string) tc_git($tc['git'], $tc['home'], ['rev-parse', '--short', 'HEAD'])[1]);
    $result['ok'] = true;
} catch (Throwable $e) {
    $result['error'] = $e->getMessage();
    $step('FAILED: ' . $e->getMessage());
}
$result['finished'] = date('Y-m-d H:i:s');
$prev = is_file($tc['status']) ? (json_decode((string) file_get_contents($tc['status']), true) ?: []) : [];
if ($result['ok']) {
    $result['last_' . $result['action']] = $result['finished'];
}
foreach (['last_setup', 'last_refresh'] as $k) {
    if (!isset($result[$k]) && isset($prev[$k])) {
        $result[$k] = $prev[$k];
    }
}
file_put_contents($tc['status'], json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
exit($result['ok'] ? 0 : 1);

// ------------------------------------------------------------------------------------------------------------------

function tc_pdo(array $db, string $name): PDO
{
    $pdo = new PDO('mysql:host=' . ($db['host'] ?? 'localhost') . ';dbname=' . $name . ';charset=utf8mb4', (string) $db['user'], (string) $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    return $pdo;
}

/** Run a command (no shell). Returns [exit code, stdout, stderr]. */
function tc_run(array $cmd, ?string $cwd = null, array $env = [], int $timeout = 600): array
{
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd !== null && is_dir($cwd) ? $cwd : null, $env ? $env + getenv() : null);
    if (!is_resource($p)) {
        return [127, '', 'could not start ' . $cmd[0]];
    }
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $out = $err = '';
    $t0 = time();
    while (true) {
        $out .= (string) stream_get_contents($pipes[1]);
        $err .= (string) stream_get_contents($pipes[2]);
        $st = proc_get_status($p);
        if (!$st['running']) {
            $out .= (string) stream_get_contents($pipes[1]);
            $err .= (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($p);
            return [(int) $st['exitcode'], $out, $err];
        }
        if (time() - $t0 > $timeout) {
            proc_terminate($p, 9);
            return [124, $out, $err . ' (timed out)'];
        }
        usleep(100000);
    }
}

function tc_git(string $gitDir, string $work, array $args, int $timeout = 300): array
{
    return tc_run(array_merge(['git', '--git-dir=' . $gitDir, '--work-tree=' . $work], $args), $work, ['HOME' => TC_LIVE_HOME], $timeout);
}

function tc_git_ok(string $gitDir, string $work, array $args, int $timeout = 300): string
{
    [$c, $o, $e] = tc_git($gitDir, $work, $args, $timeout);
    if ($c !== 0) {
        throw new RuntimeException('git ' . $args[0] . ' failed: ' . trim(mb_substr($e . ' ' . $o, 0, 300)));
    }
    return $o;
}

/** The checkout of the `test` branch, with the live repo's remote, ssh key, ignore rules and secret filter. */
function tc_checkout(array $tc, callable $step): void
{
    if (!is_dir($tc['home'])) {
        mkdir($tc['home'], 0755, true);
    }
    $g = $tc['git'];
    $w = $tc['home'];
    if (!is_dir($g)) {
        [$c, , $e] = tc_run(['git', 'init', '-q', '--separate-git-dir=' . $g, $w], $w, ['HOME' => TC_LIVE_HOME]);
        if ($c !== 0) {
            throw new RuntimeException('git init failed: ' . trim($e));
        }
        @unlink($w . '/.git'); // keep the git folder out of the web tree; it's always given with --git-dir
    }
    $liveUrl = trim(tc_git_ok($tc['live_git'], dirname($tc['live_app']), ['config', '--get', 'remote.origin.url']));
    [$has] = tc_git($g, $w, ['remote', 'get-url', 'origin']);
    tc_git_ok($g, $w, $has === 0 ? ['remote', 'set-url', 'origin', $liveUrl] : ['remote', 'add', 'origin', $liveUrl]);
    // Same identity and secret filter as live; ssh through live's own config, whatever HOME a caller sets
    foreach (['user.name', 'user.email', 'filter.redact.clean', 'filter.redact.required'] as $k) {
        [$c, $v] = tc_git($tc['live_git'], dirname($tc['live_app']), ['config', '--get', $k]);
        if ($c === 0 && trim($v) !== '') {
            tc_git_ok($g, $w, ['config', $k, trim($v)]);
        }
    }
    tc_git_ok($g, $w, ['config', 'core.sshCommand', 'ssh -F ' . TC_LIVE_HOME . '/.ssh/config -o UserKnownHostsFile=' . TC_LIVE_HOME . '/.ssh/known_hosts -o BatchMode=yes']);
    tc_git_ok($g, $w, ['config', 'core.worktree', $w]);
    @mkdir($g . '/info', 0755, true);
    foreach (['exclude', 'attributes'] as $f) {
        if (is_file($tc['live_git'] . '/info/' . $f)) {
            copy($tc['live_git'] . '/info/' . $f, $g . '/info/' . $f);
        }
    }
    tc_git_ok($g, $w, ['fetch', '-q', 'origin', '+refs/heads/' . TC_BRANCH . ':refs/remotes/origin/' . TC_BRANCH], 300);
    tc_git_ok($g, $w, ['checkout', '-q', '-f', '-B', TC_BRANCH, 'refs/remotes/origin/' . TC_BRANCH]);
    tc_git_ok($g, $w, ['branch', '-q', '--set-upstream-to=origin/' . TC_BRANCH, TC_BRANCH]);
    $step('checkout of ' . TC_BRANCH . ' at ' . trim(tc_git_ok($g, $w, ['rev-parse', '--short', 'HEAD'])) . ' in ' . $w);
}

/** The test copy's config.php: live's, with the test database, env 'test' and its own address. */
function tc_config(array $tc, array $live, callable $step): void
{
    $cfg = $live;
    $cfg['db']['name'] = $tc['db'];
    $cfg['env'] = 'test';
    $cfg['base_url'] = TC_URL;
    $cfg['debug'] = false;
    $cfg['deploy_alert_to'] = '';
    $cfg['health_to'] = '';
    foreach (['storage', 'storage/sessions', 'storage/test-mail', 'storage/test-mail/inbox'] as $d) {
        @mkdir($tc['app'] . '/' . $d, 0750, true);
    }
    $php = "<?php\n// The TEST COPY's settings, written by cron/testcopy.php on " . date('j M Y H:i') . ". Live's are in /home/catalans/ops_app.\n"
        . 'return ' . var_export($cfg, true) . ";\n";
    $f = $tc['app'] . '/config.php';
    file_put_contents($f . '.new', $php);
    chmod($f . '.new', 0640);
    rename($f . '.new', $f);
    // Staff pay details are encrypted with this key, so the onboarding pages work on the copied data
    if (is_file($tc['live_app'] . '/storage/onb.key')) {
        copy($tc['live_app'] . '/storage/onb.key', $tc['app'] . '/storage/onb.key');
        chmod($tc['app'] . '/storage/onb.key', 0600);
    }
    file_put_contents($tc['home'] . '/README-TEST-COPY.txt', "This is the Ops TEST COPY (" . TC_URL . "), branch '" . TC_BRANCH . "'.\n"
        . "Live Ops is " . TC_LIVE_HOME . "/ops_app. Made by " . TC_LIVE_HOME . "/ops_app/cron/testcopy.php.\n");
    $step('config.php written (env test, database ' . $tc['db'] . ')');
}

/** test.ops.catalansoccer.com's folder (made by cPanel inside public_html) becomes a link to the checkout's web folder. */
function tc_docroot(array $tc, callable $step): void
{
    $doc = getenv('TC_DOCROOT') ?: TC_DOCROOT;
    $target = $tc['home'] . '/public_html/ops/public';
    if (is_link($doc)) {
        if (readlink($doc) === $target) {
            $step('web folder already linked');
            return;
        }
        unlink($doc);
    } elseif (is_dir($doc)) {
        // cPanel's own files there (.well-known for the SSL check, its php.ini) are kept, outside the website
        $aside = dirname($tc['home']) . '/opstest-cpanel-folder-' . date('Ymd-His');
        if (!rename($doc, $aside)) {
            throw new RuntimeException('could not move ' . $doc . ' aside');
        }
        if (is_dir($aside . '/.well-known') && !file_exists($target . '/.well-known')) {
            @rename($aside . '/.well-known', $target . '/.well-known');
        }
    } elseif (!is_dir(dirname($doc))) {
        mkdir(dirname($doc), 0755, true);
    }
    if (!symlink($target, $doc)) {
        throw new RuntimeException('could not link ' . $doc . ' to ' . $target);
    }
    // The SSL check's files stay out of git
    $ex = $tc['git'] . '/info/exclude';
    if (is_file($ex) && strpos((string) file_get_contents($ex), '.well-known') === false) {
        file_put_contents($ex, "\n/public_html/ops/public/.well-known/\n", FILE_APPEND);
    }
    // www.catalansoccer.com/opstest/... reaches the same files, but Ops' .htaccess refuses any other host name
    $step('web folder ' . $doc . ' linked to ' . $target);
}

/** Everything in the live database, copied over whatever the test database has. */
function tc_copy_db(array $tc, array $db, PDO $test, callable $step): array
{
    $cnf = tempnam($tc['live_app'] . '/storage', 'tcdb');
    chmod($cnf, 0600);
    file_put_contents($cnf, "[client]\nuser=" . $db['user'] . "\npassword=\"" . addcslashes((string) $db['pass'], "\\\"") . "\"\nhost=" . ($db['host'] ?? 'localhost') . "\n");
    try {
        $liveSize = tc_pdo($db, $db['name'])->query("SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn();
        // Start clean, so a table dropped on live doesn't linger here
        $test->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($test->query("SELECT table_name AS t, table_type AS ty FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchAll() as $t) {
            $test->exec(($t['ty'] === 'VIEW' ? 'DROP VIEW IF EXISTS `' : 'DROP TABLE IF EXISTS `') . str_replace('`', '', $t['t']) . '`');
        }
        $test->exec('SET FOREIGN_KEY_CHECKS = 1');
        $cmd = 'set -o pipefail; ' . escapeshellarg($tc['bin_dump']) . ' --defaults-extra-file=' . escapeshellarg($cnf)
            . ' --single-transaction --quick --no-tablespaces --skip-lock-tables --default-character-set=utf8mb4 ' . escapeshellarg($db['name'])
            . ' | ' . escapeshellarg($tc['bin_mysql']) . ' --defaults-extra-file=' . escapeshellarg($cnf) . ' --default-character-set=utf8mb4 ' . escapeshellarg($tc['db']);
        $t0 = microtime(true);
        [$c, $o, $e] = tc_run(['/bin/bash', '-c', $cmd], $tc['live_app'] . '/storage', [], 1700);
        if ($c !== 0) {
            throw new RuntimeException('copying the database failed: ' . trim(mb_substr($e . ' ' . $o, 0, 400)));
        }
        $tables = (int) $test->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn();
        $fams = (int) $test->query('SELECT COUNT(*) FROM families')->fetchColumn();
        $step('database copied: ' . $tables . ' tables, ' . $fams . ' families, ' . round($liveSize / 1048576) . ' MB, ' . round(microtime(true) - $t0) . 's');
        return ['tables' => $tables, 'families' => $fams, 'live_mb' => round($liveSize / 1048576, 1), 'seconds' => round(microtime(true) - $t0)];
    } finally {
        @unlink($cnf);
    }
}

/** Made-up contact details, no keys, no push subscriptions. Staff logins (users) are left so staff can sign in. */
function tc_scrub(PDO $test, callable $step): array
{
    $n = ['emails' => 0, 'phones' => 0, 'settings' => 0, 'push' => 0];
    $cols = $test->query("SELECT table_name AS t, column_name AS c, data_type AS ty, character_maximum_length AS len, extra FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name NOT IN ('users', 'settings', 'audit_log', 'migrations')
          AND data_type IN ('varchar', 'char', 'text', 'tinytext', 'mediumtext')
          AND (column_name REGEXP 'e_?mail|phone|mobile|msisdn|(^|_)tel($|_)|(^|_)to_addr|(^|_)from_addr|recipient')")->fetchAll();
    $tables = array_column($test->query("SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'")->fetchAll(), 't');
    $failed = [];
    foreach ($cols as $col) {
        if (!in_array($col['t'], $tables, true) || stripos((string) $col['extra'], 'generated') !== false) {
            continue; // a view, or a column worked out from another (it follows the scrubbed one)
        }
        $t = '`' . str_replace('`', '', $col['t']) . '`';
        $c = '`' . str_replace('`', '', $col['c']) . '`';
        $len = (int) ($col['len'] ?: 65535);
        try {
            if (preg_match('/phone|mobile|msisdn|tel/i', $col['c'])) {
                // 07700 900000 is a made-up UK range; short columns (e.g. the last 10 digits) get the end of it
                $fake = $len >= 12 ? "'07700 900000'" : "RIGHT('07700900000', $len)";
                $n['phones'] += $test->exec("UPDATE $t SET $c = $fake WHERE $c REGEXP '[0-9]{6}'");
            } else {
                // Any address in the value becomes a made-up one (keeps a list's shape: "a@x.com, b@y.com")
                $n['emails'] += $test->exec("UPDATE $t SET $c = LEFT(REGEXP_REPLACE($c, '[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\\\\.[A-Za-z]{2,}', 'someone@test.invalid'), $len) WHERE $c LIKE '%@%'");
            }
        } catch (Throwable $e) {
            // Can't be changed like that: empty it instead, so no real contact detail is left
            try {
                $test->exec("UPDATE $t SET $c = NULL WHERE $c IS NOT NULL");
            } catch (Throwable $e2) {
                try {
                    $test->exec("UPDATE $t SET $c = '' WHERE $c <> ''");
                } catch (Throwable $e3) {
                    $failed[] = $col['t'] . '.' . $col['c'] . ': ' . mb_substr($e3->getMessage(), 0, 120);
                }
            }
        }
    }
    if ($failed) {
        throw new RuntimeException('some contact details couldn\'t be scrubbed: ' . implode('; ', array_slice($failed, 0, 5)));
    }
    $n['settings'] = $test->exec("UPDATE settings SET v = '' WHERE v <> '' AND (k REGEXP 'secret|token|pass|api_?key|_key$|vapid|private|esendex|webhook' )");
    try {
        $n['push'] = $test->exec('DELETE FROM push_subs');
    } catch (Throwable $e) {
        $n['push'] = 0;
    }
    $test->exec("INSERT INTO settings (k, v) VALUES ('testcopy_refreshed', NOW()) ON DUPLICATE KEY UPDATE v = VALUES(v)");
    $step('scrubbed: ' . $n['emails'] . ' email values, ' . $n['phones'] . ' phone values, ' . $n['settings'] . ' keys in settings, ' . $n['push'] . ' push subscriptions');
    return $n;
}
