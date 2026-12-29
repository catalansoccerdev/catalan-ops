<?php require __DIR__ . '/_tabs.php'; ?>
<?php
/* Reports → Recruitment (29 Dec 2026, controllers/recruitment.php): who joined a term, trials, and who stayed. */
$pct = fn (int $x, int $of): string => $of > 0 ? round(100 * $x / $of) . '%' : '–';
$nJoin = count($joiners);
$nNew = (int) ($kinds['new'] ?? 0);
$nRet = (int) ($kinds['returning'] ?? 0);
$ends = ['renewed' => 0, 'not_renewed' => 0, 'left_during' => 0];
$stillIn = 0;
$onNew = 0;
foreach ($joiners as $r) {
    $ends[$r['end']]++;
    $stillIn += $r['still_in'] ? 1 : 0;
    $onNew += $r['on_new_list'] ? 1 : 0;
}
$fAtt = count(array_filter($trials, fn ($r) => $r['failed_list'] === 'attended'));
$fNo = count(array_filter($trials, fn ($r) => $r['failed_list'] === 'noshow'));
$fOther = (int) ($trialOut['failed'] ?? 0) - $fAtt - $fNo;
$bulkTxt = implode(', ', array_map(fn ($d) => fdate($d, 'j M'), $d['bulk_days']));
$nTrials = count($trials);
$tJoined = (int) ($trialOut['joined'] ?? 0);
$tFailed = (int) ($trialOut['failed'] ?? 0);
$tOpen = (int) ($trialOut['open'] ?? 0);
$nextLabel = $d['next'][2];
$groupTable = function (string $title, array $g, string $first) use ($pct, $d): string {
    if (!$g) {
        return '';
    }
    $h = '<section class="card"><h2>' . e($title) . '</h2><table class="list small"><tr><th>' . e($first) . '</th><th class="num">Joined</th>'
        . ($d['next_exists'] ? '<th class="num">In ' . e($d['next'][2]) . '</th>' : '') . '<th class="num">Didn\'t renew</th><th class="num">Left during term</th></tr>';
    foreach ($g as $k => $v) {
        if (!$v) {
            continue;
        }
        $h .= '<tr><td>' . e((string) $k) . '</td><td class="num"><b>' . $v['n'] . '</b></td>'
            . ($d['next_exists'] ? '<td class="num">' . $v['renewed'] . ' <span class="muted">' . $pct($v['renewed'], $v['n']) . '</span></td>' : '')
            . '<td class="num">' . ($v['not_renewed'] ?: '') . '</td><td class="num">' . ($v['left_during'] ?: '') . '</td></tr>';
    }
    return $h . '</table></section>';
};
$trialRows = array_filter($trials, fn ($r) => true);
usort($trialRows, fn ($a, $b) => strcmp((string) $b['trial_on'], (string) $a['trial_on']));
$leftRows = array_filter($joiners, fn ($r) => $r['end'] !== 'renewed');
usort($leftRows, fn ($a, $b) => [$a['end'] !== 'left_during', (string) $b['left_on']] <=> [$b['end'] !== 'left_during', (string) $a['left_on']]);
$endLabel = ['renewed' => 'In ' . $nextLabel, 'not_renewed' => 'Finished the term, didn\'t renew', 'left_during' => 'Left during the term'];
$trialLabel = ['joined' => 'Joined', 'failed' => 'Failed trial', 'open' => 'No outcome yet'];
$listLabel = ['new' => 'New Members', 'failed_attended' => 'Failed trial, attended', 'failed_noshow' => 'Failed trial, didn\'t attend', 'lapsed' => 'Lapsed Members (hard, medium, soft)', 'paid_lapse' => 'Paid Lapse'];
?>
<h1>Recruitment: <?= e($term[2]) ?></h1>
<form method="get" class="filters">
  <label>Term <select name="term"><?php foreach ($terms as $start => $t): ?><option value="<?= e($start) ?>" <?= $start === $term[0] ? 'selected' : '' ?>><?= e($t[2]) ?></option><?php endforeach; ?></select></label>
  <button>Show</button>
  <a class="btn small" href="/reports/recruitment/csv?term=<?= e($term[0]) ?>">Download CSV</a>
