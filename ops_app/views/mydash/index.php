<?php
$first = strtok((string) (dash_user()['name'] ?? ''), ' ');
$entityLink = fn(?string $type, $id) => !$id ? null : match ($type) {
    'family' => '/families/' . (int) $id, 'child' => '/children/' . (int) $id, 'invoice' => '/invoices/' . (int) $id,
    'programme' => '/classes/' . (int) $id, 'enrolment' => null, 'task' => '/tasks', default => null,
};
$ago = function (?string $d): string {
    if (!$d) {
        return 'never';
    }
    $days = (int) floor((strtotime(date('Y-m-d')) - strtotime(substr($d, 0, 10))) / 86400);
    return $days <= 0 ? 'today' : ($days === 1 ? 'yesterday' : $days . ' days ago');
};
$fam = fn(array $r, string $idKey = 'id', string $nameKey = 'name') => '<a href="/families/' . (int) $r[$idKey] . '">' . e($r[$nameKey] ?? '') . '</a>'
    . (!empty($r['phone']) ? ' <a class="small muted" href="tel:' . e($r['phone']) . '">' . e($r['phone']) . '</a>' : '');
?>
<div class="card-head">
  <h1><?= $viewing ? e($viewing['name']) . '\'s dashboard' : ($first ? 'Hi ' . e($first) : 'My dashboard') ?> <span class="muted small"><?= date('l j F') ?></span></h1>
  <div class="inline-form">
    <?php if ($viewing): ?><a class="btn small" href="/">Back to mine</a><?php else: ?>
    <a class="btn small" href="/dashboard/customise">Customise</a>
    <a class="btn small" href="/overview">Full dashboard</a><?php endif; ?>
  </div>
</div>
<?php if ($staffList): ?>
<nav class="audiences dash-staff">
  <span class="small muted">Staff dashboards:</span>
  <?php foreach ($staffList as $su): $isMe = (int) $su['id'] === Auth::id(); ?>
    <a href="<?= $isMe ? '/' : '/dashboard/staff/' . (int) $su['id'] ?>" class="<?= ($viewing ? (int) $viewing['id'] === (int) $su['id'] : $isMe) ? 'active' : '' ?>"><?= e($isMe ? 'Me' : strtok($su['name'], ' ')) ?></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
<?php if ($viewing): ?><p class="small muted">You're seeing <?= e($viewing['name']) ?>'s dashboard as they see it<?= $preset === 'full' ? ' (they use the full dashboard, so this shows just their day and tasks)' : '' ?>.</p><?php endif; ?>

<?php require APP_ROOT . '/views/mydash/_daynav.php'; ?>
<?php if (!$viewing) { require APP_ROOT . '/views/mydash/_nodd.php'; } ?>

<?php if (!$panels): ?>
  <section class="card"><p>All your panels are switched off. <a href="/dashboard/customise">Choose what to show</a>.</p></section>
<?php endif; ?>

<div class="dash-grid">
<?php foreach ($panels as $key): $d = $panelData[$key] ?? []; $panelTitle = DASH_PANELS[$key][0]; ?>
<section class="card dash-panel dash-<?= e($key) ?>" data-total="<?= (int) (dash_panel_count($key, $d) ?? 0) ?>">
  <div class="card-head">
    <?php $panelCount = dash_panel_count($key, $d); ?>
    <h2><?= e($panelTitle) ?><?= $panelCount !== null ? ' <span class="badge dash-count">' . number_format($panelCount) . '</span>' : '' ?></h2>
    <?php if (!$viewing): ?><form method="post" action="/dashboard/hide" class="dash-hide"><?= csrf_field() ?><input type="hidden" name="panel" value="<?= e($key) ?>"><button class="link small" title="Hide this panel">Hide</button></form><?php endif; ?>
  </div>

