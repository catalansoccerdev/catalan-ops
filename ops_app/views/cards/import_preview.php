<?php /* Dream Team cards: bulk upload, step 2: check before saving (18 Nov 2026). */
$ok = array_values(array_filter($items, fn ($it) => empty($it['errors'])));
$bad = count($items) - count($ok);
$labels = ['new' => ['New card', 'good'], 'version' => ['New version', 'good'], 'update' => ['Update', 'neutral'], 'files' => ['Pictures', 'neutral']];
?>
<?php require APP_ROOT . '/views/cards/_tabs.php'; ?>
<div class="card-head">
  <h2>Check the upload</h2>
  <a class="btn" href="/cards/import">Start again</a>
</div>

<?php if ($problems): ?>
<section class="card">
  <h2>Problems</h2>
  <ul><?php foreach ($problems as $p): ?><li><?= e($p) ?></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>

<?php if ($items): ?>
<section class="card">
  <p><b><?= count($ok) ?></b> card<?= count($ok) === 1 ? '' : 's' ?> ready to save<?= $bad ? ', <b>' . $bad . '</b> with problems (skipped unless you fix the spreadsheet and start again)' : '' ?>.</p>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th><?= $hasCsv ? 'Line' : 'Card' ?></th><th></th><th>Card</th><th>Rarity</th><th>Stats</th><th>Picture</th><th>Front</th></tr></thead>
    <tbody>
    <?php foreach ($items as $it): $v = $it['v']; [$lab, $cls] = $labels[$it['action']] ?? ['', 'neutral']; ?>
      <tr<?= $it['errors'] ? ' class="dtc-row-bad"' : '' ?>>
        <td><?= $hasCsv ? (int) $it['line'] : '#' . (int) $v['card_no'] ?></td>
        <td><span class="badge <?= e($cls) ?>"><?= e($lab) ?></span></td>
        <td><b><?= e((string) $v['name']) ?></b><?= !empty($v['version']) ? ' <span class="muted">' . e((string) $v['version']) . '</span>' : '' ?>
          <br><span class="small muted"><?= e((string) $v['series']) ?> #<?= (int) $v['card_no'] ?> · <?= e((string) $v['position']) ?><?= isset($v['status']) ? ' · ' . e(DTC_STATUSES[$v['status']] ?? (string) $v['status']) : '' ?></span>
          <?php if ($it['note']): ?><br><span class="small"><?= e($it['note']) ?></span><?php endif; ?>
          <?php foreach ($it['errors'] as $er): ?><br><span class="field-error"><?= e($er) ?></span><?php endforeach; ?></td>
        <td><?= dtc_rarity_pill((string) $v['rarity']) ?></td>
        <td class="small"><?php if ($it['action'] !== 'files'): ?><b><?= (int) $v['overall'] ?></b> · <?= (int) $v['pace'] ?>/<?= (int) $v['shooting'] ?>/<?= (int) $v['passing'] ?>/<?= (int) $v['dribbling'] ?>/<?= (int) $v['defending'] ?>/<?= (int) $v['physical'] ?><?php endif; ?></td>
        <td class="small"><?= $it['picture'] ? e((string) $it['picture'][0]) : '<span class="muted">–</span>' ?></td>
        <td class="small"><?= $it['front'] ? e((string) $it['front'][0]) : '<span class="muted">–</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if ($ok): ?>
  <form method="post" action="/cards/import/save" class="row">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <button class="primary">Save <?= count($ok) ?> card<?= count($ok) === 1 ? '' : 's' ?></button>
    <span class="small muted">Stats are PAC/SHO/PAS/DRI/DEF/PHY (goalkeepers DIV/HAN/KIC/REF/SPD/POS). Existing cards keep their printed codes and collections.</span>
  </form>
  <?php endif; ?>
</section>
<?php elseif (!$problems): ?>
<p class="muted">Nothing to upload.</p>
<?php endif; ?>
