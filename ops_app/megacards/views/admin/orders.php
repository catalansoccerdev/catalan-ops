<?php
/** @var array $orders @var array $counts @var array $stats @var string $status @var string $q @var bool $finance @var bool $open @var array $settings @var int $unfinished */
$back = '?p=orders' . ($status !== '' ? '&status=' . rawurlencode($status) : '') . ($q !== '' ? '&q=' . rawurlencode($q) : '');
$all = array_sum($counts);
?>
<div class="mca-head">
  <h1>Orders</h1>
  <p class="mca-chip <?= $open ? 'mca-chip-green' : 'mca-chip-red' ?>"><?= $open ? 'Shop open' : 'Shop closed' ?><?= $open && $settings['deadline_label'] !== '' ? ' until ' . e($settings['deadline_label']) : '' ?></p>
</div>

<div class="mca-stats">
  <div class="mca-stat"><span class="mca-stat-n"><?= (int)$stats['orders'] ?></span><span class="mca-label">PAID ORDERS</span></div>
  <div class="mca-stat"><span class="mca-stat-n"><?= (int)$stats['cards'] ?></span><span class="mca-label">CARDS SOLD</span></div>
  <div class="mca-stat mca-stat-sun"><span class="mca-stat-n"><?= (int)$stats['to_print'] ?></span><span class="mca-label">CARDS TO PRINT</span></div>
  <?php if ($finance): ?><div class="mca-stat"><span class="mca-stat-n"><?= e(mc_money($stats['revenue'])) ?></span><span class="mca-label">TAKEN</span></div><?php endif; ?>
</div>
<?php if (!empty($unfinished)): ?>
<p class="mca-note"><?= (int)$unfinished ?> <?= (int)$unfinished === 1 ? 'family went' : 'families went' ?> to the payment page but didn't pay. <a href="?p=unfinished">See unfinished checkouts →</a></p>
<?php endif; ?>

<div class="mca-bar">
  <nav class="mca-pills" aria-label="Filter by status">
    <a href="?p=orders"<?= $status === '' ? ' aria-current="true"' : '' ?>>All <span><?= $all ?></span></a>
    <?php foreach (MC_STATUSES as $k => $label): ?>
      <a href="?p=orders&amp;status=<?= $k ?>"<?= $status === $k ? ' aria-current="true"' : '' ?>><?= e($label) ?> <span><?= (int)$counts[$k] ?></span></a>
    <?php endforeach; ?>
  </nav>
  <form class="mca-search" method="get" role="search">
    <input type="hidden" name="p" value="orders">
    <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
    <label class="mca-sr" for="q">Search orders</label>
    <input id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="Name, order or class">
    <button class="mca-btn mca-btn-white" type="submit">Search</button>
  </form>
  <a class="mca-btn mca-btn-white" href="?p=csv">Download CSV</a>
</div>

<?php if (!$orders): ?>
  <p class="mca-empty"><?= $q !== '' ? 'No orders match that search.' : 'No orders here yet.' ?></p>
<?php else: ?>
<form method="post" class="mca-card mca-flush">
  <?= mc_csrf_field() ?>
  <input type="hidden" name="do" value="status_bulk">
  <input type="hidden" name="back" value="<?= e($back) ?>">
  <div class="mca-table-wrap">
    <table class="mca-table">
      <thead><tr>
        <th scope="col"><label class="mca-sr" for="all">Select all</label><input id="all" type="checkbox" data-check-all></th>
        <th scope="col">Order</th><th scope="col">Placed</th><th scope="col">Child and class</th><th scope="col">Parent</th>
        <th scope="col">Cards</th><?php if ($finance): ?><th scope="col" class="mca-num">Total</th><?php endif; ?><th scope="col">Give to</th><th scope="col">Status</th>
      </tr></thead>
      <tbody>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td><label class="mca-sr" for="o<?= (int)$o['id'] ?>">Select <?= e($o['ref']) ?></label><input id="o<?= (int)$o['id'] ?>" type="checkbox" name="ids[]" value="<?= (int)$o['id'] ?>" data-check></td>
          <td><a class="mca-strong" href="?p=order&amp;id=<?= (int)$o['id'] ?>"><?= e($o['ref']) ?></a></td>
          <td class="mca-nowrap"><?= e(mc_date($o['created_at'])) ?></td>
          <td><span class="mca-strong"><?= e($o['child_name']) ?></span><br><span class="mca-muted"><?= e($o['class_text'] ?: 'Class not given') ?></span></td>
          <td><?= e($o['parent_name']) ?><br><a class="mca-muted" href="mailto:<?= e($o['email']) ?>"><?= e($o['email']) ?></a></td>
          <td><?= e($o['items_text']) ?> <span class="mca-muted">(<?= (int)$o['card_count'] ?>)</span></td>
          <?php if ($finance): ?><td class="mca-num"><?= e(mc_money((int)$o['total_pence'])) ?></td><?php endif; ?>
          <td><?= $o['handover'] === 'parent' ? 'Parent (surprise)' : 'Child' ?></td>
          <td><span class="mca-status mca-status-<?= e($o['status']) ?>"><?= e(MC_STATUSES[$o['status']] ?? $o['status']) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="mca-bulk">
    <label for="bulk-status">Mark ticked orders as</label>
    <select id="bulk-status" name="status">
      <?php foreach (MC_STATUSES as $k => $label): ?><option value="<?= $k ?>"><?= e($label) ?></option><?php endforeach; ?>
    </select>
    <button class="mca-btn mca-btn-red" type="submit">Update</button>
  </div>
</form>
<?php endif; ?>
