<?php /* Cards app: a coach's own Dream Team (4 Dec 2026). Today's coins and packs at the top, for opening on the pitch with the kids,
   then the coach's starting eleven and collection. Same card faces, pitch and pack opening as the children's pages. */
$names = CA_RARITIES;
$daily = (int) $settings['daily'];
$extraSat = (int) ($settings['saturday'] ?? 0);             // Saturdays get extra coins (Matt, 5 Dec 2026)
$todayCoins = dtco_allowance($settings);
$tomorrowCoins = dtco_allowance($settings, dtco_next_day());
$isSat = $extraSat > 0 && dtco_is_saturday(dtco_today());
?>
<section class="team-head">
  <div class="rating-wrap">
    <div class="rating-badge<?= $rating['rating'] !== null ? '' : ' locked' ?>">
      <?php if ($rating['rating'] !== null): ?>
        <b><?= (int) $rating['rating'] ?></b><span>Team rating</span>
      <?php else: ?>
        <b><?= (int) $rating['count'] ?>/<?= (int) $rating['min'] ?></b><span>players</span>
      <?php endif; ?>
    </div>
  </div>
  <div>
    <p class="nr-kicker">Coach</p>
    <h1><?= e($coachRow['first_name']) ?>’s Dream Team</h1>
    <p><?= (int) $rating['cards'] ?> of <?= (int) $collectable ?> cards collected</p>
    <?php if (!empty($matchRecord) && $matchRecord['played'] > 0): ?>
      <p class="small">Kids have played your team <?= (int) $matchRecord['played'] ?> time<?= $matchRecord['played'] === 1 ? '' : 's' ?>: you won <b><?= (int) $matchRecord['coach'] ?></b>, they won <b><?= (int) $matchRecord['kids'] ?></b>.</p>
    <?php endif; ?>
    <?php if ($settings['on']): ?>
      <a class="coin-chip" href="#packs"><i class="coin" aria-hidden="true"></i><b><?= e(ca_n($balance)) ?></b> coins today <span>Open packs ›</span></a>
    <?php endif; ?>
  </div>
</section>

<section id="packs">
  <h2 class="sec">Today’s packs</h2>
  <?php if (!$settings['on']): ?>
    <div class="panel"><p>Coaches’ packs are switched off just now.</p></div>
  <?php else: ?>
    <?php if ($isSat): ?>
      <p><b>Saturday bonus:</b> <?= e(ca_n($extraSat)) ?> extra coins today for all the Saturday classes.</p>
    <?php endif; ?>
    <p class="small muted">You get <?= e(ca_n($daily)) ?> coins every day<?= $extraSat > 0 ? ' (' . e(ca_n($daily + $extraSat)) . ' on Saturdays)' : '' ?> to open packs with the kids. Coins you don’t use are gone at midnight<?= $balance < $todayCoins ? ', and ' . e(ca_n($tomorrowCoins)) . ' more arrive tomorrow' : '' ?>.</p>
    <?php if ($balance <= 0): ?>
      <div class="panel center"><p><b>All of today’s coins are used.</b> <?= (int) $opened === 1 ? '1 pack' : (int) $opened . ' packs' ?> opened today. See you tomorrow for <?= e(ca_n($tomorrowCoins)) ?> more!</p></div>
    <?php endif; ?>
    <div class="shop">
      <?php foreach ($packs as $p):
          $counts = array_count_values($p['fixed']);
          $parts = [];
          foreach ($counts as $r => $n) {
              $parts[] = $n . ' ' . $names[$r];
          }
          $chances = [];
          foreach ($p['shown'] as $r => $pct) {
              $chances[] = $names[$r] . ' ' . (int) $pct . '%';
          }
      ?>
        <div class="shop-pack shop-<?= e($p['type']) ?>">
          <img class="shop-art" src="<?= e(ca_url('/assets/fx/pack-' . $p['type'] . '.webp?v=3')) ?>" alt="" width="64" height="96">
          <div class="shop-info">
            <strong><?= e($p['name']) ?></strong>
            <span><?= e(implode(' and ', $parts)) ?>, plus 1 lucky card</span>
            <span class="small muted">Lucky card: <?= e(implode(', ', $chances)) ?></span>
          </div>
          <div class="shop-buy">
            <?php if (!$p['ready']): ?>
              <span class="shop-note">Coming soon</span>
            <?php elseif ($p['short'] > 0): ?>
              <span class="shop-price"><?= e(ca_n((int) $p['price'])) ?></span>
              <span class="shop-note"><?= $balance > 0 ? 'Not enough today' : 'Tomorrow' ?></span>
            <?php else: ?>
              <a class="btn" href="<?= e(ca_url('/coach/shop/' . $p['type'])) ?>">Open for <?= e(ca_n((int) $p['price'])) ?></a>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php if ($best): $lineup = $rating['lineup']; ?>
