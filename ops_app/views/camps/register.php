<?php
// 21 Dec 2026 (Matt): filter chips on the register (arrived, not arrived, paid, owes…), counts from today's list.
$ccTests = [
    'arrived' => ['Arrived', fn ($r) => !empty($r['arrived_at'])],
    'waiting' => ['Not arrived', fn ($r) => empty($r['arrived_at']) && empty($r['absent'])],
    'absent' => ['Absent', fn ($r) => !empty($r['absent'])],
    'paid' => ['Paid', fn ($r) => (float) ($r['owed'] ?? 0) <= 0.004],
    'owes' => ['Still to pay', fn ($r) => (float) ($r['owed'] ?? 0) > 0.004],
    'members' => ['Members', fn ($r) => !empty($r['member'])],
    'non' => ['Non-members', fn ($r) => empty($r['member'])],
    'am' => ['Early KO', fn ($r) => !empty($r['addon_am'])],
    'pm' => ['Extra Time', fn ($r) => !empty($r['addon_pm'])],
    'lunch' => ['Lunch', fn ($r) => !empty($r['had_lunch'])],
    'first' => ['First camp day', fn ($r) => (int) ($r['days_before'] ?? 1) === 0],
];
$ccLive = array_values(array_filter($rows, fn ($r) => empty($r['cancelled'])));
$ccShows = ['' => ['Everyone', count($ccLive)]];
foreach ($ccTests as $k => [$label, $fn]) {
    $ccShows[$k] = [$label, count(array_filter($ccLive, $fn))];
}
$ccShow = (string) input('show', '');
if (!isset($ccTests[$ccShow])) {
    $ccShow = '';
}
if ($ccShow !== '') {
    $rows = array_values(array_filter($ccLive, $ccTests[$ccShow][1]));
}
$ccUrl = fn (string $k) => '/camps/register?' . http_build_query(array_filter(['day' => $day, 'q' => $q, 'cancelled' => $showCancelled ? '1' : '', 'show' => $k], fn ($x) => $x !== ''));
// 22 Dec 2026 (Matt): sort by arrived time, first name, surname … (controllers/camps.php CAMP_REGISTER_SORTS; remembered for this login)
$sort = $sort ?? 'surname';
$ccSortUrl = fn (string $k) => '/camps/register?' . http_build_query(array_filter(['day' => $day, 'q' => $q, 'cancelled' => $showCancelled ? '1' : '', 'show' => $ccShow, 'sort' => $k], fn ($x) => $x !== ''));
$ccSorts = ['surname' => 'Surname', 'first' => 'First name', 'arrived' => $sort === 'arrived' ? 'Arrived ↑' : ($sort === 'arrived_late' ? 'Arrived ↓' : 'Arrived'),
    'age' => 'Youngest', 'owes' => 'To pay'];
?>
<?php
/* Camp day register (Catalan Camps look, 5 Nov 2026: assets/camp.css). Same data and forms as before, laid out as cards. */
$back = '/camps/register?day=' . $day . ($showCancelled ? '&cancelled=1' : '') . ($q !== '' ? '&q=' . rawurlencode($q) : '');
$hid = fn(array $r) => csrf_field() . '<input type="hidden" name="back" value="' . e($back . '#b' . $r['id']) . '">';
?>
<div class="cc cc-page">
<p class="cc-crumbs"><a href="/camps">Camps</a><?= $camp ? ' · <a href="/camps/' . (int) $camp['id'] . '">' . e($camp['title']) . '</a>' : '' ?></p>
<div class="cc-head">
  <h1 class="cc-title">Register<?= $closed ? ' <span class="cc-chip cancelled">Closed day</span>' : '' ?></h1>
  <div class="cc-head-actions">
    <nav class="cc-daynav" aria-label="Camp day">
      <a href="/camps/register?day=<?= e($prev) ?>">&larr; <?= fdate($prev, 'D j') ?></a>
      <a href="/camps/register?day=<?= e($day) ?>" class="now" aria-current="date"><?= fdate($day, 'D j M') ?></a>
      <a href="/camps/register?day=<?= e($next) ?>"><?= fdate($next, 'D j') ?> &rarr;</a>
      <?php if ($day !== date('Y-m-d')): ?><a href="/camps/register?day=<?= e(date('Y-m-d')) ?>">Today</a><?php endif; ?>
    </nav>
    <?php if (function_exists('camp_money_allowed') && camp_money_allowed()): ?><a class="cc-btn" href="/camps/register/money?day=<?= e($day) ?>" title="Money for this day and week: payments, pre-payments, cash, card, vouchers, free days">&pound; Money</a><?php endif; ?>
    <?php if (function_exists('cashup_allowed') && cashup_allowed()): ?><a class="cc-btn" href="/camps/cashup?day=<?= e($day) ?>" title="End-of-day cash-up: count the tills and the card machine against what Ops took today">Cash-up</a><?php endif; ?>
    <a class="cc-btn" href="/camps/register/export?day=<?= e($day) ?>" title="Download this day's children as a spreadsheet (CSV)">Export CSV</a>
    <?= $camp ? '<a class="cc-btn primary" href="/camps/' . (int) $camp['id'] . '/book">New booking</a>' : '' ?>
  </div>