<?php switch ($key):
case 'today': $a = $d['actions']; $line = function (string $label, $value, ?string $href = null) { return $value ? '<tr><td>' . ($href ? '<a href="' . e($href) . '">' . e($label) . '</a>' : e($label)) . '</td><td class="num"><b>' . $value . '</b></td></tr>' : ''; }; ?>
  <div class="dash-figures">
    <?php if ($d['seller']): ?>
      <div><b><?= (int) ($d['sales']['members'] ?? 0) ?></b><span>new members sold<?= (int) ($d['sales']['trials'] ?? 0) ? ' · ' . (int) $d['sales']['trials'] . ' trials' : '' ?></span></div>
      <div><b><?= money($d['sales']['taken'] ?? 0) ?></b><span>collected on sales</span></div>
    <?php endif; ?>
    <?php if ($d['paid_in'] > 0 || !$d['seller']): ?><div><b><?= money($d['paid_in']) ?></b><span>payments recorded</span></div><?php endif; ?>
    <div><b><?= number_format($d['places']) ?></b><span>kids in classes now</span></div>
    <?php if (!$d['seller']): ?>
      <div><b><?= (int) $d['swaps_done'] ?></b><span>swaps made</span></div>
      <div><b><?= (int) ($d['lapsed_calls'] + $d['lapsed_set']) ?></b><span>lapses worked on</span></div>
    <?php endif; ?>
    <div><b><?= (int) $d['tasks_done'] ?></b><span>tasks ticked off</span></div>
  </div>
  <table class="list">
    <?= $line('Calls made', $d['calls']) ?>
    <?= $line('Calls to lapsed families', $d['lapsed_calls']) ?>
    <?= $line('Families moved to lapsed', $d['lapsed_set']) ?>
    <?= $line('Notes added', $d['notes']) ?>
<?= $line('Texts sent', $d['texts'] ?? 0) ?>
    <?php $ranked = array_filter(DASH_ACTIONS, fn($act) => !empty($a[$act]) && $act !== 'task_done', ARRAY_FILTER_USE_KEY); uksort($ranked, fn($x, $y) => $a[$y] <=> $a[$x]); foreach ($ranked as $act => $label): ?><?= $line($label, $a[$act]) ?><?php endforeach; ?>
  </table>
  <?php if (!array_sum($a) && !$d['calls'] && !$d['notes']): ?><p class="muted">Nothing logged yet today.</p><?php endif; ?>
  <?php if ($d['feed']): ?>
    <details><summary class="small">Latest actions</summary>
      <table class="list small">
      <?php foreach ($d['feed'] as $f): $href = $entityLink($f['entity'], $f['entity_id']); ?>
        <tr><td class="nowrap muted"><?= date('H:i', strtotime($f['created_at'])) ?></td>
          <td><?= e(DASH_ACTIONS[$f['action']] ?? ucfirst(str_replace(['_', '.'], ' ', $f['action']))) ?></td>
          <td><?= $href ? '<a href="' . e($href) . '">Open</a>' : '' ?></td></tr>
      <?php endforeach; ?>
      </table>
    </details>
  <?php endif; ?>
<?php break;

case 'team_today': ?>
  <table class="list">
    <thead><tr><th></th><th class="num">Sales</th><th class="num">Collected</th><th class="num">Calls</th><th class="num">Texts</th><th class="num">Swaps</th><th class="num">Tasks</th><th class="num">Actions</th></tr></thead>
  <?php foreach ($d['rows'] as $r): $isMe = $r['id'] === Auth::id(); ?>
    <tr><td><a href="<?= $isMe ? '/' : '/dashboard/staff/' . $r['id'] ?>"><?= e($r['name']) ?></a></td>
      <td class="num"><?= $r['seller'] ? (int) ($r['sales']['members'] ?? 0) . ($r['sales']['trials'] ?? 0 ? ' +' . (int) $r['sales']['trials'] . 't' : '') : '' ?></td>
      <td class="num"><?= ($r['seller'] ? (float) ($r['sales']['taken'] ?? 0) : 0) + $r['paid_in'] > 0 ? money(($r['seller'] ? (float) ($r['sales']['taken'] ?? 0) : 0) + $r['paid_in']) : '' ?></td>
      <td class="num"><?= $r['calls'] ?: '' ?></td>
<td class="num"><?= ($r['texts'] ?? 0) ?: '' ?></td>
      <td class="num"><?= $r['swaps_done'] ?: '' ?></td>
      <td class="num"><?= $r['tasks_done'] ?: '' ?></td>
      <td class="num"><?= $r['total'] ?: '<span class="muted">–</span>' ?></td></tr>
  <?php endforeach; ?>
  </table>
  <p class="small muted">Click a name to see their dashboard.</p>
<?php break;

case 'my_tasks': ?>
  <?php if (!$d['rows']): ?><p class="muted">Nothing assigned to you.</p><?php endif; ?>
  <?php $back = '/'; foreach ($d['rows'] as $t) require APP_ROOT . '/views/tasks/_row.php'; ?>
  <p class="small"><a href="/tasks?who=me">All my tasks</a></p>
<?php break;

