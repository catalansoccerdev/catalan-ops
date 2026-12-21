<?php
$fq = family_filter_query($f);
$hidden = '';
foreach ($fq as $k => $v) {
    $hidden .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
}
$exportQs = http_build_query($fq);
?>
<?php require APP_ROOT . '/views/families/_tabs.php'; ?>
<div class="list-head"><span></span><a class="btn primary" href="/families/new">+ New family</a></div>
<nav class="audiences">
  <a href="/families" class="<?= $aud === '' ? 'active' : '' ?>">All</a>
  <?php foreach ($audiences as $k => [$label]): ?>
    <a href="/families?aud=<?= $k ?>" class="<?= $aud === $k ? 'active' : '' ?> aud-<?= $k ?>"><?= e($label) ?> <span><?= number_format($audCounts[$k]) ?></span></a>
  <?php endforeach; ?>
</nav>
<form method="get" class="filters">
  <?php if ($aud !== ''): ?><input type="hidden" name="aud" value="<?= e($aud) ?>"><?php endif; ?>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Parent, child, email, phone, postcode or CS ref" autofocus>
  <select name="status"><option value="">Any status</option>
    <?php foreach ($statuses as $s): ?><option <?= $status === $s['s'] ? 'selected' : '' ?> value="<?= e($s['s']) ?>"><?= e($s['s']) ?> (<?= (int) $s['n'] ?>)</option><?php endforeach; ?>
  </select>
  <select name="tag"><option value="">Any tag</option>
    <?php foreach ($allTags as $t): if (!$t['n'] && (int) $f['tag'] !== (int) $t['id']) continue; ?><option value="<?= (int) $t['id'] ?>" <?= (int) $f['tag'] === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?> (<?= (int) $t['n'] ?>)</option><?php endforeach; ?>
  </select>
  <select name="pay" data-autosubmit aria-label="Payment reference"><option value="">Any payment ref</option>
    <?php foreach (TAG_KINDS as $k => $label): if ($k === 'tag') continue; ?><option value="<?= $k ?>" <?= ($f['pay'] ?? '') === $k ? 'selected' : '' ?>>Has <?= e(mb_strtolower($label)) ?></option><?php endforeach; ?>
  </select>
  <select name="call" data-autosubmit aria-label="Most recent call"><option value="">Last call (6 months)</option>
    <?php foreach ($callOutcomes ?? [] as $o): ?><option value="<?= e($o) ?>" <?= ($f['call'] ?? '') === $o ? 'selected' : '' ?>>Last call: <?= e(ucfirst(str_replace('_', ' ', $o))) ?></option><?php endforeach; ?>
    <option value="never" <?= ($f['call'] ?? '') === 'never' ? 'selected' : '' ?>>No calls in 6 months</option>
  </select>
  <select name="kind">
    <?php foreach (['parent' => 'Parents', 'coach' => 'Coaches', 'supplier' => 'Suppliers', 'other' => 'Other', 'all' => 'Everyone'] as $k => $v): ?><option value="<?= $k ?>" <?= $kind === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
  </select>
  <select name="sort"><option value="new" <?= $sort === 'new' ? 'selected' : '' ?>>Newest first</option><option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Name A–Z</option></select>
  <button>Search</button>
</form>

<div class="list-head">
  <span class="muted"><?= number_format($total) ?> <?= $total === 1 ? 'family' : 'families' ?></span>
  <span class="row">
    <a class="btn small" href="/families/export?<?= e($exportQs . ($exportQs ? '&' : '') . 'mailchimp=1') ?>" title="Families matching these filters that have an email address, laid out for a Mailchimp audience import">Export for Mailchimp</a>
    <a class="btn small" href="/families/export<?= $exportQs ? '?' . e($exportQs) : '' ?>">Export CSV</a>
  </span>
</div>