</div>

<div class="cc-stats">
  <div class="cc-stat"><b><?= (int) $sum['booked'] ?></b><span>Booked</span></div>
  <div class="cc-stat go"><b><?= (int) $sum['arrived'] ?></b><span>Arrived<?= $sum['absent'] ? ' · ' . (int) $sum['absent'] . ' absent' : '' ?></span></div>
  <div class="cc-stat"><b><?= (int) $sum['am'] ?> / <?= (int) $sum['pm'] ?></b><span>Early KO / Extra Time</span></div>
  <div class="cc-stat"><b><?= (int) $sum['members'] ?> / <?= (int) $sum['booked'] - (int) $sum['members'] ?></b><span>Members / non-members</span></div>
  <div class="cc-stat<?= (int) $sum['first'] ? ' sun' : '' ?>"><b><?= (int) $sum['first'] ?></b><span>First ever camp day</span></div>
  <div class="cc-stat<?= $sum['owed'] > 0 ? ' owe' : '' ?>"><b><?= money($sum['owed']) ?></b><span>Still to pay today</span></div>
  <?php if (Auth::canSeeFinance()): ?><div class="cc-stat go"><b><?= money($sum['paid']) ?></b><span>Paid for today</span></div><?php endif; ?>
</div>

<form method="get" class="cc-filter">
  <input type="hidden" name="day" value="<?= e($day) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Find a child or parent" aria-label="Find a child or parent">
  <label class="cc-check"><input type="checkbox" name="cancelled" value="1" <?= $showCancelled ? 'checked' : '' ?>> Show cancelled</label>
  <input type="hidden" name="show" value="<?= e($ccShow) ?>">
  <button class="cc-btn small">Filter</button>
</form>
<nav class="cc-chips" aria-label="Show">
  <?php foreach ($ccShows as $k => [$label, $n]): ?>
    <a class="cc-chipf<?= $ccShow === $k ? ' on' : '' ?>" href="<?= e($ccUrl($k)) ?>"><?= e($label) ?> <span><?= (int) $n ?></span></a>
  <?php endforeach; ?>
</nav>
<nav class="cc-chips cc-sort" aria-label="Sort by">
  <span class="cc-sort-label">Sort</span>
  <?php foreach ($ccSorts as $k => $label): $on = $sort === $k || ($k === 'arrived' && $sort === 'arrived_late');
      $to = $k === 'arrived' && $sort === 'arrived' ? 'arrived_late' : $k; // tap Arrived again for latest first ?>
    <a class="cc-chipf<?= $on ? ' on' : '' ?>" href="<?= e($ccSortUrl($to)) ?>"<?= $on ? ' aria-current="true"' : '' ?> title="<?= e(CAMP_REGISTER_SORTS[$to] ?? $label) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>
<?php if ($ccShow !== '' && !$rows): ?><p class="muted">Nobody here for "<?= e($ccShows[$ccShow][0] ?? '') ?>". <a href="<?= e($ccUrl('')) ?>">Show everyone</a></p><?php endif; ?>

