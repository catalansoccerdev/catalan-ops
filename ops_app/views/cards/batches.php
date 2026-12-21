<?php /* Dream Team cards: print batches (14 Nov 2026). */ ?>
<?php require APP_ROOT . '/views/cards/_tabs.php'; ?>
<div class="card-head">
  <p class="muted">Each batch is one print run. It holds a unique, single-use code for every card printed, and one file to send to the printer.</p>
  <?php if (Auth::isAdmin()): ?><span><a class="btn" href="/cards/packs/new">+ New pack batch</a> <a class="btn" href="/cards/batches/new?kind=potw">+ Player of the Week batch</a> <a class="btn primary" href="/cards/batches/new">+ New print batch</a></span><?php endif; ?>
</div>

<div class="table-wrap">
<table class="list">
  <thead><tr><th>Batch</th><th>Series</th><th>Cards</th><th>Claimed</th><th>Cancelled</th><th>Made</th><th>Printer file</th></tr></thead>
  <tbody>
  <?php foreach ($batches as $b): ?>
    <tr>
      <td><a href="/cards/batches/<?= (int) $b['id'] ?>"><b><?= e($b['name']) ?></b></a><?= (int) $b['packs'] ? ' <span class="pill">Packs</span>' : '' ?><?= (int) $b['potw'] ? ' <span class="dtc-pill dtc-r-potw">Player of the Week</span>' : '' ?></td>
      <td><?= e(dtc_series_label((string) $b['series'])) ?></td>
      <td><?= number_format((int) $b['codes'] - (int) $b['voided']) ?><?= (int) $b['packs'] ? ' <span class="muted small">packs</span>' : '' ?></td>
      <td><?= number_format((int) $b['claimed']) ?></td>
      <td><?= (int) $b['voided'] ? number_format((int) $b['voided']) : '' ?></td>
      <td><?= e(fdate($b['created_at'])) ?><?= $b['created_by_name'] ? ' · ' . e($b['created_by_name']) : '' ?></td>
      <td><?= $b['exported_at'] ? 'Downloaded ' . e(fdate($b['exported_at'])) : '<span class="badge warn">Not downloaded yet</span>' ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$batches): ?><tr><td colspan="7" class="muted">No print batches yet.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
