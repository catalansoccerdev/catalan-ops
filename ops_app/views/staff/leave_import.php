<div class="card-head"><h1>Staffing</h1></div>
<?php require __DIR__ . '/_tabs.php'; ?>
<?php if ($rows === null): ?>
<section class="card narrow-card">
  <h2>Import holidays &amp; sickness from Operations Master</h2>
  <ol class="steps">
    <li>Open the <b>TERM HOLIDAY ALLOCATION AND SICKNESS</b> tab.</li>
    <li>Select from the <b>SICKNESS/ HOLIDAYS</b> heading down to the last person above <b>LEAVING CATALAN</b>, across all the columns with dates in, and copy.</li>
    <li>Paste it below. (Or download the tab as .tsv or .csv and choose the file.)</li>
  </ol>
  <form method="post" action="/staff/leave/import" enctype="multipart/form-data" class="stack">
    <?= csrf_field() ?>
    <textarea name="sheet" rows="10" placeholder="Paste here"></textarea>
    <label>…or choose the file<input type="file" name="file" accept=".tsv,.csv,.txt"></label>
    <div class="row">
      <label>Year<input name="year" type="number" value="<?= (int) $year ?>"></label>
      <label>Month to use when the sheet only gives a day (e.g. “28th”)
        <select name="month"><?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>" <?= $m === $month ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option><?php endfor; ?></select></label>
    </div>
    <button class="primary">Read it</button>
  </form>
  <p class="hint">Nothing is saved yet: you'll see what was found and can correct it first. The “Leaving Catalan” section isn't imported.</p>
</section>
<?php else: ?>
<form method="post" action="/staff/leave/import/confirm" class="card">
  <?= csrf_field() ?>
  <h2>Check before importing</h2>
  <p class="hint">Rows marked <span class="badge warn">month guessed</span> only had a day in the sheet. Fix the dates if they're wrong. Untick anything you don't want.</p>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th></th><th>In the sheet</th><th>Who</th><th>From</th><th>To</th><th>Type</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $i => $r): ?>
      <tr class="<?= $r['exists'] ? 'faded' : '' ?>">
        <td class="tick"><input type="checkbox" name="r[<?= $i ?>][use]" value="1" <?= $r['exists'] ? '' : 'checked' ?> aria-label="Import this row"></td>
        <td><b><?= e($r['sheet_name']) ?></b><div class="small"><?= e($r['text']) ?></div>
          <?php if ($r['guessed']): ?><span class="badge warn">month guessed</span><?php endif; ?>
          <?php if ($r['exists']): ?><span class="badge">already in Ops</span><?php endif; ?>
          <input type="hidden" name="r[<?= $i ?>][text]" value="<?= e($r['text']) ?>"></td>
        <td><select name="r[<?= $i ?>][staff_id]" aria-label="Who"><option value="">Not matched — pick…</option>
          <?php foreach ($staffList as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $r['staff_id'] === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></td>
        <td><input type="date" name="r[<?= $i ?>][starts_on]" value="<?= e($r['starts_on']) ?>" aria-label="From"></td>
        <td><input type="date" name="r[<?= $i ?>][ends_on]" value="<?= e($r['ends_on']) ?>" aria-label="To"></td>
        <td><select name="r[<?= $i ?>][kind]" aria-label="Type"><?php foreach (LEAVE_KINDS as $k => $l): ?><option value="<?= $k ?>" <?= $r['kind'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <div class="row actions"><button class="primary">Import ticked rows</button><a class="btn" href="/staff/leave/import">Start again</a></div>
</form>
<?php endif; ?>
