<?php
/* The collection on a team page, player by player (Matt, 5 Dec 2026: "could the list of cards that are still to collect be broken
   down into players? ... the list shows messi, then his three versions, rather than a huge list of numbers").
   Needs $series (series name => cards in card number order), $owned (design id => owned row with copies) and $cardUrl
   (design id => link to that card's page). Optional $printed (player id => true for players on printed cards; the others are
   tagged "Packs only"). Used by the children's team page (kid.php) and a coach's team page (coach.php).
   The filter (All / Got / Need) and name search are shown by assets/collection.js; without JavaScript the whole list shows. */
$printedSet = isset($printed) && is_array($printed) ? $printed : null;
$collSeries = [];
$packsOnlyShown = false;
foreach ($series as $seriesName => $seriesCards) {
    $players = [];
    foreach ($seriesCards as $sc) {
        $pk = !empty($sc['player_id']) ? (int) $sc['player_id'] : -(int) $sc['id'];
        if (!isset($players[$pk])) {
            $players[$pk] = ['name' => (string) $sc['name'], 'cards' => [], 'have' => 0];
        }
        $players[$pk]['cards'][] = $sc;
        if (isset($owned[(int) $sc['id']])) {
            $players[$pk]['have']++;
        }
    }
    $haveCards = 0;
    $havePlayers = 0;
    foreach ($players as $pk => $pl) {
        $haveCards += $pl['have'];
        $havePlayers += $pl['have'] > 0 ? 1 : 0;
        $players[$pk]['packsOnly'] = $printedSet !== null && $pk > 0 && !isset($printedSet[$pk]) && $pl['have'] < count($pl['cards']);
        $packsOnlyShown = $packsOnlyShown || $players[$pk]['packsOnly'];
    }
    $collSeries[] = ['name' => (string) $seriesName, 'cards' => count($seriesCards), 'players' => $players, 'haveCards' => $haveCards, 'havePlayers' => $havePlayers];
}
?>
<div class="coll-tools" id="coll-tools" hidden>
  <div class="coll-filter" role="group" aria-label="Show players">
    <button type="button" class="fchip on" data-show="all" aria-pressed="true">All</button>
    <button type="button" class="fchip" data-show="got" aria-pressed="false">Got</button>
    <button type="button" class="fchip" data-show="need" aria-pressed="false">Need</button>
  </div>
  <input class="coll-search" type="search" placeholder="Find a player" aria-label="Find a player" autocomplete="off" spellcheck="false" enterkeyhint="search">
</div>
<?php if ($packsOnlyShown): ?>
<p class="small muted ps-key"><span class="ps-tag">Packs only</span> These players aren’t on this term’s printed cards, so they only come from packs in the shop.</p>
<?php endif; ?>
<?php foreach ($collSeries as $collS): ?>
<section class="collection">
  <h2 class="sec"><?= e($collS['name']) ?> <span class="muted"><?= (int) $collS['haveCards'] ?>/<?= (int) $collS['cards'] ?> cards</span></h2>
  <p class="small muted"><?= (int) $collS['havePlayers'] ?> of <?= count($collS['players']) ?> players found. Every player’s versions are shown together; a <b>?</b> is a card still to get.</p>
  <p class="coll-none" hidden>No players here match. Try another name, or tap All.</p>
  <div class="players">
    <?php foreach ($collS['players'] as $pl): $total = count($pl['cards']); $done = $pl['have'] === $total; $span = min(3, $total); ?>
      <div class="player-set ps-n<?= $span ?><?= $done ? ' done' : '' ?><?= $pl['have'] === 0 ? ' none' : '' ?>" data-name="<?= e($pl['name']) ?>" data-have="<?= (int) $pl['have'] ?>" data-total="<?= $total ?>">
        <h3 class="ps-name"><span><?= e($pl['name']) ?></span> <span class="ps-count"><?= $done ? '✓ ' : '' ?><?= (int) $pl['have'] ?>/<?= $total ?></span></h3>
        <?php if ($pl['packsOnly']): ?><p class="ps-tag">Packs only</p><?php endif; ?>
        <div class="ps-cards">
          <?php foreach ($pl['cards'] as $d): $o = $owned[(int) $d['id']] ?? null;
              $vlabel = !empty($d['version']) ? (string) $d['version'] : (CA_RARITIES[(string) $d['rarity']] ?? ''); ?>
            <?php if ($o): $d = $o; $copies = (int) $o['copies']; $cardSize = 'sm'; ?>
              <a class="cardlink" href="<?= e($cardUrl((int) $d['id'])) ?>"><?php require CA_APP . '/views/_card.php'; ?></a>
            <?php else: ?>
              <div class="locked-card locked-<?= e((string) $d['rarity']) ?>" aria-label="<?= e($pl['name'] . ($vlabel !== '' ? ', ' . $vlabel : '')) ?>: not collected yet"><span>?</span><small><?= e($vlabel) ?></small></div>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>
<script src="<?= e(ca_url('/assets/collection.js?v=1')) ?>" defer></script>
