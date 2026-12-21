<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Class check against 6B</h1>
<p class="muted">Children who are still in a live or upcoming class in Ops that 6B no longer had them in at the switch-over (usually because they were moved to another class in 6B). Their invoice often still sits on the old class.</p>

<?php if (!$rows): ?>
  <section class="card"><p>Nothing to fix: every class place matches 6B.</p></section>
<?php else: ?>
<form method="post" action="/reports/class-check" class="stack"><?= csrf_field() ?>
  <section class="card">
    <div class="card-head"><h2><?= count($rows) ?> <?= count($rows) === 1 ? 'place' : 'places' ?> to check</h2>
      <button class="primary">Fix the ticked places</button></div>
    <p class="small muted">Fixing a place takes the child out of the old class (from today) and moves its invoice to the class you pick. Choose "Just take them out" if 6B has no other class for them; their invoice then stays where it is for you to edit or void.</p>
    <div class="table-wrap">
    <table class="list">
      <thead><tr><th></th><th>Child</th><th>Family</th><th>In Ops class (not in 6B)</th><th>6B has them in</th><th>Invoice on the old class</th></tr></thead>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><input type="checkbox" name="fix[]" value="<?= (int) $r['id'] ?>" <?= $r['targets'] ? 'checked' : '' ?> aria-label="Fix this place"></td>
          <td><a href="/children/<?= (int) $r['child_id'] ?>"><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></a></td>
          <td><?php if ($r['fam']): ?><a href="/families/<?= (int) $r['fam'] ?>"><?= e((string) $r['family_name']) ?></a><?php endif; ?></td>
          <td><a href="/classes/<?= (int) $r['programme_id'] ?>"><?= e($r['programme']) ?></a></td>
          <td><select name="target[<?= (int) $r['id'] ?>]" aria-label="Class 6B has them in">
              <?php foreach ($r['targets'] as $t): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?>
              <option value="0">Just take them out</option>
            </select></td>
          <td class="nowrap"><?php foreach ($r['invoices'] as $i): ?>
              <a href="/invoices/<?= (int) $i['id'] ?>/edit"><?= money($i['total']) ?> <?= status_badge($i['status']) ?></a><br>
            <?php endforeach; ?><?= $r['invoices'] ? '' : '<span class="muted small">None</span>' ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
    </div>
  </section>
</form>
<?php endif; ?>
