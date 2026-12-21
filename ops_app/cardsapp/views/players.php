<?php /* Cards app: the Players tab (7 Dec 2026). Every card to collect, player by player (_collection.php, moved here from the
   team page), with the Ballon d'Or row. */
$kidId = (int) $kid['id'];
?>
<section class="tab-head">
  <h1><?= e($kid['first_name']) ?>’s players</h1>
  <p><b><?= (int) $rating['cards'] ?></b> of <?= (int) $collectable ?> cards collected<?= (int) $rating['count'] > 0 ? ' · <b>' . (int) $rating['count'] . '</b> different player' . ((int) $rating['count'] === 1 ? '' : 's') : '' ?></p>
  <?php if ((int) $rating['cards'] === 0): ?>
    <p class="small muted">Every ? is a card still to get. Add the code from a Catalan card, or open a pack, to find your first player.</p>
  <?php endif; ?>
</section>

<?php $cardUrl = function (int $did) use ($kidId): string { return ca_url('/kid/' . $kidId . '/card/' . $did); }; require CA_APP . '/views/_collection.php'; ?>

<?php if (!empty($ballon)): $have = 0; foreach ($ballon as $d) { if (isset($owned[(int) $d['id']])) { $have++; } } ?>
<section class="ballon-row">
  <h2 class="sec">Ballon d’Or <span class="muted"><?= $have ?>/<?= count($ballon) ?></span></h2>
  <?php $bp = (int) ($ballonPct ?? 0); ?>
  <p class="small muted">The rarest cards of all. They only come from Legend packs in the shop<?= $bp > 0 ? ', ' . ($bp < 100 && 100 % $bp === 0 ? 'about 1 in every ' . (100 / $bp) : $bp . '% of packs') : '' ?>.</p>
  <div class="cardgrid">
    <?php foreach ($ballon as $d): $o = $owned[(int) $d['id']] ?? null; ?>
      <?php if ($o): $d = $o; $copies = (int) $o['copies']; $cardSize = 'sm'; ?>
        <a class="cardlink" href="<?= e(ca_url('/kid/' . $kidId . '/card/' . (int) $d['id'])) ?>"><?php require CA_APP . '/views/_card.php'; ?></a>
      <?php else: ?>
        <div class="locked-card locked-ballon" aria-label="Ballon d’Or card not collected yet"><span>?</span><small><?= e($d['name']) ?></small></div>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
