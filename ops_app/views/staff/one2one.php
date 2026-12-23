<?php
/* 1-1 schedule (6 Nov 2026): each coach's weekly 1-1 slots, week by week. Booked / A = available / U = not available. */
$prev = date('Y-m-d', strtotime($from . ' -' . $weeks . ' weeks'));
$next = date('Y-m-d', strtotime($from . ' +' . $weeks . ' weeks'));
$qs = fn($week) => '/one2one?' . http_build_query(['week' => $week, 'weeks' => $weeks]);
$totalRev = array_sum(array_column($weekTotals, 'revenue'));
$totalFree = array_sum(array_column($weekTotals, 'free'));
$totalBooked = array_sum(array_column($weekTotals, 'booked'));
// 18 Nov 2026: show whether each 1-1 has been paid (green = paid, blue = booked but not paid yet)
$o2oPaid = fn (array $s): bool => (string) ($s['invoice_status'] ?? '') === 'paid'
    || (!in_array((string) ($s['invoice_status'] ?? ''), ['', 'void'], true) && (float) ($s['invoice_owed'] ?? 0) <= 0.004);
$o2oPayTag = function (array $s) use ($o2oPaid): string {
    if ($o2oPaid($s)) {
        return '<span class="o2o-pay is-paid">✓ Paid</span>';
    }
    $st = (string) ($s['invoice_status'] ?? '');
    if ($st === '' || $st === 'void') {
        return '<span class="o2o-pay is-owed">No invoice</span>';
    }
    $late = (string) $s['session_date'] < date('Y-m-d');
    return '<span class="o2o-pay is-owed">' . ($late ? 'Unpaid ' : 'To pay ') . money(max(0, (float) $s['invoice_owed'])) . '</span>';
};
$toPay = 0.0;
$toPayN = 0;
foreach ($coaches as $c0) { foreach ($c0['slots'] as $sl0) { foreach ($sl0['cells'] as $cl0) { foreach (($cl0['state'] === 'booked' ? $cl0['sessions'] : []) as $s0) {
    if (!$o2oPaid($s0)) { $toPay += max(0, (float) ($s0['invoice_owed'] ?? $s0['price'])); $toPayN++; }
} } } }
foreach ($other as $s0) { if (!$o2oPaid($s0)) { $toPay += max(0, (float) ($s0['invoice_owed'] ?? $s0['price'])); $toPayN++; } }
?>
<div class="card-head o2o-head">
  <h1>1-1 sessions</h1>
  <div class="row">
    <a class="btn small" href="<?= e($qs($prev)) ?>">&larr; Earlier</a>
    <a class="btn small" href="/one2one">This week</a>
    <a class="btn small" href="<?= e($qs($next)) ?>">Later &rarr;</a>
    <a class="btn small" href="#slots">Coaches' slots</a>
  </div>
</div>

<p class="muted small">Book a 1-1 from a free slot (<b>A</b>) or from the customer's account (1-1s tab). Each 1-1 raises its own invoice and adds the coach's pay, both dated on the day of the 1-1.
  <b>U</b> = coach not available that week. Missed one? Go back with <b>&larr; Earlier</b> and use <b>+ Add missed 1-1</b> on that day.</p>
<p class="o2o-legend small"><span class="o2o-key o2o-booked o2o-paid">Paid</span> <span class="o2o-key o2o-booked o2o-unpaid">Booked, not paid yet</span> <span class="o2o-key o2o-free">A = free to book</span> <span class="o2o-key o2o-off">U = coach not available</span> <span class="o2o-key o2o-reqkey">&#9203; Coach request, not approved yet</span></p>

<?php require __DIR__ . '/_o2o_requests.php'; ?>
<div class="stats o2o-stats">
  <div class="stat"><b><?= (int) $totalBooked ?></b><span>1-1s booked</span></div>
  <div class="stat"><b><?= (int) $totalFree ?></b><span>Free slots</span></div>
  <div class="stat"><b><?= money($totalRev) ?></b><span>Revenue</span></div>
  <div class="stat"><b<?= $toPay > 0.004 ? ' class="bad-text"' : '' ?>><?= money($toPay) ?></b><span>Still to pay (<?= (int) $toPayN ?> 1-1<?= $toPayN === 1 ? '' : 's' ?>)</span></div>
  <div class="stat"><span class="small">w/c <?= e(fdate($from, 'j M')) ?> to <?= e(fdate(date('Y-m-d', strtotime($from . ' +' . ($weeks * 7 - 1) . ' days')), 'j M')) ?></span></div>
</div>

<?php if (!$coaches): ?>
  <section class="card"><p>No 1-1 slots set up yet. Add each coach's regular slots below (e.g. Ollie2, Saturday 3:45pm, £50).</p></section>
<?php endif; ?>

