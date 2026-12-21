<?php require __DIR__ . '/_tabs.php'; ?>
<h1>6B archive</h1>
<section class="card stack">
  <p>Final copy of 6B, taken before 6B Digital switched the 6B site off.
     <?php if ($last): ?><span class="muted">Last batch <?= e(date('j M Y H:i', strtotime((string)$last))) ?>.</span><?php endif; ?></p>
  <table class="table">
    <tr><th>6B parents</th><td><?= number_format((int)($stats['contacts']['pages'] ?? 0)) ?> pages copied · <?= number_format((int)($stats['contacts']['lists'] ?? 0)) ?> list rows ·
      <?= number_format((int)($stats['contacts']['matched'] ?? 0)) ?> matched to an Ops family · <?= number_format((int)($stats['contacts']['unmatched'] ?? 0)) ?> not matched</td></tr>
    <tr><th>6B children</th><td><?= number_format((int)($stats['children']['n'] ?? 0)) ?> copied · <?= number_format((int)($stats['children']['matched'] ?? 0)) ?> matched to an Ops child</td></tr>
    <tr><th>6B classes</th><td><?= number_format((int)($stats['classes']['n'] ?? 0)) ?> listed · <?= number_format((int)($stats['classes']['matched'] ?? 0)) ?> already in Ops · <?= number_format((int)($stats['classes']['pages'] ?? 0)) ?> class pages copied</td></tr>
    <tr><th>Notes</th><td><?= number_format((int)$stats['notes']) ?> 6B notes and tasks on Ops families/children (shown with "(6B)" after the name)</td></tr>
    <tr><th>All notes from 6B</th><td><?= number_format((int)($stats['legacy_notes']['n'] ?? 0)) ?> (including older copies)<?php if (!empty($stats['legacy_notes']['first'])): ?>, <?= e(date('j M Y', strtotime((string)$stats['legacy_notes']['first']))) ?> to <?= e(date('j M Y', strtotime((string)$stats['legacy_notes']['last']))) ?><?php endif; ?></td></tr>
    <tr><th>Calls</th><td><?= number_format((int)$stats['calls']) ?> 6B call records</td></tr>
    <tr><th>Files</th><td><?= number_format((int)($stats['files']['n'] ?? 0)) ?> uploaded files saved (<?= number_format(((int)($stats['files']['bytes'] ?? 0)) / 1048576, 1) ?> MB)</td></tr>
    <?php $mg = []; foreach ($stats['misc'] as $mk) { $mb = preg_replace('/_\d{3}$/', '', $mk); $mg[$mb] = ($mg[$mb] ?? 0) + 1; } ?>
    <tr><th>Other 6B pages</th><td><?= $mg ? e(implode(', ', array_map(fn($b, $c) => $c > 1 ? $b . ' (' . $c . ' parts)' : $b, array_keys($mg), $mg))) : '—' ?></td></tr>
  </table>
  <p class="small muted">Each family's full 6B record (details, notes, invoices and payments, classes, children, swaps, files) is on the family page under "6B record".
     6B only ever showed the latest 50 notes for each parent, so older notes are not in this copy.</p>
  <p class="small">Copy key (valid until <?= e($until) ?>): <input readonly class="copy-field" id="archive6b-token" value="<?= e($token) ?>"></p>
</section>

<section class="card stack">
  <h2>Done in 6B after the switch-over (from 16 Oct 2026)</h2>
  <p class="small muted">Notes, tasks and calls staff added in 6B after Ops took over. Check each one has been done in Ops too (e.g. lapses, class moves, status changes).</p>
  <?php if (!$since && !$sinceCalls): ?><p class="muted">None.</p><?php endif; ?>
  <?php if ($since): ?>
  <table class="table">
    <thead><tr><th>When</th><th>Family</th><th>Note</th><th>By</th></tr></thead>
    <tbody>
    <?php foreach ($since as $s): ?>
      <tr><td><?= e(date('j M Y H:i', strtotime((string)$s['created_at']))) ?></td>
          <td><a href="<?= e(url('/families/' . (int)$s['family_id'])) ?>"><?= e($s['family']) ?></a></td>
          <td><?= nl2br(e(mb_strimwidth((string)$s['body'], 0, 400, '…'))) ?></td>
          <td><?= e($s['author_name']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
  <?php if ($sinceCalls): ?>
  <h3>Calls logged in 6B</h3>
  <table class="table">
    <thead><tr><th>When</th><th>Family</th><th>Outcome</th><th>Notes</th><th>By</th></tr></thead>
    <tbody>
    <?php foreach ($sinceCalls as $s): ?>
      <tr><td><?= e(date('j M Y H:i', strtotime((string)$s['called_at']))) ?></td>
          <td><a href="<?= e(url('/families/' . (int)$s['family_id'])) ?>"><?= e($s['family']) ?></a></td>
          <td><?= e($s['outcome']) ?></td><td><?= e(mb_strimwidth((string)$s['notes'], 0, 300, '…')) ?></td><td><?= e($s['caller_name']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>

<section class="card stack">
  <h2>Payments recorded in 6B after the switch-over</h2>
  <p class="small muted">Payment dates on 6B invoices from 16 Oct 2026 onwards. Nothing here has been added to Ops invoices: check each one against the family's Ops invoice.</p>
  <?php if (!$payments): ?><p class="muted">None.</p><?php else: ?>
  <table class="table">
    <thead><tr><th>Date</th><th>Family</th><th>6B invoice</th><th>Class</th><th>Payment</th><th>Amount</th><th>Method</th><th>6B status</th></tr></thead>
    <tbody>
    <?php foreach ($payments as $p): ?>
      <tr><td><?= e(date('j M Y', strtotime($p['date']))) ?></td>
          <td><?php if ($p['family_id']): ?><a href="<?= e(url('/families/' . (int)$p['family_id'] . '/6b')) ?>"><?= e($p['name']) ?></a><?php else: ?><?= e($p['name']) ?> (CS<?= (int)$p['contact_id'] ?>)<?php endif; ?></td>
          <td><?= e($p['invoice']) ?></td><td><?= e($p['class']) ?></td><td><?= (int)$p['payment'] ?></td>
          <td><?= e(money($p['amount'])) ?></td><td><?= e($p['method']) ?></td><td><?= e($p['status']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>

<section class="card stack">
  <h2>6B parents not matched to an Ops family (<?= count($unmatched) ?>)</h2>
  <p class="small muted">No Ops family has this CS number, email or phone. Their 6B record is kept here.</p>
  <?php if ($unmatched): ?>
  <table class="table">
    <thead><tr><th>CS</th><th>Name</th><th>6B status</th></tr></thead>
    <tbody>
    <?php foreach ($unmatched as $u): ?>
      <tr><td>CS<?= (int)$u['contact_id'] ?></td><td><?= e($u['name']) ?></td><td><?= e($u['status']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>

<section class="card stack">
  <h2>6B classes not in Ops (<?= count($missingClasses) ?>)</h2>
  <?php if ($missingClasses): ?>
  <table class="table">
    <thead><tr><th>6B ref</th><th>Class</th><th>6B status</th></tr></thead>
    <tbody>
    <?php foreach ($missingClasses as $m): ?>
      <tr><td><?= (int)$m['project_id'] ?></td><td><?= e($m['name']) ?></td><td><?= e($m['status']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
