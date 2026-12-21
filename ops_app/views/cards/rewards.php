<?php /* Dream Team cards: rewards to collect, and the reward ladder (18 Nov 2026). */
$filters = array_filter(['reward' => $reward, 'class' => $class], fn ($v) => $v !== '');
$fv = fn (string $k, int $i, $fallback) => e((string) (($form[$k][$i] ?? null) ?? $fallback));
$steps = $ladder['steps'];
?>
<?php require APP_ROOT . '/views/cards/_tabs.php'; ?>
<p class="muted">Children unlock rewards in the cards app as their team rating climbs. Badges are just for show; prizes wait here until they’re handed over, for example a free football collected at a camp. Before each camp, email the families on this list.</p>

<section class="card">
  <div class="card-head">
    <h2>To collect <span class="muted">(<?= count($rows) ?>)</span></h2>
    <?php if (Auth::isAdmin() && $rows): ?><a class="btn" href="<?= e(url('/cards/rewards/export', $filters)) ?>">Download for emailing (CSV)</a><?php endif; ?>
  </div>
  <form method="get" action="/cards/rewards" class="filters">
    <select name="reward"><option value="">All rewards</option>
      <?php foreach ($rewardNames as $n): ?><option value="<?= e($n) ?>" <?= $reward === $n ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
    </select>
    <select name="class"><option value="">All classes</option>
      <?php foreach ($classNames as $n): ?><option value="<?= e($n) ?>" <?= $class === $n ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
    </select>
    <button>Show</button>
  </form>
  <?php if (!$rows): ?><p class="muted">Nothing waiting to be collected<?= $filters ? ' for these filters' : '' ?>.</p><?php else: ?>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Child</th><th>Class</th><th>Reward</th><th>Unlocked</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="/cards/children/<?= (int) $r['child_id'] ?>"><b><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></b></a><br><span class="small muted"><?= e((string) $r['family_name']) ?></span></td>
        <td><?= $r['class_name'] ? e((string) $r['class_name']) : '<span class="muted">–</span>' ?></td>
        <td><b><?= e($r['reward']) ?></b><?= (int) $r['prestige'] > 0 ? ' <span class="dtc-prestige" title="Prestige level">' . (int) $r['prestige'] . '</span>' : '' ?><br><span class="small muted"><?= e((string) $r['description']) ?></span></td>
        <td><?= e(fdate((string) $r['unlocked_at'], 'j M Y')) ?></td>
        <td>
          <form method="post" action="/cards/rewards/<?= (int) $r['id'] ?>/collect" class="row"><?= csrf_field() ?>
            <input name="note" maxlength="255" placeholder="Note (optional)"><button class="primary">Mark collected</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <p class="small muted">The CSV has each parent’s name and email, the child, the reward and their class, ready for Mailchimp or a mail merge: “<?= e('Your child has unlocked a reward in the Catalan Dream Team. Book a camp to collect it!') ?>”</p>
  <?php endif; ?>
</section>

<?php if ($collected): ?>
<section class="card">
  <h2>Recently collected</h2>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Collected</th><th>Child</th><th>Reward</th><th>By</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($collected as $r): ?>
      <tr>
        <td><?= e(fdate((string) $r['claimed_at'], 'j M Y, H:i')) ?></td>
        <td><a href="/cards/children/<?= (int) $r['child_id'] ?>"><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></a></td>
        <td><?= e($r['reward']) ?><?= $r['claimed_note'] ? ' <span class="small muted">' . e((string) $r['claimed_note']) . '</span>' : '' ?></td>
        <td><?= e((string) $r['claimed_by_name']) ?></td>
        <td><form method="post" action="/cards/rewards/<?= (int) $r['id'] ?>/undo"><?= csrf_field() ?><button class="small">Undo</button></form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
<?php endif; ?>

<?php if ($badges): ?>
<section class="card">
  <h2>Badges earned</h2>
  <p><?= implode(' · ', array_map(fn ($b) => e((string) $b['reward']) . ': <b>' . number_format((int) $b['n']) . '</b>', $badges)) ?></p>
</section>
<?php endif; ?>

