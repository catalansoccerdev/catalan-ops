<p class="crumbs"><a href="/rota">Staffing</a> · <a href="/staffing/coach-activity?from=<?= e($from) ?>&amp;to=<?= e($to) ?>">Coach activity</a></p>
<h1><?= e($staff['name']) ?>: coach activity</h1>
<form method="get" class="filters"><input type="hidden" name="staff" value="<?= (int) $staff['id'] ?>"><label>From <input type="date" name="from" value="<?= e($from) ?>"></label><label>to <input type="date" name="to" value="<?= e($to) ?>"></label><button>Update</button></form>
<section class="card">
  <h2>Registers for classes they lead</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Date</th><th>Class</th><th>Register</th></tr></thead>
    <tbody>
    <?php foreach ($registers as $g): $future = $g['shift_date'] >= date('Y-m-d'); ?>
      <tr><td class="nowrap"><?= e(fdate($g['shift_date'], 'D j M')) ?> <?= e(time_label($g['start_time'])) ?></td><td class="small"><a href="/classes/<?= (int) $g['pid'] ?>"><?= e($g['name']) ?></a></td>
        <td class="small"><?php if ($g['submitted_at'] || $g['source']): $late = $g['source'] === 'coach' && $g['submitted_at'] && substr((string) $g['submitted_at'], 0, 10) > $g['shift_date']; ?>
          <?= $g['no_session'] ? 'Marked didn\'t run' : 'Done' ?><?= $g['source'] === 'ops' ? ' (by the office)' : ($g['coach_name'] ? ' by ' . e($g['coach_name']) : '') ?><?= $g['submitted_at'] ? ' · ' . e(date('D j M H:i', strtotime($g['submitted_at']))) : '' ?><?= $late ? ' <span class="badge warn">Late</span>' : '' ?>
        <?php elseif ($future): ?><span class="muted">Not due yet</span><?php else: ?><span class="badge bad">Missing</span><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$registers): ?><tr><td colspan="3" class="muted">No lead sessions on the rota in this period.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
<section class="card">
  <h2>Everything they did</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>When</th><th>What</th><th>Details</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td class="nowrap small"><?= e(date('D j M H:i', strtotime($r['at']))) ?></td><td><?= $r['method'] === 'POST' ? '<b>' . e($r['what']) . '</b>' : e($r['what']) ?></td><td class="small"><?= e((string) $r['detail']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="3" class="muted">Nothing recorded in this period. Activity is recorded from 3 Nov 2026.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
