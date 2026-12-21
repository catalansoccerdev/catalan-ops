<p class="crumbs"><a href="/classes?status=<?= e($class['status']) ?>">Classes</a></p>
<h1><?= e($class['name']) ?> <?= status_badge($class['status']) ?> <?= $class['archived'] ? '<span class="badge neutral">Archived</span>' : '' ?></h1>
<div class="actions">
  <a class="btn primary" href="/classes/<?= (int) $class['id'] ?>/register">Take register</a>
  <a class="btn" href="/classes/<?= (int) $class['id'] ?>/text" title="Text every parent with a child in this class (you see the message and who gets it first)">Text this class</a>
  <?= function_exists('prp_class_button') ? prp_class_button((int) $class['id']) : '' ?>
  <?php if (Auth::isAdmin()): ?>
    <a class="btn" href="/classes/<?= (int) $class['id'] ?>/edit">Edit class</a>
    <a class="btn" href="/classes/new?from=<?= (int) $class['id'] ?>">Copy to a new class</a>
  <?php endif; ?>
  <?php if ($class['archived'] && Auth::isAdmin()): ?>
    <form method="post" action="/classes/unarchive"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $class['id'] ?>"><button>Restore from archive</button></form>
  <?php endif; ?>
</div>
<div class="stats">
  <div class="stat"><b><?= count(array_filter($roster, fn($r) => $r['status'] === 'active')) ?><?= $class['capacity'] ? ' / ' . (int) $class['capacity'] : '' ?></b><span>Enrolled<?php $trN = count(array_filter($roster, fn($x) => $x['status'] === 'active' && !empty($x['trial']))); ?><?= $trN ? ' (incl. ' . $trN . ' trial' . ($trN > 1 ? 's' : '') . ')' : '' ?></span></div>
  <?php $gN = count(array_filter($roster, fn($r) => $r['status'] === 'active' && ($r['gender'] ?? null) === 'F')); ?>
  <div class="stat <?= $gN ? '' : 'quiet' ?>"><b><?= $gN ?></b><span>Girl<?= $gN === 1 ? '' : 's' ?></span></div>
  <?php $notRenewing = count(array_filter($roster, fn($r) => $r['status'] === 'active' && $r['not_renewing'])); ?>
  <div class="stat <?= $notRenewing ? '' : 'quiet' ?>"><b><?= $notRenewing ?></b><span>Not renewing next term</span></div>
  <div class="stat"><b><?= count($sessions) ?></b><span>Sessions recorded</span></div>
  <div class="stat"><b><?= money($invoiceSummary['paid']) ?></b><span>Paid of <?= money($invoiceSummary['total']) ?></span></div>
  <div class="stat"><b><?= (int) $invoiceSummary['unpaid'] ?></b><span>Unpaid invoices</span></div>
</div>
<?php require __DIR__ . '/_lapsing.php'; ?>
<section class="card">
  <dl class="facts inline">
    <dt>Type</dt><dd><?= e(ucfirst($class['type'])) ?></dd>
    <dt>Day</dt><dd><?= e($class['day_of_week'] ?: '—') ?></dd>
    <dt>Ages</dt><dd><?= e($class['age_band'] ?: '—') ?></dd>
    <dt>Dates</dt><dd><?= fdate($class['starts_on']) ?> – <?= fdate($class['ends_on']) ?></dd>
    <dt>Price</dt><dd><?= $class['price'] ? money($class['price']) : '—' ?></dd>
    <dt>Places</dt><dd><?= $class['capacity'] ? (int) $class['capacity'] : '—' ?></dd>
  </dl>
</section>
<section class="card">
  <?php
