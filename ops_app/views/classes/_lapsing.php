<?php
/* Lapsed Members class page: children booked to move in later (3 Nov 2026). Needs $class. */
if (stripos((string) $class['name'], 'laps') !== false && function_exists('lapse_incoming')):
    $liRows = lapse_incoming((int) $class['id']);
?>
<section class="card" id="lapsing-in">
  <div class="card-head"><h2>Still attending their current class</h2><span class="badge <?= $liRows ? 'warn' : 'neutral' ?>"><?= count($liRows) ?> still attending</span></div>
  <?php if (!$liRows): ?><p class="small muted">Everyone in this class has finished their current class.</p><?php else: ?>
  <p class="small muted">In this lapsed class already, but still attending their current class until their last session; they come off that class automatically after it. They're only counted once in member numbers. <a href="/reports/lapses">All lapses this term</a></p>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Child</th><th>Family</th><th>Current class</th><th>Last session</th><th>Reason</th></tr></thead>
    <tbody>
    <?php foreach ($liRows as $r): ?>
      <tr><td><a href="/children/<?= (int) $r['child_id'] ?>"><?= e($r['child']) ?></a></td><td><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family']) ?></a></td>
        <td class="small"><?= e(implode(', ', $r['from'])) ?: '—' ?></td><td class="nowrap"><?= e(fdate($r['last_session'] ?? date('Y-m-d', strtotime($r['effective_on'] . ' -1 day')))) ?></td><td class="small"><?= e((string) $r['reason']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php endif; ?>
