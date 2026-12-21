<div class="card-head">
  <h1>Classes</h1>
  <div class="row"><?php $ctDays = array_column(Db::all("SELECT DISTINCT day_of_week FROM programmes WHERE status = 'live' AND archived = 0 AND type = 'class' AND day_of_week IS NOT NULL AND day_of_week <> '' ORDER BY FIELD(day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday')"), 'day_of_week'); ?>
    <?php if ($ctDays): ?><form method="get" action="/classes/text-day" class="inline-form ct-day"><label class="small">Text everyone on <select name="day" required><option value="">a day…</option><?php foreach ($ctDays as $d): ?><option value="<?= e($d) ?>"><?= e($d) ?></option><?php endforeach; ?></select></label><input type="hidden" name="status" value="live"> <button class="btn">Text…</button></form><?php endif; ?>
    <a class="btn" href="/classes/siblings">Find classes for siblings</a><a class="btn" href="/classes/genders">Boys and girls</a><?php if (Auth::isAdmin()): ?><a class="btn" href="/classes/rollover">Roll over to next term</a>
    <a class="btn" href="/reports/class-check">Check against 6B</a><a class="btn primary" href="/classes/new">+ New class</a><?php endif; ?></div>
</div>
<?php $keep = array_filter(['status' => $status, 'type' => $type, 'q' => $q, 'archived' => $showArchived ? 1 : null, 'girls' => !empty($girlsOnly) ? 1 : null]); ?>
<?php $yr = $yr ?? ''; $yrs = $yrs ?? []; $by = (($_GET['by'] ?? '') === 'years' || $yrs) ? 'years' : 'group'; ?>
<nav class="tabs age-mode">
  <a href="<?= e(url('/classes', $keep)) ?>" class="<?= $by === 'group' ? 'active' : '' ?>">By group (Niños, Super…)</a>
  <a href="<?= e(url('/classes', $keep + ['by' => 'years'])) ?>" class="<?= $by === 'years' ? 'active' : '' ?>">By age (4–5, 5–6…)</a>
</nav>
<?php if ($by === 'group'): ?>
<nav class="audiences">
  <a href="<?= e(url('/classes', $keep)) ?>" class="<?= $age === '' ? 'active' : '' ?>">All ages</a>
  <?php foreach (AGE_GROUPS as $k => $g): ?>
    <a href="<?= e(url('/classes', $keep + ['age' => $k])) ?>" class="<?= $age === $k ? 'active' : '' ?> age-<?= $k ?>"><?= e($g['label']) ?> · <?= e($g['ages']) ?> <span><?= (int) $ageCounts[$k] ?></span></a>
  <?php endforeach; ?>
</nav>
<?php elseif (!empty($yrCounts)): ?>
<nav class="audiences age-years" title="By the average age of the children in each class">
  <a href="<?= e(url('/classes', $keep + ['by' => 'years'])) ?>" class="<?= !$yrs ? 'active' : '' ?>">All ages</a>
  <?php foreach ($yrCounts as $y => $n): ?>
    <?php $on = in_array($y, $yrs, true); $next = $on ? array_values(array_diff($yrs, [$y])) : array_merge($yrs, [$y]); sort($next); ?>
    <a href="<?= e(url('/classes', $keep + ($next ? ['yr' => implode(',', $next)] : ['by' => 'years']))) ?>" class="<?= $on ? 'active' : '' ?>" title="<?= $on ? 'Click to remove' : 'Click to add (you can pick more than one)' ?>"><?= $on ? '✓ ' : '' ?><?= $y === 14 ? '14+' : $y . '–' . ($y + 1) ?> <span><?= (int) $n ?></span></a>
  <?php endforeach; ?>
