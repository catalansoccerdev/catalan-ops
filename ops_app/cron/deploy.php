<?php
/*
 * Ops pull-deploys (21 Dec 2026). Cron runs this every minute:
 *     * * * * * /usr/local/bin/php /home/catalans/ops_app/cron/deploy.php >/dev/null 2>&1
 *
 * It fetches GitHub (catalansoccerdev/catalan-ops, branch main). When origin/main has commits the server copy hasn't
 * got, it deploys only the files those commits changed:
 *   1. commits any edits made on the server first (git_autosave.php --no-push, under the same lock), so nothing is lost;
 *   2. checks every file: it's in an Ops folder, it isn't a secret or excluded file, it wasn't ALSO changed on the
 *      server since the two sides split (a clash), the live file is exactly the committed version (so nothing the
 *      secret filter blanked gets lost), and the new version holds nothing the secret filter would blank;
 *   3. lints every PHP file (PHP 8.3, and PHP 7.4 for the parent portal / cards app code that runs on the website);
 *   4. renders the dashboard, key pages and the pages the change touches, each in its own process, as a baseline;
 *   5. backs up the current files, copies the new ones in, renders the same pages again; any page that worked
 *      before and fails now puts every backup back (rollback);
 *   6. records the deploy in git (fast-forward, or a merge commit when the server had its own commits) and pushes;
 *   7. logs to storage/deploy.log, keeps storage/deploy_status.json up to date, and emails on failure
 *      (config.php 'deploy_alert_to', default inbox@catalansoccer.com). A failed commit is not retried until
 *      GitHub or the server moves on.
 *
 * Other modes:
 *   --check          read-only report (git, PHP versions, files the secret filter alters, three test renders) to
 *                    storage/deploy_check.json. The minute run also does this when storage/deploy_check.request exists.
 *   --smoke K PATH   internal: render one page (K = ops | account | cards) and print the result
 * A deployed commit whose message contains [ops-check] or [ops-health] also gets a health check or an extra nightly
 * check (no email, morning baseline untouched) run straight after, published to the deploy-status branch.
 *
 * Undo a deploy: push a revert commit (git revert) to main; it deploys like any other change.
 * Must stay PHP 7.4-compatible: the smoke step also runs this file under the website's PHP 7.4.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}

const DEP_MARKER = 'RED' . 'ACTED'; // what .ops-git/redact.php writes in place of a blanked value (split, so this file never contains it)
const DEP_ALLOWED = ['ops_app/', 'public_html/ops/', 'public_html/account/', 'public_html/cards/'];
// Code that also runs on the main website's PHP 7.4 (parent portal, cards app and what they include)
const DEP_PHP74_AREAS = ['ops_app/portal/', 'ops_app/cardsapp/', 'ops_app/megacards/', 'ops_app/playerreports/', 'public_html/account/', 'public_html/cards/'];
const DEP_KEEP_BACKUPS = 30;
const DEP_MAX_PAGES = 25;
const DEP_PAGE_TIMEOUT = 90;

$D = ['home' => rtrim(getenv('OPS_DEPLOY_HOME') ?: '/home/catalans', '/')];
$D['git'] = getenv('OPS_DEPLOY_GIT_DIR') ?: $D['home'] . '/.ops-git';
$D['branch'] = getenv('OPS_DEPLOY_BRANCH') ?: 'main';
// The test copy (cron/testcopy.php) runs this with its own home, git dir and branch, and these two (22 Dec 2026)
$D['status_branch'] = getenv('OPS_DEPLOY_STATUS_BRANCH') ?: 'deploy-status';
$D['server_branch'] = getenv('OPS_DEPLOY_SERVER_BRANCH') ?: 'server';
$D['app'] = $D['home'] . '/ops_app';
$D['storage'] = $D['app'] . '/storage';
putenv('HOME=' . $D['home']);
date_default_timezone_set('Europe/London');

class DeployRefused extends RuntimeException {} // stopped before any live file was touched
class DeployFailed extends RuntimeException {}  // stopped after live files were touched (they're rolled back)

$argv = $_SERVER['argv'] ?? [];
$mode = $argv[1] ?? '';
if ($mode === '--smoke') {
    dep_smoke_child((string) ($argv[2] ?? 'ops'), (string) ($argv[3] ?? '/'));
    exit(0);
}
if (!is_dir($D['git'])) { // the test copy's cron line can run before cron/testcopy.php has made its checkout
    exit(0);
}
if ($mode === '--check') {
    $r = dep_check();
    echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit(empty($r['problems']) ? 0 : 1);
}
$depCode = dep_main();
dep_daily_health();
dep_testcopy_requests();
exit($depCode);

// ------------------------------------------------------------------------------------------------------------------
// Running commands
// ------------------------------------------------------------------------------------------------------------------

/** Run a command without a shell. Returns [exit code, stdout, stderr]. Kills it after $timeout seconds (code 124). */
function dep_run(array $cmd, ?string $stdin = null, int $timeout = 120, array $env = [], ?string $cwd = null): array
{
    $all = getenv();
    foreach ($env as $k => $v) {
        if ($v === null) {
            unset($all[$k]);
        } else {
            $all[$k] = (string) $v;
        }
    }
    $p = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd, $all);
    if (!is_resource($p)) {
        return [127, '', 'could not start ' . $cmd[0]];
    }
    $in = (string) $stdin;
    $inOpen = true;
    if ($in === '') {
        fclose($pipes[0]);
        $inOpen = false;
    } else {
        stream_set_blocking($pipes[0], false);
    }
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $out = '';
    $err = '';
    $start = microtime(true);
    $timedOut = false;
    $open = [1 => true, 2 => true];
    while ($open[1] || $open[2]) {
        $left = $timeout - (microtime(true) - $start);
        if ($left <= 0) {
            $timedOut = true;
            break;
        }
        $r = [];
        foreach ([1, 2] as $i) {
            if ($open[$i]) {
                $r[] = $pipes[$i];
            }
        }
        $w = $inOpen ? [$pipes[0]] : [];
        $x = null;
        $n = @stream_select($r, $w, $x, 1, 0);
        if ($n === false) {
            break;
        }
        if ($inOpen && $w) {
            $done = fwrite($pipes[0], $in);
            if ($done === false) {
                $done = strlen($in);
            }
            $in = (string) substr($in, $done);
            if ($in === '') {
                fclose($pipes[0]);
                $inOpen = false;
            }
        }
        foreach ([1, 2] as $i) {
            if ($open[$i] && in_array($pipes[$i], $r, true)) {
                $chunk = fread($pipes[$i], 65536);
                if ($chunk !== false && $chunk !== '') {
                    if ($i === 1) {
                        $out .= $chunk;
                    } else {
                        $err .= $chunk;
                    }
                } elseif (feof($pipes[$i])) {
                    $open[$i] = false;
                }
            }
        }
    }
    if ($inOpen) {
        fclose($pipes[0]);
    }
    if ($timedOut) {
        proc_terminate($p, 9);
    }
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($p);
    if ($timedOut) {
        return [124, $out, $err . "\n(timed out after {$timeout}s)"];
    }
    return [$code, $out, $err];
}

