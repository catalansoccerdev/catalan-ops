<?php require __DIR__ . '/_tabs.php';
$labels = ['new_family' => ['New customer', 'good'], 'existing_family' => ['Existing customer', 'neutral'], 'error' => ['Error', 'bad'], 'ignored' => ['Ignored', 'warn'], 'received' => ['Received', 'warn']]; ?>
<h1>Website enquiries</h1>
<p class="muted">Forms filled in on catalansoccer.com arrive here as well as in 6B (new customers only); the 6B column shows whether 6B accepted it. New customers get a family and child created; existing customers get a note. Each one adds a task to the <a href="/tasks?board=<?= urlencode(WEB_ENQUIRY_BOARD) ?>"><?= e(WEB_ENQUIRY_BOARD) ?></a> board.</p>
<?php if (!$keyReady): ?><div class="flash bad">The website link isn't switched on yet (no key file on the server).</div><?php endif; ?>
<div class="table-wrap">
<table class="list">
  <thead><tr><th class="nowrap">Received</th><th>Name</th><th>Email</th><th>Form</th><th>Result</th><th>6B</th><th>Family</th></tr></thead>
  <?php foreach ($rows as $r): [$l, $c] = $labels[$r['outcome']] ?? [$r['outcome'], 'neutral']; ?>
    <tr>
      <td class="nowrap"><?= fdate($r['received_at'], 'j M Y H:i') ?></td>
      <td><?= e($r['parent_name']) ?></td>
      <td><?= e($r['parent_email']) ?></td>
      <td><?= e(trim($r['form_type'] . ($r['lead_type'] ? ' · ' . $r['lead_type'] : ''), ' ·')) ?></td>
      <td><span class="badge <?= $c ?>"><?= e($l) ?></span><?php if ($r['error']): ?> <span class="muted small"><?= e($r['error']) ?></span><?php endif; ?></td>
      <td class="nowrap small"><?php $b = $r['b6'] ?? null; if ($b): ?><?= $b['ok'] ? '<span class="badge good">Added to 6B</span>' : '<span class="badge bad">6B failed</span> <span class="muted">' . e(trim(($b['code'] ?: '') . ' ' . $b['err'])) . '</span>' ?><?php elseif ($r['form_type'] === 'Meta Ads'): ?><span class="muted">Meta lead</span><?php elseif (stripos((string) $r['lead_type'], 'new customer') === false && strtotime($r['received_at']) > strtotime('2026-10-16 12:00')): ?><span class="muted">Not sent (existing customer)</span><?php endif; ?></td>
<td><?php if ($r['family_id']): ?><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family'] ?? 'Open') ?></a><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="7" class="muted">Nothing received yet.</td></tr><?php endif; ?>
</table>
</div>
<?= pager_links($total, $per, $page, '/admin/web-enquiries', []) ?>
