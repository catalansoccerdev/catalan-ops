<?php require __DIR__ . '/_tabs.php'; ?>
<?php
/* Reports → Sales funnel (23 Dec 2026, controllers/salesfunnel.php). */
$pct = fn (int $x, int $of): string => $of > 0 ? round(100 * $x / $of) . '%' : '–';
$hrs = function (?float $h): string {
    if ($h === null) {
        return '–';
    }
    return $h < 1 ? round($h * 60) . ' min' : ($h < 48 ? round($h, 1) . ' h' : round($h / 24, 1) . ' days');
};
$days = fn (?float $d): string => $d === null ? '–' : round($d) . ' day' . (round($d) == 1 ? '' : 's');
$group = function (string $title, array $groups, string $first) use ($pct, $hrs, $days) {
    if (!$groups) {
        return '';
    }
    $h = '<section class="card"><h2>' . e($title) . '</h2><table class="list small"><tr><th>' . e($first) . '</th><th class="num">Enquired</th><th class="num">Contacted</th>'
        . '<th class="num">Trial / booked</th><th class="num">Member</th><th class="num">Lost</th><th class="num">First call</th><th class="num">To member</th></tr>';
    foreach ($groups as $k => $g) {
        $h .= '<tr><td>' . e((string) $k) . '</td><td class="num">' . $g['n'] . '</td>'
            . '<td class="num">' . $g['contacted'] . ' <span class="muted">' . $pct($g['contacted'], $g['n']) . '</span></td>'
            . '<td class="num">' . $g['trial'] . ' <span class="muted">' . $pct($g['trial'], $g['n']) . '</span></td>'
            . '<td class="num"><b>' . $g['member'] . '</b> <span class="muted">' . $pct($g['member'], $g['n']) . '</span></td>'
            . '<td class="num">' . ($g['lost'] ?: '') . '</td><td class="num">' . $hrs($g['hours']) . '</td><td class="num">' . $days($g['days']) . '</td></tr>';
    }
    return $h . '</table></section>';
};
$max = max(1, $all['n']);
?>
<h1>Sales funnel</h1>
<form method="get" class="filters">
  <label>From <input type="date" name="from" value="<?= e($from) ?>"></label>
  <label>To <input type="date" name="to" value="<?= e($to) ?>"></label>
  <button>Show</button>
  <a class="btn small" href="/reports/funnel/csv?from=<?= e($from) ?>&amp;to=<?= e($to) ?>">Download CSV</a>
</form>
<p class="muted small">New families who got in touch about classes between <?= e(fdate($from)) ?> and <?= e(fdate($to)) ?>: a website form, a Meta ad, an online booking, or a sale logged from a call, walk-in or referral. Families who already had a paid place when they got in touch, and camp enquiries, aren't counted.
  <b>Contacted</b> = a call logged (the automatic text is counted separately); <b>handled by</b> = the seller on their sale, else whoever made the first call. "First contact" and "to member" are the middle (median) times.</p>

<section class="card">
  <h2>From enquiry to member</h2>
  <div class="sf-funnel">
    <?php foreach (['n' => 'Enquired', 'contacted' => 'Contacted', 'trial' => 'Trial / booked', 'member' => 'Member'] as $k => $label): $v = (int) $all[$k]; ?>
      <div class="sf-step"><span class="sf-label"><?= e($label) ?></span><span class="sf-bar" style="width:<?= max(1, round(100 * $v / $max)) ?>%"><?= $v ?></span><span class="sf-pct"><?= $k === 'n' ? '' : $pct($v, $all['n']) ?></span></div>
    <?php endforeach; ?>
  </div>
  <p class="small"><?= (int) $all['texted'] ?> got the automatic text · first call in <b><?= $hrs($all['hours']) ?></b> (median) · enquiry to member in <b><?= $days($all['days']) ?></b> (median) · <?= (int) $all['lost'] ?> marked lost or failed trial · <?= count($open) ?> still open.</p>
</section>

<?= $group('Where they came from', $bySource, 'Came from') ?>
<?= $group('Who handled them', $bySeller, 'Handled by') ?>
<?= $group('By month they got in touch', $byMonth, 'Month') ?>

<?php if ($trials): ?>
<section class="card">
  <h2>Trials on the sales tracker in this period</h2>
  <table class="list small">
    <tr><th>Seller</th><th class="num">Trials</th><th class="num">Became members</th><th class="num">Failed trial</th><th class="num">Still open</th></tr>
    <?php foreach ($trials as $who => $t): ?>
      <tr><td><?= e((string) $who) ?></td><td class="num"><?= $t['trials'] ?></td><td class="num"><b><?= $t['members'] ?></b> <span class="muted"><?= $pct($t['members'], $t['trials']) ?></span></td>
        <td class="num"><?= $t['failed'] ?: '' ?></td><td class="num"><?= $t['open'] ?: '' ?></td></tr>
    <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>

<section class="card">
  <details>
    <summary><b>Still open: enquired but not a member or lost yet (<?= count($open) ?>)</b></summary>
    <table class="list small">
      <tr><th>Got in touch</th><th>Family</th><th>Came from</th><th>Handled by</th><th>Stage</th><th>First call</th><th class="num">Calls</th></tr>
      <?php foreach ($open as $r): ?>
        <tr><td><?= e(fdate($r['at'], 'D j M')) ?></td><td><a href="/families/<?= (int) $r['family_id'] ?>"><?= e((string) $r['name']) ?></a><?= $r['cs'] ? ' <span class="muted">CS' . (int) $r['cs'] . '</span>' : '' ?></td>
          <td><?= e($r['source']) ?></td><td><?= e($r['seller']) ?></td><td><?= e(SF_STAGES[$r['stage']]) ?></td>
          <td><?= $r['hours_to_contact'] !== null ? e(fdate($r['contacted'], 'j M H:i')) : ($r['contacted'] ? '<span class="muted">no call logged</span>' : '<span class="badge bad">not called</span>') ?><?= !empty($r['texted']) ? ' <span class="muted">· texted</span>' : '' ?></td><td class="num"><?= (int) $r['calls'] ?></td></tr>
      <?php endforeach; ?>
    </table>
  </details>
</section>
