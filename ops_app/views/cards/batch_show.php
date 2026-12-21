<?php /* Dream Team cards: one print batch (14 Nov 2026). */ ?>
<?php require APP_ROOT . '/views/cards/_tabs.php'; ?>
<div class="card-head">
  <h2><?= e($b['name']) ?><?= !empty($potw) ? ' <span class="dtc-pill dtc-r-potw">Player of the Week</span>' : '' ?></h2>
  <span>
    <?php if (Auth::isAdmin()): ?><a class="btn primary" href="/cards/batches/<?= (int) $b['id'] ?>/print">Download print PDF</a>
    <a class="btn" href="/cards/batches/<?= (int) $b['id'] ?>/export">Printer file (CSV)</a><?php endif; ?>
    <a class="btn" href="/cards/batches">Back to batches</a>
  </span>
</div>

<div class="stats">
  <div class="stat"><b><?= number_format($sum['codes'] - $sum['voided']) ?></b><span><?= $packs && !$rows ? 'Packs to print' : 'Cards to print' ?></span></div>
  <div class="stat"><b><?= number_format($sum['claimed']) ?></b><span>Claimed</span></div>
  <div class="stat"><b><?= number_format($sum['voided']) ?></b><span>Cancelled codes</span></div>
</div>

<section class="card">
  <dl class="facts">
    <dt>Series</dt><dd><?= e(dtc_series_label((string) $b['series'])) ?></dd>
    <?php if (!empty($potw)): ?><dt>Cards</dt><dd>Player of the Week: the player’s front with the Player of the Week band, a guaranteed Prime or Legend (3 versions: Prime <?= (int) $potwOdds[0] ?>% · Legend <?= (int) $potwOdds[1] ?>%; 2 versions: always Prime)</dd><?php endif; ?>
    <dt>Made</dt><dd><?= e(fdate($b['created_at'], 'j M Y, H:i')) ?><?= $b['created_by_name'] ? ' by ' . e($b['created_by_name']) : '' ?></dd>
    <dt>Printer file</dt><dd><?= $b['exported_at'] ? 'First downloaded ' . e(fdate($b['exported_at'], 'j M Y, H:i')) : 'Not downloaded yet' ?></dd>
    <?php if ($b['notes']): ?><dt>Notes</dt><dd><?= e($b['notes']) ?></dd><?php endif; ?>
  </dl>
  <?php if ($players): ?>
  <p class="small muted">The printer file has one row per card: its print number, code and QR link (<?= e(dtc_app_url()) ?>/c/…), plus the front number (which finished front goes on it), whether it’s a normal or Player of the Week card, the player and the versions it could be, in front-number order. Cancelled codes are left out.</p>
  <?php else: ?>
  <p class="small muted">The printer file has one row per card: its print number, code and QR link (<?= e(dtc_app_url()) ?>/c/…), plus the card’s number, name and rarity, in card-number order<?= $packs ? '. Pack codes say “Pack” with what’s inside' : '' ?>. Cancelled codes are left out.</p>
  <?php endif; ?>
</section>

<?php if (Auth::isAdmin()): $dtpCount = (int) $sum['codes'] - (int) $sum['voided']; $dtpParts = (int) ceil($dtpCount / DTP_PART); $dtpBase = '/cards/batches/' . (int) $b['id'] . '/print'; ?>
<section class="card">
  <h2>Print files</h2>
  <?php if (!dtp_has_rear()): ?><p class="flash bad">Upload the card rear on the <a href="/cards/print">Printing</a> page first, so the backs can be made.</p><?php endif; ?>
  <p class="small muted">The print PDF has each card’s front, then its back with its own QR code and code, in print-number order (the same order as the CSV). Every page is 69 × 94 mm: the 63 × 88 mm card plus 3 mm bleed. If the printer wants fronts and backs as separate files, use fronts only and backs only: they match page for page.</p>
  <?php if ($dtpParts > 1): ?>
    <div class="table-wrap">
    <table class="list">
      <thead><tr><th>Part</th><th>Print no.</th><th>Download</th></tr></thead>
      <tbody>
      <?php for ($dtpI = 1; $dtpI <= $dtpParts; $dtpI++): ?>
        <tr>
          <td><?= $dtpI ?> of <?= $dtpParts ?></td>
          <td><?= number_format(($dtpI - 1) * DTP_PART + 1) ?> to <?= number_format(min($dtpCount, $dtpI * DTP_PART)) ?></td>
          <td><a href="<?= e(url($dtpBase, ['part' => $dtpI])) ?>">Front and back</a> · <a href="<?= e(url($dtpBase, ['part' => $dtpI, 'sides' => 'fronts'])) ?>">Fronts only</a> · <a href="<?= e(url($dtpBase, ['part' => $dtpI, 'sides' => 'backs'])) ?>">Backs only</a></td>
        </tr>
      <?php endfor; ?>
      </tbody>
    </table>
    </div>
  <?php else: ?>
    <p class="small"><a href="<?= e(url($dtpBase, ['sides' => 'fronts'])) ?>">Fronts only</a> · <a href="<?= e(url($dtpBase, ['sides' => 'backs'])) ?>">Backs only</a></p>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($packs): ?>
