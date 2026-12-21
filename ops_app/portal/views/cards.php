<?php /** Cards tab (26 Nov 2026): a tile per child into their Dream Team (the cards app at /cards, same sign-in). */ ?>
<h1 class="pa-vh">Cards</h1>
<?php foreach ($kids as $k): ?>
  <a class="pa-card pa-kid pa-tile" href="/cards/kid/<?= (int) $k['id'] ?>">
    <span class="pa-avatar" aria-hidden="true"><?= e(pa_initial($k['name'])) ?></span>
    <span class="pa-row-main"><b class="pa-tile-name"><?= e($k['name']) ?></b><span class="pa-sub"><?= pa_icon('cards') ?><?= $k['cards'] === null ? 'Dream Team' : ($k['cards'] === 1 ? '1 card' : (int) $k['cards'] . ' cards') ?></span></span>
    <?= pa_icon('chevron') ?>
  </a>
<?php endforeach; ?>
<p class="pa-center"><a class="pa-btn pa-btn-big" href="/cards/add"><?= pa_icon('plus') ?>Add a card</a></p>
