<?php /* Cards app: one collected card, big (14 Nov 2026; upgrades 18 Nov: 3 swaps for the player's next version up). */ ?>
<section class="reveal">
  <?php $cardSize = ''; $copies = (int) $d['copies']; require CA_APP . '/views/_card.php'; ?>
  <p class="muted small">In <?= e($kid['first_name']) ?>’s team since <?= e(date('j F Y', strtotime((string) $d['first_at']))) ?><?= (int) $d['copies'] > 1 ? ' · ' . (int) $d['copies'] . ' copies' : '' ?></p>
  <p><span class="pill dtc-r-<?= e($d['rarity']) ?>"><?= e(CA_RARITIES[$d['rarity']] ?? $d['rarity']) ?></span> <span class="muted small"><?= e($d['series'] ?? '') ?> #<?= (int) ($d['card_no'] ?? 0) ?></span></p>
  <?php if (!empty($next)): $swaps = (int) $d['copies'] - 1; $toName = !empty($next['version']) ? (string) $next['version'] : (CA_RARITIES[$next['rarity']] ?? '') . ' version'; ?>
    <div class="upgrade-box<?= $swaps >= $swapsNeeded ? ' ready' : '' ?>">
      <?php if ($swaps >= $swapsNeeded): ?>
        <p class="nr-kicker">Upgrade ready!</p>
        <p>Trade <?= (int) $swapsNeeded ?> swaps of <?= e($d['name']) ?> for the <span class="pill dtc-r-<?= e($next['rarity']) ?>"><?= e(CA_RARITIES[$next['rarity']] ?? $next['rarity']) ?></span> <b><?= e($toName) ?></b>. <?= e($kid['first_name']) ?> keeps this one.</p>
        <a class="btn big wide" href="<?= e(ca_url('/kid/' . (int) $kid['id'] . '/upgrade/' . (int) $d['id'])) ?>">Upgrade <?= e($d['name']) ?></a>
      <?php else: ?>
        <p class="small">Collect <?= (int) $swapsNeeded ?> swaps of this card (spares on top of this one) to upgrade to the <span class="pill dtc-r-<?= e($next['rarity']) ?>"><?= e(CA_RARITIES[$next['rarity']] ?? $next['rarity']) ?></span> <b><?= e($toName) ?></b>.
          <?= e($kid['first_name']) ?> has <b><?= $swaps ?></b> so far.</p>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <?php if (!empty($versions)): ?>
    <div class="versions">
      <h2 class="sec">Every version of <?= e($d['name']) ?></h2>
      <ul>
        <?php foreach ($versions as $v): ?>
          <li class="<?= $v['have'] ? 'have' : '' ?><?= (int) $v['id'] === (int) $d['id'] ? ' this' : '' ?>">
            <span class="pill dtc-r-<?= e($v['rarity']) ?>"><?= e(CA_RARITIES[$v['rarity']] ?? $v['rarity']) ?></span>
            <b><?= $v['version'] !== null && $v['version'] !== '' ? e($v['version']) : 'Base card' ?></b>
            <span class="v-ovr"><?= (int) $v['overall'] ?></span>
            <span class="v-have"><?= $v['have'] ? 'Got it' : 'Not yet' ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
      <p class="small muted">The team rating uses <?= e($kid['first_name']) ?>’s best version of each player.</p>
    </div>
  <?php endif; ?>
  <a class="btn wide" href="<?= e(ca_url('/kid/' . (int) $kid['id'])) ?>">Back to <?= e($kid['first_name']) ?>’s team</a>
</section>