case 'boards': ?>
  <?php if (!$d['rows']): ?><p class="muted">No open tasks.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($d['rows'] as $b): ?>
    <tr><td><a href="/tasks?board=<?= e(urlencode($b['board'])) ?>"><?= e($b['board']) ?></a></td>
      <td class="num"><?= (int) $b['open_count'] ?> open</td>
      <td class="num"><?= (int) $b['overdue'] ? '<span class="badge bad">' . (int) $b['overdue'] . ' overdue</span>' : '' ?></td></tr>
  <?php endforeach; ?>
  </table>
<?php break;

case 'unpaid': $sum = $d['summary']; ?>
  <p class="dash-big"><b><?= money($sum['chase']['owed']) ?></b> <span class="muted">on <?= (int) $sum['chase']['n'] ?> invoices need chasing</span></p>
  <table class="list">
  <?php foreach ($d['rows'] as $r): ?>
    <tr><td><?= $r['family_id'] ? $fam($r, 'family_id', 'family') : '—' ?><div class="small muted"><?= e($r['programme'] ?? '') ?></div></td>
      <td class="num"><a href="/invoices/<?= (int) $r['id'] ?>"><?= money((float) $r['total'] - (float) $r['paid_amount']) ?></a></td>
      <td class="num small <?= (int) $r['age_days'] > 30 ? 'bad-text' : 'muted' ?>"><?= (int) $r['age_days'] ?> days</td></tr>
  <?php endforeach; ?>
  </table>
  <p class="small"><a href="/reports/unpaid?group=chase">All unpaid invoices</a></p>
<?php break;

case 'credits': ?>
  <p class="dash-big"><b><?= money($d['sum']) ?></b> <span class="muted">credit on <?= count($d['rows']) ?> account<?= count($d['rows']) === 1 ? '' : 's' ?></span></p>
  <?php if (!$d['rows']): ?><p class="muted">No accounts in credit.</p><?php endif; ?>
  <?php $credRow = function (array $r) use ($fam): string {
      return '<tr><td>' . $fam($r, 'family_id', 'family') . ($r['legacy_id'] ? ' <span class="small muted">CS' . (int) $r['legacy_id'] . '</span>' : '')
          . '<div class="small muted">last change ' . e(fdate(substr((string) $r['last_change'], 0, 10), 'j M Y')) . '</div></td>'
          . '<td class="num"><b>' . money($r['balance']) . '</b></td>'
          . '<td class="num small ' . ((float) $r['owes'] > 0.004 ? 'warn-text' : 'muted') . '">' . ((float) $r['owes'] > 0.004 ? 'owes ' . money($r['owes']) : 'nothing owed') . '</td></tr>';
  }; ?>
  <table class="list">
    <?php foreach (array_slice($d['rows'], 0, 12) as $r) { echo $credRow($r); } ?>
  </table>
  <?php if (count($d['rows']) > 12): ?>
  <details><summary class="small">Show all <?= count($d['rows']) ?></summary>
    <table class="list"><?php foreach (array_slice($d['rows'], 12) as $r) { echo $credRow($r); } ?></table>
  </details>
  <?php endif; ?>
  <?php if ($d['holding']): ?><p class="small warn-text"><?= (int) $d['holding'] ?> paid place<?= $d['holding'] === 1 ? '' : 's' ?> in Holding Credits still to move onto a credit balance.</p><?php endif; ?>
  <p class="small"><a href="/credits">All credits</a> · "owes" = unpaid invoices the credit could go on (use Apply credit on the invoice)</p>
<?php break;

case 'dd_failed': ?>
  <p class="dash-big"><b><?= (int) $d['summary']['n'] ?></b> <span class="muted">open · <?= money($d['summary']['owed']) ?> owed</span></p>
  <?php if (!$d['rows']): ?><p class="muted">No failed Direct Debits to chase.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($d['rows'] as $r): ?>
    <tr><td><?= $r['family_id'] ? $fam($r, 'family_id', 'family') : '—' ?><?= $r['reason'] ? '<div class="small muted">' . e($r['reason']) . '</div>' : '' ?></td>
      <td class="num"><a href="/invoices/<?= (int) $r['invoice_id'] ?>"><?= money($r['owed']) ?></a></td>
      <td class="num small muted">failed <?= fdate($r['failed_on'], 'j M') ?></td></tr>
  <?php endforeach; ?>
  </table>
  <p class="small"><a href="/reports/failed-dd">All failed Direct Debits</a></p>
<?php break;

