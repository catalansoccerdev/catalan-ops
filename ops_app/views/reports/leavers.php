<?php require __DIR__ . '/_tabs.php'; ?>
<?php
/* Reports → Leavers (23 Dec 2026, controllers/leavereasons.php): why families leave, wherever the reason came from. */
$n = count($rows);
$pct = fn (int $x, int $of): string => $of > 0 ? round(100 * $x / $of) . '%' : '';
$bar = fn (int $x, int $max): string => '<span class="lr-bar" style="width:' . ($max > 0 ? max(2, round(120 * $x / $max)) : 0) . 'px"></span>';
$fromLabel = ['recorded' => 'Recorded in Ops', 'request' => 'Parent account', 'class' => 'Class place note', 'none' => 'Nothing recorded'];
$noReason = count(array_filter($rows, fn ($r) => in_array($r['key'], ['unknown'], true) || $r['from'] === 'none'));
$table = function (string $title, array $counts, array $sizes = [], int $limit = 12) use ($n, $pct, $bar) {
    if (!$counts) {
        return '';
    }
    $max = max($counts);
    $h = '<section class="card"><h2>' . e($title) . '</h2><table class="list small"><tr><th></th><th class="num">Leavers</th>' . ($sizes ? '<th class="num">Children</th><th class="num">Share left</th>' : '<th class="num">Share</th>') . '<th></th></tr>';
    foreach (array_slice($counts, 0, $limit, true) as $k => $v) {
        $of = $sizes[$k] ?? 0;
        $h .= '<tr><td>' . e((string) $k) . '</td><td class="num">' . (int) $v . '</td>'
            . ($sizes ? '<td class="num muted">' . ($of ?: '') . '</td><td class="num">' . ($of ? $pct((int) $v, (int) $of) : '') . '</td>' : '<td class="num">' . $pct((int) $v, $n) . '</td>')
            . '<td>' . $bar((int) $v, $max) . '</td></tr>';
    }
    if (count($counts) > $limit) {
        $h .= '<tr><td colspan="5" class="muted">and ' . (count($counts) - $limit) . ' more</td></tr>';
    }
    return $h . '</table></section>';
};
$reasonCounts = [];
foreach ($byReason as $k => $v) {
    $reasonCounts[lr_label((string) $k)] = $v;
}
$toldCounts = [];
foreach ($byTold as $k => $v) {
    $toldCounts[LR_TOLD[$k] ?? $k] = $v;
}
?>
<h1>Why families leave: after <?= e($term[2]) ?></h1>
<form method="get" class="filters">
  <label>Term <select name="term"><?php foreach ($terms as $start => $t): ?><option value="<?= e($start) ?>" <?= $start === $term[0] ? 'selected' : '' ?>><?= e($t[2]) ?></option><?php endforeach; ?></select></label>
  <label class="inline"><input type="checkbox" name="all" value="1" <?= $all ? 'checked' : '' ?>> Include failed trials and joined by mistake</label>
  <button>Show</button>
  <a class="btn small" href="/reports/leavers/csv?term=<?= e($term[0]) ?><?= $all ? '&amp;all=1' : '' ?>">Download CSV</a>
</form>
<p class="muted small">
  <?php if ($nextExists): ?>Children with a place in <?= e($term[2]) ?> who aren't in a <?= e($next[2] ?? 'next term') ?> class.<?php else: ?><?= e($next[2] ?? 'Next term') ?>'s classes aren't set up yet, so this lists children who've left or are marked not renewing so far.<?php endif; ?>
  Each child's reason comes from what was recorded in Ops (the lapse form, Not renewing, Remove from class, or added below), else their parent account Leaving request, else the note on their class place (including "marked in 6B").
</p>

<div class="stats">
  <div class="stat"><b><?= $n ?></b><span>children leaving<?= !empty($classSize['all']) ? ' (' . $pct($n, (int) $classSize['all']) . ' of ' . (int) $classSize['all'] . ')' : '' ?></span></div>
  <div class="stat"><b><?= (int) $families ?></b><span>families</span></div>
  <div class="stat"><b><?= $reasonCounts ? e((string) array_key_first(array_diff_key($reasonCounts, [lr_label('unknown') => 1])) ?: '—') : '—' ?></b><span>top reason given</span></div>
  <div class="stat"><b class="<?= $noReason ? 'bad-text' : '' ?>"><?= $noReason ?></b><span>with no reason yet</span></div>
  <div class="stat"><b><?= (int) $offers['offer_kept'] + (int) $offers['leave_kept'] ?></b><span>kept by a "before you go" offer</span></div>
</div>

<div class="grid2">
  <?= $table('Reasons', $reasonCounts, [], 20) ?>
  <?= $table('How they told us', $toldCounts) ?>
</div>
<div class="grid2">
  <?= $table('By age group', $byGroup, $classSize['group'] ?? []) ?>
  <?= $table('By coach', $byCoach, $classSize['coach'] ?? []) ?>
