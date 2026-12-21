<?php require APP_ROOT . '/views/kit/_tabs.php'; ?>
<p class="hint">Orders paid on the website shop (catalansoccer.com/shop). Each one goes on the family's account by itself when the email or phone matches one family: the kit shows on their Kit tab as <b>Ready to collect</b>, with a paid invoice. Stock is taken off when the parent pays.</p>

<section class="card">
<div class="card-head"><h2>To match <span class="muted small"><?= count($unmatched) ?></span></h2></div>
<?php if (!$unmatched): ?><p class="muted">Nothing to match. Every online order is on a family's account.</p><?php endif; ?>
<?php foreach ($unmatched as $so): $items = kitshop_items($so); ?>
<div class="note" id="so<?= (int) $so['id'] ?>">
<div class="meta">Shop order #<?= (int) $so['shop_order_id'] ?> · paid <?= $so['paid_at'] ? fdate($so['paid_at']) : '' ?> · <b><?= money((float) $so['total']) ?></b></div>
<div><b><?= e($so['customer_name'] ?: 'No name') ?></b><?= $so['player_name'] ? ' · player <b>' . e($so['player_name']) . '</b>' : '' ?></div>
<div class="small"><?= e($so['email'] ?? '') ?><?= $so['phone'] ? ' · ' . e($so['phone']) : '' ?></div>
<div class="small muted"><?= e(kitshop_summary($so)) ?></div>
<form method="post" action="/kit/shop/<?= (int) $so['id'] ?>/match" class="stack gap-top"><?= csrf_field() ?>
<div class="row">
<?php if ($so['suggest']): ?>
<label>Family
<select name="family_pick"><option value="">Choose…</option>
<?php foreach ($so['suggest'] as $f): ?><option value="<?= (int) $f['id'] ?>"><?= e($f['name']) ?><?= $f['kids'] ? ' (' . e($f['kids']) . ')' : '' ?><?= $f['phone'] ? ' · ' . e($f['phone']) : '' ?></option><?php endforeach; ?>
</select></label>
<?php endif; ?>
<label><?= $so['suggest'] ? 'or family number' : 'Family number' ?><input name="family_id" inputmode="numeric" placeholder="e.g. 1234"></label>
</div>
<p class="small muted">The family number is the number in the family's Ops address, e.g. ops.catalansoccer.com/families/<b>1234</b>.</p>
<div class="row actions"><button class="primary">Put on this family's account</button></div>
</form>
</div>
<?php endforeach; ?>
</section>

<section class="card">
<div class="card-head"><h2>Online orders</h2><a class="small" href="/kit">Kit to hand out</a></div>
<div class="table-wrap">
<table class="list">
<thead><tr><th>Paid</th><th>Order</th><th>Family</th><th>Player</th><th>Items</th><th class="num">Total</th><th>Invoice</th></tr></thead>
<tbody>
<?php foreach ($recent as $so): ?>
<tr>
<td class="nowrap small"><?= $so['paid_at'] ? fdate($so['paid_at']) : '' ?></td>
<td class="nowrap">#<?= (int) $so['shop_order_id'] ?></td>
<td><?php if ($so['family_id']): ?><a href="/families/<?= (int) $so['family_id'] ?>#kit"><?= e($so['family']) ?></a><?php else: ?><span class="muted"><?= e($so['customer_name'] ?? '') ?></span><?php endif; ?></td>
<td><?= e($so['player_name'] ?? '') ?></td>
<td class="small"><?= e(kitshop_summary($so)) ?></td>
<td class="num"><?= money((float) $so['total']) ?></td>
<td><?= $so['invoice_id'] ? '<a href="/invoices/' . (int) $so['invoice_id'] . '">#' . (int) $so['invoice_id'] . '</a>' : '<span class="muted">Processing</span>' ?></td>
</tr>
<?php endforeach; ?>
<?php if (!$recent): ?><tr><td colspan="7" class="muted">No online orders yet.</td></tr><?php endif; ?>
</tbody>
</table>
</div>
</section>
