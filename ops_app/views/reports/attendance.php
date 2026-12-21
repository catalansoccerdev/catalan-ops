<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Attendance alerts</h1>
<form method="get" class="filters"><label>Missed the last <select name="missed"><?php for ($i = 1; $i <= 6; $i++): ?><option <?= $i === $n ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select> sessions</label><button>Update</button></form>
<p class="muted">Children in live classes who were marked absent at each of their last <?= $n ?> registers.</p>
<table class="list">
  <thead><tr><th>Child</th><th>Class</th><th>Family</th><th>Phone</th><th>Last here</th></tr></thead>
  <?php foreach ($rows as $r): ?>
    <tr><td><a href="/children/<?= (int) $r['child_id'] ?>"><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></a></td>
    <td><a href="/classes/<?= (int) $r['programme_id'] ?>"><?= e($r['programme']) ?></a></td>
    <td><?php if ($r['family_id']): ?><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family']) ?></a><?php endif; ?></td>
    <td><?= e($r['phone']) ?></td><td><?= fdate($r['last_present']) ?: 'Never' ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="5" class="muted">Nobody to flag.</td></tr><?php endif; ?>
</table>
