<?php /* Cards app: matches against the coaches' teams (5 Dec 2026). Pick a coach (not yet beaten first), today's match,
   the trophy cabinet and the match history. cardsapp/match.php does the work. */
$kidId = (int) $kid['id'];
$ready = $rating['rating'] !== null;
$beatenAll = $opponents && count(array_filter($opponents, function ($o) { return $o['beaten']; })) === count($opponents);
$earned = count(array_filter($trophies, function ($t) { return $t['earned']; }));
?>
<p class="back-link"><a href="<?= e(ca_url('/kid/' . $kidId . '/challenges')) ?>">‹ Challenges</a></p>
<section class="matches-head">
  <div class="mh-top"><h1>Matches</h1><img class="mh-trophy" src="<?= e(ca_url('/assets/fx/match-trophy.webp?v=1')) ?>" alt="" width="96" height="96"></div>
  <p>Your team takes on the coaches’ teams. <?= $settings['per_day'] === 1 ? 'One match a day' : (int) $settings['per_day'] . ' matches a day' ?>, and a draw goes to penalties.
    <?= $coinsOn && $settings['win_coins'] > 0 ? 'Every win earns ' . e(ca_n((int) $settings['win_coins'])) . ' coins.' : '' ?></p>
  <ul class="rec-chips">
    <li><b><?= (int) $record['played'] ?></b> played</li>
    <li><b><?= (int) $record['won'] ?></b> won</li>
    <li><b><?= (int) $record['lost'] ?></b> lost</li>
    <li><b><?= (int) $record['beaten'] ?>/<?= count($opponents) ?></b> coaches beaten</li>
    <?php if ($record['run'] >= 2): ?><li class="hot"><b><?= (int) $record['run'] ?></b> wins in a row</li><?php endif; ?>
  </ul>
  <?php if ($ready): ?>
    <p class="today <?= $left > 0 ? 'go' : 'done' ?>"><?= $left > 0 ? ($settings['per_day'] === 1 ? 'Today’s match is ready. Pick a coach!' : (int) $left . ' match' . ($left === 1 ? '' : 'es') . ' left today. Pick a coach!') : 'That’s today’s match played. Come back tomorrow for the next one!' ?></p>
  <?php endif; ?>
</section>

<?php if (!$ready): ?>
<section class="panel center">
  <p>Collect <b><?= (int) $rating['need'] ?></b> more player<?= $rating['need'] === 1 ? '' : 's' ?> and your team can play the coaches.</p>
</section>
<?php endif; ?>

<section class="opps">
  <h2 class="sec">Pick a coach</h2>
  <?php if (!$opponents): ?>
    <div class="panel"><p>No coach has a team ready yet. Check back soon!</p></div>
  <?php else: ?>
    <?php if ($beatenAll): ?><p class="small">You’ve beaten every coach! Play them again to stay on top.</p><?php endif; ?>
    <ul class="opp-list">
      <?php foreach ($opponents as $o): ?>
        <li class="opp<?= $o['beaten'] ? ' beaten' : '' ?>">
          <span class="opp-rating"><b><?= (int) $o['rating'] ?></b></span>
          <span class="opp-main">
            <b class="opp-name">Coach <?= e($o['first_name']) ?></b>
            <span class="opp-rec"><?= $o['played'] > 0 ? 'Played ' . (int) $o['played'] . ' · won ' . (int) $o['won'] . ' · lost ' . (int) $o['lost'] : 'Not played yet' ?></span>
            <span class="opp-tag"><?= $o['beaten'] ? '✓ Beaten' : 'Not beaten yet' ?></span>
          </span>
          <?php if ($ready && $left > 0): ?>
            <a class="btn opp-play" href="<?= e(ca_url('/kid/' . $kidId . '/match/' . (int) $o['id'])) ?>" aria-label="Play Coach <?= e($o['first_name']) ?>’s team">Play</a>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<section class="trophies" id="trophies">
  <h2 class="sec">Trophy cabinet <span class="muted"><?= $earned ?>/<?= count($trophies) ?></span></h2>
  <ul class="trophy-grid">
    <?php foreach ($trophies as $t): ?>
      <li class="trophy<?= $t['earned'] ? ' won' : '' ?>">
        <img class="cup" src="<?= e(ca_url('/assets/fx/match-trophy.webp?v=1')) ?>" alt="" width="56" height="56" loading="lazy">
        <b><?= e($t['name']) ?></b>
        <small><?= $t['earned'] ? 'Won ' . e(date('j M', strtotime((string) $t['day']))) : e($t['how']) ?></small>
        <?php if (!$t['earned'] && $t['progress'] !== ''): ?><small class="prog"><?= e($t['progress']) ?></small><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
</section>

<section class="history">
  <h2 class="sec">Match history</h2>
  <?php if (!$history): ?>
    <div class="panel"><p>No matches yet. Pick a coach above and kick off!</p></div>
  <?php else: ?>
    <ul class="hist-list">
      <?php foreach ($history as $h): $won = (int) $h['won'] === 1; ?>
        <li>
          <a href="<?= e(ca_url('/kid/' . $kidId . '/result/' . (int) $h['id'])) ?>">
            <span class="res <?= $won ? 'w' : 'l' ?>"><?= $won ? 'W' : 'L' ?></span>
            <span class="h-main"><b>v Coach <?= e($h['coach_first']) ?></b><small><?= e(date('D j M', strtotime((string) $h['day']))) ?></small></span>
            <span class="h-score"><?= e(dtm_score($h)) ?></span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
