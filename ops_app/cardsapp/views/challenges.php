<?php
/* Cards app: the Challenges tab (Matt, 7 Dec 2026). The daily reward with its streak (assets/daily.js plays the coins flying
   into the balance), then today's penalty shootout, prediction and quiz (games.php), and the matches against the coaches. */
$kidId = (int) $kid['id'];
$any = $status['daily'] || $status['pens'] || $status['predict'] || $status['quiz'] || !empty($matchPanel) || !empty($cup);
$coinsWord = function (int $n): string { return ca_n($n) . ' coin' . ($n === 1 ? '' : 's'); };
?>
<section class="tab-head ch-head">
  <div>
    <h1>Challenges</h1>
    <p class="small muted">New challenges every day. Every coin you win goes towards packs.</p>
  </div>
  <a class="coin-chip ch-balance" href="<?= e(ca_url('/kid/' . $kidId . '/shop')) ?>"><i class="coin" aria-hidden="true"></i><b data-balance="<?= (int) $coins ?>"><?= e(ca_n((int) $coins)) ?></b> coins</a>
</section>

<?php if (!$any): ?>
<section class="panel center"><p>Challenges are coming soon. Check back for daily coins, penalties, predictions and quizzes!</p></section>
<?php endif; ?>

<?php if ($status['daily']): $done = $status['daily']['done']; $st = $streak; ?>
<section class="ch-daily<?= $done ? ' done' : '' ?>" id="daily" data-coins="<?= (int) $s['daily']['coins'] ?>">
  <div class="cd-top">
    <div class="cd-art" aria-hidden="true"><i class="cd-coin c1"></i><i class="cd-coin c2"></i><i class="cd-coin c3"></i></div>
    <div class="cd-body">
      <p class="nr-kicker">Daily reward</p>
      <h2 class="cd-title"><span class="cd-ready"><?= e($coinsWord((int) $s['daily']['coins'])) ?> to claim!</span><span class="cd-claimed">Claimed! Back tomorrow</span></h2>
      <p class="cd-streak"><svg class="flame" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.5c.6 3-1.4 4.6-2.8 6.2C7.8 10.3 7 12 7 14a5 5 0 0 0 10 0c0-2.6-1.4-4.3-2.3-5.3.1 1.6-.4 2.8-1.5 3.3.4-3.4-.4-7-1.2-9.5z"/></svg>
        <?php if ($done || $st['days'] > 0): ?>
          <b class="cd-days" data-days="<?= (int) $st['days'] ?>"><?= (int) $st['days'] ?></b> <span class="cd-days-word"><?= $st['days'] === 1 ? 'day' : 'days' ?> in a row</span>
        <?php else: ?>
          <b class="cd-days" data-days="0"></b> <span class="cd-days-word">Start a streak today!</span>
        <?php endif; ?>
      </p>
    </div>
  </div>
  <ol class="cd-week" aria-label="The last 7 days">
    <?php foreach ($st['week'] as $w): ?>
      <li class="<?= $w['done'] ? 'got' : '' ?><?= $w['today'] ? ' today' : '' ?>"><i aria-hidden="true"></i><span><?= e($w['today'] ? 'Today' : $w['label']) ?></span><span class="sr-only"><?= $w['done'] ? ': claimed' : ': not claimed' ?></span></li>
    <?php endforeach; ?>
  </ol>
  <?php if (!$done): ?>
    <form class="cd-form" method="post" action="<?= e(ca_url('/kid/' . $kidId . '/daily')) ?>">
      <?= ca_csrf_field() ?>
      <button class="btn big wide cd-claim">Claim <?= e($coinsWord((int) $s['daily']['coins'])) ?></button>
    </form>
    <p class="small muted cd-hint"><?= $st['days'] > 0 ? 'Claim today to make it ' . (int) $st['next'] . ' days in a row!' : 'Open the app every day to build a streak.' ?></p>
  <?php else: ?>
    <p class="small muted cd-hint">Come back tomorrow to make it <?= (int) $st['days'] + 1 ?> days in a row.</p>
  <?php endif; ?>
  <?php if (!empty($tester)): /* test children can claim again as often as they like (shown once claimed, also after daily.js) */ ?>
    <form class="test-again cd-again" method="post" action="<?= e(ca_url('/kid/' . $kidId . '/again')) ?>">
      <?= ca_csrf_field() ?><input type="hidden" name="game" value="daily">
      <button class="btn ghost">Claim again</button>
      <span class="small muted">Test account: play every challenge as often as you like.</span>
    </form>
  <?php endif; ?>
</section>
<script src="<?= e(ca_url('/assets/daily.js?v=1')) ?>" defer></script>
<?php endif; ?>

