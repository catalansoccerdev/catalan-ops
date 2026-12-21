<?php /* Dream Team cards: make pack codes (14 Nov 2026). */ ?>
<?php require APP_ROOT . '/views/cards/_tabs.php'; ?>
<div class="card-head">
  <h2>New pack batch</h2>
  <a class="btn" href="/cards/batches">Back to batches</a>
</div>
<p class="muted">A pack is one printed code that opens three cards in the app, with a foil pack animation. Good for rewards and camp prizes. The cards are picked when the pack is opened: one of each rarity below, choosing players the child hasn’t got yet where possible.</p>

<?php if ($errors): ?><div class="flash bad"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>

<form method="post" action="/cards/packs/new" class="card stack">
  <?= csrf_field() ?>
  <div class="row">
    <label>Batch name<input name="name" value="<?= e($v['name']) ?>" maxlength="100" required placeholder="e.g. February camp prize packs"></label>
    <label>Number of packs<input type="number" name="packs" value="<?= e($v['packs']) ?>" min="1" max="<?= DTC_MAX_PACKS ?>" required></label>
  </div>

  <fieldset class="dtc-set">
    <legend>What’s inside each pack</legend>
    <div class="row">
      <?php foreach ([1, 2, 3] as $i): $cur = $v['slots'][$i - 1] ?? ''; ?>
        <label>Card <?= $i ?>
          <select name="slot<?= $i ?>"><?php foreach (DTC_RARITY_COPIES as $r => $_): ?><option value="<?= e($r) ?>" <?= $cur === $r ? 'selected' : '' ?>><?= e(DTC_RARITIES[$r]) ?></option><?php endforeach; ?></select>
        </label>
      <?php endforeach; ?>
      <label>Cards from
        <select name="series">
          <option value="">All series</option>
          <?php foreach ($allSeries as $s): ?><option value="<?= e($s['series']) ?>" <?= $v['series'] === $s['series'] ? 'selected' : '' ?>><?= e($s['series']) ?></option><?php endforeach; ?>
        </select>
      </label>
    </div>
    <p class="small muted">Only Live cards go into packs. The app shows the cards from the most common to the rarest, so the best one is revealed last.</p>
  </fieldset>

  <label>Notes <span class="small">(optional)</span><input name="notes" value="<?= e($v['notes']) ?>" maxlength="500" placeholder="e.g. for the February half-term camp"></label>
  <div><button class="primary">Make pack codes</button></div>
</form>
