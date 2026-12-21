<?php
/* Coach 1-1 requests on the 1-1 schedule (18 Dec 2026). Sets $o2oReqCell for the grid cells. */
$o2oReqs = function_exists('o2oreq_pending') ? o2oreq_pending() : [];
$o2oReqCell = [];
foreach ($o2oReqs as $rq0) {
    $o2oReqCell[(int) $rq0['staff_id'] . '|' . $rq0['session_date'] . '|' . substr((string) $rq0['start_time'], 0, 5)][] = $rq0;
}
?>
<?php if ($o2oReqs): ?>
<section class="card o2o-reqs" id="coach-requests">
  <div class="card-head"><h2>Coach requests <span class="badge warn"><?= count($o2oReqs) ?></span></h2></div>
  <p class="muted small">1-1s a coach has added from their coach area. They aren't on the grid, invoiced or on the coach's pay until approved. <b>Approve</b> opens the booking form filled in: check the customer, payment and invoice, set the cost and coach pay, then book it.</p>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Coach</th><th>Date</th><th>Time</th><th>Child</th><th>Parent</th><th>Note</th><th></th></tr></thead>
    <?php foreach ($o2oReqs as $rq): ?>
      <tr id="req-<?= (int) $rq['id'] ?>">
        <td><?= e($rq['staff_name']) ?><div class="small muted">sent <?= e(fdate($rq['created_at'], 'j M')) ?></div></td>
        <td class="nowrap"><?= e(fdate($rq['session_date'], 'D j M')) ?><?= $rq['session_date'] < date('Y-m-d') ? '<div class="small muted">already happened</div>' : '' ?></td>
        <td class="nowrap"><?= e(o2o_hours($rq['start_time'], $rq['end_time'])) ?></td>
        <td><?= e($rq['who']) ?><?= $rq['family_id'] ? '' : ' <span class="badge warn">not matched</span>' ?></td>
        <td><?php if ($rq['family_id']): ?><a href="/families/<?= (int) $rq['family_id'] ?>#one2one"><?= e((string) $rq['family']) ?></a><?php else: ?><?= e(trim((string) $rq['parent_name'])) ?><?= $rq['parent_phone'] ? '<div class="small">' . e($rq['parent_phone']) . '</div>' : '' ?><?php endif; ?></td>
        <td class="small"><?= e((string) $rq['note']) ?><?php if ($rq['clash']): ?><div class="bad-text">Already on the grid that day: <a href="/one2one/<?= (int) $rq['clash']['id'] ?>/edit"><?= e(trim((string) $rq['clash']['child']) ?: 'a 1-1') ?></a></div><?php endif; ?></td>
        <td class="nowrap"><a class="btn small primary" href="/one2one/requests/<?= (int) $rq['id'] ?>/approve">Approve</a>
          <details class="o2o-decline"><summary class="small">Decline</summary>
            <form method="post" action="/one2one/requests/<?= (int) $rq['id'] ?>/decline" class="stack"><?= csrf_field() ?>
              <input name="decision_note" required minlength="3" maxlength="255" placeholder="Reason (the coach sees this)" aria-label="Reason">
              <button class="small">Decline</button></form></details></td>
      </tr>
    <?php endforeach; ?>
  </table></div>
</section>
<?php endif; ?>
