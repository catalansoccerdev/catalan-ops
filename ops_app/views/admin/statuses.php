<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Customer statuses</h1>
<p class="muted">These are the choices in the Status drop-down on every family, shown in alphabetical order.</p>

<section class="card">
  <form method="post" action="/admin/statuses" class="inline-form"><?= csrf_field() ?>
    <input type="hidden" name="action" value="add">
    <label>New status <input name="name" maxlength="80" required placeholder="e.g. Paid Lapse / Live DD" size="30"></label>
    <button class="primary">Add status</button>
  </form>
</section>

<section class="card">
  <div class="card-head"><h2>Statuses</h2><span class="muted"><?= count($listed) ?></span></div>
  <div class="table-wrap">
  <table class="list status-list">
    <thead><tr><th>Status</th><th class="num">Families</th><th>Rename</th><th>Delete</th></tr></thead>
    <?php foreach ($listed as $i => $s): $n = $counts[$s] ?? 0; ?>
      <tr id="st-<?= md5($s) ?>">
        <td><?= status_badge($s) ?></td>
        <td class="num"><?php if ($n): ?><a href="/families?status=<?= e(rawurlencode($s)) ?>"><?= number_format($n) ?></a><?php else: ?><span class="muted">0</span><?php endif; ?></td>
        <td>
          <details><summary class="btn small">Rename</summary>
            <form method="post" action="/admin/statuses" class="inline-form"><?= csrf_field() ?>
              <input type="hidden" name="action" value="rename"><input type="hidden" name="old" value="<?= e($s) ?>">
              <input name="name" value="<?= e($s) ?>" maxlength="80" required size="26" aria-label="New name">
              <button class="small primary">Save</button>
            </form>
            <?php if ($n): ?><p class="small muted">All <?= number_format($n) ?> families with this status change too.</p><?php endif; ?>
          </details>
        </td>
        <td>
          <details><summary class="btn small">Delete</summary>
            <form method="post" action="/admin/statuses" class="inline-form" data-confirm="Delete the status &quot;<?= e($s) ?>&quot;?"><?= csrf_field() ?>
              <input type="hidden" name="action" value="delete"><input type="hidden" name="name" value="<?= e($s) ?>">
              <?php if ($n): ?>
                <label class="small">Move its <?= number_format($n) ?> <?= $n === 1 ? 'family' : 'families' ?> to
                  <select name="move_to" required><option value="">Choose…</option>
                    <?php foreach ($listed as $o): if ($o === $s) continue; ?><option><?= e($o) ?></option><?php endforeach; ?>
                  </select></label>
              <?php endif; ?>
              <button class="small">Delete status</button>
            </form>
          </details>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
  </div>
</section>

<?php if ($unlisted): ?>
<section class="card">
  <div class="card-head"><h2>Not on the list</h2><span class="muted"><?= count($unlisted) ?></span></div>
  <p class="hint">Some families have a status that isn't on the list above (typed in by hand or brought over from 6B). Add it to the list, or rename it to one of the statuses above to merge them.</p>
  <table class="list">
    <?php foreach ($unlisted as $s => $n): ?>
      <tr>
        <td><?= status_badge($s) ?></td>
        <td class="num"><a href="/families?status=<?= e(rawurlencode($s)) ?>"><?= number_format($n) ?></a></td>
        <td><form method="post" action="/admin/statuses" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="name" value="<?= e($s) ?>"><button class="small">Add to list</button></form></td>
        <td><form method="post" action="/admin/statuses" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="rename"><input type="hidden" name="old" value="<?= e($s) ?>">
          <select name="name" required aria-label="Merge into"><option value="">Merge into…</option><?php foreach ($listed as $o): ?><option><?= e($o) ?></option><?php endforeach; ?></select>
          <button class="small">Merge</button></form></td>
      </tr>
    <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>
