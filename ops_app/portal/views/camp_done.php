<?php
/** Camp booked (21 Dec 2026). */
$by = [];
foreach ($r['booked'] as $l) {
    $by[$l['name']][] = $l;
}
?>
<p class="pa-done" role="status"><?= pa_icon('check') ?><span><?= $r['booked'] ? 'Booked!' : 'Nothing new to book' ?></span></p>
<section class="pa-card">
  <h1 class="pa-h2"><?= $camp ? e($camp['title']) : 'Camp' ?></h1>
  <?php foreach ($by as $name => $ls): ?>
    <h2 class="pa-camp-who"><?= e($name) ?></h2>
    <ul class="pa-rows">
      <?php foreach ($ls as $l): ?><li class="pa-row"><?= pa_icon('calendar') ?><span class="pa-row-main"><?= e(pcamp_line_label($l)) ?></span></li><?php endforeach; ?>
    </ul>
  <?php endforeach; ?>
  <?php if ($r['skipped']): ?>
    <p class="pa-small pa-muted">Already booked, so not booked again: <?= e(implode(', ', array_map(function ($l) { return $l['name'] . ' ' . pcamp_day_label((string) $l['day']); }, $r['skipped']))) ?>.<?= $r['credit'] > 0.004 ? ' The ' . e(pcamp_money($r['credit'])) . ' paid for them is on your camp account for next time.' : '' ?></p>
  <?php endif; ?>
  <?php if ($r['booked']): ?>
    <div class="pa-camp-paid">
      <?php foreach (pcamp_pay_text($o, $r) as $i => $t): ?><p<?= $i ? ' class="pa-small"' : '' ?>><?= $i ? '' : '<b>' ?><?= e($t) ?><?= $i ? '' : '</b>' ?></p><?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<section class="pa-card">
  <ul class="pa-rows">
    <li class="pa-row"><?= pa_icon('clock') ?><span class="pa-row-main"><b><?= e(PA_CAMP_TIMES) ?></b><span class="pa-sub">Early Kick-Off from 9am, Extra-Time Club until 5pm</span></span></li>
    <li class="pa-row"><?= pa_icon('home') ?><span class="pa-row-main"><b><?= e(PA_CAMP_PLACE) ?></b></span></li>
    <li class="pa-row"><?= pa_icon('bag') ?><span class="pa-row-main"><b>Bring</b><span class="pa-sub">A water bottle, a packed lunch, and clothes with their name in</span></span></li>
    <li class="pa-row"><?= pa_icon('mail') ?><span class="pa-row-main"><b>We’ve emailed you the details</b><span class="pa-sub">Need to change a day? Email inbox@catalansoccer.com</span></span></li>
  </ul>
</section>
<a class="pa-btn pa-btn-line" href="/account/camps"><?= pa_icon('back') ?>Back to Camps</a>
