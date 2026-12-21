<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Lapsed members</h1>
<p class="small">Families already on a lapsed status. For lapses booked to happen later (e.g. at the end of term), see <a href="/reports/lapses">Lapses this term</a>.</p>
<form method="get" class="filters"><label>Last class ended since <input type="date" name="since" value="<?= e($since) ?>"></label><button>Update</button></form>
<p><b><?= count($rows) ?></b> families.</p>
<table class="list">
  <thead><tr><th>Family</th><th>Status</th><th>Last class</th><th>Ended</th><th>Last call</th><th>Phone</th></tr></thead>
  <?php foreach ($rows as $r): ?>
    <tr><td><a href="/families/<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a></td><td><?= status_badge($r['membership_status']) ?></td>
    <td><?= e($r['last_class']) ?></td><td class="nowrap"><?= fdate($r['last_class_end']) ?></td><td class="nowrap"><?= fdate($r['last_call']) ?: '—' ?></td><td><?= e($r['phone']) ?></td></tr>
  <?php endforeach; ?>
</table>
