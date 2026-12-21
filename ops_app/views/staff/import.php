<div class="card-head"><h1>Staffing</h1></div>
<?php require __DIR__ . '/_tabs.php'; ?>

<?php if (!$preview): ?>
<section class="card narrow-card">
  <h2>Import the rota grid from Operations Master</h2>
  <ol class="steps">
    <li>Open the <b>Operations Master</b> sheet and click the grid tab (e.g. <b>Grid Sept-Dec 26</b>).</li>
    <li>File → Download → <b>Tab-separated values (.tsv)</b> or <b>Comma-separated values (.csv)</b>. That downloads just that tab.</li>
    <li>Upload it here. You'll see what it found before anything is saved.</li>
  </ol>
  <form method="post" action="/staff/import" enctype="multipart/form-data" class="stack">
    <?= csrf_field() ?>
    <label>Grid file<input type="file" name="grid" accept=".csv,.tsv,.txt,text/csv,text/tab-separated-values" required></label>
    <label>Year the weeks are in<input type="number" name="year" value="<?= e(date('Y')) ?>" min="2020" max="2100"></label>
    <button class="primary">Upload and check</button>
  </form>
  <p class="hint">Names are matched to staff by name or "other names on the sheet". Importing a week again replaces what was imported for that week before; anything added by hand in Ops is kept.</p>
</section>
<?php else: $total = array_sum(array_column($preview['weeks'], 'shifts')); ?>
<form method="post" action="/staff/import/confirm" class="card">
  <?= csrf_field() ?>
  <input type="hidden" name="token" value="<?= e($token) ?>"><input type="hidden" name="year" value="<?= (int) $year ?>">
  <h2>Found in <?= e($filename) ?></h2>
  <table class="list">
    <thead><tr><th>Import</th><th>Week</th><th class="num">Sessions</th><th class="num">Names not matched</th><th>Already in Ops</th></tr></thead>
    <tbody><?php foreach ($preview['weeks'] as $wk => $w): ?>
      <tr>
        <td><input type="checkbox" name="weeks[]" value="<?= e($wk) ?>" checked aria-label="Import w/c <?= e(fdate($wk)) ?>"></td>
        <td>w/c <?= e(fdate($wk, 'D j M Y')) ?></td>
        <td class="num"><?= (int) $w['shifts'] ?></td>
        <td class="num"><?= $w['unknown'] ?: '' ?></td>
        <td class="small"><?= $w['existing'] ? (int) $w['existing'] . ' imported — will be replaced' : '' ?><?= $w['manual'] ? ($w['existing'] ? '; ' : '') . (int) $w['manual'] . ' added by hand — kept' : '' ?></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table>

  <?php if ($preview['unknown']): ?>
    <h2 class="gap-top">Names that don't match anyone</h2>
    <p class="hint">Choose whether to add each one as new staff (their sessions are then imported) or skip them. If a name is someone already in Ops, add it to their "other names on the sheet" and upload again.</p>
    <table class="list">
      <thead><tr><th>Add as</th><th>Name on sheet</th><th class="num">Sessions</th><th>e.g.</th></tr></thead>
      <tbody><?php foreach ($preview['unknown'] as $key => $u):
        $looksLikeName = preg_match("/^[A-Za-z][A-Za-z' -]{1,40}$/", $u['name']) && !preg_match('/\bNO$/i', $u['name']) && str_word_count($u['name']) <= 3; ?>
        <tr>
          <td><select name="create[<?= e($key) ?>]" aria-label="Add <?= e($u['name']) ?>">
            <option value="">Skip</option>
            <option value="trial" <?= $looksLikeName && $u['trial'] ? 'selected' : '' ?>>New trial (unpaid)</option>
            <option value="freelance" <?= $looksLikeName && !$u['trial'] ? 'selected' : '' ?>>New freelance</option>
          </select></td>
          <td><?= e($u['name']) ?><?= $u['trial'] ? ' <span class="badge warn">trial</span>' : '' ?></td>
          <td class="num"><?= (int) $u['count'] ?></td>
          <td class="small muted"><?= e(implode(', ', $u['examples'])) ?></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table>
  <?php endif; ?>

  <div class="row actions gap-top">
    <button class="primary">Import <?= number_format($total) ?> sessions</button>
    <a class="btn" href="/staff/import">Start again</a>
  </div>
</form>
<?php endif; ?>
