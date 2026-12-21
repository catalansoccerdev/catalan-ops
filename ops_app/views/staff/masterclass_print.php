<!doctype html>
<html lang="en-GB">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'Masterclass') ?> · Catalan Soccer</title>
<link rel="stylesheet" href="/assets/masterclass.css?v=1">
<body class="mc-print">
<div class="mc-print-bar"><button type="button" data-mc-print>Print or save as PDF</button> <a href="/masterclass" data-mc-back>Back</a></div>
<?= $content ?>
<script src="/assets/masterclass.js?v=1" defer></script>
</body>
</html>
