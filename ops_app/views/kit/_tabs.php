<?php $kp = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH); ?>
<h1>Kit</h1>
<nav class="tabs">
  <a href="/kit" class="<?= $kp === '/kit' ? 'active' : '' ?>">Orders &amp; collections</a>
  <a href="/kit/stock" class="<?= $kp === '/kit/stock' ? 'active' : '' ?>">Products &amp; stock</a>
<a href="/kit/shop" class="<?= $kp === '/kit/shop' ? 'active' : '' ?>">Online shop<?php $kc = function_exists('kitshop_unmatched_count') ? kitshop_unmatched_count() : 0; echo $kc ? ' <span class="badge warn">' . $kc . ' to match</span>' : ''; ?></a>
</nav>
