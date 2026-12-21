<?php /* Dream Team cards: one child's Dream Team (18 Nov 2026). */
$name = trim($child['first_name'] . ' ' . $child['last_name']);
$sources = ['scan' => 'Scanned', 'typed' => 'Typed code', 'potw' => 'Player of the Week', 'staff' => 'Added by staff', 'shop' => 'Coin shop', 'upgrade' => 'Upgrade (swaps traded)'];
$prizes = array_values(array_filter($rewards, fn ($r) => $r['status'] !== 'badge'));
$badgesGot = array_values(array_filter($rewards, fn ($r) => $r['status'] === 'badge'));
?>
<?php require APP_ROOT . '/views/cards/_tabs.php'; ?>
<div class="card-head">
  <h2><?= e($name) ?>’s Dream Team</h2>
  <a class="btn" href="/cards/children">Back to children</a>
</div>

<div class="stats">
  <div class="stat"><b><?= $rating['rating'] !== null ? (int) $rating['rating'] : (int) $rating['count'] . '/' . (int) $rating['min'] ?></b><span><?= $rating['rating'] !== null ? 'Team rating' : 'Players (rating shows at ' . (int) $rating['min'] . ')' ?></span></div>
  <div class="stat"><b><?= (int) $rating['cards'] ?>/<?= (int) $collectable ?></b><span>Cards collected</span></div>
  <a class="stat" href="/cards/coins/child/<?= (int) $child['id'] ?>"><b><?= number_format((int) $coins) ?></b><span>Coins (history)</span></a>
  <div class="stat"><b><?= count(array_filter($rewards, fn ($r) => $r['status'] === 'unlocked')) ?></b><span>Rewards to collect</span></div>
  <div class="stat"><b><?= (int) $prestige['level'] ?></b><span>Prestige level</span></div>
</div>

<section class="card">
  <dl class="facts">
    <dt>Child</dt><dd><a href="/children/<?= (int) $child['id'] ?>"><?= e($name) ?></a><?= $child['family_name'] ? ' (' . e($child['family_name']) . ')' : '' ?></dd>
    <dt>Class</dt><dd><?= $className ? e((string) $className) : '<span class="muted">No class register yet</span>' ?></dd>
    <dt>Cards app</dt><dd><?= $signedIn ? 'Family signed in on ' . $signedIn . ' phone' . ($signedIn === 1 ? '' : 's') : '<span class="muted">Family hasn’t signed in yet</span>' ?></dd>
    <dt>Badges</dt><dd><?= $badgesGot ? e(implode(', ', array_map(fn ($r) => (string) $r['reward'] . ((int) $r['prestige'] > 0 ? ' (P' . (int) $r['prestige'] . ')' : ''), $badgesGot))) : '<span class="muted">None yet</span>' ?></dd>
    <dt>Prestige</dt><dd><?php if (!$prestige['open']): ?><span class="muted">Closed<?= $prestige['from'] ? ' until ' . e(fdate($prestige['from'])) : '' ?></span>
      <?php elseif ($prestige['done']): ?>Reached Prestige <?= (int) $prestige['level'] ?> this term
      <?php elseif ($prestige['can']): ?><span class="badge good">Ready</span> Has a full eleven: the family sees “Prestige my team”
      <?php else: ?>Open: needs <?= (int) $prestige['need'] ?> more player<?= $prestige['need'] === 1 ? '' : 's' ?> for a full eleven<?php endif; ?></dd>
    <?php if ($upgrades): ?><dt>Upgrades ready</dt><dd><?= e(implode(', ', array_map(fn ($u) => $u['card']['name'] . ' → ' . ($u['to']['version'] ?: ucfirst((string) $u['to']['rarity'])), $upgrades))) ?></dd><?php endif; ?>
  </dl>
</section>

<?php if ($potwWaiting): ?>
<section class="card">
  <h2>Player of the Week cards to open</h2>
  <p><?= count($potwWaiting) ?> waiting in the app (Player of the Week on <?= e(implode(', ', array_map(fn ($s) => fdate((string) $s['session_date'], 'j M'), $potwWaiting))) ?>).
    <?= $potwLive ? 'The family sees an “Open it” button on ' . e($child['first_name']) . '’s team page.' : '<span class="badge warn">No Live Player of the Week cards yet</span> Make one Live in Cards so these can be opened.' ?></p>
</section>
<?php endif; ?>

