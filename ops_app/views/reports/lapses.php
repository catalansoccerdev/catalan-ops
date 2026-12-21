<?php require __DIR__ . '/_tabs.php'; ?>
<?php
$live = array_values(array_filter($rows, fn($r) => $r['state'] !== 'cancelled'));
$booked = array_filter($live, fn($r) => $r['state'] === 'booked');
$done = array_filter($live, fn($r) => $r['state'] === 'done');
$cancelled = array_filter($rows, fn($r) => $r['state'] === 'cancelled');
$kidCount = array_sum(array_map(fn($r) => count($r['kids']), $live));
$tally = function (callable $keys) use ($live): array {
    $t = [];
    foreach ($live as $r) { foreach ((array) $keys($r) as $k) { $k = (string) $k !== '' ? (string) $k : '—'; $t[$k] = ($t[$k] ?? 0) + 1; } }
    arsort($t);
    return $t;
};
$byDate = []; foreach ($live as $r) { $byDate[$r['effective_on']] = ($byDate[$r['effective_on']] ?? 0) + 1; } ksort($byDate);
$byReason = $tally(fn($r) => $r['reason'] ?: 'No reason given');
$byLevel = []; foreach ($live as $r) { foreach ($r['kids'] as $k) { $byLevel[$k['level']] = ($byLevel[$k['level']] ?? 0) + 1; } } arsort($byLevel);
$byClass = []; foreach ($live as $r) { foreach ($r['kids'] as $k) { foreach ($k['from'] ?: ['Not in a live class'] as $c) { $byClass[$c] = ($byClass[$c] ?? 0) + 1; } } } arsort($byClass);
$stateBadge = ['booked' => '<span class="badge warn">To happen</span>', 'done' => '<span class="badge neutral">Lapsed</span>', 'cancelled' => '<span class="badge">Cancelled · renewing</span>'];
?>
<h1>Lapses this term</h1>
<p class="muted small">Every lapse booked in the period, including ones that only take effect later (e.g. at the end of term). They move into the Lapsed Members classes on their date; until then they're counted here.</p>
<form method="get" class="filters"><label>Booked from <input type="date" name="from" value="<?= e($from) ?>"></label><label>to <input type="date" name="to" value="<?= e($to) ?>"></label><button>Update</button></form>
<div class="stats">
  <div class="stat"><b><?= count($live) ?></b><span>Families lapsing (<?= $kidCount ?> children)</span></div>
  <div class="stat"><b><?= count($booked) ?></b><span>Still to happen<?= $booked ? ' · next ' . e(fdate(min(array_column($booked, 'effective_on')), 'j M')) : '' ?></span></div>
  <div class="stat"><b><?= count($done) ?></b><span>Already lapsed</span></div>
  <div class="stat <?= $cancelled ? '' : 'quiet' ?>"><b><?= count($cancelled) ?></b><span>Cancelled (renewing after all)</span></div>
</div>
<?php if ($live): ?>
<div class="grid2">
  <section class="card"><h2>By date it takes effect</h2><table class="list"><?php foreach ($byDate as $d => $n): ?><tr><td><?= e(fdate($d, 'D j M Y')) ?><?= $d > date('Y-m-d') ? ' <span class="badge warn">to happen</span>' : '' ?></td><td class="num"><b><?= $n ?></b></td></tr><?php endforeach; ?></table></section>
  <section class="card"><h2>By reason</h2><table class="list"><?php foreach ($byReason as $k => $n): ?><tr><td><?= e($k) ?></td><td class="num"><b><?= $n ?></b></td></tr><?php endforeach; ?></table></section>
  <section class="card"><h2>By Lapsed Members class</h2><table class="list"><?php foreach ($byLevel as $k => $n): ?><tr><td><?= e($k) ?></td><td class="num"><b><?= $n ?></b> <span class="small muted">children</span></td></tr><?php endforeach; ?></table></section>
  <section class="card"><h2>By class they're leaving</h2><table class="list"><?php foreach (array_slice($byClass, 0, 25, true) as $k => $n): ?><tr><td class="small"><?= e($k) ?></td><td class="num"><b><?= $n ?></b></td></tr><?php endforeach; ?></table></section>
</div>
<?php endif; ?>
<?php $nrRows = function_exists('nr_report_rows') ? nr_report_rows() : []; ?>
<section class="card" id="not-renewing">
  <div class="card-head"><h2>Children not renewing this term</h2><span class="badge warn"><?= count($nrRows) ?></span></div>
  <p class="small muted">Marked not renewing child by child. They stay in their class and in this term's numbers until their last session, then come off it automatically.</p>
  <?php if (!$nrRows): ?><p class="muted small">None.</p><?php else: ?>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Child</th><th>Family</th><th>Class</th><th>Last session</th><th>Then</th><th>Reason</th></tr></thead>
    <tbody>
    <?php foreach ($nrRows as $n): ?>
      <tr><td><a href="/children/<?= (int) $n['child_id'] ?>"><?= e(trim($n['first_name'] . ' ' . $n['last_name'])) ?></a></td>
        <td><a href="/families/<?= (int) $n['family_id'] ?>"><?= e((string) $n['family']) ?></a></td>
        <td class="small"><?= e($n['programme']) ?></td><td class="nowrap"><?= e(fdate($n['last_session'])) ?></td>
        <td class="small"><?= $n['lapse_to'] ? '→ ' . e($n['lapse_to']) : ($n['already_in'] ? 'Already in ' . e($n['already_in']) : '<span class="muted">Not moving</span>') ?></td>
        <td class="small"><?= e((string) $n['not_renewing_reason']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<section class="card">
  <h2>All lapses</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Family</th><th>Children</th><th>Takes effect</th><th>State</th><th>Reason</th><th>Booked</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr class="<?= $r['state'] === 'cancelled' ? 'row-left' : '' ?>"><td><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family_name']) ?></a><?= $r['legacy_id'] ? ' <span class="small muted">CS' . (int) $r['legacy_id'] . '</span>' : '' ?></td>
        <td class="small"><?php foreach ($r['kids'] as $k): ?><div><b><?= e($k['name']) ?></b><?= $k['from'] ? ' · ' . e(implode(', ', $k['from'])) : '' ?><?= $k['to'] !== '' ? ' → ' . e($k['to']) : '' ?></div><?php endforeach; ?></td>
        <td class="nowrap"><?= e(fdate($r['effective_on'])) ?></td><td><?= $stateBadge[$r['state']] ?></td>
        <td class="small"><?= e((string) $r['reason']) ?></td><td class="small nowrap"><?= e(fdate($r['created_at'])) ?><?= $r['booked_by'] ? '<br><span class="muted">' . e($r['booked_by']) . '</span>' : '' ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">No lapses booked in this period.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
