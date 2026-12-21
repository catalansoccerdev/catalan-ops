<?php
/* Cards app: the stat quiz (Matt, 7 Dec 2026): "it gives you 2 players of the same rarity and one random stat. you have to choose
   which player has the higher stat ... get it right to win the coins". One question a day (games.php keeps it, so reloading
   can't change it). The cards show ? for their numbers until the answer is in. Tap a player, then Lock it in. */
$kidId = (int) $kid['id'];
$coinsWord = function (int $n): string { return ca_n($n) . ' coin' . ($n === 1 ? '' : 's'); };
?>
<p class="back-link"><a href="<?= e(ca_url('/kid/' . $kidId . '/challenges')) ?>">‹ Challenges</a></p>
<?php if ($q === null): ?>
  <section class="panel center"><h1>Stat quiz</h1><p>There aren’t enough players in the shop yet for a quiz. Check back soon!</p></section>
<?php elseif (!$q['answered']): ?>
<section class="quiz">
  <p class="nr-kicker">Stat quiz · <?= e($coinsWord((int) $s['quiz']['coins'])) ?> for a right answer</p>
  <h1>Who has the higher <span class="q-stat"><?= e(strtolower($q['stat_name'])) ?></span>?</h1>
  <p class="small muted">Two <?= e(strtolower(CA_RARITIES[$q['a']['rarity']] ?? '')) ?> players. Tap the one you think has more, then lock it in. One go a day!</p>
  <form method="post" action="<?= e(ca_url('/kid/' . $kidId . '/quiz')) ?>" class="q-form">
    <?= ca_csrf_field() ?>
    <div class="q-pair">
      <?php foreach (['a', 'b'] as $side): $d = $q[$side]; $cardSize = 'sm'; $copies = 0; $hideStats = true; $hlStat = $q['stat']; ?>
        <label class="q-pick">
          <input type="radio" name="pick" value="<?= $side ?>" required>
          <span class="q-card"><?php require CA_APP . '/views/_card.php'; ?></span>
          <span class="q-name"><?= e($d['name']) ?></span>
        </label>
        <?php if ($side === 'a'): ?><span class="q-vs" aria-hidden="true">v</span><?php endif; ?>
      <?php endforeach; $hideStats = false; $hlStat = ''; ?>
    </div>
    <button class="btn big wide q-lock">Lock it in</button>
  </form>
</section>
<?php else: $right = $q['right']; $mine = (string) $q['answer']; $ok = (int) $q['correct'] === 1; $st = $q['stat']; ?>
<section class="quiz answered">
  <p class="nr-kicker">Stat quiz</p>
  <h1><?= $ok ? 'Right answer!' : 'Not this time!' ?></h1>
  <p><b><?= e($q[$right]['name']) ?></b> has <b><?= (int) $q[$right][$st] ?></b> <?= e(strtolower($q['stat_name'])) ?>.
    <?= e($q[$right === 'a' ? 'b' : 'a']['name']) ?> has <?= (int) $q[$right === 'a' ? 'b' : 'a'][$st] ?>.</p>
  <?php if ($ok && (int) $q['coins'] > 0): ?><p class="coins-won"><i class="coin" aria-hidden="true"></i> +<?= e(ca_n((int) $q['coins'])) ?> coins</p><?php endif; ?>
  <div class="q-pair">
    <?php foreach (['a', 'b'] as $side): $d = $q[$side]; $cardSize = 'sm'; $copies = 0; $hideStats = false; $hlStat = $st; ?>
      <div class="q-pick shown<?= $side === $right ? ' right' : ' wrong' ?><?= $side === $mine ? ' mine' : '' ?>">
        <span class="q-card"><?php require CA_APP . '/views/_card.php'; ?></span>
        <span class="q-name"><?= e($d['name']) ?><?= $side === $mine ? ' <small>Your pick</small>' : '' ?></span>
      </div>
      <?php if ($side === 'a'): ?><span class="q-vs" aria-hidden="true">v</span><?php endif; ?>
    <?php endforeach; $hlStat = ''; ?>
  </div>
  <?php if (!empty($tester)): ?>
    <form class="test-again center" method="post" action="<?= e(ca_url('/kid/' . $kidId . '/again')) ?>">
      <?= ca_csrf_field() ?><input type="hidden" name="game" value="quiz">
      <button class="btn wide">Another question</button>
      <span class="small muted">Test account: play as often as you like.</span>
    </form>
    <a class="btn ghost wide" href="<?= e(ca_url('/kid/' . $kidId . '/challenges')) ?>">Back to challenges</a>
  <?php else: ?>
    <p class="small muted center">A new question tomorrow.</p>
    <a class="btn wide" href="<?= e(ca_url('/kid/' . $kidId . '/challenges')) ?>">Back to challenges</a>
  <?php endif; ?>
</section>
<?php endif; ?>
