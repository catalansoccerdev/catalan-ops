<?php /* Cards app: a Champions Cup game playing out (17 Dec 2026). The same replay as a coach match (assets/match.js: the clock
   runs round 90 minutes, goals and chances pop up, penalties after a drawn knockout game), then the result: points and the
   group table, through to the next round, knocked out, or the cup lifted. Without JavaScript the finished game shows. */
$kidId = (int) $kid['id'];
$first = (string) $kid['first_name'];
$d = $g['detail'];
$stage = (int) $g['stage'];
$stageName = DTCUP_STAGES[$stage]['name'];
$team = $run['teams'][(int) $g['opp']] ?? ['name' => (string) ($d['b']['name'] ?? ''), 'kit' => 0];
$an = (string) ($d['a']['name'] ?? ($first . '’s team'));
$bn = (string) ($d['b']['name'] ?? $team['name']);
$pens = $d['pens'] ?? null;
$res = (string) $g['result'];
$group = DTCUP_STAGES[$stage]['group'];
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
foreach ((array) ($d['events'] ?? []) as $ev) {
    if ($ev['type'] === 'goal' && (int) $ev['min'] <= 45) {
        $half[$ev['side']]++;
    }
}
$coinsWord = function (int $n): string { return ca_n($n) . ' coin' . ($n === 1 ? '' : 's'); };
$champions = $stage === 6 && $res === 'win';
$out = !$group && $res !== 'win';
$position = $stage === 2 ? (int) ($d['position'] ?? 0) : 0;
$nextName = $stage < 6 ? DTCUP_STAGES[$stage + 1]['name'] : '';
// The heading after the game
if ($champions) {
    $head = 'CHAMPIONS!';
} elseif ($group) {
    $head = ['win' => 'You won! +3 points', 'draw' => 'A draw. +1 point', 'loss' => $bn . ' win this one'][$res];
} elseif ($res === 'win') {
    $head = $stage === 5 ? 'You’re in the final!' : 'Through to the ' . strtolower($nextName) . '!';
} else {
    $head = $stage === 6 ? 'So close! Runners-up' : 'Knocked out in the ' . strtolower($stageName);
}
$kidCoins = (int) $g['coins'];
?>
<p class="back-link"><a href="<?= e(ca_url('/kid/' . $kidId . '/cup')) ?>">‹ Champions Cup</a></p>
<p class="cup-stage"><?= e($stageName) ?></p>
<section class="match-view cup-game" id="match" data-half="<?= $half['a'] ?>-<?= $half['b'] ?>">
  <div class="board">
    <div class="team a"><span class="tname"><?= e($an) ?></span><b class="goals" data-side="a" data-final="<?= (int) $g['kid_goals'] ?>"><?= (int) $g['kid_goals'] ?></b></div>
    <div class="clock" aria-hidden="true"><span class="clock-min">FT</span></div>
    <div class="team b"><b class="goals" data-side="b" data-final="<?= (int) $g['opp_goals'] ?>"><?= (int) $g['opp_goals'] ?></b><span class="tname"><?= e($bn) ?></span></div>
  </div>
  <p class="sr-status" aria-live="polite"></p>

  <ol class="events">
    <li class="ev ev-ko" data-min="0"><span class="evm">0’</span> <span class="evt">Kick off!</span></li>
    <?php foreach ((array) ($d['events'] ?? []) as $ev): ?>
      <li class="ev ev-<?= e((string) $ev['type']) ?> side-<?= e((string) $ev['side']) ?>" data-min="<?= (int) $ev['min'] ?>"<?= $ev['type'] === 'goal' ? ' data-goal="' . e((string) $ev['side']) . '"' : '' ?>>
        <span class="evm"><?= (int) $ev['min'] ?>’</span> <span class="evt"><?= e($evText($ev)) ?></span>
      </li>
    <?php endforeach; ?>
    <li class="ev ev-ft" data-min="90"><span class="evm">90’</span> <span class="evt">Full time: <?= (int) $g['kid_goals'] ?>–<?= (int) $g['opp_goals'] ?><?= $pens ? '. It’s going to penalties!' : '' ?></span></li>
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

  <section class="result <?= $res === 'win' ? 'win' : ($res === 'draw' ? 'draw' : 'loss') ?><?= $champions ? ' champions' : '' ?>" id="result">
    <?php if ($champions): ?><img class="cup-lift" src="<?= e(ca_url('/assets/fx/cup-trophy.webp?v=1')) ?>" alt="" width="180" height="180"><?php endif; ?>
    <h2><?= e($head) ?></h2>
    <p class="final"><?= e($an) ?> <b><?= (int) $g['kid_goals'] ?>–<?= (int) $g['opp_goals'] ?></b> <?= e($bn) ?><?= $pens ? '<br>' . (int) $pens['a'] . '–' . (int) $pens['b'] . ' on penalties' : '' ?></p>
    <?php if ($champions): ?>
      <p class="cup-champ-line"><?= e($first) ?>’s team won the Catalan Champions Cup!</p>
    <?php endif; ?>
    <?php if ($kidCoins > 0): ?><p class="coins-won"><i class="coin" aria-hidden="true"></i> +<?= e($coinsWord($kidCoins)) ?></p><?php endif; ?>

    <?php if ($group && !empty($d['other'])): $o = $d['other']; $tx = $run['teams'][(int) $o['x']]; $ty = $run['teams'][(int) $o['y']]; ?>
      <p class="small cup-other">Also in your group: <?= e((string) $tx['name']) ?> <b><?= (int) $o['gx'] ?>–<?= (int) $o['gy'] ?></b> <?= e((string) $ty['name']) ?></p>
    <?php endif; ?>

    <?php if ($stage === 2): ?>
      <p class="cup-news <?= $position <= 2 ? 'thru' : 'out' ?>"><?= $position <= 2 ? 'Through to the last 16! You finished ' . ($position === 1 ? 'top of the group.' : 'second in the group.') : 'Out in the group stage. You finished ' . ($position === 3 ? 'third' : 'fourth') . '.' ?></p>
    <?php endif; ?>

    <?php if ($group && $table): ?>
      <div class="cup-result-table"><?php include CA_APP . '/views/_cup_table.php'; ?></div>
    <?php endif; ?>

    <?php if ($latest): ?>
      <p class="small"><?php
        if ($champions) { echo 'Enter the cup again to go for another one!'; }
        elseif ($out || ($stage === 2 && $position > 2)) { echo 'Every run is a new draw. Better cards in your starting eleven give you a better chance.'; }
        else { echo $today ? 'Your next cup game is ready.' : 'Your next cup game is tomorrow.'; } ?></p>
    <?php endif; ?>
    <div class="result-actions">
      <?php $goOn = $latest && !$champions && !$out && !($stage === 2 && $position > 2) && $today; ?>
      <a class="btn" href="<?= e(ca_url('/kid/' . $kidId . ($goOn ? '/cup/next' : '/cup'))) ?>"><?= $goOn ? 'Next game' : 'Back to the cup' ?></a>
      <a class="btn ghost" href="<?= e(ca_url('/kid/' . $kidId . '/challenges')) ?>">Challenges</a>
    </div>
  </section>
  <button type="button" class="btn ghost match-skip" hidden>Skip to the result</button>
</section>
<script src="<?= e(ca_url('/assets/match.js?v=2')) ?>" defer></script>
