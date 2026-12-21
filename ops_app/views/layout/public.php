<!doctype html>
<html lang="en-GB">
<head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title ?? 'Book a Catalan Class') ?> · Catalan Soccer</title>
<?php $v = fn($f) => @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . $f) ?: 1; ?>
<link rel="stylesheet" href="/assets/book.css?v=<?= $v('/assets/book.css') ?>">
</head>
<body class="bk">
<header class="bk-top"><a href="https://catalansoccer.com">Catalan Soccer</a><span>Kirkstall, Leeds</span></header>
<main class="bk-main">
<?= $content ?>
</main>
<footer class="bk-foot">Catalan Soccer · Kirkstall, Leeds · <a href="https://catalansoccer.com">catalansoccer.com</a></footer>
</body>
</html>
