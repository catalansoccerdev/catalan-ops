<?php
/* The first-time tour and one-off tips (22 Nov 2026). Needs $tour from ca_tour() or ca_tips() in app.php.
   The steps are rendered here, hidden; assets/tour.js shows them one at a time, pointing at each step's target,
   and tells the app (POST /tips) once the tour is finished or skipped, or a tip is dismissed. Without JavaScript nothing shows. */
$tourSteps = $tour['steps'];
$tourLast = count($tourSteps) - 1;
?>
<div id="tour" hidden data-mode="<?= e($tour['mode']) ?>" data-tip="<?= e($tour['tip']) ?>" data-url="<?= e(ca_url('/tips')) ?>" data-csrf="<?= e(ca_csrf()) ?>">
  <?php foreach ($tourSteps as $i => $st): $splash = !empty($st['splash']); ?>
    <section class="tour-step<?= $splash ? ' splash' : '' ?>" data-target="<?= e($st['target'] ?? '') ?>" data-tip="<?= e($st['tip'] ?? '') ?>" aria-labelledby="tour-h-<?= $i ?>">
      <?php if ($tour['mode'] === 'tour' && !$splash): ?><button type="button" class="tour-skip" data-act="skip">Skip</button><?php endif; ?>
      <?php if ($splash): ?>
        <div class="hero-fan tour-fan" aria-hidden="true"><span class="fan fan-1"></span><span class="fan fan-2"></span><img class="fan fan-3" src="<?= e(ca_url('/assets/fx/card-back.webp?v=4')) ?>" alt=""></div>
      <?php elseif (($st['art'] ?? '') === 'pack'): ?>
        <img class="tour-art" src="<?= e(ca_url('/assets/fx/pack-rare.webp?v=3')) ?>" alt="" width="84" height="126">
      <?php elseif (($st['art'] ?? '') === 'badges'): ?>
        <div class="tour-badges" aria-hidden="true"><?php foreach ($st['ratings'] as $r): ?><span class="badge-mark"><?= (int) $r ?></span><?php endforeach; ?></div>
      <?php endif; ?>
      <?php if (!empty($st['kicker'])): ?><p class="nr-kicker"><?= e($st['kicker']) ?></p><?php endif; ?>
      <h2 id="tour-h-<?= $i ?>"><?= e($st['title']) ?></h2>
      <p><?= e($st['text']) ?></p>
      <div class="tour-actions">
        <?php if ($tour['mode'] === 'tips'): ?>
          <button type="button" class="btn" data-act="next">Got it</button>
        <?php elseif ($splash): ?>
          <button type="button" class="btn big wide" data-act="next">Show me</button>
          <button type="button" class="btn ghost wide" data-act="skip">Skip</button>
        <?php elseif ($i === $tourLast): ?>
          <?php if (!empty($st['final'])): ?><a class="btn" href="<?= e(ca_url('/add')) ?>" data-act="go">+ Add a card</a><?php endif; ?>
          <button type="button" class="btn<?= !empty($st['final']) ? ' ghost' : '' ?>" data-act="done">Done</button>
        <?php else: ?>
          <?php if ($i > 1): ?><button type="button" class="btn ghost" data-act="back">Back</button><?php endif; ?>
          <button type="button" class="btn" data-act="next">Next</button>
        <?php endif; ?>
      </div>
    </section>
  <?php endforeach; ?>
</div>
<script src="<?= e(ca_url('/assets/tour.js?v=1')) ?>"></script>
