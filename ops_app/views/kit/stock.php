<?php require APP_ROOT . '/views/kit/_tabs.php'; ?>
<details class="card add" <?= $products ? '' : 'open' ?>><summary>+ Add a product</summary>
  <form method="post" action="/kit/products" class="stack">
    <?= csrf_field() ?>
    <div class="row">
      <label>Name<input name="name" required maxlength="120" placeholder="e.g. Training top"></label>
      <label>Category<input name="category" maxlength="60" placeholder="e.g. Kit, Merch" list="cat-list"></label>
      <label>Price (£)<input name="price" inputmode="decimal" placeholder="e.g. 25"></label>
<label>Kids' price (£, Y sizes)<input name="youth_price" inputmode="decimal" placeholder="Same as price"></label>
    </div>
    <label>Sizes, separated by commas (leave blank for one size)<input name="sizes" placeholder="e.g. 3-4, 5-6, 7-8, 9-10, 11-12, S, M, L"></label>
    <button class="primary">Add product</button>
  </form>
</details>
<datalist id="cat-list"><?php foreach (array_unique(array_filter(array_column($products, 'category'))) as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>

<?php foreach ($products as $p): $rows = $stock[(int) $p['id']] ?? []; $total = array_sum(array_map(fn($r) => (int) $r['stock'], $rows)); ?>
<section class="card <?= $p['active'] ? '' : 'faded' ?>" id="p<?= (int) $p['id'] ?>">
  <form method="post" action="/kit/products/<?= (int) $p['id'] ?>" class="stack">
    <?= csrf_field() ?>
    <div class="card-head"><h2><?php if (!empty($p['shop_slug'])): ?><img class="kit-thumb" src="/kit/products/<?= (int) $p['id'] ?>/image" alt="" width="56" height="56" loading="lazy"><?php endif; ?><?= e($p['name']) ?><?= !empty($p['shop_slug']) ? ' <span class="badge good">Website shop</span>' : '' ?> <?= $p['category'] ? '<span class="muted small">' . e($p['category']) . '</span>' : '' ?></h2>
      <span class="muted"><?= $total ?> in stock<?= (int) $p['waiting'] ? ' · ' . (int) $p['waiting'] . ' on order' : '' ?></span></div>
    <?php if (!empty($p['is_bundle'])): ?><p class="small muted">Bundle on the website shop: its stock comes from the items in it. Untick On sale to take it off the shop.</p><?php endif; ?>
<div class="stock-grid">
      <?php foreach ($rows as $r): ?>
        <label><?= $r['size'] !== '' ? e($r['size']) : 'One size' ?><input name="qty[<?= $r['size'] !== '' ? e($r['size']) : '_one' ?>]" type="number" step="1" value="<?= (int) $r['stock'] ?>" class="<?= (int) $r['stock'] <= 0 ? 'low' : '' ?>"></label>
      <?php endforeach; ?>
    </div>
    <details><summary class="small">Edit details or add sizes</summary>
      <div class="row gap-top">
        <label>Name<input name="name" value="<?= e($p['name']) ?>" maxlength="120"></label>
        <label>Category<input name="category" value="<?= e($p['category']) ?>" maxlength="60" list="cat-list"></label>
        <label>Price (£)<input name="price" inputmode="decimal" value="<?= $p['price'] !== null ? e(number_format((float) $p['price'], 2, '.', '')) : '' ?>"></label>
<label>Kids' price (£, Y sizes)<input name="youth_price" inputmode="decimal" placeholder="Same as price" value="<?= isset($p['youth_price']) && $p['youth_price'] !== null ? e(number_format((float) $p['youth_price'], 2, '.', '')) : '' ?>"></label>
        <label>Add sizes<input name="new_sizes" placeholder="e.g. XL, 13-14"></label>
      </div>
    </details>
    <div class="row actions">
      <label class="inline"><input type="checkbox" name="active" value="1" <?= $p['active'] ? 'checked' : '' ?>> On sale<?= !empty($p['shop_slug']) ? ' (in Ops and on the website shop)' : '' ?></label>
      <button class="primary">Save</button>
    </div>
  </form>
</section>
<?php endforeach; ?>
