<?php /** Shop tab (18 Dec 2026): Mega Cards and kit through the existing checkouts, then the family's orders. */ ?>
<h1 class="pa-vh">Shop</h1>
<?php if ($mega && $mega['open']): ?>
  <a class="pa-card pa-mega" href="/megacards/#designs">
    <span class="pa-mega-copy">
      <span class="pa-mega-kicker">Mega Cards</span>
      <b class="pa-mega-title">Their football heroes, mega-sized</b>
      <span class="pa-mega-sub"><?= e($mega['price']) ?> each · <?= (int) $mega['count'] ?> designs · handed out at <?= $kidName !== '' ? e($kidName) . '’s' : 'your child’s' ?> class</span>
      <span class="pa-btn pa-btn-sun">Choose a card<?= pa_icon('arrow') ?></span>
    </span>
    <?php if ($mega['cards']): ?>
      <span class="pa-mega-cards" aria-hidden="true">
        <?php foreach ($mega['cards'] as $i => $c): ?><img class="pa-mega-c<?= $i + 1 ?>" src="<?= e($c['src']) ?>" alt="" width="120" height="168" loading="lazy"><?php endforeach; ?>
      </span>
    <?php endif; ?>
  </a>
<?php elseif ($mega): ?>
  <p class="pa-card pa-muted"><?= pa_icon('cards') ?> Mega Cards orders are closed at the moment. We’ll let you know when they open again.</p>
<?php endif; ?>

<section class="pa-card" aria-labelledby="pa-kit-h">
  <h2 id="pa-kit-h" class="pa-h2">Catalan kit</h2>
  <p class="pa-sub pa-kit-lead">Collected at <?= $kidName !== '' ? e($kidName) . '’s' : 'your child’s' ?> Catalan class. No postage.</p>
  <?php if ($kit): ?>
    <ul class="pa-kitgrid">
      <?php foreach ($kit as $p): ?>
        <li><a class="pa-kititem" href="<?= e($p['url']) ?>">
          <span class="pa-kitimg"><?php if ($p['img'] !== ''): ?><img src="<?= e($p['img']) ?>" alt="" width="300" height="300" loading="lazy"><?php endif; ?></span>
          <b><?= e($p['name']) ?></b>
          <span class="pa-sub"><?= $p['sold_out'] ? 'Sold out' : e($p['price']) ?></span>
        </a></li>
      <?php endforeach; ?>
    </ul>
  <?php else: ?>
    <p class="pa-muted">The kit shop is being updated. Please try again soon.</p>
  <?php endif; ?>
  <a class="pa-btn pa-btn-line" href="/shop/">See the whole kit shop<?= pa_icon('arrow') ?></a>
</section>

<section class="pa-card" aria-labelledby="pa-ord-h">
  <h2 id="pa-ord-h" class="pa-h2">Your orders</h2>
  <?php if ($orders): ?>
    <ul class="pa-rows pa-orders">
      <?php foreach ($orders as $o): ?>
        <li class="pa-row">
          <?= pa_icon($o['kind'] === 'mega' ? 'cards' : 'bag') ?>
          <span class="pa-row-main"><b><?= e($o['what']) ?></b><span class="pa-sub"><?= e(trim(($o['who'] !== '' ? 'For ' . $o['who'] : '') . ($o['note'] !== '' ? ($o['who'] !== '' ? ' · ' : '') . $o['note'] : ''))) ?></span></span>
          <span class="pa-chip pa-ord-<?= e($o['state']) ?>"><?= e($o['status']) ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
    <p class="pa-note pa-muted pa-small"><?= pa_icon('clock') ?>Orders are handed out at class once they’re ready.</p>
  <?php else: ?>
    <p class="pa-muted pa-small">Nothing yet. Kit and Mega Cards you order show here until they’re collected.</p>
  <?php endif; ?>
</section>
