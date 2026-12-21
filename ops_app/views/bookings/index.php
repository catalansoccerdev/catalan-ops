<?php
$kidLine = function (array $k): string {
    $time = function_exists('sib_minutes') ? sib_time_label(sib_minutes((string) $k['programme'])) : '';
    return '<b>' . e(trim($k['first_name'] . ' ' . $k['last_name'])) . '</b> <span class="muted small">' . e($k['age_group'] ?? '') . ', born ' . e(fdate($k['date_of_birth'])) . '</span>'
        . '<div>' . ($k['programme'] ? e($k['programme']) : '<span class="warn-text">No class picked</span>') . ($k['first_session'] ? ' · starts <b>' . e(date('D j M', strtotime($k['first_session']))) . '</b>' : '') . '</div>'
        . ($k['medical'] ? '<div class="small warn-text">⚑ ' . e(mb_substr($k['medical'], 0, 200)) . '</div>' : '');
};
$who = fn(array $b) => ($b['family_id'] ? '<a href="/families/' . (int) $b['family_id'] . '">' . e($b['family'] ?: $b['parent_name']) . '</a>' : e($b['parent_name']))
    . '<div class="small muted">' . e($b['email']) . ' · ' . e($b['phone']) . '</div>';
?>
<div class="card-head"><h1>Online bookings</h1>
  <?php if (Auth::isAdmin()): ?><a class="btn small" href="/admin/booking">Settings</a><?php endif; ?></div>
<?php if (!$stripeReady): ?><p class="card warn-text">Stripe isn't connected yet<?= Auth::isAdmin() ? ' — <a href="/admin/booking">add the keys here</a>' : '' ?>. Parents can't book until it is.</p>
<?php elseif ($testMode): ?><p class="card warn-text"><b>Test mode:</b> Stripe test keys are in use, so no real cards are charged.</p><?php endif; ?>

<?php require __DIR__ . '/_overview.php'; ?>

<section class="card">
  <h2>To confirm (<?= count($held) ?>)</h2>
  <p class="small muted">The fee is held on the parent's card, not taken. <b>Confirm</b> charges it, enrols the child, raises the term invoice and records the fee on it,
    then emails the parent their first session details. Holds run out after 7 days, so anything 4+ days old is red.</p>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Booked</th><th>Parent</th><th>Children</th><th class="num">Held</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($held as $b): $age = (int) floor((time() - strtotime($b['held_at'])) / 86400); ?>
      <tr class="<?= $age >= 4 ? 'missed' : '' ?>">
        <td class="nowrap"><?= e(date('D j M H:i', strtotime($b['held_at']))) ?><div class="small <?= $age >= 4 ? 'bad-text' : 'muted' ?>"><?= $age === 0 ? 'today' : $age . ' day' . ($age === 1 ? '' : 's') . ' ago' ?><?= $age >= 4 ? ' · hold ends ' . e(date('D j M', strtotime($b['held_at']) + 7 * 86400)) : '' ?></div></td>
        <td><?= $who($b) ?><?= $b['emergency_name'] ? '<div class="small muted">Emergency: ' . e($b['emergency_name'] . ' ' . $b['emergency_phone']) . '</div>' : '' ?>
          <div class="small muted">Photos: <?= $b['photo_consent'] ? 'yes' : 'no' ?></div></td>
        <td>
          <?php foreach ($b['kids'] as $k): ?>
            <div class="stack"><?= $kidLine($k) ?>
              <details class="small"><summary>Move</summary>
                <form method="post" action="/bookings/children/<?= (int) $k['id'] ?>/move" class="row"><?= csrf_field() ?>
                  <select name="programme_id"><?php foreach ($classes as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === (int) $k['programme_id'] ? 'selected' : '' ?>><?= e($c['name']) ?> (<?= $c['spaces'] ?> spaces)</option><?php endforeach; ?></select>
                  <input type="date" name="first_session" value="<?= e((string) $k['first_session']) ?>" title="First session (must be on the class day)">
                  <button class="small">Move</button></form>
                <?php if (count($b['kids']) > 1): ?><form method="post" action="/bookings/children/<?= (int) $k['id'] ?>/remove"><?= csrf_field() ?><button class="small danger">Take <?= e($k['first_name']) ?> off this booking</button></form><?php endif; ?>
              </details></div>
          <?php endforeach; ?>
        </td>
        <td class="num"><?= money((float) $b['fee'] * count($b['kids'])) ?></td>
        <td class="nowrap">
          <form method="post" action="/bookings/<?= (int) $b['id'] ?>/confirm"><?= csrf_field() ?><button class="primary">Confirm &amp; charge</button></form>
          <details class="small"><summary>Cancel</summary>
            <form method="post" action="/bookings/<?= (int) $b['id'] ?>/cancel" class="stack"><?= csrf_field() ?>
              <input name="reason" placeholder="Reason (optional, goes in the email)">
              <label class="inline"><input type="checkbox" name="email" value="1" checked> Email the parent</label>
              <button class="danger small">Cancel and release the hold</button></form></details>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$held): ?><tr><td colspan="5" class="muted">Nothing waiting.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>

