<?php $v = fn($f) => @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . $f) ?: 1; ?>
<!doctype html>
<html lang="en-GB">
<head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title ?? 'Session plan') ?> · Catalan Coaching Lab</title>
<link rel="icon" type="image/png" sizes="512x512" href="/assets/catalan-icon-512.png">
<link rel="stylesheet" href="/assets/print.css?v=<?= $v('/assets/print.css') ?>">
<script src="/assets/pitch.js?v=<?= $v('/assets/pitch.js') ?>" defer></script>
<script src="/assets/session-print.js?v=<?= $v('/assets/session-print.js') ?>" defer></script>
</head>
<body class="pp">
<?= $content ?>
</body>
</html>
