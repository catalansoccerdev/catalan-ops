<?php
// Saves Ops to GitHub (21 Dec 2026): every 15 minutes, commit anything that changed on the server and push it to
// catalansoccerdev/catalan-ops. Secrets are kept out by .ops-git/info/exclude and the redact.php clean filter.
if (PHP_SAPI !== 'cli') { exit; }
$H = '/home/catalans'; $G = $H . '/.ops-git'; putenv('HOME=' . $H);
$git = fn (string $a) => trim((string) shell_exec('cd ' . $H . ' && git --git-dir=' . $G . ' --work-tree=' . $H . ' ' . $a . ' 2>&1'));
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
$out = $git('push -q origin main');
$log = date('Y-m-d H:i:s') . ' ' . ($changed !== '' ? 'committed ' . count(explode("\n", $changed)) . ' files; ' : '') . ($out === '' ? 'push ok' : 'push: ' . substr(preg_replace('/\s+/', ' ', $out), 0, 300)) . "\n";
if ($changed !== '' || $out !== '') { file_put_contents($H . '/ops_app/storage/git_autosave.log', $log, FILE_APPEND); }
