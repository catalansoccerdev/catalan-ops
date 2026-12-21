<?php
/* Cards app: "Are you sure?" before a pack is bought with coins (14 Nov 2026), so a stray tap doesn't spend them. */
$kidId = (int) $kid['id'];
$price = (int) $pack['price'];
$left = (int) $balance - $price;
?>
<section class="panel narrow center confirm shop-<?= e($type) ?>">
  <img class="shop-art" src="<?= e(ca_url('/assets/fx/pack-' . $type . '.webp?v=3')) ?>" alt="" width="140" height="211">
  <h1>Open <?= e(ca_a((string) $pack['name'])) ?>?</h1>
  <p>This uses <b><?= e(ca_n($price)) ?></b> of <?= e($kid['first_name']) ?>’s <b><?= e(ca_n((int) $balance)) ?></b> coins.
    <?= e($kid['first_name']) ?> will have <b><?= e(ca_n($left)) ?></b> left.</p>
  <p class="confirm-warn">Once the pack is opened, you can’t get these coins back.</p>
  <form method="post" action="<?= e(ca_url('/kid/' . $kidId . '/shop')) ?>" class="stack">
    <?= ca_csrf_field() ?>
    <input type="hidden" name="tok" value="<?= e($tok) ?>">
    <input type="hidden" name="pack" value="<?= e($type) ?>">
    <input type="hidden" name="confirm" value="1">
    <button class="btn big wide">Yes, open it for <?= e(ca_n($price)) ?> coins</button>
    <a class="btn ghost wide" href="<?= e(ca_url('/kid/' . $kidId . '/shop')) ?>">No, go back</a>
  </form>
</section>