</nav>
<p class="small muted">By the average age of the children in each class. Click more than one to combine them, e.g. 4–5 and 5–6.</p>
<?php endif; ?>
<form method="get" class="filters">
  <?php if ($age !== ''): ?><input type="hidden" name="age" value="<?= e($age) ?>"><?php endif; ?>
  <?php if (!empty($yr)): ?><input type="hidden" name="yr" value="<?= e((string) $yr) ?>"><?php endif; ?>
  <?php if ($by === 'years' && empty($yr)): ?><input type="hidden" name="by" value="years"><?php endif; ?>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search class name">
  <select name="status">
    <?php foreach (['live' => 'Live', 'pending' => 'Pending', 'complete' => 'Complete', 'all' => 'All'] as $k => $v): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
  </select>
  <select name="type"><option value="">All types</option>
    <?php foreach (['class' => 'Classes', 'camp' => 'Camps', 'team' => 'Teams', 'other' => 'Other'] as $k => $v): ?><option value="<?= $k ?>" <?= $type === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
  </select>
  <label class="inline"><input type="checkbox" name="archived" value="1" <?= $showArchived ? 'checked' : '' ?>> Archived</label>
  <label class="inline"><input type="checkbox" name="girls" value="1" <?= !empty($girlsOnly) ? 'checked' : '' ?>> Has girls</label>
  <button>Filter</button>
</form>

<?php if (Auth::isAdmin() && $status === 'complete' && !$showArchived && $completeCount): ?>
<details class="card add">
  <summary>Archive old completed classes (<?= number_format($completeCount) ?> completed)</summary>
  <form method="post" action="/classes/archive" class="row" data-confirm="Archive every completed class that ended before this date? They're hidden from lists but nothing is deleted.">
    <?= csrf_field() ?>
    <label>Ended before <input type="date" name="before" required value="<?= e(date('Y-m-d', strtotime('-1 year'))) ?>"></label>
    <button class="primary">Archive them</button>
    <span class="muted">Hides them from lists. Invoices, registers and history are kept, and you can restore any class.</span>
  </form>
</details>
<?php endif; ?>

<div class="table-wrap">
<table class="list">
  <thead><tr><th>Class</th><th>Type</th><th>Day</th><th>Dates</th><th class="num" title="Average age of the children enrolled">Avg age</th><th class="num">Enrolled</th><th class="num">Girls</th><th>Status</th></tr></thead>
  <tbody>
  <?php $shownFull = false; foreach ($rows as $r): $full = $r['capacity'] ? round(100 * $r['enrolled'] / $r['capacity']) : null; ?>
<?php if ($status !== 'complete' && $full !== null && $full >= 100 && !$shownFull): $shownFull = true; ?><tr class="group-row"><td colspan="8"><b>Full classes</b></td></tr><?php endif; ?>
    <tr>
      <td><a href="/classes/<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a></td>
      <td><?= e(ucfirst($r['type'])) ?></td>
      <td><?= e($r['day_of_week']) ?></td>
      <td class="nowrap"><?= fdate($r['starts_on'], 'j M y') ?> – <?= fdate($r['ends_on'], 'j M y') ?></td>
      <td class="num"><?= $r['avg_age'] !== null ? e(number_format((float) $r['avg_age'], 1)) : '—' ?></td>
      <td class="num"><?= (int) $r['enrolled'] ?><?= $r['capacity'] ? ' / ' . (int) $r['capacity'] : '' ?><?= $full !== null && $full >= 100 ? ' <span class="badge bad">Full</span>' : ($r['capacity'] ? ' <span class="badge good">' . ((int) $r['capacity'] - (int) $r['enrolled']) . ' space' . ((int) $r['capacity'] - (int) $r['enrolled'] === 1 ? '' : 's') . '</span>' : '') ?><?= !empty($r['leaving']) ? '<br><span class="small muted">' . (int) $r['leaving'] . ' not renewing' . ($r['capacity'] ? ' · ' . max(0, (int) $r['capacity'] - (int) $r['enrolled'] + (int) $r['leaving']) . ' free next term' : '') . '</span>' : '' ?></td>
      <td class="num"><?= (int) ($r['girls'] ?? 0) ?: '<span class="muted">—</span>' ?></td>
      <td><?= status_badge($r['status']) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="8" class="muted">No classes match.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?= pager_links($total, $per, $page, '/classes', $keep + ($age !== '' ? ['age' => $age] : []) + (!empty($yr) ? ['yr' => $yr] : [])) ?>