case 'not_renewing': ?>
<?php $lp = $d['lapse'] ?? null; if ($lp): ?>
  <p class="dash-big"><b><?= (int) $lp['families'] ?></b> <span class="muted">families not coming back for <?= e($lp['next']) ?> (<?= (int) $lp['children'] ?> children)</span></p>
  <p class="small muted">Everyone who had a paid place this term (<?= e($lp['term']) ?>) and has no place in a <?= e($lp['next']) ?> class, whatever their status says now. <?= (int) $lp['still_in'] ?> are still in their class until their last session, <?= (int) $lp['gone'] ?> have already left. Failed trials aren't counted. <?= (int) $d['count'] ?> places are still marked not renewing.</p>
  <table class="list">
  <?php foreach (array_slice($lp['rows'], 0, 100) as $r): ?>
    <tr><td><?= $r['family_id'] ? $fam($r, 'family_id', 'family') : e($r['family']) ?>
        <div class="small muted"><?= e(implode(', ', array_map(fn ($c) => $c['name'], $r['children']))) ?><?= $r['why'] !== '' ? ' · ' . e($r['why']) : '' ?></div></td>
      <td class="small muted nowrap"><?= e(preg_replace('/\s*\/.*/', '', $r['membership_status'])) ?><br><?= $r['when'] ? ($r['still_in'] ? 'last class ' : 'left ') . fdate($r['when'], 'j M') : '' ?></td></tr>
  <?php endforeach; ?>
  </table>
  <?php if ($lp['families'] > 100): ?><p class="small muted">Showing the 100 most recent.</p><?php endif; ?>
<?php else: ?>
  <p class="dash-big"><b><?= (int) $d['count'] ?></b> <span class="muted">places marked not renewing — worth a call to save them</span></p>
  <table class="list">
  <?php foreach ($d['rows'] as $r): ?>
    <tr><td><a href="/children/<?= (int) $r['child_id'] ?>"><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></a>
        <div class="small muted"><?= e($r['programme']) ?><?= $r['not_renewing_reason'] ? ' · ' . e($r['not_renewing_reason']) : '' ?></div></td>
      <td class="small"><?= $r['family_id'] ? $fam($r, 'family_id', 'family') : '' ?></td></tr>
  <?php endforeach; ?>
  </table>
<?php endif; ?>
<?php break;

case 'lapsed': ?>
  <p class="small muted">Lapsed families whose last class ended in the last 90 days, ones not called yet first.</p>
  <?php if (!$d['rows']): ?><p class="muted">None.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($d['rows'] as $r): ?>
    <tr><td><?= $fam($r) ?><div class="small muted"><?= e($r['membership_status']) ?></div></td>
      <td class="small muted nowrap">class ended <?= fdate($r['last_class_end'], 'j M') ?></td>
      <td class="small nowrap <?= $r['last_call'] ? 'muted' : 'bad-text' ?>">called <?= $ago($r['last_call']) ?><?= function_exists('call_fail_badge') ? ' ' . call_fail_badge(call_fail_streak((int) ($r['id'] ?? 0))) : '' ?></td></tr>
  <?php endforeach; ?>
  </table>
  <p class="small"><a href="/reports/lapsed">All lapsed members</a></p>
<?php break;

case 'card_schedules': ?>
  <p class="dash-big"><b><?= count($d['check']) ?></b> <span class="muted">to check · <?= count($d['soon']) ?> due in the next 7 days · <?= (int) $d['total'] ?> RC families (<?= (int) $d['paid_up'] ?> paid up)</span></p>
  <p class="small muted">Recurring Card families pay by card on a day of the month they choose. Set each family's day below, check the payment went through, then record it on the invoice.</p>
  <?php if (!$d['check'] && !$d['soon']): ?><p class="muted">Nothing to check right now.</p><?php endif; ?>
  <table class="list">
  <?php foreach (array_merge($d['check'], $d['soon']) as $r): ?>
    <tr><td><?= $fam($r) ?><div class="small muted"><?= isset($r['day']) ? 'Pays on the ' . rc_ordinal((int) $r['day']) . ' of the month' : 'No payment day set yet' ?></div>
        <form method="post" action="/families/<?= (int) $r['id'] ?>/rc-day" class="inline-form rc-day"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e((string) ($_SERVER['REQUEST_URI'] ?? '/')) ?>">
          <select name="day" aria-label="Card payment day"><option value="0"><?= isset($r['day']) ? 'Clear day' : 'Day…' ?></option><?php for ($i = 1; $i <= 31; $i++): ?><option value="<?= $i ?>" <?= ($r['day'] ?? 0) === $i ? 'selected' : '' ?>><?= rc_ordinal($i) ?></option><?php endfor; ?></select>
          <button class="small"><?= isset($r['day']) ? 'Change' : 'Set day' ?></button></form></td>
      <td class="small nowrap <?= $r['state'] === 'soon' ? 'muted' : 'bad-text' ?>"><?= $r['state'] === 'no_day' ? 'set payment day' : ($r['state'] === 'soon' ? 'due ' : 'check — due ') . fdate($r['due'], 'j M') ?></td>
      <td class="num"><?= $r['invoice_id'] ? '<a class="btn small" href="/invoices/' . (int) $r['invoice_id'] . '">' . money($r['owed']) . ' owed</a>' : '' ?></td></tr>
  <?php endforeach; ?>
  </table>
