<?php require __DIR__ . '/_tabs.php'; ?>
<?php
$sw = function (string $k) use ($on, $isAdmin): string {
    $state = $on[$k] ? '<span class="badge good">On</span>' : '<span class="badge">Off</span>';
    if (!$isAdmin) {
        return $state;
    }
    return $state . ' <form method="post" action="/reports/autopilot" class="inline-form">' . csrf_field()
        . '<input type="hidden" name="key" value="' . e($k) . '"><button name="action" value="' . ($on[$k] ? 'off' : 'on') . '" class="small' . ($on[$k] ? '' : ' primary') . '">'
        . ($on[$k] ? 'Turn off' : 'Turn on') . '</button></form>';
};
$when = fn (?string $d) => $d ? e(fdate(substr($d, 0, 10), 'D j M')) . ' ' . e(substr($d, 11, 5)) : '-';
$fl = fn ($id, $name) => $id ? '<a href="/families/' . (int) $id . '">' . e($name ?: 'Family') . '</a>' : '-';
$st = $speed['stats'];
?>
<h1>Autopilot</h1>
<p class="muted small">Jobs Ops runs by itself every 5 minutes. Last run: <?= $lastRun ? $when($lastRun) : 'not yet' ?>.
<?php if ($lastErr): ?><span class="bad-text">Last problem: <?= e($lastErr) ?></span>
  <?php if ($isAdmin): ?><form method="post" action="/reports/autopilot" class="inline-form"><?= csrf_field() ?><button name="action" value="clear_error" class="small">Clear</button></form><?php endif; ?>
<?php endif; ?></p>

<section class="card">
  <div class="card-head"><h2>Speed to lead</h2><div><?= $sw('lead') ?></div></div>
  <p>Every new Meta or website class enquiry gets a text within 15 minutes, 8am to 8pm (night-time enquiries get it at 8am). It isn't sent if someone has already called them, if they had one in the last week, or for camp enquiries.</p>
  <p class="small"><b>Wording</b> (change it on <a href="/sms/templates">SMS templates</a>, "<?= e(AP_LEAD_TPL) ?>"):<br><?= e($leadTpl) ?></p>
  <div class="stats">
    <div class="stat"><b><?= (int) $st['n'] ?></b><span>Enquiries, last 30 days</span></div>
    <div class="stat"><b><?= e(ap_mins($st['median'])) ?></b><span>Typical wait for a first call</span></div>
    <div class="stat"><b><?= (int) $st['in60'] ?>%</b><span>Called within an hour</span></div>
    <div class="stat <?= $speed['total'] ? '' : 'quiet' ?>"><b><?= (int) $speed['total'] ?></b><span>Not called yet (last 7 days)</span></div>
  </div>
  <?php if ($speed['waiting']): ?>
  <h3>Waiting for a call</h3>
  <table class="list">
    <?php foreach (array_slice($speed['waiting'], 0, 15) as $r): ?>
    <tr><td><?= $fl($r['family_id'], $r['name']) ?> <span class="small muted"><?= e((string) $r['lead_type']) ?></span></td>
      <td class="small muted"><?= $when($r['received_at']) ?></td>
      <td class="num"><span class="badge <?= $r['waiting'] > 240 ? 'bad' : 'warn' ?>"><?= e(ap_mins($r['waiting'])) ?></span></td></tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
  <details><summary class="small">Last 15 texts</summary>
    <table class="list">
      <?php foreach ($leads as $l): ?>
      <tr><td><?= $fl($l['family_id'], $l['family']) ?></td><td class="small muted">enquired <?= $when($l['received_at']) ?></td>
        <td><?= $l['status'] === 'sent' ? '<span class="badge good">Sent ' . $when($l['sent_at']) . '</span>' : '<span class="badge">' . e(ucfirst($l['status'])) . '</span>' ?> <span class="small muted"><?= e((string) $l['note']) ?></span></td></tr>
      <?php endforeach; ?>
      <?php if (!$leads): ?><tr><td class="muted">None yet.</td></tr><?php endif; ?>
    </table>
  </details>
</section>

