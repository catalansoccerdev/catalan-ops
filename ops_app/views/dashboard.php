<div class="card-head"><h1>Dashboard</h1><div class="inline-form"><a class="btn small" href="/dashboard/customise">My dashboard settings</a></div></div>
<?php require APP_ROOT . '/views/mydash/_daynav.php'; ?>
<?php require APP_ROOT . '/views/mydash/_nodd.php'; ?>
<div class="stats">
  <a class="stat" href="/classes?status=live"><b><?= number_format($stats['class_places']) ?></b><span>Active members (class places filled)<br><?= number_format($stats['children_in_classes']) ?> children · <?= number_format($stats['active_families']) ?> active member families</span></a>
  <a class="stat" href="/classes?status=live"><b><?= number_format($stats['live_classes']) ?></b><span>Live classes</span></a>
<?php $wkSales = Db::one("SELECT COALESCE(SUM(outcome = 'converted'), 0) AS m, COALESCE(SUM(outcome = 'trial'), 0) AS t FROM sales WHERE sale_date >= ?", [sales_monday(date('Y-m-d'))]); ?>
<a class="stat" href="/sales"><b><?= (int) $wkSales['m'] ?></b><span>New members sold this week<br><?= (int) $wkSales['t'] ?> trials booked</span></a>
  <a class="stat <?= $stats['dd_failed']['n'] ? 'bad' : 'quiet' ?>" href="/reports/failed-dd"><b><?= (int) $stats['dd_failed']['n'] ?></b><span>Failed Direct Debits to chase<?= $stats['dd_failed']['n'] ? ' · ' . money($stats['dd_failed']['owed']) : '' ?></span></a>
  <a class="stat" href="/tasks"><b><?= number_format($stats['open_tasks']) ?></b><span>Open tasks</span></a>
<?php $cpw = function_exists('coach_pending') ? coach_pending() : ['o2o' => 0, 'leave' => 0, 'cover' => 0]; if (array_sum($cpw) > 0): ?>
  <a class="stat bad" href="<?= e(coach_pending_link($cpw)) ?>"><b><?= array_sum($cpw) ?></b><span>Coach requests waiting<br><?= e(coach_pending_words($cpw)) ?></span></a>
<?php endif; ?>
  <a class="stat" href="/reports/unpaid?group=chase"><b><?= money($stats['unpaid']['chase']['owed']) ?></b><span>Needs chasing · <?= number_format($stats['unpaid']['chase']['n']) ?> invoices<?php if (Auth::canSeeFinance()): ?><br><?= money($stats['unpaid']['instalment']['owed']) ?> awaiting DD instalments<?php endif; ?></span></a>
</div>

<div class="grid2">
  <section class="card">
    <h2>Task boards</h2>
    <?php if (!$boards): ?><p class="muted">No open tasks.</p><?php endif; ?>
    <table class="list">
      <?php foreach ($boards as $b): ?>
        <tr>
          <td><a href="/tasks?board=<?= e(urlencode($b['board'])) ?>"><?= e($b['board']) ?></a></td>
          <td class="num"><?= (int) $b['open_count'] ?> open</td>
          <td class="num"><?= (int) $b['overdue'] ? '<span class="badge bad">' . (int) $b['overdue'] . ' overdue</span>' : '' ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
  </section>

  <section class="card">
    <h2>Today's classes</h2>
    <?php if (!$todaysClasses): ?><p class="muted">No live classes found for today.</p><?php endif; ?>
    <table class="list">
      <?php foreach ($todaysClasses as $c): ?>
        <tr>
          <td><a href="/classes/<?= (int) $c['id'] ?>"><?= e($c['name']) ?></a></td>
          <td class="num"><?= (int) $c['enrolled'] ?> enrolled</td>
          <td class="num"><?= $c['taken'] ? '<span class="badge good">Register taken</span>' : '<a class="btn small" href="/classes/' . (int) $c['id'] . '/register">Take register</a>' ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
<?php if (!empty($missingRegs)): ?>
<p class="gap-top"><b><?= count($missingRegs) ?> register<?= count($missingRegs) === 1 ? '' : 's' ?> not submitted</b> in the last <?= CREG_MISSING_DAYS ?> days. <a href="/registers/missing">Chase them</a></p>
<?php endif; ?>
  </section>
