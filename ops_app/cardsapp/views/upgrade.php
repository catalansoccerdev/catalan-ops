<?php
/* Cards app: "Are you sure?" before trading swaps for a player's next version up (18 Nov 2026). */
$kidId = (int) $kid['id'];
$toName = !empty($next['version']) ? (string) $next['version'] : (CA_RARITIES[$next['rarity']] ?? '') . ' version';
?>
<section class="panel narrow center confirm upgrade-confirm">
  <div class="trade">
    <div class="trade-card"><?php $cardSize = 'sm'; $copies = (int) $d['copies']; require CA_APP . '/views/_card.php'; ?></div>
    <span class="trade-arrow" aria-hidden="true">›</span>
    <div class="trade-card"><img src="<?= e(ca_url('/assets/fx/card-back.webp?v=4')) ?>" alt="" width="120" height="161"></div>
  </div>
  <h1>Upgrade <?= e($d['name']) ?>?</h1>
  <p>Trade <b><?= (int) $need ?></b> swaps of <?= e($d['name']) ?> for the <span class="pill dtc-r-<?= e($next['rarity']) ?>"><?= e(CA_RARITIES[$next['rarity']] ?? $next['rarity']) ?></span> <b><?= e($toName) ?></b>.
    <?= e($kid['first_name']) ?> keeps one <?= e($d['name']) ?><?= (int) $d['copies'] - 1 > $need ? ' and ' . ((int) $d['copies'] - 1 - $need) . ' other swap' . ((int) $d['copies'] - 1 - $need === 1 ? '' : 's') : '' ?>.</p>
  <p class="confirm-warn">Once you upgrade, the <?= (int) $need ?> swaps are gone.</p>
  <form method="post" action="<?= e(ca_url('/kid/' . $kidId . '/upgrade/' . (int) $d['id'])) ?>" class="stack">
    <?= ca_csrf_field() ?>
    <input type="hidden" name="confirm" value="1">
    <button class="btn big wide">Yes, upgrade</button>
    <a class="btn ghost wide" href="<?= e(ca_url('/kid/' . $kidId . '/card/' . (int) $d['id'])) ?>">No, go back</a>
  </form>
</section>
