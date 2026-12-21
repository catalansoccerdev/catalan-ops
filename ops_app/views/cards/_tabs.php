<?php /* Dream Team cards: page heading and tabs (14 Nov 2026). */
$dtcPath = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$dtcOnCards = $dtcPath === '/cards' || (bool) preg_match('#^/cards/(\d+|new|import.*)$#', $dtcPath);
?>
<h1>Dream Team cards</h1>
<nav class="tabs">
  <a href="/cards" class="<?= $dtcOnCards ? 'active' : '' ?>">Cards</a>
  <a href="/cards/batches" class="<?= (str_starts_with($dtcPath, '/cards/batches') || str_starts_with($dtcPath, '/cards/packs')) ? 'active' : '' ?>">Print batches</a>
  <a href="/cards/codes" class="<?= $dtcPath === '/cards/codes' ? 'active' : '' ?>">Find a code</a>
  <a href="/cards/children" class="<?= str_starts_with($dtcPath, '/cards/children') ? 'active' : '' ?>">Children</a>
  <a href="/cards/rewards" class="<?= str_starts_with($dtcPath, '/cards/rewards') ? 'active' : '' ?>">Rewards</a>
  <a href="/cards/coins" class="<?= str_starts_with($dtcPath, '/cards/coins') ? 'active' : '' ?>">Coins</a>
  <?php if (Auth::isAdmin()): ?><a href="/cards/print" class="<?= str_starts_with($dtcPath, '/cards/print') ? 'active' : '' ?>">Printing</a><?php endif; ?>
</nav>
