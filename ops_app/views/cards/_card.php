<?php
/* One card face (14 Nov 2026). Needs $d (a dt_designs row, or the form's values). Optional $cardSize: '' (full) or 'sm'. */
$dtcSize = $cardSize ?? '';
$dtcImg = dtc_image_url($d);
$dtcWords = preg_split('/\s+/', trim((string) ($d['name'] ?? ''))) ?: [];
$dtcInitials = implode('', array_map(fn ($w) => mb_strtoupper(mb_substr((string) $w, 0, 1)), array_slice($dtcWords, 0, 2)));
$dtcEra = (string) ($d['era'] ?? 'current');
?>
<div class="dtc dtc-r-<?= e($d['rarity'] ?? 'common') ?><?= $dtcSize !== '' ? ' dtc-' . e($dtcSize) : '' ?>">
  <div class="dtc-top">
    <b class="dtc-ovr"><?= (int) ($d['overall'] ?? 0) > 0 ? (int) $d['overall'] : '–' ?></b>
    <span class="dtc-pos"><?= e($d['position'] ?? '') ?></span>
    <?php if ($dtcEra !== 'current'): ?><span class="dtc-era"><?= e(DTC_ERAS[$dtcEra] ?? $dtcEra) ?></span><?php endif; ?>
  </div>
  <div class="dtc-img"><?php if ($dtcImg): ?><img src="<?= e($dtcImg) ?>" alt=""><?php else: ?><span><?= e($dtcInitials !== '' ? $dtcInitials : '?') ?></span><?php endif; ?></div>
  <div class="dtc-name"><?= e(($d['name'] ?? '') !== '' ? $d['name'] : 'New card') ?></div>
  <?php if (!empty($d['version'])): ?><div class="dtc-ver"><?= e($d['version']) ?></div><?php endif; ?>
  <?php if ($dtcSize !== 'sm' && !empty($d['tagline'])): ?><div class="dtc-tag"><?= e($d['tagline']) ?></div><?php endif; ?>
  <div class="dtc-stats">
    <?php foreach (dtc_stat_labels($d) as $dtcK => $dtcL): $dtcV = (int) ($d[$dtcK] ?? 0); ?>
      <span><b><?= $dtcV > 0 ? $dtcV : '–' ?></b><?= e($dtcL) ?></span>
    <?php endforeach; ?>
  </div>
  <div class="dtc-foot"><?= e($d['series'] ?? '') ?> · #<?= (int) ($d['card_no'] ?? 0) ?></div>
</div>
