<?php
/* Cards app: opening a pack (14 Nov 2026).
   The silver foil pack (Higgsfield) wobbles until it's tapped, tears open, and its cards rise out face down and flip
   one at a time, rarest last with a flash. pack.js runs it; without JavaScript, or with reduced motion, the opened cards simply show.
   $cards are already sorted from the most common to the rarest. */
$n = count($cards);
$best = $cards[$n - 1];
$big = in_array((string) $best['rarity'], ['elite', 'legend', 'potw', 'ballon'], true);
$names = [];
$newOnes = 0;
$tags = ['new' => 'New!', 'upgrade' => 'Upgrade!', 'version' => 'New version'];
foreach ($cards as $c) {
    $names[] = (string) $c['name'];
    if (in_array($c['news'] ?? '', ['new', 'upgrade', 'version'], true)) {
        $newOnes++;
    }
}
$packArt = ca_url('/assets/fx/' . (!empty($shopPack) ? 'pack-' . $shopPack . '.webp?v=3' : 'pack.webp?v=4'));
$list = $n > 1 ? implode(', ', array_slice($names, 0, -1)) . ' and ' . $names[$n - 1] : $names[0];
// A coach's pack (4 Dec 2026) passes its own links
$teamUrl = $teamUrl ?? ca_url('/kid/' . (int) $kid['child_id']);
$teamLabel = $teamLabel ?? 'See ' . $kid['first_name'] . '’s team';
$shopUrl = $shopUrl ?? (!empty($shopPack) ? ca_url('/kid/' . (int) $kid['child_id'] . '/shop') : ca_url('/add'));
$shopLabel = $shopLabel ?? (!empty($shopPack) ? 'Back to the shop' : 'Add another card');
?>
<noscript><link rel="stylesheet" href="<?= e(ca_url('/assets/noscript.css?v=1')) ?>"></noscript>
<section class="packout armed walk-<?= e($best['rarity']) ?><?= $big ? ' pack-big' : '' ?> cards-<?= $n ?><?= !empty($shopPack) ? ' shop-' . e($shopPack) : '' ?>">
  <div class="pack-stage">
    <div class="walk-rays" aria-hidden="true"></div>
    <div class="walk-burst" aria-hidden="true"></div>
    <button class="pack" type="button" aria-label="Open the pack">
      <img class="pack-body" src="<?= e($packArt) ?>" alt="">
      <img class="pack-top" src="<?= e($packArt) ?>" alt="">
    </button>
    <p class="pack-hint" aria-hidden="true">Tap the pack to open it</p>
    <div class="pack-cards">
      <?php foreach ($cards as $i => $d): $cardSize = 'sm'; $copies = 0; ?>
        <div class="pack-card pc<?= $i + 1 ?><?= $i === $n - 1 ? ' pc-best' : '' ?>">
          <div class="flip-inner">
            <div class="flip-back"><img src="<?= e(ca_url('/assets/fx/card-back.webp?v=4')) ?>" alt=""></div>
            <div class="flip-front"><?php require CA_APP . '/views/_card.php'; ?></div>
          </div>
          <?php $news = (string) ($d['news'] ?? ''); ?>
          <span class="pc-tag<?= $news === 'new' ? ' is-new' : ($news === 'upgrade' ? ' is-up' : '') ?>"><?= isset($tags[$news]) ? e($tags[$news]) : '×' . (int) $d['nth'] ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="walk-flash" aria-hidden="true"></div>
  <div class="walk-after">
    <p class="reveal-kicker"><?= $newOnes === $n ? $n . ' new players!' : ($newOnes > 0 ? $newOnes . ' new player' . ($newOnes === 1 ? '' : 's') . '!' : 'Pack opened!') ?></p>
    <h1><?= e($list) ?> join <?= e($kid['first_name']) ?>’s team</h1>
    <div class="rating-line">
      <?php if ($rating['rating'] !== null): ?>
        Team rating <b><?= (int) $rating['rating'] ?></b>
      <?php else: ?>
        <b><?= (int) $rating['need'] ?></b> more card<?= $rating['need'] === 1 ? '' : 's' ?> to unlock the team rating
      <?php endif; ?>
    </div>
    <?php require CA_APP . '/views/_new_rewards.php'; ?>
    <div class="stack">
      <a class="btn big wide" href="<?= e($teamUrl) ?>"><?= e($teamLabel) ?></a>
      <a class="btn ghost wide" href="<?= e($shopUrl) ?>"><?= e($shopLabel) ?></a>
    </div>
  </div>
  <button class="walk-skip" type="button">Tap to skip</button>
</section>
<script src="<?= e(ca_url('/assets/pack.js?v=2')) ?>"></script>
