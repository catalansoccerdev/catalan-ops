<?php /* Dream Team cards: coins and the coin shop (14 Nov 2026). */
$f = fn (string $k, $fallback) => e((string) ($form[$k] ?? $fallback));
$rarityNames = DTC_RARITIES;
?>
<?php require APP_ROOT . '/views/cards/_tabs.php'; ?>
<p class="muted">Each child starts with starter coins, earns their own coins by coming to classes and camps (once earning is switched on), and spends them on packs in the cards app. Coins are never bought.</p>
<?php if (!$s['on']): ?><p><span class="badge warn">Earning is off</span> Children only have their <?= number_format((int) $s['starter']) ?> starter coins (plus any given by staff or for Prestige). Player of the Week bonus cards are off too. Switch earning on below when you’re ready.</p>
<?php else: ?><p><span class="badge good">Earning is on</span> Counting registers and Player of the Week from <?= e(fdate($s['from'])) ?>.</p><?php endif; ?>

<section class="card">
  <h2>Find a child</h2>
  <form method="get" action="/cards/coins" class="row">
    <label>Child’s name<input name="q" value="<?= e($q) ?>" maxlength="60" autocomplete="off" placeholder="First or last name"></label>
    <button class="primary">Find</button>
  </form>
  <?php if ($q !== '' && !$found): ?><p class="muted">No children match “<?= e($q) ?>”.</p><?php endif; ?>
  <?php if ($found): ?>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Child</th><th>Family</th><th>Coins</th></tr></thead>
    <tbody>
    <?php foreach ($found as $r): ?>
      <tr>
        <td><a href="/cards/coins/child/<?= (int) $r['id'] ?>"><b><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></b></a> <a class="small" href="/cards/children/<?= (int) $r['id'] ?>">Dream Team</a></td>
        <td><?= e((string) $r['family_name']) ?></td>
        <td><?= number_format((int) $r['coins']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Packs bought</h2>
  <p class="muted small"><?= number_format((int) $totals['packs']) ?> pack<?= (int) $totals['packs'] === 1 ? '' : 's' ?> bought so far, for <?= number_format((int) $totals['coins']) ?> coins.</p>
  <?php if ($recent): ?>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>When</th><th>Child</th><th>Pack</th><th>Coins</th><th>Code</th></tr></thead>
    <tbody>
    <?php foreach ($recent as $r): ?>
      <tr>
        <td><?= e(fdate($r['created_at'], 'j M Y, H:i')) ?></td>
        <td><a href="/cards/coins/child/<?= (int) $r['child_id'] ?>"><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></a></td>
        <td><?= e(DTCOIN_PACKS[$r['pack']]['name'] ?? (string) $r['pack']) ?></td>
        <td><?= number_format(-(int) $r['coins']) ?></td>
        <td><?php if ($r['code']): ?><a class="dtc-codetext" href="<?= e(url('/cards/codes', ['code' => $r['code']])) ?>"><?= e($r['code']) ?></a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</section>

<section class="card" id="coaches">
  <h2>Coaches’ Dream Teams</h2>
  <p class="muted small">Coaches open their own Dream Team from the Dream Team tab in the coach area (signed in with their own PIN); the tab only shows while coaches’ packs are switched on. They get <?= number_format((int) $coachSet['daily']) ?> coins every day<?= (int) $coachSet['saturday'] > 0 ? ', plus ' . number_format((int) $coachSet['saturday']) . ' extra on Saturdays,' : '' ?> to open packs with the kids, with the same packs, prices and chances as the shop. Coins they don’t use are gone at midnight. Coaches’ cards are kept separate from children’s.
    <?php if (!$coachSet['on']): ?><span class="badge warn">Switched off</span><?php endif; ?></p>
  <?php if ($coaches === null): ?>
    <p class="small"><span class="badge warn">Not set up yet</span> The coaches’ tables aren’t in the database yet.</p>
  <?php elseif (!$coaches): ?>
    <p class="muted">No coach has opened a pack yet.</p>
  <?php else: ?>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Coach</th><th>Cards</th><th>Players</th><th>Packs today</th><th>Packs in all</th><th>Last pack</th></tr></thead>
    <tbody>
    <?php foreach ($coaches as $c): ?>
      <tr>
        <td><b><?= e((string) $c['name']) ?></b></td>
        <td><?= number_format((int) $c['cards']) ?></td>
        <td><?= number_format((int) $c['players']) ?></td>
        <td><?= (int) $c['today'] ?></td>
        <td><?= number_format((int) $c['packs']) ?></td>
        <td><?= $c['last_at'] ? e(fdate((string) $c['last_at'], 'j M Y, H:i')) : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</section>

<section class="card" id="matches">
  <h2>Matches against the coaches</h2>
  <p class="muted small">A child whose Dream Team has at least <?= (int) dtd_min_cards(Db::pdo()) ?> players can play a match against any coach whose team has the same, <?= (int) $matchSet['per_day'] === 1 ? 'once a day' : (int) $matchSet['per_day'] . ' times a day' ?>. The better team is more likely to win but never certain to; a draw goes to penalties. A win earns trophies<?= (int) $matchSet['win_coins'] > 0 ? ' and ' . number_format((int) $matchSet['win_coins']) . ' coins (only while children are earning coins)' : '' ?>.
    <?php if (!$matchSet['on']): ?><span class="badge warn">Switched off</span><?php endif; ?></p>
  <?php if ($matches === null): ?>
    <p class="small"><span class="badge warn">Not set up yet</span> The matches table isn’t in the database yet.</p>
  <?php elseif (!$matches['played']): ?>
    <p class="muted">No matches played yet.</p>
  <?php else: ?>
  <p><b><?= number_format($matches['played']) ?></b> matches played by <?= number_format($matches['children']) ?> <?= $matches['children'] === 1 ? 'child' : 'children' ?> (<?= number_format($matches['today']) ?> today). Kids won <?= number_format($matches['kids']) ?>, coaches won <?= number_format($matches['played'] - $matches['kids']) ?>; <?= number_format($matches['pens']) ?> went to penalties.<?= $matches['coins'] > 0 ? ' ' . number_format($matches['coins']) . ' coins won.' : '' ?></p>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Coach</th><th>Played</th><th>Coach won</th><th>Kids won</th><th>Children</th><th>Last match</th></tr></thead>
    <tbody>
    <?php foreach ($matches['coaches'] as $c): ?>
      <tr>
        <td><b><?= e((string) $c['name']) ?></b></td>
        <td><?= number_format((int) $c['played']) ?></td>
        <td><?= number_format((int) $c['played'] - (int) $c['kids']) ?></td>
        <td><?= number_format((int) $c['kids']) ?></td>
        <td><?= number_format((int) $c['children']) ?></td>
        <td><?= $c['last_at'] ? e(fdate((string) $c['last_at'], 'j M Y, H:i')) : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</section>

<section class="card" id="cup">
  <h2>Catalan Champions Cup</h2>
  <p class="muted small">A child with a full starting eleven enters the cup in the cards app (Challenges tab) and plays a group of four (the top two go through), then the last 16, quarter-final, semi-final and final, <?= (int) $cupSet['per_day'] === 1 ? 'one game a day' : (int) $cupSet['per_day'] . ' games a day' ?>. The other teams are made from real cards, a little below the child’s rating in the group and stronger each round. Coins: <?= number_format((int) $cupSet['win_coins']) ?> a win and <?= number_format((int) $cupSet['bonus']) ?> for lifting the cup, paid while the cup is switched on.
    <?php if (!$cupSet['on']): ?><span class="badge warn">Switched off</span><?php endif; ?></p>
  <?php if ($cup === null): ?>
    <p class="small"><span class="badge warn">Not set up yet</span> The cup tables aren’t in the database yet (migration 061).</p>
  <?php elseif (!$cup['runs']['runs']): ?>
    <p class="muted">Nobody has entered the cup yet.</p>
  <?php else: $cr = $cup['runs']; $cg = $cup['games']; $fin = $cup['finishes']; ?>
    <p><b><?= number_format($cr['runs']) ?></b> run<?= $cr['runs'] === 1 ? '' : 's' ?> by <?= number_format($cr['children']) ?> <?= $cr['children'] === 1 ? 'child' : 'children' ?> (<?= number_format($cr['active']) ?> still going). <?= number_format($cg['games']) ?> games played (<?= number_format($cg['today']) ?> today): won <?= number_format($cg['won']) ?>, drawn <?= number_format($cg['drawn']) ?>, lost <?= number_format($cg['games'] - $cg['won'] - $cg['drawn']) ?>. <b><?= number_format($cr['cups']) ?></b> cup<?= $cr['cups'] === 1 ? '' : 's' ?> lifted.<?= $cr['coins'] > 0 ? ' ' . number_format($cr['coins']) . ' coins won.' : '' ?></p>
    <?php if ($fin): ?><p class="small muted">How far finished runs got: <?= e(implode(', ', array_map(fn ($k) => (DTCUP_FINISH[$k] ?? $k) . ' ' . number_format($fin[$k]), array_keys(array_intersect_key(array_flip(['group', 'r16', 'qf', 'sf', 'final', 'won']), $fin))))) ?>.</p><?php endif; ?>
  <?php endif; ?>
</section>

<section class="card" id="games">
  <h2>Daily challenges</h2>
  <p class="muted small">Every child can do each challenge once a day in the cards app (Challenges tab): claim a daily reward, take a penalty shootout, predict the winner of a match between two coaches’ teams, and answer a stat quiz. Coins from challenges go in as soon as they’re won, while that challenge is switched on (whether or not class and camp earning is on).</p>
  <?php if ($games === null): ?>
    <p class="small"><span class="badge warn">Not set up yet</span> The challenges tables aren’t in the database yet (migration 059).</p>
  <?php else: $gd = $games['daily']; $gp = $games['pens']; $gq = $games['quiz']; $gr = $games['predict']; ?>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Challenge</th><th>Today</th><th>All time</th><th>Children</th><th>Coins won</th><th></th></tr></thead>
    <tbody>
      <?php if ($gameSet['testers']): ?><tr><td colspan="6" class="small">Test children (every challenge, as often as they like): <?= e(implode(', ', array_map(fn ($t) => trim($t['first_name'] . ' ' . $t['last_name']), $gameSet['testers']))) ?> (Daily challenges, below)</td></tr><?php endif; ?>
      <tr><td><b>Daily reward</b> <?= $gameSet['daily']['on'] ? '' : '<span class="badge warn">Off</span>' ?></td><td><?= number_format($gd['today'] ?? 0) ?> claimed</td><td><?= number_format($gd['claims'] ?? 0) ?> claimed</td><td><?= number_format($gd['children'] ?? 0) ?></td><td><?= number_format($gd['coins'] ?? 0) ?></td><td></td></tr>
      <tr><td><b>Penalty shootout</b> <?= $gameSet['pens']['on'] ? '' : '<span class="badge warn">Off</span>' ?></td><td><?= number_format($gp['today'] ?? 0) ?> shootouts</td><td><?= number_format($gp['played'] ?? 0) ?> shootouts</td><td><?= number_format($gp['children'] ?? 0) ?></td><td><?= number_format($gp['coins'] ?? 0) ?></td>
        <td class="small muted"><?= ($gp['kicks'] ?? 0) > 0 ? number_format($gp['goals']) . ' goals from ' . number_format($gp['kicks']) . ' kicks (' . round($gp['goals'] / $gp['kicks'] * 100) . '%), ' . number_format($gp['perfect']) . ' perfect 5/5' : '' ?></td></tr>
      <tr><td><b>Prediction</b> <?= $gameSet['predict']['on'] ? '' : '<span class="badge warn">Off</span>' ?></td><td><?= number_format($gr['today'] ?? 0) ?> picks</td><td><?= number_format($gr['picks'] ?? 0) ?> picks</td><td><?= number_format($gr['children'] ?? 0) ?></td><td><?= number_format($gr['coins'] ?? 0) ?></td>
        <td class="small muted"><?= ($gr['picks'] ?? 0) > 0 ? number_format($gr['correct']) . ' right' : '' ?></td></tr>
      <tr><td><b>Stat quiz</b> <?= $gameSet['quiz']['on'] ? '' : '<span class="badge warn">Off</span>' ?></td><td><?= number_format($gq['today'] ?? 0) ?> answered</td><td><?= number_format($gq['answered'] ?? 0) ?> answered</td><td><?= number_format($gq['children'] ?? 0) ?></td><td><?= number_format($gq['coins'] ?? 0) ?></td>
        <td class="small muted"><?= ($gq['answered'] ?? 0) > 0 ? round($gq['correct'] / $gq['answered'] * 100) . '% right' : '' ?></td></tr>
    </tbody>
  </table>
  </div>
  <?php if ($games['fixtures']): ?>
  <h3>Prediction matches</h3>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Day</th><th>Match</th><th>Ratings</th><th>Result</th><th>Picks</th></tr></thead>
    <tbody>
    <?php foreach ($games['fixtures'] as $fx): ?>
      <tr>
        <td><?= e(fdate((string) $fx['day'], 'D j M')) ?></td>
        <td>Coach <?= e((string) $fx['names']['a']) ?> v Coach <?= e((string) $fx['names']['b']) ?></td>
        <td><?= (int) $fx['home_rating'] ?> v <?= (int) $fx['away_rating'] ?> <span class="small muted">(<?= (int) $fx['chance'] ?>% / <?= 100 - (int) $fx['chance'] ?>%)</span></td>
        <td><?= $fx['settled'] ? e(dtg_score($fx)) : '<span class="muted">Kick-off ' . e(fdate((string) $fx['kickoff'], 'H:i')) . '</span>' ?></td>
        <td><?= number_format((int) $fx['picks']) ?><?= (int) $fx['picks'] > 0 ? ' <span class="small muted">(' . (int) $fx['picks_a'] . ' / ' . ((int) $fx['picks'] - (int) $fx['picks_a']) . ')</span>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</section>

<form method="post" action="/cards/coins" class="card stack" id="settings">
  <?= csrf_field() ?>
  <h2>Coins and prices</h2>
  <fieldset class="dtc-set">
    <legend>Starting and earning</legend>
    <label class="inline"><input type="checkbox" name="on" value="1" <?= ($form ? !empty($form['on']) : $s['on']) ? 'checked' : '' ?>> Children earn coins for classes, camps and Player of the Week</label>
    <div class="row">
      <label>Count from<input type="date" name="from" value="<?= $f('from', $s['on'] ? $s['from'] : date('Y-m-d')) ?>"><?= dtc_err($errors, 'from') ?></label>
      <label>Starter coins for every child<input class="dtc-qty" type="number" name="starter" min="0" max="100000" value="<?= $f('starter', $s['starter']) ?>"><?= dtc_err($errors, 'starter') ?></label>
    </div>
    <p class="small muted">Nothing counts until earning is switched on. Registers and Player of the Week awards from the “Count from” date then count, so pick the day you switch it on unless you want to include earlier ones. Every child has the starter coins, including children who join later; changing the amount changes it for everyone.</p>
  </fieldset>
  <fieldset class="dtc-set">
    <legend>Coins earned</legend>
    <div class="row">
      <label>Each class attended<input class="dtc-qty" type="number" name="class" min="0" max="100000" value="<?= $f('class', $s['class']) ?>"><?= dtc_err($errors, 'class') ?></label>
      <label>Player of the Week<input class="dtc-qty" type="number" name="potw" min="0" max="100000" value="<?= $f('potw', $s['potw']) ?>"><?= dtc_err($errors, 'potw') ?></label>
      <label>Each camp day<input class="dtc-qty" type="number" name="camp_day" min="0" max="100000" value="<?= $f('camp_day', $s['camp_day']) ?>"><?= dtc_err($errors, 'camp_day') ?></label>
      <label>Full camp week<input class="dtc-qty" type="number" name="camp_week" min="0" max="100000" value="<?= $f('camp_week', $s['camp_week']) ?>"><?= dtc_err($errors, 'camp_week') ?></label>
    </div>
    <p class="small muted">A class counts when the child is ticked present on its register. Camp days count when the child is marked as arrived on the camp register.
      The full camp week is the total for the week: the child gets the day coins, then a top-up to this amount once the week is over, if the camp ran at least <?= DTCOIN_WEEK_MIN_DAYS ?> days and they came to every one. Unticking a register takes its coins off again.</p>
  </fieldset>

  <label class="inline"><input type="checkbox" name="open" value="1" <?= ($form ? !empty($form['open']) : $s['open']) ? 'checked' : '' ?>> The shop is open in the cards app</label>

  <?php foreach ($s['packs'] as $type => $p):
      $fixed = [];
      foreach (array_count_values($p['fixed']) as $r => $n) {
          $fixed[] = $n . ' ' . $rarityNames[$r];
      }
      $missing = array_diff(array_unique($p['fixed']), $live);
  ?>
    <fieldset class="dtc-set">
      <legend><?= e($p['name']) ?></legend>
      <p class="small muted">Always <?= e(implode(' and ', $fixed)) ?>, plus 1 lucky card with these chances.
        <?php if ($missing): ?><span class="badge warn">Not on sale yet: no Live <?= e(implode(' or ', array_map(fn ($r) => strtolower($rarityNames[$r]), $missing))) ?> cards</span><?php endif; ?></p>
      <div class="row">
        <label>Price in coins<input class="dtc-qty" type="number" name="<?= e($type) ?>_price" min="1" max="100000" value="<?= $f($type . '_price', $p['price']) ?>"><?= dtc_err($errors, $type . '_price') ?></label>
        <?php foreach ($p['odds'] as $r => $pct): ?>
          <label><?= e($rarityNames[$r]) ?> %<input class="dtc-qty" type="number" name="<?= e($type . '_' . $r) ?>" min="0" max="100" value="<?= $f($type . '_' . $r, $pct) ?>"></label>
        <?php endforeach; ?>
      </div>
      <?= dtc_err($errors, $type . '_odds') ?>
    </fieldset>
  <?php endforeach; ?>
  <p class="small muted">If the lucky card rolls a rarity with no Live cards yet, it drops to the next rarity down. Families see these chances in the shop. Ballon d’Or cards only ever come from the Legend pack’s lucky card.</p>

  <fieldset class="dtc-set" id="scan">
    <legend>Printed cards: which version a scan gives</legend>
    <p class="small muted">Every printed card of a player looks the same. When it’s scanned, the version is picked with these chances from the player’s Live versions (never Player of the Week or Ballon d’Or). A player with 1 version always gives it.</p>
    <?php foreach (DTD_SCAN_ODDS as $n => $default): $names = $n === 3 ? ['Base', 'Prime', 'Legend'] : ['Base', 'Prime']; ?>
      <div class="row">
        <span class="small"><b><?= (int) $n ?> versions</b></span>
        <?php foreach ($names as $i => $label): ?>
          <label><?= e($label) ?> %<input class="dtc-qty" type="number" name="scan<?= (int) $n ?>_<?= (int) $i ?>" min="0" max="100" value="<?= $f('scan' . $n . '_' . $i, $scan[$n][$i] ?? $default[$i]) ?>"></label>
        <?php endforeach; ?>
      </div>
      <?= dtc_err($errors, 'scan' . $n) ?>
    <?php endforeach; ?>
    <div class="row">
      <span class="small"><b>Player of the Week cards</b></span>
      <?php foreach (['Prime', 'Legend'] as $i => $label): ?>
        <label><?= e($label) ?> %<input class="dtc-qty" type="number" name="scanpotw_<?= (int) $i ?>" min="0" max="100" value="<?= $f('scanpotw_' . $i, $potwOdds[$i] ?? DTD_POTW_ODDS[$i]) ?>"></label>
      <?php endforeach; ?>
    </div>
    <?= dtc_err($errors, 'scanpotw') ?>
    <p class="small muted">Printed Player of the Week cards are never Base: these are the chances for players with 3 versions. A player with 2 versions always gives Prime.
      Player of the Week on the register gives coins only (the printed card is handed out in class).</p>
  </fieldset>
  <fieldset class="dtc-set" id="coach-coins">
    <legend>Coaches’ packs</legend>
    <input type="hidden" name="coach_form" value="1">
    <label class="inline"><input type="checkbox" name="coach_on" value="1" <?= ($form ? !empty($form['coach_on']) : $coachSet['on']) ? 'checked' : '' ?>> Coaches can open packs in their Dream Team</label>
    <div class="row">
      <label>Coins for each coach every day<input class="dtc-qty" type="number" name="coach_daily" min="0" max="100000" value="<?= $f('coach_daily', $coachSet['daily']) ?>"><?= dtc_err($errors, 'coach_daily') ?></label>
      <label>Extra coins on Saturdays<input class="dtc-qty" type="number" name="coach_saturday" min="0" max="100000" value="<?= $f('coach_saturday', $coachSet['saturday']) ?>"><?= dtc_err($errors, 'coach_saturday') ?></label>
    </div>
    <p class="small muted">1,600 is two Elite packs; with 1,000 extra, a coach has 2,600 on a Saturday for the extra classes (0 = no extra). Coins a coach doesn’t use are gone at midnight; they never build up.</p>
  </fieldset>
  <fieldset class="dtc-set" id="match-set">
    <legend>Matches</legend>
    <input type="hidden" name="match_form" value="1">
    <label class="inline"><input type="checkbox" name="match_on" value="1" <?= ($form ? !empty($form['match_on']) : $matchSet['on']) ? 'checked' : '' ?>> Children can play matches against the coaches’ teams</label>
    <div class="row">
      <label>Matches a day<input class="dtc-qty" type="number" name="match_per_day" min="1" max="10" value="<?= $f('match_per_day', $matchSet['per_day']) ?>"><?= dtc_err($errors, 'match_per_day') ?></label>
      <label>Coins for a win<input class="dtc-qty" type="number" name="match_win_coins" min="0" max="1000" value="<?= $f('match_win_coins', $matchSet['win_coins']) ?>"><?= dtc_err($errors, 'match_win_coins') ?></label>
    </div>
    <p class="small muted">One a day keeps it special and gives children a reason to come back. Coins for a win only go in while children are earning coins (Starting and earning, above); trophies always count.</p>
  </fieldset>
  <fieldset class="dtc-set" id="cup-set">
    <legend>Catalan Champions Cup</legend>
    <input type="hidden" name="cup_form" value="1">
    <label class="inline"><input type="checkbox" name="cup_on" value="1" <?= ($form ? !empty($form['cup_on']) : $cupSet['on']) ? 'checked' : '' ?>> Children can enter the Catalan Champions Cup</label>
    <div class="row">
      <label>Cup games a day<input class="dtc-qty" type="number" name="cup_per_day" min="1" max="10" value="<?= $f('cup_per_day', $cupSet['per_day']) ?>"><?= dtc_err($errors, 'cup_per_day') ?></label>
      <label>Coins for a win<input class="dtc-qty" type="number" name="cup_win_coins" min="0" max="1000" value="<?= $f('cup_win_coins', $cupSet['win_coins']) ?>"><?= dtc_err($errors, 'cup_win_coins') ?></label>
      <label>Coins for lifting the cup<input class="dtc-qty" type="number" name="cup_bonus" min="0" max="5000" value="<?= $f('cup_bonus', $cupSet['bonus']) ?>"><?= dtc_err($errors, 'cup_bonus') ?></label>
    </div>
    <label>Team names (one on each line; at least 7; leave empty for the standard list)
      <textarea name="cup_names" rows="6"><?= $form ? e((string) ($form['cup_names'] ?? '')) : e(implode("\n", $cupSet['names'])) ?></textarea><?= dtc_err($errors, 'cup_names') ?></label>
    <p class="small muted">Test children (Daily challenges, below) can play the cup while it’s switched off, play as many games as they like and draw again whenever they want. A child with a team rated 88 or more lifts the cup about 1 run in 4; a team of Base cards about 1 in 15.</p>
  </fieldset>
  <fieldset class="dtc-set" id="games-set">
    <legend>Daily challenges</legend>
    <input type="hidden" name="games_form" value="1">
    <?php $gs = $gameSet; $gon = fn (string $g) => ($form ? !empty($form[$g . '_on']) : $gs[$g]['on']) ? 'checked' : ''; ?>
    <label class="inline"><input type="checkbox" name="daily_on" value="1" <?= $gon('daily') ?>> Daily reward</label>
    <div class="row">
      <label>Coins for the daily reward<input class="dtc-qty" type="number" name="daily_coins" min="0" max="1000" value="<?= $f('daily_coins', $gs['daily']['coins']) ?>"><?= dtc_err($errors, 'daily_coins') ?></label>
    </div>
    <label class="inline"><input type="checkbox" name="pens_on" value="1" <?= $gon('pens') ?>> Penalty shootout</label>
    <div class="row">
      <label>Coins for each goal<input class="dtc-qty" type="number" name="pens_coins" min="0" max="1000" value="<?= $f('pens_coins', $gs['pens']['coins']) ?>"><?= dtc_err($errors, 'pens_coins') ?></label>
      <?php for ($i = 1; $i <= DTG_KICKS; $i++): ?>
        <label>Kick <?= $i ?> scores %<input class="dtc-qty" type="number" name="pens_odds_<?= $i ?>" min="0" max="100" value="<?= $f('pens_odds_' . $i, $gs['pens']['odds'][$i - 1]) ?>"></label>
      <?php endfor; ?>
    </div>
    <?= dtc_err($errors, 'pens_odds') ?>
    <label class="inline"><input type="checkbox" name="predict_on" value="1" <?= $gon('predict') ?>> Daily prediction</label>
    <div class="row">
      <label>Coins for a right pick<input class="dtc-qty" type="number" name="predict_coins" min="0" max="1000" value="<?= $f('predict_coins', $gs['predict']['coins']) ?>"><?= dtc_err($errors, 'predict_coins') ?></label>
      <label>Kick-off time<input class="dtc-qty" type="time" name="predict_kickoff" value="<?= $f('predict_kickoff', $gs['predict']['kickoff']) ?>"><?= dtc_err($errors, 'predict_kickoff') ?></label>
    </div>
    <label class="inline"><input type="checkbox" name="quiz_on" value="1" <?= $gon('quiz') ?>> Stat quiz</label>
    <div class="row">
      <label>Coins for a right answer<input class="dtc-qty" type="number" name="quiz_coins" min="0" max="1000" value="<?= $f('quiz_coins', $gs['quiz']['coins']) ?>"><?= dtc_err($errors, 'quiz_coins') ?></label>
    </div>
    <label>Test children: these children get every game even while it’s switched off for everyone else, and can play each challenge (and matches) again as often as they like; every go pays coins as normal (child numbers, separated by commas)
      <input type="text" name="games_testers" value="<?= $f('games_testers', implode(', ', array_map(fn ($t) => (string) $t['id'], $gs['testers']))) ?>"><?= dtc_err($errors, 'games_testers') ?></label>
    <?php if ($gs['testers']): ?><p class="small">Testing on: <?= e(implode(', ', array_map(fn ($t) => trim($t['first_name'] . ' ' . $t['last_name']) . ' (' . (int) $t['id'] . ')', $gs['testers']))) ?></p><?php endif; ?>
    <p class="small muted">The penalty chances are how likely each kick is to go in, whichever corner the child picks: the keeper dives the right way for the rest. 100, 80, 60, 35, 15 averages about 3 goals; 5 out of 5 happens about 1 time in 40. The prediction match is made the first time anyone opens Challenges that day (two coaches with a team, picked at random), and played at kick-off; a kick-off time change applies from the next day’s match.</p>
  </fieldset>
  <?php if (Auth::isAdmin()): ?><div><button class="primary">Save coins and prices</button></div><?php endif; ?>
</form>