$ageOf = function (?string $dob): ?array {
    if (!$dob) { return null; }
    $d = (new DateTime($dob))->diff(new DateTime('today'));
    return ['y' => $d->y, 'm' => $d->m, 'months' => $d->y * 12 + $d->m];
};
$activeAges = [];
foreach ($roster as $r) {
    if ($r['status'] === 'active' && ($a = $ageOf($r['date_of_birth']))) { $activeAges[(int) $r['child_id']] = $a['months']; }
}
$oldest = $activeAges ? max($activeAges) : null;
$youngest = $activeAges ? min($activeAges) : null;
$fmtAge = fn(int $mo) => intdiv($mo, 12) . 'y ' . ($mo % 12) . 'm';
?>
<?php $medalCounts = medals_for_class((int) $class['id']); $medalList = medals_list((int) $class['id']); ?>
<?php $starCounts = stars_for_class((int) $class['id']); $starList = stars_list((int) $class['id']); ?>
<div class="card-head"><h2>Roster</h2><?php if ($activeAges): ?><span class="muted small">Ages <?= e($fmtAge($youngest)) ?> to <?= e($fmtAge($oldest)) ?><?= count($activeAges) < count(array_filter($roster, fn($x) => $x['status'] === 'active')) ? ' · some birthdays missing' : '' ?></span><?php endif; ?></div>
  <table class="list">
    <thead><tr><th>Child</th><th>Age</th><th>Family</th><th>Invoice</th><th>Membership</th><th class="num">Attendance</th></tr></thead>
    <?php foreach ($roster as $r): $pct = $r['marked'] ? round(100 * $r['present'] / $r['marked']) : null; ?>
      <?php $iv = $invByFam[(int) $r['family_id_link']] ?? null; ?>
      <tr class="<?= $r['status'] === 'left' ? 'faded' : ($iv ? 'row-inv-' . e($iv['status']) : '') ?><?= $r['status'] === 'active' && $r['not_renewing'] ? ' row-nr' : '' ?>">
        <td><a href="/children/<?= (int) $r['child_id'] ?>"><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></a><?= ($r['gender'] ?? null) === 'F' ? ' <span class="badge girl">Girl</span>' : '' ?><?= $r['flagged'] ? ' <span class="badge warn">' . e($r['flag_reason'] ?: 'Flagged') . '</span>' : '' ?><?= $r['status'] === 'active' && $r['not_renewing'] ? not_renewing_badge($r['not_renewing_reason'] ?? null) : '' ?><?= $r['status'] === 'active' ? ' ' . trial_badge($r) : '' ?><?= $r['status'] === 'left' ? ' <span class="small muted">left ' . fdate($r['left_on']) . '</span>' : '' ?><?php $md = $medalCounts[(int) $r['child_id']] ?? null; if ($md): ?> <span class="badge medal-badge" title="Medals: <?= e(implode(', ', array_map(fn($d) => fdate($d), $md['dates']))) ?>">🏅 <?= (int) $md['n'] ?> · <?= e(fdate($md['dates'][0])) ?></span><?php endif; ?><?php $sd = $starCounts[(int) $r['child_id']] ?? null; if ($sd): ?> <span class="badge star-badge" title="Player of the Week: <?= e(implode(', ', array_map(fn($d) => fdate($d), $sd['dates']))) ?>">⭐ <?= (int) $sd['n'] ?> · <?= e(fdate($sd['dates'][0])) ?></span><?php endif; ?></td>
        <td class="nowrap"><?php $a = $ageOf($r['date_of_birth']); if ($a): ?><span title="Born <?= e(fdate($r['date_of_birth'])) ?>"><?= (int) $a['y'] ?>y <?= (int) $a['m'] ?>m</span><?php if ($r['status'] === 'active' && count($activeAges) > 1): ?><?= $a['months'] === $oldest ? ' <span class="badge">Oldest</span>' : '' ?><?= $a['months'] === $youngest ? ' <span class="badge">Youngest</span>' : '' ?><?php endif; ?><?php else: ?><span class="muted">—</span><?php endif; ?></td>
<td><?php if ($r['family_id_link']): ?><a href="/families/<?= (int) $r['family_id_link'] ?>"><?= e($r['family_name']) ?></a><?php endif; ?></td>
        <td class="nowrap"><?php if (!$iv): ?><span class="muted small"><?= !empty($r['trial']) ? 'Trial' : 'No invoice' ?></span><?php elseif ($iv['status'] === 'not_paid'): ?><a class="badge bad" href="/families/<?= (int) $r['family_id_link'] ?>#invoices">Unpaid · <?= e(money($iv['owed'])) ?></a><?php elseif ($iv['status'] === 'part_paid'): ?><a class="badge warn" href="/families/<?= (int) $r['family_id_link'] ?>#invoices">Part paid · <?= e(money($iv['owed'])) ?> owed</a><?php else: ?><span class="badge good">Paid</span><?php endif; ?></td>
        <td><?= $r['membership_status'] ? status_badge($r['membership_status']) : '' ?></td>
        <td class="num"><?= $pct === null ? '—' : "$pct%" ?> <?= $pct !== null && $pct < 50 ? '<span class="badge bad">Low</span>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$roster): ?><tr><td colspan="6" class="muted">Nobody enrolled.</td></tr><?php endif; ?>
  </table>
