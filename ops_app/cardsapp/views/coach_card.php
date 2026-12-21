<?php /* Cards app: one of a coach's cards, big (4 Dec 2026). */ ?>
<section class="reveal">
  <?php $cardSize = ''; $copies = (int) $d['copies']; require CA_APP . '/views/_card.php'; ?>
  <p class="muted small">In your team since <?= e(date('j F Y', strtotime((string) $d['first_at']))) ?><?= (int) $d['copies'] > 1 ? ' · ' . (int) $d['copies'] . ' copies' : '' ?></p>
  <p><span class="pill dtc-r-<?= e($d['rarity']) ?>"><?= e(CA_RARITIES[$d['rarity']] ?? $d['rarity']) ?></span> <span class="muted small"><?= e($d['series'] ?? '') ?> #<?= (int) ($d['card_no'] ?? 0) ?></span></p>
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
      <p class="small muted">Your team rating uses your best version of each player.</p>
    </div>
  <?php endif; ?>
  <a class="btn wide" href="<?= e(ca_url('/coach#xi')) ?>">Back to my team</a>
</section>
