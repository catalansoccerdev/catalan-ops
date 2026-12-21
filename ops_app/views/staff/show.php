<?php $fin = Auth::canSeeStaffPay(); $totSessions = array_sum(array_column($weeks, 'sessions')); $totCost = array_sum(array_column($weeks, 'cost')) + array_sum(array_map(fn($x) => (float) $x['amount'], $extras ?? [])); ?>
<p class="crumbs"><a href="/staff">Staff</a></p>
<div class="card-head">
  <h1><?= e($staff['name']) ?> <span class="pill pay-<?= e($staff['pay_type']) ?>"><?= e(PAY_TYPES[$staff['pay_type']]) ?></span>
    <?php if (!$staff['active']): ?><span class="badge neutral">left</span><?php endif; ?></h1>
  <?php if (Auth::isAdmin()): ?><a class="btn" href="/staff/<?= (int) $staff['id'] ?>/edit">Edit</a><?php endif; ?>
</div>

<?php if (Auth::isAdmin() && function_exists('rotaplus_tables')): rotaplus_tables(); $hasPin = (bool) Db::value('SELECT coach_pin_hash IS NOT NULL FROM staff WHERE id = ?', [(int) $staff['id']]); ?>
<section class="card">
  <h2>Coach area: My shifts</h2>
  <p class="small muted"><?= $hasPin ? e($staff['name']) . ' has a personal PIN and can see their own shifts and pay under My shifts in the coach area.' : 'Give ' . e($staff['name']) . ' a personal PIN so they can see their own shifts and pay in the coach area (only theirs).' ?></p>
  <form method="post" action="/staff/<?= (int) $staff['id'] ?>/coach-pin" class="inline-form"><?= csrf_field() ?><input name="pin" inputmode="numeric" maxlength="8" size="10" autocomplete="off" placeholder="PIN, e.g. DDMM" aria-label="PIN (leave blank for a random one)"> <button class="primary"><?= $hasPin ? 'Give a new PIN' : 'Create personal PIN' ?></button></form>
  <?php if ($hasPin): ?><form method="post" action="/staff/<?= (int) $staff['id'] ?>/coach-pin" class="inline-form"><?= csrf_field() ?><input type="hidden" name="clear" value="1"><button>Remove PIN</button></form><?php endif; ?>
  <?php $ckEx = !empty($staff['checkin_exempt']); ?>
  <form method="post" action="/staff/<?= (int) $staff['id'] ?>/checkin-exempt" class="inline-form"><?= csrf_field() ?><input type="hidden" name="exempt" value="<?= $ckEx ? '0' : '1' ?>">
    <span class="small"><?= $ckEx ? 'Doesn\'t need to check in for shifts.' : 'Checks in for their shifts on My shifts.' ?></span> <button class="small"><?= $ckEx ? 'Ask them to check in' : 'No check-in needed' ?></button></form>
</section>
<?php endif; ?>

