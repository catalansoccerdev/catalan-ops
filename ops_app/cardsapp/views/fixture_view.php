<?php
/* Cards app: a daily prediction match playing out (7 Dec 2026). Same page shape as match_view.php, so assets/match.js plays it
   back the same way (the clock, goals and chances, then penalties after a draw, then the result), with the child's pick at the end. */
$kidId = (int) $kid['id'];
$d = $f['detail'];
$r = $f['result'] ?: [];
$an = (string) $f['teams']['a'];
$bn = (string) $f['teams']['b'];
$pens = $r['pens'] ?? null;
$mine = $pick ? (string) $pick['pick'] : '';
$won = (string) $f['winner'];
$practice = !empty($f['practice']);   // a test child's practice run (dtg_practice_fixture): not the real result
$teamOf = function (string $side) use ($an, $bn): string { return $side === 'a' ? $an : $bn; };
$evText = function (array $ev) use ($teamOf): string {
    $who = (string) ($ev['who'] ?? '');
    switch ($ev['type']) {
        case 'goal': return 'GOAL! ' . $who . ' scores for ' . $teamOf($ev['side']);
        case 'save': return 'Great save by ' . (string) ($ev['keeper'] ?? 'the keeper') . ' to stop ' . $who;
        case 'post': return $who . ' hits the post!';
        default: return $who . ' shoots just wide';
    }
};
$half = ['a' => 0, 'b' => 0];
foreach ((array) ($r['events'] ?? []) as $ev) {
    if ($ev['type'] === 'goal' && (int) $ev['min'] <= 45) {
        $half[$ev['side']]++;
    }
}
?>
<section class="match-view fixture-view" id="match" data-half="<?= $half['a'] ?>-<?= $half['b'] ?>">
  <p class="nr-kicker center"><?= $practice ? 'Practice match · not the real result' : 'Daily prediction · ' . e(date('l j F', strtotime((string) $f['day']))) ?></p>
  <div class="board">
    <div class="team a"><span class="tname"><?= e($an) ?></span><b class="goals" data-side="a" data-final="<?= (int) $f['home_goals'] ?>"><?= (int) $f['home_goals'] ?></b></div>
    <div class="clock" aria-hidden="true"><span class="clock-min">FT</span></div>
    <div class="team b"><b class="goals" data-side="b" data-final="<?= (int) $f['away_goals'] ?>"><?= (int) $f['away_goals'] ?></b><span class="tname"><?= e($bn) ?></span></div>
  </div>
  <p class="sr-status" aria-live="polite"></p>

  <ol class="events">
    <li class="ev ev-ko" data-min="0"><span class="evm">0’</span> <span class="evt">Kick off!</span></li>
    <?php foreach ((array) ($r['events'] ?? []) as $ev): ?>
      <li class="ev ev-<?= e((string) $ev['type']) ?> side-<?= e((string) $ev['side']) ?>" data-min="<?= (int) $ev['min'] ?>"<?= $ev['type'] === 'goal' ? ' data-goal="' . e((string) $ev['side']) . '"' : '' ?>>
        <span class="evm"><?= (int) $ev['min'] ?>’</span> <span class="evt"><?= e($evText($ev)) ?></span>
      </li>
    <?php endforeach; ?>
    <li class="ev ev-ft" data-min="90"><span class="evm">90’</span> <span class="evt">Full time: <?= (int) $f['home_goals'] ?>–<?= (int) $f['away_goals'] ?><?= $pens ? '. It’s going to penalties!' : '' ?></span></li>
  </ol>

  <?php if ($pens): ?>
  <section class="pens" id="pens">
    <h2>Penalties!</h2>
    <div class="pen-rows">
      <div class="pen-row a"><span class="pname"><?= e($an) ?></span><span class="pdots">
        <?php foreach ($pens['kicks'] as $k) { if ($k['side'] === 'a') { echo '<i class="pdot ' . ($k['in'] ? 'in' : 'miss') . '" aria-hidden="true"></i>'; } } ?>
      </span><b class="ptotal" data-side="a"><?= (int) $pens['a'] ?></b></div>
      <div class="pen-row b"><span class="pname"><?= e($bn) ?></span><span class="pdots">
        <?php foreach ($pens['kicks'] as $k) { if ($k['side'] === 'b') { echo '<i class="pdot ' . ($k['in'] ? 'in' : 'miss') . '" aria-hidden="true"></i>'; } } ?>
      </span><b class="ptotal" data-side="b"><?= (int) $pens['b'] ?></b></div>
    </div>
    <ol class="kicks">
      <?php foreach ($pens['kicks'] as $k): ?>
        <li class="kick side-<?= e((string) $k['side']) ?> <?= $k['in'] ? 'in' : 'miss' ?>" data-side="<?= e((string) $k['side']) ?>" data-in="<?= $k['in'] ? 1 : 0 ?>">
          <?= e((string) $k['who']) ?> <?= $k['in'] ? 'scores' : 'misses' ?> for <?= e($teamOf((string) $k['side'])) ?>
        </li>
      <?php endforeach; ?>
    </ol>
  </section>
  <?php endif; ?>

  <section class="result <?= $mine !== '' && $mine === $won ? 'win' : 'loss' ?>" id="result">
    <h2><?= e($teamOf($won)) ?> win!</h2>
    <p class="final"><?= e($an) ?> <b><?= (int) $f['home_goals'] ?>–<?= (int) $f['away_goals'] ?></b> <?= e($bn) ?><?= $pens ? '<br>' . (int) $pens['a'] . '–' . (int) $pens['b'] . ' on penalties' : '' ?></p>
    <?php if ($mine === ''): ?>
      <p class="small">You didn’t make a prediction for this match.</p>
    <?php elseif ($mine === $won): ?>
      <p><b>You called it!</b> You picked <?= e($teamOf($mine)) ?>.</p>
      <?php if ((int) $pick['coins'] > 0): ?><p class="coins-won"><i class="coin" aria-hidden="true"></i> +<?= e(ca_n((int) $pick['coins'])) ?> coins</p><?php endif; ?>
    <?php else: ?>
      <p>You picked <?= e($teamOf($mine)) ?>. Unlucky! A new match tomorrow.</p>
    <?php endif; ?>
    <p class="small muted">Their chance of winning was about <?= $won === 'a' ? (int) $f['chance'] : 100 - (int) $f['chance'] ?>%.</p>
    <?php if ($practice): ?><p class="small muted">Practice only: no coins, and the real match <?= $f['settled'] ? 'result stays the same' : 'still plays at ' . e(dtg_time_label(substr((string) $f['kickoff'], 11, 5))) ?>.</p><?php endif; ?>
    <div class="result-actions">
      <?php if ($practice): ?><a class="btn" href="<?= e(ca_url('/kid/' . $kidId . '/fixture/' . (int) $f['id'] . '/practice')) ?>">Play it again</a><?php endif; ?>
      <a class="btn<?= $practice ? ' ghost' : '' ?>" href="<?= e(ca_url('/kid/' . $kidId . '/predict')) ?>">Today’s prediction</a>
      <a class="btn ghost" href="<?= e(ca_url('/kid/' . $kidId . '/challenges')) ?>">Challenges</a>
    </div>
  </section>
  <button type="button" class="btn ghost match-skip" hidden>Skip to the result</button>
</section>
<script src="<?= e(ca_url('/assets/match.js?v=2')) ?>" defer></script>
