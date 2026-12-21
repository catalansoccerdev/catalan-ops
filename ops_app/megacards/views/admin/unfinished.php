<?php
/** @var array $rows @var array $stats @var bool $finance @var bool $open @var string $stripeMode */
$ago = function (string $dt): string {
    $m = max(0, (int)floor((time() - strtotime($dt)) / 60));
    if ($m < 60) {
        return $m <= 1 ? 'just now' : $m . ' min ago';
    }
    $h = intdiv($m, 60);
    if ($h < 24) {
        return $h . ' hour' . ($h === 1 ? '' : 's') . ' ago';
    }
    $d = intdiv($h, 24);
    return $d . ' day' . ($d === 1 ? '' : 's') . ' ago';
};
?>
<div class="mca-head">
  <h1>Unfinished checkouts</h1>
  <p class="mca-chip <?= $open ? 'mca-chip-green' : 'mca-chip-red' ?>"><?= $open ? 'Shop open' : 'Shop closed' ?></p>
</div>
<p class="mca-lede">Families who filled in their details and went to the payment page but didn't pay. Anyone who has paid since for the same child is left out. Families who picked cards but never typed their details aren't recorded, so they can't show here.</p>

<div class="mca-stats">
  <div class="mca-stat"><span class="mca-stat-n"><?= (int)$stats['families'] ?></span><span class="mca-label">FAMILIES</span></div>
  <div class="mca-stat"><span class="mca-stat-n"><?= (int)$stats['cards'] ?></span><span class="mca-label">CARDS IN THEIR BASKETS</span></div>
  <?php if ($finance): ?><div class="mca-stat mca-stat-sun"><span class="mca-stat-n"><?= e(mc_money($stats['value'])) ?></span><span class="mca-label">NOT YET PAID</span></div><?php endif; ?>
  <div class="mca-stat"><span class="mca-stat-n"><?= (int)$stats['reminded'] ?></span><span class="mca-label">REMINDED</span></div>
</div>

<div class="mca-bar">
  <?php if ($stripeMode !== 'none' && $rows): ?>
  <form method="post">
    <?= mc_csrf_field() ?><input type="hidden" name="do" value="unfinished_check">
    <button class="mca-btn mca-btn-white" type="submit">Check them all with Stripe</button>
  </form>
  <span class="mca-muted mca-small">Catches anyone who paid but closed the window before coming back to the shop.</span>
  <?php endif; ?>
  <?php if ($rows): ?><a class="mca-btn mca-btn-white mca-push" href="?p=csv&amp;list=unfinished">Download CSV</a><?php endif; ?>
</div>

<?php if (!$open && $rows): ?>
  <p class="mca-flash mca-flash-info">The shop is closed, so reminders are switched off. Their payment links won't work until it opens again.</p>
<?php endif; ?>

<?php if (!$rows): ?>
  <p class="mca-empty">No unfinished checkouts. Everyone who went to the payment page has paid.</p>
<?php else: ?>
<div class="mca-card mca-flush">
  <div class="mca-table-wrap">
    <table class="mca-table">
      <thead><tr>
        <th scope="col">Started</th><th scope="col">Child and class</th><th scope="col">Parent</th><th scope="col">Cards</th>
        <?php if ($finance): ?><th scope="col" class="mca-num">Total</th><?php endif; ?><th scope="col">What happened</th><th scope="col">Reminder</th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $o): $oid = (int)$o['id']; ?>
        <tr id="u-<?= $oid ?>">
          <td class="mca-nowrap"><a class="mca-strong" href="?p=order&amp;id=<?= $oid ?>"><?= e($o['ref']) ?></a><br><span class="mca-muted"><?= e(mc_date($o['created_at'])) ?></span><br><span class="mca-muted mca-small"><?= e($ago($o['created_at'])) ?></span></td>
          <td><span class="mca-strong"><?= e($o['child_name']) ?></span><br><span class="mca-muted"><?= e($o['class_text'] ?: 'Class not given') ?></span></td>
          <td><?= e($o['parent_name']) ?><br><a class="mca-muted" href="mailto:<?= e($o['email']) ?>"><?= e($o['email']) ?></a><?php if ($o['phone']): ?><br><a class="mca-muted" href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string)$o['phone'])) ?>"><?= e($o['phone']) ?></a><?php endif; ?></td>
          <td><?= e((string)$o['items_text']) ?> <span class="mca-muted">(<?= (int)$o['card_count'] ?>)</span></td>
          <?php if ($finance): ?><td class="mca-num"><?= e(mc_money((int)$o['total_pence'])) ?></td><?php endif; ?>
          <td>
            <span class="mca-status mca-status-<?= $o['status'] === 'cancelled' ? 'cancelled' : 'awaiting_payment' ?>"><?= $o['in_progress'] ? 'On the payment page' : ($o['status'] === 'cancelled' ? 'Pressed back' : 'Closed the payment page') ?></span>
            <?php if ($o['attempts'] > 1): ?><br><span class="mca-muted mca-small">Tried <?= (int)$o['attempts'] ?> times</span><?php endif; ?>
            <?php if ($o['other_paid']): ?><br><span class="mca-muted mca-small">Has paid for another child (<?= e(implode(', ', $o['other_paid'])) ?>)</span><?php endif; ?>
          </td>
          <td class="mca-remind">
            <?php if ($o['last_reminded']): ?><span class="mca-chip mca-chip-green">Sent <?= e(mc_date($o['last_reminded'])) ?></span><?php endif; ?>
            <?php if ($o['in_progress']): ?>
              <span class="mca-muted mca-small">Started under an hour ago. They may still be paying.</span>
            <?php elseif (!$open): ?>
              <span class="mca-muted mca-small">Shop closed</span>
            <?php else: ?>
              <form method="post" class="mca-stack">
                <?= mc_csrf_field() ?><input type="hidden" name="do" value="unfinished_remind"><input type="hidden" name="id" value="<?= $oid ?>">
                <button class="mca-btn mca-btn-white mca-btn-sm" type="button" data-confirm="rm<?= $oid ?>" aria-controls="rm<?= $oid ?>"><?= $o['last_reminded'] ? 'Send again' : 'Email a reminder' ?></button>
                <button class="mca-btn mca-btn-red mca-btn-sm" id="rm<?= $oid ?>" type="submit" hidden>Yes, email <?= e(explode(' ', trim((string)$o['parent_name']))[0] ?: 'them') ?></button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<p class="mca-muted mca-small">The reminder lists their cards and total, with a link that opens the payment page for exactly those cards. It is sent from the office email, and replies come back to it. To take a family off this list (say they've told you they don't want the cards), open the order and set it to Cancelled.</p>
<?php endif; ?>