<form method="post" action="/families/bulk" class="pick" id="pick-form" data-total="<?= (int) $total ?>" data-noun="families">
  <?= csrf_field() ?><?= $hidden ?><input type="hidden" name="confirm_delete" value="">
  <div class="pick-bar">
    <span class="pick-count" id="pick-count">Tick families to change several at once</span>
    <?php if ($total > count($rows)): ?>
    <label class="inline pick-field" data-show="any"><input type="checkbox" name="all_matching" value="1" id="pick-all-matching"> Use all <?= number_format($total) ?> matching families</label>
    <?php endif; ?>
    <select name="action" id="pick-action" aria-label="What to do">
      <option value="">With ticked…</option>
      <option value="note">Add a note</option>
      <option value="status">Change status</option>
      <option value="tag_add">Add a tag</option>
      <option value="tag_remove">Remove a tag</option>
      <option value="export">Export to CSV</option>
          <option value="sms">Send a text…</option>
<?php if (Auth::isAdmin()): ?><option value="delete">Delete permanently…</option><?php endif; ?>
    </select>
    <input class="pick-field" data-for="note" name="note" maxlength="5000" placeholder="Note to add" aria-label="Note">
    <input class="pick-field" data-for="status" name="new_status" list="status-list" maxlength="80" placeholder="New status" aria-label="New status">
    <input class="pick-field" data-for="tag_add tag_remove" name="tag_name" list="tag-list" maxlength="60" placeholder="Tag, e.g. NEW" aria-label="Tag">
    <label class="inline pick-field" data-for="export"><input type="checkbox" name="mailchimp" value="1" checked> Mailchimp layout (only families with an email)</label>
    <button class="primary">Go</button>
  </div>
  <datalist id="status-list"><?php foreach ($statuses as $s): ?><option value="<?= e($s['s']) ?>"><?php endforeach; ?></datalist>
  <datalist id="tag-list"><?php foreach ($allTags as $t): ?><option value="<?= e($t['name']) ?>"><?php endforeach; ?></datalist>

  <div class="table-wrap">
    <table class="list">
      <thead><tr><th class="tick"><input type="checkbox" id="pick-page" aria-label="Tick all on this page"></th><th>CS Ref</th><th>Added</th><th>Name</th><th>Children</th><th>Status</th><th>Last call</th><th>Email</th><th>Phone</th></tr></thead>
      <tbody>
      <?php $failN = function_exists('call_fail_streaks') ? call_fail_streaks(array_column($rows, 'id')) : []; ?>
      <?php foreach ($rows as $r): ?>
        <tr class="<?= strcasecmp(trim((string) $r['membership_status']), 'New Enquiry') === 0 ? 'row-enquiry' : '' ?>">
          <td class="tick"><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>" class="pick-row" aria-label="Tick <?= e($r['name']) ?>"></td>
          <td class="nowrap"><?= $r['legacy_id'] ? (int) $r['legacy_id'] : '<span class="muted">—</span>' ?></td>
          <td class="nowrap muted small"><?= fdate($r['created_at']) ?></td>
          <td><a href="/families/<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a><?php if (!empty($tags[(int) $r['id']])): ?><div class="tags"><?= tag_chips($tags[(int) $r['id']]) ?></div><?php endif; ?><?php if (!empty($refHits[(int) $r['id']])): ?><div class="small muted">Matched <?= e(implode(' · ', $refHits[(int) $r['id']])) ?></div><?php endif; ?></td>
          <td><?= e($r['child_names']) ?></td>
          <td><?= $r['membership_status'] ? status_badge($r['membership_status']) : '' ?><?php if ($r['hot_lead']): ?> <span class="badge hot">Hot lead</span><?php endif; ?></td>
          <td class="nowrap"><?php if ($r['last_call']): [$o, $when] = explode('|', $r['last_call']) + [1 => '']; ?><?= status_badge($o) ?><?= function_exists('call_fail_badge') ? ' ' . call_fail_badge((int) ($failN[(int) $r['id']] ?? 0)) : '' ?> <span class="muted small"><?= fdate($when) ?></span><?php endif; ?></td>
          <td><?= e($r['email']) ?></td>
          <td><?= e($r['phone']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="9" class="muted">No matches.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</form>
<?= pager_links($total, $per, $page, '/families', $fq) ?>