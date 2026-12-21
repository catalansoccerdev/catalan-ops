<p class="crumbs"><a href="/sales">Sales</a></p>
<h1>Import sales from Sales Master</h1>
<?php if ($rows === null): ?>
<section class="card">
  <ol class="hint">
    <li>Open <b>Sales Master</b> in Google Sheets and go to the <b>Sales Tracker</b> tab.</li>
    <li>File → Download → <b>Comma-separated values (.csv)</b>.</li>
    <li>Choose that file below. You'll see every sale before anything is saved, and sales already in Ops are skipped, so it's safe to import again later.</li>
  </ol>
  <form method="post" action="/sales/import" enctype="multipart/form-data" class="stack">
    <?= csrf_field() ?>
    <label>CSV file<input type="file" name="file" accept=".csv,text/csv"></label>
    <details><summary class="small">Or paste the rows instead</summary><textarea name="sheet" rows="8" placeholder="Copy the rows from the Sales Tracker tab and paste here"></textarea></details>
    <button class="primary">Preview</button>
  </form>
</section>
<?php else:
  $new = array_filter($rows, fn($r) => !$r['exists']);
  $people = array_count_values(array_map(fn($r) => $r['seller'] ?: '(none)', $new));
?>
<form method="post" action="/sales/import/confirm" class="stack">
  <?= csrf_field() ?>
  <p><b><?= count($rows) ?></b> sales found · <b><?= count($new) ?></b> new<?= count($rows) - count($new) ? ' · ' . (count($rows) - count($new)) . ' already in Ops' : '' ?>.
    <?php foreach ($people as $p => $n): ?><span class="badge"><?= e($p) ?>: <?= $n ?></span> <?php endforeach; ?></p>
  <div class="row actions"><button class="primary">Import ticked sales</button> <a href="/sales/import">Start again</a></div>
  <div class="table-wrap"><table class="list">
    <thead><tr><th></th><th>Date</th><th>Who</th><th>CS</th><th>Child / parent</th><th>Class</th><th>Source</th><th>Outcome</th><th>Payment</th><th class="num">Paid</th><th class="num">Invoice</th><th class="small">Sheet said</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $i => $r): ?>
      <tr class="<?= $r['exists'] ? 'faded' : '' ?>">
        <td><?php if (!$r['exists']): ?><input type="hidden" name="r[<?= $i ?>][json]" value="<?= e(json_encode(array_diff_key($r, ['exists' => 1, 'family_id' => 1, 'sheet_status' => 1]))) ?>">
          <input type="checkbox" name="r[<?= $i ?>][use]" value="1" <?= $r['seller'] !== '' ? 'checked' : '' ?> aria-label="Import"><?php else: ?><span class="small muted">In Ops</span><?php endif; ?></td>
        <td class="nowrap small"><?= fdate($r['sale_date'], 'j M Y') ?></td>
        <td><?= $r['seller'] !== '' ? e($r['seller']) : '<span class="bad-text small">none</span>' ?></td>
        <td class="small"><?= $r['family_id'] ? '<a href="/families/' . (int) $r['family_id'] . '">' . (int) $r['cs_ref'] . '</a>' : (int) $r['cs_ref'] . ' <span class="muted">(not in Ops)</span>' ?></td>
        <td><?= e($r['child_name']) ?><div class="small muted"><?= e($r['parent_name']) ?></div></td>
        <td class="small"><?= e($r['class_label']) ?></td>
        <td class="small"><?= e($r['source']) ?></td>
        <td><?= e(SALE_OUTCOMES[$r['outcome']]) ?></td>
        <td><?= e(SALE_PAYMENTS[$r['payment']]) ?></td>
        <td class="num"><?= money($r['paid_now'] + $r['next_paid']) ?></td>
        <td class="num"><?= money($r['invoice_total'] + $r['next_invoice']) ?></td>
        <td class="small muted"><?= e($r['sheet_status']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="row actions"><button class="primary">Import ticked sales</button></div>
</form>
<?php endif; ?>
