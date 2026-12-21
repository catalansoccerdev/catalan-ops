<div class="card-head"><h1>Invoices</h1><?php if ($finance): ?><a class="btn primary" href="/invoices/bulk-pay">Bulk payments (DD day)</a><?php endif; ?><?php if (function_exists('dd_export_allowed') && dd_export_allowed()): ?> <a class="btn" href="/invoices/dd-export">DD upload file</a><?php endif; ?></div>
<p class="muted">To raise a new invoice, open the family and click <b>+ New invoice</b>.</p>
<?php $keep = array_filter(['q' => $q, 'method' => $method, 'ptype' => $ptype ?? '']); ?>
<nav class="audiences">
  <?php if ($finance): ?><a href="<?= e(url('/invoices', $keep)) ?>" class="<?= $status === '' ? 'active' : '' ?>">All <span><?= number_format($allCount) ?></span></a><?php endif; ?>
  <?php foreach (INVOICE_STATUSES as $k => $l): if (!$finance && !in_array($k, ['not_paid', 'part_paid'], true)) continue; ?>
    <a href="<?= e(url('/invoices', $keep + ['status' => $k])) ?>" class="<?= $status === $k ? 'active' : '' ?> inv-<?= $k ?>"><?= e($l) ?><?= $k === 'paid' && !$allYears ? ' ' . e($year) : '' ?> <span><?= number_format($statusCounts[$k]) ?></span></a>
  <?php endforeach; ?>
</nav>
<?php if (!empty($payTypes)): $pkeep = array_filter(['q' => $q, 'method' => $method, 'status' => $status, 'all_years' => $allYears ? 1 : null]); ?>
<nav class="audiences paytypes"><span class="muted small">Pays by</span>
  <a href="<?= e(url('/invoices', $pkeep)) ?>" class="<?= $ptype === '' ? 'active' : '' ?>">Any</a>
  <?php foreach ($payTypes as $k => [$l, $sql]): ?>
    <a href="<?= e(url('/invoices', $pkeep + ['ptype' => $k])) ?>" class="<?= $ptype === $k ? 'active' : '' ?>"><?= e($l) ?> <span><?= number_format($ptypeCounts[$k] ?? 0) ?></span></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
<?php if ($status === 'paid'): ?>
  <p class="muted"><?php if ($allYears): ?>Showing paid invoices from every year. <a href="<?= e(url('/invoices', $keep + ['status' => 'paid'])) ?>">Just <?= e($year) ?></a>
  <?php else: ?>Showing paid invoices issued in <?= e($year) ?>. <a href="<?= e(url('/invoices', $keep + ['status' => 'paid', 'all_years' => 1])) ?>">Show all years</a><?php endif; ?></p>
<?php endif; ?>
<form method="get" class="filters">
  <?php if ($allYears && $status === 'paid'): ?><input type="hidden" name="all_years" value="1"><?php endif; ?>
  <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
  <?php if (($ptype ?? '') !== ''): ?><input type="hidden" name="ptype" value="<?= e($ptype) ?>"><?php endif; ?>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search family, class or notes">
  <select name="method"><option value="">Any method</option>
    <?php foreach (PAY_METHODS as $k => $l): ?><option value="<?= $k ?>" <?= $method === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
  <button>Filter</button>
</form>
<?php $cs = card_sched_for($rows); ?>
<div class="table-wrap">
<table class="list">
  <thead><tr><th>#</th><th class="nowrap">Issued</th><th>Family</th><th>For</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Owed</th><th>Status</th><th>Method</th></tr></thead>
  <?php foreach ($rows as $r): $owed = $r['status'] === 'void' ? 0 : (float) $r['total'] - (float) $r['paid_amount']; ?>
    <tr>
      <td><a href="/invoices/<?= (int) $r['id'] ?>"><?= (int) $r['id'] ?></a></td>
      <td class="nowrap"><?= fdate($r['issued_on']) ?></td>
      <td><?php if ($r['family_id']): ?><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family']) ?></a><?php endif; ?></td>
      <td><a href="/invoices/<?= (int) $r['id'] ?>"><?= e($r['what'] ?: 'Invoice') ?></a></td>
      <td class="num"><?= money($r['total']) ?></td>
      <td class="num"><?= money($r['paid_amount']) ?></td>
      <td class="num"><?= $owed > 0.005 ? '<b>' . money($owed) . '</b>' : '—' ?></td>
      <td><?= status_badge($r['status']) ?><?= card_sched_badge($cs[(int) $r['id']] ?? null, $r['status']) ?>
<?php if (in_array($r['status'], ['not_paid', 'part_paid'], true)): $csOn = $cs[(int) $r['id']]['on'] ?? null; ?>
<details class="cs-set"><summary class="small">💳 <?= $csOn ? 'Change date' : 'Schedule card' ?></summary>
<form method="post" action="/invoices/<?= (int) $r['id'] ?>/card-schedule" class="inline-form"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '/invoices') ?>">
<input type="date" name="pay_on" value="<?= e($csOn ?? '') ?>" aria-label="Card payment date"> <button class="small">Save</button>
<?php if ($csOn): ?><button class="small" name="clear" value="1">Remove</button><?php endif; ?></form></details>
<?php endif; ?></td>
      <td><?= e(method_label($r['method'])) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="9" class="muted">No invoices match.</td></tr><?php endif; ?>
</table>
</div>
<?= pager_links($total, $per, $page, '/invoices', array_filter(['q' => $q, 'status' => $status, 'method' => $method, 'all_years' => $allYears && $status === 'paid' ? 1 : null])) ?>