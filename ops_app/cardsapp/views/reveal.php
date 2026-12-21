<?php
/* Cards app: the walkout reveal after claiming (14 Nov 2026).
   Higgsfield tunnel video behind, the crested card back rises and pulses, teasers build up (more for rarer cards),
   then a flash and the card flips. reveal.js starts it when the video plays; tapping skips to the end.
   Without JavaScript, or with reduced motion, the finished card simply shows. */
$rarity = (string) $d['rarity'];
$teasers = [];
if ($rarity !== 'common') {
    $teasers[] = ['pos', (string) $d['position']];
}
if (in_array($rarity, ['elite', 'legend', 'potw', 'ballon'], true)) {
    if ((string) $d['era'] !== 'current') {
        $teasers[] = ['era', CA_ERAS[$d['era']] ?? ''];
    }
    $teasers[] = ['ovr', (string) (int) $d['overall']];
}
// Each rarity has its own tunnel colour (Higgsfield, 14 Nov 2026); the original gold tunnel covers any that are missing.
// Ballon d'Or uses the legend tunnel until it has its own.
$walk = '/assets/fx/walkout.mp4';
foreach ([$rarity, $rarity === 'ballon' ? 'legend' : ''] as $r) {
    if ($r !== '' && is_file(dirname(CA_OPS) . '/public_html' . CA_BASE . '/assets/fx/walkout-' . $r . '.mp4')) {
        $walk = '/assets/fx/walkout-' . $r . '.mp4';
        break;
    }
}
// A printed card: "1 in 5" for the version this scan gave
$rolled = $rolled ?? null;
$oneIn = function (int $pct): string {
    return $pct > 0 && 100 % $pct === 0 ? '1 in ' . (100 / $pct) : $pct . '%';
};
?>
<noscript><link rel="stylesheet" href="<?= e(ca_url('/assets/noscript.css?v=1')) ?>"></noscript>
<section class="walkout armed walk-<?= e($rarity) ?> steps-<?= count($teasers) ?>">
  <video class="walk-video" src="<?= e(ca_url($walk)) ?>" poster="<?= e(ca_url('/assets/fx/bg-menu.webp')) ?>" muted playsinline autoplay preload="auto"></video>
  <div class="walk-stage">
    <div class="walk-rays" aria-hidden="true"></div>
    <div class="walk-burst" aria-hidden="true"></div>
    <div class="walk-card">
      <div class="flip-inner">
        <div class="flip-back"><img src="<?= e(ca_url('/assets/fx/card-back.webp?v=4')) ?>" alt=""></div>
        <div class="flip-front"><?php $cardSize = ''; require CA_APP . '/views/_card.php'; ?></div>
      </div>
    </div>
    <?php foreach ($teasers as $i => $t): ?>
      <div class="tease tease-<?= e($t[0]) ?> s<?= $i + 1 ?>" aria-hidden="true"><?= e($t[1]) ?></div>
    <?php endforeach; ?>
  </div>
  <div class="walk-flash" aria-hidden="true"></div>
  <div class="walk-after">
    <?php
    $kicker = ['new' => 'New player!', 'again' => 'Another one!', 'upgrade' => 'Upgrade!', 'version' => 'New version!'][$news] ?? 'New player!';
    $ver = $d['version'] !== null && $d['version'] !== '' ? (string) $d['version'] : (CA_RARITIES[$d['rarity']] ?? '');
    ?>
    <?php $potwCard = $rolled && !empty($rolled['potw']); ?>
    <?php if ($potw): ?><p class="reveal-kicker potw-kicker">Player of the Week bonus!</p><?php endif; ?>
    <?php if ($potwCard): ?><p class="reveal-kicker potw-kicker">Player of the Week!</p><?php endif; ?>
    <?php if ($rarity === 'ballon'): ?><p class="reveal-kicker ballon-kicker">Ballon d’Or edition!</p><?php endif; ?>
    <?php if ($rolled && !$potwCard && empty($rolled['first']) && $rolled['chance'] !== null): ?><p class="reveal-kicker lucky-kicker">Lucky scan!</p><?php endif; ?>
    <p class="reveal-kicker"><?= e(!empty($upgradedFrom) ? 'Upgraded!' : $kicker) ?></p>
    <h1><?= e($d['name']) ?> <?= !empty($upgradedFrom) || $news === 'upgrade' || $news === 'version' ? 'levels up in' : 'joins' ?> <?= e($kid['first_name']) ?>’s team</h1>
    <?php if (!empty($upgradedFrom)): ?>
      <p><?= (int) $swaps ?> swaps of <?= e($upgradedFrom['name']) ?> traded for the <?= e($ver) ?> edition.<?= $news === 'upgrade' ? ' The team rating uses it from now on.' : '' ?></p>
    <?php elseif ($news === 'upgrade'): ?>
      <p><?= e($kid['first_name']) ?> now has the <?= e($ver) ?> edition. The team rating uses it from now on.</p>
    <?php elseif ($news === 'version'): ?>
      <p>Another version of <?= e($d['name']) ?> for the collection.</p>
    <?php elseif ($copies > 1): ?>
      <p><?= e($kid['first_name']) ?> now has <?= (int) $copies ?> of this card.</p>
    <?php endif; ?>
    <?php if ($potwCard && $rolled['chance'] !== null): ?>
      <?php if (count($rolled['names']) < 2): ?>
        <p class="roll-line">Player of the Week cards are never Base: this one’s the <?= e($ver) ?> edition.</p>
      <?php elseif (!empty($rolled['first'])): ?>
        <p class="small roll-line">Player of the Week cards are always <?= e(implode(', ', array_slice($rolled['names'], 0, -1)) . ' or ' . end($rolled['names'])) ?>. This one gave the <?= e($ver) ?> card.</p>
      <?php else: ?>
        <p class="roll-line">Only <b><?= e($oneIn((int) $rolled['chance'])) ?></b> Player of the Week cards give the <?= e($ver) ?> edition.</p>
      <?php endif; ?>
    <?php elseif ($rolled && $rolled['chance'] !== null): ?>
      <?php if (!empty($rolled['first'])): ?>
        <p class="small roll-line">Every <?= e($d['name']) ?> card could be <?= e(implode(', ', array_slice($rolled['names'], 0, -1)) . ' or ' . end($rolled['names'])) ?>. This scan gave the <?= e($ver) ?> card.</p>
      <?php else: ?>
        <p class="roll-line">Only <b><?= e($oneIn((int) $rolled['chance'])) ?></b> <?= e($d['name']) ?> cards give the <?= e($ver) ?> edition.</p>
      <?php endif; ?>
    <?php elseif ($rarity === 'ballon'): ?>
      <p class="roll-line">Ballon d’Or cards only come from Legend packs. Hardly anyone has one!</p>
    <?php endif; ?>
    <div class="rating-line">
      <?php if ($rating['rating'] !== null): ?>
        Team rating <b><?= (int) $rating['rating'] ?></b>
      <?php else: ?>
        <b><?= (int) $rating['need'] ?></b> more card<?= $rating['need'] === 1 ? '' : 's' ?> to unlock the team rating
      <?php endif; ?>
    </div>
    <?php require CA_APP . '/views/_new_rewards.php'; ?>
    <div class="stack">
      <a class="btn big wide" href="<?= e(ca_url('/kid/' . (int) $kid['child_id'])) ?>">See <?= e($kid['first_name']) ?>’s team</a>
      <a class="btn ghost wide" href="<?= e(ca_url('/add')) ?>">Add another card</a>
    </div>
  </div>
  <button class="walk-skip" type="button">Tap to skip</button>
</section>
<script src="<?= e(ca_url('/assets/reveal.js?v=3')) ?>"></script>