<div class="ch-list">
<?php if (!empty($cup)): $cr = $cup['run']; $cupReady = $cr !== null && $cup['ready'];
    // The Catalan Champions Cup (17 Dec 2026): first in the list, the big one
    if (!$cup['full'] && $cr === null) {
        $cupText = 'Fill your starting eleven to enter. Still to fill: ' . implode(', ', $cup['missing']) . '.';
        $cupState = 'Soon';
    } elseif ($cr === null) {
        $cupText = 'Group, knockouts, final. Lift the cup' . ($cup['settings']['bonus'] > 0 ? ' for ' . ca_n((int) $cup['settings']['bonus']) . ' coins' : '') . '!';
        $cupState = 'Enter';
    } elseif (!$cup['full']) {
        $cupText = $cup['stageName'] . ' next. Fill your starting eleven to play it.';
        $cupState = 'Soon';
    } else {
        $cupText = $cup['stageName'] . ' v ' . (string) ($cup['opp']['name'] ?? '') . ($cupReady ? '. Ready to play!' : '. Tomorrow!');
        $cupState = $cupReady ? 'Play' : 'Done';
    }
    $cupDone = $cupState === 'Done' || $cupState === 'Soon'; ?>
  <a class="ch-card ch-cupcard<?= $cupDone ? ' done' : '' ?>" href="<?= e(ca_url('/kid/' . $kidId . '/cup')) ?>">
    <span class="ch-icon ch-cup" aria-hidden="true"><img src="<?= e(ca_url('/assets/fx/cup-trophy.webp?v=1')) ?>" alt="" width="48" height="48"></span>
    <span class="ch-text"><b>Catalan Champions Cup</b>
      <small><?= e($cupText) ?><?= $cup['record']['won'] > 0 ? ' ' . (int) $cup['record']['won'] . ' won so far.' : '' ?></small></span>
    <span class="ch-state"><?= e($cupState) ?></span>
  </a>
<?php endif; ?>
<?php if ($status['pens']): $p = $status['pens']; ?>
  <a class="ch-card ch-pens<?= $p['done'] ? ' done' : '' ?>" href="<?= e(ca_url('/kid/' . $kidId . '/pens')) ?>">
    <span class="ch-icon" aria-hidden="true"><svg viewBox="0 0 48 48"><path class="goalframe" d="M5 38V12h38v26"/><path class="netlines" d="M5 18h38M5 24h38M5 30h38M11 12v26M17 12v26M23 12v26M29 12v26M35 12v26"/><circle class="ballc" cx="31" cy="20" r="6"/></svg></span>
    <span class="ch-text"><b>Penalty shootout</b>
      <small><?= $p['done'] ? 'You scored ' . (int) $p['goals'] . ' out of ' . DTG_KICKS . '. ' . (!empty($tester) ? 'Tap to play again.' : 'Another shootout tomorrow!') : ($p['taken'] > 0 ? (DTG_KICKS - (int) $p['taken']) . ' kicks left. Keep going!' : DTG_KICKS . ' penalties. The keeper gets better with every kick. ' . e($coinsWord((int) $s['pens']['coins'])) . ' a goal.') ?></small></span>
    <span class="ch-state"><?= $p['done'] ? ((int) $p['coins'] > 0 ? '+' . e(ca_n((int) $p['coins'])) : 'Done') : ($p['taken'] > 0 ? 'Carry on' : 'Play') ?></span>
  </a>
<?php endif; ?>