<?php if (function_exists('onb_progress')): $onbP = onb_progress((int) $staff['id']); $onbR = (int) onb_person((int) $staff['id'])['required']; ?>
<section class="card"><h2>Onboarding forms</h2><p><?= $onbR ? ($onbP['complete'] ? '<span class="badge good">Done</span> All 4 steps completed.' : '<span class="badge warn">' . (int) $onbP['done'] . ' of 4 done</span>') : '<span class="badge">Not needed</span>' ?> <a href="/onboarding/<?= (int) $staff['id'] ?>">Open onboarding &rarr;</a></p></section>
<?php endif; ?>
<div class="grid2">
  <section class="card">
    <h2>Details</h2>
    <dl class="facts">
      <?php if ($fin): ?>
        <dt>Pay</dt><dd>
          <?php if ($staff['pay_type'] === 'freelance'): ?>
            Lead <?= $staff['lead_rate'] === null ? '<span class="badge bad">not set</span>' : money($staff['lead_rate']) ?> ·
            Assistant <?= $staff['assistant_rate'] === null ? '<span class="badge bad">not set</span>' : money($staff['assistant_rate']) ?> per session
          <?php else: ?><?= e(PAY_TYPES[$staff['pay_type']]) ?> — not in the wage bill<?php endif; ?>
          <br>Camp day <?= ($staff['camp_rate'] ?? null) === null ? '<span class="muted">not set</span>' : money($staff['camp_rate']) ?>
          <?php if ($staff['rate_note']): ?><br><span class="muted"><?= e($staff['rate_note']) ?></span><?php endif; ?>
        </dd>
      <?php endif; ?>
      <?php if ($staff['aliases']): ?><dt>On the sheet as</dt><dd><?= e($staff['aliases']) ?></dd><?php endif; ?>
      <?php if ($staff['available_days']): ?><dt>Available</dt><dd><?= e(str_replace(',', ', ', $staff['available_days'])) ?></dd><?php endif; ?>
      <?php if ($staff['email']): ?><dt>Email</dt><dd><a href="mailto:<?= e($staff['email']) ?>"><?= e($staff['email']) ?></a></dd><?php endif; ?>
      <?php if ($staff['phone']): ?><dt>Phone</dt><dd><a href="tel:<?= e($staff['phone']) ?>"><?= e($staff['phone']) ?></a></dd><?php endif; ?>
      <?php if ($staff['qualification']): ?><dt>Qualification</dt><dd><?= e($staff['qualification']) ?></dd><?php endif; ?>
      <?php if ($staff['dbs']): ?><dt>DBS</dt><dd><?= e($staff['dbs']) ?></dd><?php endif; ?>
      <?php if ($staff['first_aid']): ?><dt>First aid</dt><dd><?= e($staff['first_aid']) ?></dd><?php endif; ?>
      <?php if ($staff['notes']): ?><dt>Notes</dt><dd><?= nl2br(e($staff['notes'])) ?></dd><?php endif; ?>
    </dl>
  </section>
  <section class="card">
    <h2><?= e($termLabel) ?></h2>
    <div class="stats">
      <div class="stat"><b><?= (int) $totSessions ?></b><span>sessions</span></div>
      <?php if ($fin): ?><div class="stat"><b><?= money($totCost) ?></b><span>pay</span></div><?php endif; ?>
    </div>
    <?php if ($weeks): ?>
    <table class="list">
      <thead><tr><th>Week</th><th class="num">Sessions</th><th class="num">Absent</th><?php if ($fin): ?><th class="num">Pay</th><?php endif; ?></tr></thead>
      <tbody><?php foreach ($weeks as $wk => $w): ?>
        <tr><td><a href="/rota?w=<?= e($wk) ?>">w/c <?= e(fdate($wk, 'j M')) ?></a></td><td class="num"><?= (int) $w['sessions'] ?></td>
          <td class="num"><?= $w['absent'] ?: '' ?></td>
          <?php if ($fin): ?><td class="num"><?= money($w['cost']) ?><?= $w['missing'] ? ' <span class="badge bad" title="Sessions with no rate set">+' . (int) $w['missing'] . ' unpriced</span>' : '' ?></td><?php endif; ?></tr>
      <?php endforeach; ?></tbody>
    </table>
    <?php else: ?><p class="muted">Not on the rota this term.</p><?php endif; ?>
  </section>
</div>

