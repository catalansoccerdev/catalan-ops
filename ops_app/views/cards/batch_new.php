<?php /* Dream Team cards: make a print batch (14 Nov 2026; Player of the Week batches 3 Dec 2026, with $potw). */
$potw = !empty($potw);
$kindQ = $potw ? ['kind' => 'potw'] : [];
?>
<?php require APP_ROOT . '/views/cards/_tabs.php'; ?>
<div class="card-head">
  <h2><?= $potw ? 'New Player of the Week batch' : 'New print batch' ?></h2>
  <span>
    <a class="btn" href="<?= e(url('/cards/batches/new', ($series !== '' ? ['series' => $series] : []) + ($potw ? [] : ['kind' => 'potw']))) ?>"><?= $potw ? 'Make normal cards instead' : 'Make Player of the Week cards' ?></a>
    <a class="btn" href="/cards/batches">Back to batches</a>
  </span>
</div>
<?php if ($potw): ?>
<p class="muted">Player of the Week cards: one for each class’s Player of the Week. They have the player’s normal front with a Player of the Week band, and they’re a guaranteed Prime or Legend: with 3 versions, Prime <?= (int) $potwOdds[0] ?>% · Legend <?= (int) $potwOdds[1] ?>%; with 2 versions, always Prime. Players with only 1 version are left out. Set how many of each player to print (0 leaves a player out).</p>
<?php else: ?>
<p class="muted">Makes a unique, single-use code for every card to be printed. Every printed card of a player has the same front; the version (Base, Prime or Legend) is picked when it’s scanned. Set how many of each player to print, then change single players if you need to (0 leaves a player out).</p>
<?php endif; ?>

<?php if (count($allSeries) > 1): ?>
<form method="get" action="/cards/batches/new" class="filters">
  <?php if ($potw): ?><input type="hidden" name="kind" value="potw"><?php endif; ?>
  <label>Series
    <select name="series"><?php foreach ($allSeries as $s): ?><option value="<?= e($s['series']) ?>" <?= $series === $s['series'] ? 'selected' : '' ?>><?= e($s['series']) ?> (<?= (int) $s['n'] ?>)</option><?php endforeach; ?></select>
  </label>
  <button>Show players</button>
</form>
<?php endif; ?>

<?php if ($errors): ?><div class="flash bad"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>

<?php if (!$players): ?>
  <section class="card"><p><?= $series !== '' ? e($series) . ' has no Draft or Live players to print.' : 'There are no cards yet.' ?> <a href="/cards/new">Add a card</a> first.</p></section>
<?php else: ?>
<form method="post" action="/cards/batches/new" class="card stack">
  <?= csrf_field() ?>
  <input type="hidden" name="series" value="<?= e($series) ?>">
  <?php if ($potw): ?><input type="hidden" name="kind" value="potw"><?php endif; ?>
  <div class="row">
    <label>Batch name<input name="name" value="<?= e($name) ?>" maxlength="100" required placeholder="e.g. <?= e($series) ?> <?= $potw ? 'Player of the Week' : 'first print' ?>"></label>
    <label>Notes <span class="small">(optional)</span><input name="notes" value="<?= e($notes) ?>" maxlength="500" placeholder="e.g. printer, order number"></label>
  </div>

  <fieldset class="dtc-set">
    <legend>Copies of each player</legend>
    <div class="row">
      <?php foreach (DTC_TIER_COPIES as $t => $default): if ($potw && $t === 1) { continue; } ?>
        <label><?= e(DTC_TIER_NAMES[$t]) ?><input type="number" name="copies_<?= (int) $t ?>" min="0" max="5000" value="<?= (int) ($copies[$t] ?? $default) ?>"></label>
      <?php endforeach; ?>
    </div>
    <?php if ($potw): ?>
    <p class="small muted">When a Player of the Week card is added: 3 versions, Prime <?= (int) $potwOdds[0] ?>% · Legend <?= (int) $potwOdds[1] ?>%. 2 versions, always Prime. Change the odds on the <a href="/cards/coins#scan">Coins</a> tab.</p>
    <?php else: ?>
    <p class="small muted">When a card is scanned: 3 versions, Base <?= (int) $odds[3][0] ?>% · Prime <?= (int) $odds[3][1] ?>% · Legend <?= (int) $odds[3][2] ?>%. 2 versions, Base <?= (int) $odds[2][0] ?>% · Prime <?= (int) $odds[2][1] ?>%. 1 version, always that one. Change the odds on the <a href="/cards/coins#scan">Coins</a> tab.</p>
    <?php endif; ?>
  </fieldset>

  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Front no.</th><th>Player</th><th>Versions</th><th>Front</th><th>Copies</th></tr></thead>
    <tbody>
    <?php foreach ($players as $pl): $pid = (int) $pl['player_id']; $base = $pl['base']; $out = $potw && $pl['tier'] < 2; ?>
      <tr<?= $out ? ' class="muted"' : '' ?>>
        <td><?= sprintf('%02d', (int) $pl['no']) ?></td>
        <td><a href="/cards/<?= (int) $base['id'] ?>"><?= e($pl['name']) ?></a> <span class="muted small"><?= e($pl['position']) ?></span></td>
        <td><?php foreach ($pl['versions'] as $v): ?><?= dtc_rarity_pill((string) $v['rarity']) ?><?= (string) $v['status'] === 'draft' ? ' <span class="badge warn">Draft</span>' : '' ?> <?php endforeach; ?></td>
        <td><?= dtp_custom_front((int) $base['id']) ? '<span class="badge good">Uploaded</span>' : '<span class="muted small">Drawn by Ops</span>' ?></td>
        <td><?php if ($out): ?><span class="small">1 version: not a Player of the Week card</span><?php else: ?><input class="dtc-qty" type="number" name="qty[<?= $pid ?>]" min="0" max="5000" value="<?= e((string) ($qty[$pid] ?? '')) ?>" placeholder="<?= (int) ($copies[$pl['tier']] ?? 0) ?>"><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <p class="small muted">Leave Copies blank to use the number for that player’s versions. A card scanned before any of its player’s versions is Live says “Not quite ready” until one is. <?= $potw ? 'Digital Player of the Week and Ballon d’Or cards are never printed.' : 'Player of the Week cards are a separate batch, and Ballon d’Or cards are never printed.' ?></p>
  <div><button class="primary">Make the codes</button></div>
</form>
<?php endif; ?>