<?php if ($status['predict']): $pr = $status['predict']; $f = $pr['fixture']; $mine = $pr['pick']; ?>
  <a class="ch-card ch-predict<?= $pr['done'] ? ' done' : '' ?>" href="<?= e(ca_url('/kid/' . $kidId . '/predict')) ?>">
    <span class="ch-icon" aria-hidden="true"><svg viewBox="0 0 48 48"><rect class="board" x="4" y="10" width="40" height="26" rx="4"/><path class="boardline" d="M24 10v26"/><text x="14" y="28" class="boardnum">?</text><text x="34" y="28" class="boardnum">?</text><path class="boardleg" d="M16 36v6M32 36v6"/></svg></span>
    <span class="ch-text"><b>Daily prediction</b>
      <small><?php if ($f === null): ?>No match today. Check back tomorrow!
      <?php elseif ($f['settled']): ?><?= e('Coach ' . $f['names']['a']) ?> <?= e(dtg_score($f)) ?> <?= e('Coach ' . $f['names']['b']) ?>. <?= $mine ? ((int) $mine['correct'] === 1 ? 'You called it!' : 'Not this time.') : 'You didn’t pick today.' ?>
      <?php elseif ($mine): ?>You picked <?= e($f['teams'][(string) $mine['pick']]) ?>. Result at <?= e(dtg_time_label(substr((string) $f['kickoff'], 11, 5))) ?>.
      <?php elseif ($pr['open']): ?>Coach <?= e($f['names']['a']) ?> v Coach <?= e($f['names']['b']) ?>. Pick the winner for <?= e($coinsWord((int) $s['predict']['coins'])) ?>.
      <?php else: ?>Today’s match has kicked off. Result soon!<?php endif; ?></small></span>
    <span class="ch-state"><?php
      if ($f === null) { echo 'Soon'; }
      elseif ($f['settled']) { echo $mine && (int) $mine['correct'] === 1 ? '+' . e(ca_n((int) $mine['coins'])) : 'See result'; }
      elseif ($mine) { echo 'Picked'; }
      elseif ($pr['open']) { echo 'Pick'; }
      else { echo 'Soon'; } ?></span>
  </a>
  <?php if (!empty($last) && (!$f || !$f['settled'])): $lm = $last['mine'] ?? null; ?>
    <p class="ch-last small"><b><?= e($last['day'] === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : date('l', strtotime((string) $last['day']))) ?>:</b>
      Coach <?= e($last['names']['a']) ?> <?= e(dtg_score($last)) ?> Coach <?= e($last['names']['b']) ?>.
      <?= $lm ? ((int) $lm['correct'] === 1 ? 'You picked right! +' . e(ca_n((int) $lm['coins'])) . ' coins.' : 'Your pick lost.') : '' ?>
      <a href="<?= e(ca_url('/kid/' . $kidId . '/fixture/' . (int) $last['id'])) ?>">Watch it</a></p>
  <?php endif; ?>
<?php endif; ?>

<?php if ($status['quiz']): $q = $status['quiz']; ?>
  <a class="ch-card ch-quiz<?= $q['done'] ? ' done' : '' ?>" href="<?= e(ca_url('/kid/' . $kidId . '/quiz')) ?>">
    <span class="ch-icon" aria-hidden="true"><svg viewBox="0 0 48 48"><rect class="qcard" x="5" y="9" width="17" height="25" rx="3" transform="rotate(-8 13 21)"/><rect class="qcard" x="26" y="9" width="17" height="25" rx="3" transform="rotate(8 34 21)"/><text x="24" y="44" class="qmark">?</text></svg></span>
    <span class="ch-text"><b>Stat quiz</b>
      <small><?= $q['done'] ? (!empty($tester) ? ($q['correct'] ? 'Right answer! ' : 'Not this time. ') . 'Tap for another question.' : ($q['correct'] ? 'Right answer! A new question tomorrow.' : 'Not this time. A new question tomorrow!')) : 'Two players, one stat. Who has more? ' . e($coinsWord((int) $s['quiz']['coins'])) . ' for a right answer.' ?></small></span>
    <span class="ch-state"><?= $q['done'] ? ($q['correct'] ? '+' . e(ca_n((int) $q['coins'])) : 'Done') : 'Play' ?></span>
  </a>
<?php endif; ?>

<?php if (!empty($matchPanel)): $mp = $matchPanel; $rec = $mp['record']; $mDone = !$mp['ready'] || $mp['coaches'] === 0 || $mp['left'] <= 0; ?>
  <a class="ch-card ch-match<?= $mDone ? ' done' : '' ?>" href="<?= e(ca_url('/kid/' . $kidId . '/matches')) ?>">
    <span class="ch-icon ch-cup" aria-hidden="true"><img src="<?= e(ca_url('/assets/fx/match-trophy.webp?v=1')) ?>" alt="" width="48" height="48"></span>
    <span class="ch-text"><b>Matches v the coaches</b>
      <small><?php if (!$mp['ready']): ?>Collect <?= (int) $mp['need'] ?> more player<?= $mp['need'] === 1 ? '' : 's' ?> to take on the coaches’ teams.
      <?php elseif ($mp['coaches'] === 0): ?>No coach has a team ready yet.
      <?php else: ?><?= $rec['played'] > 0 ? (int) $rec['won'] . ' won, ' . (int) $rec['lost'] . ' lost. ' : '' ?><?= $mp['left'] > 0 ? ($mp['perDay'] === 1 ? 'Today’s match is ready.' : (int) $mp['left'] . ' left today.') : 'Next match tomorrow.' ?><?php endif; ?></small></span>
    <span class="ch-state"><?= !$mp['ready'] || $mp['coaches'] === 0 ? 'Soon' : ($mp['left'] > 0 ? 'Play' : 'Done') ?></span>
  </a>
<?php endif; ?>
</div>
