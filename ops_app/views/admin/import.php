<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Import from old CRM</h1>
<?php if (!$legacy): ?>
  <p>No old database is set. Add its name under <code>legacy_db</code> in <code>config.php</code>.</p>
<?php else: ?>
  <p>Source database: <code><?= e($legacy) ?></code>. Staff logins and passwords are never imported. Running it again updates records instead of duplicating them.</p>
  <?php if (isset($counts['error'])): ?><div class="flash bad">Can't read the old database: <?= e($counts['error']) ?></div><?php endif; ?>
  <table class="list" id="import-table">
    <thead><tr><th>Step</th><th class="num">In old CRM</th><th class="num">Processed</th><th>Done</th></tr></thead>
    <?php foreach ($steps as $key => $label): $s = $byStep[$key] ?? null; ?>
      <tr data-step="<?= e($key) ?>"><td><?= e($label) ?></td><td class="num"><?= isset($counts[$key]) ? number_format($counts[$key]) : '' ?></td>
      <td class="num done-count"><?= number_format((int) ($s['rows_done'] ?? 0)) ?></td><td class="finished"><?= !empty($s['finished']) ? '✓' : '' ?></td></tr>
    <?php endforeach; ?>
  </table>
  <div class="actions">
    <button class="primary" id="import-run" data-csrf="<?= e(csrf_token()) ?>">Run import</button>
    <form method="post" action="/admin/import"><?= csrf_field() ?><input type="hidden" name="reset" value="1"><button>Start again from the beginning</button></form>
  </div>
  <p id="import-status" class="muted"></p>
<?php endif; ?>
