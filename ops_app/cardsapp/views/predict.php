<?php
/* Cards app: the daily prediction (Matt, 7 Dec 2026): "two random coaches teams play against each other, every kid can pick a
   winner if you select the right winner you get 50 coins". Pick (or change your mind) before kick-off; the match is played at
   kick-off with the match engine from today's team sheets (games.php), and can be watched afterwards (fixture_view.php). */
$kidId = (int) $kid['id'];
$coinsWord = function (int $n): string { return ca_n($n) . ' coin' . ($n === 1 ? '' : 's'); };
$lineNames = ['FWD' => 'Attack', 'MID' => 'Midfield', 'DEF' => 'Defence', 'GK' => 'Keeper'];
?>
<p class="back-link"><a href="<?= e(ca_url('/kid/' . $kidId . '/challenges')) ?>">‹ Challenges</a></p>
<section class="pred-head">
  <p class="nr-kicker">Daily prediction</p>
  <h1>Who will win?</h1>
  <p>Two coaches’ Dream Teams play every evening at <?= e(dtg_time_label((string) $s['predict']['kickoff'])) ?>. Pick the winner to win <?= e($coinsWord((int) $s['predict']['coins'])) ?>. A draw goes to penalties, so there’s always a winner.</p>
</section>

<?php if ($f === null): ?>
  <section class="panel center"><p>No match today: the coaches need their teams ready first. Check back tomorrow!</p></section>
<?php else:
    $ko = dtg_time_label(substr((string) $f['kickoff'], 11, 5));
    $open = !$f['settled'] && !dtg_kicked_off($f);
    $mine = $pick ? (string) $pick['pick'] : '';
    $chance = ['a' => (int) $f['chance'], 'b' => 100 - (int) $f['chance']];
?>
<section class="fx<?= $f['settled'] ? ' settled' : '' ?>">
  <div class="fx-teams">
    <?php foreach (['a', 'b'] as $side): $t = $f['detail'][$side]; ?>
      <div class="fx-team side-<?= $side ?><?= $mine === $side ? ' picked' : '' ?><?= $f['settled'] && $f['winner'] === $side ? ' won' : '' ?>">
        <span class="fx-coach">Coach <?= e($f['names'][$side]) ?></span>
        <span class="fx-rating"><b><?= (int) $t['rating'] ?></b> team rating</span>
        <span class="fx-form"><?= e((string) $t['formation']) ?></span>
        <ul class="fx-lines">
          <?php foreach ($lineNames as $line => $ln): ?><li><span><?= e($ln) ?></span><b><?= (int) ($t['lines'][$line]['strength'] ?? 0) ?></b></li><?php endforeach; ?>
        </ul>
        <?php if ($mine === $side): ?><span class="fx-mine">Your pick</span><?php endif; ?>
      </div>
      <?php if ($side === 'a'): ?><div class="fx-vs"><b>v</b><small><?= $f['settled'] ? 'FT' : e($ko) ?></small></div><?php endif; ?>
    <?php endforeach; ?>
  </div>
  <div class="fx-chance" aria-hidden="true"><i class="fx-c-<?= (int) round($chance['a'] / 5) ?>"></i></div>
  <p class="small muted fx-chance-text">Chance of winning: Coach <?= e($f['names']['a']) ?> <?= $chance['a'] ?>%, Coach <?= e($f['names']['b']) ?> <?= $chance['b'] ?>%. The better team doesn’t always win!</p>

  <?php if ($f['settled']): $won = $f['winner']; ?>
    <div class="fx-result">
      <p class="fx-score">Coach <?= e($f['names']['a']) ?> <b><?= (int) $f['home_goals'] ?>–<?= (int) $f['away_goals'] ?></b> Coach <?= e($f['names']['b']) ?></p>
      <?php if ($f['home_pens'] !== null): ?><p class="small"><?= (int) $f['home_pens'] ?>–<?= (int) $f['away_pens'] ?> on penalties</p><?php endif; ?>
      <?php if ($mine === ''): ?>
        <p><b><?= e($f['teams'][$won]) ?></b> won. You didn’t pick today. Don’t miss tomorrow’s!</p>
      <?php elseif ($mine === $won): ?>
        <h2 class="fx-verdict good">You called it!</h2>
        <?php if ((int) $pick['coins'] > 0): ?><p class="coins-won"><i class="coin" aria-hidden="true"></i> +<?= e(ca_n((int) $pick['coins'])) ?> coins</p><?php endif; ?>
      <?php else: ?>
        <h2 class="fx-verdict">Unlucky!</h2>
        <p><b><?= e($f['teams'][$won]) ?></b> won this time. A new match tomorrow.</p>
      <?php endif; ?>
      <a class="btn" href="<?= e(ca_url('/kid/' . $kidId . '/fixture/' . (int) $f['id'])) ?>">Watch the match</a>
    </div>
  <?php elseif ($open): ?>
    <form class="fx-pick" method="post" action="<?= e(ca_url('/kid/' . $kidId . '/predict')) ?>">
      <?= ca_csrf_field() ?>
      <?php if ($mine !== ''): ?>
        <p class="fx-picked">You picked <b><?= e($f['teams'][$mine]) ?></b>. The result is in at <?= e($ko) ?>.</p>
        <?php $other = $mine === 'a' ? 'b' : 'a'; ?>
        <button class="btn ghost wide" name="pick" value="<?= $other ?>">Change to Coach <?= e($f['names'][$other]) ?>’s team</button>
        <p class="small muted">You can change your mind until kick-off.</p>
      <?php else: ?>
        <p class="fx-picked">Who wins? Pick before <?= e($ko) ?>.</p>
        <div class="fx-buttons">
          <button class="btn big" name="pick" value="a">Coach <?= e($f['names']['a']) ?></button>
          <button class="btn big" name="pick" value="b">Coach <?= e($f['names']['b']) ?></button>
        </div>
      <?php endif; ?>
    </form>
  <?php else: ?>
    <div class="fx-result"><p>It’s kicked off! <?= $mine !== '' ? 'You picked <b>' . e($f['teams'][$mine]) . '</b>. ' : '' ?>Refresh in a moment for the result.</p></div>
  <?php endif; ?>
  <?php if (!empty($tester)): ?>
    <div class="test-again center">
      <a class="btn ghost" href="<?= e(ca_url('/kid/' . $kidId . '/fixture/' . (int) $f['id'] . '/practice')) ?>">Watch a practice match now</a>
      <span class="small muted">Test account: today’s two teams play now, just for practice. It doesn’t change the real result<?= $f['settled'] ? '' : ' at ' . e($ko) ?> or anyone’s picks.</span>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if (!empty($last)): ?>
<section class="fx-last panel">
  <h2><?= e($last['day'] === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday’s match' : date('l', strtotime((string) $last['day'])) . '’s match') ?></h2>
  <p>Coach <?= e($last['names']['a']) ?> <b><?= e(dtg_score($last)) ?></b> Coach <?= e($last['names']['b']) ?>.
    <?= $lastPick ? ((int) $lastPick['correct'] === 1 ? 'You picked right: +' . e(ca_n((int) $lastPick['coins'])) . ' coins!' : 'Your pick lost that one.') : '' ?></p>
  <a class="btn ghost" href="<?= e(ca_url('/kid/' . $kidId . '/fixture/' . (int) $last['id'])) ?>">Watch it</a>
</section>
<?php endif; ?>