<?php if ($expired): ?>
<section class="card">
  <h2>Hold expired (<?= count($expired) ?>)</h2>
  <p class="small muted">The card hold ran out before it was confirmed, so nothing was taken. Send a new payment link, or cancel.</p>
  <table class="list">
    <?php foreach ($expired as $b): ?>
      <tr><td><?= $who($b) ?></td><td><?php foreach ($b['kids'] as $k): ?><div><?= $kidLine($k) ?></div><?php endforeach; ?></td>
        <td class="nowrap"><form method="post" action="/bookings/<?= (int) $b['id'] ?>/link"><?= csrf_field() ?><button class="small">Email a new payment link</button></form>
          <form method="post" action="/bookings/<?= (int) $b['id'] ?>/cancel"><?= csrf_field() ?><button class="small danger">Cancel</button></form></td></tr>
    <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>

<section class="card" id="confirmed">
  <h2>Confirmed – balance to arrange (<?= count($confirmed) ?>)</h2>
  <p class="small muted">For Maki and Olly: call the parent to set up Smart Debit or take the rest by card, then mark it arranged.</p>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Confirmed</th><th>Parent</th><th>Children</th><th class="num">Left to pay</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($confirmed as $b): $owed = 0.0; ?>
      <tr><td class="nowrap"><?= e(date('j M', strtotime($b['confirmed_at']))) ?><div class="small muted"><?= e($b['confirmed_name'] ?? '') ?></div></td>
        <td><?= $who($b) ?></td>
        <td><?php foreach ($b['kids'] as $k): $inv = $k['inv']; if ($inv) { $owed += max(0, (float) $inv['total'] - (float) $inv['paid_amount']); } ?>
          <div><?= $kidLine($k) ?><?= $inv ? '<div class="small"><a href="/invoices/' . (int) $inv['id'] . '">Invoice #' . (int) $inv['id'] . '</a> ' . money($inv['paid_amount']) . ' of ' . money($inv['total']) . ' paid</div>' : '<div class="small warn-text">No term invoice (class has no price): fee put on account as credit</div>' ?></div>
        <?php endforeach; ?></td>
        <td class="num"><b><?= money($owed) ?></b></td>
        <td><form method="post" action="/bookings/<?= (int) $b['id'] ?>/balance-done"><?= csrf_field() ?><button class="small">Arranged</button></form></td></tr>
    <?php endforeach; ?>
    <?php if (!$confirmed): ?><tr><td colspan="5" class="muted">None.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>

<?php if ($paying): ?>
<section class="card">
  <h2>Started, not paid yet (<?= count($paying) ?>)</h2>
  <p class="small muted">Still filling in or paying. After an hour without paying they become a hot lead marked "abandoned booking".</p>
  <table class="list small">
    <?php foreach ($paying as $b): ?>
      <tr><td class="nowrap"><?= e(date('D j M H:i', strtotime($b['updated_at']))) ?></td><td><?= $who($b) ?></td>
        <td><?= e(implode(', ', array_map(fn($k) => $k['first_name'] . ' (' . ($k['programme'] ?: $k['age_group']) . ')', $b['kids']))) ?></td><td><?= e($b['status'] === 'details' ? 'Choosing a class' : 'At payment') ?></td></tr>
    <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>

<?php if ($recent): ?>
<section class="card">
  <h2>Cancelled and abandoned (last 30 days)</h2>
  <table class="list small">
    <?php foreach ($recent as $b): ?>
      <tr><td class="nowrap"><?= e(date('j M', strtotime($b['updated_at']))) ?></td><td><?= $who($b) ?></td>
        <td><?= e(implode(', ', array_map(fn($k) => $k['first_name'] . ' (' . ($k['programme'] ?: $k['age_group']) . ')', $b['kids']))) ?></td>
        <td><?= $b['status'] === 'abandoned' ? '<span class="badge warn">Abandoned · hot lead</span>' : '<span class="badge">Cancelled</span> ' . e($b['cancel_reason'] ?? '') ?></td>
        <td><?php if ($b['status'] === 'abandoned'): ?><form method="post" action="/bookings/<?= (int) $b['id'] ?>/link"><?= csrf_field() ?><button class="small">Email a payment link</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>
