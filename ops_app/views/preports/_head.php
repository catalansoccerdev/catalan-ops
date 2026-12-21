<?php /* Player reports: styles and script (Ops' CSP allows only files from Ops itself). */ $prpV = fn($f) => @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . $f) ?: 1; ?>
<link rel="stylesheet" href="/assets/preports.css?v=<?= $prpV('/assets/preports.css') ?>">
<script src="/assets/preports.js?v=<?= $prpV('/assets/preports.js') ?>" defer></script>
