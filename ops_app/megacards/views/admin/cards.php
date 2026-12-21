<?php
/** @var array $sections @var array $cards */
$bySection = [];
foreach ($cards as $c) {
    $bySection[$c['section_id'] ? (int)$c['section_id'] : 0][] = $c;
}
$groups = [];
foreach ($sections as $s) {
    $groups[] = ['id' => (int)$s['id'], 'name' => $s['name'], 'cards' => $bySection[(int)$s['id']] ?? []];
}
if (!empty($bySection[0])) {
    $groups[] = ['id' => 0, 'name' => 'No section', 'cards' => $bySection[0]];
}
$live = count(array_filter($cards, 'mc_card_live'));
$teamNames = array_column(mc_teams($cards), 'name');
$sectionOptions = function (?int $selected) use ($sections): string {
    $h = '<option value="0"' . ($selected ? '' : ' selected') . '>No section</option>';
    foreach ($sections as $s) {
        $h .= '<option value="' . (int)$s['id'] . '"' . ((int)$s['id'] === $selected ? ' selected' : '') . '>' . e($s['name']) . '</option>';
    }
    return $h;
};
?>
<div class="mca-head">
  <h1>Cards</h1>
  <p class="mca-chip mca-chip-green"><?= $live ?> of <?= count($cards) ?> on the shop</p>
</div>
<p class="mca-muted">A card shows on the shop once it has a photo and a name. Add a photo to a slot, type the card's name underneath and press Save. The team decides where it appears in the shop's team picker.</p>

<div class="mca-cols">
  <form method="post" enctype="multipart/form-data" class="mca-card mca-stack">
    <h2>Add cards from photos</h2>
    <?= mc_csrf_field() ?><input type="hidden" name="do" value="photos_add">
    <label for="photos">Card photos (JPG or PNG, you can pick several)</label>
    <input id="photos" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple>
    <label for="ps">Put them in</label>
    <select id="ps" name="section_id"><?= $sectionOptions($sections ? (int)$sections[0]['id'] : null) ?></select>
    <label class="mca-check"><input type="checkbox" name="use_names" value="1"> Use the file names as card names (e.g. "Bukayo Saka.png")</label>
    <div><button class="mca-btn mca-btn-red" type="submit">Add photos</button></div>
  </form>
  <div class="mca-card mca-stack">
    <h2>Sections</h2>
    <ul class="mca-sections">
      <?php foreach ($sections as $i => $s): ?>
      <li>
        <form method="post" class="mca-row">
          <?= mc_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
          <label class="mca-sr" for="sec<?= (int)$s['id'] ?>">Section name</label>
          <input id="sec<?= (int)$s['id'] ?>" name="name" type="text" value="<?= e($s['name']) ?>" maxlength="80">
          <span class="mca-muted mca-nowrap"><?= (int)$s['live_count'] ?>/<?= (int)$s['card_count'] ?> live</span>
          <button class="mca-btn mca-btn-white mca-btn-sm" name="do" value="section_save" type="submit">Rename</button>
          <button class="mca-icon" name="do" value="section_up" type="submit" aria-label="Move <?= e($s['name']) ?> up"<?= $i === 0 ? ' disabled' : '' ?>>↑</button>
          <button class="mca-icon" name="do" value="section_down" type="submit" aria-label="Move <?= e($s['name']) ?> down"<?= $i === count($sections) - 1 ? ' disabled' : '' ?>>↓</button>
          <button class="mca-icon mca-danger" type="button" data-confirm="sd<?= (int)$s['id'] ?>" aria-label="Delete section <?= e($s['name']) ?>">✕</button>
          <button class="mca-btn mca-btn-red mca-btn-sm" id="sd<?= (int)$s['id'] ?>" name="do" value="section_delete" type="submit" hidden>Delete section</button>
        </form>
      </li>
      <?php endforeach; ?>
    </ul>
    <form method="post" class="mca-row">
      <?= mc_csrf_field() ?><input type="hidden" name="do" value="section_save">
      <label class="mca-sr" for="newsec">New section name</label>
      <input id="newsec" name="name" type="text" maxlength="80" placeholder="New section, e.g. Women's stars">
      <button class="mca-btn mca-btn-white mca-btn-sm" type="submit">Add section</button>
    </form>
    <form method="post" class="mca-row">
      <?= mc_csrf_field() ?><input type="hidden" name="do" value="slots_add">
      <label for="slots">Add</label>
      <input id="slots" name="count" type="number" min="1" max="50" value="4" class="mca-w-num">
      <label for="slotsec">empty slots to</label>
      <select id="slotsec" name="section_id"><?= $sectionOptions($sections ? (int)$sections[0]['id'] : null) ?></select>
      <button class="mca-btn mca-btn-white mca-btn-sm" type="submit">Add slots</button>
    </form>
  </div>
</div>

