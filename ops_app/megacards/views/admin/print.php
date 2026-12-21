<?php
/** @var array $run */
$total = array_sum(array_map(fn($r) => (int)$r['qty'], $run['cards']));
?>
<div class="mca-head">
  <h1>Print run</h1>
  <?php if ($run['cards']): ?><button class="mca-btn mca-btn-white mca-noprint" type="button" data-print>Print this list</button><?php endif; ?>
</div>
<p class="mca-muted">Every paid order that hasn't been printed yet, totalled by card. Send this to the printer, then mark them printed.</p>

<?php if (!$run['cards']): ?>
  <p class="mca-empty">Nothing waiting to print. New paid orders will show here.</p>
<?php else: ?>
<div class="mca-card mca-flush">
  <div class="mca-table-wrap">
    <table class="mca-table">
      <thead><tr><th scope="col">Card</th><th scope="col">Section</th><th scope="col" class="mca-num">How many</th></tr></thead>
      <tbody>
      <?php foreach ($run['cards'] as $r): ?>
        <tr>
          <td class="mca-cardcell"><?php if (!empty($r['image'])): ?><img src="?p=img&amp;f=<?= e(rawurlencode(mc_thumb($r['image']))) ?>" alt="" width="40" height="54"><?php endif; ?><span><span class="mca-strong"><?= e($r['card_name']) ?></span><?php if (($r['card_subtitle'] ?? '') !== ''): ?><br><span class="mca-muted"><?= e($r['card_subtitle']) ?></span><?php endif; ?></span></td>
          <td><?= e($r['section_name'] ?? '') ?></td>
          <td class="mca-num mca-strong"><?= (int)$r['qty'] ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot><tr><td colspan="2" class="mca-strong">Total from <?= count($run['order_ids']) ?> order<?= count($run['order_ids']) === 1 ? '' : 's' ?></td><td class="mca-num mca-strong"><?= $total ?></td></tr></tfoot>
    </table>
  </div>
</div>
<form method="post" class="mca-row mca-noprint">
  <?= mc_csrf_field() ?>
  <input type="hidden" name="do" value="print_done">
  <input type="hidden" name="ids" value="<?= e(implode(',', $run['order_ids'])) ?>">
  <button class="mca-btn mca-btn-red" type="submit">Mark <?= count($run['order_ids']) === 1 ? 'this order' : 'these ' . count($run['order_ids']) . ' orders' ?> as printed</button>
  <span class="mca-muted">They move to the hand-out list.</span>
</form>
<?php endif; ?>