<form method="post" action="/cards/rewards" class="card stack" id="ladder">
  <?= csrf_field() ?>
  <h2>Reward ladder</h2>
  <p class="small muted">When a child’s team rating (the average of the starting eleven in the formation they picked, an empty spot counting as 0) reaches a milestone, they unlock it once at each prestige level. The first time they get the prize; after a prestige, if they’ve had it before, they get the “after prestige” prize instead (e.g. a shirt instead of a second football). Leave a prize blank for a badge only. Families see the ladder on their child’s team page.</p>
  <div class="table-wrap">
  <table class="list dtc-ladder">
    <thead><tr><th>Team rating</th><th>Name</th><th>Prize (blank = badge only)</th><th>Prize after prestige</th></tr></thead>
    <tbody>
    <?php $rowsN = max(count($steps), count((array) ($form['step_rating'] ?? []))) + 1; for ($i = 0; $i < $rowsN; $i++): $st = ($steps[$i] ?? []) + ['rating' => '', 'name' => '', 'prize' => '', 'prize2' => '']; ?>
      <tr>
        <td><input class="dtc-qty" type="number" name="step_rating[]" min="1" max="99" value="<?= $fv('step_rating', $i, $st['rating']) ?>"><?= dtc_err($errors, 'step_' . $i) ?></td>
        <td><input name="step_name[]" maxlength="40" value="<?= $fv('step_name', $i, $st['name']) ?>" placeholder="e.g. Gold Squad"></td>
        <td><input name="step_prize[]" maxlength="160" value="<?= $fv('step_prize', $i, $st['prize']) ?>" placeholder="Blank = badge only"></td>
        <td><input name="step_prize2[]" maxlength="160" value="<?= $fv('step_prize2', $i, $st['prize2']) ?>" placeholder="Blank = badge only"></td>
      </tr>
    <?php endfor; ?>
    </tbody>
  </table>
  </div>
  <p class="small muted">Use the empty row to add a milestone. Clear a row to remove it. Rewards already unlocked stay with the children who have them.</p>
  <fieldset class="dtc-set">
    <legend>Completing a series</legend>
    <label class="inline"><input type="checkbox" name="set_on" value="1" <?= ($form ? !empty($form['set_on']) : $ladder['set']['on']) ? 'checked' : '' ?>> Reward children who collect every Live card in a series (series with at least <?= DTD_MIN_SET ?> cards)</label>
    <div class="row">
      <label>Name<input name="set_name" maxlength="30" value="<?= e((string) ($form['set_name'] ?? $ladder['set']['name'])) ?>"></label>
      <label>Prize<input name="set_prize" maxlength="160" value="<?= e((string) ($form['set_prize'] ?? $ladder['set']['prize'])) ?>" placeholder="e.g. A certificate presented in class"></label>
    </div>
    <?= dtc_err($errors, 'set') ?>
  </fieldset>
  <?php if (Auth::isAdmin()): ?><div><button class="primary">Save the ladder</button></div><?php endif; ?>
</form>

<form method="post" action="/cards/prestige" class="card stack" id="prestige">
  <?= csrf_field() ?>
  <h2>Prestige and upgrades</h2>
  <p class="small muted">At the end of a term, open Prestige. Children with a full eleven (<?= DTD_FULL_TEAM ?> different players) then see “Prestige my team” on their team page. Prestiging archives all their cards, moves them up a prestige level with a purple badge and the bonus coins, and starts a new team. Each child can prestige once each time it opens. Leave the date blank to keep Prestige closed.</p>
  <p><?php if ($prestige['open']): ?><span class="badge good">Open</span> since <?= e(fdate($prestige['from'])) ?><?= $prestige['name'] !== '' ? ' for ' . e($prestige['name']) : '' ?>: <?= number_format($seasonCount) ?> child<?= $seasonCount === 1 ? '' : 'ren' ?> prestiged so far.
     <?php elseif ($prestige['from']): ?><span class="badge">Opens <?= e(fdate($prestige['from'])) ?></span>
     <?php else: ?><span class="badge">Closed</span><?php endif; ?>
     <?php if ($levels): ?> Children at each level: <?= implode(' · ', array_map(fn ($l) => 'Prestige ' . (int) $l['level'] . ': <b>' . number_format((int) $l['n']) . '</b>', $levels)) ?><?php endif; ?></p>
  <div class="row">
    <label>Prestige opens on<input type="date" name="prestige_from" value="<?= e((string) $prestige['from']) ?>"></label>
    <label>Season name <span class="small">(families see it)</span><input name="prestige_name" maxlength="60" value="<?= e($prestige['name']) ?>" placeholder="e.g. Autumn term 2026"></label>
    <label>Bonus coins<input class="dtc-qty" type="number" name="prestige_coins" min="0" max="100000" value="<?= (int) $prestige['coins'] ?>"></label>
    <label>Swaps for an upgrade<input class="dtc-qty" type="number" name="swaps" min="1" max="20" value="<?= (int) $swaps ?>"></label>
  </div>
  <p class="small muted">Upgrades: a child with a card plus this many swaps (spare copies) can trade the swaps for that player’s next version up (the next Live version with a higher rarity or rating). They keep the card they had.</p>
  <?php if (Auth::isAdmin()): ?><div><button class="primary">Save</button></div><?php endif; ?>
</form>