<?php if ($prizes): ?>
<section class="card">
  <h2>Rewards</h2>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Reward</th><th>Prize</th><th>Unlocked</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($prizes as $r): ?>
      <tr>
        <td><b><?= e($r['reward']) ?></b><?= (int) $r['prestige'] > 0 ? ' <span class="small muted">Prestige ' . (int) $r['prestige'] . '</span>' : '' ?></td>
        <td><?= e((string) $r['description']) ?></td>
        <td><?= e(fdate((string) $r['unlocked_at'], 'j M Y')) ?></td>
        <td><?= $r['status'] === 'claimed' ? '<span class="badge good">Collected ' . e(fdate((string) $r['claimed_at'], 'j M Y')) . '</span>' . ($r['claimed_note'] ? ' <span class="small muted">' . e((string) $r['claimed_note']) . '</span>' : '') : '<span class="badge warn">To collect</span>' ?></td>
        <td>
          <?php if ($r['status'] === 'unlocked'): ?>
            <form method="post" action="/cards/rewards/<?= (int) $r['id'] ?>/collect" class="row"><?= csrf_field() ?><input type="hidden" name="back" value="child">
              <input name="note" maxlength="255" placeholder="Note (optional)"><button class="primary">Mark collected</button></form>
          <?php elseif ($r['status'] === 'claimed'): ?>
            <form method="post" action="/cards/rewards/<?= (int) $r['id'] ?>/undo"><?= csrf_field() ?><input type="hidden" name="back" value="child"><button class="small">Undo</button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
<?php endif; ?>

<section class="card">
  <h2>Starting eleven<?php if ($rating['best']): ?> <span class="muted small">(<?= e($rating['lineup']['formation']) ?>, <?= (int) $rating['lineup']['filled'] ?>/11 spots filled)</span><?php endif; ?></h2>
  <?php if (!$rating['best']): ?><p class="muted">No cards yet.</p><?php else: ?>
  <div class="dtc-grid">
    <?php foreach ($rating['best'] as $d): ?>
      <a class="dtc-item" href="/cards/<?= (int) $d['id'] ?>"><?php $cardSize = 'sm'; require APP_ROOT . '/views/cards/_card.php'; ?>
        <?php if ((int) $d['copies'] > 1): ?><span class="dtc-meta muted small">×<?= (int) $d['copies'] ?></span><?php endif; ?></a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

<?php if ($pastTeams): ?>
<section class="card">
  <h2>Past teams</h2>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Prestige</th><th>Season</th><th>Team rating</th><th>Players</th><th>Cards archived</th><th>Bonus coins</th><th>When</th></tr></thead>
    <tbody>
    <?php foreach ($pastTeams as $p): ?>
      <tr>
        <td><span class="dtc-prestige"><?= (int) $p['level'] ?></span></td>
        <td><?= $p['season_name'] ? e((string) $p['season_name']) : '<span class="muted">–</span>' ?></td>
        <td><?= $p['rating'] !== null ? (int) $p['rating'] : '–' ?></td>
        <td><?= (int) $p['players'] ?></td>
        <td><?= (int) $p['cards'] ?></td>
        <td><?= number_format((int) $p['coins']) ?></td>
        <td><?= e(fdate((string) $p['created_at'], 'j M Y, H:i')) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
<?php endif; ?>

<?php if ($history): ?>
<section class="card">
  <h2>Every card added</h2>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>When</th><th>Card</th><th>How</th><th>Now</th><th>Code</th></tr></thead>
    <tbody>
    <?php foreach ($history as $h): ?>
      <tr>
        <td><?= e(fdate((string) $h['created_at'], 'j M Y, H:i')) ?></td>
        <td><a href="/cards/<?= (int) $h['design_id'] ?>"><?= e($h['name']) ?></a><?= $h['version'] ? ' <span class="muted small">' . e($h['version']) . '</span>' : '' ?> <?= dtc_rarity_pill((string) $h['rarity']) ?> <span class="muted small"><?= (int) $h['overall'] ?></span></td>
        <td><?= e($sources[$h['source']] ?? (string) $h['source']) ?><?= $h['pack'] !== null ? ' (pack, card ' . (int) $h['pack_slot'] . ')' : '' ?></td>
        <td class="small"><?= $h['state'] === 'traded' ? '<span class="muted">Traded for an upgrade ' . e(fdate((string) $h['state_at'], 'j M')) . '</span>' : ($h['state'] === 'archived' ? '<span class="muted">Archived at Prestige ' . (int) $h['archived_level'] . '</span>' : 'In the team') ?></td>
        <td><?php if ($h['code']): ?><a class="dtc-codetext" href="<?= e(url('/cards/codes', ['code' => $h['code']])) ?>"><?= e($h['code']) ?></a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
<?php endif; ?>
