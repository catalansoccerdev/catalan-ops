<?php
$gapLabel = function (?int $gap): string {
    if ($gap === null) {
        return '';
    }
    if ($gap === 0) {
        return '<span class="badge good">Same time</span>';
    }
    $t = $gap >= 60 ? intdiv($gap, 60) . 'h' . ($gap % 60 ? ' ' . ($gap % 60) . 'm' : '') : $gap . ' mins';
    return '<span class="badge ' . ($gap <= 75 ? 'good' : '') . '">' . ($gap <= 75 ? 'Back to back · ' : '') . $t . ' apart</span>';
};
?>
<p class="crumbs"><a href="/classes">Classes</a></p>
<h1>Find classes for siblings</h1>
<p class="hint">Enter each child's age (e.g. <b>6, 11</b>). You'll see each day with the classes that have space for every child, best matches first.</p>

<form method="get" action="/classes/siblings" class="card stack">
  <?php if ($family): ?><input type="hidden" name="family" value="<?= (int) $family['id'] ?>"><?php endif; ?>
  <div class="row">
    <label class="grow">Ages<input name="ages" value="<?= e($agesIn) ?>" placeholder="e.g. 6, 11" autofocus></label>
    <label>Term
      <select name="term">
        <option value="live" <?= $term === 'live' ? 'selected' : '' ?>>This term</option>
        <option value="pending" <?= $term === 'pending' ? 'selected' : '' ?>>Next term</option>
        <option value="both" <?= $term === 'both' ? 'selected' : '' ?>>Both</option>
      </select></label>
  </div>
  <div class="row sib-days">
    <span class="small muted">Days:</span>
    <?php foreach ($days as $d): ?>
      <label class="inline"><input type="checkbox" name="days[]" value="<?= $d ?>" <?= in_array($d, $pickDays, true) ? 'checked' : '' ?>> <?= ucfirst(substr($d, 0, 3)) ?></label>
    <?php endforeach; ?>
    <span class="small muted">(none ticked = any day)</span>
  </div>
  <div class="row">
    <label class="inline"><input type="checkbox" name="wide" value="1" <?= $wide ? 'checked' : '' ?>> Include the age group either side</label>
    <label class="inline"><input type="checkbox" name="full" value="1" <?= $showFull ? 'checked' : '' ?>> Show full classes too</label>
    <button class="primary">Find classes</button>
  </div>
</form>

<?php if ($kids): ?>
  <p class="small">
    <?php if ($family): ?>For <a href="/families/<?= (int) $family['id'] ?>"><?= e($family['name']) ?></a>: <?php endif; ?>
    <?php foreach ($kids as $k): ?>
      <span class="badge"><?= e($k['label']) ?> · age <?= (int) $k['age'] ?> → <?= e($k['groups'] ? implode('/', $k['groups']) : 'no age group') ?></span>
    <?php endforeach; ?>
  </p>

  <?php if (!$byDay): ?><p class="card muted">No classes with space found. Try "Include the age group either side", another term, or more days.</p><?php endif; ?>

  <?php foreach ($byDay as $day => $perKid): $s = $summary[$day]; ?>
  <section class="card sib-day <?= $s['all'] ? 'sib-ok' : 'faded' ?>">
    <div class="card-head">
      <h2><?= ucfirst($day) ?>
        <?php if ($s['all']): ?><span class="badge good">Space for all <?= count($kids) ?></span> <?= $gapLabel($s['gap']) ?>
        <?php else: ?><span class="badge warn"><?= (int) $s['covered'] ?> of <?= count($kids) ?> children</span><?php endif; ?>
      </h2>
    </div>
    <div class="sib-cols">
      <?php foreach ($kids as $i => $k): ?>
      <div>
        <h3 class="small"><?= e($k['label']) ?> (<?= (int) $k['age'] ?>)</h3>
        <?php if (empty($perKid[$i])): ?><p class="small muted">Nothing on <?= ucfirst($day) ?>.</p><?php else: ?>
        <table class="list">
          <tbody>
          <?php foreach ($perKid[$i] as $c): ?>
            <tr class="<?= $c['full'] ? 'faded' : '' ?>">
              <td class="nowrap"><b><?= e($c['time']) ?></b></td>
              <td><a href="/classes/<?= (int) $c['id'] ?>"><?= e($c['name']) ?></a><?= $c['status'] === 'pending' ? ' <span class="badge">Next term</span>' : '' ?>
                <?= $c['avg_age'] !== null ? '<div class="small muted">Avg age ' . e((string) $c['avg_age']) . '</div>' : '' ?></td>
              <td class="num nowrap"><?= $c['spaces'] === null ? '<span class="small muted">' . (int) $c['enrolled'] . ' in</span>' : ($c['full'] ? '<span class="badge bad">Full</span>' : '<span class="badge good">' . (int) $c['spaces'] . ' free</span>') ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endforeach; ?>
<?php endif; ?>
