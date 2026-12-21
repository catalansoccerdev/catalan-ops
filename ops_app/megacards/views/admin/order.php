<?php
/** @var array $order @var bool $finance @var string $stripeMode */
$o = $order;
$id = (int)$o['id'];
?>
<p><a href="?p=orders">← All orders</a></p>
<div class="mca-head">
  <h1>Order <?= e($o['ref']) ?></h1>
  <span class="mca-status mca-status-<?= e($o['status']) ?>"><?= e(MC_STATUSES[$o['status']] ?? $o['status']) ?></span>
</div>

<div class="mca-cols">
  <div class="mca-card">
    <h2>Cards</h2>
    <ul class="mca-items">
      <?php foreach ($o['items'] as $it): ?>
        <li>
          <?php if (!empty($it['image'])): ?><img src="?p=img&amp;f=<?= e(rawurlencode(mc_thumb($it['image']))) ?>" alt="" width="48" height="65"><?php else: ?><span class="mca-noimg" aria-hidden="true"></span><?php endif; ?>
          <span class="mca-grow"><span class="mca-strong"><?= e($it['card_name']) ?></span><br><span class="mca-muted"><?= e(trim(($it['card_subtitle'] ?? '') . (($it['card_subtitle'] ?? '') !== '' && ($it['section_name'] ?? '') !== '' ? ' · ' : '') . ($it['section_name'] ?? ''))) ?></span></span>
          <span class="mca-strong">×<?= (int)$it['qty'] ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
    <p class="mca-total"><span class="mca-label"><?= (int)$o['card_count'] ?> CARDS</span><?php if ($finance): ?><span class="mca-stat-n"><?= e(mc_money((int)$o['total_pence'])) ?></span><?php endif; ?></p>
  </div>

  <div class="mca-card">
    <h2>Family</h2>
    <dl class="mca-dl">
      <dt>Child</dt><dd><?= e($o['child_name']) ?></dd>
      <dt>Class</dt><dd><?= e($o['class_text'] ?: 'Not given') ?></dd>
      <dt>Give cards to</dt><dd><?= $o['handover'] === 'parent' ? 'Parent at pick-up (keep it a surprise)' : 'The child, at the end of class' ?></dd>
      <dt>Parent</dt><dd><?= e($o['parent_name']) ?></dd>
      <dt>Email</dt><dd><a href="mailto:<?= e($o['email']) ?>"><?= e($o['email']) ?></a></dd>
      <dt>Mobile</dt><dd><?= $o['phone'] ? '<a href="tel:' . e(preg_replace('/[^0-9+]/', '', $o['phone'])) . '">' . str_replace(' ', '&nbsp;', e($o['phone'])) . '</a>' : 'Not given' ?></dd>
      <dt>Placed</dt><dd><?= e(mc_date($o['created_at'], 'D j M Y, H:i')) ?></dd>
      <?php if ($o['paid_at']): ?><dt>Paid</dt><dd><?= e(mc_date($o['paid_at'], 'D j M Y, H:i')) ?></dd><?php endif; ?>
      <?php if ($o['printed_at']): ?><dt>Printed</dt><dd><?= e(mc_date($o['printed_at'], 'D j M Y, H:i')) ?></dd><?php endif; ?>
      <?php if ($o['collected_at']): ?><dt>Handed out</dt><dd><?= e(mc_date($o['collected_at'], 'D j M Y, H:i')) ?></dd><?php endif; ?>
      <?php if (!empty($o['reminded_at'])): ?><dt>Reminder</dt><dd>Emailed <?= e(mc_date($o['reminded_at'], 'D j M Y, H:i')) ?><?= (int)$o['reminder_count'] > 1 ? ' (' . (int)$o['reminder_count'] . ' times)' : '' ?></dd><?php endif; ?>
    </dl>
    <?php if (mc_resumable($o)): ?>
    <div class="mca-stack">
      <label for="paylink">Payment link for this order</label>
      <input id="paylink" type="text" value="<?= e(mc_pay_link($o)) ?>" readonly>
      <span class="mca-hint">Send this to the parent (by WhatsApp, say) and it opens the payment page for these cards. Reminders from Unfinished checkouts include it.</span>
    </div>
    <?php endif; ?>
  </div>
</div>

<div class="mca-cols">
  <div class="mca-card">
    <h2>Status</h2>
    <?php if ($o['status'] === 'awaiting_payment' && $o['stripe_session_id'] && $stripeMode !== 'none'): ?>
    <form method="post" class="mca-row">
      <?= mc_csrf_field() ?><input type="hidden" name="do" value="order_check"><input type="hidden" name="id" value="<?= $id ?>">
      <button class="mca-btn mca-btn-white" type="submit">Check payment with Stripe</button>
      <span class="mca-muted">Use this if a parent says they paid but the order still shows as awaiting.</span>
    </form>
    <?php endif; ?>
    <form method="post" class="mca-stack">
      <?= mc_csrf_field() ?><input type="hidden" name="do" value="order_status"><input type="hidden" name="id" value="<?= $id ?>">
      <label for="st">Change status</label>
      <div class="mca-row">
        <select id="st" name="status">
          <?php foreach (MC_STATUSES as $k => $label): ?><option value="<?= $k ?>"<?= $o['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
        <button class="mca-btn mca-btn-red" type="submit">Save status</button>
      </div>
      <?php if ($o['status'] === 'awaiting_payment'): ?>
      <label class="mca-check"><input type="checkbox" name="send_email" value="1" checked> If marking paid, email the parent a confirmation</label>
      <?php endif; ?>
    </form>
  </div>
  <div class="mca-card">
    <h2>Note for staff</h2>
    <form method="post" class="mca-stack">
      <?= mc_csrf_field() ?><input type="hidden" name="do" value="order_note"><input type="hidden" name="id" value="<?= $id ?>">
      <label class="mca-sr" for="note">Note</label>
      <textarea id="note" name="note" rows="4" placeholder="e.g. Mum collecting on Thursday instead"><?= e($o['staff_note'] ?? '') ?></textarea>
      <div><button class="mca-btn mca-btn-white" type="submit">Save note</button></div>
    </form>
    <?php if ($o['stripe_payment_intent']): ?><p class="mca-muted mca-small">Stripe payment: <?= e($o['stripe_payment_intent']) ?></p><?php endif; ?>
  </div>
</div>
