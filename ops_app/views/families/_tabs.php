<?php $tp = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH); ?>
<h1><?= $tp === '/children' ? 'Children' : ($tp === '/tags' ? 'Tags' : ($tp === '/credits' ? 'Credits' : 'Families')) ?></h1>
<nav class="tabs">
  <a href="/families" class="<?= $tp === '/families' ? 'active' : '' ?>">Families</a>
  <a href="/children" class="<?= $tp === '/children' ? 'active' : '' ?>">Children</a>
  <a href="/tags" class="<?= $tp === '/tags' ? 'active' : '' ?>">Tags</a>
  <a href="/credits" class="<?= $tp === '/credits' ? 'active' : '' ?>">Credits</a>
</nav>
