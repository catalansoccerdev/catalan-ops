<?php /* Coaches' lapse tally (8 Dec 2026). Needs $blocks, $term, $nextTerm, $short, $only. */
if ($only === '' && function_exists('retg_coach_tally')):
  $ct = retg_coach_tally($blocks, $term['from'], $term['to']);
  $ctGone = array_sum(array_column($ct, 'gone')); $ctNow = array_sum(array_column($ct, 'now')); ?>
<section class="card retg-coaches">
  <h2>Lapses by coach</h2>
  <?php if (!$nextTerm['ready']): ?>
    <p class="muted"><?= e($nextTerm['label']) ?> classes aren't set up yet, so lapses can't be counted until they are.</p>
  <?php else: ?>
  <p class="muted small">Children in each coach's <?= e($term['label']) ?> classes (not trials) who have no place in any <?= e($short) ?> class. Children moving to another class aren't counted. Whose class = the lead coach on the rota most often this term.</p>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Coach</th><th class="num">Classes</th><th class="num">Children</th><th class="num">Lapses</th><th class="num">Lapse rate</th><th class="num">Marked not renewing</th><th>Classes (lapses)</th></tr></thead>
    <tbody>
    <?php foreach ($ct as $r): ?>
      <tr>
        <td><?= $r['staff_id'] ? '<a href="/staff/' . (int) $r['staff_id'] . '">' . e($r['coach']) . '</a>' : '<span class="muted">' . e($r['coach']) . '</span>' ?></td>
        <td class="num"><?= (int) $r['classes'] ?></td>
        <td class="num"><?= (int) $r['now'] ?></td>
        <td class="num"><b><?= (int) $r['gone'] ?></b></td>
        <td class="num"><span class="badge <?= $r['pct'] >= 20 ? 'bad' : ($r['pct'] >= 10 ? 'warn' : 'good') ?>"><?= (int) $r['pct'] ?>%</span></td>
        <td class="num"><?= (int) $r['nr'] ?></td>
        <td class="small"><?php foreach ($r['list'] as $i => $c): ?><?= $i ? ', ' : '' ?><a href="/classes/<?= (int) $c['id'] ?>"><?= e($c['code']) ?></a> <?= (int) $c['gone'] ?><?php endforeach; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th>Total</th><th class="num"><?= array_sum(array_column($ct, 'classes')) ?></th><th class="num"><?= (int) $ctNow ?></th><th class="num"><?= (int) $ctGone ?></th><th class="num"><?= $ctNow ? (int) round(100 * $ctGone / $ctNow) : 0 ?>%</th><th class="num"><?= array_sum(array_column($ct, 'nr')) ?></th><th></th></tr></tfoot>
  </table></div>
  <?php endif; ?>
</section>
<?php endif; ?>