<section class="xi" id="xi">
  <div class="xi-head">
    <h2 class="sec">Starting eleven</h2>
    <span class="small muted"><?= (int) $lineup['filled'] ?>/11 spots filled</span>
  </div>
  <form class="formations" method="post" action="<?= e(ca_url('/coach/formation')) ?>">
    <?= ca_csrf_field() ?>
    <span class="small muted">Formation</span>
    <?php foreach (array_keys(DTD_FORMATIONS) as $f): $on = $f === $lineup['formation']; ?>
      <button class="fchip<?= $on ? ' on' : '' ?>" name="formation" value="<?= e($f) ?>" aria-pressed="<?= $on ? 'true' : 'false' ?>"><?= e($f) ?></button>
    <?php endforeach; ?>
  </form>
  <div class="pitch rows-<?= count($lineup['rows']) ?>">
    <div class="pitch-lines" aria-hidden="true"><i class="box-top"></i><i class="box-bottom"></i></div>
    <?php foreach ($lineup['rows'] as $row): ?>
      <div class="xi-row">
        <?php foreach ($row as $spot): $d = $spot['p']; ?>
          <div class="xi-spot">
            <?php if ($d): $copies = 0; $cardSize = 'xi'; ?>
              <a class="cardlink" href="<?= e(ca_url('/coach/card/' . (int) $d['id'])) ?>"><?php require CA_APP . '/views/_card.php'; ?></a>
            <?php else: ?>
              <span class="xi-empty" aria-label="Empty <?= e($spot['pos']) ?> spot">+</span>
            <?php endif; ?>
            <small class="xi-pos"><?= e($spot['pos']) ?></small>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if ($lineup['subs']): ?>
    <h3 class="xi-subs-h">Subs</h3>
    <div class="cardgrid xi-subs">
      <?php foreach (array_slice($lineup['subs'], 0, 7) as $d): $copies = (int) $d['copies']; $cardSize = 'sm'; ?>
        <a class="cardlink" href="<?= e(ca_url('/coach/card/' . (int) $d['id'])) ?>"><?php require CA_APP . '/views/_card.php'; ?></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php else: ?>
<section class="panel center">
  <p>No players yet! Open your first pack with the kids and see who you get.</p>
</section>
<?php endif; ?>

<?php $cardUrl = function (int $did): string { return ca_url('/coach/card/' . $did); }; require CA_APP . '/views/_collection.php'; ?>

<?php if (!empty($ballon)): $have = 0; foreach ($ballon as $d) { if (isset($owned[(int) $d['id']])) { $have++; } } ?>
<section class="ballon-row">
  <h2 class="sec">Ballon d’Or <span class="muted"><?= $have ?>/<?= count($ballon) ?></span></h2>
  <?php $bp = (int) ($ballonPct ?? 0); ?>
  <p class="small muted">The rarest cards of all. They only come from Legend packs<?= $bp > 0 ? ', ' . ($bp < 100 && 100 % $bp === 0 ? 'about 1 in every ' . (100 / $bp) : $bp . '% of packs') : '' ?>.</p>
  <div class="cardgrid">
    <?php foreach ($ballon as $d): $o = $owned[(int) $d['id']] ?? null; ?>
      <?php if ($o): $d = $o; $copies = (int) $o['copies']; $cardSize = 'sm'; ?>
        <a class="cardlink" href="<?= e(ca_url('/coach/card/' . (int) $d['id'])) ?>"><?php require CA_APP . '/views/_card.php'; ?></a>
      <?php else: ?>
        <div class="locked-card locked-ballon" aria-label="Ballon d’Or card not collected yet"><span>?</span><small><?= e($d['name']) ?></small></div>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