<nav class="mca-jump" aria-label="Jump to a section">
  <?php foreach ($groups as $g): ?><a href="#g<?= $g['id'] ?>"><?= e($g['name']) ?> <span><?= count($g['cards']) ?></span></a><?php endforeach; ?>
</nav>

<?php foreach ($groups as $g): ?>
<section class="mca-cardsec" aria-labelledby="g<?= $g['id'] ?>">
  <h2 id="g<?= $g['id'] ?>"><?= e($g['name']) ?> <span class="mca-muted">· <?= count($g['cards']) ?></span></h2>
  <?php if (!$g['cards']): ?><p class="mca-muted">No cards in this section yet.</p><?php endif; ?>
  <ul class="mca-grid">
    <?php foreach ($g['cards'] as $i => $c): $cid = (int)$c['id']; $gap = mc_card_gap($c); ?>
    <li class="mca-tile<?= $gap ? ' mca-tile-off' : '' ?>" id="card-<?= $cid ?>">
      <form method="post" enctype="multipart/form-data" class="mca-stack">
        <?= mc_csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>">
        <label class="mca-slot" for="ph<?= $cid ?>">
          <?php if (!empty($c['image'])): ?>
            <img src="?p=img&amp;f=<?= e(rawurlencode(mc_thumb($c['image']))) ?>" alt="<?= e($c['name'] ?: 'Card photo') ?>" data-preview="<?= $cid ?>" loading="lazy">
          <?php else: ?>
            <img src="assets/blank.png" alt="" data-preview="<?= $cid ?>" hidden>
            <span class="mca-slot-empty" data-empty="<?= $cid ?>">Add card photo</span>
          <?php endif; ?>
          <span class="mca-sr"><?= empty($c['image']) ? 'Add a photo' : 'Replace the photo' ?></span>
        </label>
        <input class="mca-file" id="ph<?= $cid ?>" name="photo" type="file" accept="image/jpeg,image/png,image/webp" data-photo="<?= $cid ?>">
        <label class="mca-sr" for="nm<?= $cid ?>">Card name</label>
        <input id="nm<?= $cid ?>" name="name" type="text" value="<?= e($c['name']) ?>" placeholder="Card name" maxlength="120" data-name="<?= $cid ?>">
        <label class="mca-sr" for="sb<?= $cid ?>">Club or edition</label>
        <input id="sb<?= $cid ?>" name="subtitle" type="text" value="<?= e($c['subtitle']) ?>" placeholder="Club or edition (optional)" maxlength="120">
        <label class="mca-sr" for="tm<?= $cid ?>">Team (for the shop's team picker)</label>
        <input id="tm<?= $cid ?>" name="team" type="text" value="<?= e($c['team'] ?? '') ?>" placeholder="Team, e.g. Leeds United" maxlength="80" list="mc-teams">
        <label class="mca-sr" for="se<?= $cid ?>">Section</label>
        <select id="se<?= $cid ?>" name="section_id"><?= $sectionOptions($c['section_id'] ? (int)$c['section_id'] : null) ?></select>
        <p class="mca-tile-state"><?= $gap ? e($gap) : 'On the shop' ?><?= (int)$c['is_featured'] === 1 ? ' · Featured' : '' ?></p>
        <button class="mca-btn mca-btn-red mca-btn-sm" name="do" value="card_save" type="submit">Save</button>
        <div class="mca-tile-tools">
          <button class="mca-icon" name="do" value="card_up" type="submit" aria-label="Move earlier"<?= $i === 0 ? ' disabled' : '' ?>>←</button>
          <button class="mca-icon" name="do" value="card_down" type="submit" aria-label="Move later"<?= $i === count($g['cards']) - 1 ? ' disabled' : '' ?>>→</button>
          <button class="mca-icon<?= (int)$c['is_featured'] === 1 ? ' mca-on' : '' ?>" name="do" value="card_feature" type="submit" aria-label="<?= (int)$c['is_featured'] === 1 ? 'Remove from' : 'Show at' ?> the top of the shop" aria-pressed="<?= (int)$c['is_featured'] === 1 ? 'true' : 'false' ?>">★</button>
          <button class="mca-icon" name="do" value="card_toggle" type="submit" aria-label="<?= (int)$c['is_active'] === 1 ? 'Hide from' : 'Show on' ?> the shop"><?= (int)$c['is_active'] === 1 ? 'Hide' : 'Show' ?></button>
          <button class="mca-icon mca-danger" type="button" data-confirm="del<?= $cid ?>" aria-label="Delete this card">✕</button>
        </div>
        <button class="mca-btn mca-btn-red mca-btn-sm" id="del<?= $cid ?>" name="do" value="card_delete" type="submit" hidden>Yes, delete card</button>
      </form>
    </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endforeach; ?>

<datalist id="mc-teams">
<?php foreach ($teamNames as $t): ?>  <option value="<?= e($t) ?>"></option>
<?php endforeach; ?></datalist>
