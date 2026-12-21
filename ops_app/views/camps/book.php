<div class="cc cc-page cc-skin"><?php /* Catalan Camps look (5 Nov 2026): assets/camp.css */ ?>
<p class="crumbs"><a href="/camps">Camps</a><?= $child['family_id'] ? ' · <a href="/families/' . (int) $child['family_id'] . '/camps">' . e($child['family']) . '</a>' : '' ?></p>
<h1>Book camp: <?= e(trim($child['first_name'] . ' ' . $child['last_name'])) ?></h1>
<p class="small"><?= $member ? '<span class="badge good">Member</span> ' . money($rates['member']) . ' a day by card or childcare vouchers, ' . money($rates['member_cash']) . ' cash' : '<span class="badge">Non-member</span> ' . money($rates['card']) . ' a day by card or childcare vouchers, ' . money($rates['cash']) . ' cash' ?> · Full week (all 5 days) <?= money($rates['week']) ?> · Early KO +<?= money($rates['am']) ?> · Extra Time +<?= money($rates['pm']) ?></p>
<?php if (!$camps): ?><p class="card muted">No upcoming camps. <a href="/camps">See all camps</a>.</p><?php else: ?>
<nav class="audiences"><?php foreach ($camps as $c): ?><a href="/children/<?= (int) $child['id'] ?>/camp-book?camp=<?= (int) $c['id'] ?>" class="<?= $camp && (int) $camp['id'] === (int) $c['id'] ? 'active' : '' ?>"><?= e($c['title']) ?></a><?php endforeach; ?></nav>
<?php endif; ?>
<?php if ($camp): ?>
<form method="post" action="/children/<?= (int) $child['id'] ?>/camp-book" class="card stack">
  <?= csrf_field() ?><input type="hidden" name="camp" value="<?= (int) $camp['id'] ?>">
  <table class="list">
    <thead><tr><th>Day</th><th>Book</th><th>Early KO</th><th>Extra Time</th></tr></thead>
    <tbody>
    <?php foreach ($days as $d): $isBooked = in_array($d['day'], $booked, true); $past = $d['day'] < date('Y-m-d'); ?>
      <tr class="<?= $d['closed'] || $past ? 'faded' : '' ?>">
        <td class="nowrap"><b><?= fdate($d['day'], 'D j M') ?></b><?= $d['closed'] ? ' <span class="badge">Full / closed</span>' : '' ?></td>
        <?php if ($isBooked): ?><td colspan="3"><span class="badge good">Already booked</span></td>
        <?php elseif ($d['closed']): ?><td colspan="3"></td>
        <?php else: ?>
        <td><input type="checkbox" name="day[]" value="<?= e($d['day']) ?>" aria-label="Book"></td>
        <td><input type="checkbox" name="am[]" value="<?= e($d['day']) ?>" aria-label="Early KO"></td>
        <td><input type="checkbox" name="pm[]" value="<?= e($d['day']) ?>" aria-label="Extra Time"></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <div class="row actions"><button class="primary">Book these days</button></div>
</form>
<?php endif; ?>

</div>
