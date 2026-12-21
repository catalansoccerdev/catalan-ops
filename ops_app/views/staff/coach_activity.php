<p class="crumbs"><a href="/rota">Staffing</a></p>
<h1>Coach activity</h1>
<p class="muted small">What each coach has done in the coach area (they sign in with their own PIN). Registers are the classes they lead on the published rota; a register counts as late when the coach submitted it after the day of the session. Check-ins are counted from 3 Nov 2026.</p>
<form method="get" class="filters"><label>From <input type="date" name="from" value="<?= e($from) ?>"></label><label>to <input type="date" name="to" value="<?= e($to) ?>"></label><button>Update</button></form>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Coach</th><th>Last seen</th><th class="num">Days active</th><th class="num">Pages viewed</th><th class="num">Session plans</th><th class="num">Guides</th><th>Registers (lead)</th><th>Check-ins</th><th class="num">Cover offers</th></tr></thead>
  <tbody>
  <?php foreach ($coaches as $c): $a = $c['a']; $r = $c['reg']; $k = $c['chk']; $due = (int) $r['due']; $done = (int) $r['done']; $miss = $due - $done; ?>
    <tr><td><a href="/staffing/coach-activity?staff=<?= (int) $c['id'] ?>&amp;from=<?= e($from) ?>&amp;to=<?= e($to) ?>"><b><?= e($c['name']) ?></b></a><?= $c['has_pin'] ? '' : ' <span class="badge bad" title="Needs a personal PIN to use the coach area (set it on their staff page)">No PIN</span>' ?></td>
      <td class="nowrap small"><?= $a['last_seen'] ? e(date('D j M H:i', strtotime($a['last_seen']))) : ($c['last_ever'] ? '<span class="muted">' . e(fdate($c['last_ever'])) . '</span>' : '<span class="muted">Never</span>') ?></td>
      <td class="num"><?= (int) $a['days'] ?></td><td class="num"><?= (int) $a['views'] ?></td><td class="num"><?= (int) $a['plans'] ?></td><td class="num"><?= (int) $a['guides'] ?></td>
      <td class="small"><?php if ($due): ?><b><?= $done ?> of <?= $due ?></b><?= (int) $r['late'] ? ' · <span class="badge warn">' . (int) $r['late'] . ' late</span>' : '' ?><?= $miss > 0 ? ' · <span class="badge bad">' . $miss . ' missing</span>' : '' ?><?php else: ?><span class="muted">—</span><?php endif; ?></td>
      <td class="small"><?= !empty($c['checkin_exempt']) ? '<span class="muted">Not needed</span>' : ((int) $k['days'] ? (int) $k['checked'] . ' of ' . (int) $k['days'] . ' days' : '<span class="muted">—</span>') ?></td>
      <td class="num"><?= (int) $a['offers'] ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$coaches): ?><tr><td colspan="9" class="muted">No coaches.</td></tr><?php endif; ?>
  </tbody>
</table></div>
