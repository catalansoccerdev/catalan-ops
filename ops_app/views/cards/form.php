<?php /* Dream Team cards: add or edit one card (14 Nov 2026). */
$isNew = !(int) ($d['id'] ?? 0);
$dtcVal = fn (string $k) => e((string) ($d[$k] ?? ''));
?>
<?php require APP_ROOT . '/views/cards/_tabs.php'; ?>
<div class="card-head">
  <h2><?= $isNew ? (!empty($d['player_id']) ? 'New version of ' . e($d['name']) : 'New card') : e($d['name']) . (!empty($d['version']) ? ' <span class="muted">' . e($d['version']) . '</span>' : '') ?></h2>
  <a class="btn" href="<?= e(url('/cards', ['series' => (string) ($d['series'] ?? '')])) ?>">Back to cards</a>
</div>
<?php if ($errors): ?><div class="flash bad">Please fix the fields marked below.</div><?php endif; ?>
<?php if ($usage && (int) $usage['printed'] > 0): ?>
  <p class="note small"><?= number_format((int) $usage['printed']) ?> printed code<?= (int) $usage['printed'] === 1 ? '' : 's' ?> point at this card. Changes show on the digital card in children’s collections too; cards already printed don’t change.</p>
<?php endif; ?>

<div class="dtc-edit">
  <form method="post" action="<?= $isNew ? '/cards/new' : '/cards/' . (int) $d['id'] ?>" enctype="multipart/form-data" class="card stack">
    <?= csrf_field() ?>
    <?php if ($isNew && !empty($d['player_id'])): ?><input type="hidden" name="player_id" value="<?= (int) $d['player_id'] ?>"><?php endif; ?>
    <div class="row">
      <label>Series<input name="series" value="<?= $dtcVal('series') ?>" maxlength="60" required list="dtc-series-list"><?= dtc_err($errors, 'series') ?></label>
      <label>Card no.<input type="number" name="card_no" min="1" max="999" value="<?= $dtcVal('card_no') ?>" required><?= dtc_err($errors, 'card_no') ?></label>
    </div>
    <datalist id="dtc-series-list"><?php foreach ($allSeries as $s): ?><option value="<?= e($s['series']) ?>"><?php endforeach; ?></datalist>

    <label>Player name<input name="name" value="<?= $dtcVal('name') ?>" maxlength="80" required placeholder="An invented name, not a real player"><?= dtc_err($errors, 'name') ?></label>
    <div class="row">
      <label>Version title <span class="small">(optional)</span><input name="version" value="<?= $dtcVal('version') ?>" maxlength="40" placeholder="e.g. Best Season, Golden Boot Edition"></label>
      <label>Tagline <span class="small">(optional)</span><input name="tagline" value="<?= $dtcVal('tagline') ?>" maxlength="120" placeholder="e.g. The Powerhouse Striker"></label>
    </div>
    <?php if ($versions): ?><p class="small muted">This player has <?= count($versions) ?> versions. Changing the name renames them all.</p>
    <?php elseif ($isNew && !empty($d['player_id'])): ?><p class="small muted">A new version of <?= e($d['name']) ?>: give it a version title, a rarity and better stats. Children collect each version, and their team rating uses the best one they have.</p><?php endif; ?>

    <div class="row">
      <label>Position
        <select name="position">
          <?php foreach (DTC_LINES as $line => $lineLabel): ?>
            <optgroup label="<?= e($lineLabel) ?>">
              <?php foreach (DTC_POSITIONS as $pos => $posLine): if ($posLine !== $line) { continue; } ?>
                <option value="<?= e($pos) ?>" <?= ($d['position'] ?? '') === $pos ? 'selected' : '' ?>><?= e($pos) ?></option>
              <?php endforeach; ?>
            </optgroup>
          <?php endforeach; ?>
        </select><?= dtc_err($errors, 'position') ?>
      </label>
      <label>Era
        <select name="era"><?php foreach (DTC_ERAS as $k => $l): ?><option value="<?= e($k) ?>" <?= ($d['era'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      </label>
      <label>Rarity
        <select name="rarity"><?php foreach (DTC_RARITIES as $k => $l): ?><option value="<?= e($k) ?>" <?= ($d['rarity'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?= dtc_err($errors, 'rarity') ?>
      </label>
    </div>

    <fieldset class="dtc-set">
      <legend>Stats (1 to 99)</legend>
      <div class="dtc-statgrid">
        <?php $dtcGk = (string) ($d['position'] ?? '') === 'GK'; foreach (DTC_STATS as $k => $l): ?>
          <label><?= e($l) ?><?= $dtcGk ? ' (' . e(DTC_STATS_GK[$k]) . ')' : '' ?><input type="number" name="<?= e($k) ?>" min="1" max="99" value="<?= $dtcVal($k) ?>" required></label>
        <?php endforeach; ?>
        <label>Overall<input type="number" name="overall" min="1" max="99" value="<?= $dtcVal('overall') ?>" placeholder="Average"></label>
      </div>
      <?php foreach (array_merge(array_keys(DTC_STATS), ['overall']) as $k): ?><?= dtc_err($errors, $k) ?><?php endforeach; ?>
      <p class="small muted">Leave Overall blank to use the average of the six stats. A child’s team rating uses Overall.</p>
      <p class="small muted">Goalkeepers: put diving, handling, kicking, reflexes, speed and positioning in the six boxes, in that order. A GK card shows them as DIV, HAN, KIC, REF, SPD, POS.</p>
    </fieldset>

    <label>Picture <span class="small">(JPEG, PNG or WebP, up to 5 MB; portrait works best)</span>
      <input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
    <?php if (!empty($d['image'])): ?>
      <label class="inline"><input type="checkbox" name="remove_image" value="1"> Remove the current picture</label>
    <?php endif; ?>

    <div class="row actions">
      <label>Status
        <select name="status"><?php foreach (DTC_STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= ($d['status'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      </label>
      <button class="primary"><?= $isNew ? 'Add card' : 'Save card' ?></button>
    </div>
    <p class="small muted">Draft cards can be printed but not claimed. Live cards can be claimed. Retired cards stay in collections but aren’t printed again.</p>
  </form>

  <aside class="dtc-preview">
    <?php $cardSize = ''; require APP_ROOT . '/views/cards/_card.php'; ?>
    <p class="small muted">The preview updates when you save.</p>
    <?php if (!$isNew): ?>
      <a class="btn" href="<?= e(url('/cards/new', ['from' => (int) $d['id']])) ?>">+ Add another version of this player</a>
    <?php endif; ?>
    <?php if ($versions): ?>
      <div class="dtc-versions">
        <b class="small">Versions of <?= e($d['name']) ?></b>
        <?php foreach ($versions as $ver): ?>
          <a href="/cards/<?= (int) $ver['id'] ?>" class="<?= (int) $ver['id'] === (int) $d['id'] ? 'current' : '' ?>">
            <?= dtc_rarity_pill((string) $ver['rarity']) ?> <?= $ver['version'] !== null && $ver['version'] !== '' ? e($ver['version']) : 'Base card' ?> <b><?= (int) $ver['overall'] ?></b>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if ($usage): ?>
      <p class="small"><?= number_format((int) $usage['printed']) ?> printed · <?= number_format((int) $usage['claimed']) ?> claimed · in <?= number_format((int) $usage['owned']) ?> collection<?= (int) $usage['owned'] === 1 ? '' : 's' ?></p>
    <?php endif; ?>
  </aside>
</div>

<?php if (!$isNew && Auth::isAdmin()) { require APP_ROOT . '/views/cards/_print_card.php'; } ?>

<?php if (!$isNew && Auth::isAdmin() && $usage && !(int) $usage['codes'] && !(int) $usage['owned']): ?>
<section class="card">
  <h2>Delete this card</h2>
  <p class="muted small">Only possible while no codes have been made for it. Once a card is printed, set it to Retired instead.</p>
  <form method="post" action="/cards/<?= (int) $d['id'] ?>/delete" class="row">
    <?= csrf_field() ?>
    <label class="inline"><input type="checkbox" name="confirm" value="1" required> Yes, delete “<?= e($d['name']) ?>”</label>
    <button class="danger">Delete card</button>
  </form>
</section>
<?php endif; ?>
