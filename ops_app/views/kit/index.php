<?php
// 19 Dec 2026 (Matt): show which class each child goes to. This term's class first; else next term's.
$kitCls = [];
$kitKids = array_values(array_unique(array_filter(array_map(fn ($o) => (int) ($o['child_id'] ?? 0), $orders))));
$kitFams = array_values(array_unique(array_filter(array_map(fn ($o) => empty($o['child_id']) ? (int) ($o['family_id'] ?? 0) : 0, $orders))));
if ($kitKids || $kitFams) {
    $kitW = [];
    if ($kitKids) {
        $kitW[] = 'e.child_id IN (' . implode(',', $kitKids) . ')';
    }
    if ($kitFams) {
        $kitW[] = 'c.family_id IN (' . implode(',', $kitFams) . ')';
    }
    $kitLbl = function (string $name, string $st): string {
        $s = trim((string) preg_replace('/\s*\(.*$/', '', $name));
        $coach = function_exists('class_name_parts') ? trim((string) (class_name_parts($name)['coach'] ?? '')) : '';
        return $s . ($coach !== '' ? ' · ' . $coach : '') . ($st === 'pending' ? ' (next term)' : '');
    };
    $kitSeen = [];
    foreach (Db::all("SELECT e.child_id, c.family_id, c.first_name, p.name, p.status FROM enrolments e
        JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id
        WHERE e.status = 'active' AND e.trial = 0 AND p.archived = 0 AND p.type = 'class' AND p.status IN ('live','pending')
          AND p.name REGEXP '^[[:space:]]*[A-Za-z]{1,3}[0-9]+[[:space:]]*[.]' AND (" . implode(' OR ', $kitW) . ")
        ORDER BY p.status = 'live' DESC, p.starts_on, p.name") as $r) {
        $cid = (int) $r['child_id'];
        if (isset($kitSeen[$cid]) && $kitSeen[$cid] !== $r['status']) {
            continue; // has a class this term: don't also list next term's
        }
        $kitSeen[$cid] = $r['status'];
        $l = $kitLbl((string) $r['name'], (string) $r['status']);
        $kitCls['c' . $cid][] = $l;
        $kitCls['f' . (int) $r['family_id']][] = $r['first_name'] . ': ' . $l;
    }
}
?>
<?php require APP_ROOT . '/views/kit/_tabs.php'; $back = '/kit' . ($status !== 'open' ? '?status=' . urlencode($status) : ''); ?>
<nav class="audiences">
  <a href="/kit" class="<?= $status === 'open' ? 'active' : '' ?>">To do <span><?= ($counts['ordered'] ?? 0) + ($counts['ready'] ?? 0) ?></span></a>
  <?php foreach (KIT_STATUSES as $k => $label): ?>
    <a href="/kit?status=<?= $k ?>" class="<?= $status === $k ? 'active' : '' ?>"><?= e($label) ?> <span><?= (int) ($counts[$k] ?? 0) ?></span></a>
  <?php endforeach; ?>
  <a href="/kit?status=all" class="<?= $status === 'all' ? 'active' : '' ?>">All</a>
</nav>
<p class="hint">Order kit from a family's page. When it's packed and waiting, mark it <b>Ready to collect</b> (that takes it out of stock); when the parent picks it up, mark it <b>Collected</b>.</p>
<div class="table-wrap">
<table class="list">
  <thead><tr><th>Ordered</th><th>Family</th><th>For</th><th>Item</th><th class="num">Qty</th><th>Status</th><th>Paid</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($orders as $o): ?>
    <tr class="<?= $o['status'] === 'cancelled' ? 'faded' : '' ?>">
      <td class="nowrap small"><?= fdate($o['created_at']) ?></td>
      <td><?php if ($o['family_id']): ?><a href="/families/<?= (int) $o['family_id'] ?>#kit"><?= e($o['family']) ?></a><?php if ($o['phone']): ?><div class="small muted"><?= e($o['phone']) ?></div><?php endif; ?><?php else: ?><a class="small" href="/kit/shop">Online shop · to match</a><?php endif; ?></td>
      <td><?= e(trim(($o['first_name'] ?? '') . ' ' . ($o['last_name'] ?? ''))) ?><?php $kitL = !empty($o['child_id']) ? ($kitCls['c' . (int) $o['child_id']] ?? []) : ($kitCls['f' . (int) ($o['family_id'] ?? 0)] ?? []); ?><?php if ($kitL): ?><div class="small muted"><?= implode('<br>', array_map('e', array_unique($kitL))) ?></div><?php elseif (!empty($o['child_id'])): ?><div class="small muted">No class</div><?php endif; ?></td>
      <td><?= e($o['product']) ?><?= ($o['source'] ?? '') === 'shop' ? ' <span class="badge">Online</span>' : '' ?><?= $o['size'] !== '' ? ' <b>' . e($o['size']) . '</b>' : '' ?><?php if ($o['note']): ?><div class="small muted"><?= e($o['note']) ?></div><?php endif; ?>
        <?php if ($o['status'] === 'ordered' && (int) $o['stock'] < (int) $o['quantity']): ?><div class="small bad-text">Only <?= (int) $o['stock'] ?> in stock</div><?php endif; ?></td>
      <td class="num"><?= (int) $o['quantity'] ?></td>
      <td><span class="badge <?= $o['status'] === 'ready' ? 'warn' : ($o['status'] === 'collected' ? 'good' : '') ?>"><?= e(KIT_STATUSES[$o['status']]) ?></span></td>
      <td><?= $o['paid'] ? '<span class="badge good">Paid</span>' : ($o['invoice_id'] ? '<a href="/invoices/' . (int) $o['invoice_id'] . '">Invoice</a>' : '<span class="muted">No</span>') ?></td>
      <td><?php require APP_ROOT . '/views/kit/_order_actions.php'; ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$orders): ?><tr><td colspan="8" class="muted">No orders here.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
