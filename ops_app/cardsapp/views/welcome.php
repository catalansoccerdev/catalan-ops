<?php /* Cards app: signed-out home (14 Nov 2026). */ ?>
<section class="hero">
  <div class="hero-fan" aria-hidden="true"><span class="fan fan-1"></span><span class="fan fan-2"></span><img class="fan fan-3" src="<?= e(ca_url('/assets/fx/card-back.webp?v=4')) ?>" alt=""></div>
  <h1>Build your Dream Team</h1>
  <p>Every card you get at your Catalan class unlocks a player. Collect them, pick your formation, build your starting eleven and watch your team rating grow.</p>
  <a class="btn big" href="<?= e(ca_url('/login')) ?>">Log in to start collecting</a>
  <p class="small muted">Grown-ups: log in with the email you use with Catalan Soccer. No password needed.</p>
</section>
<section class="howto">
  <h2>How it works</h2>
  <ol>
    <li><b>Get a card</b> at the end of your Catalan class.</li>
    <li><?= ca_qr_printed() ? '<b>Scan the code</b> on the back with your phone camera, or type it in.' : '<b>Type in the code</b> from the white box on the back of the card.' ?></li>
    <li><b>Watch it join your team</b> and see your team rating go up.</li>
  </ol>
</section>
