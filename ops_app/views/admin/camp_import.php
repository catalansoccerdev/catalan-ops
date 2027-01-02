<p class="crumbs"><a href="/camps">Camps</a></p>
<h1>Copy camps from the Camp CRM</h1>
<p><a class="btn" href="/admin/camp-check">Camp cross-check: compare the Camp CRM with Ops</a></p>
<p class="hint">Copies everything from the old Camp CRM (_team) into Ops: camps and weeks, parents, children, every day booking, payments history, credit balances, cancellations and vouchers. Parents are matched to existing Ops families by email or mobile, and children by first name, so nobody is doubled up. You can run it again at any time to bring Ops up to date. It updates what's already copied and adds anything new.</p>
<?php if ($error): ?><p class="card bad-text">Can't reach the Camp CRM database: <?= e($error) ?></p><?php endif; ?>

<div class="card dash-figures">
  <div><b><?= number_format($counts['ops_camps']) ?> / <?= number_format($counts['old_camps'] ?? 0) ?></b><span>camps copied</span></div>
  <div><b><?= number_format($counts['ops_camp_customer_map']) ?> / <?= number_format($counts['old_customers'] ?? 0) ?></b><span>parents</span></div>
  <div><b><?= number_format($counts['ops_camp_player_map']) ?> / <?= number_format($counts['old_players'] ?? 0) ?></b><span>children</span></div>
  <div><b><?= number_format($counts['ops_camp_bookings']) ?> / <?= number_format($counts['old_camps_bookings'] ?? 0) ?></b><span>bookings</span></div>
  <div><b><?= number_format($counts['ops_camp_ledger']) ?> / <?= number_format($counts['old_ledger'] ?? 0) ?></b><span>payment records</span></div>
</div>
<?php if ($last): ?><p class="small muted">Last full copy: <?= e(fdate($last['created_at'], 'j M Y H:i')) ?></p><?php endif; ?>

<?php /* 2 Jan 2027: a new camp set up in the Camp CRM only needs step 1. The full copy also re-adds camp-only customers deleted in Ops (3 Nov 2026). */ ?>
<form method="post" action="/admin/camp-import/run" class="card stack" data-camp-sync>
  <?= csrf_field() ?>
  <h2>New camp set up in the Camp CRM?</h2>
  <p class="small">Copy just the camps, their weeks, closed days, prices and day settings. Parents, children, bookings and payments are left alone.</p>
  <ol class="small"><li data-step="setup"><?= e($steps['setup']) ?> <span class="muted" data-status></span></li></ol>
  <div class="row actions"><button class="primary">Copy camps and dates only</button></div>
</form>

<form method="post" action="/admin/camp-import/run" class="card stack" data-camp-sync>
  <?= csrf_field() ?>
  <h2>Full copy</h2>
  <p class="small muted">Everything, including parents and bookings. It also brings back camp-only customers that were deleted in Ops (633 on 3 Nov 2026), because the Camp CRM still has them.</p>
  <ol class="small">
    <?php foreach ($steps as $k => $label): ?><li data-step="<?= e($k) ?>"><?= e($label) ?> <span class="muted" data-status></span></li><?php endforeach; ?>
  </ol>
  <div class="row actions"><button class="primary">Copy / update from the Camp CRM</button></div>
  <p class="small muted">Takes a minute or two. Keep this page open until every step says done.</p>
</form>
