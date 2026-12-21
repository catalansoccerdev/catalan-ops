<?php
/* Cards app: the penalty shootout (Matt, 7 Dec 2026). Five kicks; the child taps a corner of the goal and the keeper dives.
   games.php decides each kick on the server after the corner is picked. assets/pens.js plays the kick (ball, dive, GOAL! or
   SAVED!) without leaving the page; without JavaScript each corner is a button that posts the kick and the page comes back. */
$kidId = (int) $kid['id'];
$kicks = $pens ? $pens['kicks'] : [];
$taken = count($kicks);
$goals = $pens ? (int) $pens['goals'] : 0;
$done = $taken >= DTG_KICKS;
$coinEach = (int) $s['pens']['coins'];
$last = $kicks ? $kicks[$taken - 1] : null;
$moods = ['The keeper’s still warming up…', 'The keeper’s waking up.', 'The keeper’s getting the hang of it.', 'The keeper’s on fire!', 'Last kick. The keeper’s almost unbeatable!'];
$verdict = function (int $g): string {
    switch ($g) {
        case 5: return 'Perfect! Hardly anyone scores all five!';
        case 4: return 'Brilliant shooting!';
        case 3: return 'Great shooting!';
        case 2: return 'Not bad at all.';
        case 1: return 'The keeper had a great day!';
        default: return 'The keeper saved them all this time!';
    }
};
?>
<section class="pg" id="pens" data-url="<?= e(ca_url('/kid/' . $kidId . '/pens')) ?>" data-kick="<?= $taken + 1 ?>" data-done="<?= $done ? 1 : 0 ?>"
  data-coin="<?= $coinEach ?>" data-takers="<?= e(implode('|', $takers)) ?>" data-moods="<?= e(implode('|', $moods)) ?>">
  <div class="pg-head">
    <h1>Penalty shootout</h1>
    <div class="pg-tally">
      <ol class="pg-dots" aria-label="Kicks">
        <?php for ($i = 0; $i < DTG_KICKS; $i++): $k = $kicks[$i] ?? null; ?>
          <li class="<?= $k ? ($k['g'] ? 'goal' : 'saved') : '' ?>"><span class="sr-only">Kick <?= $i + 1 ?>: <?= $k ? ($k['g'] ? 'goal' : 'saved') : 'to take' ?></span></li>
        <?php endfor; ?>
      </ol>
      <p class="pg-goals"><b data-goals><?= $goals ?></b> <span>goal<?= $goals === 1 ? '' : 's' ?></span><?php if ($coinEach > 0): ?> · <i class="coin" aria-hidden="true"></i><b data-coins><?= e(ca_n($goals * $coinEach)) ?></b><?php endif; ?></p>
    </div>
  </div>

  <div class="pg-scene<?= $last ? ' at-rest' : '' ?>">
    <div class="pg-crowd" aria-hidden="true"></div>
    <div class="pg-goal">
      <div class="pg-net" aria-hidden="true"></div>
      <div class="pg-keeper k-idle" aria-hidden="true">
        <svg viewBox="0 0 100 120">
          <path class="kp-leg" d="M40 82l-4 30M60 82l4 30"/>
          <path class="kp-boot" d="M31 113h9M60 113h9"/>
          <path class="kp-arm" d="M35 46 15 20M65 46l20-26"/>
          <circle class="kp-glove" cx="14" cy="18" r="7"/><circle class="kp-glove" cx="86" cy="18" r="7"/>
          <rect class="kp-shirt" x="31" y="38" width="38" height="40" rx="9"/>
          <path class="kp-trim" d="M31 52h38M31 58h38"/>
          <rect class="kp-shorts" x="33" y="74" width="34" height="12" rx="3"/>
          <circle class="kp-head" cx="50" cy="26" r="11"/>
          <path class="kp-hair" d="M39 24c0-8 5-11 11-11s11 3 11 11c-3-3-7-4-11-4s-8 1-11 4z"/>
        </svg>
      </div>
      <form class="pg-zones" method="post" action="<?= e(ca_url('/kid/' . $kidId . '/pens')) ?>">
        <?= ca_csrf_field() ?>
        <input type="hidden" name="kick" value="<?= $taken + 1 ?>">
        <?php foreach (DTG_ZONES as $zi => $zname): ?>
          <button class="pg-zone z<?= $zi ?>" name="zone" value="<?= $zi ?>"<?= $done ? ' disabled' : '' ?>><span class="sr-only">Shoot <?= e(strtolower($zname)) ?></span><i aria-hidden="true"></i></button>
        <?php endforeach; ?>
      </form>
    </div>
    <div class="pg-spot" aria-hidden="true"></div>
    <div class="pg-ball-shadow" aria-hidden="true"></div>
    <div class="pg-ball b-spot" aria-hidden="true">
      <img src="<?= e(ca_url('/assets/fx/pen-ball.webp?v=1')) ?>" alt="" width="96" height="96" draggable="false">
    </div>
    <p class="pg-flash" aria-hidden="true"></p>
  </div>

  <p class="pg-msg" aria-live="polite">
    <?php if ($done): ?>That’s today’s shootout done.
    <?php elseif ($last): ?><?= $last['g'] ? 'GOAL! ' : 'Saved! ' ?>Kick <?= $taken + 1 ?> of <?= DTG_KICKS ?>: tap where you want to shoot.
    <?php else: ?>Kick 1 of <?= DTG_KICKS ?>: tap where you want to shoot.<?php endif; ?>
  </p>
  <?php if (!$done): ?>
    <p class="pg-sub small muted"><span class="pg-taker"><?= isset($takers[$taken]) ? e($takers[$taken]) . ' steps up. ' : '' ?></span><span class="pg-mood"><?= e($moods[$taken] ?? '') ?></span></p>
  <?php endif; ?>

  <section class="pg-done panel center"<?= $done ? '' : ' hidden' ?>>
    <p class="nr-kicker">Full time</p>
    <h2>You scored <b data-goals><?= $goals ?></b> out of <?= DTG_KICKS ?>!</h2>
    <p class="pg-verdict" data-verdicts="<?= e(implode('|', array_map($verdict, range(0, DTG_KICKS)))) ?>"><?= e($verdict($goals)) ?></p>
    <?php if ($coinEach > 0): ?><p class="coins-won"><i class="coin" aria-hidden="true"></i> +<b data-coins><?= e(ca_n($goals * $coinEach)) ?></b> coins</p><?php endif; ?>
    <?php if (!empty($tester)): ?>
      <form class="test-again" method="post" action="<?= e(ca_url('/kid/' . $kidId . '/again')) ?>">
        <?= ca_csrf_field() ?><input type="hidden" name="game" value="pens">
        <button class="btn">Play again</button>
        <span class="small muted">Test account: play as often as you like.</span>
      </form>
      <a class="btn ghost" href="<?= e(ca_url('/kid/' . $kidId . '/challenges')) ?>">Back to challenges</a>
    <?php else: ?>
      <p class="small muted">Come back tomorrow for another shootout.</p>
      <a class="btn" href="<?= e(ca_url('/kid/' . $kidId . '/challenges')) ?>">Back to challenges</a>
    <?php endif; ?>
  </section>
</section>
<script src="<?= e(ca_url('/assets/pens.js?v=1')) ?>" defer></script>
