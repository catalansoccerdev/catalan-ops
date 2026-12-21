<?php
/** Pick camp days (21 Dec 2026): a card per child, each week's days with Early Kick-Off / Extra-Time Club. */
$ticked = function (string $field, int $cid, string $day) use ($post): string {
    return in_array($day, array_map('strval', (array) ($post[$field][$cid] ?? [])), true) ? ' checked' : '';
};
?>
<a class="pa-back" href="/account/camps"><?= pa_icon('back') ?>Camps</a>
<h1 class="pa-h2 pa-camp-title"><?= e($camp['title']) ?></h1>
<p class="pa-sub pa-camp-lead">Tick the days for each child. Early Kick-Off from 9am is +<?= e(pcamp_money($rates['am'])) ?> and Extra-Time Club until 5pm is +<?= e(pcamp_money($rates['pm'])) ?>. You’ll see the price before you pay.</p>
<?php if ($error !== ''): ?><p class="pa-error" role="alert"><?= pa_icon('alert') ?> <?= e($error) ?></p><?php endif; ?>

<?php if (!$kids): ?>
  <section class="pa-card"><p><?= pa_icon('alert') ?> No children on your account yet. Call or WhatsApp us and we'll sort it.</p></section>
<?php else: ?>
<form method="post" action="/account/camps/<?= (int) $camp['id'] ?>" class="pa-campform">
  <?= pa_csrf_field() ?>
  <?php foreach ($kids as $k): $cid = (int) $k['id']; ?>
    <section class="pa-card pa-kid">
      <div class="pa-kid-head">
        <span class="pa-avatar" aria-hidden="true"><?= e(pa_initial($k['name'])) ?></span>
        <h2><?= e($k['name']) ?></h2>
        <span class="pa-chip<?= $k['member'] ? ' pa-chip-paid' : '' ?>"><?= $k['member'] ? 'Member price' : 'Non-member' ?></span>
      </div>
      <?php foreach ($weeks as $wk => $days): ?>
        <h3 class="pa-camp-week">Week of <?= e(pcamp_day_label($wk)) ?></h3>
        <ul class="pa-rows pa-camp-days">
          <?php foreach ($days as $d): $dd = $d['day']; $isB = isset($booked[$cid][$dd]); ?>
            <?php if ($isB): ?>
              <li class="pa-row pa-camp-day is-booked"><span class="pa-camp-dl"><?= pa_icon('check') ?><?= e(pcamp_day_label($dd)) ?></span><span class="pa-chip pa-chip-paid">Booked</span></li>
            <?php elseif ($d['closed']): ?>
              <li class="pa-row pa-camp-day is-off"><span class="pa-camp-dl"><?= e(pcamp_day_label($dd)) ?></span><span class="pa-chip">Not available</span></li>
            <?php else: ?>
              <li class="pa-row pa-camp-day">
                <label class="pa-camp-pick"><input type="checkbox" name="day[<?= $cid ?>][]" value="<?= e($dd) ?>"<?= $ticked('day', $cid, $dd) ?>><span><?= e(pcamp_day_label($dd)) ?></span></label>
                <span class="pa-camp-x">
                  <label class="pa-xtra" title="Early Kick-Off from 9am"><input type="checkbox" name="am[<?= $cid ?>][]" value="<?= e($dd) ?>"<?= $ticked('am', $cid, $dd) ?>><span>9am</span></label>
                  <label class="pa-xtra" title="Extra-Time Club until 5pm"><input type="checkbox" name="pm[<?= $cid ?>][]" value="<?= e($dd) ?>"<?= $ticked('pm', $cid, $dd) ?>><span>5pm</span></label>
                </span>
              </li>
            <?php endif; ?>
          <?php endforeach; ?>
        </ul>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>
  <p class="pa-note pa-muted pa-small"><?= pa_icon('clock') ?><span>9am = Early Kick-Off (+<?= e(pcamp_money($rates['am'])) ?>), 5pm = Extra-Time Club (+<?= e(pcamp_money($rates['pm'])) ?>). Tick them on the days you need them.</span></p>
  <button class="pa-btn pa-btn-big pa-camp-next">See the price <?= pa_icon('arrow') ?></button>
</form>
<?php endif; ?>
