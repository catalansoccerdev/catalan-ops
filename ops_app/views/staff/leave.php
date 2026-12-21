<div class="card-head"><h1>Staffing</h1><?php if (Auth::isAdmin()): ?><a class="btn" href="/staff/leave/import">Import from the sheet</a><?php endif; ?></div>
<?php require __DIR__ . '/_tabs.php'; ?>
<?php require __DIR__ . '/_leave_requests.php'; ?>

<?php if ($clashes): ?>
<section class="card flash bad">
  <h2>On the rota but booked off</h2>
  <p class="small">These sessions still have someone who's on holiday or off sick. Find cover, or mark them absent on the rota.</p>
  <table class="list">
  <?php foreach ($clashes as $c): ?>
    <tr><td class="nowrap"><a href="/rota?w=<?= e(week_monday($c['shift_date'])) ?>#d-<?= e($c['shift_date']) ?>"><?= e(fdate($c['shift_date'], 'D j M')) ?> <?= e(time_label($c['start_time'])) ?></a></td>
      <td><?= e($c['staff_name']) ?> <span class="badge warn"><?= e(LEAVE_KINDS[$c['kind']]) ?></span></td><td class="small"><?= e($c['class_name'] ?? ($c['pitch'] !== '' ? 'Pitch ' . $c['pitch'] : '')) ?></td></tr>
  <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>

<div class="grid2">
<section class="card">
  <h2>Booked off</h2>
  <?php if (!$rows): ?><p class="muted">Nobody is booked off this term.</p><?php endif; ?>
  <table class="list">
  <?php $today = date('Y-m-d'); foreach ($rows as $r): $now = $r['starts_on'] <= $today && $r['ends_on'] >= $today; ?>
    <tr class="<?= $r['ends_on'] < $today ? 'faded' : '' ?>">
      <td><a href="/staff/<?= (int) $r['staff_id'] ?>"><?= e($r['staff_name']) ?></a><?= $now ? ' <span class="badge warn">off now</span>' : '' ?></td>
      <td class="nowrap"><span class="badge <?= $r['kind'] === 'sickness' ? 'bad' : '' ?>"><?= e(LEAVE_KINDS[$r['kind']]) ?></span></td>
      <td class="nowrap"><?= $r['starts_on'] === $r['ends_on'] ? e(fdate($r['starts_on'], 'D j M')) : e(fdate($r['starts_on'], 'j M')) . ' – ' . e(fdate($r['ends_on'], 'j M')) ?>
        <span class="muted small">(<?= leave_days($r['starts_on'], $r['ends_on']) ?> day<?= leave_days($r['starts_on'], $r['ends_on']) === 1 ? '' : 's' ?>)</span>
        <?php if ($r['note']): ?><div class="small muted"><?= e($r['note']) ?></div><?php endif; ?></td>
      <td class="num"><?php if (Auth::isAdmin()): ?>
        <details class="confirm"><summary>Remove</summary>
          <form method="post" action="/staff/leave/<?= (int) $r['id'] ?>/delete"><?= csrf_field() ?><input type="hidden" name="back" value="/staff/leave"><button class="danger small">Remove</button></form>
        </details><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </table>
</section>
<section class="card">
  <h2>Days off this term <span class="muted small"><?= e($termLabel) ?></span></h2>
  <?php if (!$totals): ?><p class="muted">None yet.</p><?php else: ?>
  <table class="list">
    <thead><tr><th>Who</th><th class="num">Holiday</th><th class="num">Sickness</th><th class="num">Other</th></tr></thead>
    <?php foreach ($totals as $name => $t): ?><tr><td><?= e($name) ?></td><td class="num"><?= $t['holiday'] ?: '' ?></td><td class="num"><?= $t['sickness'] ?: '' ?></td><td class="num"><?= $t['other'] ?: '' ?></td></tr><?php endforeach; ?>
  </table>
  <?php endif; ?>
  <?php if (Auth::isAdmin()): ?>
  <h2 class="gap-top">Book someone off</h2>
  <?php $leaveBack = '/staff/leave'; $fixedStaff = null; require __DIR__ . '/_leave_form.php'; ?>
  <?php endif; ?>
</section>
</div>
