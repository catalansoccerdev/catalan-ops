<?php
/* Camp receipts (proof of payment) for a family: recent camp weeks with Preview / Email. Needs $family. */
$crWeeks = function_exists('proof_camp_weeks') ? proof_camp_weeks((int) $family['id']) : [];
$crTo = function_exists('proof_to') ? proof_to($family) : '';
$crBack = $crBack ?? ('/families/' . (int) $family['id'] . '/camps');
if ($crWeeks):
?>
<section class="card" id="camp-receipts">
  <div class="card-head"><h2>Camp receipts</h2><span class="small muted">PDF proof of payment for childcare vouchers, Tax-Free Childcare or an employer</span></div>
  <?php if ($crTo === ''): ?><p class="small bad-text">No email address on this family, so receipts can only be downloaded.</p><?php endif; ?>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Week of</th><th>Camp</th><th class="num">Days</th><th class="num">Paid</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($crWeeks as $w): ?>
      <tr><td class="nowrap"><?= fdate($w['wk']) ?></td><td><?= e($w['camp']) ?></td><td class="num"><?= (int) $w['days'] ?></td><td class="num"><?= money($w['paid']) ?></td>
        <td class="inv-actions"><a class="btn small" href="/families/<?= (int) $family['id'] ?>/camp-receipt?week=<?= e($w['wk']) ?>&amp;view=1" target="_blank" rel="noopener">Preview</a>
        <?php if ($crTo !== ''): ?><form method="post" action="/families/<?= (int) $family['id'] ?>/camp-receipt" class="inline-form" data-confirm="Email the camp receipt for the week of <?= e(fdate($w['wk'])) ?> to <?= e($crTo) ?>?"><?= csrf_field() ?><input type="hidden" name="week" value="<?= e($w['wk']) ?>"><input type="hidden" name="back" value="<?= e($crBack) ?>"><button class="small primary">&#9993; Email</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php endif; ?>
