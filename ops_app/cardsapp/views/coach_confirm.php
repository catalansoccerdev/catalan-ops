<?php
/* Cards app: "Are you sure?" before a coach opens a pack with today's coins (4 Dec 2026), so a stray tap doesn't spend them. */
$price = (int) $pack['price'];
$left = (int) $balance - $price;
?>
<section class="panel narrow center confirm shop-<?= e($type) ?>">
  <img class="shop-art" src="<?= e(ca_url('/assets/fx/pack-' . $type . '.webp?v=3')) ?>" alt="" width="140" height="211">
  <h1>Open <?= e(ca_a((string) $pack['name'])) ?>?</h1>
  <p>This uses <b><?= e(ca_n($price)) ?></b> of your <b><?= e(ca_n((int) $balance)) ?></b> coins today. You’ll have <b><?= e(ca_n($left)) ?></b> left.</p>
  <p class="small muted">Get the kids round first: the pack opens as soon as you tap.</p>
  <form method="post" action="<?= e(ca_url('/coach/shop')) ?>" class="stack">
    <?= ca_csrf_field() ?>
    <input type="hidden" name="tok" value="<?= e($tok) ?>">
    <input type="hidden" name="pack" value="<?= e($type) ?>">
    <input type="hidden" name="confirm" value="1">
    <button class="btn big wide">Yes, open it</button>
    <a class="btn ghost wide" href="<?= e(ca_url('/coach#packs')) ?>">No, go back</a>
  </form>
</section>