<?php foreach ($coaches as $c): ?>
<section class="card o2o-coach">
  <div class="card-head"><h2><?= e($c['name']) ?></h2>
    <span class="o2o-sum"><b><?= (int) $c['free'] ?></b> free · <b><?= money(array_sum($c['revenue'])) ?></b> booked</span></div>
  <div class="table-wrap">
  <table class="list o2o-grid">
    <thead><tr><th class="o2o-slot">Slot</th>
      <?php foreach ($mondays as $mon): ?><th>w/c <?= e(fdate($mon, 'j M')) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach ($c['slots'] as $sl): ?>
      <tr><th class="o2o-slot"><?= e(substr(O2O_DAYS[(int) $sl['dow']], 0, 3)) ?> <?= e(o2o_hours($sl['start_time'], $sl['end_time'])) ?><br><span class="muted small"><?= money($sl['price']) ?></span></th>
      <?php foreach ($sl['cells'] as $mon => $cell): ?>
        <?php $payCls = $cell['state'] === 'booked' ? (count(array_filter($cell['sessions'], fn ($s) => !$o2oPaid($s))) ? ' o2o-unpaid' : ' o2o-paid') : ''; ?>
        <td class="o2o-cell o2o-<?= e($cell['state']) ?><?= $payCls ?>">
          <span class="o2o-day"><?= e(fdate($cell['day'], 'D j M')) ?></span>
          <?php foreach (($o2oReqCell[(int) $c['id'] . '|' . $cell['day'] . '|' . substr((string) $sl['start_time'], 0, 5)] ?? []) as $rq): ?><a class="o2o-req" href="#req-<?= (int) $rq['id'] ?>" title="Added by the coach, not approved yet">&#9203; <?= e($rq['who']) ?> (coach request)</a><?php endforeach; ?>
          <?php if ($cell['state'] === 'booked'): ?>
            <?php foreach ($cell['sessions'] as $s): ?>
              <a class="o2o-name" href="/one2one/<?= (int) $s['id'] ?>/edit" title="Change or cancel"><?= e(trim((string) $s['child_name']) ?: $s['family_name']) ?></a>
              <?= $o2oPayTag($s) ?>
            <?php endforeach; ?>
            <b class="o2o-price"><?= money($cell['revenue']) ?></b>
            <a class="o2o-add small" href="/one2one/book?slot=<?= (int) $sl['id'] ?>&amp;date=<?= e($cell['day']) ?>">+ add another</a>
          <?php elseif ($cell['state'] === 'free'): ?>
            <a class="o2o-book" href="/one2one/book?slot=<?= (int) $sl['id'] ?>&amp;date=<?= e($cell['day']) ?>"><b>A</b> Book</a>
            <form method="post" action="/one2one/slots/<?= (int) $sl['id'] ?>/block" class="inline-form"><?= csrf_field() ?>
              <input type="hidden" name="day" value="<?= e($cell['day']) ?>"><input type="hidden" name="week" value="<?= e($from) ?>"><input type="hidden" name="weeks" value="<?= (int) $weeks ?>">
              <button class="link small" title="Coach not available this week">Mark U</button></form>
          <?php elseif ($cell['state'] === 'off'): ?>
            <b class="o2o-u">U</b>
            <form method="post" action="/one2one/slots/<?= (int) $sl['id'] ?>/block" class="inline-form"><?= csrf_field() ?>
              <input type="hidden" name="day" value="<?= e($cell['day']) ?>"><input type="hidden" name="week" value="<?= e($from) ?>"><input type="hidden" name="weeks" value="<?= (int) $weeks ?>">
              <button class="link small">Make available</button></form>
          <?php elseif ($cell['state'] === 'past'): ?>
            <a class="o2o-add small" href="/one2one/book?slot=<?= (int) $sl['id'] ?>&amp;date=<?= e($cell['day']) ?>" title="Add a 1-1 that happened on this day but wasn't booked">+ Add missed 1-1</a>
          <?php else: ?>
            <span class="muted">–</span>
          <?php endif; ?>
        </td>
      <?php endforeach; ?></tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th class="o2o-slot">Revenue</th>
      <?php foreach ($mondays as $mon): ?><td class="num"><b><?= money($c['revenue'][$mon]) ?></b></td><?php endforeach; ?></tr></tfoot>
  </table>
  </div>
</section>
<?php endforeach; ?>