<?php break;

case 'swaps': ?>
  <?php if (!$d['rows']): ?><p class="muted">No open swap requests.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($d['rows'] as $r): $days = (int) floor((time() - strtotime($r['received_on'])) / 86400); ?>
    <tr><td><a href="/swaps/<?= (int) $r['id'] ?>"><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></a>
        <div class="small muted"><?= e($r['from_class'] ?? '') ?><?= $r['wanted'] ? ' → wants ' . e($r['wanted']) : '' ?></div></td>
      <td class="nowrap"><span class="badge <?= $r['status'] === 'new' ? 'warn' : '' ?>"><?= e(SWAP_STATUSES[$r['status']]) ?></span></td>
      <td class="small nowrap <?= $days > 6 ? 'bad-text' : 'muted' ?>"><?= $days ? $days . ' days' : 'today' ?></td></tr>
  <?php endforeach; ?>
  </table>
  <p class="small"><a href="/swaps">All swap requests</a> · log one from the child's class (Change… → Swap request)</p>
<?php break;

case 'my_sales': $mine = $d['seller'] ? ($d['by'][$d['seller']] ?? ['members' => 0, 'trials' => 0, 'taken' => 0]) : null; ?>
  <?php if ($mine): ?>
    <p class="dash-big"><b><?= (int) $mine['members'] ?></b> <span class="muted">new members · <?= (int) $mine['trials'] ?> trials · <?= money($mine['taken']) ?> taken this week</span></p>
    <?php $myO = $d['o2o'][$d['seller']] ?? null; ?>
    <p class="small"><b>1-1s booked this week:</b> <?= (int) ($myO['n'] ?? 0) ?><?= !empty($myO['value']) ? ' (' . money($myO['value']) . ')' : '' ?><?= !empty($d['o2o_today']['n']) ? ' · today ' . (int) $d['o2o_today']['n'] : '' ?></p>
    <p class="small">Today: <?= (int) ($d['today']['members'] ?? 0) ?> members, <?= (int) ($d['today']['trials'] ?? 0) ?> trials.</p>
  <?php endif; ?>
  <table class="list">
    <thead><tr><th>This week</th><th class="num">Members</th><th class="num">Trials</th><th class="num">Taken</th><th class="num">1-1s</th></tr></thead>
  <?php foreach ($d['by'] as $who => $r): ?>
    <tr class="<?= $who === $d['seller'] ? 'current' : '' ?>"><td><?= e($who) ?></td><td class="num"><?= (int) $r['members'] ?></td><td class="num"><?= (int) $r['trials'] ?></td><td class="num"><?= money($r['taken']) ?></td><td class="num"><?php $o = $d['o2o'][$who] ?? null; ?><?= $o ? (int) $o['n'] . ' <span class="small muted">' . money($o['value']) . '</span>' : '<span class="muted">0</span>' ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$d['by']): ?><tr><td colspan="5" class="muted">No sales logged yet this week.</td></tr><?php endif; ?>
  </table>
  <p class="small"><a class="btn small primary" href="/sales/new">+ Log a sale</a> <a href="/sales">Sales screen</a></p>
<?php break;

case 'links_waiting': ?>
  <?php if (!$d['rows']): ?><p class="muted">No payment links waiting<?= $d['seller'] ? ' for your sales' : '' ?>.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($d['rows'] as $r): $late = $r['link_due_on'] ? $r['link_due_on'] < date('Y-m-d') : $r['sale_date'] < date('Y-m-d', strtotime('-7 days')); ?>
    <tr><td><?= $r['family_id'] ? $fam($r, 'family_id', 'family') : e($r['parent_name'] ?? '') ?><div class="small muted"><?= e($r['child_name'] ?? '') ?> · sold <?= fdate($r['sale_date'], 'j M') ?></div></td>
      <td class="num"><b><?= money($r['owing']) ?></b></td>
      <td class="small nowrap <?= $late ? 'bad-text' : 'muted' ?>"><?= $r['link_due_on'] ? 'due ' . fdate($r['link_due_on'], 'j M') : '' ?><?= $late ? ' overdue' : '' ?></td></tr>
  <?php endforeach; ?>
  </table>
  <p class="small"><a href="/sales#waiting">Mark paid on the Sales screen</a></p>
