<?php /* Cards app: whose card is it? (14 Nov 2026). The card (or pack) stays hidden until it's claimed, for the reveal. */ $isPack = !empty($isPack); ?>
<section class="panel narrow center">
  <?php if ($isPack): ?>
    <img class="mystery mystery-pack" src="<?= e(ca_url('/assets/fx/pack.webp?v=4')) ?>" alt="">
    <h1>You’ve won a pack!</h1>
    <p>Three players are inside. Who’s opening it?</p>
  <?php else: ?>
    <img class="mystery" src="<?= e(ca_url('/assets/fx/card-back.webp?v=4')) ?>" alt="">
    <?php if (!empty($potwCard)): ?>
      <p class="reveal-kicker potw-kicker">Player of the Week!</p>
      <h1>Who got this card?</h1>
      <?php if (!empty($could) && count($could) > 1): ?>
        <p>Player of the Week cards are never Base. <?= e(implode(', ', array_slice($could, 0, -1)) . ' or ' . end($could)) ?>? You’ll find out when it’s added.</p>
      <?php elseif (!empty($could)): ?>
        <p>Player of the Week cards are never Base: this one’s the <?= e($could[0]) ?> edition.</p>
      <?php endif; ?>
    <?php else: ?>
      <h1>Who got this card?</h1>
      <?php if (!empty($could) && count($could) > 1): ?>
        <p><?= e(implode(', ', array_slice($could, 0, -1)) . ' or ' . end($could)) ?>? You’ll find out when it’s added.</p>
      <?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>
  <p class="muted small">Code <?= e($code) ?></p>
  <div class="stack">
    <?php foreach ($kids as $k): ?>
      <form method="post" action="<?= e(ca_url('/claim')) ?>">
        <?= ca_csrf_field() ?>
        <input type="hidden" name="code" value="<?= e($code) ?>">
        <input type="hidden" name="source" value="<?= e($source) ?>">
        <input type="hidden" name="child_id" value="<?= (int) $k['id'] ?>">
        <button class="btn big wide"><?= $isPack ? 'Open it for ' . e($k['first_name']) : 'Add to ' . e($k['first_name']) . '’s team' ?></button>
      </form>
    <?php endforeach; ?>
  </div>
  <p class="small muted">Once it’s <?= $isPack ? 'opened' : 'added' ?>, the code can’t be used again.</p>
</section>
