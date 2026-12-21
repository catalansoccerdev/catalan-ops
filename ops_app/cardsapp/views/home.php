<?php /* Cards app: signed-in home, one tile per child (14 Nov 2026). */ ?>
<section class="intro">
  <h1>Your Dream Teams</h1>
  <a class="btn big" href="<?= e(ca_url('/add')) ?>">+ Add a card</a>
  <p class="small muted"><?= ca_qr_printed() ? 'Got a new card at class? Scan the code on the back with your phone camera, or tap Add a card and type it in.' : 'Got a new card at class? Tap Add a card and type in the code from the back.' ?></p>
</section>

<?php if (!empty($a2hs)): ?>
<section class="panel a2hs" id="a2hs" hidden data-url="<?= e(ca_url('/tips')) ?>" data-csrf="<?= e(ca_csrf()) ?>" aria-labelledby="a2hs-h">
  <img src="<?= e(ca_url('/assets/icon-180.png')) ?>" alt="" width="52" height="52">
  <div>
    <h2 id="a2hs-h">Keep it on your home screen</h2>
    <p class="a2hs-ios" hidden>In Safari, tap the Share button (the square with an arrow), then <b>Add to Home Screen</b>. If you can’t see it, open this page in Safari first.</p>
    <p class="a2hs-other" hidden>Open your browser’s menu (⋮), then tap <b>Add to Home screen</b> or <b>Install app</b>.</p>
    <p class="a2hs-ready" hidden>Put the Dream Team on your phone so it opens like an app, ready for the next card.</p>
    <div class="a2hs-actions">
      <button type="button" class="btn a2hs-install" hidden>Add to home screen</button>
      <button type="button" class="btn ghost a2hs-close">Not now</button>
    </div>
  </div>
</section>
<script src="<?= e(ca_url('/assets/a2hs.js?v=1')) ?>" defer></script>
<?php endif; ?>

<?php if (!$kids): ?>
  <section class="panel"><p>We can’t find any players on your account yet. Please ask us at class or email <a href="mailto:inbox@catalansoccer.com">inbox@catalansoccer.com</a>.</p></section>
<?php endif; ?>

<div class="kids">
  <?php foreach ($kids as $k): $r = $k['rating']; ?>
    <a class="kid-tile" href="<?= e(ca_url('/kid/' . (int) $k['id'])) ?>">
      <span class="kid-badge<?= $r['rating'] !== null ? '' : ' locked' ?>">
        <?php if ($r['rating'] !== null): ?><b><?= (int) $r['rating'] ?></b><small>Team rating</small>
        <?php else: ?><b><?= (int) $r['count'] ?>/<?= (int) $r['min'] ?></b><small>cards to unlock</small><?php endif; ?>
      </span>
      <span class="kid-text">
        <strong><?= e($k['first_name']) ?>’s Dream Team</strong>
        <span><?= (int) $r['cards'] ?> of <?= (int) $total ?> cards collected</span>
        <span class="kid-coins"><i class="coin" aria-hidden="true"></i><?= e(ca_n((int) $k['coins'])) ?> coins</span>
        <?php if ($k['potw'] > 0): ?><span class="kid-potw">Player of the Week card to open!</span><?php endif; ?>
        <?php if (!empty($k['todo'])): ?><span class="kid-todo"><?= (int) $k['todo'] ?> challenge<?= (int) $k['todo'] === 1 ? '' : 's' ?> to play today</span><?php endif; ?>
      </span>
      <?php if ((int) $k['prestige'] > 0): $plevel = (int) $k['prestige']; $pclass = 'sm'; require CA_APP . '/views/_prestige_badge.php'; endif; ?>
      <span class="chev" aria-hidden="true">›</span>
    </a>
  <?php endforeach; ?>
</div>
