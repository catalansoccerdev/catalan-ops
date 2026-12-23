<?php
/* 1-1s tab on the family page (6 Nov 2026). */
$o2oRows = function_exists('o2o_family_sessions') ? o2o_family_sessions((int) $family['id']) : [];
$o2oToday = date('Y-m-d');
?>
<section class="card" id="one2one">
  <div class="card-head"><h2>1-1 sessions</h2><div class="row"><a class="btn small" href="/one2one">1-1 schedule</a><a class="btn small primary" href="/families/<?= (int) $family['id'] ?>/one2one/new">+ Book a 1-1</a></div></div>
  <?php if (!$o2oRows): ?>
    <p class="muted">No 1-1s booked yet.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Date</th><th>Time</th><th>Child</th><th>Coach</th><th class="num">Cost</th><?php if (Auth::canSeeStaffPay()): ?><th class="num">Coach pay</th><?php endif; ?><th>Invoice</th><th></th></tr></thead>
    <?php foreach ($o2oRows as $r): $past = $r['session_date'] < $o2oToday; $cx = $r['status'] !== 'booked'; ?>
      <tr class="<?= $cx ? 'o2o-row-cancelled' : ($past ? 'o2o-row-past' : '') ?>">
        <td class="nowrap"><?= e(fdate($r['session_date'], 'D j M Y')) ?></td>
        <td class="nowrap"><?= e(o2o_hours($r['start_time'], $r['end_time'])) ?></td>
        <td><?= e(trim((string) $r['child_name']) ?: '—') ?><?= $r['note'] ? '<br><span class="muted small">' . e($r['note']) . '</span>' : '' ?></td>
        <td><?= e($r['staff_name']) ?></td>
        <td class="num"><?= money($r['price']) ?></td>
        <?php if (Auth::canSeeStaffPay()): ?><td class="num"><?= money($r['coach_pay']) ?></td><?php endif; ?>
        <td><?php if ($cx): ?><?= status_badge("cancelled") ?><?php elseif ($r['invoice_id']): ?><a href="/invoices/<?= (int) $r['invoice_id'] ?>"><?= status_badge($r['invoice_status']) ?></a><?php else: ?><span class="muted">—</span><?php endif; ?></td>
        <td class="nowrap"><?php if (!$cx): ?><a class="btn small" href="/one2one/<?= (int) $r['id'] ?>/edit">Change</a>
          <form method="post" action="/one2one/<?= (int) $r['id'] ?>/cancel" class="inline-form" data-confirm="Cancel the 1-1 on <?= e(fdate($r['session_date'], 'D j M')) ?>? Its unpaid invoice is voided and the coach's pay is taken off."><?= csrf_field() ?>
            <input type="hidden" name="back" value="/families/<?= (int) $family['id'] ?>#one2one"><button class="small">Cancel</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
  </table></div>
  <?php endif; ?>
</section>
