<?php /* Cards app: one child's Dream Team (14 Nov 2026; versions, Player of the Week cards and rewards 18 Nov; upgrades and Prestige 18 Nov).
   Since 7 Dec 2026 this is the Team tab: the collection moved to the Players tab (players.php), matches to Challenges. */
$kidId = (int) $kid['id'];
$level = (int) $prestige['level'];
$got = [];
foreach ($rewards as $r) {
    if ((int) $r['prestige'] === $level) {
        $got[(string) $r['milestone']] = $r;
    }
}
$prizes = array_values(array_filter($rewards, function ($r) {
    return $r['status'] === 'unlocked' || $r['status'] === 'claimed';
}));
?>
<?php if ($justPrestiged > 0): ?>
<section class="prestige-done">
  <?php $plevel = $justPrestiged; $pclass = 'lg'; require CA_APP . '/views/_prestige_badge.php'; ?>
  <div>
    <p class="nr-kicker">New level!</p>
    <h2><?= e($kid['first_name']) ?> reached Prestige <?= $justPrestiged ?></h2>
    <p><?= e($kid['first_name']) ?>’s team is saved in Past teams<?= $prestige['coins'] > 0 ? ', and <b>' . e(ca_n((int) $prestige['coins'])) . ' bonus coins</b> are in the shop' : '' ?>. Time to build a new Dream Team!</p>
  </div>
</section>
<?php endif; ?>

<?php if ($potw): ?>
<section class="potw-banner">
  <div>
    <p class="nr-kicker">Player of the Week!</p>
    <h2><?= e($kid['first_name']) ?> has <?= count($potw) === 1 ? 'a bonus card' : count($potw) . ' bonus cards' ?> to open</h2>
    <p class="small">For being Player of the Week on <?= e(date('j F', strtotime((string) $potw[0]['session_date']))) ?>.</p>
  </div>
  <form method="post" action="<?= e(ca_url('/kid/' . $kidId . '/potw')) ?>">
    <?= ca_csrf_field() ?>
    <button class="btn big wide">Open it</button>
  </form>
</section>
<?php endif; ?>

<section class="team-head">
  <div class="rating-wrap">
    <div class="rating-badge<?= $rating['rating'] !== null ? '' : ' locked' ?>">
      <?php if ($rating['rating'] !== null): ?>
        <b><?= (int) $rating['rating'] ?></b><span>Team rating</span>
      <?php else: ?>
        <b><?= (int) $rating['count'] ?>/<?= (int) $rating['min'] ?></b><span>players</span>
      <?php endif; ?>
    </div>
    <?php if ($level > 0): $plevel = $level; $pclass = 'pin'; require CA_APP . '/views/_prestige_badge.php'; endif; ?>
  </div>
  <div>
    <h1><?= e($kid['first_name']) ?>’s Dream Team</h1>
    <p><a class="plain-link" href="<?= e(ca_url('/kid/' . $kidId . '/players')) ?>"><?= (int) $rating['cards'] ?> of <?= (int) $collectable ?> cards collected ›</a></p>
    <?php if ($rating['rating'] === null): ?>
      <p class="small">Collect <b><?= (int) $rating['need'] ?></b> more player<?= $rating['need'] === 1 ? '' : 's' ?> to unlock your team rating.</p>
    <?php else: ?>
      <p class="small muted">Your rating is the average of your starting eleven. An empty spot counts as 0, so fill every position!</p>
    <?php endif; ?>
    <a class="coin-chip" href="<?= e(ca_url('/kid/' . $kidId . '/shop')) ?>"><i class="coin" aria-hidden="true"></i><b><?= e(ca_n((int) $coins)) ?></b> coins <span>Spend in the shop ›</span></a>
  </div>
</section>

