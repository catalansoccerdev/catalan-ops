<?php /* Buttons to move a kit order on. Needs $o and $back. */ ?>
<div class="inline-form">
<?php foreach (['ready' => 'Ready to collect', 'collected' => 'Collected'] as $to => $label): if ($o['status'] === $to || $o['status'] === 'cancelled' || ($to === 'ready' && $o['status'] === 'collected')) continue; ?>
  <form method="post" action="/kit/orders/<?= (int) $o['id'] ?>/status"><?= csrf_field() ?><input type="hidden" name="to" value="<?= $to ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
    <button class="small<?= $to === 'collected' ? ' primary' : '' ?>"><?= $label ?></button></form>
<?php endforeach; ?>
<?php if (!$o['paid'] && $o['status'] !== 'cancelled'): ?>
  <form method="post" action="/kit/orders/<?= (int) $o['id'] ?>/status"><?= csrf_field() ?><input type="hidden" name="to" value="<?= e($o['status']) ?>"><input type="hidden" name="paid" value="1"><input type="hidden" name="back" value="<?= e($back) ?>">
    <button class="small">Mark paid</button></form>
<?php endif; ?>
<?php if (in_array($o['status'], ['ordered', 'ready'], true)): ?>
  <details class="confirm"><summary class="small">Cancel</summary>
    <form method="post" action="/kit/orders/<?= (int) $o['id'] ?>/status"><?= csrf_field() ?><input type="hidden" name="to" value="cancelled"><input type="hidden" name="back" value="<?= e($back) ?>">
      <span><?= $o['stock_taken'] ? 'Cancel and put it back in stock?' : 'Cancel this order?' ?></span> <button class="danger small">Cancel order</button></form>
  </details>
<?php elseif ($o['status'] === 'cancelled'): ?>
  <form method="post" action="/kit/orders/<?= (int) $o['id'] ?>/status"><?= csrf_field() ?><input type="hidden" name="to" value="ordered"><input type="hidden" name="back" value="<?= e($back) ?>">
    <button class="small">Re-open</button></form>
<?php endif; ?>
</div>
