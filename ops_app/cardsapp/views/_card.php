<?php
/* One card face (FUT-style shield, 14 Nov 2026; version title 18 Nov; goalkeeper stat labels 24 Nov). Needs $d (a dt_designs row). Optional $cardSize: '' (big) or 'sm'; $copies for a ×2 badge.
   The finish behind each rarity is a Higgsfield texture in assets/fx (set in cards.css).
   Quiz (7 Dec 2026): $hideStats shows ? for the Overall and every stat; $hlStat ('overall' or a stat) lights that one up. */
$caSize = $cardSize ?? '';
$caImg = ca_image_url($d);
$caEra = (string) ($d['era'] ?? 'current');
$caCopies = (int) ($copies ?? 0);
$caStats = array_keys(CA_STATS);
$caLabels = ca_stat_labels($d);
$caHide = !empty($hideStats);
$caHl = (string) ($hlStat ?? '');
?>
<div class="dtc dtc-r-<?= e($d['rarity'] ?? 'common') ?><?= $caSize !== '' ? ' dtc-' . e($caSize) : '' ?>">
  <div class="dtc-face"><div class="dtc-inner">
    <?php if ($caCopies > 1): ?><span class="dtc-copies">×<?= $caCopies ?></span><?php endif; ?>
    <div class="dtc-top">
      <div class="dtc-meta">
        <b class="dtc-ovr<?= $caHl === 'overall' ? ' hl' : '' ?>"><?= $caHide ? '?' : (int) ($d['overall'] ?? 0) ?></b>
        <span class="dtc-pos"><?= e($d['position'] ?? '') ?></span>
        <span class="dtc-flag" aria-hidden="true"></span>
        <img class="dtc-club" src="<?= e(ca_url('/assets/icon-180.png')) ?>" alt="">
      </div>
      <div class="dtc-img">
        <?php if ($caImg): ?><img src="<?= e($caImg) ?>" alt="">
        <?php else: ?><svg viewBox="0 0 100 100" aria-hidden="true"><circle cx="50" cy="35" r="18"/><path d="M12 100c2-25 18-38 38-38s36 13 38 38z"/></svg><?php endif; ?>
      </div>
    </div>
    <div class="dtc-name"><?= e($caSize === 'xi' ? ca_short_name((string) ($d['name'] ?? '')) : (string) ($d['name'] ?? '')) ?></div>
    <?php if (!empty($d['version'])): ?><div class="dtc-ver"><?= e($d['version']) ?></div><?php endif; ?>
    <?php if ($caEra !== 'current'): ?><div class="dtc-era"><?= e(CA_ERAS[$caEra] ?? $caEra) ?></div><?php endif; ?>
    <div class="dtc-stats">
      <?php foreach ([0, 3, 1, 4, 2, 5] as $caI): $caK = $caStats[$caI]; ?>
        <span<?= $caHl === $caK ? ' class="hl"' : '' ?>><b><?= $caHide ? '?' : (int) ($d[$caK] ?? 0) ?></b><?= e($caLabels[$caK]) ?></span>
      <?php endforeach; ?>
    </div>
  </div></div>
</div>