<section class="card">
  <div class="card-head"><h2>Direct Debit chase</h2><div><?= $sw('dd') ?></div></div>
  <p>Once a child has been to their first paid class (marked present on the register, after any trial) and the family still has no Direct Debit reference and owes money on a class, they get a text with their Smart Debit sign-up link. One a week, up to <?= AP_DD_MAX ?>, Monday to Saturday 10am to 6pm. After the <?= AP_DD_MAX ?>rd text, a task goes on the "<?= e(AP_DD_BOARD) ?>" board. It stops as soon as a DD reference is saved. Recurring card, cash, CCV and DO NOT BILL families are never texted.</p>
  <p class="small"><b>Wording</b> (change it on <a href="/sms/templates">SMS templates</a>, "<?= e(AP_DD_TPL) ?>"):<br><?= e($ddTpl) ?><br><span class="muted">{link} becomes <?= e(AP_DD_LINK) ?>CS12345 with the family's CS number.</span></p>
  <h3><?= count($cands) ?> famil<?= count($cands) === 1 ? 'y' : 'ies' ?> to chase now</h3>
  <?php if ($cands): ?>
  <details <?= count($cands) <= 12 ? 'open' : '' ?>><summary class="small">Show them</summary>
  <table class="list">
    <tr><th>Family</th><th>Children</th><th>First class</th><th class="num">To collect</th><th>Texts</th></tr>
    <?php foreach ($cands as $fid => $c): $ch = $chase[$fid] ?? null; ?>
    <tr><td><?= $fl($fid, $c['name']) ?> <span class="small muted">CS<?= (int) $c['legacy_id'] ?></span></td><td class="small"><?= e($c['kids']) ?></td>
      <td class="small muted"><?= e(fdate((string) $c['first_class'], 'j M')) ?></td><td class="num"><?= money($c['owed']) ?></td>
      <td class="small"><?php if (!$ch || (int) $ch['texts'] === 0): ?><span class="muted">none yet</span><?php else: ?><?= (int) $ch['texts'] ?> of <?= AP_DD_MAX ?>, next <?= e(fdate(substr((string) $ch['next_after'], 0, 10), 'j M')) ?><?php endif; ?>
        <?= $ch && $ch['status'] !== 'active' ? '<span class="badge">' . e($ch['status'] === 'no_mobile' ? 'No mobile: task' : ucfirst($ch['status'])) . '</span>' : '' ?></td></tr>
    <?php endforeach; ?>
  </table>
  </details>
  <?php endif; ?>
  <?php if ($ddTasks): ?><p class="small">Handed to the team: <?php foreach ($ddTasks as $t) { echo $fl($t['family_id'], $t['family']) . ' · '; } ?></p><?php endif; ?>
</section>

<section class="card">
  <div class="card-head"><h2>Status updates</h2><div><?= $sw('status') ?></div></div>
  <p>Once a day: New Enquiry, TRIALIST or Lapsed families with a paid place in a class this term or next become <b>Active Member</b> (keeping Live DD / Non DD / Recurring Card). New or Cold Enquiries with a trial booked become <b>TRIALIST</b>. Active Members with no place left this term or next, once their last class has finished, become <b>Lapsed Remarket</b> (not families already booked to lapse, or who signed up in the last 3 weeks). Each change leaves a note on the account and can be undone below. If a day wants more than <?= AP_STATUS_MAX ?> changes it stops and shows a problem here instead.</p>
  <?php $byRule = []; foreach ($statusPreview as $c) { $byRule[$c['rule']][] = $c; } $ruleName = ['active' => 'Become Active Member', 'trialist' => 'Become TRIALIST', 'lapsed' => 'Become Lapsed Remarket']; ?>
  <h3><?= count($statusPreview) ?> change<?= count($statusPreview) === 1 ? '' : 's' ?> waiting</h3>
  <?php foreach ($ruleName as $rk => $rn): if (empty($byRule[$rk])) continue; ?>
  <details><summary><?= e($rn) ?>: <?= count($byRule[$rk]) ?></summary>
    <table class="list"><?php foreach (array_slice($byRule[$rk], 0, 200) as $c): ?>
      <tr><td><?= $fl($c['id'], $c['name']) ?></td><td class="small muted"><?= e($c['from']) ?> → <b><?= e($c['to']) ?></b></td></tr>
    <?php endforeach; ?></table>
  </details>
  <?php endforeach; ?>
  <?php if ($isAdmin && $statusPreview): ?>
  <form method="post" action="/reports/autopilot" class="inline-form"><?= csrf_field() ?><button name="action" value="status_run" class="primary">Make these <?= count($statusPreview) ?> changes now</button></form>
  <?php endif; ?>
  <?php if ($statusLog): ?>
  <details><summary class="small">Recent automatic changes</summary>
    <table class="list"><?php foreach ($statusLog as $l): ?>
      <tr><td><?= $fl($l['family_id'], $l['family']) ?></td><td class="small muted"><?= e((string) $l['from_status']) ?> → <?= e($l['to_status']) ?></td><td class="small muted"><?= $when($l['created_at']) ?></td>
        <td><?php if ($l['undone_at']): ?><span class="badge">Undone</span><?php elseif ($isAdmin): ?><form method="post" action="/reports/autopilot" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $l['id'] ?>"><button name="action" value="status_undo" class="small">Undo</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?></table>
  </details>
  <?php endif; ?>
</section>

<section class="card">
  <div class="card-head"><h2>Monday email to Ben</h2><div><?= $sw('weekly') ?></div></div>
  <p>Every Monday at 7:30am, from inbox@, to <?= e(AP_WEEKLY_TO) ?> only: last week's new members, losses, cash collected, money outstanding, the no-DD total and trial conversion, each compared with the week before.</p>
  <?php if ($sent): ?><p class="small muted">Sent: <?php foreach ($sent as $s) { echo 'week of ' . e(fdate($s['wk'], 'j M')) . ' ' . ($s['sent_at'] ? ($s['sent_to'] === 'baseline' ? '(starting point, not sent)' : 'sent ' . $when($s['sent_at'])) : '<span class="bad-text">not sent</span>') . ' · '; } ?></p><?php endif; ?>
  <?php if ($weekly): ?>
  <details><summary class="small">Preview (last week's figures)</summary>
    <p class="small"><b><?= e($weekly[0]) ?></b></p>
    <pre class="small" style="white-space:pre-wrap"><?= e($weekly[1]) ?></pre>
  </details>
  <?php endif; ?>
</section>

<p class="small"><a href="/reports/at-risk">Families at risk</a> · <a href="/reports/reconcile">Money reconciliation</a> · <a href="/reports/forecast">Next term forecast</a></p>