<?php break;

case 'new_enquiries': ?>
  <p class="dash-big"><b><?= (int) $d['uncalled'] ?></b> <span class="muted">of <?= (int) $d['total'] ?> new enquiries not called yet<?= $d['web_tasks'] ? ' · <a href="/tasks?board=Web+enquiries">' . (int) $d['web_tasks'] . ' web enquiry tasks open</a>' : '' ?></span></p>
  <?php if (!$d['rows']): ?><p class="muted">No new enquiries waiting.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($d['rows'] as $r): ?>
    <tr><td><?= $fam($r) ?><div class="small muted"><?= $r['legacy_id'] ? 'from 6B' : 'came in ' . $ago($r['created_at']) ?></div></td>
      <td class="small nowrap <?= $r['last_call'] ? 'muted' : 'bad-text' ?>"><?= $r['last_call'] ? (int) $r['calls'] . ' call' . ((int) $r['calls'] === 1 ? '' : 's') . ', last ' . $ago($r['last_call']) : 'not called' ?><?= function_exists('call_fail_badge') ? ' ' . call_fail_badge(call_fail_streak((int) ($r['id'] ?? 0))) : '' ?></td>
      <td class="num"><a class="btn small" href="/sales/new?family=<?= (int) $r['id'] ?>">Log sale</a></td></tr>
  <?php endforeach; ?>
  </table>
  <p class="small"><a href="/enquiries/matches">Suggested classes for new enquiries &rarr;</a></p>
<?php break;

case 'hot_leads': ?>
  <?php if (!$d['rows']): ?><p class="muted">No hot leads tagged.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($d['rows'] as $r): ?>
    <tr><td><?= $fam($r) ?><div class="small muted"><?= e($r['membership_status'] ?? '') ?></div></td>
      <td class="small nowrap <?= $r['last_call'] ? 'muted' : 'bad-text' ?>">called <?= $ago($r['last_call']) ?><?= function_exists('call_fail_badge') ? ' ' . call_fail_badge(call_fail_streak((int) ($r['id'] ?? 0))) : '' ?></td>
      <td class="num"><a class="btn small" href="/sales/new?family=<?= (int) $r['id'] ?>">Log sale</a></td></tr>
  <?php endforeach; ?>
  </table>
<?php break;

case 'trialists': ?>
  <p class="small muted">Families on a trial — follow up and convert them to members.</p>
  <?php if (!$d['rows']): ?><p class="muted">No trialists.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($d['rows'] as $r): ?>
    <tr><td><?= $fam($r) ?><div class="small muted"><?= $r['trial_on'] ? 'trial booked ' . fdate($r['trial_on'], 'j M') . ($r['seller'] ? ' by ' . e($r['seller']) : '') : 'trialist' ?></div></td>
      <td class="small nowrap muted">called <?= $ago($r['last_call']) ?><?= function_exists('call_fail_badge') ? ' ' . call_fail_badge(call_fail_streak((int) ($r['id'] ?? 0))) : '' ?></td>
      <td class="num"><a class="btn small primary" href="/sales/new?family=<?= (int) $r['id'] ?>">Convert</a></td></tr>
  <?php endforeach; ?>
  </table>
<?php break;

case 'money': $u = $d['unpaid']; $t = $d['term']; ?>
  <div class="dash-figures">
    <div><b><?= money($d['week']) ?></b><span>recorded in Ops this week</span></div>
    <div><b><?= money($d['month']) ?></b><span>recorded in Ops this month</span></div>
    <div><b><?= money($t['raised']) ?></b><span>invoiced for <?= e($d['term_label']) ?></span></div>
    <div><b><?= $t['raised'] > 0 ? round($t['paid'] / $t['raised'] * 100) . '%' : '—' ?></b><span>of that paid (<?= money($t['paid']) ?>)</span></div>
    <div class="<?= $u['chase']['owed'] > 0 ? 'bad' : '' ?>"><b><?= money($u['chase']['owed']) ?></b><span>needs chasing (<?= (int) $u['chase']['n'] ?>)</span></div>
    <div><b><?= money($u['instalment']['owed']) ?></b><span>awaiting DD instalments</span></div>
    <div class="<?= $d['dd_failed']['n'] ? 'bad' : '' ?>"><b><?= money($d['dd_failed']['owed']) ?></b><span><?= (int) $d['dd_failed']['n'] ?> failed DDs open</span></div>
  </div>
  <p class="small muted">Payments taken in 6B show here once the 6B invoice export has been imported.</p>
