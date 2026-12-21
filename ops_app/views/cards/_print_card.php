<?php
/* Dream Team cards: the print front on a card's page, with a download and an optional finished front (14 Nov 2026). Needs $d.
   Printed cards by player (1 Dec 2026): every version of a player shows the player's printed front, kept on their base card;
   Player of the Week and Ballon d'Or cards aren't printed. */
$dtpId = (int) $d['id'];
$dtpSpecial = in_array((string) $d['rarity'], DTC_SPECIAL, true);
$dtpPl = !$dtpSpecial && !empty($d['player_id']) ? dtc_print_player((int) $d['player_id'], (string) $d['series']) : null;
$dtpBase = $dtpPl ? $dtpPl['base'] : $d;
$dtpCustom = dtp_custom_front((int) $dtpBase['id']);
$dtpCanShow = $dtpCustom || dtp_fonts_ok();
$dtpV = substr(md5((string) ($dtpBase['updated_at'] ?? '') . json_encode($dtpCustom) . json_encode($dtpPl ? array_column($dtpPl['versions'], 'id') : [])), 0, 8);
?>
<section class="card" id="print">
  <div class="card-head">
    <h2>Print artwork</h2>
    <?php if ($dtpCanShow && !$dtpSpecial): ?><a class="btn" href="/cards/<?= $dtpId ?>/print">Download the print PDF</a><?php endif; ?>
  </div>
  <?php if ($dtpSpecial): ?>
    <p class="muted"><?= (string) $d['rarity'] === 'ballon'
        ? 'Ballon d’Or cards aren’t printed. They only come from the lucky card in Legend packs in the coin shop.'
        : 'Digital Player of the Week cards like this one aren’t printed. Printed Player of the Week cards are a print batch of players’ fronts with a Player of the Week band, always Prime or Legend.' ?></p>
  <?php else: ?>
  <?php if ($dtpPl): ?>
    <p class="small">Every printed <?= e($d['name']) ?> card has this front (front no. <b><?= sprintf('%02d', (int) $dtpPl['no']) ?></b> in the print list). The version is picked when it’s scanned: <?= e(dtc_version_names($dtpPl['versions'])) ?>.
      <?php if ((int) $dtpBase['id'] !== $dtpId): ?>The front is kept on the <a href="/cards/<?= (int) $dtpBase['id'] ?>#print"><?= e((string) ($dtpBase['version'] ?: 'base')) ?> card</a>.<?php endif; ?></p>
  <?php endif; ?>
  <div class="dtp-front">
    <?php if ($dtpCanShow): ?>
      <?php if ($dtpCustom && ($dtpCustom['cs'] ?? '') !== 'DeviceRGB'): ?>
        <object class="dtp-pdf" data="/cards/<?= $dtpId ?>/front?v=<?= e($dtpV) ?>#toolbar=0&amp;navpanes=0&amp;view=Fit" type="application/pdf" aria-label="Print front of <?= e($d['name']) ?>">
          <a href="/cards/<?= $dtpId ?>/front?v=<?= e($dtpV) ?>" target="_blank" rel="noopener">Open the front</a>
        </object>
      <?php else: ?>
        <a href="/cards/<?= $dtpId ?>/front?v=<?= e($dtpV) ?>" target="_blank" rel="noopener"><img src="/cards/<?= $dtpId ?>/front?v=<?= e($dtpV) ?>" alt="Print front of <?= e($d['name']) ?>" width="815" height="1110" loading="lazy"></a>
      <?php endif; ?>
    <?php else: ?>
      <p class="muted small">The card font is missing from Ops, so this front can’t be drawn yet.</p>
    <?php endif; ?>
    <div class="stack">
      <?php if ($dtpPl && $dtpPl['tier'] >= 2 && $dtpCanShow && ($dtpCustom['cs'] ?? 'DeviceRGB') === 'DeviceRGB'): ?>
        <p class="small"><a href="/cards/<?= $dtpId ?>/front?potw=1&amp;v=<?= e($dtpV) ?>" target="_blank" rel="noopener">See the Player of the Week version</a> (the same front with the Player of the Week band, for printed Player of the Week cards).</p>
      <?php endif; ?>
      <?php if ($dtpCustom): ?>
        <p>Print files use the finished front uploaded <?= e(fdate((string) ($dtpCustom['saved'] ?? ''), 'j M Y, H:i')) ?>
          (<?= ($dtpCustom['cs'] ?? '') === 'DeviceCMYK' ? 'CMYK, kept exactly as it was made' : 'RGB' ?>), not the one Ops draws.</p>
      <?php elseif ($dtpPl): ?>
        <p>No finished front yet, so Ops draws one at the printer’s size (69 × 94 mm with bleed) from the player’s name, position and picture, with no Overall or stats (they depend on the version scanned). The PDF has this front and a sample back.</p>
      <?php else: ?>
        <p>Ops draws this front at the printer’s size (69 × 94 mm with bleed) from the card’s details and picture. It changes when you save the card. The PDF has this front and a sample back.</p>
      <?php endif; ?>
      <form method="post" action="/cards/<?= $dtpId ?>/front" enctype="multipart/form-data" class="stack">
        <?= csrf_field() ?>
        <label><?= $dtpCustom ? 'Replace the finished front' : 'Use a finished front instead' ?> <span class="small">(a PDF from Photoshop, or a JPEG, PNG or WebP at 815 × 1110 pixels, with 3 mm bleed)</span>
          <input type="file" name="front" accept=".pdf,application/pdf,image/jpeg,image/png,image/webp" required></label>
        <div><button>Upload front</button></div>
      </form>
      <?php if ($dtpCustom): ?>
        <form method="post" action="/cards/<?= $dtpId ?>/front">
          <?= csrf_field() ?>
          <input type="hidden" name="remove" value="1">
          <button class="danger">Remove uploaded front</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</section>
