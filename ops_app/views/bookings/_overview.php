<?php
/* Checkout overview (5 Nov 2026). Needs $ov and $period from bookings_index. */
if (!empty($ov)):
$periods = ['7' => 'Last 7 days', '30' => 'Last 30 days', 'month' => 'This month', 'all' => 'All time'];
$pct = fn($n) => $ov['started'] ? ' · ' . round(100 * $n / $ov['started']) . '%' : '';
?>
<section class="card" id="overview">
  <div class="card-head"><h2>Checkout overview</h2>
    <nav class="audiences"><?php foreach ($periods as $k => $l): ?><a href="/bookings?p=<?= e($k) ?>#overview" class="<?= $period === $k ? 'active' : '' ?>"><?= e($l) ?></a><?php endforeach; ?></nav></div>
  <?php if (!$ov['started']): ?><p class="muted">Nobody started an online booking in this period.</p><?php else: ?>
  <div class="stats">
    <div class="stat"><b><?= (int) $ov['started'] ?></b><span>Started a booking</span></div>
    <div class="stat"><b class="good-text"><?= (int) $ov['paid'] ?></b><span>Paid the booking fee (successful)<?= $pct($ov['paid']) ?><br><?= (int) $ov['confirmed'] ?> confirmed<?= $ov['waiting'] ? ' · ' . (int) $ov['waiting'] . ' waiting to confirm' : '' ?><?= $ov['expired'] ? ' · ' . (int) $ov['expired'] . ' hold ran out' : '' ?></span></div>
    <div class="stat bad"><b><?= (int) $ov['abandoned'] ?></b><span>Abandoned<?= $pct($ov['abandoned']) ?><br><?= (int) $ov['abandoned_payment'] ?> left on the payment page · <?= (int) $ov['abandoned_details'] ?> before paying</span></div>
    <div class="stat"><b><?= (int) $ov['recovered'] ?></b><span>Abandoned, then won back by sales<br><span class="small">(sold or booked a trial afterwards)</span></span></div>
    <?php if ($ov['cancelled'] || $ov['in_progress']): ?><div class="stat quiet"><b><?= (int) $ov['cancelled'] + (int) $ov['in_progress'] ?></b><span><?= (int) $ov['cancelled'] ?> cancelled by the office<?= $ov['in_progress'] ? ' · ' . (int) $ov['in_progress'] . ' checking out right now' : '' ?></span></div><?php endif; ?>
    <?php if (Auth::canSeeFinance()): ?><div class="stat"><b><?= money((float) $ov['fees_taken']) ?></b><span>Booking fees taken</span></div><?php endif; ?>
  </div>
  <p class="small muted">Counted by the day the parent started. "Abandoned" means they filled in their details but didn't pay within an hour; they're added to Ops as a hot lead with a note so sales can call them.</p>
  <?php endif; ?>
</section>
<?php endif; ?>
