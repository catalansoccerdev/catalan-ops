<?php
// Saves Ops to GitHub (21 Dec 2026): every 15 minutes, commit anything that changed on the server and push it to
// catalansoccerdev/catalan-ops. Secrets are kept out by .ops-git/info/exclude and the redact.php clean filter.
// Shares storage/git.lock with cron/deploy.php (pull-deploys), so it never commits while a deploy is copying files.
// deploy.php runs it with --no-push (and OPS_GIT_LOCK_HELD=1, as it already holds the lock) to commit server edits
// before deploying.
if (PHP_SAPI !== 'cli') { exit; } if (is_file(__DIR__ . '/_beat.php')) { require_once __DIR__ . '/_beat.php'; } // heartbeat for the nightly health check (cron/health.php)
$H = rtrim(getenv('OPS_DEPLOY_HOME') ?: '/home/catalans', '/'); $G = getenv('OPS_DEPLOY_GIT_DIR') ?: $H . '/.ops-git'; putenv('HOME=' . $H);
$noPush = in_array('--no-push', $_SERVER['argv'] ?? [], true);
$lock = null;
if (!getenv('OPS_GIT_LOCK_HELD')) {
    @mkdir($H . '/ops_app/storage', 0750, true);
    $lock = fopen($H . '/ops_app/storage/git.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) { exit(1); } // waits while a deploy runs
}
$git = fn (string $a) => trim((string) shell_exec('cd ' . escapeshellarg($H) . ' && git --git-dir=' . escapeshellarg($G) . ' --work-tree=' . escapeshellarg($H) . ' ' . $a . ' 2>&1'));
// one-off deploy scripts left as "<?php // done" stubs stay out of the repo
$ex = file_get_contents($G . '/info/exclude'); $add = '';
foreach (glob($H . '/ops_app/cron/*.php') as $f) { $n = '/ops_app/cron/' . basename($f);
    if (filesize($f) < 40 && trim((string) file_get_contents($f)) === '<' . '?php // done' && strpos($ex, $n . "\n") === false) { $add .= $n . "\n"; } }
if ($add !== '') { file_put_contents($G . '/info/exclude', $ex . $add); $git('rm -r -q --cached --ignore-unmatch ' . implode(' ', array_map(fn ($l) => escapeshellarg(ltrim($l, '/')), array_filter(explode("\n", $add))))); }
$git('add -A');
$changed = $git('diff --cached --name-only');
if ($changed !== '') {
    $n = count(explode("\n", $changed));
    $git('commit -q -m ' . escapeshellarg('Ops changes on the server, ' . date('j M Y H:i') . ' (' . $n . ' file' . ($n === 1 ? '' : 's') . ')'));
}
$out = $noPush ? '' : $git('push -q origin main');
// GitHub's main is ahead (a change waiting to deploy): publish the server copy on the 'server' branch instead,
// so a chat can merge the server's edits.
if ($out !== '' && !$noPush) { $out .= ' | server branch: ' . ($git('push -q -f origin HEAD:refs/heads/server') === '' ? 'ok' : 'failed'); }
$log = date('Y-m-d H:i:s') . ' ' . ($changed !== '' ? 'committed ' . count(explode("\n", $changed)) . ' files' . ($noPush ? ' (before a deploy)' : '') . '; ' : '') . ($noPush ? 'no push' : ($out === '' ? 'push ok' : 'push: ' . substr(preg_replace('/\s+/', ' ', $out), 0, 300))) . "\n";
if ($changed !== '' || $out !== '') { file_put_contents($H . '/ops_app/storage/git_autosave.log', $log, FILE_APPEND); }
if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
