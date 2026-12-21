<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Customer emails</h1>
<p class="muted">Every 15 minutes Ops reads new emails in inbox@ (nothing in the mailbox is changed), puts customers' emails on their Comms record and sorts them. Only these make a task: Leaving (Retention, tags "Renewal risk"), Balance reply (UNPAID/PART PAID QUERY, tags "Balance query", which pauses payment reminder emails until the tag is taken off), Class change (Swap Management), Payment (UNPAID/PART PAID QUERY) and Refund (Credits). Only one open task per customer per board. Camp, Absence and Other emails go on the timeline only.</p>
<form method="post" action="/admin/customer-emails" class="inline-form"><?= csrf_field() ?><button class="primary">Check the inbox now</button></form>
<p class="small">Last 30 days:
  <a href="/admin/customer-emails">All</a>
  <?php foreach (CUSTMAIL_LABELS as $k => $l): ?> · <a href="/admin/customer-emails?cat=<?= e($k) ?>"<?= $cat === $k ? ' class="active"' : '' ?>><?= e($l) ?> (<?= (int) ($counts[$k] ?? 0) ?>)</a><?php endforeach; ?>
</p>
<section class="card">
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Received</th><th>From</th><th>Subject</th><th>Type</th><th>Customer</th><th>Ops did</th></tr></thead>
    <?php foreach ($rows as $r): ?>
      <tr><td class="nowrap"><?= e($r['received_at'] ? date('j M H:i', strtotime($r['received_at'])) : '') ?></td>
        <td><?= e($r['from_name'] ?: $r['from_addr']) ?></td>
        <td><?= e(mb_strimwidth((string) $r['subject'], 0, 70, '…')) ?></td>
        <td><?= custmail_badge((string) $r['category']) ?: '<span class="small muted">Other</span>' ?></td>
        <td><?= $r['family_id'] ? '<a href="/families/' . (int) $r['family_id'] . '#comms">' . e($r['family'] ?? '#' . $r['family_id']) . '</a> <span class="small muted">(' . e($r['matched_by']) . ')</span>' : '<span class="bad-text">Not matched</span>' ?></td>
        <td class="small"><?= match ($r['outcome']) {
            'task' => 'Task made',
            'no customer' => $r['task_id'] ? 'Task made (no customer found)' : 'Not matched',
            'backfill' => 'Added to timeline (before this started)',
            default => 'Added to timeline' . ($r['task_id'] ? ' (task already open)' : ''),
        } ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">Nothing yet.</td></tr><?php endif; ?>
  </table></div>
</section>
