<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Import a CRM export</h1>
<p>Upload a CSV downloaded from the old 6B CRM. Records are matched on the CRM's <b>Ref</b> number, so you can import a newer export later to refresh them without creating duplicates.</p>
<p class="muted">Recognised so far: <?= e(implode(', ', CsvImporter::TYPES)) ?>.</p>
<?php if ($error): ?><div class="flash bad"><?= e($error) ?></div><?php endif; ?>
<?php if ($result): ?>
  <div class="flash ok">Imported <?= e($result['type']) ?>: <?= number_format($result['total']) ?> rows — <?= number_format($result['created']) ?> new, <?= number_format($result['updated']) ?> updated, <?= number_format($result['skipped']) ?> skipped.</div>
<?php endif; ?>
<form method="post" action="/admin/import-csv" enctype="multipart/form-data" class="card narrow stack">
  <?= csrf_field() ?>
  <label>CSV file <input type="file" name="csv" accept=".csv,text/csv" required></label>
  <button class="primary">Upload and import</button>
</form>
<p class="muted">Delete the downloaded CSV from your computer afterwards — it contains personal data.</p>
