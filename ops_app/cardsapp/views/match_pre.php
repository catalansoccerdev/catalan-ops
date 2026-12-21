<?php /* Cards app: before a match (5 Dec 2026). Both teams side by side, line by line (Matt: "here's Charlie's back four,
   here's your back four ... here's your midfield"), the chance of winning, then Kick off. */
$kidId = (int) $kid['id'];
$lineNames = ['FWD' => 'Attack', 'MID' => 'Midfield', 'DEF' => 'Defence', 'GK' => 'Goalkeeper'];
$len = function (int $v): int { return (int) (round(max(0, min(100, $v)) / 5) * 5); };
$names = function (array $players): string {
    $out = [];
    foreach ($players as $p) {
        $out[] = $p ? $p['short'] : 'empty';
    }
    return implode(' · ', $out);
};
?>
<p class="back-link"><a href="<?= e(ca_url('/kid/' . $kidId . '/matches')) ?>">‹ Matches</a></p>
<section class="match-pre">
  <div class="scoreline">
    <div class="team a"><span class="tname"><?= e($a['name']) ?></span><span class="trating"><?= (int) $a['rating'] ?></span><span class="tform"><?= e($a['formation']) ?></span></div>
    <span class="vs">v</span>
    <div class="team b"><span class="tname"><?= e($b['name']) ?></span><span class="trating"><?= (int) $b['rating'] ?></span><span class="tform"><?= e($b['formation']) ?></span></div>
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
    <p class="chance-line">Your chance of winning: <b>about <?= (int) $chance ?>%</b></p>
    <span class="bar big"><i class="len-<?= $len($chance) ?>"></i></span>
    <p class="small muted">Better teams win more often, but anything can happen, just like real football. If it’s a draw after 90 minutes, it goes to penalties.</p>
    <?php if ($coinsOn && $settings['win_coins'] > 0): ?><p class="small">Win and you get <b><?= e(ca_n((int) $settings['win_coins'])) ?> coins</b>.</p><?php endif; ?>
    <p class="small"><?= $settings['per_day'] === 1 ? 'This is your match for today.' : 'You can play ' . (int) $settings['per_day'] . ' matches a day.' ?></p>
  </div>

  <form method="post" action="<?= e(ca_url('/kid/' . $kidId . '/match')) ?>" class="kickoff">
    <?= ca_csrf_field() ?>
    <input type="hidden" name="tok" value="<?= e($tok) ?>">
    <input type="hidden" name="coach" value="<?= (int) $opp['id'] ?>">
    <button class="btn big" type="submit">Kick off!</button>
  </form>
</section>