</section>
<?php
$kidsByFam = [];
foreach ($roster as $r) { if ($r['family_id_link'] && $r['status'] === 'active') { $kidsByFam[(int) $r['family_id_link']][] = ['id' => (int) $r['child_id'], 'n' => $r['first_name']]; } }
$invFilter = (string) input('inv', '');
$invCounts = ['all' => 0, 'owing' => 0, 'paid' => 0, 'void' => 0];
foreach ($classInvoices as $iv) { if ($iv['status'] === 'void') { $invCounts['void']++; continue; } $invCounts['all']++; $iv['status'] === 'paid' ? $invCounts['paid']++ : $invCounts['owing']++; }
$shownInv = array_values(array_filter($classInvoices, fn($iv) => match ($invFilter) {
    'owing' => in_array($iv['status'], ['not_paid', 'part_paid'], true), 'paid' => $iv['status'] === 'paid', 'void' => $iv['status'] === 'void', default => $iv['status'] !== 'void' }));
$famWithInv = [];
foreach ($classInvoices as $iv) { if ($iv['status'] !== 'void') { $famWithInv[(int) $iv['family_id']] = true; } }
$noInv = array_filter($roster, fn($r) => $r['status'] === 'active' && empty($r['trial']) && $r['family_id_link'] && !isset($famWithInv[(int) $r['family_id_link']]));
$invBase = '/classes/' . (int) $class['id'];
$payLabel = fn($m) => $m ? (defined('PAY_METHODS') && isset(PAY_METHODS[strtolower($m)]) ? PAY_METHODS[strtolower($m)] : (defined('PAY_METHODS') && isset(PAY_METHODS[$m]) ? PAY_METHODS[$m] : ucfirst(strtolower(str_replace('_', ' ', $m))))) : '';
$sumT = 0.0; $sumP = 0.0; $sumO = 0.0;
?>
<section class="card" id="class-invoices">
  <div class="card-head"><h2>Invoices</h2><span class="muted small"><?= $invCounts['all'] ?> invoice<?= $invCounts['all'] === 1 ? '' : 's' ?> · <?= money($invoiceSummary['paid']) ?> paid of <?= money($invoiceSummary['total']) ?> · <?= money(max(0, (float) $invoiceSummary['total'] - (float) $invoiceSummary['paid'])) ?> owed</span></div>
  <?php if ($classInvoices): ?>
  <nav class="audiences">
    <a href="<?= $invBase ?>#class-invoices" class="<?= $invFilter === '' ? 'active' : '' ?>">All <span><?= $invCounts['all'] ?></span></a>
    <a href="<?= $invBase ?>?inv=owing#class-invoices" class="<?= $invFilter === 'owing' ? 'active' : '' ?> inv-not_paid">Owing <span><?= $invCounts['owing'] ?></span></a>
    <a href="<?= $invBase ?>?inv=paid#class-invoices" class="<?= $invFilter === 'paid' ? 'active' : '' ?> inv-paid">Paid in full <span><?= $invCounts['paid'] ?></span></a>
    <?php if ($invCounts['void']): ?><a href="<?= $invBase ?>?inv=void#class-invoices" class="<?= $invFilter === 'void' ? 'active' : '' ?>">Void <span><?= $invCounts['void'] ?></span></a><?php endif; ?>
  </nav>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>#</th><th>Family</th><th>Child</th><th class="nowrap">Issued</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Owed</th><th>Status</th><th>Payments</th></tr></thead>
    <?php foreach ($shownInv as $iv):
        $void = $iv['status'] === 'void';
        $owed = $void ? 0.0 : max(0, round((float) $iv['total'] - (float) $iv['paid_amount'], 2));
        if (!$void) { $sumT += (float) $iv['total']; $sumP += (float) $iv['paid_amount']; $sumO += $owed; }
        $pays = $invPays[(int) $iv['id']] ?? [];
        $listed = array_sum(array_map(fn($p) => (float) $p['amount'], $pays));
        $earlier = round((float) $iv['paid_amount'] - $listed, 2);
        $kids = $kidsByFam[(int) $iv['family_id']] ?? []; ?>
      <tr class="<?= $void ? 'faded' : 'row-inv-' . e($iv['status']) ?>">
        <td><a href="/invoices/<?= (int) $iv['id'] ?>"><?= (int) $iv['id'] ?></a></td>
        <td><?php if ($iv['family_id']): ?><a href="/families/<?= (int) $iv['family_id'] ?>#invoices"><?= e($iv['family_name'] ?: 'Family #' . (int) $iv['family_id']) ?></a><?= $iv['cs'] ? ' <span class="small muted">CS' . (int) $iv['cs'] . '</span>' : '' ?><?php endif; ?></td>
        <td><?php foreach ($kids as $i => $k): ?><?= $i ? ', ' : '' ?><a href="/children/<?= $k['id'] ?>"><?= e($k['n']) ?></a><?php endforeach; ?><?= $kids ? '' : '<span class="small muted">not in class now</span>' ?></td>
        <td class="nowrap"><?= fdate($iv['issued_on']) ?></td>
        <td class="num"><?= money($iv['total']) ?></td>
        <td class="num"><?= money($iv['paid_amount']) ?></td>
        <td class="num"><?= $owed > 0.005 ? '<b>' . money($owed) . '</b>' : '—' ?></td>
        <td class="nowrap"><?= status_badge($iv['status']) ?></td>
        <td class="small"><?php if ($pays || $earlier > 0.005): ?>
          <details><summary><?= count($pays) + ($earlier > 0.005 ? 1 : 0) ?> payment<?= count($pays) + ($earlier > 0.005 ? 1 : 0) === 1 ? '' : 's' ?><?php $lastOn = max(array_map(fn($p) => (string) $p['paid_on'], $pays ?: [['paid_on' => '']])); ?><?= $lastOn !== '' ? ' · last ' . e(fdate($lastOn, 'j M')) : '' ?></summary>
            <?php if ($earlier > 0.005): ?><div><?= money($earlier) ?> <span class="muted">paid in 6B</span></div><?php endif; ?>
            <?php foreach ($pays as $p): ?><div><?= $p['paid_on'] ? e(fdate($p['paid_on'], 'j M Y')) : '<span class="muted">6B, no date</span>' ?> · <?= money($p['amount']) ?><?= $p['method'] ? ' · ' . e($payLabel($p['method'])) : '' ?></div><?php endforeach; ?>
          </details>
        <?php else: ?><span class="muted">None yet</span><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$shownInv): ?><tr><td colspan="9" class="muted">No invoices here.</td></tr><?php endif; ?>
    <?php if (count($shownInv) > 1): ?><tfoot><tr><th colspan="4">Total<?= $invFilter ? ' shown' : '' ?></th><th class="num"><?= money($sumT) ?></th><th class="num"><?= money($sumP) ?></th><th class="num"><?= $sumO > 0.005 ? money($sumO) : '—' ?></th><th colspan="2"></th></tr></tfoot><?php endif; ?>
  </table></div>
  <?php else: ?><p class="muted">No invoices raised for this class yet.</p><?php endif; ?>
  <?php if ($noInv): ?><p class="small"><b>In the class with no invoice:</b> <?php $i = 0; foreach ($noInv as $r): ?><?= $i++ ? ', ' : '' ?><a href="/families/<?= (int) $r['family_id_link'] ?>#invoices"><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></a><?php endforeach; ?></p><?php endif; ?>
