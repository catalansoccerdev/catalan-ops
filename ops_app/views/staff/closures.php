<div class="card-head"><h1>Closed days</h1></div>
<?php require __DIR__ . '/_tabs.php'; ?>
<p class="muted">Days when classes don't run (camp weeks, Christmas, closed weekends). Building the rota skips them, coaches aren't asked for registers on them, and online booking never offers one as a first session.</p>
<?php if (Auth::isAdmin()): ?>
<section class="card">
  <h2>Add days with no classes</h2>
  <form method="post" action="/rota/closed" class="row"><?= csrf_field() ?>
    <label>From<input type="date" name="from" required></label>
    <label>To<input type="date" name="to"></label>
    <label>Why<input name="reason" maxlength="80" placeholder="e.g. Easter camp"></label>
    <button class="primary">Add</button>
  </form>
</section>
<?php endif; ?>
<section class="card">
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Dates</th><th>Why</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($groups as $g): ?>
      <tr><td><?= e(fdate($g['from'], 'D j M Y')) ?><?= $g['to'] !== $g['from'] ? ' – ' . e(fdate($g['to'], 'D j M Y')) : '' ?></td><td><?= e($g['reason']) ?></td>
        <td><?php if (Auth::isAdmin()): ?><form method="post" action="/rota/closed" class="inline-form" data-confirm="Put classes back on for these days?"><?= csrf_field() ?>
          <input type="hidden" name="from" value="<?= e($g['from']) ?>"><input type="hidden" name="to" value="<?= e($g['to']) ?>"><input type="hidden" name="remove" value="1"><button class="small">Remove</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$groups): ?><tr><td colspan="3" class="muted">None.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
