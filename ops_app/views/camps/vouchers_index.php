<?php /* Gift vouchers list (10 Nov 2026). */ ?>
<div class="card-head"><h1>Gift vouchers</h1><a class="btn" href="/camps">Back to camps</a></div>
<p class="muted">Free camp day vouchers. Each code works once: using it makes one booked camp day free. Early Kick-Off and Extra Time are still charged.</p>

<section class="card">
  <h2>Use a voucher</h2>
  <form method="get" action="/camps/vouchers/redeem" class="row">
    <label>Voucher code<input name="code" required autocomplete="off" placeholder="CAT-XXXX-XX"></label>
    <button class="primary">Check code</button>
  </form>
</section>

<?php $keep = array_filter(['batch' => $batch, 'q' => $q], fn ($x) => $x !== ''); ?>
<nav class="audiences">
  <a href="<?= e(gv_link('/camps/vouchers', $keep)) ?>" class="<?= $state === '' ? 'active' : '' ?>">All <span><?= (int) ($counts['total'] ?? 0) ?></span></a>
  <?php foreach (GV_STATES as $k => $l): ?>
    <a href="<?= e(gv_link('/camps/vouchers', $keep + ['state' => $k])) ?>" class="<?= $state === $k ? 'active' : '' ?>"><?= e($l) ?> <span><?= (int) ($counts[$k] ?? 0) ?></span></a>
  <?php endforeach; ?>
</nav>

<form method="get" action="/camps/vouchers" class="filters">
  <?php if ($state !== ''): ?><input type="hidden" name="state" value="<?= e($state) ?>"><?php endif; ?>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search code, child, parent or who it was given to">
  <select name="batch"><option value="">All batches</option>
    <?php foreach ($batches as $b): ?><option value="<?= e($b['batch']) ?>" <?= $batch === $b['batch'] ? 'selected' : '' ?>><?= e($b['batch']) ?> (<?= (int) $b['n'] ?>)</option><?php endforeach; ?>
  </select>
  <button>Filter</button>
  <a class="btn" href="<?= e(gv_link('/camps/vouchers/export', ['batch' => $batch])) ?>">Download codes (CSV)</a>
</form>

<div class="table-wrap">
<table class="list">
  <thead><tr><th>No.</th><th>Code</th><th>Status</th><th>Given to</th><th>Used for</th><th>Batch</th><th>Expires</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $v): $st = gv_state($v); ?>
    <tr>
      <td><?= $v['number'] !== null ? sprintf('%03d', (int) $v['number']) : '' ?></td>
      <td><a href="/camps/vouchers/<?= (int) $v['id'] ?>"><b><?= e($v['code']) ?></b></a> <a class="small muted" href="/camps/vouchers/<?= (int) $v['id'] ?>/pdf" target="_blank" rel="noopener">PDF</a></td>
      <td><?= gv_badge($st) ?></td>
      <td><?= e((string) $v['given_to']) ?></td>
      <td><?php if ($st === 'redeemed'): ?><?= e(trim($v['first_name'] . ' ' . $v['last_name'])) ?>, <?= e(gv_date($v['redeemed_day'], 'D j M Y')) ?><?php endif; ?></td>
      <td><?= e($v['batch']) ?></td>
      <td><?= e(gv_date($v['expires_on'])) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="7" class="muted">No vouchers match.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>

<?php if (Auth::isAdmin()): ?>
<section class="card">
  <h2>Make a new batch</h2>
  <p class="muted">Makes new codes. Download them afterwards to have the vouchers printed.</p>
  <form method="post" action="/camps/vouchers/batch" class="row"><?= csrf_field() ?>
    <label>How many<input type="number" name="count" min="1" max="200" value="10" required></label>
    <label>Batch name<input name="batch" maxlength="80" required placeholder="e.g. Christmas raffle 2026"></label>
    <label>Expires<input type="date" name="expires_on" required value="<?= e(date('Y-m-d', strtotime('+1 year'))) ?>"></label>
    <button class="primary">Make codes</button>
  </form>
</section>
<?php endif; ?>