<div class="cc-list">
<?php foreach ($rows as $r): $notes = trim(($r['child_notes'] ?? '') . "\n" . ($r['family_notes'] ?? ''));
  $flags = array_values(array_filter(preg_split('/\R/', $notes), fn($l) => (bool) preg_match('/\[[A-Z]!\]/', $l)));
  $otherNotes = trim(implode("\n", array_diff(preg_split('/\R/', $notes), $flags)));
  $paidAmt = (float) $r['paid']; $how = ['cash' => 'cash', 'card' => 'card', 'ccv' => 'voucher', 'account' => 'account'][$r['pay_method'] ?? ''] ?? ''; ?>
  <div id="b<?= (int) $r['id'] ?>" class="cc-reg<?= $r['cancelled'] ? ' cancelled' : '' ?><?= $r['arrived_at'] ? ' arrived' : '' ?><?= $r['absent'] ? ' absent' : '' ?>">
    <div class="who">
      <a class="name" href="/children/<?= (int) $r['cid'] ?>"><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?: 'Unknown child' ?></a><?= $r['age'] !== null ? '<span class="age"> · ' . (int) $r['age'] . '</span>' : '' ?>
      <div class="meta"><?php if ($r['fid']): ?><a href="/families/<?= (int) $r['fid'] ?>/camps?day=<?= e($day) ?>"><?= e($r['parent']) ?></a><?php endif; ?><?= $r['phone'] ? ' · <a href="tel:' . e($r['phone']) . '">' . e($r['phone']) . '</a>' : '' ?></div>
      <div class="cc-chips chips">
        <?= $r['member'] ? '<span class="cc-chip member">Member</span>' : '<span class="cc-chip">Non-member</span>' ?>
        <?= (int) $r['days_before'] === 0 ? '<span class="cc-chip first">First day</span>' : '' ?>
        <?= $r['addon_am'] ? '<span class="cc-chip early">Early KO</span>' : '' ?>
        <?= $r['addon_pm'] ? '<span class="cc-chip late">Extra Time</span>' : '' ?>
        <?= $r['free_gift'] ? '<span class="cc-chip paid">Free day</span>' : '' ?>
        <?= isset($r['price_override']) && $r['price_override'] !== null && !$r['cancelled'] ? '<span class="cc-chip" title="' . e((string) $r['price_note']) . '">' . money((float) $r['price_override']) . ' · ' . e((string) $r['price_reason']) . '</span>' : '' ?>
        <?= $r['cancelled'] ? '<span class="cc-chip cancelled">Cancelled</span>' : '' ?>
        <?= (float) $r['camp_credit'] < -0.004 ? '<span class="cc-chip owes">Owes ' . money(-(float) $r['camp_credit']) . ' on account</span>' : ((float) $r['camp_credit'] > 0.004 ? '<span class="cc-chip">' . money($r['camp_credit']) . ' credit</span>' : '') ?>
        <?= (int) $r['cancels'] > 1 ? '<span class="cc-chip late">' . (int) $r['cancels'] . ' past cancellations</span>' : '' ?>
        <?= !$r['medical_consent_at'] ? '<span class="cc-chip">No medical consent</span>' : '' ?>
      </div>
      <?php if ($flags): $med = (bool) preg_grep('/\[M!\]/', $flags); ?>
        <details class="cc-flag"><summary><span class="cc-chip medical">&#9873; <?= $med ? 'Medical' : 'Alert' ?>: read before the day</span></summary>
          <div><?= nl2br(e(mb_substr(implode("\n", array_map(fn($l) => trim(preg_replace('/\[[A-Z]!\]/', '', $l)), $flags)), 0, 1500))) ?></div></details>
      <?php endif; ?>
      <?php if ($otherNotes !== ''): ?><details class="cc-notes"><summary>Notes</summary><?= nl2br(e(mb_substr($otherNotes, 0, 1500))) ?></details><?php endif; ?>
      <?php if (!$r['cancelled'] && $r['child_id']): $wk = $weekBooked[(int) $r['child_id']] ?? []; $canAdd = array_filter($week, fn($d) => empty($wk[$d]) && !isset($weekClosed[$d]) && $d >= date('Y-m-d')); ?>
      <div class="cc-week" title="This week">
        <?php foreach ($week as $d): $wbk = $weekBk[(int) $r['child_id']][$d] ?? null; $wl = substr(fdate($d, 'D'), 0, 2); ?><?php if ($wbk): ?><details class="cc-wkd"><summary class="wk on<?= $d === $day ? ' here' : '' ?><?= $wbk['owed'] > 0.004 ? ' owes' : '' ?>" title="<?= fdate($d, 'D j M') ?>: booked<?= $wbk['owed'] > 0.004 ? ', ' . money($wbk['owed']) . ' to pay' : '' ?>. Tap to change"><?= $wl ?></summary><div class="cc-pop"><div class="cc-form"><?php $bk = $wbk; $bkBack = $back . '#b' . $r['id']; $bkLunch = false; $bkHead = true; require __DIR__ . '/_bk.php'; ?></div></div></details><?php elseif (!isset($weekClosed[$d]) && $d >= date('Y-m-d')): ?><form method="post" action="/camps/bookings/<?= (int) $r['id'] ?>/add-days" class="cc-wkadd"><?= $hid($r) ?><input type="hidden" name="day[]" value="<?= e($d) ?>"><button class="wk add" title="Book <?= fdate($d, 'D j M') ?>" data-confirm="Book <?= e($r['first_name']) ?> on <?= fdate($d, 'D j M') ?>?"><?= $wl ?></button></form><?php else: ?><span class="wk <?= isset($weekClosed[$d]) ? 'shut' : '' ?>" title="<?= fdate($d, 'D j M') ?><?= isset($weekClosed[$d]) ? ': closed' : '' ?>"><?= $wl ?></span><?php endif; ?><?php endforeach; ?>
        <?php if ($canAdd): ?>
        <details class="cc-adddays"><summary>+ Add days</summary>
          <form method="post" action="/camps/bookings/<?= (int) $r['id'] ?>/add-days" class="cc-form"><?= $hid($r) ?>
            <table class="cc-addgrid">
              <thead><tr><th></th><th>Book</th><th>Early KO</th><th>Extra Time</th></tr></thead>
              <tbody><?php foreach ($canAdd as $d): ?>
                <tr><td class="nowrap"><b><?= fdate($d, 'D j') ?></b></td>
                  <td><input type="checkbox" name="day[]" value="<?= e($d) ?>" aria-label="Book <?= fdate($d, 'D j M') ?>"></td>
                  <td><input type="checkbox" name="am[]" value="<?= e($d) ?>" aria-label="Early KO <?= fdate($d, 'D j M') ?>"></td>
                  <td><input type="checkbox" name="pm[]" value="<?= e($d) ?>" aria-label="Extra Time <?= fdate($d, 'D j M') ?>"></td></tr>
              <?php endforeach; ?></tbody>
            </table>
            <p class="cc-hint">Ticking Early KO or Extra Time books that day too.</p>
            <button class="cc-btn small primary">Add to booking</button>
          </form>
        </details>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>

    <div class="act">
      <?php if ($r['cancelled']): ?>
        <form method="post" action="/camps/bookings/<?= (int) $r['id'] ?>/cancel"><?= csrf_field() ?><input type="hidden" name="action" value="restore"><input type="hidden" name="back" value="<?= e($back) ?>"><button class="cc-btn small">Put back</button></form>
      <?php elseif ($r['arrived_at']): ?>
        <span class="cc-chip arrived">In <?= e(date('H:i', strtotime($r['arrived_at']))) ?></span>
        <form method="post" action="/camps/bookings/<?= (int) $r['id'] ?>/arrival"><?= $hid($r) ?><input type="hidden" name="action" value="undo"><button class="cc-btn small ghost">Undo</button></form>
      <?php elseif ($r['absent']): ?>
        <span class="cc-chip cancelled">Absent</span>
        <form method="post" action="/camps/bookings/<?= (int) $r['id'] ?>/arrival"><?= $hid($r) ?><input type="hidden" name="action" value="undo"><button class="cc-btn small ghost">Undo</button></form>
      <?php else: ?>
        <div class="cc-actrow">
          <form method="post" action="/camps/bookings/<?= (int) $r['id'] ?>/arrival"><?= $hid($r) ?><input type="hidden" name="action" value="in"><button class="cc-btn sun">Arrived</button></form>
          <form method="post" action="/camps/bookings/<?= (int) $r['id'] ?>/arrival"><?= $hid($r) ?><input type="hidden" name="action" value="absent"><button class="cc-btn small">Absent</button></form>
        </div>
      <?php endif; ?>

      <?php if ($r['owed'] > 0): ?>
        <a class="cc-btn small owe" href="/families/<?= (int) $r['fid'] ?>/camps?book[]=<?= (int) $r['id'] ?>&day=<?= e($day) ?>"><?= money($r['owed']) ?> to pay</a>
        <?php if ($paidAmt > 0): ?><span class="cc-chip paid"><?= money($paidAmt) ?> paid<?= $how ? ' · ' . $how : '' ?></span><?php endif; ?>
      <?php elseif ($paidAmt > 0): ?>
        <a href="/families/<?= (int) $r['fid'] ?>/camps?day=<?= e($day) ?>" class="cc-chip paid">&#10003; Paid <?= money($paidAmt) ?><?= $how ? ' · ' . $how : '' ?></a>
      <?php elseif ($r['price'] <= 0): ?><span class="cc-chip paid">Free</span>
      <?php endif; ?>

      <?php if (!$r['cancelled'] && $r['fid']): /* 8 Dec 2026: take payment and change the price right here while they sign in */
        $fwR = $r['child_id'] ? camp_full_week((int) $r['child_id'], $r['day']) : false;
        $dueCard = max(0, round(camp_booking_price($r, (bool) $r['member'], 'card', $fwR) - $paidAmt, 2));
        $dueCash = max(0, round(camp_booking_price($r, (bool) $r['member'], 'cash', $fwR) - $paidAmt, 2));
        $hasOv = isset($r['price_override']) && $r['price_override'] !== null; ?>
        <div class="cc-actrow">
          <?php $famDue = camp_family_unpaid((int) $r['fid']); if ($famDue): ?>
          <details class="cc-change"><summary class="cc-btn small primary">Take payment<?= count($famDue) > 1 ? ' (' . count($famDue) . ' days)' : '' ?></summary>
            <div class="cc-pop">
              <form method="post" action="/families/<?= (int) $r['fid'] ?>/camp-pay" class="cc-form" data-camp-pay><?= $hid($r) ?>
                <p class="cc-hint">Tick the days they're paying for now.</p>
                <?php foreach ($famDue as $fd): ?>
                  <label class="cc-check"><input type="checkbox" name="booking[]" value="<?= (int) $fd['id'] ?>" <?= (int) $fd['id'] === (int) $r['id'] ? 'checked' : '' ?>
                    data-price="<?= e((string) $fd['price']) ?>" data-price-cash="<?= e((string) $fd['price_cash']) ?>" data-paid="<?= e((string) $fd['paid']) ?>">
                    <?= e($fd['first_name']) ?> · <?= fdate($fd['day'], 'D j M') ?><?= $fd['am'] ? ' +Early KO' : '' ?><?= $fd['pm'] ? ' +Extra Time' : '' ?>
                    <span class="cc-hint"><?= money(max(0, $fd['price'] - $fd['paid'])) ?><?= abs($fd['price_cash'] - $fd['price']) > 0.004 ? ' (' . money(max(0, $fd['price_cash'] - $fd['paid'])) . ' cash)' : '' ?><?= $fd['reason'] !== '' ? ' · ' . e($fd['reason']) : '' ?></span></label>
                <?php endforeach; ?>
                <label>Paid by<select name="method"><?php foreach (CAMP_PAY_METHODS as $mk => $ml): ?><option value="<?= e($mk) ?>"><?= e($ml) ?><?= $mk === 'account' ? ' (' . money((float) $r['camp_credit']) . ')' : '' ?></option><?php endforeach; ?></select></label>
                <label>Cash received (£)<input name="received" inputmode="decimal" placeholder="for cash only"></label>
                <label class="cc-check"><input type="checkbox" name="change_to_credit" value="1"> Put any change on their account</label>
                <div class="camp-subtotal" data-subtotal>
                  <div><span data-st-count>0 days ticked</span></div>
                  <table class="list small">
                    <tr><td>Price of ticked days</td><td class="num" data-st-price>£0.00</td></tr>
                    <tr><td>Already paid on these days</td><td class="num" data-st-paid>£0.00</td></tr>
                    <tr class="total"><td><b>To charge now</b> <span class="muted" data-st-how></span></td><td class="num"><b data-st-due>£0.00</b></td></tr>
                  </table>
                </div>
                <button class="cc-btn small primary" data-st-button>Record payment</button>
              </form>
            </div>
          </details>
          <?php endif; ?>
        </div>
      <?php endif; ?>
      <?php if (!$r['cancelled']): $bk = $r; $bkBack = $back . '#b' . $r['id']; $bkLunch = true; $bkHead = false; require __DIR__ . '/_bk.php'; endif; ?>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$rows): ?><div class="cc-empty">No bookings for this day.</div><?php endif; ?>
</div>
</div>
