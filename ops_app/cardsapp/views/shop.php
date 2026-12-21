<?php
/* Cards app: one child's coins and the coin shop (14 Nov 2026). Packs are bought with coins earned at classes and camps. */
$kidId = (int) $kid['id'];
$balance = (int) $account['balance'];
$names = CA_RARITIES;
$history = array_slice($account['entries'], 0, 12);
?>
<section class="team-head">
  <div class="coin-badge<?= abs($balance) >= 10000 ? ' long' : '' ?>"><b><?= e(ca_n($balance)) ?></b><span>coins</span></div>
  <div>
    <h1><?= e($kid['first_name']) ?>’s coins</h1>
    <p class="small muted">Earned by coming to classes and camps. Coins can’t be bought.</p>
    <a class="small" href="<?= e(ca_url('/kid/' . $kidId)) ?>">‹ Back to <?= e($kid['first_name']) ?>’s team</a>
  </div>
</section>

<section>
  <h2 class="sec">Packs</h2>
  <?php if (!$settings['open']): ?>
    <div class="panel"><p>The shop is closed just now. Keep collecting coins!</p></div>
  <?php endif; ?>
  <div class="shop">
    <?php foreach ($packs as $p):
        $counts = array_count_values($p['fixed']);
        $parts = [];
        foreach ($counts as $r => $n) {
            $parts[] = $n . ' ' . $names[$r];
        }
        $chances = [];
        foreach ($p['shown'] as $r => $pct) {
            $chances[] = $names[$r] . ' ' . (int) $pct . '%';
        }
        $short = (int) $p['price'] - $balance;
    ?>
      <div class="shop-pack shop-<?= e($p['type']) ?>">
        <img class="shop-art" src="<?= e(ca_url('/assets/fx/pack-' . $p['type'] . '.webp?v=3')) ?>" alt="" width="64" height="96">
        <div class="shop-info">
          <strong><?= e($p['name']) ?></strong>
          <span><?= e(implode(' and ', $parts)) ?>, plus 1 lucky card</span>
          <span class="small muted">Lucky card: <?= e(implode(', ', $chances)) ?></span>
        </div>
        <div class="shop-buy">
          <?php if (!$p['ready']): ?>
            <span class="shop-note">Coming soon</span>
          <?php elseif (!$settings['open']): ?>
            <span class="shop-note"><?= e(ca_n((int) $p['price'])) ?> coins</span>
          <?php elseif ($short > 0): ?>
            <span class="shop-price"><?= e(ca_n((int) $p['price'])) ?></span>
            <span class="shop-note"><?= e(ca_n($short)) ?> more to go</span>
          <?php else: ?>
            <a class="btn" href="<?= e(ca_url('/kid/' . $kidId . '/shop/' . $p['type'])) ?>">Open for <?= e(ca_n((int) $p['price'])) ?></a>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="panel earn">
  <h2>How to earn coins</h2>
  <?php if (empty($settings['on'])): ?>
  <p class="small">Coins for coming to class and camp, and for Player of the Week, are coming soon. Every player starts with <?= e(ca_n((int) $settings['starter'])) ?> coins to spend now.</p>
  <?php else: ?>
  <ul>
    <?php if ($settings['class'] > 0): ?><li><b><?= e(ca_n($settings['class'])) ?></b> for every class</li><?php endif; ?>
    <?php if ($settings['potw'] > 0): ?><li><b><?= e(ca_n($settings['potw'])) ?></b> for Player of the Week</li><?php endif; ?>
    <?php if ($settings['camp_day'] > 0): ?><li><b><?= e(ca_n($settings['camp_day'])) ?></b> for each day at camp</li><?php endif; ?>
    <?php if ($settings['camp_week'] > 0): ?><li><b><?= e(ca_n($settings['camp_week'])) ?></b> for a full week at camp</li><?php endif; ?>
  </ul>
  <?php endif; ?>
</section>

<section>
  <h2 class="sec">Coin history</h2>
  <?php if (!$history): ?>
    <p class="muted">No coins yet.<?= !empty($settings['on']) ? ' Come to class to earn your first ' . e(ca_n($settings['class'])) . '!' : '' ?></p>
  <?php else: ?>
    <ul class="coin-log">
      <?php foreach ($history as $h): ?>
        <li>
          <span><?= e(dtcoin_entry_label($h)) ?><?php if ($h['date'] !== ''): ?><small><?= e(date('D j M', strtotime($h['date']))) ?></small><?php endif; ?></span>
          <b class="<?= (int) $h['coins'] < 0 ? 'minus' : 'plus' ?>"><?= (int) $h['coins'] > 0 ? '+' : '−' ?><?= e(ca_n(abs((int) $h['coins']))) ?></b>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
