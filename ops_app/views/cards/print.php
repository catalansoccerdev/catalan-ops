<?php /* Dream Team cards: Printing — the printer's size, the card rear, how the code goes on it, and a sample (14 Nov 2026). */ ?>
<?php require APP_ROOT . '/views/cards/_tabs.php'; ?>
<div class="card-head">
  <h2>Printing</h2>
  <?php if ($rear && $fontsOk): ?><a class="btn primary" href="/cards/print/sample">Download a sample print PDF</a><?php endif; ?>
</div>

<?php if (!$fontsOk): ?>
  <div class="flash bad">The card font is missing from Ops (storage/fonts), so card fronts can’t be drawn yet. Uploaded finished fronts and backs still work.</div>
<?php endif; ?>

<div class="dtp-rear">
  <figure class="dtp-preview">
    <?php if ($previewUrl): ?>
      <object class="dtp-pdf" data="<?= e($previewUrl) ?>#toolbar=0&amp;navpanes=0&amp;view=Fit" type="application/pdf" aria-label="Card rear preview">
        <?= $preview ?>
        <a href="<?= e($previewUrl) ?>" target="_blank" rel="noopener">Open the preview</a>
      </object>
    <?php else: ?>
      <?= $preview ?>
    <?php endif; ?>
    <figcaption class="small muted">
      <?= $rear ? 'Your card rear, exactly as it will print,' : 'No card rear yet. Shown' ?> with a sample code that opens nothing.
      <span class="dtp-key"><i class="dtp-cut"></i>cut line</span> <span class="dtp-key"><i class="dtp-safe"></i>keep words inside</span>
    </figcaption>
  </figure>

  <div class="dtp-side">
    <section class="card">
      <h2>Card rear</h2>
      <?php if ($rear): ?>
        <p>Uploaded <?= e(fdate((string) $rear['saved'], 'j M Y, H:i')) ?>.
          <?= $rear['cs'] === 'DeviceCMYK' ? 'CMYK' . ($rear['icc'] ? ' with its colour profile' : '') . ', kept exactly as it was made.' : 'RGB: the printer will convert it to CMYK.' ?></p>
      <?php else: ?>
        <p>Upload the rear artwork you send to the printer, without a code on it. Ops adds each card’s own code when it makes a print file.</p>
      <?php endif; ?>
      <form method="post" action="/cards/print" enctype="multipart/form-data" class="stack">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="rear">
        <label>Rear artwork <span class="small">(a PDF from Photoshop, or a JPEG, PNG or WebP at 815 × 1110 pixels)</span>
          <input type="file" name="rear" accept=".pdf,application/pdf,image/jpeg,image/png,image/webp" required></label>
        <div><button class="<?= $rear ? '' : 'primary' ?>"><?= $rear ? 'Replace card rear' : 'Upload card rear' ?></button></div>
      </form>
    </section>

    <section class="card">
      <h2>Code on the back</h2>
      <form method="post" action="/cards/print" class="stack">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="style">
        <div class="dtp-styles">
          <?php foreach ($previews as $key => $svg): [$l, $q] = explode('-', $key); ?>
            <label class="dtp-style">
              <?php $codeOnly = in_array($l, DTP_CODE_ONLY, true); ?>
              <input type="radio" name="style" value="<?= e($key) ?>" <?= $l === $backLayout && ($codeOnly || ($q === 'light') === $light) ? 'checked' : '' ?>>
              <span class="dtp-thumb"><?= $svg ?></span>
              <span><?= $codeOnly ? 'Typed code only, in the rear’s white box' : e(DTP_QR_STYLES[$q]) . ', ' . ($l === 'A' ? 'either side' : 'in the middle') ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <p class="small muted">Typed code only goes with the Catalan badge rear (3 Dec 2026): the code is printed in black inside its white box, with no QR code. For the QR layouts, a white QR code on black suits a dark rear; most phone cameras read it, but some older scanning apps only read dark codes on light, so scan the sample with a few phones before printing a batch.</p>
        <div><button>Save</button></div>
      </form>
    </section>
  </div>
</div>

<section class="card">
  <h2>What goes to the printer</h2>
  <dl class="facts">
    <dt>Card</dt><dd>63 × 88 mm</dd>
    <dt>Artwork</dt><dd>69 × 94 mm: the card plus 3 mm bleed on every side, which is 815 × 1110 pixels at 300 dpi. The same as the Photoshop files for the September batch.</dd>
    <dt>Keep inside</dt><dd>Words, faces and codes at least 3 mm inside the cut line (6 mm from the edge of the artwork).</dd>
    <dt>Print PDF</dt><dd>One page per side, in print-number order: card 1 front, card 1 back, card 2 front, and so on, the same order as the CSV. Each page has its cut line marked in the PDF (the trim box). Batches over <?= number_format(DTP_PART) ?> cards come in parts. If the printer wants fronts and backs as two files, each batch can also give fronts only and backs only, page for page.</dd>
    <dt>Fronts</dt><dd>Drawn by Ops from each card’s details and picture, in RGB (the printer converts it). A finished front from a designer can be uploaded on any card’s page instead<?= $customFronts ? ' (' . $customFronts . ' card' . ($customFronts === 1 ? ' has' : 's have') . ' one)' : '' ?>.</dd>
    <?php if (in_array($backLayout, DTP_CODE_ONLY, true)): ?>
    <dt>Backs</dt><dd>The card rear with each card’s own code printed in black in the white box. Families type it in at <?= e($appUrl) ?> (+ Add a card).</dd>
    <?php else: ?>
    <dt>Backs</dt><dd>The card rear with each card’s own QR code and code. The QR opens <?= e($appUrl) ?>/c/ and the code.</dd>
    <?php endif; ?>
  </dl>
</section>

<?php if ($rear): ?>
<section class="card">
  <h2>Remove the card rear</h2>
  <p class="muted small">Print files can’t be made without one. Upload a new rear instead if you just want to change it.</p>
  <form method="post" action="/cards/print" class="row">
    <?= csrf_field() ?>
    <input type="hidden" name="do" value="remove_rear">
    <label class="inline"><input type="checkbox" name="confirm" value="1" required> Yes, remove the card rear</label>
    <button class="danger">Remove</button>
  </form>
</section>
<?php endif; ?>