<?php if ($prestige['open'] && !$prestige['done']): ?>
<section class="prestige-panel<?= $prestige['can'] ? ' ready' : '' ?>">
  <div>
    <p class="nr-kicker"><?= $prestige['name'] !== '' ? e($prestige['name']) . ' has finished' : 'The term has finished' ?></p>
    <?php if ($prestige['can']): ?>
      <h2>Prestige your team</h2>
      <p class="small"><?= e($kid['first_name']) ?> has a full eleven. Archive this team to reach Prestige <?= $level + 1 ?>: a purple badge, <?= e(ca_n((int) $prestige['coins'])) ?> bonus coins and a fresh start for the new season.</p>
    <?php else: ?>
      <h2>Prestige is open</h2>
      <p class="small">Collect <?= DTD_FULL_TEAM ?> different players to prestige your team and reach Prestige <?= $level + 1 ?>. <?= e($kid['first_name']) ?> needs <b><?= (int) $prestige['need'] ?></b> more.</p>
      <span class="meter" aria-hidden="true"><i class="meter-<?= (int) floor(min((int) $rating['count'], DTD_FULL_TEAM) / DTD_FULL_TEAM * 10) ?>"></i></span>
    <?php endif; ?>
  </div>
  <?php if ($prestige['can']): ?><a class="btn big wide" href="<?= e(ca_url('/kid/' . $kidId . '/prestige')) ?>">Prestige my team</a><?php endif; ?>
</section>
<?php endif; ?>

<?php if ($upgrades): ?>
<section class="upgrades">
  <h2 class="sec">Upgrades ready</h2>
  <ul>
    <?php foreach ($upgrades as $u): $to = $u['to']; ?>
      <li>
        <span><b><?= e($u['card']['name']) ?></b> <span class="small muted"><?= (int) $u['swaps'] ?> swaps</span><br>
          <span class="small">Trade <?= (int) dtd_upgrade_swaps(ca_db()) ?> for <span class="pill dtc-r-<?= e($to['rarity']) ?>"><?= e(CA_RARITIES[$to['rarity']] ?? $to['rarity']) ?></span> <?= !empty($to['version']) ? e($to['version']) : '' ?></span></span>
        <a class="btn" href="<?= e(ca_url('/kid/' . $kidId . '/upgrade/' . (int) $u['card']['id'])) ?>">Upgrade</a>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if ($best): $lineup = $rating['lineup']; ?>
<section class="xi" id="xi">
  <div class="xi-head">
    <h2 class="sec">Starting eleven</h2>
    <span class="small muted"><?= (int) $lineup['filled'] ?>/11 spots filled</span>
  </div>
  <form class="formations" method="post" action="<?= e(ca_url('/kid/' . $kidId . '/formation')) ?>">
    <?= ca_csrf_field() ?>
    <span class="small muted">Formation</span>
    <?php foreach (array_keys(DTD_FORMATIONS) as $f): $on = $f === $lineup['formation']; ?>
      <button class="fchip<?= $on ? ' on' : '' ?>" name="formation" value="<?= e($f) ?>" aria-pressed="<?= $on ? 'true' : 'false' ?>"><?= e($f) ?></button>
    <?php endforeach; ?>
  </form>
  <div class="pitch rows-<?= count($lineup['rows']) ?>">
    <div class="pitch-lines" aria-hidden="true"><i class="box-top"></i><i class="box-bottom"></i></div>
    <?php foreach ($lineup['rows'] as $row): ?>
      <div class="xi-row">
        <?php foreach ($row as $spot): $d = $spot['p']; ?>
          <div class="xi-spot">
            <?php if ($d): $copies = 0; $cardSize = 'xi'; ?>
              <a class="cardlink" href="<?= e(ca_url('/kid/' . $kidId . '/card/' . (int) $d['id'])) ?>"><?php require CA_APP . '/views/_card.php'; ?></a>
            <?php else: ?>
              <span class="xi-empty" aria-label="Empty <?= e($spot['pos']) ?> spot">+</span>
            <?php endif; ?>
            <small class="xi-pos"><?= e($spot['pos']) ?></small>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if ($lineup['filled'] < 11): ?>
    <p class="small muted xi-note">Empty spots need a player for that position: a keeper, defenders, midfielders or forwards. Every new card could fill one!</p>
  <?php endif; ?>
  <?php if ($lineup['subs']): ?>
    <h3 class="xi-subs-h">Subs</h3>
    <div class="cardgrid xi-subs">
      <?php foreach (array_slice($lineup['subs'], 0, 7) as $d): $copies = (int) $d['copies']; $cardSize = 'sm'; ?>
        <a class="cardlink" href="<?= e(ca_url('/kid/' . $kidId . '/card/' . (int) $d['id'])) ?>"><?php require CA_APP . '/views/_card.php'; ?></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php else: ?>