</div>

<div class="grid2">
<section class="card">
  <h2>Birthdays in the next <?= BIRTHDAY_DAYS ?> days</h2>
  <?php if (!$birthdays): ?><p class="muted">None coming up.</p><?php endif; ?>
  <table class="list">
  <?php foreach (array_slice($birthdays, 0, 15) as $b): ?>
    <tr>
      <td><a href="/children/<?= (int) $b['id'] ?>"><?= e(trim($b['first_name'] . ' ' . $b['last_name'])) ?></a> <span class="muted small">turns <?= (int) $b['turning'] ?></span>
        <div class="small muted"><?= e($b['class_name']) ?></div></td>
      <td class="num"><?= $b['in_days'] === 0 ? '<span class="badge good">Today</span>' : ($b['in_days'] === 1 ? 'Tomorrow' : fdate($b['next'], 'D j M')) ?></td>
    </tr>
  <?php endforeach; ?>
  </table>
  <?php if (count($birthdays) > 15): ?><p class="small muted">and <?= count($birthdays) - 15 ?> more.</p><?php endif; ?>
</section>
<section class="card">
  <div class="card-head"><h2>Kit to collect</h2><a class="small" href="/kit">All kit orders</a></div>
  <?php if (!$kitReady): ?><p class="muted">Nothing waiting to be collected.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($kitReady as $k): ?>
    <tr>
      <td><a href="/families/<?= (int) $k['family_id'] ?>#kit"><?= e($k['family']) ?></a><?= $k['first_name'] ? ' <span class="muted small">for ' . e($k['first_name']) . '</span>' : '' ?>
        <div class="small"><?= e($k['product']) ?><?= $k['size'] !== '' ? ' · ' . e($k['size']) : '' ?><?= (int) $k['quantity'] > 1 ? ' × ' . (int) $k['quantity'] : '' ?><?= $k['paid'] ? '' : ' · <span class="bad-text">not paid</span>' ?></div></td>
      <td class="num small muted">ready <?= fdate($k['ready_at'], 'j M') ?></td>
    </tr>
  <?php endforeach; ?>
  </table>
</section>
</div>

<section class="card">
  <h2>Missed their last <?= ABSENCE_RUN ?>+ sessions in a row</h2>
  <?php if (!$absences): ?><p class="muted">Nobody has missed <?= ABSENCE_RUN ?> sessions in a row.</p><?php endif; ?>
  <div class="table-wrap">
  <table class="list">
  <?php foreach (array_slice($absences, 0, 25) as $a): ?>
    <tr>
      <td><a href="/children/<?= (int) $a['child_id'] ?>"><?= e(trim($a['first_name'] . ' ' . $a['last_name'])) ?></a></td>
      <td class="small"><a href="/classes/<?= (int) $a['programme_id'] ?>"><?= e($a['class_name']) ?></a></td>
      <td class="nowrap"><span class="badge <?= $a['missed'] >= 3 ? 'bad' : 'warn' ?>">Missed <?= (int) $a['missed'] ?></span></td>
      <td class="small muted nowrap"><?= $a['last_here'] ? 'Last came ' . fdate($a['last_here'], 'j M') : 'Not been yet' ?></td>
      <td class="small"><?php if ($a['family_id']): ?><a href="/families/<?= (int) $a['family_id'] ?>"><?= e($a['family']) ?></a><?= $a['phone'] ? ' · <a href="tel:' . e($a['phone']) . '">' . e($a['phone']) . '</a>' : '' ?><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </table>
  </div>
  <?php if (count($absences) > 25): ?><p class="small muted">and <?= count($absences) - 25 ?> more — see <a href="/reports/attendance">Reports › Attendance alerts</a>.</p><?php endif; ?>
</section>

<section class="card">
  <h2>My tasks</h2>
  <?php if (!$myTasks): ?><p class="muted">Nothing assigned to you.</p><?php endif; ?>
  <?php $back = '/'; foreach ($myTasks as $t) require APP_ROOT . '/views/tasks/_row.php'; ?>
</section>
