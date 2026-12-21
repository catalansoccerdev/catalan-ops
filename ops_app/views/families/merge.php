<p class="crumbs"><a href="/families/<?= (int) $family['id'] ?>"><?= e($family['name']) ?></a></p>
<h1>Merge duplicate records</h1>
<p class="muted">Use this when the same customer has two records, for example classes on one CS number and invoices on another.</p>

<section class="card">
  <form method="get" action="/families/<?= (int) $family['id'] ?>/merge" class="inline-form">
    <label>The other record's CS number (or # and the Ops number)
      <input name="other" value="<?= e($q) ?>" placeholder="e.g. CS17951" required></label>
    <button>Compare</button>
  </form>
  <?php if ($dupes): ?>
    <p class="small merge-hint">Records with the same email or phone:</p>
    <ul class="merge-dupes">
      <?php foreach ($dupes as $d): ?>
        <li><a href="/families/<?= (int) $family['id'] ?>/merge?with=<?= (int) $d['id'] ?>"><?= e($d['name']) ?></a>
          <?= $d['legacy_id'] ? '<span class="muted small">CS' . (int) $d['legacy_id'] . '</span>' : '' ?>
          <?= $d['membership_status'] ? status_badge($d['membership_status']) : '' ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<?php if ($other): ?>
<?php
$cols = [[$family, $sumA], [$other, $sumB]];
$kidList = fn(array $s) => $s['children'] ? implode(', ', array_map(fn($k) => trim($k['first_name'] . ' ' . $k['last_name']) . ($k['date_of_birth'] ? ' (' . fdate($k['date_of_birth']) . ')' : ''), $s['children'])) : '—';
$rows = [
    'CS number' => fn($f, $s) => $f['legacy_id'] ? 'CS' . (int) $f['legacy_id'] : '—',
    'Status' => fn($f, $s) => $f['membership_status'] ? status_badge($f['membership_status']) : '—',
    'Email' => fn($f, $s) => e((string) ($f['email'] ?: '—')),
    'Phone' => fn($f, $s) => e((string) ($f['phone'] ?: '—')),
    'Date added' => fn($f, $s) => fdate($f['created_at']),
    'Children' => fn($f, $s) => e($kidList($s)),
    'Classes' => fn($f, $s) => $s['classes'] . ($s['live'] ? ' (' . $s['live'] . ' live)' : ''),
    'Invoices' => fn($f, $s) => $s['invoices'] . ($s['unpaid'] ? ' <span class="badge bad">' . $s['unpaid'] . ' unpaid</span>' : ''),
    'Calls' => fn($f, $s) => (string) $s['calls'],
    'Notes' => fn($f, $s) => (string) $s['notes'],
    'Camp bookings' => fn($f, $s) => (string) $s['camps'],
];
?>
<section class="card">
  <form method="post" action="/families/<?= (int) $family['id'] ?>/merge" class="stack"><?= csrf_field() ?>
    <input type="hidden" name="other_id" value="<?= (int) $other['id'] ?>">
    <table class="list merge-compare">
      <thead><tr><th></th>
        <?php foreach ($cols as $i => [$f, $s]): ?>
          <th><label class="inline"><input type="radio" name="keep" value="<?= (int) $f['id'] ?>" <?= $i === 0 ? 'checked' : '' ?> required>
            Keep <a href="/families/<?= (int) $f['id'] ?>"><?= e($f['name']) ?></a></label></th>
        <?php endforeach; ?></tr></thead>
      <?php foreach ($rows as $label => $fn): ?>
        <tr><th><?= e($label) ?></th><?php foreach ($cols as [$f, $s]): ?><td><?= $fn($f, $s) ?></td><?php endforeach; ?></tr>
      <?php endforeach; ?>
    </table>
    <div class="merge-explain small">
      <p><b>What happens:</b> everything on the other record moves onto the one you keep: children, classes, registers, invoices and payments, calls, notes, tasks, tags, camps, kit and sales.</p>
      <p>A child with the same first name (and the same birthday, if both have one) is treated as the same child and combined. Blank details on the kept record are filled in from the other one. The kept record's status and CS number stay; the other CS number is added as a tag so you can still search for it.</p>
      <p>The other record is then removed. This can't be undone.</p>
    </div>
    <div class="inline-form">
      <label>Type MERGE to confirm <input name="confirm_merge" autocomplete="off" required size="8"></label>
      <button class="primary">Merge records</button>
    </div>
  </form>
</section>
<?php endif; ?>