function dep_git(array $args, ?string $stdin = null, int $timeout = 120, array $env = []): array
{
    global $D;
    $env += ['LC_ALL' => 'C', 'GIT_TERMINAL_PROMPT' => '0', 'GIT_PAGER' => 'cat'];
    return dep_run(array_merge(['git', '--git-dir=' . $D['git'], '--work-tree=' . $D['home']], $args), $stdin, $timeout, $env, $D['home']);
}

/** Run git and return stdout, or throw with git's message. */
function dep_git_ok(array $args, ?string $stdin = null, int $timeout = 120, array $env = []): string
{
    [$c, $o, $e] = dep_git($args, $stdin, $timeout, $env);
    if ($c !== 0) {
        throw new RuntimeException('git ' . $args[0] . ' failed: ' . dep_short($e !== '' ? $e : $o));
    }
    return $o;
}

function dep_short(string $s, int $n = 300): string
{
    return substr(trim((string) preg_replace('/\s+/', ' ', $s)), 0, $n);
}

function dep_sw(string $s, string $prefix): bool
{
    return strncmp($s, $prefix, strlen($prefix)) === 0;
}

/** The PHP that runs Ops (8.3) and the one the website runs (7.4); falls back to this PHP when not found. */
function dep_php(string $which): ?string
{
    $c = $which === '74'
        ? [getenv('OPS_DEPLOY_PHP74') ?: '', '/opt/cpanel/ea-php74/root/usr/bin/php', '/usr/local/bin/ea-php74']
        : [getenv('OPS_DEPLOY_PHP83') ?: '', '/opt/cpanel/ea-php83/root/usr/bin/php', '/usr/local/bin/ea-php83'];
    foreach ($c as $p) {
        if ($p !== '' && is_file($p) && is_executable($p)) {
            return $p;
        }
    }
    return $which === '74' ? null : PHP_BINARY;
}

// ------------------------------------------------------------------------------------------------------------------
// Log, state, status, alert
// ------------------------------------------------------------------------------------------------------------------

function dep_log(string $line): void
{
    global $D;
    @file_put_contents($D['storage'] . '/deploy.log', date('Y-m-d H:i:s') . ' ' . $line . "\n", FILE_APPEND | LOCK_EX);
}