<?php if ($coaches): ?>
<section class="card">
  <h2>All coaches</h2>
  <div class="table-wrap">
  <table class="list o2o-grid">
    <thead><tr><th class="o2o-slot"></th><?php foreach ($mondays as $mon): ?><th>w/c <?= e(fdate($mon, 'j M')) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
      <tr><th class="o2o-slot">1-1s booked</th><?php foreach ($mondays as $mon): ?><td class="num"><?= (int) $weekTotals[$mon]['booked'] ?></td><?php endforeach; ?></tr>
      <tr><th class="o2o-slot">Free slots</th><?php foreach ($mondays as $mon): ?><td class="num"><?= (int) $weekTotals[$mon]['free'] ?></td><?php endforeach; ?></tr>
      <tr><th class="o2o-slot">Revenue</th><?php foreach ($mondays as $mon): ?><td class="num"><b><?= money($weekTotals[$mon]['revenue']) ?></b></td><?php endforeach; ?></tr>
    </tbody>
  </table>
  </div>
</section>
<?php endif; ?>

<?php if ($other): ?>
<section class="card">
  <h2>Other 1-1s</h2>
  <p class="muted small">Booked at a time that isn't one of the coach's regular slots.</p>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Date</th><th>Time</th><th>Coach</th><th>Child</th><th class="num">Cost</th><th>Paid?</th><th></th></tr></thead>
    <?php foreach ($other as $s): ?>
      <tr><td class="nowrap"><?= e(fdate($s['session_date'], 'D j M')) ?></td><td class="nowrap"><?= e(o2o_hours($s['start_time'], $s['end_time'])) ?></td>
        <td><?= e($s['staff_name']) ?></td><td><a href="/families/<?= (int) $s['family_id'] ?>#one2one"><?= e(trim((string) $s['child_name']) ?: $s['family_name']) ?></a></td>
        <td class="num"><?= money($s['price']) ?></td><td><?= $o2oPayTag($s) ?></td><td><a class="btn small" href="/one2one/<?= (int) $s['id'] ?>/edit">Change</a></td></tr>
    <?php endforeach; ?>
  </table></div>
</section>
<?php endif; ?>

<section class="card" id="slots">
  <h2>Coaches' regular 1-1 slots</h2>
  <?php if ($allSlots): ?>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Coach</th><th>Day</th><th>Time</th><th><?= Auth::canSeeStaffPay() ? 'Price · coach pay' : 'Price' ?></th><th></th></tr></thead>
    <?php foreach ($allSlots as $sl): ?>
      <tr><td><?= e($sl['staff_name']) ?></td><td><?= e(O2O_DAYS[(int) $sl['dow']]) ?></td><td class="nowrap"><?= e(o2o_hours($sl['start_time'], $sl['end_time'])) ?></td>
        <td>
          <form method="post" action="/one2one/slots/<?= (int) $sl['id'] ?>" class="row o2o-slot-edit"><?= csrf_field() ?>
            <label class="small">Ends<input type="time" name="end_time" value="<?= e(substr((string) $sl['end_time'], 0, 5)) ?>"></label>
            <label class="small">£<input name="price" inputmode="decimal" size="6" value="<?= e(number_format((float) $sl['price'], 2, '.', '')) ?>" aria-label="Price"></label>
            <?php if (Auth::canSeeStaffPay()): ?><label class="small">Pay £<input name="coach_pay" inputmode="decimal" size="6" value="<?= $sl['coach_pay'] !== null ? e(number_format((float) $sl['coach_pay'], 2, '.', '')) : '' ?>" aria-label="Coach pay"></label><?php endif; ?>
            <button class="small">Save</button></form>
        </td>
        <td><form method="post" action="/one2one/slots/<?= (int) $sl['id'] ?>/remove" data-confirm="Remove this slot? 1-1s already booked in it stay booked."><?= csrf_field() ?><button class="small">Remove</button></form></td></tr>
    <?php endforeach; ?>
  </table></div>
  <?php endif; ?>
  <h3>Add a slot</h3>
  <form method="post" action="/one2one/slots" class="row o2o-slot-add"><?= csrf_field() ?>
    <label>Coach<select name="staff_id" required><option value="">Choose…</option>
      <?php foreach ($staffList as $st): ?><option value="<?= (int) $st['id'] ?>"><?= e($st['name']) ?></option><?php endforeach; ?></select></label>
    <label>Day<select name="dow" required><?php foreach (O2O_DAYS as $n => $dname): ?><option value="<?= $n ?>"<?= $n === 6 ? ' selected' : '' ?>><?= e($dname) ?></option><?php endforeach; ?></select></label>
    <label>Starts<input type="time" name="start_time" required></label>
    <label>Ends<input type="time" name="end_time"></label>
    <label>Price £<input name="price" inputmode="decimal" size="6" value="50.00" required></label>
    <?php if (Auth::canSeeStaffPay()): ?><label>Coach pay £<input name="coach_pay" inputmode="decimal" size="6"></label><?php endif; ?>
    <button class="primary">Add slot</button>
  </form>
  <p class="muted small">Leave "Ends" blank for an hour. Price<?= Auth::canSeeStaffPay() ? ' and pay' : '' ?> here are just the defaults when booking; each 1-1 can have its own.</p>
</section>
