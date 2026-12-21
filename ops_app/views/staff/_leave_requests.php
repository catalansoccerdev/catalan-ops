<?php
/* Coach holiday requests waiting for the office (5 Nov 2026). Shown on Staffing > Holidays & sickness. */
[$lrPending, $lrRecent] = function_exists('leave_requests_for_office') ? leave_requests_for_office() : [[], []];
$lrStatus = ['approved' => ['Approved', 'good'], 'declined' => ['Declined', 'bad'], 'withdrawn' => ['Withdrawn', '']];
?>
<section class="card" id="requests">
  <div class="card-head"><h2>Time off requests from coaches</h2><?php if ($lrPending): ?><span class="badge warn"><?= count($lrPending) ?> waiting</span><?php endif; ?></div>
  <?php if (!$lrPending): ?><p class="muted">No requests waiting. Coaches ask from My shifts &rarr; Request time off.</p><?php endif; ?>
  <?php foreach ($lrPending as $r): $days = (int) ((strtotime($r['starts_on']) - strtotime(date('Y-m-d'))) / 86400); ?>
    <div class="lr-item">
      <div class="lr-head">
        <a href="/staff/<?= (int) $r['staff_id'] ?>"><b><?= e($r['staff_name']) ?></b></a>
        <span class="nowrap"><?= e(holiday_dates_label($r)) ?></span>
        <?php if ($r['short_notice']): ?><span class="badge bad">Short notice</span><?php endif; ?>
        <span class="muted small">asked <?= e(fdate(substr($r['created_at'], 0, 10), 'j M')) ?> · <?= $days ?> day<?= $days === 1 ? '' : 's' ?> away</span>
      </div>
      <div class="small"><?= e($r['reason']) ?></div>
      <div class="small <?= $r['shifts'] ? '' : 'muted' ?>">
        <?php if (!$r['shifts']): ?>Not on the rota or any camp in those dates.<?php else: ?>
          On for <?= count($r['shifts']) ?> session<?= count($r['shifts']) === 1 ? '' : 's' ?>:
          <?= e(implode(' · ', array_map(fn($s) => fdate($s['shift_date'], 'D j M') . ' ' . time_label($s['start_time']) . ' ' . (class_name_parts((string) ($s['class_name'] ?? ''))['code'] ?? mb_substr((string) ($s['class_name'] ?? ''), 0, 24)), array_slice($r['shifts'], 0, 8)))) ?><?= count($r['shifts']) > 8 ? ' …' : '' ?>
        <?php endif; ?>
      </div>
      <?php if (Auth::isAdmin()): ?>
      <div class="lr-actions">
        <form method="post" action="/staff/leave/requests/<?= (int) $r['id'] ?>/approve"><?= csrf_field() ?>
          <?php if ($r['shifts']): ?><label class="small"><input type="checkbox" name="mark_absent" value="1" checked> Mark their rota sessions absent</label><?php endif; ?>
          <input type="text" name="decision_note" maxlength="255" placeholder="Note to coach (optional)">
          <button class="small">Approve</button>
        </form>
        <details class="confirm"><summary>Decline</summary>
          <form method="post" action="/staff/leave/requests/<?= (int) $r['id'] ?>/decline"><?= csrf_field() ?>
            <input type="text" name="decision_note" maxlength="255" placeholder="Reason for the coach (optional)">
            <button class="danger small">Decline</button>
          </form>
        </details>
      </div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?php if ($lrRecent): ?>
    <details class="gap-top"><summary class="small">Answered in the last 30 days (<?= count($lrRecent) ?>)</summary>
      <table class="list">
      <?php foreach ($lrRecent as $r): [$lbl, $cls] = $lrStatus[$r['status']] ?? [$r['status'], '']; ?>
        <tr><td><?= e($r['staff_name']) ?></td><td class="nowrap"><?= e(holiday_dates_label($r)) ?></td>
          <td><span class="badge <?= $cls ?>"><?= e($lbl) ?></span><?= $r['short_notice'] ? ' <span class="muted small">short notice</span>' : '' ?></td>
          <td class="small muted"><?= e($r['decided_by_name'] ?? '') ?><?= $r['decision_note'] ? ' · ' . e($r['decision_note']) : '' ?></td></tr>
      <?php endforeach; ?>
      </table>
    </details>
  <?php endif; ?>
</section>
