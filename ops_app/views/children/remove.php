<h1>Remove <?= e(trim($child['first_name'] . ' ' . $child['last_name'])) ?></h1>
<p class="muted">From <a href="/families/<?= (int) $child['family_id'] ?>"><?= e($child['family_name'] ?? 'their family') ?></a><?= $child['date_of_birth'] ? ' · born ' . e(fdate($child['date_of_birth'])) : '' ?> · Ops #<?= (int) $child['id'] ?></p>

<section class="card">
  <h2>What's on this record</h2>
  <?php if ($links): ?>
    <p><?= e(implode(', ', array_map(fn($t, $n) => "$n " . childrm_label($t), array_keys($links), $links))) ?></p>
    <?php if ($classes): ?><ul class="small"><?php foreach ($classes as $c): ?><li><?= e($c['name']) ?> <span class="muted">(<?= e($c['status']) ?>)</span></li><?php endforeach; ?></ul><?php endif; ?>
  <?php else: ?><p class="muted">Nothing: no classes, registers, invoices, camp days or notes.</p><?php endif; ?>
</section>

<?php if ($others): ?>
<section class="card">
  <h2>It's a duplicate: merge into the other record</h2>
  <p class="small muted">Everything on this record (classes, registers, invoices, camp days, notes) moves onto the child you keep, and any missing details (date of birth, medical info) are filled in from this one. Then this record is removed.</p>
  <form method="post" action="/children/<?= (int) $child['id'] ?>/remove" class="stack"><?= csrf_field() ?>
    <input type="hidden" name="do" value="merge">
    <label>Keep
      <select name="into" required><option value="">Choose…</option>
        <?php foreach ($others as $o): ?><option value="<?= (int) $o['id'] ?>"<?= (int) $o['id'] === $suggest ? ' selected' : '' ?>><?= e(trim($o['first_name'] . ' ' . $o['last_name'])) ?><?= $o['date_of_birth'] ? ' · born ' . e(fdate($o['date_of_birth'])) : '' ?> (#<?= (int) $o['id'] ?>)</option><?php endforeach; ?>
      </select></label>
    <label class="inline"><input type="checkbox" name="confirm" value="1" required> Yes, they're the same child</label>
    <button class="primary">Merge and remove this record</button>
  </form>
</section>
<?php endif; ?>

<section class="card">
  <h2>Delete this child</h2>
  <?php if ($blocking): ?>
    <p class="bad-text small">Can't delete: this record has <?= e(implode(', ', array_map(fn($t, $n) => "$n " . childrm_label($t), array_keys($blocking), $blocking))) ?>. <?= $others ? 'Merge it into the other record above instead.' : 'Take them out of their classes first, or ask an admin.' ?></p>
  <?php else: ?>
    <p class="small muted">For a child added by mistake. Any notes or tasks about them move onto the family.</p>
    <form method="post" action="/children/<?= (int) $child['id'] ?>/remove" class="stack"><?= csrf_field() ?>
      <input type="hidden" name="do" value="delete">
      <label class="inline"><input type="checkbox" name="confirm" value="1" required> Yes, delete <?= e($child['first_name']) ?> from this account</label>
      <button class="danger">Delete child</button>
    </form>
  <?php endif; ?>
</section>