<?php break;

case 'members': ?>
  <div class="dash-figures">
    <div><b><?= number_format($d['places']) ?></b><span>class places filled (<?= number_format($d['children']) ?> children)</span></div>
    <div><b><?= $d['fill'] !== null ? $d['fill'] . '%' : '—' ?></b><span>full across <?= (int) $d['classes'] ?> live classes</span></div>
    <div><b><?= number_format($d['spaces']) ?></b><span>spaces left · <?= (int) $d['full'] ?> classes full</span></div>
    <div><b><?= (int) $d['new_this_month'] ?></b><span>new members sold this month</span></div>
    <?php if (isset($d['not_back'])): ?><div class="<?= $d['not_back'] ? 'warn' : '' ?>"><b><?= (int) $d['not_back'] ?></b><span>families not coming back next term</span></div>
    <?php else: ?><div class="<?= $d['not_renewing'] ? 'warn' : '' ?>"><b><?= (int) $d['not_renewing'] ?></b><span>places not renewing</span></div><?php endif; ?>
  </div>
  <p class="small"><a href="/classes?status=live">Classes</a></p>
<?php break;

case 'sales_overview': ?>
  <table class="list">
    <thead><tr><th></th><th class="num">Week members</th><th class="num">Trials</th><th class="num">Taken</th><th class="num">Week 1-1s</th><th class="num"><?= date('F') ?> members</th><th class="num">Taken</th><th class="num"><?= date('F') ?> 1-1s</th></tr></thead>
  <?php foreach ($d['rows'] as $who => $r): ?>
    <tr><td><a href="/sales?seller=<?= e(urlencode($who)) ?>"><?= e($who) ?></a></td>
      <td class="num"><b><?= (int) ($r['week']['members'] ?? 0) ?></b></td><td class="num"><?= (int) ($r['week']['trials'] ?? 0) ?></td>
      <td class="num"><?= money($r['week']['taken'] ?? 0) ?></td>
      <td class="num"><?= !empty($r['o2o_week']) ? (int) $r['o2o_week']['n'] . ' <span class="small muted">' . money($r['o2o_week']['value']) . '</span>' : '<span class="muted">0</span>' ?></td>
      <td class="num"><b><?= (int) ($r['month']['members'] ?? 0) ?></b></td><td class="num"><?= money($r['month']['taken'] ?? 0) ?></td>
      <td class="num"><?= !empty($r['o2o_month']) ? (int) $r['o2o_month']['n'] . ' <span class="small muted">' . money($r['o2o_month']['value']) . '</span>' : '<span class="muted">0</span>' ?></td></tr>
  <?php endforeach; ?>
  </table>
  <p class="small"><a href="/sales">Sales screen</a></p>
<?php break;

case 'wages': $over = $d['max'] !== '' && $d['week'] > (float) $d['max']; ?>
  <div class="dash-figures">
    <div class="<?= $over ? 'bad' : '' ?>"><b><?= money($d['week']) ?></b><span>this week (<?= (int) $d['sessions'] ?> sessions)<?= $d['min'] !== '' || $d['max'] !== '' ? ' · budget ' . money($d['min'] ?: 0) . '–' . money($d['max'] ?: 0) : '' ?></span></div>
    <div><b><?= money($d['term']) ?></b><span><?= e($d['term_label']) ?> so far, as rota'd</span></div>
  </div>
  <?php if ($d['missing']): ?><p class="small bad-text"><?= (int) $d['missing'] ?> shifts this week have no pay rate.</p><?php endif; ?>
  <p class="small"><a href="/wages">Wage bill</a> · <a href="/rota">Rota</a></p>
<?php break;

case 'todays_classes': ?>
  <?php if (!$d['rows']): ?><p class="muted">No live classes found for today.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($d['rows'] as $c): ?>
    <tr><td><a href="/classes/<?= (int) $c['id'] ?>"><?= e($c['name']) ?></a></td><td class="num"><?= (int) $c['enrolled'] ?> enrolled</td>
      <td class="num"><?= $c['taken'] ? '<span class="badge good">Register taken</span>' : '<a class="btn small" href="/classes/' . (int) $c['id'] . '/register">Take register</a>' ?></td></tr>
  <?php endforeach; ?>
  </table>
