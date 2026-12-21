<?php
/* Cards app: "Are you sure?" before archiving a team for the next prestige level (18 Nov 2026). */
$kidId = (int) $kid['id'];
$next = (int) $st['level'] + 1;
?>
<section class="panel narrow center confirm prestige-confirm">
  <?php $plevel = $next; $pclass = 'lg'; require CA_APP . '/views/_prestige_badge.php'; ?>
  <h1>Prestige <?= e($kid['first_name']) ?>’s team?</h1>
  <p>This archives all <b><?= (int) $cards ?></b> cards in <?= e($kid['first_name']) ?>’s team (<?= (int) $rating['count'] ?> players<?= $rating['rating'] !== null ? ', team rating ' . (int) $rating['rating'] : '' ?>).</p>
  <p><?= e($kid['first_name']) ?> reaches <b>Prestige <?= $next ?></b>, gets the purple badge<?= (int) $st['coins'] > 0 ? ' and <b>' . e(ca_n((int) $st['coins'])) . ' bonus coins</b>' : '' ?>, and starts a new team for the new season.</p>
  <p class="confirm-warn">Archived cards are kept in Past teams but don’t count any more. This can’t be undone.</p>
  <form method="post" action="<?= e(ca_url('/kid/' . $kidId . '/prestige')) ?>" class="stack">
    <?= ca_csrf_field() ?>
    <input type="hidden" name="confirm" value="1">
    <button class="btn big wide prestige-btn">Yes, prestige my team</button>
    <a class="btn ghost wide" href="<?= e(ca_url('/kid/' . $kidId)) ?>">Not yet</a>
  </form>
</section>
