<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Camp emails</h1>
<p class="muted">Every 15 minutes Ops reads camp emails and website camp forms in inbox@ and books them into the <b>Camp CRM</b> (not Ops). Clear-cut ones are booked automatically (unpaid, cash). Anything unclear waits here: tick the child, days and hours and press Book, or mark it sorted / not a booking. Ops doesn't reply to parents, so still send them the confirmation.</p>
<form method="post" action="/admin/camp-emails" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="scan"><button class="primary">Check the inbox now</button></form>

<section class="card">
  <h2>To check <span class="badge<?= $check ? ' warn' : '' ?>"><?= count($check) ?></span></h2>
  <?php if (!$check): ?><p class="muted">Nothing waiting.</p><?php endif; ?>
  <?php foreach ($check as $c): ?>
    <div class="note">
      <div class="meta"><?= e($c['received_at'] ? date('D j M H:i', strtotime($c['received_at'])) : '') ?> · <?= e($c['from_name'] ?: $c['from_addr']) ?> · <b><?= e($c['subject']) ?></b> · <span class="badge warn"><?= e($c['reason']) ?></span></div>
      <details><summary class="small">Email</summary><div class="small"><?= nl2br(e(mb_strimwidth((string) $c['body'], 0, 1500, '…'))) ?></div></details>
      <?php if ($c['crm_customer'] && $c['players'] && $c['window']): $pre = array_column($c['items'], null, 'player'); $preDays = array_flip(array_column($c['items'], 'day')); $am = $c['items'][0]['am'] ?? 0; $pm = $c['items'][0]['pm'] ?? 0; ?>
        <form method="post" action="/admin/camp-emails" class="stack small"><?= csrf_field() ?>
          <input type="hidden" name="do" value="book"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
          <div>Camp CRM account: <b><?= e($c['crm_name']) ?></b> ·
            <?php foreach ($c['players'] as $p): ?><label class="inline"><input type="checkbox" name="players[]" value="<?= (int) $p['idx'] ?>"<?= isset($pre[(int) $p['idx']]) ? ' checked' : '' ?>> <?= e(trim($p['firstname'] . ' ' . $p['lastname'])) ?></label> <?php endforeach; ?></div>
          <div>Days:
            <?php foreach ($c['window'] as $d): ?><label class="inline"><input type="checkbox" name="days[]" value="<?= e($d) ?>"<?= isset($preDays[$d]) ? ' checked' : '' ?>> <?= e(date('D j', strtotime($d))) ?></label> <?php endforeach; ?>
            · <label class="inline"><input type="checkbox" name="am" value="1"<?= $am ? ' checked' : '' ?>> 9am drop-off</label>
            <label class="inline"><input type="checkbox" name="pm" value="1"<?= $pm ? ' checked' : '' ?>> 5pm pick-up</label>
            <button class="primary small">Book</button></div>
        </form>
      <?php else: ?>
        <p class="small muted"><?= $c['crm_customer'] ? 'No camp days or children to pick from.' : 'Not found in the Camp CRM: add them there (or give Claude the CS number), then mark it sorted.' ?></p>
      <?php endif; ?>
      <form method="post" action="/admin/camp-emails" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
        <button class="small" name="do" value="done">Sorted by hand</button> <button class="small" name="do" value="notbooking">Not a booking</button></form>
    </div>
  <?php endforeach; ?>
</section>

<section class="card">
  <h2>Done</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Received</th><th>From</th><th>Subject</th><th>What happened</th><th></th></tr></thead>
    <?php foreach ($done as $r): $items = json_decode((string) $r['proposal'], true) ?: []; ?>
      <tr><td class="nowrap"><?= e($r['received_at'] ? date('j M H:i', strtotime($r['received_at'])) : '') ?></td>
        <td><?= e($r['from_name'] ?: $r['from_addr']) ?></td><td><?= e(mb_strimwidth((string) $r['subject'], 0, 60, '…')) ?></td>
        <td class="small"><?= match ($r['status']) {
            'booked' => '<span class="badge good">Booked</span> ' . e(campmail_describe($items)) . ' <span class="muted">(' . e($r['reason']) . ($r['handler'] ? ', ' . e($r['handler']) : '') . ')</span>',
            'already' => 'Already booked: ' . e(campmail_describe($items)),
            'done' => 'Sorted by hand' . ($r['handler'] ? ' (' . e($r['handler']) . ')' : ''),
            'not booking' => 'Not a booking' . ($r['handler'] ? ' (' . e($r['handler']) . ')' : ''),
            default => e($r['status']),
        } ?></td>
        <td><?php if ($r['status'] === 'booked' && $r['booked']): ?><form method="post" action="/admin/camp-emails" class="inline-form" data-confirm="Take these bookings out of the Camp CRM?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="small" name="do" value="undo">Undo</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$done): ?><tr><td colspan="5" class="muted">Nothing yet.</td></tr><?php endif; ?>
  </table></div>
</section>
