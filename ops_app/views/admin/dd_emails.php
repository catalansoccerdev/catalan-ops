<?php require __DIR__ . '/_tabs.php'; ?>
<h1>DD set-up emails</h1>
<p class="muted">When a parent sets up a Direct Debit, Access Payments emails inbox@catalansoccer.com. Every 15 minutes Ops reads those emails (the inbox itself isn't changed), switches the family's DD on, saves the Bank Reference Number, adds a note with the details and ticks off their Direct Debit tasks. If it can't find the customer it makes a task on the "<?= e(DDMAIL_BOARD) ?>" board.</p>
<form method="post" action="/admin/dd-emails" class="inline-form"><?= csrf_field() ?><button class="primary">Check the inbox now</button></form>

<?php if ($preview): ?>
<section class="card">
  <h2>Waiting to be picked up <span class="badge warn"><?= count($preview) ?></span></h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Received</th><th>Name on the DD</th><th>Reference</th><th>First collection</th><th>Customer</th><th>Will</th></tr></thead>
    <?php foreach ($preview as $r): ?>
      <tr><td class="nowrap"><?= e($r['received'] ? date('j M H:i', strtotime($r['received'])) : '') ?></td><td><?= e($r['name']) ?></td><td><?= e($r['ref']) ?></td><td><?= e($r['first']) ?></td>
        <td><?= $r['family_id'] ? '<a href="/families/' . (int) $r['family_id'] . '">' . e($r['family']) . '</a> <span class="small muted">(' . e($r['matched']) . ')</span>' : '<span class="bad-text">No match</span>' ?></td>
        <td class="small"><?= $r['family_id'] ? 'Switch DD on, save ref, add note' : 'Make a task to sort it out' ?></td></tr>
    <?php endforeach; ?>
  </table></div>
</section>
<?php endif; ?>

<section class="card">
  <h2>Done</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Received</th><th>Name on the DD</th><th>Reference</th><th>First collection</th><th>Customer</th><th>On the account now</th><th>Result</th></tr></thead>
    <?php foreach ($log as $r): ?>
      <tr><td class="nowrap"><?= e($r['received_at'] ? date('j M H:i', strtotime($r['received_at'])) : '') ?></td><td><?= e($r['payer']) ?></td><td><?= e($r['ref']) ?></td><td><?= e(fdate($r['first_collection'])) ?></td>
        <td><?= $r['family_id'] ? '<a href="/families/' . (int) $r['family_id'] . '">' . e($r['family'] ?? '#' . $r['family_id']) . '</a>' : '—' ?></td>
        <td class="small"><?php if ($r['family_id']): ?>
          <?= strcasecmp((string) $r['dd_status'], 'DD') === 0 ? '<span class="good-text">DD on</span>' : '<span class="bad-text">DD ' . e($r['dd_status'] ?: 'not set') . '</span>' ?>
          · <?= (int) $r['ref_saved'] ? 'ref saved' : '<span class="bad-text">no ref</span>' ?>
          · <?= (int) $r['ref_notes'] ? 'noted' : '<span class="bad-text">no note</span>' ?>
          <?= (int) $r['dd_tasks'] ? ' · <span class="bad-text">' . (int) $r['dd_tasks'] . ' DD task open</span>' : '' ?>
        <?php endif; ?></td>
        <td><?= match ($r['outcome']) {
            'updated' => '<span class="badge good">DD switched on</span>',
            'no match' => '<span class="badge bad">No match: task made</span>',
            'before automation' => '<span class="badge">Already there when this started</span>'
                . ($r['family_id'] ? ' <form method="post" action="/admin/dd-emails/apply" class="inline-form">' . csrf_field() . '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><button class="small">Apply now</button></form>' : ''),
            default => '<span class="badge warn">' . e($r['outcome']) . '</span>',
        } ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$log): ?><tr><td colspan="6" class="muted">Nothing yet.</td></tr><?php endif; ?>
  </table></div>
</section>
