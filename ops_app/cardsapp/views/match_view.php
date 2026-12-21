<?php /* Cards app: a match playing out (5 Dec 2026). assets/match.js runs the clock round 90 minutes in a few seconds, with the
   goals and chances appearing as they happen, then the penalties kick by kick after a draw, then the result. Without
   JavaScript (or with reduced motion) the finished match shows straight away. */
$kidId = (int) $kid['id'];
$d = $m['detail'];
$an = (string) ($d['a']['name'] ?? ($kid['first_name'] . '’s team'));
$bn = (string) ($d['b']['name'] ?? 'Coach’s team');
$coachFirst = (string) ($d['coach']['first_name'] ?? '');
$won = (int) $m['won'] === 1;
$pens = $d['pens'] ?? null;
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
$upset = $won && (int) $m['chance'] < 40;
?>
<section class="match-view" id="match" data-half="<?= $half['a'] ?>-<?= $half['b'] ?>">
  <div class="board">
    <div class="team a"><span class="tname"><?= e($an) ?></span><b class="goals" data-side="a" data-final="<?= (int) $m['kid_goals'] ?>"><?= (int) $m['kid_goals'] ?></b></div>
    <div class="clock" aria-hidden="true"><span class="clock-min">FT</span></div>
    <div class="team b"><b class="goals" data-side="b" data-final="<?= (int) $m['coach_goals'] ?>"><?= (int) $m['coach_goals'] ?></b><span class="tname"><?= e($bn) ?></span></div>
  </div>
  <p class="sr-status" aria-live="polite"></p>

  <ol class="events">
    <li class="ev ev-ko" data-min="0"><span class="evm">0’</span> <span class="evt">Kick off!</span></li>
    <?php foreach ((array) ($d['events'] ?? []) as $ev): ?>
      <li class="ev ev-<?= e((string) $ev['type']) ?> side-<?= e((string) $ev['side']) ?>" data-min="<?= (int) $ev['min'] ?>"<?= $ev['type'] === 'goal' ? ' data-goal="' . e((string) $ev['side']) . '"' : '' ?>>
        <span class="evm"><?= (int) $ev['min'] ?>’</span> <span class="evt"><?= e($evText($ev)) ?></span>
      </li>
    <?php endforeach; ?>
    <li class="ev ev-ft" data-min="90"><span class="evm">90’</span> <span class="evt">Full time: <?= (int) $m['kid_goals'] ?>–<?= (int) $m['coach_goals'] ?><?= $pens ? '. It’s going to penalties!' : '' ?></span></li>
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

  <section class="result <?= $won ? 'win' : 'loss' ?>" id="result">
    <h2><?= $won ? ($upset ? 'What an upset! You won!' : 'You won!') : 'Coach ' . e($coachFirst) . ' wins this time' ?></h2>
    <p class="final"><?= e($an) ?> <b><?= (int) $m['kid_goals'] ?>–<?= (int) $m['coach_goals'] ?></b> <?= e($bn) ?><?= $pens ? '<br>' . (int) $pens['a'] . '–' . (int) $pens['b'] . ' on penalties' : '' ?></p>
    <p class="small muted">Your chance of winning was about <?= (int) $m['chance'] ?>%.</p>
    <?php if ((int) $m['coins'] > 0): ?><p class="coins-won"><i class="coin" aria-hidden="true"></i> +<?= e(ca_n((int) $m['coins'])) ?> coins</p><?php endif; ?>
    <?php if ($newTrophies): ?>
      <div class="new-trophies">
        <p class="nt-kicker"><?= count($newTrophies) > 1 ? 'New trophies!' : 'New trophy!' ?></p>
        <ul>
          <?php foreach ($newTrophies as $t): ?>
            <li><img class="cup" src="<?= e(ca_url('/assets/fx/match-trophy.webp?v=1')) ?>" alt="" width="40" height="40"><b><?= e($t['name']) ?></b> <small><?= e($t['how']) ?></small></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
    <p class="small">Against Coach <?= e($coachFirst) ?>: played <?= (int) $vs['played'] ?>, won <?= (int) $vs['won'] ?>, lost <?= (int) $vs['lost'] ?>.<?= !$won && $vs['won'] === 0 ? ' Try again tomorrow and beat them!' : '' ?></p>
    <p class="small"><?= $left > 0 ? 'You have ' . (int) $left . ' more match' . ($left === 1 ? '' : 'es') . ' today.' : 'Next match tomorrow.' ?></p>
    <div class="result-actions">
      <a class="btn" href="<?= e(ca_url('/kid/' . $kidId . '/matches')) ?>">Back to matches</a>
      <a class="btn ghost" href="<?= e(ca_url('/kid/' . $kidId)) ?>"><?= e($kid['first_name']) ?>’s Dream Team</a>
    </div>
  </section>
  <button type="button" class="btn ghost match-skip" hidden>Skip to the result</button>
</section>
<script src="<?= e(ca_url('/assets/match.js?v=2')) ?>" defer></script>