<section class="panel center">
  <p><?= $level > 0 ? 'A new season, a new team! Add the code on the back of a Catalan card to get your first player.' : 'No players yet! Add the code on the back of a Catalan card to get your first one.' ?></p>
  <a class="btn big" href="<?= e(ca_url('/add')) ?>">+ Add a card</a>
</section>
<?php endif; ?>

<section class="rewards">
  <h2 class="sec">Badges and rewards<?= $level > 0 ? ' <span class="muted">Prestige ' . $level . '</span>' : '' ?></h2>
  <ol class="ladder">
    <?php foreach ($ladder['steps'] as $s): $key = 'r' . $s['rating']; $r = $got[$key] ?? null; $prize = dtd_step_prize($s, isset($before[$key])); ?>
      <li class="<?= $r ? 'done' : '' ?><?= $prize !== '' ? ' prize' : '' ?>">
        <span class="badge-mark" aria-hidden="true"><?= (int) $s['rating'] ?></span>
        <div>
          <b><?= e($s['name']) ?></b>
          <span class="small"><?= $r ? 'Unlocked ' . e(date('j M Y', strtotime((string) $r['unlocked_at']))) : 'Team rating ' . (int) $s['rating'] . ' or more' ?></span>
          <?php if ($prize !== ''): ?><span class="small prize-text"><?= e($prize) ?></span><?php endif; ?>
        </div>
      </li>
    <?php endforeach; ?>
    <?php if ($ladder['set']['on']): foreach ($progress as $sname => $p): $r = $got[dtd_set_key($sname)] ?? null; ?>
      <li class="<?= $r ? 'done' : '' ?><?= $ladder['set']['prize'] !== '' ? ' prize' : '' ?>">
        <span class="badge-mark set" aria-hidden="true"><?= (int) $p[0] ?>/<?= (int) $p[1] ?></span>
        <div>
          <b><?= e($ladder['set']['name']) ?>: <?= e($sname) ?></b>
          <span class="small"><?= $r ? 'Unlocked ' . e(date('j M Y', strtotime((string) $r['unlocked_at']))) : 'Collect every card in ' . e($sname) ?></span>
          <?php if ($ladder['set']['prize'] !== ''): ?><span class="small prize-text"><?= e($ladder['set']['prize']) ?></span><?php endif; ?>
        </div>
      </li>
    <?php endforeach; endif; ?>
  </ol>
  <?php if ($prizes): ?>
    <div class="panel prize-list">
      <?php foreach ($prizes as $r): ?>
        <p><b><?= e($r['reward']) ?></b><?= (int) $r['prestige'] > 0 ? ' <span class="muted small">(Prestige ' . (int) $r['prestige'] . ')</span>' : '' ?>: <?= e((string) $r['description']) ?>.
          <?= $r['status'] === 'claimed' ? '<span class="muted">Collected ' . e(date('j M Y', strtotime((string) $r['claimed_at']))) . '.</span>' : '<span class="to-collect">Ready to collect. Our coaches will have it on their list at camp.</span>' ?></p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php if ($pastTeams): ?>
<section class="past-teams">
  <h2 class="sec">Past teams</h2>
  <?php foreach ($pastTeams as $p): ?>
    <details>
      <summary>
        <?php $plevel = (int) $p['level']; $pclass = 'sm'; require CA_APP . '/views/_prestige_badge.php'; ?>
        <span><b><?= $p['season_name'] ? e((string) $p['season_name']) : 'Prestige ' . (int) $p['level'] . ' team' ?></b>
          <span class="small muted"><?= $p['rating'] !== null ? 'Team rating ' . (int) $p['rating'] . ' · ' : '' ?><?= (int) $p['players'] ?> players · archived <?= e(date('j M Y', strtotime((string) $p['created_at']))) ?></span></span>
      </summary>
      <div class="cardgrid">
        <?php foreach ($p['best'] as $d): $copies = 0; $cardSize = 'sm'; ?>
          <div class="cardlink"><?php require CA_APP . '/views/_card.php'; ?></div>
        <?php endforeach; ?>
      </div>
    </details>
  <?php endforeach; ?>
</section>
<?php endif; ?>