<?php $exTotal = array_sum(array_map(fn($x) => (float) $x['amount'], $extras ?? [])); ?>
<section class="card" id="extras">
  <h2>Extra payments <span class="muted small">1-1s, admin days, bonuses · <?= e($termLabel) ?></span></h2>
  <?php if (!empty($extras)): ?>
  <table class="list">
    <thead><tr><th>Date</th><th>What</th><?php if ($fin): ?><th class="num">Amount</th><?php endif; ?><th></th></tr></thead>
    <tbody><?php foreach ($extras as $x): ?>
      <tr><td><?= e(fdate($x['paid_for'], 'D j M')) ?></td><td><b><?= e(STAFF_EXTRA_KINDS[$x['kind']] ?? 'Other') ?></b><?= $x['description'] ? ' · ' . e($x['description']) : '' ?></td>
        <?php if ($fin): ?><td class="num"><?= e(money((float) $x['amount'])) ?></td><?php endif; ?>
        <td class="num"><?php if (Auth::isAdmin()): ?><form method="post" action="/staff/<?= (int) $staff['id'] ?>/extras/<?= (int) $x['id'] ?>/remove" data-confirm="Remove this payment?"><?= csrf_field() ?><button class="link small">Remove</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody>
    <?php if ($fin): ?><tfoot><tr><th colspan="2">Total</th><th class="num"><?= e(money($exTotal)) ?></th><th></th></tr></tfoot><?php endif; ?>
  </table>
  <?php else: ?><p class="muted small">None in this period.</p><?php endif; ?>
  <?php if (Auth::isAdmin() && defined('STAFF_EXTRA_KINDS')): ?>
  <form method="post" action="/staff/<?= (int) $staff['id'] ?>/extras" class="row extra-form"><?= csrf_field() ?>
    <label>Date<input type="date" name="paid_for" value="<?= e(date('Y-m-d')) ?>" required></label>
    <label>Type<select name="kind"><?php foreach (STAFF_EXTRA_KINDS as $k => $lbl): ?><option value="<?= e($k) ?>"><?= e($lbl) ?></option><?php endforeach; ?></select></label>
    <label>Amount<input name="amount" inputmode="decimal" size="7" placeholder="£" required></label>
    <label class="grow">Note<input name="description" maxlength="255" placeholder="e.g. 1-1 with Jack, 45 mins"></label>
    <button class="primary">Add payment</button>
  </form>
  <p class="small muted">Added to <?= e($staff['name']) ?>'s pay for that month: it shows in the coach invoice check and in their My shifts total.</p>
  <?php endif; ?>
</section>

<?php if ($shifts): ?>
<?php
  $selMonth = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['m'] ?? '')) ? (string) $_GET['m'] : '';
  $monthCounts = Db::all("SELECT DATE_FORMAT(shift_date, '%Y-%m') AS m, SUM(status = 'planned') AS n, SUM(status = 'planned' AND role = 'lead') AS leads
      FROM rota_shifts WHERE staff_id = ? AND shift_date >= ? AND shift_date <= ? GROUP BY m ORDER BY m DESC",
      [(int) $staff['id'], date('Y-m-01', strtotime('-11 months')), date('Y-m-t', strtotime('+2 months'))]);
?>
<section class="card month-filter">
  <h2>Sessions by month</h2>
  <div class="month-chips">
    <a href="/staff/<?= (int) $staff['id'] ?>" class="chip<?= $selMonth === '' && empty($_GET['from']) ? ' on' : '' ?>">This term</a>
    <?php foreach ($monthCounts as $mc): ?><a href="/staff/<?= (int) $staff['id'] ?>?m=<?= e($mc['m']) ?>#sessions" class="chip<?= $selMonth === $mc['m'] ? ' on' : '' ?>"><?= e(date('M Y', strtotime($mc['m'] . '-01'))) ?> <b><?= (int) $mc['n'] ?></b><span class="muted"> (<?= (int) $mc['leads'] ?> lead)</span></a><?php endforeach; ?>
    <?php if (!$monthCounts): ?><span class="muted small">No sessions in the last 12 months.</span><?php endif; ?>
  </div>
</section>
<details class="card sessions-fold" id="sessions"<?= $selMonth !== '' ? ' open' : '' ?>>
  <summary><h2>Sessions <span class="muted small"><?= count($shifts) ?> this period · click to show</span></h2></summary>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Date</th><th>Time</th><th>Pitch</th><th>Class</th><th>Role</th><?php if ($fin): ?><th class="num">Pay</th><?php endif; ?></tr></thead>
    <tbody><?php foreach ($shifts as $r): ?>
      <tr class="<?= $r['status'] === 'absent' ? 'struck' : '' ?>">
        <td><?= e(fdate($r['shift_date'], 'D j M')) ?></td><td><?= e(time_label($r['start_time'])) ?></td><td><?= e($r['pitch']) ?></td>
        <td><?= $r['programme_id'] ? '<a href="/classes/' . (int) $r['programme_id'] . '">' . e($r['class_name']) . '</a>' : '' ?></td>
        <td><?= $r['role'] === 'lead' ? 'Lead' : 'Assistant' ?><?= $r['status'] === 'absent' ? ' <span class="badge bad">absent</span>' : '' ?></td>
        <?php if ($fin): ?><td class="num"><?= $r['status'] === 'absent' ? '' : ($r['rate'] === null ? '<span class="badge bad">no rate</span>' : money($r['rate'])) ?></td><?php endif; ?>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
