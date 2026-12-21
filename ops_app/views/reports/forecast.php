<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Next term forecast<?= $f['key'] ? ': ' . e($f['label']) : '' ?></h1>
<?php if (!$f['key']): ?>
<section class="card"><p class="muted">Next term's classes haven't been set up yet (no pending classes after this term).</p></section>
<?php else: ?>
<p class="muted small">From next term's classes (<?= (int) $f['classes'] ?> pending classes): every paid place, valued at its invoice (or the class price where there's no invoice yet), plus this term's places marked not renewing (at their class price), which then come off again.</p>
<div class="stats">
  <div class="stat"><b><?= money($f['gross']) ?></b><span>If everyone renewed (<?= (int) $f['places'] ?> places, <?= (int) $f['kids'] ?> children)</span></div>
  <div class="stat"><b>− <?= money($f['nr']) ?></b><span>Not renewing (<?= (int) $f['nr_places'] ?> places)</span></div>
  <div class="stat"><b><?= money($f['net']) ?></b><span>Projected income</span></div>
  <div class="stat <?= $f['gap'] === null ? 'quiet' : '' ?>"><b><?= $f['gap'] === null ? '-' : ($f['gap'] > 0 ? money($f['gap']) . ' short' : money(-$f['gap']) . ' over') ?></b><span>Gap to target<?= $f['target'] > 0 ? ' of ' . money($f['target']) : '' ?></span></div>
</div>
<section class="card">
  <table class="list">
    <tr><td>Already paid towards next term</td><td class="num"><?= money($f['paid']) ?></td></tr>
    <tr><td>Still to collect (projected less paid)</td><td class="num"><?= money(max(0, $f['net'] - $f['paid'])) ?></td></tr>
    <tr><td>Of the booked income, estimated from class prices (no invoice yet)</td><td class="num"><?= money($f['estimated']) ?></td></tr>
    <tr><td>This term's members with no place next term yet</td><td class="num"><?= (int) $f['unplaced']['kids'] ?> children · up to <?= money($f['unplaced']['value']) ?></td></tr>
    <?php if ($f['target'] > 0): ?><tr><td>Projected plus all of those placed</td><td class="num"><?= money($f['net'] + $f['unplaced']['value']) ?></td></tr><?php endif; ?>
  </table>
  <form method="post" action="/reports/forecast" class="inline-form"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($f['key']) ?>">
    <label>Target for <?= e($f['label']) ?> £ <input name="target" size="10" value="<?= $f['target'] > 0 ? e(number_format($f['target'], 2, '.', '')) : '' ?>"></label> <button>Save target</button>
  </form>
</section>
<?php endif; ?>
