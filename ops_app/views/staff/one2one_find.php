<?php /* Book a free 1-1 slot: find the customer first (6 Nov 2026). */ ?>
<h1>Book a 1-1</h1>
<?php if ((int) input('req', 0) > 0): ?><div class="flash">Approving a coach's 1-1 request: find the customer's account (or add them as a new customer first), then book it.</div><?php endif; ?>
<?php if ($slot): ?>
  <p><b><?= e($slot['staff_name']) ?></b> · <?= e($date ? fdate($date, 'l j F') : O2O_DAYS[(int) $slot['dow']]) ?> · <?= e(o2o_hours($slot['start_time'], $slot['end_time'])) ?> · <?= money($slot['price']) ?></p>
<?php endif; ?>
<?php if ($date !== '' && $date < date('Y-m-d')): ?>
  <div class="flash warn">This date has passed, so you're adding a 1-1 that has already happened. Its invoice and the coach's pay will be dated <?= e(fdate($date, 'j F')) ?>.</div>
<?php endif; ?>
<section class="card">
  <h2>Which customer?</h2>
  <form method="get" action="/one2one/book" class="row">
    <input type="hidden" name="slot" value="<?= (int) ($slot['id'] ?? 0) ?>"><input type="hidden" name="req" value="<?= (int) input('req', 0) ?>"><input type="hidden" name="date" value="<?= e($date) ?>">
    <input name="q" value="<?= e($q) ?>" placeholder="Parent or child name, CS number, email or phone" autofocus size="40" aria-label="Search">
    <button class="primary">Find</button>
  </form>
  <?php if ($q !== '' && !$results): ?><p class="muted">No customers found for "<?= e($q) ?>".</p><?php endif; ?>
  <?php if ($results): ?>
    <div class="table-wrap"><table class="list">
      <thead><tr><th>Customer</th><th>CS</th><th>Status</th><th></th></tr></thead>
      <?php foreach ($results as $r): ?>
        <tr><td><a href="/families/<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a></td><td><?= e((string) $r['legacy_id']) ?></td><td><?= e((string) $r['membership_status']) ?></td>
          <td><a class="btn small primary" href="/families/<?= (int) $r['id'] ?>/one2one/new?<?= e(http_build_query(['slot' => (int) ($slot['id'] ?? 0), 'date' => $date] + ((int) input('req', 0) > 0 ? ['req' => (int) input('req', 0)] : []))) ?>">Book for this customer</a></td></tr>
      <?php endforeach; ?>
    </table></div>
  <?php endif; ?>
  <p class="small"><a href="/one2one">&larr; Back to the 1-1 schedule</a></p>
</section>