</section>
<?php $grid = class_attendance_grid((int) $class['id']); if ($grid['sessions']): ?>
<section class="card">
<div class="card-head"><h2>Attendance</h2><span class="muted small">Last <?= count($grid['sessions']) ?> registers · ✓ here · ✗ absent · – didn't run</span></div>
<div class="table-wrap"><table class="list att-grid">
<thead><tr><th>Child</th><?php foreach ($grid['sessions'] as $s): ?><th class="att"><a href="/classes/<?= (int) $class['id'] ?>/register?date=<?= e($s['session_date']) ?>" title="<?= e(fdate($s['session_date'], 'l j M Y') . ($s['no_session'] ? ' · didn\'t run' : ($s['coach_name'] ? ' · by ' . $s['coach_name'] : ''))) ?>"><?= e(fdate($s['session_date'], 'j M')) ?></a></th><?php endforeach; ?><th class="num">Here</th></tr></thead>
<?php foreach ($grid['children'] as $ch): $cid = (int) $ch['id']; $hn = 0; $mn = 0; ?>
<tr<?= $ch['guest'] ? ' class="faded"' : '' ?>><td class="nowrap"><a href="/children/<?= $cid ?>"><?= e(trim($ch['first_name'] . ' ' . $ch['last_name'])) ?></a><?= $ch['guest'] ? ' <span class="small muted">trial/guest</span>' : '' ?></td>
<?php foreach ($grid['sessions'] as $s): $mv = $grid['marks'][$cid][(int) $s['id']] ?? null; ?>
<?php if ($s['no_session']): ?><td class="att att-off" title="Didn't run">–</td><?php elseif ($mv === null): ?><td class="att"></td><?php else: $mn++; $hn += (int) $mv; ?><td class="att <?= (int) $mv ? 'att-y' : 'att-n' ?>"><?= (int) $mv ? '✓' : '✗' ?></td><?php endif; ?>
<?php endforeach; ?>
<td class="num nowrap"><?= $mn ? $hn . '/' . $mn : '—' ?></td></tr>
<?php endforeach; ?>
</table></div>
</section>
<?php endif; ?>
<?php if ($medalList): ?>
<section class="card">
  <div class="card-head"><h2>🏅 Medal winners</h2><span class="muted"><?= count($medalList) ?></span></div>
  <table class="list">
    <thead><tr><th>Date</th><th>Child</th><th>Ticked by</th><th>Ticked on</th></tr></thead>
    <?php foreach ($medalList as $m): ?>
      <tr><td class="nowrap"><a href="/classes/<?= (int) $class['id'] ?>/register?date=<?= e($m['session_date']) ?>"><?= fdate($m['session_date'], 'D j M Y') ?></a></td>
        <td><a href="/children/<?= (int) $m['child_id'] ?>"><?= e(trim($m['first_name'] . ' ' . $m['last_name'])) ?></a></td>
        <td><?= e($m['awarded_by'] ?? '') ?></td>
        <td class="small muted"><?= fdate($m['created_at'], 'j M Y H:i') ?></td></tr>
    <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>