</details>
<?php endif; ?>

<?php $myLeave = Db::all('SELECT * FROM staff_leave WHERE staff_id = ? AND ends_on >= ? ORDER BY starts_on', [(int) $staff['id'], date('Y-m-d', strtotime('-90 days'))]); ?>
<section class="card" id="leave">
  <h2>Holidays &amp; sickness</h2>
  <?php if (!$myLeave): ?><p class="muted">Nothing booked.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($myLeave as $r): ?>
    <tr class="<?= $r['ends_on'] < date('Y-m-d') ? 'faded' : '' ?>">
      <td class="nowrap"><span class="badge <?= $r['kind'] === 'sickness' ? 'bad' : '' ?>"><?= e(LEAVE_KINDS[$r['kind']]) ?></span></td>
      <td><?= $r['starts_on'] === $r['ends_on'] ? e(fdate($r['starts_on'], 'D j M Y')) : e(fdate($r['starts_on'], 'j M')) . ' – ' . e(fdate($r['ends_on'], 'j M Y')) ?><?= $r['note'] ? ' <span class="muted small">' . e($r['note']) . '</span>' : '' ?></td>
      <td class="num"><?php if (Auth::isAdmin()): ?><details class="confirm"><summary>Remove</summary>
        <form method="post" action="/staff/leave/<?= (int) $r['id'] ?>/delete"><?= csrf_field() ?><input type="hidden" name="back" value="/staff/<?= (int) $staff['id'] ?>"><button class="danger small">Remove</button></form></details><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </table>
  <?php if (Auth::isAdmin()): ?>
  <details class="gap-top"><summary class="small">+ Book <?= e($staff['name']) ?> off</summary>
    <?php $leaveBack = '/staff/' . (int) $staff['id']; $fixedStaff = $staff; $staffList = []; require APP_ROOT . '/views/staff/_leave_form.php'; ?>
  </details>
  <?php endif; ?>
</section>

<?php if (Auth::isAdmin() && function_exists('staff_left')): $sid = (int) $staff['id']; ?>
<section class="card" id="remove">
  <h2>Remove from staff</h2>
  <?php if ($staff['active']): $fut = staff_future_shifts($sid); ?>
    <p class="small muted">When someone leaves: they come off the rota, the drag list and the coach area, and rota builds stop adding them. Their past sessions and pay stay, so wages and invoices still add up.<?= $fut ? ' They have <b>' . $fut . ' future session' . ($fut === 1 ? '' : 's') . '</b> on the rota, which will come off.' : '' ?></p>
    <form method="post" action="/staff/<?= $sid ?>/left" class="inline-form" data-confirm="Mark <?= e($staff['name']) ?> as left<?= $fut ? ' and take ' . $fut . ' future session' . ($fut === 1 ? '' : 's') . ' off the rota' : '' ?>."><?= csrf_field() ?><input type="hidden" name="act" value="left"><button class="danger">They've left</button></form>
  <?php else: ?>
    <p class="small muted"><?= e($staff['name']) ?> is marked as left.</p>
    <form method="post" action="/staff/<?= $sid ?>/left" class="inline-form"><?= csrf_field() ?><input type="hidden" name="act" value="back"><button>Back on the team</button></form>
  <?php endif; ?>
  <?php $hist = staff_history($sid); if (!$hist): ?>
    <details class="gap-top"><summary class="small">Delete permanently (added by mistake or a duplicate)</summary>
      <form method="post" action="/staff/<?= $sid ?>/left" class="inline-form"><?= csrf_field() ?><input type="hidden" name="act" value="delete">
        <label class="small">Type DELETE <input name="confirm" autocomplete="off" size="8"></label> <button class="danger small">Delete <?= e($staff['name']) ?></button></form>
    </details>
  <?php else: ?>
    <p class="small muted">Can't be deleted permanently because they have history (sessions, holidays or invoices). Marking them as left hides them everywhere.</p>
  <?php endif; ?>
</section>
<?php endif; ?>
