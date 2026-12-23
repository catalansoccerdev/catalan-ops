<?php
/* Admin → Parent account launch (23 Dec 2026). Controller: controllers/portallaunch.php */
$full = Auth::isFull();
$label = ['class' => 'Class families', 'camp' => 'Camp families'];
$sentOk = 0; $sentBad = 0;
foreach ($sentRows as $s) {
    (int) $s['ok'] ? $sentOk += (int) $s['n'] : $sentBad += (int) $s['n'];
}
$toGo = $counts['class'][2] + $counts['camp'][2];
$mins = (int) ceil($toGo / max(1, $cfg['batch'])) * 5;
?>
<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Parent account launch</h1>
<p class="hint">The email that tells families about their parent account. Each email address gets its own <b>Open my account</b> button that signs them straight in (for 7 days; after that they sign in with the emailed code).
  Class families get the full version; camp families (a camp day in 2026, no class place) get the camps version. Each address gets it once.</p>

<section class="card">
  <h2>Switch</h2>
  <p>Now: <b><?= $doneAt ? 'Finished ' . e(fdate($doneAt, 'D j M H:i')) : ($cfg['on'] ? 'On: sending from ' . e(date('D j M Y, g.ia', strtotime($cfg['at']))) : 'Off: nothing is sent') ?></b><?= $lastRun ? ' · last batch ' . e($lastRun) : '' ?>.</p>
  <div class="table-wrap"><table class="list">
    <thead><tr><th></th><th class="num">Families</th><th class="num">Email addresses</th><th class="num">Still to go</th></tr></thead>
    <tbody>
    <?php foreach ($counts as $aud => [$f, $a, $t]): ?><tr><th scope="row"><?= e($label[$aud]) ?></th><td class="num"><?= $f ?></td><td class="num"><?= $a ?></td><td class="num"><?= $t ?></td></tr><?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if ($nextCamps === ''): ?><p class="bad-text">No camp after today is set up in Ops yet, so the camps version waits (camp families would open an empty Camps tab), and the class version has no "Coming up" line.
    Set the next camp up in the Camp CRM, then run Admin → Camp import.</p><?php else: ?><p class="small"><?= e($nextCamps) ?></p><?php endif; ?>
  <p class="small muted">Sent: <?= $sentOk ?><?= $sentBad ? ' · <span class="bad-text">' . $sentBad . ' didn\'t send (they\'re tried again)</span>' : '' ?>.
    At <?= (int) $cfg['batch'] ?> every 5 minutes, the rest takes about <?= $mins >= 60 ? round($mins / 60, 1) . ' hours' : $mins . ' minutes' ?>.
    Who's in is worked out when each batch goes, so a family who joins or leaves before then is right.</p>
  <?php if ($uptake): ?><p><b><?= (int) $uptake['in'] ?></b> of <?= (int) $uptake['sent'] ?> families emailed have signed in since. <a href="/admin/parent-launch/not-signed-in.csv">Download the ones who haven't (for the reminder text)</a></p><?php endif; ?>
  <form method="post" action="/admin/parent-launch/test" class="inline-form"><?= csrf_field() ?>
    <button>Send both versions to me</button> <span class="small muted">to <?= e((string) (Auth::user()['email'] ?? '')) ?>. The button in a test goes to the account page without signing in.</span>
  </form>
  <?php if ($testSent): ?><p class="small muted">Tests: <?= e(implode(' · ', array_map(fn ($t) => fdate($t['sent_at'], 'j M H:i') . ' ' . $label[$t['audience']] . ((int) $t['ok'] ? '' : ' (failed)'), $testSent))) ?></p><?php endif; ?>
</section>

<?php foreach ($previews as $aud => [$s, $t, $h]): $r = $samples[$aud]; ?>
<section class="card">
  <h2><?= e($label[$aud]) ?>: the email</h2>
  <p class="small muted">As <?= e($r['family']) ?> (<?= $r['legacy_id'] ? 'CS' . (int) $r['legacy_id'] : '' ?>) would get it.</p>
  <p><b>Subject:</b> <?= e($s) ?></p>
  <iframe title="<?= e($label[$aud]) ?> email preview" sandbox="" style="width:100%;max-width:620px;height:<?= $aud === 'class' ? 1050 : 640 ?>px;border:1px solid #ddd;border-radius:8px;background:#f4f4f6" srcdoc="<?= e($h) ?>"></iframe>
  <details><summary class="small">Plain-text version</summary><pre class="small" style="white-space:pre-wrap"><?= e($t) ?></pre></details>
</section>
<?php endforeach; ?>

<section class="card">
  <h2>Settings and wording</h2>
  <?php if (!$full): ?><p class="muted">Only Ben, Matt or Shelley can change these.</p><?php else: ?>
  <form method="post" action="/admin/parent-launch" class="stack"><?= csrf_field() ?>
    <label class="inline"><input type="checkbox" name="on" value="1"<?= $cfg['on'] ? ' checked' : '' ?>> <b>Send the launch email</b></label>
    <div class="row">
      <label>Start sending at <input type="datetime-local" name="at" value="<?= e(str_replace(' ', 'T', $cfg['at'])) ?>" required></label>
      <label>How many every 5 minutes <input type="number" name="batch" min="5" max="200" value="<?= (int) $cfg['batch'] ?>"></label>
    </div>
    <?php foreach (['class', 'camp'] as $aud): ?>
    <h3><?= e($label[$aud]) ?></h3>
    <label>Subject <input name="subject_<?= $aud ?>" maxlength="150" value="<?= e($cfg[$aud]['subject']) ?>"></label>
    <label>Email <textarea name="text_<?= $aud ?>" rows="<?= $aud === 'class' ? 26 : 14 ?>"><?= e($cfg[$aud]['text']) ?></textarea></label>
    <?php endforeach; ?>
    <p class="small muted">Fill-ins: {parent} {children} {next_camps} (the next two camps set up in Ops) {both_parents}; {button} on its own line is the sign-in button.
      A short first line with no full stop shows as a heading. Clear a box to go back to the standard wording.</p>
    <button class="primary">Save</button>
  </form>
  <?php endif; ?>
</section>