</div>
<div class="grid2">
  <?= $table('By day and time', $bySlot, $classSize['slot'] ?? [], 16) ?>
  <section class="card">
    <h2>"Before you go" in the parent account</h2>
    <?php if (!$offers['started']): ?>
      <p class="muted">Nobody has used Leaving in the parent account around this term yet.</p>
    <?php else: ?>
      <table class="list small">
        <tr><td>Started leaving in the parent account</td><td class="num"><?= (int) $offers['started'] ?></td></tr>
        <tr><td>Asked for the offer instead</td><td class="num"><?= (int) $offers['offer'] ?></td></tr>
        <tr><td>… and stayed</td><td class="num"><?= (int) $offers['offer_kept'] ?></td></tr>
        <tr><td>Still left, but staff kept them</td><td class="num"><?= (int) $offers['leave_kept'] ?></td></tr>
        <tr><td>Not dealt with yet</td><td class="num"><?= $offers['open'] ? '<a href="/parent-requests">' . (int) $offers['open'] . '</a>' : 0 ?></td></tr>
      </table>
      <?php if ($offers['by_choice']): ?>
        <p class="small"><b>Offers asked for:</b>
          <?= implode(', ', array_map(fn ($c, $v) => e(defined('PREQ_CHOICES') ? (PREQ_CHOICES[$c] ?? $c) : $c) . ' ' . (int) $v['n'] . ($v['kept'] ? ' (' . (int) $v['kept'] . ' stayed)' : ''), array_keys($offers['by_choice']), $offers['by_choice'])) ?></p>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>

<?php if (count($trend) > 1): $tk = []; foreach ($trend as $t) { foreach ($t['reasons'] as $k => $v) { $tk[$k] = ($tk[$k] ?? 0) + $v; } } arsort($tk); ?>
<section class="card">
  <h2>Term by term</h2>
  <table class="list small">
    <tr><th>Reason</th><?php foreach ($trend as $label => $t): ?><th class="num"><?= e($label) ?></th><?php endforeach; ?></tr>
    <?php foreach ($tk as $k => $_): ?>
      <tr><td><?= e(lr_label((string) $k)) ?></td><?php foreach ($trend as $t): $v = (int) ($t['reasons'][$k] ?? 0); ?><td class="num"><?= $v ?: '' ?><?= $v ? ' <span class="muted">' . $pct($v, (int) $t['n']) . '</span>' : '' ?></td><?php endforeach; ?></tr>
    <?php endforeach; ?>
    <tr><td><b>All leavers</b></td><?php foreach ($trend as $t): ?><td class="num"><b><?= (int) $t['n'] ?></b></td><?php endforeach; ?></tr>
  </table>
</section>
<?php endif; ?>

<section class="card" id="list">
  <h2>Everyone leaving after <?= e($term[2]) ?> (<?= $n ?>)</h2>
  <p class="hint">No reason, or heard more since (an email, a call)? Use <b>Reason</b> on their row: it's saved with how they told us and goes on the family's notes.</p>
  <table class="list small">
    <tr><th>Child</th><th>Class</th><th>Until / left</th><th>Reason</th><th>Told us</th><th></th></tr>
    <?php foreach ($rows as $r): ?>
      <tr id="child-<?= (int) $r['child_id'] ?>">
        <td><a href="/children/<?= (int) $r['child_id'] ?>"><?= e($r['name']) ?></a><br><a class="muted" href="/families/<?= (int) $r['family_id'] ?>"><?= e((string) $r['family']) ?><?= $r['cs'] ? ' · CS' . (int) $r['cs'] : '' ?></a></td>
        <td><?= e((string) $r['programme']) ?></td>
        <td><?= e(fdate((string) $r['when'], 'j M')) ?><?= $r['still_in'] ? '<br><span class="badge warn">still coming</span>' : '' ?></td>
        <td><?= $r['key'] === 'unknown' || $r['from'] === 'none' ? '<span class="badge bad">' . e(lr_label('unknown')) . '</span>' : e(lr_label($r['key'])) ?>
          <?= $r['detail'] !== '' ? '<br><span class="muted">' . e(mb_strimwidth($r['detail'], 0, 120, '…')) . '</span>' : '' ?></td>
        <td><?= e(LR_TOLD[$r['told']] ?? $r['told']) ?><br><span class="muted"><?= e($fromLabel[$r['from']] ?? $r['from']) ?></span>
          <?= $r['request_id'] ? '<br><a href="/parent-requests/' . (int) $r['request_id'] . '">Request #' . (int) $r['request_id'] . '</a>' : '' ?>
          <?= $r['email_msg_id'] ? '<br><a href="/mail/m/' . (int) $r['email_msg_id'] . '">The email</a>' : '' ?></td>
        <td><details class="lr-edit"><summary class="small">Reason</summary>
          <form method="post" action="/reports/leavers/reason" class="stack"><?= csrf_field() ?>
            <input type="hidden" name="child_id" value="<?= (int) $r['child_id'] ?>"><input type="hidden" name="enrolment_id" value="<?= (int) $r['enrolment_id'] ?>">
            <input type="hidden" name="programme_id" value="<?= (int) $r['programme_id'] ?>"><input type="hidden" name="term" value="<?= e($term[0]) ?>">
            <?php if ($r['request_id']): ?><input type="hidden" name="req" value="<?= (int) $r['request_id'] ?>"><?php endif; ?>
            <?= lr_fields(NOT_RENEWING_REASONS, $r['key'] !== 'unknown' && $r['from'] !== 'none' ? lr_label($r['key']) : '', in_array($r['told'], LR_TOLD_PICK, true) ? $r['told'] : '', $r['detail']) ?>
            <button class="small primary">Save</button>
          </form></details></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">Nobody yet.</td></tr><?php endif; ?>
  </table>
</section>
