<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Payment dates</h1>

<section class="card stack">
  <p>These dates go on the <b>payment pills</b>, on family pages here and in the parents' account, so a parent can see when their next payment is due.
    The pills only turn green once the payment is recorded in Ops, so a Direct Debit shows a few days after it's taken.</p>
  <p class="small muted">From the 26/27 calendar: the <b>renewal</b> date is the 1st payment for everyone on Full term, Split and Pay in 3.
    Split's 2nd payment is the "no opt out 2nd payment" date. Pay in 3 is taken at the end of the next two months.
    Monthly payers pay by recurring card on their own card day (set on the family page), starting in the renewal month.</p>
  <form method="post" action="/admin/payment-dates" class="stack"><?= csrf_field() ?>
    <div class="table-wrap"><table class="list">
      <thead><tr><th>Term</th><th>1st payment (renewal)</th><th>Split: 2nd payment</th><th>Pay in 3: 2nd</th><th>Pay in 3: 3rd</th></tr></thead>
      <tbody>
      <?php foreach ($terms as $start => $label): $d = $dates[$start] ?? []; ?>
        <tr>
          <td><b><?= e($label) ?></b></td>
          <?php foreach (['renewal', 'split2', 'pay3_2', 'pay3_3'] as $k): ?>
            <td><input type="date" name="d[<?= e($start) ?>][<?= $k ?>]" value="<?= e((string) ($d[$k] ?? '')) ?>" <?= $canEdit ? '' : 'disabled' ?>></td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <h2>Instalment amounts</h2>
    <p class="small muted">How each plan splits a full term's invoice into pills. A part-term invoice is split in the same proportions.</p>
    <div class="row">
      <label>Split: 1st payment £<input name="half" inputmode="decimal" size="6" value="<?= e(number_format($amounts['half'], 2)) ?>" <?= $canEdit ? '' : 'disabled' ?>></label>
      <label>Pay in 3: 1st payment £<input name="pay3" inputmode="decimal" size="6" value="<?= e(number_format($amounts['pay3'], 2)) ?>" <?= $canEdit ? '' : 'disabled' ?>></label>
      <label>Monthly: 2nd, 3rd and 4th payments £<input name="monthly" inputmode="decimal" size="6" value="<?= e(number_format($amounts['monthly'], 2)) ?>" <?= $canEdit ? '' : 'disabled' ?>></label>
    </div>
    <p class="small muted">Pay in 3: the rest is split evenly over the 2nd and 3rd payments (£65 then £60 and £60 on £185).</p>
    <?php if ($canEdit): ?><div class="row actions"><button class="primary">Save payment dates</button></div>
    <?php else: ?><p class="small muted">Only admins and finance logins can change these.</p><?php endif; ?>
  </form>
</section>