<div class="table-wrap">
<table class="list">
  <thead><tr><th>Pack</th><th>Each opens</th><th>Printed</th><th>Opened</th><th>Cancelled</th></tr></thead>
  <tbody>
  <?php foreach ($packs as $p): ?>
    <tr>
      <td>Pack of <?= count(dtc_pack_list($p['pack'])) ?></td>
      <td><?php foreach (dtc_pack_list($p['pack']) as $r): ?><?= dtc_rarity_pill($r) ?> <?php endforeach; ?></td>
      <td><?= number_format((int) $p['codes'] - (int) $p['voided']) ?></td>
      <td><?= number_format((int) $p['claimed']) ?></td>
      <td><?= (int) $p['voided'] ? number_format((int) $p['voided']) : '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>

<?php if ($players): ?>
<div class="table-wrap">
<table class="list">
  <thead><tr><th>Front no.</th><th>Player</th><th>Printed</th><th>Claimed</th><th>Scans gave</th><th>Cancelled</th></tr></thead>
  <tbody>
  <?php foreach ($players as $p): ?>
    <tr>
      <td><?= $p['no'] ? sprintf('%02d', (int) $p['no']) : '' ?></td>
      <td><?php if ($p['base']): ?><a href="/cards/<?= (int) $p['base']['id'] ?>"><?= e($p['name']) ?></a><?php else: ?><?= e($p['name']) ?><?php endif; ?> <span class="muted small"><?= e($p['position']) ?></span></td>
      <td><?= number_format((int) $p['codes'] - (int) $p['voided']) ?></td>
      <td><?= number_format((int) $p['claimed']) ?></td>
      <td class="small"><?php foreach ($p['gave'] as $g): ?><?= dtc_rarity_pill((string) $g['rarity']) ?> <?= (int) $g['n'] ?>&nbsp; <?php endforeach; ?></td>
      <td><?= (int) $p['voided'] ? number_format((int) $p['voided']) : '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>

<?php if ($rows): ?>
<div class="table-wrap">
<table class="list">
  <thead><tr><th>No.</th><th>Card</th><th>Rarity</th><th>Status</th><th>Printed</th><th>Claimed</th><th>Cancelled</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= (int) $r['card_no'] ?></td>
      <td><a href="/cards/<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a> <span class="muted small"><?= e($r['position']) ?> · <?= (int) $r['overall'] ?></span></td>
      <td><?= dtc_rarity_pill((string) $r['rarity']) ?></td>
      <td><?= dtc_status_badge((string) $r['status']) ?></td>
      <td><?= number_format((int) $r['codes'] - (int) $r['voided']) ?></td>
      <td><?= number_format((int) $r['claimed']) ?></td>
      <td><?= (int) $r['voided'] ? number_format((int) $r['voided']) : '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>

<?php if (Auth::isAdmin() && $sum['claimed'] === 0): ?>
<section class="card">
  <h2>Delete this batch</h2>
  <p class="muted small">Removes all <?= number_format($sum['codes']) ?> of its codes. Only possible while none have been claimed. Don’t delete a batch that has already been printed: the cards would stop working.</p>
  <form method="post" action="/cards/batches/<?= (int) $b['id'] ?>/delete" class="row">
    <?= csrf_field() ?>
    <label class="inline"><input type="checkbox" name="confirm" value="1" required> Yes, delete “<?= e($b['name']) ?>” and its codes</label>
    <button class="danger">Delete batch</button>
  </form>
</section>
<?php endif; ?>
