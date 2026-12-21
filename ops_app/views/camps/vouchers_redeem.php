<?php /* Use a gift voucher: check the code, then pick the child's booked camp day (10 Nov 2026). */ ?>
<div class="card-head"><h1>Use a voucher</h1><a class="btn" href="/camps/vouchers">All vouchers</a></div>

<section class="card">
  <form method="get" action="/camps/vouchers/redeem" class="row">
    <label>Voucher code<input name="code" value="<?= e($raw) ?>" required autocomplete="off" placeholder="CAT-XXXX-XX" <?= $v ? '' : 'autofocus' ?>></label>
    <button class="primary">Check code</button>
  </form>
</section>

<?php if ($raw !== '' && !$v): ?>
  <div class="flash bad">No voucher has the code <b><?= e($code) ?></b>. Check it against the voucher and try again.</div>
<?php elseif ($v): $st = gv_state($v); ?>
<section class="card">
  <h2><?= e($v['code']) ?> <?= gv_badge($st) ?></h2>
  <dl class="facts inline">
    <dt>Batch</dt><dd><?= e($v['batch']) ?><?= $v['number'] !== null ? ', no. ' . sprintf('%03d', (int) $v['number']) : '' ?></dd>
    <dt>Expires</dt><dd><?= e(gv_date($v['expires_on'])) ?: 'No expiry' ?></dd>
    <?php if ($v['given_to']): ?><dt>Given to</dt><dd><?= e($v['given_to']) ?></dd><?php endif; ?>
  </dl>

  <?php if ($st === 'redeemed'): ?>
    <p><b>Already used</b> for <?= e(trim($v['first_name'] . ' ' . $v['last_name'])) ?> on <?= e(gv_date($v['redeemed_day'], 'D j M Y')) ?><?= $v['redeemed_by_name'] ? ', by ' . e($v['redeemed_by_name']) : '' ?>. It can’t be used again.</p>
  <?php elseif ($st === 'expired'): ?>
    <p><b>Expired</b> on <?= e(gv_date($v['expires_on'])) ?>, so it can’t be used.</p>
  <?php elseif ($st === 'void'): ?>
    <p><b>Cancelled.</b> This code doesn’t work.</p>
  <?php else: ?>
    <p>This voucher is valid. Find the child’s booked camp day and use the voucher on it. If the day isn’t booked yet, book it on the camp first.</p>
    <form method="get" action="/camps/vouchers/redeem" class="filters">
      <input type="hidden" name="code" value="<?= e($v['code']) ?>">
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Child or parent name" autofocus>
      <button>Find booked days</button>
    </form>
    <?php if ($q !== ''): ?>
      <?php if (!$bookings): ?>
        <p class="muted">No booked camp days found for “<?= e($q) ?>”. Book the day on the camp first, then come back here.</p>
      <?php else: ?>
      <div class="table-wrap">
      <table class="list">
        <thead><tr><th>Day</th><th>Child</th><th>Family</th><th>Paid</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($bookings as $b): $problem = gv_booking_problem($b); ?>
          <tr>
            <td><?= e(gv_date($b['day'], 'D j M Y')) ?></td>
            <td><?= e(trim($b['first_name'] . ' ' . $b['last_name'])) ?></td>
            <td><?php if ($b['family_id']): ?><a href="/families/<?= (int) $b['family_id'] ?>/camps"><?= e((string) $b['family_name']) ?></a><?php endif; ?></td>
            <td><?= (float) $b['paid'] > 0.004 ? e(money((float) $b['paid'])) : '' ?></td>
            <td>
              <?php if ($problem !== null): ?>
                <span class="muted"><?= e($problem) ?></span>
              <?php else: ?>
                <form method="post" action="/camps/vouchers/<?= (int) $v['id'] ?>/redeem" class="inline-form"><?= csrf_field() ?>
                  <input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
                  <button class="primary small">Use voucher on this day</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <p class="muted">If a day has already been paid, using the voucher makes it free, so add that money to their camp account or refund it.</p>
      <?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>
  <p><a href="/camps/vouchers/<?= (int) $v['id'] ?>">Voucher details</a></p>
</section>
<?php endif; ?>
