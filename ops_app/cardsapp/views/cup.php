<?php
/* Cards app: the Catalan Champions Cup (Matt, 17 Dec 2026). Before a run: what the cup is and Enter the cup (a full starting
   eleven needed). During a run: the next game, the road to the final (each game's opponent and result; knockout opponents stay
   hidden until the child gets there), and the group table. Underneath: cups won, the best run, and past runs. */
$kidId = (int) $kid['id'];
$first = (string) $kid['first_name'];
$cupImg = ca_url('/assets/fx/cup-trophy.webp?v=1');
$byStage = [];
foreach ($games as $g) {
    $byStage[(int) $g['stage']] = $g;
}
$resultWord = ['win' => 'Won', 'draw' => 'Drew', 'loss' => 'Lost'];
$finishText = function (?string $f): string {
    switch ((string) $f) {
        case 'won': return 'Champions!';
        case 'final': return 'Runners-up (lost the final)';
        case 'sf': return 'Out in the semi-finals';
        case 'qf': return 'Out in the quarter-finals';
        case 'r16': return 'Out in the last 16';
        case 'group': return 'Out in the group stage';
        default: return 'In progress';
    }
};
$coinsWord = function (int $n): string { return ca_n($n) . ' coin' . ($n === 1 ? '' : 's'); };
$ended = $show !== null && $run === null;
?>
<p class="back-link"><a href="<?= e(ca_url('/kid/' . $kidId . '/challenges')) ?>">‹ Challenges</a></p>
<section class="cup-head">
  <img class="cup-hero" src="<?= e($cupImg) ?>" alt="" width="112" height="112">
  <div>
    <h1>Catalan Champions Cup</h1>
    <p class="cup-sub">Take your team through the group and the knockouts. Win the final to lift the cup.</p>
    <?php if ($record['won'] > 0): ?><p class="cup-won-chip"><b><?= (int) $record['won'] ?></b> cup<?= $record['won'] === 1 ? '' : 's' ?> won</p><?php endif; ?>
  </div>
</section>

<?php if ($run !== null):
    $stage = (int) $run['stage'];
    $oi = dtcup_opponent_index($stage);
    $opp = $run['teams'][$oi];
    $stageName = DTCUP_STAGES[$stage]['name']; ?>
<section class="panel cup-next">
  <p class="nr-kicker"><?= e($stageName) ?></p>
  <div class="cn-teams">
    <?= ca_crest(-1, $first, true) ?>
    <div class="cn-vs"><b><?= e($first) ?>’s team</b><span>v</span><b><?= e((string) $opp['name']) ?></b><small>Rated <?= (int) $opp['rating'] ?></small></div>
    <?= ca_crest((int) $opp['kit'], (string) $opp['name'], true) ?>
  </div>
  <?php if (!$status['full']): ?>
    <p class="cup-note">Your starting eleven has an empty spot (<?= e(implode(', ', $status['missing'])) ?>). Fill it to play your next cup game.</p>
    <a class="btn wide" href="<?= e(ca_url('/kid/' . $kidId . '#xi')) ?>">Pick your team</a>
  <?php elseif ($status['today']): ?>
    <a class="btn big wide" href="<?= e(ca_url('/kid/' . $kidId . '/cup/next')) ?>"><?= e((DTCUP_STAGES[$stage]['group'] ? 'Play ' : 'Play the ') . lcfirst($stageName)) ?></a>
  <?php else: ?>
    <p class="cup-note">That’s today’s cup game played. Your <?= e(strtolower($stageName)) ?> is tomorrow!</p>
  <?php endif; ?>
</section>
<?php elseif (!$ended): ?>
<section class="panel cup-enter">
  <h2>How the cup works</h2>
  <ol class="cup-how">
    <li><b>The group.</b> Play the three other teams in your group. A win is 3 points and a draw is 1. The top two go through.</li>
    <li><b>The knockouts.</b> Last 16, quarter-final, semi-final, then the final. A draw goes to penalties. Lose and you’re out.</li>
    <li><b>The prize.</b> Win the final to lift the Catalan Champions Cup<?= $s['bonus'] > 0 ? ' and get ' . e($coinsWord((int) $s['bonus'])) : '' ?>.<?= $s['win_coins'] > 0 ? ' Every win is worth ' . e($coinsWord((int) $s['win_coins'])) . '.' : '' ?></li>
  </ol>
  <p class="small muted">One cup game a day<?= $s['per_day'] > 1 ? ' (up to ' . (int) $s['per_day'] . ')' : '' ?>. Every team you meet is made from real players’ cards, and the teams get stronger as you go through the rounds.</p>
  <?php if (!$status['full']): ?>
    <p class="cup-note"><?= count($status['missing']) === 11 ? 'You need a full starting eleven to enter the cup.' : 'You need a full starting eleven to enter. Still to fill: ' . e(implode(', ', $status['missing'])) . '.' ?></p>
    <a class="btn wide" href="<?= e(ca_url('/kid/' . $kidId . '#xi')) ?>">See your starting eleven</a>
  <?php else: ?>
    <form method="post" action="<?= e(ca_url('/kid/' . $kidId . '/cup/enter')) ?>">
      <?= ca_csrf_field() ?>
      <button class="btn big wide">Enter the cup</button>
    </form>
    <?php if (!$status['today']): ?><p class="small muted center">You’ve played today’s cup game, so your first game will be tomorrow.</p><?php endif; ?>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($ended): $f = (string) $show['finish']; ?>