function dep_state(?array $set = null): array
{
    global $D;
    $f = $D['storage'] . '/deploy_state.json';
    if ($set !== null) {
        @file_put_contents($f . '.tmp', json_encode($set, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        @rename($f . '.tmp', $f);
        return $set;
    }
    $s = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    return is_array($s) ? $s : [];
}

function dep_status(array $s): void
{
    global $D;
    $f = $D['storage'] . '/deploy_status.json';
    $s = ['checked_at' => date('Y-m-d H:i:s')] + $s;
    @file_put_contents($f . '.tmp', json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    @rename($f . '.tmp', $f);
}

function dep_config(): array
{
    global $D;
    static $c = null;
    if ($c === null) {
        $c = [];
        $f = $D['app'] . '/config.php';
        if (is_file($f)) {
            try {
                $x = include $f;
                if (is_array($x)) {
                    $c = $x;
                }
            } catch (Throwable $e) {
                $c = [];
            }
        }
    }
    return $c;
}

function dep_alert(string $subject, string $body): void
{
    $cfg = dep_config();
    $to = (string) ($cfg['deploy_alert_to'] ?? 'inbox@catalansoccer.com');
    $from = (string) ($cfg['deploy_alert_from'] ?? 'bookings@catalansoccer.com');
    if (getenv('OPS_DEPLOY_NO_MAIL') || $to === '') {
        dep_log('(email not sent: mail is off) ' . $subject);
        return;
    }
    $headers = "From: Catalan Ops <$from>\r\nReply-To: $from\r\nContent-Type: text/plain; charset=UTF-8\r\nMIME-Version: 1.0";
    $body .= "\n\nThe full log is ops_app/storage/deploy.log on the server.\n";
    if (!@mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers, '-f' . $from)) {
        dep_log('email to ' . $to . ' was not accepted: ' . $subject);
    }
}

/**
 * Push the latest status, health check and the end of deploy.log to the GitHub branch deploy-status (its own small
 * history; no Ops code in it). From a chat: git fetch origin deploy-status && git show FETCH_HEAD:status.json
 */
function dep_publish(?array $status = null): bool
{
    global $D;
    if ($status === null) {
        $status = is_file($D['storage'] . '/deploy_status.json') ? (json_decode((string) file_get_contents($D['storage'] . '/deploy_status.json'), true) ?: []) : [];
    }
    $files = [
        'README.md' => "Written by ops_app/cron/deploy.php on the Ops server after each deploy or health check.\n"
            . "status.json = the latest run, check.json = the latest deploy health check, health.json = the latest nightly check,\n"
            . "deploy-log.txt = the end of storage/deploy.log.\n"
            . "Not Ops code: never merge this branch.\n",
        'status.json' => json_encode($status + ['published_at' => date('Y-m-d H:i:s')], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n",
        'deploy-log.txt' => is_file($D['storage'] . '/deploy.log') ? implode('', array_slice((array) file($D['storage'] . '/deploy.log'), -80)) : "(no deploys yet)\n",
    ];
    if (is_file($D['storage'] . '/deploy_check.json')) {
        $files['check.json'] = (string) file_get_contents($D['storage'] . '/deploy_check.json');
    }
    if (is_file($D['storage'] . '/health_last.json')) {
        $files['health.json'] = (string) file_get_contents($D['storage'] . '/health_last.json');
    }
    if (is_file($D['storage'] . '/testcopy.json')) {
        $files['testcopy.json'] = (string) file_get_contents($D['storage'] . '/testcopy.json');
    }
    $entries = '';
    foreach ($files as $name => $content) {
        [$c, $sha] = dep_git(['hash-object', '-w', '--no-filters', '--stdin'], $content);
        if ($c !== 0) {
            return false;
        }
        $entries .= '100644 blob ' . trim($sha) . "\t" . $name . "\n";
    }
    [$c, $tree] = dep_git(['mktree'], $entries);
    if ($c !== 0) {
        return false;
    }
    $args = ['commit-tree', trim($tree), '-m', 'Deploy status ' . date('j M Y H:i') . ': ' . ($status['result'] ?? '?')];
    $sb = 'refs/heads/' . $D['status_branch'];
    [$c, $parent] = dep_git(['rev-parse', '-q', '--verify', $sb]);
    if ($c === 0 && trim($parent) !== '') {
        array_push($args, '-p', trim($parent));
    }
    [$c, $commit] = dep_git($args);
    if ($c !== 0) {
        return false;
    }
    dep_git(['update-ref', $sb, trim($commit)]);
    [$c] = dep_git(['push', '-q', '-f', 'origin', $sb . ':' . $sb], null, 60);
    return $c === 0;
}

/**
 * The nightly health check (cron/health.php) runs once a day from here, after config.php 'health_hour' (default 7am),
 * so it needs no cron line of its own. Runs after the deploy lock is released. Emails if the check itself fails.
 */
function dep_daily_health(): void
{
    global $D;
    // An extra run asked for in a commit message ([ops-health]): no email, the morning's baseline left alone
    if (is_file($D['storage'] . '/health_now.request') && is_file($D['app'] . '/cron/health.php')) {
        @unlink($D['storage'] . '/health_now.request');
        [$c, $o, $e] = dep_run([(string) dep_php('83'), $D['app'] . '/cron/health.php', '--now', '--dry'], null, 600);
        dep_log('extra health check (asked for in a commit): ' . ($c === 0 ? 'done' : 'failed, exit ' . $c . ': ' . dep_short($e . ' ' . $o)));
        dep_publish();
    }
    $hour = (int) (dep_config()['health_hour'] ?? 7);
    if ((int) date('G') < $hour || getenv('OPS_DEPLOY_NO_HEALTH') || !is_file($D['app'] . '/cron/health.php')) {
        return;
    }
    $f = $D['storage'] . '/health_due.json';
    $last = is_file($f) ? (string) ((json_decode((string) file_get_contents($f), true) ?: [])['date'] ?? '') : '';
    if ($last === date('Y-m-d')) {
        return;
    }
    @file_put_contents($f, json_encode(['date' => date('Y-m-d'), 'started' => date('H:i:s')])); // claim today first
    [$c, $o, $e] = dep_run([(string) dep_php('83'), $D['app'] . '/cron/health.php', getenv('OPS_DEPLOY_NO_MAIL') ? '--now' : '--email'], null, 600);
    if ($c !== 0) {
        dep_log('nightly check failed (exit ' . $c . '): ' . dep_short($e . ' ' . $o));
        dep_alert('Ops nightly check did not run', "cron/health.php stopped with exit code $c.\n\n" . dep_short($e . "\n" . $o, 1500));
    }
    dep_publish();
}

/**
 * Test copy requests ([test-setup] / [test-refresh] in a commit message, or a storage/testcopy_*.request file): runs
 * cron/testcopy.php after the deploy lock is released, then publishes storage/testcopy.json to the status branch.
 * Only on live (the test copy's own deploy runs with OPS_DEPLOY_NO_HEALTH).
 */
function dep_testcopy_requests(): void
{
    global $D;
    if (getenv('OPS_DEPLOY_NO_HEALTH') || !is_file($D['app'] . '/cron/testcopy.php')) {
        return;
    }
    foreach (['setup', 'refresh'] as $tk) {
        $req = $D['storage'] . '/testcopy_' . $tk . '.request';
        if (!is_file($req)) {
            continue;
        }
        @unlink($req);
        dep_run([(string) dep_php('83'), $D['app'] . '/cron/testcopy.php', '--' . $tk], null, 1800);
        dep_publish();
        return; // one a run
    }
}

/** The lock shared with git_autosave.php, so a commit never lands while files are being copied. */
function dep_lock(bool $wait)
{
    global $D;
    @mkdir($D['storage'], 0750, true);
    $fh = @fopen($D['storage'] . '/git.lock', 'c');
    if (!$fh) {
        return null;
    }
    if (!flock($fh, $wait ? LOCK_EX : LOCK_EX | LOCK_NB)) {
        fclose($fh);
        return null;
    }
    return $fh;
}

// ------------------------------------------------------------------------------------------------------------------
// The deploy
// ------------------------------------------------------------------------------------------------------------------

function dep_main(): int
{
    global $D;
    $lock = dep_lock(false);
    if (!$lock) {
        return 0; // another deploy or the autosave is running; try again next minute
    }
    $state = dep_state();
    $status = ['result' => 'idle'];
    try {
        $status = dep_once($state);
        return in_array($status['result'], ['up_to_date', 'deployed', 'waiting'], true) ? 0 : 1;
    } catch (Throwable $e) {
        // Anything unexpected before files were touched: report once per commit pair.
        $msg = get_class($e) . ': ' . $e->getMessage();
        $status = ['result' => 'error', 'error' => $msg];
        $key = 'err:' . md5($msg);
        if (($state['last_error_key'] ?? '') !== $key) {
            dep_log('ERROR ' . $msg);
            dep_alert('Ops deploy: error', "The Ops deploy script hit an error and deployed nothing.\n\n" . $msg);
            $state['last_error_key'] = $key;
            dep_state($state);
        }
        return 1;
    } finally {
        $status['last_deploy'] = $state['last_deploy'] ?? null;
        $status['last_failure'] = $state['failed'] ?? null;
        dep_status($status);
        // Tell GitHub how it went (branch deploy-status), so a chat can see the result without cPanel: whenever the
        // outcome, the commits or this file's version change (not every quiet minute, not while GitHub can't be reached).
        $sig = md5(json_encode([$status['result'] ?? '', $status['head'] ?? '', $status['origin'] ?? '', $status['reason'] ?? '', $status['error'] ?? '', (string) @hash_file('sha1', __FILE__)]));
        if (!in_array($status['result'] ?? '', ['idle', 'fetch_failed'], true) && ($state['published_sig'] ?? '') !== $sig && dep_publish($status)) {
            $state = dep_state() ?: $state;
            $state['published_sig'] = $sig;
            dep_state($state);
        }
        // A health check can be asked for without a shell: create storage/deploy_check.request (any content).
        if (is_file($D['storage'] . '/deploy_check.request')) {
            @unlink($D['storage'] . '/deploy_check.request');
            try {
                dep_check();
            } catch (Throwable $e) {
                @file_put_contents($D['storage'] . '/deploy_check.json', json_encode(['error' => $e->getMessage()]));
            }
            dep_publish($status);
        }
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** One pass. Returns the status array. Updates $state (by reference) and saves it. */
function dep_once(array &$state): array
{
    global $D;
    $br = $D['branch'];

    // Fetch. A failure is logged once, and emailed once it has lasted an hour.
    [$c, , $e] = dep_git(['fetch', '-q', 'origin', '+refs/heads/' . $br . ':refs/remotes/origin/' . $br], null, 90);
    if ($c !== 0) {
        $since = $state['fetch_fail_since'] ?? null;
        if (!$since) {
            $state['fetch_fail_since'] = time();
            dep_log('fetch from GitHub failed: ' . dep_short($e));
        } elseif (time() - (int) $since > 3600 && empty($state['fetch_fail_alerted'])) {
            $state['fetch_fail_alerted'] = 1;
            dep_alert('Ops deploy: cannot reach GitHub', "The server has not been able to fetch from GitHub since " . date('j M H:i', (int) $since) . ".\n\n" . dep_short($e, 600));
        }
        dep_state($state);
        return ['result' => 'fetch_failed', 'error' => dep_short($e)];
    }
    if (!empty($state['fetch_fail_since'])) {
        dep_log('fetch from GitHub works again');
        unset($state['fetch_fail_since'], $state['fetch_fail_alerted']);
        dep_state($state);
    }

    $head = trim(dep_git_ok(['symbolic-ref', '-q', 'HEAD']));
    if ($head !== 'refs/heads/' . $br) {
        throw new RuntimeException('the server copy is on ' . $head . ', not ' . $br);
    }
    $L = trim(dep_git_ok(['rev-parse', 'HEAD']));
    $R = trim(dep_git_ok(['rev-parse', 'refs/remotes/origin/' . $br]));
    $base = ['head' => $L, 'origin' => $R];
    if ($R === $L || dep_is_ancestor($R, $L)) {
        unset($state['last_error_key']);
        dep_state($state);
        return ['result' => 'up_to_date'] + $base;
    }

    // Already tried this exact pair and it failed: wait for GitHub, or a server commit, to move things on.
    $f = $state['failed'] ?? null;
    if (is_array($f) && ($f['origin'] ?? '') === $R && ($f['head'] ?? '') === $L) {
        return ['result' => 'waiting', 'reason' => 'origin/' . $br . ' ' . substr($R, 0, 7) . ' already failed: ' . ($f['reason'] ?? '')] + $base;
    }

    // Something new on GitHub. Commit any server edits first (same rules as the 15-minute autosave, no push).
    [$c, $o, $e] = dep_run([PHP_BINARY, $D['app'] . '/cron/git_autosave.php', '--no-push'], null, 180, ['OPS_GIT_LOCK_HELD' => '1']);
    if ($c !== 0) {
        throw new RuntimeException('committing the server edits first failed: ' . dep_short($e . ' ' . $o));
    }
    $L = trim(dep_git_ok(['rev-parse', 'HEAD']));
    $base['head'] = $L;
    if (dep_is_ancestor($R, $L)) {
        return ['result' => 'up_to_date'] + $base;
    }

    $id = date('Ymd-His') . '-' . substr($R, 0, 7);
    $work = $D['storage'] . '/deploy/' . $id;
    try {
        $r = dep_deploy($L, $R, $work);
    } catch (DeployRefused $x) {
        return dep_failed($state, $L, $R, 'refused', $x->getMessage(), $work, $base);
    } catch (DeployFailed $x) {
        return dep_failed($state, $L, $R, 'rolled_back', $x->getMessage(), $work, $base);
    }
    $state['last_deploy'] = ['at' => date('Y-m-d H:i:s'), 'origin' => $R, 'head' => $r['head'], 'files' => $r['files'], 'backup' => $id];
    // Asked for in a commit message: run a check after this deploy
    [, $msgs] = dep_git(['log', '--format=%B', $L . '..' . $R]);
    if (strpos($msgs, '[ops-check]') !== false) {
        @file_put_contents($D['storage'] . '/deploy_check.request', 'commit ' . substr($R, 0, 7));
    }
    if (strpos($msgs, '[ops-health]') !== false) {
        @file_put_contents($D['storage'] . '/health_now.request', 'commit ' . substr($R, 0, 7));
    }
    // The test copy (cron/testcopy.php): [test-setup] makes it, [test-refresh] copies live data into it again
    foreach (['setup', 'refresh'] as $tk) {
        if (strpos($msgs, '[test-' . $tk . ']') !== false) {
            @file_put_contents($D['storage'] . '/testcopy_' . $tk . '.request', 'commit ' . substr($R, 0, 7));
        }
    }
    unset($state['failed'], $state['last_error_key']);
    dep_state($state);
    dep_prune();
    return ['result' => 'deployed', 'head' => $r['head'], 'origin' => $R, 'files' => $r['files'], 'pages' => $r['pages'], 'warnings' => $r['warnings']];
}

function dep_failed(array &$state, string $L, string $R, string $kind, string $reason, string $work, array $base): array
{
    global $D;
    $state['failed'] = ['at' => date('Y-m-d H:i:s'), 'origin' => $R, 'head' => $L, 'kind' => $kind, 'reason' => $reason];
    dep_state($state);
    $what = $kind === 'refused' ? 'NOT deployed (nothing on the server was changed)' : 'deployed, but failed its checks and was ROLLED BACK';
    dep_log('FAILED ' . substr($R, 0, 7) . ' ' . $what . ': ' . $reason);
    // GitHub can't take the server's own commits on main while main is ahead, so publish them on 'server' to merge.
    [$pc] = dep_git(['push', '-q', '-f', 'origin', 'HEAD:refs/heads/' . $D['server_branch']], null, 90);
    $subj = $kind === 'refused' ? 'Ops deploy refused: ' : 'Ops deploy rolled back: ';
    [, $msg] = dep_git(['log', '-1', '--format=%s (%an)', $R]);
    dep_alert($subj . dep_short($msg, 60),
        "GitHub commit " . substr($R, 0, 7) . " on " . $D['branch'] . ": " . trim($msg) . "\n\n"
        . "It was " . $what . ".\n\nWhy:\n" . $reason . "\n\n"
        . "Fix it with a new commit on GitHub; the server tries again when " . $D['branch'] . " moves on."
        . ($pc === 0 ? "\nThe server's own version is on the GitHub branch 'server' (commit " . substr($L, 0, 7) . "): merge it into main to take in its changes." : ''));
    if (is_dir($work . '/new')) {
        dep_rmtree($work . '/new');
    }
    return ['result' => $kind, 'reason' => $reason] + $base;
}

function dep_is_ancestor(string $a, string $b): bool
{
    [$c] = dep_git(['merge-base', '--is-ancestor', $a, $b]);
    return $c === 0;
}

/** Deploy the files that changed between the merge base and $R. Throws DeployRefused / DeployFailed. */
function dep_deploy(string $L, string $R, string $work): array
{
    global $D;
    $B = trim(dep_git_ok(['merge-base', $L, $R]));
    if ($B === '') {
        throw new DeployRefused('GitHub and the server have no history in common.');
    }
    $incoming = dep_changes($B, $R);
    $serverSide = $B === $L ? [] : dep_changes($B, $L);
    $problems = [];
    $todo = []; // path => change, the files to actually write or delete
    $already = [];

    foreach ($incoming as $path => $ch) {
        $why = dep_path_problem($path);
        if ($why !== null) {
            $problems[] = "$path: $why";
            continue;
        }
        $st = $ch['st'];
        if ($st !== 'D' && !in_array($ch['mode'], ['100644', '100755'], true)) {
            $problems[] = "$path: not a normal file (git mode {$ch['mode']}).";
            continue;
        }
        if (!in_array($st, ['A', 'M', 'D'], true)) {
            $problems[] = "$path: unexpected change type $st.";
            continue;
        }
        $lBlob = dep_blob_at($L, $path); // what the server last committed for this path (null = not there)
        if (isset($serverSide[$path])) {
            $newBlob = $st === 'D' ? null : $ch['new'];
            if ($lBlob === $newBlob) {
                $already[] = $path; // both sides made the same change
                continue;
            }
            $problems[] = "$path: CLASH - changed on the server and on GitHub since " . substr($B, 0, 7) . ". Merge the server's version into the GitHub change first.";
            continue;
        }
        $live = $D['home'] . '/' . $path;
        $liveHash = is_file($live) ? dep_raw_hash($live) : null;
        $target = $st === 'D' ? null : $ch['new'];
        if ($liveHash === $target) {
            $already[] = $path; // already in place on the server
            continue;
        }
        if ($liveHash !== $lBlob) {
            if ($lBlob === null) {
                $problems[] = "$path: a file with this name is already on the server but isn't in git.";
            } elseif ($liveHash === null) {
                $problems[] = "$path: missing on the server although git has it.";
            } else {
                $problems[] = "$path: the live file is not the committed version. Either it was edited on the server just now, or it holds values the secret filter blanks in git (" . DEP_MARKER . "). Move those values into config.php first, or deploy this file by hand.";
            }
            continue;
        }
        $todo[$path] = $ch + ['l_blob' => $lBlob];
    }

    // Stage the new versions and check their content.
    @mkdir($work . '/new', 0750, true);
    foreach ($todo as $path => $ch) {
        if ($ch['st'] === 'D') {
            continue;
        }
        $staged = $work . '/new/' . $path;
        @mkdir(dirname($staged), 0750, true);
        [$c, $content, $e] = dep_git(['cat-file', 'blob', $ch['new']]);
        if ($c !== 0) {
            throw new RuntimeException("could not read $path from git: " . dep_short($e));
        }
        file_put_contents($staged, $content);
        if (strpos($content, DEP_MARKER) !== false) {
            $problems[] = "$path: contains " . DEP_MARKER . ", a value the secret filter blanked. It would break the live file.";
            continue;
        }
        if (dep_filtered_hash($path, $staged) !== $ch['new']) {
            $problems[] = "$path: holds something the secret filter would blank (a key, password or token). Put it in config.php and read it with config().";
        }
    }
    if ($problems) {
        throw new DeployRefused(implode("\n", $problems));
    }

    // Lint.
    $php83 = (string) dep_php('83');
    $php74 = dep_php('74');
    $warnings = [];
    foreach ($todo as $path => $ch) {
        if ($ch['st'] === 'D' || substr($path, -4) !== '.php') {
            continue;
        }
        $staged = $work . '/new/' . $path;
        $p = dep_lint($php83, $staged);
        if ($p !== null) {
            $problems[] = "$path: PHP 8.3 syntax error: " . str_replace($work . '/new/', '', $p);
            continue;
        }
        if (dep_in_areas($path, DEP_PHP74_AREAS)) {
            if ($php74 === null) {
                $warnings[] = "$path: PHP 7.4 not found, linted with 8.3 only";
                continue;
            }
            // Must work on the website's PHP 7.4 if the current version does (new files there always must).
            $live = $D['home'] . '/' . $path;
            $was74 = $ch['st'] === 'A' || dep_lint($php74, $live) === null;
            if ($was74 && ($p = dep_lint($php74, $staged)) !== null) {
                $problems[] = "$path: breaks on the website's PHP 7.4: " . str_replace($work . '/new/', '', $p);
            }
        }
    }
    if ($problems) {
        throw new DeployRefused(implode("\n", $problems));
    }

    // Pages to render before and after (none when every file was already in place).
    $pages = $todo ? dep_pages($todo, $work) : [];
    $before = [];
    foreach ($pages as $k => $pg) {
        $before[$k] = dep_smoke($pg, $php83, $php74);
    }
    if ($pages && !array_filter($before, function ($x) { return $x['ok']; })) {
        // Not one page renders even with the current files (database down?): deploying now would be blind.
        throw new RuntimeException('no page renders even before the deploy, so it cannot be checked; first error: ' . reset($before)['err']);
    }

    // Back up, copy in, render again.
    $files = array_keys($todo);
    $done = [];
    if ($todo) {
        @mkdir($work . '/old', 0750, true);
        $manifest = [];
        foreach ($todo as $path => $ch) {
            $live = $D['home'] . '/' . $path;
            $manifest[$path] = ['st' => $ch['st'], 'existed' => is_file($live), 'perms' => is_file($live) ? (fileperms($live) & 0777) : null, 'blob' => $ch['l_blob']];
            if (is_file($live)) {
                $bk = $work . '/old/' . $path;
                @mkdir(dirname($bk), 0750, true);
                if (!copy($live, $bk) || dep_raw_hash($bk) !== $ch['l_blob']) {
                    throw new DeployRefused("$path: could not back up the live file.");
                }
            }
        }
        file_put_contents($work . '/manifest.json', json_encode(['origin' => $R, 'head' => $L, 'files' => $manifest], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        try {
            foreach ($todo as $path => $ch) {
                $live = $D['home'] . '/' . $path;
                $done[] = $path;
                if ($ch['st'] === 'D') {
                    if (!@unlink($live)) {
                        throw new RuntimeException("$path: could not delete it.");
                    }
                    continue;
                }
                $perms = $manifest[$path]['perms'] ?? ($ch['mode'] === '100755' ? 0755 : 0644);
                dep_put($work . '/new/' . $path, $live, $perms);
                if (dep_raw_hash($live) !== $ch['new']) {
                    throw new RuntimeException("$path: the copied file doesn't match git.");
                }
            }
        } catch (Throwable $e) {
            dep_rollback($work, $done, $manifest);
            throw new DeployFailed('Copying the files failed (' . $e->getMessage() . ').');
        }
    }
    $after = [];
    $broken = [];
    foreach ($pages as $k => $pg) {
        $after[$k] = dep_smoke($pg, $php83, $php74);
        $b = $before[$k];
        $a = $after[$k];
        if (!$a['ok'] && $b['ok']) {
            $broken[] = $k . ': ' . $a['err'];
        } elseif (!$a['ok']) {
            $warnings[] = "$k was already failing before this deploy: " . $a['err'];
        }
    }
    if ($broken) {
        dep_rollback($work, $done, $manifest ?? []);
        throw new DeployFailed("These pages worked before and broke with the new files:\n" . implode("\n", $broken));
    }

    // Record it in git, so the server copy and GitHub agree again.
    $new = dep_record($L, $R, $B, $todo, $work);
    [$c, , $e] = dep_git(['push', '-q', 'origin', $D['branch']], null, 90);
    if ($c !== 0) {
        $warnings[] = 'push to GitHub failed (the 15-minute autosave will retry): ' . dep_short($e);
    }
    $all = array_merge($files, $already);
    if (!$files) {
        dep_log('took in ' . substr($R, 0, 7) . ': no files to copy (' . ($all ? 'already in place: ' . implode(', ', array_slice($all, 0, 40)) : 'GitHub and the server now have the same files') . ')'
            . ($warnings ? '; warnings: ' . implode(' | ', $warnings) : ''));
    } else {
        dep_log('deployed ' . substr($R, 0, 7) . ' (' . count($files) . ' file' . (count($files) === 1 ? '' : 's') . ($already ? ', ' . count($already) . ' already in place' : '') . '): '
            . implode(', ', array_slice($all, 0, 40)) . (count($all) > 40 ? ' ...' : '')
            . '; pages ok: ' . count(array_filter($after, function ($x) { return $x['ok']; })) . '/' . count($after)
            . ($warnings ? '; warnings: ' . implode(' | ', $warnings) : ''));
    }
    dep_rmtree($work . '/new');
    return ['head' => $new, 'files' => $files, 'pages' => array_map(function ($x) { return $x['ok'] ? 'ok' : $x['err']; }, $after), 'warnings' => $warnings];
}

/** Files changed between two commits: path => [st, mode, new blob]. */
function dep_changes(string $from, string $to): array
{
    $o = dep_git_ok(['diff', '--raw', '-z', '--no-renames', '--no-abbrev', '--no-ext-diff', '--no-textconv', $from, $to]);
    $parts = explode("\0", $o);
    $res = [];
    for ($i = 0; $i + 1 < count($parts); $i += 2) {
        $meta = $parts[$i];
        if ($meta === '' || $meta[0] !== ':') {
            break;
        }
        $m = explode(' ', substr($meta, 1));
        if (count($m) < 5) {
            continue;
        }
        $res[$parts[$i + 1]] = ['st' => $m[4][0], 'mode' => $m[1], 'new' => $m[3]];
    }
    return $res;
}

/** Why a path must never be deployed from GitHub, or null when it's fine. */
function dep_path_problem(string $path): ?string
{
    if ($path === '' || $path[0] === '/' || strpos($path, "\\") !== false || preg_match('#(^|/)\.\.?(/|$)#', $path) || preg_match('#(^|/)\.git(/|$)#', $path)) {
        return 'not an allowed path.';
    }
    if (!dep_in_areas($path, DEP_ALLOWED)) {
        return 'outside the Ops folders (' . implode(', ', DEP_ALLOWED) . ').';
    }
    $b = strtolower(basename($path));
    if ($b === 'config.php' || strpos($path, 'ops_app/storage/') === 0 || preg_match('/\.(key|pem|bak[^\/]*|broken)$|secret|\.htpasswd$|^\.env/', $b)) {
        return 'a secret, config or storage file; these stay on the server only.';
    }
    [$c] = dep_git(['check-ignore', '-q', '--no-index', '--', $path]);
    if ($c === 0) {
        return 'excluded from git on the server (.ops-git/info/exclude).';
    }
    return null;
}

function dep_in_areas(string $path, array $areas): bool
{
    foreach ($areas as $a) {
        if (dep_sw($path, $a)) {
            return true;
        }
    }
    return false;
}

/** The blob a commit holds for a path, or null. */
function dep_blob_at(string $commit, string $path): ?string
{
    [$c, $o] = dep_git(['ls-tree', '-z', $commit, '--', $path]);
    if ($c !== 0 || $o === '') {
        return null;
    }
    // "100644 blob <sha>\t<path>\0"
    if (!preg_match('/^\d+ blob ([0-9a-f]{40,64})\t/', $o, $m)) {
        return null;
    }
    return $m[1];
}

/** git's hash of a file exactly as it is (no secret filter). */
function dep_raw_hash(string $file): ?string
{
    if (!is_file($file)) {
        return null;
    }
    return trim(dep_git_ok(['hash-object', '--no-filters', '--', $file]));
}

/** git's hash of a file after the clean (secret) filter for that repo path has run on it. */
function dep_filtered_hash(string $repoPath, string $file): string
{
    return trim(dep_git_ok(['hash-object', '--path=' . $repoPath, '--', $file]));
}

function dep_lint(string $php, string $file): ?string
{
    [$c, $o, $e] = dep_run([$php, '-d', 'display_errors=1', '-d', 'log_errors=0', '-l', $file], null, 60);
    if ($c === 0) {
        return null;
    }
    return dep_short(str_replace('Errors parsing ' . $file, '', trim($o) !== '' ? $o : $e), 300);
}

/** Write a file atomically (temp file + rename) with the given permissions. */
function dep_put(string $from, string $to, int $perms): void
{
    $dir = dirname($to);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        throw new RuntimeException("could not create the folder for $to");
    }
    $tmp = $to . '.deploytmp-' . getmypid();
    if (!@copy($from, $tmp)) {
        throw new RuntimeException("could not write $to");
    }
    @chmod($tmp, $perms);
    if (!@rename($tmp, $to)) {
        @unlink($tmp);
        throw new RuntimeException("could not move $to into place");
    }
}

/** Put the backed-up files back (and remove ones the deploy added). */
function dep_rollback(string $work, array $paths, array $manifest): void
{
    global $D;
    $bad = [];
    foreach (array_reverse($paths) as $path) {
        $live = $D['home'] . '/' . $path;
        $m = $manifest[$path] ?? null;
        try {
            if ($m && $m['existed']) {
                dep_put($work . '/old/' . $path, $live, (int) $m['perms']);
                if (dep_raw_hash($live) !== $m['blob']) {
                    $bad[] = $path;
                }
            } elseif (is_file($live)) {
                @unlink($live);
            }
        } catch (Throwable $e) {
            $bad[] = $path;
        }
    }
    dep_log('rolled back ' . count($paths) . ' file(s) from ' . basename($work) . ($bad ? '; COULD NOT RESTORE: ' . implode(', ', $bad) : ''));
    if ($bad) {
        dep_alert('Ops deploy: ROLLBACK INCOMPLETE', "These files could not be put back from ops_app/storage/deploy/" . basename($work) . "/old:\n" . implode("\n", $bad));
    }
}

/** Move main to include $R (fast-forward, or a merge commit over the server's own commits) without touching files. */
function dep_record(string $L, string $R, string $B, array $todo, string $work): string
{
    global $D;
    if ($B === $L) {
        $new = $R;
    } else {
        $idx = $work . '/index';
        $env = ['GIT_INDEX_FILE' => $idx];
        dep_git_ok(['read-tree', $L], null, 120, $env);
        foreach (dep_changes($B, $R) as $path => $ch) {
            if ($ch['st'] === 'D') {
                dep_git_ok(['update-index', '--force-remove', '--', $path], null, 60, $env);
            } else {
                dep_git_ok(['update-index', '--add', '--cacheinfo', $ch['mode'], $ch['new'], $path], null, 60, $env);
            }
        }
        $tree = trim(dep_git_ok(['write-tree'], null, 120, $env));
        @unlink($idx);
        $new = trim(dep_git_ok(['commit-tree', $tree, '-p', $L, '-p', $R, '-m', 'Deploy ' . substr($R, 0, 7) . ' from GitHub onto the server copy (' . date('j M Y H:i') . ')']));
    }
    dep_git_ok(['update-ref', '-m', 'deploy ' . substr($R, 0, 7), 'refs/heads/' . $D['branch'], $new, $L]);
    // Bring the real index up to date for the paths that changed, leaving everything else as it was.
    foreach (dep_changes($L, $new) as $path => $ch) {
        if ($ch['st'] === 'D') {
            dep_git(['update-index', '--force-remove', '--', $path]);
        } else {
            dep_git(['update-index', '--add', '--cacheinfo', $ch['mode'], $ch['new'], $path]);
        }
    }
    dep_git(['update-index', '-q', '--refresh']);
    return $new;
}

function dep_rmtree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

/** Keep the newest DEP_KEEP_BACKUPS deploy folders. */
function dep_prune(): void
{
    global $D;
    $dirs = glob($D['storage'] . '/deploy/*', GLOB_ONLYDIR) ?: [];
    sort($dirs);
    foreach (array_slice($dirs, 0, max(0, count($dirs) - DEP_KEEP_BACKUPS)) as $d) {
        dep_rmtree($d);
    }
}

// ------------------------------------------------------------------------------------------------------------------
// Smoke test: which pages, and rendering one in its own process
// ------------------------------------------------------------------------------------------------------------------

/** Pages to render: a fixed set, plus the GET routes the changed controllers and views serve. */
function dep_pages(array $todo, string $work): array
{
    global $D;
    $pages = [];
    $add = function (string $kind, string $path) use (&$pages) {
        if (count($pages) < DEP_MAX_PAGES) {
            $pages[$kind . ' ' . $path] = ['kind' => $kind, 'path' => $path];
        }
    };
    foreach (['/', '/families', '/families/{id}', '/classes', '/classes/{id}', '/invoices', '/camps'] as $p) {
        $add('ops', $p);
    }
    $add('account', '/account');
    $add('cards', '/cards');

    // The newest version of a file: the staged one if this deploy changes it.
    $src = function (string $path) use ($work, $D) {
        $f = is_file($work . '/new/' . $path) ? $work . '/new/' . $path : $D['home'] . '/' . $path;
        return is_file($f) ? (string) file_get_contents($f) : '';
    };
    $routes = []; // handler => [paths]
    if (preg_match_all('/\$router->get\(\s*([\'"])([^\'"]+)\1\s*,\s*([\'"])([A-Za-z0-9_]+)\3/', $src('ops_app/routes.php'), $m, PREG_SET_ORDER)) {
        foreach ($m as $x) {
            $routes[$x[4]][] = $x[2];
        }
    }
    $usable = function (string $p) {
        if (preg_match('#^/api/|export|csv|pdf|download|print|logout|sync|cron|webhook|ical|\.ics|feed|zip|backup|/setup|/qr|image|photo|\.(png|jpe?g|svg|json|js|css)$#i', $p)) {
            return false;
        }
        $n = preg_match_all('/\{\w+\}/', $p);
        return $n === 0 || ($n === 1 && preg_match('#^/(families|children|classes|camps|invoices|staff)/\{\w+\}$#', $p));
    };
    $handlers = [];
    $controllerFiles = array_unique(array_map('basename', array_merge(glob($D['app'] . '/controllers/*.php') ?: [], glob($work . '/new/ops_app/controllers/*.php') ?: [])));
    foreach ($todo as $path => $ch) {
        if ($ch['st'] === 'D') {
            continue;
        }
        if (preg_match('#^ops_app/controllers/[^/]+\.php$#', $path) && preg_match_all('/^\s*function\s+([A-Za-z0-9_]+)\s*\(/m', $src($path), $fm)) {
            foreach ($fm[1] as $fn) {
                $handlers[$fn] = 1;
            }
        }
        if (preg_match('#^ops_app/views/(.+)\.php$#', $path, $vm)) {
            $view = $vm[1];
            $found = false;
            foreach ($controllerFiles as $cf) {
                $rel = 'ops_app/controllers/' . $cf;
                $code = $src($rel);
                foreach (["'" . $view . "'", '"' . $view . '"', $view . '.php'] as $needle) {
                    $off = 0;
                    while (($pos = strpos($code, $needle, $off)) !== false) {
                        $off = $pos + 1;
                        if (preg_match_all('/function\s+([A-Za-z0-9_]+)\s*\(/', substr($code, 0, $pos), $em) && $em[1]) {
                            $handlers[end($em[1])] = 1;
                            $found = true;
                        }
                    }
                }
            }
            if (!$found) {
                $seg = explode('/', $view)[0];
                foreach ($routes as $h => $ps) {
                    foreach ($ps as $p) {
                        if (strpos($p, '/' . $seg) === 0 && strpos($p, '{') === false) {
                            $handlers[$h] = 1;
                        }
                    }
                }
            }
        }
    }
    foreach (array_keys($handlers) as $h) {
        foreach ($routes[$h] ?? [] as $p) {
            if ($usable($p)) {
                $add('ops', $p);
            }
        }
    }
    return $pages;
}

/** Render one page in a separate PHP process. Returns ['ok' => bool, 'err' => string]. */
function dep_smoke(array $pg, string $php83, ?string $php74): array
{
    $php = $pg['kind'] === 'ops' ? $php83 : ($php74 ?: $php83);
    [$c, $o, $e] = dep_run([$php, '-d', 'display_errors=0', '-d', 'memory_limit=512M', __FILE__, '--smoke', $pg['kind'], $pg['path']], null, DEP_PAGE_TIMEOUT, ['OPS_DEPLOY_SMOKE' => '1']);
    $pos = strrpos($o, "\n@@SMOKE@@");
    $res = $pos !== false ? json_decode(trim(substr($o, $pos + 10)), true) : null;
    if (!is_array($res)) {
        return ['ok' => false, 'err' => $c === 124 ? 'timed out' : 'the page process died (exit ' . $c . ') ' . dep_short($e, 200)];
    }
    return ['ok' => (bool) ($res['ok'] ?? false), 'err' => (string) ($res['err'] ?? ''), 'code' => $res['code'] ?? null, 'bytes' => $res['bytes'] ?? 0];
}

/** Child process: render one page as an admin (ops) or as a signed-out visitor (account, cards). */
function dep_smoke_child(string $kind, string $path): void
{
    global $D;
    $GLOBALS['__smk'] = ['err' => '', 'warn' => 0, 'first' => []];
    ob_start();
    register_shutdown_function(function () {
        $body = '';
        while (ob_get_level() > 0) {
            $body = (string) ob_get_clean() . $body;
        }
        $s = $GLOBALS['__smk'];
        $err = $s['err'];
        $last = error_get_last();
        if ($err === '' && $last && in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR], true)) {
            $err = 'fatal: ' . dep_short($last['message'], 200) . ' @' . basename($last['file']) . ':' . $last['line'];
        }
        $code = http_response_code();
        $code = is_int($code) ? $code : 200;
        if ($err === '' && $code >= 500) {
            $err = 'HTTP ' . $code;
        }
        if ($err === '' && preg_match('/(Fatal error|Parse error|Uncaught [A-Za-z\\\\]+|Something went wrong\. The error has been logged)[^<]{0,160}/', $body, $m)) {
            $err = 'page shows: ' . dep_short(strip_tags($m[0]), 200);
        }
        fwrite(STDOUT, "\n@@SMOKE@@" . json_encode(['ok' => $err === '', 'err' => $err, 'code' => $code, 'bytes' => strlen($body), 'warnings' => $s['warn'], 'first_warnings' => $s['first']], JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n");
    });
    $query = (string) parse_url($path, PHP_URL_QUERY);
    $_GET = [];
    if ($query !== '') {
        parse_str($query, $_GET);
    }
    $_POST = [];
    $_COOKIE = [];
    $_REQUEST = $_GET;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['SERVER_PORT'] = '443';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['HTTP_USER_AGENT'] = 'Ops deploy check';
    $_SERVER['HTTP_ACCEPT'] = 'text/html';
    try {
        if ($kind === 'ops') {
            $_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = 'ops.catalansoccer.com';
            $_SERVER['SCRIPT_NAME'] = '/index.php';
            $_SERVER['DOCUMENT_ROOT'] = $D['home'] . '/public_html/ops/public';
            $_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . '/index.php';
            chdir($_SERVER['DOCUMENT_ROOT']);
            require $D['app'] . '/bootstrap.php';
            ini_set('error_log', $D['storage'] . '/deploy_smoke.log');
            set_error_handler(function ($no, $str, $file = '', $line = 0) {
                $GLOBALS['__smk']['warn']++;
                if (count($GLOBALS['__smk']['first']) < 3) {
                    $GLOBALS['__smk']['first'][] = dep_short($str, 120) . ' @' . basename((string) $file) . ':' . $line;
                }
                return false;
            });
            $_SESSION = [];
            $uid = Db::value("SELECT id FROM users WHERE active = 1 AND role = 'admin' ORDER BY finance_access DESC, id ASC LIMIT 1");
            if ($uid) {
                $_SESSION['user_id'] = (int) $uid;
            }
            if (preg_match('#^/([a-z]+)/\{\w+\}$#', (string) parse_url($path, PHP_URL_PATH), $pm)) {
                $sql = [
                    'families' => 'SELECT MAX(f.id) FROM families f WHERE EXISTS (SELECT 1 FROM children c WHERE c.family_id = f.id)',
                    'children' => 'SELECT MAX(id) FROM children',
                    'classes' => "SELECT MAX(id) FROM programmes WHERE type = 'class' AND archived = 0",
                    'camps' => 'SELECT MAX(id) FROM camps',
                    'invoices' => 'SELECT MAX(id) FROM invoices',
                    'staff' => 'SELECT MIN(id) FROM staff',
                ][$pm[1]] ?? null;
                $sample = $sql ? (int) Db::value($sql) : 0;
                $path = '/' . $pm[1] . '/' . $sample;
            }
            $_SERVER['REQUEST_URI'] = $path;
            $router = new Router();
            require APP_ROOT . '/routes.php';
            $p = (string) parse_url($path, PHP_URL_PATH);
            $router->dispatch('GET', $p === '' ? '/' : $p);
        } else {
            $_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = 'www.catalansoccer.com';
            $_SERVER['REQUEST_URI'] = $path;
            $_SERVER['SCRIPT_NAME'] = '/' . $kind . '/index.php';
            $front = $D['home'] . '/public_html/' . ($kind === 'account' ? 'account' : 'cards') . '/index.php';
            $_SERVER['DOCUMENT_ROOT'] = $D['home'] . '/public_html';
            $_SERVER['SCRIPT_FILENAME'] = $front;
            chdir(dirname($front));
            set_error_handler(function ($no, $str, $file = '', $line = 0) {
                $GLOBALS['__smk']['warn']++;
                if (count($GLOBALS['__smk']['first']) < 3) {
                    $GLOBALS['__smk']['first'][] = dep_short($str, 120) . ' @' . basename((string) $file) . ':' . $line;
                }
                return false;
            });
            require $front;
        }
    } catch (Throwable $e) {
        $GLOBALS['__smk']['err'] = get_class($e) . ': ' . dep_short($e->getMessage(), 200) . ' @' . basename($e->getFile()) . ':' . $e->getLine();
    }
}

// ------------------------------------------------------------------------------------------------------------------
// --check: a read-only health report
// ------------------------------------------------------------------------------------------------------------------

function dep_check(): array
{
    global $D;
    $r = ['mode' => 'check', 'problems' => []];
    $r['php'] = PHP_VERSION . ' (' . PHP_BINARY . ')';
    $p83 = dep_php('83');
    $p74 = dep_php('74');
    foreach (['php83' => $p83, 'php74' => $p74] as $k => $bin) {
        if ($bin) {
            [, $o] = dep_run([$bin, '-r', 'echo PHP_VERSION;'], null, 20);
            $r[$k] = trim($o) . ' (' . $bin . ')';
        } else {
            $r[$k] = null;
        }
    }
    if (!$p74) {
        $r['problems'][] = 'PHP 7.4 not found: portal and cards code is linted with 8.3 only.';
    }
    [, $o] = dep_git(['--version']);
    $r['git'] = trim($o);
    [$c, $o, $e] = dep_git(['symbolic-ref', '-q', 'HEAD']);
    $r['branch'] = trim($o);
    $r['head'] = trim((string) dep_git(['rev-parse', 'HEAD'])[1]);
    [$c, , $e] = dep_git(['fetch', '-q', 'origin', '+refs/heads/' . $D['branch'] . ':refs/remotes/origin/' . $D['branch']], null, 90);
    $r['fetch'] = $c === 0 ? 'ok' : 'FAILED: ' . dep_short($e);
    if ($c !== 0) {
        $r['problems'][] = 'cannot fetch from GitHub';
    }
    $r['origin'] = trim((string) dep_git(['rev-parse', 'refs/remotes/origin/' . $D['branch']])[1]);
    $r['up_to_date'] = $r['origin'] === $r['head'] || dep_is_ancestor($r['origin'], $r['head']);
    [, $attr] = dep_git(['check-attr', 'filter', '--', 'ops_app/bootstrap.php']);
    $r['filter_on_php'] = trim($attr);
    $r['storage_writable'] = is_writable($D['storage']);
    $r['mail_function'] = function_exists('mail');
    $r['index_lock'] = is_file($D['git'] . '/index.lock') ? 'present since ' . date('Y-m-d H:i', (int) filemtime($D['git'] . '/index.lock')) : 'none';
    if ($r['index_lock'] !== 'none') {
        $r['problems'][] = 'git index.lock is present';
    }

    // Tracked files whose live copy is not the committed blob: edited since the last commit, or altered by the filter.
    [, $ls] = dep_git(['ls-files', '-s', '-z']);
    $paths = [];
    $blobs = [];
    foreach (explode("\0", $ls) as $line) {
        if (preg_match('/^\d+ ([0-9a-f]+) \d\t(.+)$/s', $line, $m) && is_file($D['home'] . '/' . $m[2])) {
            $paths[] = $m[2];
            $blobs[] = $m[1];
        }
    }
    $abs = implode("\n", array_map(function ($p) use ($D) { return $D['home'] . '/' . $p; }, $paths)) . "\n";
    [, $raw] = dep_git(['hash-object', '--no-filters', '--stdin-paths'], $abs, 300);
    $raw = explode("\n", trim($raw));
    $diff = [];
    foreach ($paths as $i => $p) {
        if (($raw[$i] ?? '') !== $blobs[$i]) {
            $diff[] = $p;
        }
    }
    $filtered = [];
    $edited = [];
    foreach ($diff as $p) {
        $fh = dep_filtered_hash($p, $D['home'] . '/' . $p);
        $bl = $blobs[array_search($p, $paths, true)];
        if ($fh === $bl) {
            $filtered[] = $p;
        } else {
            $edited[] = $p;
        }
    }
    $r['tracked_files'] = count($paths);
    $r['files_the_filter_alters'] = $filtered; // these can't be deployed from GitHub until the filter leaves them alone
    $r['uncommitted_edits'] = $edited;
    $marker = [];
    [, $grep] = dep_git(['grep', '-l', '-I', '-F', DEP_MARKER, 'HEAD', '--', 'ops_app', 'public_html']);
    foreach (array_filter(explode("\n", trim($grep))) as $l) {
        $marker[] = preg_replace('/^HEAD:/', '', $l);
    }
    $r['committed_files_with_marker'] = $marker;
    $r['pages'] = [];
    foreach ([['kind' => 'ops', 'path' => '/'], ['kind' => 'account', 'path' => '/account'], ['kind' => 'cards', 'path' => '/cards']] as $pg) {
        $x = dep_smoke($pg, (string) $p83, $p74);
        $r['pages'][$pg['kind'] . ' ' . $pg['path']] = $x['ok'] ? 'ok (' . ($x['bytes'] ?? 0) . ' bytes)' : 'FAILED: ' . $x['err'];
        if (!$x['ok']) {
            $r['problems'][] = 'page ' . $pg['path'] . ' does not render';
        }
    }
    $r['checked_at'] = date('Y-m-d H:i:s');
    @file_put_contents($D['storage'] . '/deploy_check.json', json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    return $r;
}
