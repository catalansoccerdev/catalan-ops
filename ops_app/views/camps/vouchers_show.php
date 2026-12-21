<?php /* One gift voucher (10 Nov 2026). */ ?>
<div class="card-head"><h1>Voucher <?= e($v['code']) ?></h1><a class="btn" href="/camps/vouchers">All vouchers</a></div>

<section class="card">
  <p><?= gv_badge($state) ?></p>
  <dl class="facts inline">
    <dt>Batch</dt><dd><?= e($v['batch']) ?><?= $v['number'] !== null ? ', no. ' . sprintf('%03d', (int) $v['number']) : '' ?></dd>
    <dt>Expires</dt><dd><?= e(gv_date($v['expires_on'])) ?: 'No expiry' ?></dd>
    <dt>Made</dt><dd><?= e(gv_date($v['created_at'])) ?><?= $v['created_by_name'] ? ' by ' . e($v['created_by_name']) : '' ?></dd>
    <?php if ($state === 'redeemed'): ?>
      <dt>Used for</dt><dd><?= e(trim($v['first_name'] . ' ' . $v['last_name'])) ?>, <?= e(gv_date($v['redeemed_day'], 'D j M Y')) ?><?php if ($v['family_id']): ?> (<a href="/families/<?= (int) $v['family_id'] ?>/camps"><?= e((string) $v['family_name']) ?></a>)<?php endif; ?></dd>
      <dt>Used</dt><dd><?= e(gv_date($v['redeemed_at'], 'j M Y, H:i')) ?><?= $v['redeemed_by_name'] ? ' by ' . e($v['redeemed_by_name']) : '' ?></dd>
    <?php endif; ?>
  </dl>
  <?php if ($state === 'unused'): ?>
    <p><a class="btn primary" href="<?= e(gv_link('/camps/vouchers/redeem', ['code' => $v['code']])) ?>">Use this voucher</a></p>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Send this voucher</h2>
  <p class="row"><a class="btn" href="/camps/vouchers/<?= (int) $v['id'] ?>/pdf" target="_blank" rel="noopener">View PDF</a> <a class="btn" href="/camps/vouchers/<?= (int) $v['id'] ?>/pdf?dl=1">Download PDF</a></p>
  <?php if ($state === 'unused'): ?>
  <form method="post" action="/camps/vouchers/<?= (int) $v['id'] ?>/email" class="row"><?= csrf_field() ?>
    <label>Their name<input name="name" maxlength="80" placeholder="e.g. Jane"></label>
    <label>Email address<input type="email" name="email" required></label>
    <label class="grow">Message (optional)<input name="message" maxlength="1000" placeholder="e.g. Congratulations on winning the raffle!"></label>
    <button class="primary">Email to customer</button>
  </form>
  <p class="hint">Sends the voucher as a PDF, with their code and how to book. It comes from bookings@catalansoccer.com and replies go to inbox@. Who it went to is filled in below.</p>
  <?php else: ?>
  <p class="muted">This voucher is <?= e(strtolower(GV_STATES[$state] ?? $state)) ?>, so it can’t be emailed.</p>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Who it was given to</h2>
  <form method="post" action="/camps/vouchers/<?= (int) $v['id'] ?>" class="row"><?= csrf_field() ?>
    <label>Given to<input name="given_to" maxlength="160" value="<?= e((string) $v['given_to']) ?>" placeholder="e.g. Raffle prize, a junior club"></label>
    <label>Given on<input type="date" name="given_on" value="<?= e((string) $v['given_on']) ?>"></label>
    <label>Notes<input name="notes" maxlength="500" value="<?= e((string) $v['notes']) ?>"></label>
    <?php if (Auth::isAdmin()): ?><label>Expires<input type="date" name="expires_on" value="<?= e((string) $v['expires_on']) ?>"></label><?php endif; ?>
    <button class="primary">Save</button>
  </form>
</section>

<?php if (Auth::isAdmin()): ?>
<section class="card">
  <h2>Fix a mistake</h2>
  <?php if ($state === 'redeemed'): ?>
    <p class="muted">Used on the wrong day or by mistake? Putting it back makes that camp day chargeable again and lets the code be used.</p>
    <form method="post" action="/camps/vouchers/<?= (int) $v['id'] ?>/undo" class="inline-form"><?= csrf_field() ?>
      <button class="danger">Put the voucher back</button>
    </form>
  <?php elseif ($v['status'] === 'void'): ?>
    <form method="post" action="/camps/vouchers/<?= (int) $v['id'] ?>/cancel" class="inline-form"><?= csrf_field() ?>
      <button>Restore this voucher</button>
    </form>
  <?php else: ?>
    <p class="muted">Lost, or given out by mistake? Cancelling stops the code working.</p>
    <form method="post" action="/camps/vouchers/<?= (int) $v['id'] ?>/cancel" class="inline-form"><?= csrf_field() ?>
      <button class="danger">Cancel this voucher</button>
    </form>
  <?php endif; ?>
</section>
<?php endif; ?>
