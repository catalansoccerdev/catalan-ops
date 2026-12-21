<?php
/* Camp summary on the family page. */
$campInfo = Db::one(
    'SELECT COUNT(*) AS days, SUM(day >= CURDATE()) AS upcoming, MAX(day) AS last_day FROM camp_bookings WHERE family_id = ? AND cancelled = 0',
    [(int) $family['id']]
);
$campCredit = (float) ($family['camp_credit'] ?? 0);
if ((int) $campInfo['days'] > 0 || abs($campCredit) > 0.004):
    $nextDays = Db::all('SELECT b.id, b.day, c.first_name FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id WHERE b.family_id = ? AND b.cancelled = 0 AND b.day >= CURDATE() ORDER BY b.day LIMIT 6', [(int) $family['id']]);
?>
<section class="card">
  <div class="card-head"><h2>Camps</h2><a class="btn small" href="/families/<?= (int) $family['id'] ?>/camps">Camp account</a></div>
  <p class="small"><?= (int) $campInfo['days'] ?> day<?= (int) $campInfo['days'] === 1 ? '' : 's' ?> booked in total<?= $campInfo['last_day'] ? ', last ' . fdate($campInfo['last_day']) : '' ?>.
    <?= $campCredit < -0.004 ? '<b class="bad-text">Owes ' . money(-$campCredit) . ' on camp account.</b>' : ($campCredit > 0.004 ? '<b>' . money($campCredit) . ' camp credit.</b>' : '') ?></p>
  <?php if ($nextDays): ?><p class="small">Coming up (tap to change): <?= implode(', ', array_map(fn($d) => '<a href="/families/' . (int) $family['id'] . '/camps#b' . (int) $d['id'] . '">' . e($d['first_name']) . ' ' . fdate($d['day'], 'D j M') . '</a>', $nextDays)) ?><?= (int) $campInfo['upcoming'] > 6 ? ' …' : '' ?></p><?php endif; ?>
</section>
<?php $crBack = '/families/' . (int) $family['id'] . '#tab-camps'; require __DIR__ . '/_campreceipts.php'; ?>
<?php endif; ?>