<section class="panel cup-ended <?= $f === 'won' ? 'champions' : '' ?>">
  <?php if ($f === 'won'): ?>
    <img class="cup-lift" src="<?= e($cupImg) ?>" alt="" width="160" height="160">
    <h2>Champions!</h2>
    <p><?= e($first) ?>’s team won the Catalan Champions Cup.</p>
  <?php else: ?>
    <h2><?= e($finishText($f)) ?></h2>
    <p class="small muted">Every run is a new draw. Better cards in your starting eleven give you a better chance.</p>
  <?php endif; ?>
  <?php if (!$status['full']): ?>
    <p class="cup-note">Fill your starting eleven (<?= e(implode(', ', $status['missing'])) ?>) to enter again.</p>
  <?php else: ?>
    <form method="post" action="<?= e(ca_url('/kid/' . $kidId . '/cup/enter')) ?>">
      <?= ca_csrf_field() ?>
      <button class="btn big wide">Enter the cup again</button>
    </form>
    <?php if (!$status['today']): ?><p class="small muted center">Your first game will be tomorrow.</p><?php endif; ?>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($show !== null): ?>
<h2 class="sec">Road to the final</h2>
<ol class="cup-road">
  <?php foreach (DTCUP_STAGES as $i => $st):
      $oi = dtcup_opponent_index($i);
      $t = $show['teams'][$oi] ?? null;
      $g = $byStage[$i] ?? null;
      $current = $run !== null && (int) $run['stage'] === $i;
      // Knockout opponents stay a surprise until the child gets there
      $hidden = !$st['group'] && $g === null && !$current;
      $cls = $g ? 'played r-' . $g['result'] : ($current ? 'current' : 'later'); ?>
    <li class="cr-step <?= e($cls) ?><?= $st['group'] ? ' grp' : '' ?><?= $i === 6 ? ' final' : '' ?>">
      <span class="cr-stage"><?= e($st['short']) ?></span>
      <?= ca_crest($hidden ? null : (int) $t['kit'], $hidden ? '' : (string) $t['name']) ?>
      <span class="cr-team">
        <?php if ($hidden): ?><b class="cr-name">To be drawn</b><small>Get there to find out</small>
        <?php else: ?><b class="cr-name"><?= e((string) $t['name']) ?></b><small>Rated <?= (int) $t['rating'] ?></small><?php endif; ?>
      </span>
      <?php if ($g): ?>
        <a class="cr-res" href="<?= e(ca_url('/kid/' . $kidId . '/cup/game/' . (int) $g['id'])) ?>"><span class="sr-only"><?= e($resultWord[$g['result']]) ?> </span><?= (int) $g['kid_goals'] ?>–<?= (int) $g['opp_goals'] ?><?php if ($g['kid_pens'] !== null): ?><small><?= (int) $g['kid_pens'] ?>–<?= (int) $g['opp_pens'] ?> pens</small><?php endif; ?></a>
      <?php elseif ($current): ?>
        <span class="cr-res next">Next</span>
      <?php else: ?>
        <span class="cr-res"></span>
      <?php endif; ?>
    </li>
  <?php endforeach; ?>
</ol>

<?php if ($table && ((int) $show['stage'] <= 3 || $ended && (string) $show['finish'] === 'group')): ?>
<h2 class="sec">Your group</h2>
<?php include CA_APP . '/views/_cup_table.php'; ?>
<?php endif; ?>
<?php endif; ?>

<?php if ($record['runs'] > 0 || $tester): ?>
<h2 class="sec">Cup record</h2>
<section class="panel cup-record">
  <div class="cup-cabinet">
    <img class="cup-cab <?= $record['won'] > 0 ? 'won' : '' ?>" src="<?= e($cupImg) ?>" alt="" width="72" height="72">
    <p><b><?= (int) $record['won'] ?></b> cup<?= $record['won'] === 1 ? '' : 's' ?> won<br><span class="small muted"><?= (int) $record['runs'] ?> run<?= $record['runs'] === 1 ? '' : 's' ?> finished<?= $record['best'] ? '. Best: ' . e(DTCUP_FINISH[$record['best']] ?? '') : '' ?></span></p>
  </div>
  <?php if ($history): ?>
  <ul class="cup-runs">
    <?php foreach ($history as $h): ?>
      <li><span>Run <?= (int) $h['run_no'] ?> <small class="muted">(started <?= e(date('j M', strtotime((string) $h['started_on']))) ?>)</small></span><b class="<?= (string) $h['finish'] === 'won' ? 'gold' : '' ?>"><?= e($h['finish'] ? (DTCUP_FINISH[(string) $h['finish']] ?? '') : 'In progress') ?></b></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <?php if ($tester): ?>
    <form class="test-again" method="post" action="<?= e(ca_url('/kid/' . $kidId . '/cup/enter')) ?>">
      <?= ca_csrf_field() ?>
      <button class="btn ghost">Draw a new cup run</button>
      <span class="small muted">Test account: play as many cup games as you like and draw again whenever you want.</span>
    </form>
  <?php endif; ?>
</section>
<?php endif; ?>
