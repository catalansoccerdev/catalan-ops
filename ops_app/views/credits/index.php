<?php require APP_ROOT . '/views/families/_tabs.php'; ?>
<p class="muted">Credit is money a family has with us that isn't on an invoice yet. It stays on the family until someone uses it: open the family's unpaid invoice and press <b>Apply credit</b>. If that payment is removed later, the credit goes back on the family.</p>

<?php if (!empty($holdingInv)): $hTodo = array_filter($holdingInv, fn($x) => $x['moved'] === null); ?>
<section class="card">
  <div class="card-head"><h2>Holding Credits payments</h2><span class="muted"><?= count($hTodo) ?> to move</span></div>
  <p class="hint">Money families paid into a Holding Credits class in 6B. Moving it puts the amount on the family as credit (the invoice stays as the record of the payment). Check the amount first, then use <b>Apply credit</b> on their next invoice.</p>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Family</th><th>Paid in</th><th>Invoice</th><th class="num">Paid</th><th class="num">Credit now</th><th></th></tr></thead>
    <?php foreach ($holdingInv as $x): ?>
      <tr>
        <td><?php if ($x['family_id']): ?><a href="/families/<?= (int) $x['family_id'] ?>"><?= e((string) $x['family']) ?></a><?php endif; ?></td>
        <td><?= e($x['programme']) ?></td>
        <td><a href="/invoices/<?= (int) $x['id'] ?>">#<?= (int) $x['id'] ?></a> <span class="small muted"><?= fdate($x['issued_on']) ?></span></td>
        <td class="num"><?= money($x['paid_amount']) ?></td>
        <td class="num"><?= money($x['balance']) ?></td>
        <td class="num">
          <?php if ($x['moved'] !== null): ?><span class="badge good">Moved: <?= money($x['moved']) ?></span>
          <?php else: ?>
            <form method="post" action="/credits/holding-invoice/<?= (int) $x['id'] ?>" class="inline-form" data-confirm="Put this on <?= e((string) $x['family']) ?>'s credit?">
              <?= csrf_field() ?>
              <input name="amount" class="short" inputmode="decimal" size="7" value="<?= e(number_format((float) $x['paid_amount'], 2, '.', '')) ?>" aria-label="Credit amount">
              <button class="small primary">Move to credit</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
  </div>
</section>
<?php endif; ?>

<?php foreach ($holding as $p): $todo = array_filter($p['places'], fn($x) => !(int) $x['moved']); ?>
<section class="card">
  <div class="card-head"><h2><a href="/classes/<?= (int) $p['id'] ?>"><?= e($p['name']) ?></a></h2><span class="muted"><?= count($todo) ?> to move</span></div>
  <p class="hint">Families who paid into this class to hold a credit. Moving them puts the amount on the family as credit and takes the child off this class. Check the amount first: it's filled in from what they paid on this class.</p>
  <?php if (!$p['places']): ?><p class="muted">Nobody in this class.</p><?php endif; ?>
  <div class="table-wrap">
  <table class="list">
    <?php foreach ($p['places'] as $x): ?>
    <tr>
      <td><?php if ($x['family_id']): ?><a href="/families/<?= (int) $x['family_id'] ?>"><?= e($x['family']) ?></a><?php endif; ?></td>
      <td><a href="/children/<?= (int) $x['child_id'] ?>"><?= e(trim($x['first_name'] . ' ' . $x['last_name'])) ?></a></td>
      <td class="num">Paid <?= money($x['paid']) ?></td>
      <td class="num">
        <?php if ((int) $x['moved']): ?><span class="badge good">Moved to credit</span>
        <?php else: ?>
        <form method="post" action="/credits/holding/<?= (int) $x['enrolment_id'] ?>" class="inline-form" data-confirm="Move this to <?= e($x['family']) ?>'s credit and take <?= e($x['first_name']) ?> off <?= e($p['name']) ?>?">
          <?= csrf_field() ?>
          <input name="amount" class="short" inputmode="decimal" value="<?= e(number_format((float) $x['paid'], 2, '.', '')) ?>" aria-label="Credit amount">
          <button class="small primary">Move to credit</button>
        </form>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
  </div>
</section>
<?php endforeach; ?>

<section class="card">
  <h2>Families with credit</h2>
  <?php if (!$families): ?><p class="muted">No family has credit at the moment.</p><?php endif; ?>
  <div class="table-wrap">
  <table class="list">
    <?php if ($families): ?><thead><tr><th>Family</th><th>CS Ref</th><th class="num">Credit</th><th>Last change</th></tr></thead><?php endif; ?>
    <?php $sum = 0; foreach ($families as $r): $sum += (float) $r['balance']; ?>
    <tr>
      <td><a href="/families/<?= (int) $r['id'] ?>#credit"><?= e($r['name']) ?></a></td>
      <td><?= $r['legacy_id'] ? (int) $r['legacy_id'] : '—' ?></td>
      <td class="num"><b><?= money($r['balance']) ?></b></td>
      <td class="muted small"><?= fdate($r['last_change']) ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if ($families): ?><tr><td colspan="2"><b>Total</b></td><td class="num"><b><?= money($sum) ?></b></td><td></td></tr><?php endif; ?>
  </table>
  </div>
</section>