</form>
<p class="muted small">
  Children with a place in <?= e($term[2]) ?>'s <?= (int) $d['classes'] ?> weekly classes, or a trial on the sales tracker for this term.
  <b>New</b> = their first ever paid place (nothing in an earlier class in Ops or on their 6B class list). <b>Returning</b> = had a paid place before, but not in <?= e($d['prev'][2]) ?>.
  Trials come from trial places in the classes, trials on the sales tracker and 6B's failed trial lists; a trial place turned into a paid place counts as joined (6B didn't keep which members trialled first, so trials before Ops are only the failed ones).
  <b>Didn't renew</b> = finished the term (or left in its last three weeks, from <?= e(fdate($d['cutoff'], 'j M')) ?>) and isn't in a <?= e($nextLabel) ?> class. <b>Left during the term</b> = left before that.
  <?php if ($bulkTxt): ?>Join dates of <?= e($bulkTxt) ?> are 6B import days, so children with only that date joined on or before it.<?php endif; ?>
  <?php if (!$d['next_exists']): ?><?= e($nextLabel) ?>'s classes aren't set up yet, so "not back" can't be worked out.<?php endif; ?>
</p>

<div class="stats">
  <div class="stat"><b><?= $nJoin ?></b><span>joined in <?= e($term[2]) ?> (<?= $nNew ?> new, <?= $nRet ?> returning) · <?= (int) $families ?> families</span></div>
  <div class="stat"><b><?= $nTrials ?></b><span>trialists · <?= $tJoined ?> joined (<?= $pct($tJoined, $nTrials) ?>)</span></div>
  <div class="stat"><b class="<?= $tFailed ? 'bad-text' : '' ?>"><?= $tFailed ?></b><span>failed trials<?= $fAtt + $fNo ? ' (' . $fAtt . ' came and didn\'t join, ' . $fNo . ' didn\'t turn up' . ($fOther > 0 ? ', ' . $fOther . ' marked in Ops' : '') . ')' : '' ?><?= $tOpen ? ' · ' . $tOpen . ' with no outcome yet' : '' ?></span></div>
  <?php if ($d['next_exists']): ?><div class="stat"><b><?= $ends['renewed'] ?></b><span>of the joiners are in <?= e($nextLabel) ?> (<?= $pct($ends['renewed'], $nJoin) ?>)</span></div><?php endif; ?>
  <div class="stat"><b class="<?= $ends['not_renewed'] + $ends['left_during'] ? 'bad-text' : '' ?>"><?= $ends['not_renewed'] + $ends['left_during'] ?></b><span>joined but lapsed: <?= $ends['left_during'] ?> left during the term, <?= $ends['not_renewed'] ?> finished it and didn't renew<?= $stillIn ? ' (' . $stillIn . ' still marked in class)' : '' ?></span></div>
  <div class="stat"><b><?= (int) ($kinds['continuing'] ?? 0) ?></b><span>carried on from <?= e($d['prev'][2]) ?> (for scale)</span></div>
</div>

<div class="grid2">
  <?= $groupTable('By month they joined', $byMonth, 'Month') ?>
  <?= $groupTable('Where they came from', $bySource, 'Came from') ?>
</div>
<div class="grid2">
  <?= $groupTable('Who sold it', $bySeller, 'Sold by') ?>
  <?= $groupTable('By age group', $byGroup, 'Age group') ?>
