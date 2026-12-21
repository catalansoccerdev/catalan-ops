<?php
/** Camps tab (21 Dec 2026): camps open for booking, and the family's camp days. */
$day = $member ? $rates['member'] : $rates['card'];
$dayCash = $member ? $rates['member_cash'] : $rates['cash'];
$byDay = [];
foreach ($mine as $b) {
    $byDay[$b['day']][] = $b;
}
?>
<h1 class="pa-vh">Camps</h1>

<?php if (!$camps): ?>
  <section class="pa-card pa-camp">
    <div class="pa-camp-head"><span class="pa-camp-ico"><?= pa_icon('sun') ?></span><div><h2>No camps open just now</h2><span class="pa-sub">We’ll let you know when the next holiday camp opens for booking.</span></div></div>
  </section>
<?php endif; ?>

<?php foreach ($camps as $c):
    $fullWeek = false;
    $perWeek = [];
    foreach ($c['days'] as $d) {
        $perWeek[$d['week']] = ($perWeek[$d['week']] ?? 0) + ($d['closed'] ? 0 : 1);
    }
    foreach ($perWeek as $n) {
        $fullWeek = $fullWeek || $n >= 5;
    } ?>
  <section class="pa-card pa-camp">
    <div class="pa-camp-head">
      <span class="pa-camp-ico"><?= pa_icon('sun') ?></span>
      <div><h2><?= e($c['title']) ?></h2><span class="pa-sub"><?= e(pa_camp_range($c)) ?> · <?= (int) $c['open'] ?> day<?= (int) $c['open'] === 1 ? '' : 's' ?> to book</span></div>
    </div>
    <ul class="pa-rows">
      <li class="pa-row"><?= pa_icon('clock') ?><span class="pa-row-main"><b>10am to 3pm</b><span class="pa-sub">Early Kick-Off from 9am (+<?= e(pcamp_money($rates['am'])) ?>) · Extra-Time Club until 5pm (+<?= e(pcamp_money($rates['pm'])) ?>)</span></span></li>
      <li class="pa-row"><?= pa_icon('card') ?><span class="pa-row-main"><b><?= e(pcamp_money($day)) ?> a day<?= $member ? ' for members' : '' ?></b><span class="pa-sub"><?= e(pcamp_money($dayCash)) ?> if you pay cash on the day<?= $fullWeek ? ' · a full week is ' . e(pcamp_money($rates['week'])) : '' ?></span></span></li>
    </ul>
    <a class="pa-btn pa-btn-big pa-camp-go" href="/account/camps/<?= (int) $c['id'] ?>"><?= pa_icon('calendar') ?>Book camp days</a>
  </section>
<?php endforeach; ?>

<section class="pa-card" aria-labelledby="pa-mycamp-h">
  <h2 id="pa-mycamp-h" class="pa-h2">Your camp days</h2>
  <?php if (!$byDay): ?>
    <p class="pa-muted pa-small">Nothing booked yet. Days you book show here, with anything still to pay.</p>
  <?php else: ?>
    <ul class="pa-rows pa-camp-mine">
      <?php foreach ($byDay as $d => $list): foreach ($list as $b): ?>
        <li class="pa-row">
          <?= pa_icon('calendar') ?>
          <?php $extras = trim(($b['am'] ? 'Early Kick-Off' : '') . ($b['am'] && $b['pm'] ? ' · ' : '') . ($b['pm'] ? 'Extra-Time Club' : ''));
                $owe = $b['owed'] < 0.005 ? '' : ($b['owed_cash'] + 0.004 < $b['owed'] ? pcamp_money($b['owed_cash']) . ' cash or ' . pcamp_money($b['owed']) . ' card' : pcamp_money($b['owed'])) . ' to pay'; ?>
          <span class="pa-row-main"><b><?= e(pcamp_day_label($d)) ?> · <?= e($b['name']) ?></b><?php if ($extras !== '' || $owe !== ''): ?><span class="pa-sub"><?= e(trim($extras . ($extras !== '' && $owe !== '' ? ' · ' : '') . $owe)) ?></span><?php endif; ?></span>
          <span class="pa-chip <?= $owe === '' ? 'pa-chip-paid">Paid' : 'pa-chip-owe">To pay' ?></span>
        </li>
      <?php endforeach; endforeach; ?>
    </ul>
    <p class="pa-note pa-muted pa-small"><?= pa_icon('mail') ?><span>Need to change a day? <a href="mailto:inbox@catalansoccer.com?subject=Camp%20change">Email us</a>. Moving a day in the same week is free.</span></p>
  <?php endif; ?>
</section>