<?php if ($starList): ?>
<section class="card">
  <div class="card-head"><h2>⭐ Player of the Week</h2><span class="muted"><?= count($starList) ?></span></div>
  <table class="list">
    <thead><tr><th>Date</th><th>Child</th><th>Ticked by</th><th>Ticked on</th></tr></thead>
    <?php foreach ($starList as $m): ?>
      <tr><td class="nowrap"><a href="/classes/<?= (int) $class['id'] ?>/register?date=<?= e($m['session_date']) ?>"><?= fdate($m['session_date'], 'D j M Y') ?></a></td>
        <td><a href="/children/<?= (int) $m['child_id'] ?>"><?= e(trim($m['first_name'] . ' ' . $m['last_name'])) ?></a></td>
        <td><?= e($m['awarded_by'] ?? '') ?></td>
        <td class="small muted"><?= fdate($m['created_at'], 'j M Y H:i') ?></td></tr>
    <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>
<div class="grid2">
  <section class="card">
    <h2>Registers</h2>
    <table class="list">
      <?php foreach ($sessions as $s): ?>
        <tr><td><a href="/classes/<?= (int) $class['id'] ?>/register?date=<?= e($s['session_date']) ?>"><?= fdate($s['session_date'], 'D j M Y') ?></a></td>
        <td class="num"><?= !empty($s['no_session']) ? '<span class="badge neutral">Didn\'t run</span>' : (int) $s['present'] . ' / ' . (int) $s['marked'] . ' present' ?><?= !empty($s['coach_name']) ? ' <span class="small muted">· ' . e($s['coach_name']) . '</span>' : '' ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$sessions): ?><tr><td class="muted">No registers yet.</td></tr><?php endif; ?>
    </table>
  </section>
  <section class="card">
    <h2>Notes</h2>
    <form method="post" action="/classes/<?= (int) $class['id'] ?>/notes" class="stack">
      <?= csrf_field() ?><textarea name="body" rows="2" placeholder="Add a note…" required></textarea><button>Add note</button>
    </form>
    <?php foreach ($notes as $n): ?>
      <div class="note"><div class="meta"><?= e($n['author'] ?? '') ?> · <?= fdate($n['created_at'], 'j M Y H:i') ?></div><?= nl2br(e($n['body'])) ?></div>
    <?php endforeach; ?>
  </section>
</div>