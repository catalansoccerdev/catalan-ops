<?php require __DIR__ . '/_tabs.php'; ?>
<h1>CS numbers</h1>

<section class="card stack">
  <p>Highest CS number: <b>CS<?= (int) ($stats['top'] ?? 0) ?></b> · <?= number_format((int) ($stats['numbered'] ?? 0)) ?> families numbered ·
    <?= number_format((int) ($stats['no_cs'] ?? 0)) ?> without one</p>
  <p>Ops creating CS numbers: <?= $auto ? '<span class="badge good">On</span>' : '<span class="badge warn">Off</span> class families get a CS number only from a 6B import' ?><br>
    6B imports: <?= $locked ? '<span class="badge good">Locked</span>' : '<span class="badge warn">Open</span>' ?></p>

  <?php if ($auto): ?>
    <form method="post" action="/admin/cs-numbers" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="mode">
      <label class="inline"><input type="radio" name="mode" value="all" <?= $mode === 'all' ? 'checked' : '' ?>> <b>Every new family</b> gets a CS number as soon as it's added (website and Meta enquiries, online and camp bookings, families added by hand), like 6B</label>
      <label class="inline"><input type="radio" name="mode" value="class" <?= $mode === 'class' ? 'checked' : '' ?>> Only when a child <b>joins a class</b> (enquiries and camp-only customers stay without one)</label>
      <div><button>Save</button></div>
    </form>
  <?php endif; ?>

  <?php if (!$auto): ?>
    <div class="card">
      <h2>Switch over from 6B</h2>
      <p class="small">Do this once the final 6B uploads are done. From then on:</p>
      <ol class="small">
        <li>when a child joins a class (online booking confirmed, enrolled in Ops, sale or term rollover) and the family has no CS number, it gets the next one, starting at CS<?= max((int) $start, (int) ($stats['top'] ?? 0) + 1) ?>. Ops numbers start at CS<?= (int) $start ?> so they never clash with numbers 6B keeps giving out while it runs as a backup;</li>
        <li>camp-only customers and enquiries keep no CS number until they join a class;</li>
        <li>6B uploads are locked, so an old export can't overwrite newer Ops data.</li>
      </ol>
      <p class="small warn-text">Families added to 6B after this (e.g. from website enquiries) won't come into Ops with their 6B number. Ops is the master: use the Ops CS number for Smart Debit.</p>
      <form method="post" action="/admin/cs-numbers"><?= csrf_field() ?><input type="hidden" name="action" value="go_live"><button class="primary">Switch over: Ops creates CS numbers</button></form>
    </div>
  <?php else: ?>
    <form method="post" action="/admin/cs-numbers"><?= csrf_field() ?><input type="hidden" name="action" value="auto_off"><button class="small">Stop creating CS numbers</button></form>
  <?php endif; ?>
  <form method="post" action="/admin/cs-numbers"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $locked ? 'unlock' : 'lock' ?>"><button class="small"><?= $locked ? 'Unlock 6B imports' : 'Lock 6B imports' ?></button></form>
</section>

<?php if ($auto): ?>
<section class="card stack">
  <h2>Recent families without a CS number (<?= count($recent) ?>)</h2>
  <form method="get" action="/admin/cs-numbers" class="row"><label class="inline">Added in the last <input type="number" name="days" value="<?= (int) $days ?>" min="1" max="365" size="3"> days</label><button class="small">Show</button></form>
  <?php if ($recent): ?>
  <p class="small muted">Untick anything that's a test or spam record. Ticked families get the next CS numbers, oldest first. Likely test/spam entries start unticked.</p>
  <form method="post" action="/admin/cs-numbers" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="number_recent"><input type="hidden" name="days" value="<?= (int) $days ?>">
    <div class="table-wrap"><table class="list small">
      <thead><tr><th></th><th>Added</th><th>Family</th><th>Children</th><th>Email</th><th>Phone</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($recent as $f): ?>
        <tr><td><input type="checkbox" name="ids[]" value="<?= (int) $f['id'] ?>" <?= cs_looks_junk($f) ? '' : 'checked' ?>></td>
          <td class="nowrap"><?= e(date('j M Y', strtotime($f['created_at']))) ?></td><td><a href="/families/<?= (int) $f['id'] ?>"><?= e($f['name']) ?></a></td>
          <td><?= e((string) $f['kids']) ?></td><td><?= e((string) $f['email']) ?></td><td class="nowrap"><?= e((string) $f['phone']) ?></td><td><?= e((string) $f['membership_status']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <div><button class="primary">Give the ticked families a CS number</button></div>
  </form>
  <?php else: ?>
    <p class="muted">Every family added in the last <?= (int) $days ?> days has a CS number.</p>
  <?php endif; ?>
</section>
<?php endif; ?>

<section class="card">
  <h2>Families in a class without a CS number (<?= count($missing) ?>)</h2>
  <?php if ($auto): ?><p class="small muted">Should stay empty: any family that appears here is numbered when this page loads.</p><?php endif; ?>
  <div class="table-wrap"><table class="list small">
    <thead><tr><th>Added</th><th>Family</th><th>Children</th><th>Email</th><th>Phone</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($missing as $f): ?>
      <tr><td class="nowrap"><?= e(date('j M Y', strtotime($f['created_at']))) ?></td><td><a href="/families/<?= (int) $f['id'] ?>"><?= e($f['name']) ?></a></td>
        <td><?= e((string) $f['kids']) ?></td><td><?= e((string) $f['email']) ?></td><td class="nowrap"><?= e((string) $f['phone']) ?></td><td><?= e((string) $f['membership_status']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$missing): ?><tr><td colspan="6" class="muted">Every family with a child in a class has a CS number.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
