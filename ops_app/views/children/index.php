<?php
$fq = child_filter_query($f);
$hidden = '';
foreach ($fq as $k => $v) {
    $hidden .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
}
$exportQs = http_build_query($fq);
?>
<?php require APP_ROOT . '/views/families/_tabs.php'; ?>
<form method="get" class="filters">
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Child, parent or email" autofocus>
  <select name="status"><option value="">Any status</option>
    <?php foreach (CHILD_STATUSES as $s): ?><option <?= $f['status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
  </select>
  <select name="class"><option value="">Any class</option>
    <?php foreach (['live' => 'Live classes', 'pending' => 'Upcoming classes'] as $st => $lbl): ?><optgroup label="<?= e($lbl) ?>">
      <?php foreach ($classes as $c): if ($c['status'] !== $st) continue; ?><option value="<?= (int) $c['id'] ?>" <?= (int) $f['class'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
    </optgroup><?php endforeach; ?>
  </select>
  <select name="tag"><option value="">Any tag</option>
    <?php foreach ($allTags as $t): if (!$t['n'] && (int) $f['tag'] !== (int) $t['id']) continue; ?><option value="<?= (int) $t['id'] ?>" <?= (int) $f['tag'] === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?> (<?= (int) $t['n'] ?>)</option><?php endforeach; ?>
  </select>
  <label class="inline"><input type="checkbox" name="in_class" value="1" <?= $f['in_class'] === '1' ? 'checked' : '' ?>> In a live class</label>
  <button>Search</button>
</form>

<div class="list-head">
  <span class="muted"><?= number_format($total) ?> <?= $total === 1 ? 'child' : 'children' ?></span>
  <a class="btn small" href="/children/export<?= $exportQs ? '?' . e($exportQs) : '' ?>">Export CSV</a>
</div>

<form method="post" action="/children/bulk" class="pick" id="pick-form" data-total="<?= (int) $total ?>" data-noun="children">
  <?= csrf_field() ?><?= $hidden ?>
  <div class="pick-bar">
    <span class="pick-count" id="pick-count">Tick children to change several at once</span>
    <?php if ($total > count($rows)): ?>
    <label class="inline pick-field" data-show="any"><input type="checkbox" name="all_matching" value="1" id="pick-all-matching"> Use all <?= number_format($total) ?> matching children</label>
    <?php endif; ?>
    <select name="action" id="pick-action" aria-label="What to do">
      <option value="">With ticked…</option>
      <option value="note">Add a note</option>
      <option value="status">Change status</option>
      <option value="tag_add">Add a tag</option>
      <option value="tag_remove">Remove a tag</option>
      <option value="export">Export to CSV</option>
    </select>
    <input class="pick-field" data-for="note" name="note" maxlength="5000" placeholder="Note to add" aria-label="Note">
    <select class="pick-field" data-for="status" name="new_status" aria-label="New status"><option value="">New status…</option><?php foreach (CHILD_STATUSES as $s): ?><option><?= e($s) ?></option><?php endforeach; ?></select>
    <input class="pick-field" data-for="tag_add tag_remove" name="tag_name" list="tag-list" maxlength="60" placeholder="Tag" aria-label="Tag">
    <button class="primary">Go</button>
  </div>
  <datalist id="tag-list"><?php foreach ($allTags as $t): ?><option value="<?= e($t['name']) ?>"><?php endforeach; ?></datalist>
  <div class="table-wrap">
    <table class="list">
      <thead><tr><th class="tick"><input type="checkbox" id="pick-page" aria-label="Tick all on this page"></th><th>Child</th><th>Age</th><th>Status</th><th>Classes</th><th>Family</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): $age = $r['date_of_birth'] ? (new DateTime($r['date_of_birth']))->diff(new DateTime('today'))->y : null; ?>
        <tr>
          <td class="tick"><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>" class="pick-row" aria-label="Tick <?= e($r['first_name']) ?>"></td>
          <td><a href="/children/<?= (int) $r['id'] ?>"><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></a><?php if (!empty($tags[(int) $r['id']])): ?><div class="tags"><?= tag_chips($tags[(int) $r['id']]) ?></div><?php endif; ?></td>
          <td class="nowrap"><?= $age === null ? '—' : $age ?></td>
          <td><?= $r['status'] ? status_badge($r['status']) : '' ?></td>
          <td class="small"><?= e($r['classes'] ?? '') ?></td>
          <td><?php if ($r['family_id']): ?><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family_name']) ?></a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" class="muted">No matches.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</form>
<?= pager_links($total, $per, $page, '/children', $fq) ?>
