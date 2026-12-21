<?php /* Cards app: how the Dream Team works, for parents (18 Nov 2026). Needs $coins (coin settings), $ladder, $min, $swaps, $prestige. */
$steps = $ladder['steps'];
?>
<section class="panel info">
  <h1>How it works</h1>
  <?php if (!empty($family)): ?><a class="btn wide replay" href="<?= e(ca_url('/?tour=1')) ?>">Watch the quick tour again</a><?php endif; ?>

  <h2>Collecting cards</h2>
  <?php if (ca_qr_printed()): ?>
  <p>Children get a Catalan Dream Team card at class. On the back there’s a QR code and a short code like K7P-4QM. Scan the QR with your phone camera, or tap <b>+ Add a card</b> and type the code, then choose which of your children it belongs to. The card joins their team in the app.</p>
  <?php else: ?>
  <p>Children get a Catalan Dream Team card at class. On the back there’s a short code in a white box, like K7P-4QM. Tap <b>+ Add a card</b>, type in the code, then choose which of your children it belongs to. The card joins their team in the app.</p>
  <?php endif; ?>
  <p>Each code works once, so a card can only be added to one child.</p>
  <?php if (!empty($scanOdds)): $o3 = $scanOdds[3]; $o2 = $scanOdds[2]; ?>
  <p>Every printed card is one player, and the version is picked when you add it. Most cards are the Base version, but you could get lucky:</p>
  <ul>
    <li>Players with three versions: Base <b><?= (int) $o3[0] ?>%</b>, Prime <b><?= (int) $o3[1] ?>%</b>, Legend <b><?= (int) $o3[2] ?>%</b></li>
    <li>Players with two versions: Base <b><?= (int) $o2[0] ?>%</b>, Prime <b><?= (int) $o2[1] ?>%</b></li>
  </ul>
  <?php endif; ?>

  <h2>Team rating</h2>
  <p>Each child picks a formation on their team page (4-3-3, 4-4-2 and more), and the best player they have for each position goes into their starting eleven. Once they have <?= (int) $min ?> different players, they get a team rating: the average of their starting eleven, with an empty spot counting as 0, so it pays to collect keepers, defenders, midfielders and forwards. Some players come in more than one version (a base card, a “best season” card, a legend edition). Every version is a card to collect, and the team rating uses the best one.</p>

  <h2>Coins and the shop</h2>
  <?php if ((int) $coins['starter'] > 0): ?><p>Every child starts with <b><?= e(ca_n((int) $coins['starter'])) ?></b> coins to spend on card packs in the shop.</p><?php endif; ?>
  <?php if (!empty($coins['on'])): ?>
  <p>Children earn their own coins for turning up:</p>
  <ul>
    <li><b><?= e(ca_n((int) $coins['class'])) ?></b> coins for every class they’re ticked present at</li>
    <li><b><?= e(ca_n((int) $coins['potw'])) ?></b> coins for Player of the Week</li>
    <li><b><?= e(ca_n((int) $coins['camp_day'])) ?></b> coins for every camp day, and <b><?= e(ca_n((int) $coins['camp_week'])) ?></b> for a full camp week</li>
  </ul>
  <?php else: ?>
  <p>Soon children will also earn their own coins for coming to class and camp, and for Player of the Week.</p>
  <?php endif; ?>
  <p>Coins can’t be bought: they’re only ever given or earned, so the Dream Team never costs you anything.</p>
  <?php if (!empty($games) && (ca_games_any() || !empty($matchSet['on']))): $g = $games; ?>
  <h2>Challenges</h2>
  <p>Each child’s Challenges tab has new things to do every day, and coins to win:</p>
  <ul>
    <?php if ($g['daily']['on']): ?><li><b>Daily reward:</b> <?= e(ca_n((int) $g['daily']['coins'])) ?> coins for opening the app each day. Come back every day to build a streak.</li><?php endif; ?>
    <?php if ($g['pens']['on']): ?><li><b>Penalty shootout:</b> five penalties a day against the keeper. Pick a corner and hope he dives the wrong way! He gets better with every kick, so scoring all five is rare. <?= e(ca_n((int) $g['pens']['coins'])) ?> coins a goal.</li><?php endif; ?>
    <?php if ($g['predict']['on']): ?><li><b>Daily prediction:</b> two coaches’ Dream Teams play every evening at <?= e(dtg_time_label((string) $g['predict']['kickoff'])) ?>. Pick the winner before kick-off for <?= e(ca_n((int) $g['predict']['coins'])) ?> coins, then watch the match.</li><?php endif; ?>
    <?php if ($g['quiz']['on']): ?><li><b>Stat quiz:</b> two players and one stat. Pick who has more for <?= e(ca_n((int) $g['quiz']['coins'])) ?> coins. One go a day!</li><?php endif; ?>
    <?php if (!empty($matchSet['on'])): ?><li><b>Matches:</b> once a team has <?= (int) $min ?> players, it can take on the coaches’ teams<?= (int) $matchSet['per_day'] === 1 ? ', one match a day' : '' ?>.</li><?php endif; ?>
  </ul>
  <p>Like all coins, these can’t be bought. Each challenge can be played once a day, and a new day starts at midnight.</p>
  <?php endif; ?>
  <?php if (!empty($ballonLive) && !empty($ballonOdds)): ?>
  <h2>Ballon d’Or cards</h2>
  <p>The rarest cards of all. Ballon d’Or cards only come from the lucky card in a Legend pack, about <?= 100 % (int) $ballonOdds === 0 ? '1 in ' . (100 / (int) $ballonOdds) : (int) $ballonOdds . '%' ?> packs. They can’t be scanned or upgraded to, and you don’t need them to complete a series, but they do count in your team rating.</p>
  <?php endif; ?>

  <h2>Player of the Week</h2>
  <?php if (!empty($potwCards)): ?>
  <p><?= !empty($coins['on']) ? 'When' : 'Soon, when' ?> a coach picks your child as Player of the Week, a special Player of the Week card waits for them on their team page, ready to open.</p>
  <?php else: ?>
  <p>Each week a coach picks a Player of the Week in every class. They get a special Player of the Week card to take home: it’s never a Base card, always a Prime or Legend version<?= !empty($potwOdds) ? ' (Legend about ' . ((int) $potwOdds[1] > 0 && 100 % (int) $potwOdds[1] === 0 ? '1 in ' . (100 / (int) $potwOdds[1]) : (int) $potwOdds[1] . '%') . ' of the time, for players who have one)' : '' ?><?= !empty($coins['on']) && (int) $coins['potw'] > 0 ? ', plus ' . e(ca_n((int) $coins['potw'])) . ' coins' : '' ?>.</p>
  <?php endif; ?>

  <h2>Swaps and upgrades</h2>
  <p>Got the same card more than once? The extra copies are swaps. Collect <b><?= (int) $swaps ?></b> swaps of a card and you can trade them for that player’s next version up, for example <?= (int) $swaps ?> swaps of a rare card for its elite version. You keep the card you had. Open the card in your team to see if it can be upgraded.</p>

  <h2>Prestige</h2>
  <p>At the end of each term, children with a full eleven (<?= DTD_FULL_TEAM ?> different players) can prestige their team. Their cards are archived in Past teams, and they reach the next prestige level, with a purple badge<?= (int) $prestige['coins'] > 0 ? ' and ' . e(ca_n((int) $prestige['coins'])) . ' bonus coins' : '' ?>. Then they start collecting again for the new season, and can win the badges and rewards again.</p>

  <?php if ($steps || $ladder['set']['on']): ?>
  <h2>Badges and rewards</h2>
  <ul>
    <?php foreach ($steps as $s): ?>
      <li>Team rating <?= (int) $s['rating'] ?>: <b><?= e($s['name']) ?></b><?= $s['prize'] !== '' ? ', ' . e(lcfirst($s['prize'])) : ' badge' ?><?= ($s['prize2'] ?? '') !== '' && $s['prize2'] !== $s['prize'] ? ' (after a prestige: ' . e(lcfirst($s['prize2'])) . ')' : '' ?></li>
    <?php endforeach; ?>
    <?php if ($ladder['set']['on']): ?><li>Every card in a series: <b><?= e($ladder['set']['name']) ?></b><?= $ladder['set']['prize'] !== '' ? ', ' . e(lcfirst($ladder['set']['prize'])) : '' ?></li><?php endif; ?>
  </ul>
  <p>Prizes are saved on your child’s team page. Our coaches see who has one waiting, so just come along and collect it.</p>
  <?php endif; ?>

  <h2>Keep it on your home screen</h2>
  <p>On an iPhone, tap the share button in Safari, then <b>Add to Home Screen</b>. On Android, tap the menu in Chrome, then <b>Add to Home screen</b>. You stay signed in on this phone for six months.</p>

  <h2>Questions</h2>
  <p>Email <a href="mailto:inbox@catalansoccer.com">inbox@catalansoccer.com</a> or ask us at class. If a card won’t scan, type the code instead. If it says it’s already been added, let us know and we’ll look into it.</p>
  <a class="btn wide" href="<?= e(ca_url('/')) ?>">Back to the Dream Team</a>
</section>
