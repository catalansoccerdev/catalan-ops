<?php /* Cards app: before a Champions Cup game (17 Dec 2026). Like a coach match: both teams side by side, line by line, the
   chance, then Kick off. Group games can be drawn (a point each); knockout games go to penalties after a draw. */
$kidId = (int) $kid['id'];
$a = $next['a'];
$b = $next['b'];
$team = $next['team'];
$stage = (int) $next['stage'];
$stageName = DTCUP_STAGES[$stage]['name'];
$lineNames = ['FWD' => 'Attack', 'MID' => 'Midfield', 'DEF' => 'Defence', 'GK' => 'Goalkeeper'];
$len = function (int $v): int { return (int) (round(max(0, min(100, $v)) / 5) * 5); };
$names = function (array $players): string {
    $out = [];
    foreach ($players as $p) {
        $out[] = $p ? $p['short'] : 'empty';
    }
    return implode(' · ', $out);
};
$coinsWord = function (int $n): string { return ca_n($n) . ' coin' . ($n === 1 ? '' : 's'); };
?>
<p class="back-link"><a href="<?= e(ca_url('/kid/' . $kidId . '/cup')) ?>">‹ Champions Cup</a></p>
<section class="match-pre cup-pre<?= $stage === 6 ? ' is-final' : '' ?>">
  <p class="cup-stage"><?= e($stageName) ?></p>
  <div class="scoreline">
    <div class="team a"><?= ca_crest(-1, (string) $kid['first_name'], true) ?><span class="tname"><?= e($a['name']) ?></span><span class="trating"><?= (int) $a['rating'] ?></span><span class="tform"><?= e($a['formation']) ?></span></div>
    <span class="vs">v</span>
    <div class="team b"><?= ca_crest((int) $team['kit'], (string) $team['name'], true) ?><span class="tname"><?= e($b['name']) ?></span><span class="trating"><?= (int) $b['rating'] ?></span><span class="tform"><?= e($b['formation']) ?></span></div>
  </div>

  <h2 class="sec">Line by line</h2>
  <div class="lines">
    <?php foreach ($lineNames as $line => $label): $la = $a['lines'][$line]; $lb = $b['lines'][$line];
        $sa = (int) $la['strength']; $sb = (int) $lb['strength']; ?>
      <div class="line-row">
        <div class="lr-label"><?= e($label) ?></div>
        <div class="lr-side a<?= $sa > $sb ? ' up' : '' ?>">
          <b><?= $sa ?></b>
          <span class="bar"><i class="len-<?= $len($sa) ?>"></i></span>
          <small><?= e($names($la['players'])) ?></small>
        </div>
        <div class="lr-side b<?= $sb > $sa ? ' up' : '' ?>">
          <b><?= $sb ?></b>
          <span class="bar"><i class="len-<?= $len($sb) ?>"></i></span>
          <small><?= e($names($lb['players'])) ?></small>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="panel chance">
    <?php if ($next['group']): $c = $next['chances']; ?>
      <p class="chance-line">Your chance of winning: <b>about <?= (int) $c['win'] ?>%</b></p>
      <span class="bar big"><i class="len-<?= $len((int) $c['win']) ?>"></i></span>
      <p class="small muted">A draw is about <?= (int) $c['draw'] ?>% likely. A win is 3 points and a draw is 1, and the top two in the group go through.</p>
    <?php else: ?>
      <p class="chance-line">Your chance of winning: <b>about <?= (int) $next['chance'] ?>%</b></p>
      <span class="bar big"><i class="len-<?= $len((int) $next['chance']) ?>"></i></span>
      <p class="small muted">If it’s a draw after 90 minutes, it goes to penalties. Lose and you’re out of the cup.</p>
    <?php endif; ?>
    <?php if ($stage === 6): ?>
      <p class="small cup-prize">Win the final to lift the <b>Catalan Champions Cup</b><?= $s['bonus'] > 0 ? ' and get <b>' . e($coinsWord((int) $s['bonus'])) . '</b>' : '' ?>!</p>
    <?php endif; ?>
    <?php if ($s['win_coins'] > 0): ?><p class="small">Win and you get <b><?= e($coinsWord((int) $s['win_coins'])) ?></b>.</p><?php endif; ?>
  </div>

  <form method="post" action="<?= e(ca_url('/kid/' . $kidId . '/cup/play')) ?>" class="kickoff">
    <?= ca_csrf_field() ?>
    <input type="hidden" name="tok" value="<?= e($tok) ?>">
    <button class="btn big" type="submit">Kick off!</button>
  </form>
</section>