<?php break;

case 'absences': ?>
  <?php if (!$d['rows']): ?><p class="muted">Nobody has missed <?= ABSENCE_RUN ?> sessions in a row.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($d['rows'] as $a): ?>
    <tr><td><a href="/children/<?= (int) $a['child_id'] ?>"><?= e(trim($a['first_name'] . ' ' . $a['last_name'])) ?></a><div class="small muted"><?= e($a['class_name']) ?></div></td>
      <td class="nowrap"><span class="badge <?= $a['missed'] >= 3 ? 'bad' : 'warn' ?>">Missed <?= (int) $a['missed'] ?></span></td>
      <td class="small"><?= $a['family_id'] ? '<a href="/families/' . (int) $a['family_id'] . '">' . e($a['family']) . '</a>' : '' ?></td></tr>
  <?php endforeach; ?>
  </table>
  <p class="small"><a href="/reports/attendance">Attendance alerts</a></p>
<?php break;

case 'registers': ?>
<?php if (!$d['rows']): ?><p class="muted">All registers are in.</p><?php endif; ?>
<table class="list">
<?php foreach (array_slice($d['rows'], 0, 10) as $r): ?>
<tr><td><a href="/classes/<?= (int) $r['id'] ?>/register?date=<?= e($r['date']) ?>"><?= e($r['name']) ?></a><?php if ($r['coaches']): ?><div class="small muted"><?= e($r['coaches']) ?></div><?php endif; ?></td>
<td class="nowrap small"><?= e(fdate($r['date'], 'D j M')) ?></td></tr>
<?php endforeach; ?>
</table>
<p class="small"><a href="/registers/missing"><?= count($d['rows']) > 10 ? 'All ' . count($d['rows']) . ' missing registers' : 'Registers to chase' ?></a></p>
<?php break;


case 'birthdays': ?>
  <?php if (!$d['rows']): ?><p class="muted">None coming up.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($d['rows'] as $b): ?>
    <tr><td><a href="/children/<?= (int) $b['id'] ?>"><?= e(trim($b['first_name'] . ' ' . $b['last_name'])) ?></a> <span class="muted small">turns <?= (int) $b['turning'] ?></span></td>
      <td class="num"><?= $b['in_days'] === 0 ? '<span class="badge good">Today</span>' : fdate($b['next'], 'D j M') ?></td></tr>
  <?php endforeach; ?>
  </table>
<?php break;

case 'at_risk': case 'lead_speed': case 'forecast': require APP_ROOT . '/views/mydash/_ap_panel.php'; break;

case 'coach_requests': ?>
  <?php if (!$d['rows']): ?><p class="muted">Nothing waiting from the coaches.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($d['rows'] as $r): $days = (int) floor((time() - strtotime((string) $r['asked'])) / 86400); ?>
    <tr><td><span class="badge <?= $r['kind'] === 'Cover' ? '' : 'warn' ?>"><?= e($r['kind']) ?></span></td>
      <td><a href="<?= e($r['href']) ?>"><?= e($r['coach'] ?: 'A coach') ?></a><div class="small muted"><?= e($r['what']) ?></div></td>
      <td class="small nowrap <?= $days > 2 ? 'bad-text' : 'muted' ?>"><?= $days ? $days . ' day' . ($days === 1 ? '' : 's') : 'today' ?></td></tr>
  <?php endforeach; ?>
  </table>
  <p class="small"><a href="/one2one">1-1 requests</a> · <a href="/staff/leave">Holiday requests</a> · <a href="/rota">Cover offers on the rota</a></p>
<?php break;

case 'kit': ?>
  <?php if (!$d['rows']): ?><p class="muted">Nothing waiting to be collected.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($d['rows'] as $k): ?>
    <tr><td><a href="/families/<?= (int) $k['family_id'] ?>#kit"><?= e($k['family']) ?></a><div class="small"><?= e($k['product']) ?><?= $k['size'] !== '' ? ' · ' . e($k['size']) : '' ?></div></td>
      <td class="num small muted">ready <?= fdate($k['ready_at'], 'j M') ?></td></tr>
  <?php endforeach; ?>
  </table>
<?php break;
endswitch; ?>
</section>
<?php endforeach; ?>
</div>
