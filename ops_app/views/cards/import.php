<?php /* Dream Team cards: bulk upload, step 1 (18 Nov 2026). */ ?>
<?php require APP_ROOT . '/views/cards/_tabs.php'; ?>
<div class="card-head">
  <h2>Upload cards</h2>
  <a class="btn" href="/cards">Back to cards</a>
</div>
<p class="muted">Add a whole series at once from a spreadsheet, with the players’ pictures and the finished print fronts. You’ll see a preview of every card before anything is saved.</p>

<form method="post" action="/cards/import" enctype="multipart/form-data" class="card stack">
  <?= csrf_field() ?>
  <label>Spreadsheet (CSV) <span class="small">(optional: one row per card)</span>
    <input type="file" name="csv" accept=".csv,text/csv"></label>
  <p class="small"><a href="/cards/import/template">Download the template</a>. Columns: series, card_no, player, version, position, era (current, icon or legend), rarity (common, rare, elite, legend, potw or ballon), overall (blank = the average), pace, shooting, passing, dribbling, defending, physical (for goalkeepers: diving, handling, kicking, reflexes, speed, positioning), tagline, status (draft, live or retired; blank = draft), picture, front. Save it from Excel or Google Sheets as CSV.</p>
  <ul class="small muted">
    <li>A card already in Ops (same series and card number) is updated. Anything else is a new card.</li>
    <li>Rows with the same player name become versions of one player, e.g. a rare base card and an elite “Best Season”. Put the version’s title in the version column.</li>
  </ul>

  <label>Players’ pictures <span class="small">(JPEG, PNG or WebP under 5 MB each: shoulders-up cut-outs look best)</span>
    <input type="file" name="pictures[]" accept="image/jpeg,image/png,image/webp" multiple></label>
  <label>Finished print fronts <span class="small">(flattened Photoshop PDFs, or 815 × 1110 pictures, made on the front template)</span>
    <input type="file" name="fronts[]" accept=".pdf,application/pdf,image/jpeg,image/png,image/webp" multiple></label>
  <p class="small muted">Files are matched to cards by the picture and front columns, or by the number at the start of the file name: pictures by card number (07.png, 7-leo-marquez.png), finished fronts by front number in the print list (01-kylian-mbappe.png). Every printed card of a player has the same front, so one front per player is enough.
    Up to <?= (int) $maxFiles ?> files and <?= e($maxPost) ?> per upload, so send big sets of fronts in a few goes (with no spreadsheet, as below).</p>

  <label>Series <span class="small">(for files without a spreadsheet: they go to existing cards in this series)</span>
    <select name="series"><option value="">Choose a series</option>
      <?php foreach ($allSeries as $s): ?><option value="<?= e($s['series']) ?>"><?= e($s['series']) ?> (<?= (int) $s['n'] ?> cards)</option><?php endforeach; ?>
    </select></label>
  <div><button class="primary">Check the upload</button></div>
</form>
