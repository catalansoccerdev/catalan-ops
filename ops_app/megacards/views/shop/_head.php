<?php /** @var string $title */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive">
<title><?= e($title) ?></title>
<meta name="description" content="Mega-sized Catalan Soccer collector cards for Christmas. Order online, collect at class.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Baloo+2:wght@700;800&amp;family=Nunito:wght@500;600;700;800&amp;display=swap">
<link rel="icon" type="image/png" href="assets/badge.png?v=2">
<link rel="stylesheet" href="assets/shop.css?v=11">
</head>
<body<?= !empty($bodyAttrs) ? ' ' . $bodyAttrs : '' ?>>
<a class="skip" href="#<?= !empty($showNav) ? 'designs' : 'main' ?>"><?= !empty($showNav) ? 'Skip to the cards' : 'Skip to content' ?></a>
<div class="stage<?= !empty($stageClass) ? ' ' . $stageClass : '' ?>">
<header class="top">
  <div class="wrap top-row">
    <a class="brand" href="./"><img src="assets/badge.png?v=2" alt="Catalan Soccer" width="263" height="300"><span class="brand-text"><span class="brand-kicker">Catalan Soccer</span><span class="brand-name">Mega Cards</span></span></a>
    <?php if (!empty($showNav)): ?>
    <div class="top-side">
      <nav class="top-nav" aria-label="Page sections"><a href="#designs">Designs</a><a href="#how">How it works</a><a href="#faq">Questions</a></nav>
      <a class="btn btn-ghost" href="#order"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l-1 13H7L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg><span>Basket · <span data-basket-count>0</span> · <span data-basket-total>£0.00</span></span></a>
    </div>
    <?php endif; ?>
  </div>
</header>