</div>
<div class="grid2">
  <?= $groupTable('By day', $byDay, 'Day') ?>
  <section class="card">
    <h2>Sales tracker, <?= e(fdate($term[0], 'j M')) ?>–<?= e(fdate($term[1], 'j M Y')) ?></h2>
    <table class="list small">
      <tr><td>Member sales</td><td class="num"><?= (int) $saleCounts['converted'] ?></td></tr>
      <tr><td>Trials booked</td><td class="num"><?= (int) $saleCounts['trial'] ?></td></tr>
      <tr><td>Failed trials logged</td><td class="num"><?= (int) $saleCounts['failed_trial'] ?></td></tr>
      <tr><td>Lost</td><td class="num"><?= (int) $saleCounts['lost'] ?></td></tr>
    </table>
    <p class="muted small">Every sale logged in those dates, whichever term it was for. The figures above count children by their class places instead, so they won't match exactly (a sale can cover two children, or be for next term).</p>
    <?php if (array_filter($d['lists'], fn ($l) => $l['n'])): ?>
      <h2>6B's lists for <?= e($term[2]) ?></h2>
      <table class="list small">
        <?php foreach ($d['lists'] as $k => $l): if (!$l['names']) { continue; } ?>
          <tr><td><?= e($listLabel[$k]) ?></td><td class="num"><?= (int) $l['n'] ?></td></tr>
        <?php endforeach; ?>
      </table>
      <p class="muted small"><?= $onNew ?> of the <?= $nJoin ?> joiners above are on 6B's New Members list<?= $d['new_list_missing'] ? '; ' . count($d['new_list_missing']) . ' children on that list never had a place in a ' . e($term[2]) . ' class' : '' ?>.</p>
    <?php endif; ?>
  </section>
</div>

<section class="card">
  <h2>Trialists (<?= $nTrials ?>)</h2>
  <?php if (!$trialRows): ?><p class="muted">No trials found for this term.</p><?php else: ?>
  <details><summary>Show all <?= $nTrials ?></summary>
  <table class="list small">
    <tr><th>Child</th><th>Family</th><th>Class</th><th>Trial</th><th>Outcome</th><th>Sold by</th></tr>
    <?php foreach ($trialRows as $r): ?>
      <tr><td><a href="/children/<?= (int) $r['child_id'] ?>"><?= e($r['name']) ?></a></td>
        <td><?php if ($r['family_id']): ?><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family']) ?></a><?php endif; ?></td>
        <td class="small"><?= e($r['class']) ?></td><td><?= $r['trial_on'] ? e(fdate($r['trial_on'], 'j M')) : '' ?></td>
        <td class="<?= $r['trial_outcome'] === 'failed' ? 'bad-text' : ($r['trial_outcome'] === 'joined' ? 'good-text' : 'muted') ?>"><?= e($r['failed_list'] === 'noshow' ? 'Failed trial, didn\'t attend' : ($r['failed_list'] === 'attended' ? 'Failed trial, attended' : ($trialLabel[$r['trial_outcome']] ?? ''))) ?></td>
        <td><?= e($r['seller']) ?></td></tr>
    <?php endforeach; ?>
  </table>
  </details>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Joined in <?= e($term[2]) ?> but lapsed (<?= count($leftRows) ?>)</h2>
  <?php if (!$leftRows): ?><p class="muted">Everyone who joined is still with us.</p><?php else: ?>
  <details><summary>Show all <?= count($leftRows) ?></summary>
  <table class="list small">
    <tr><th>Child</th><th>Family</th><th>Class</th><th>Joined</th><th></th><th>Left</th><th>Reason</th></tr>
    <?php foreach ($leftRows as $r): ?>
      <tr><td><a href="/children/<?= (int) $r['child_id'] ?>"><?= e($r['name']) ?></a> <span class="muted small"><?= $r['kind'] === 'returning' ? 'returning' : '' ?></span></td>
        <td><?php if ($r['family_id']): ?><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family']) ?></a><?php endif; ?></td>
        <td class="small"><?= e($r['class']) ?></td><td><?= $r['joined'] ? ($r['joined_before'] ? 'by ' : '') . e(fdate($r['joined'], 'j M')) : '' ?></td>
        <td><?= e($endLabel[$r['end']] ?? '') ?></td><td><?= $r['left_on'] ? e(fdate($r['left_on'], 'j M')) : '' ?></td><td class="small"><?= e($r['left_why']) ?></td></tr>
    <?php endforeach; ?>
  </table>
  </details>
  <?php endif; ?>
</section>
