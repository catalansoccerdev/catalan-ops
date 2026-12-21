<h1>Class swap requests</h1>
<nav class="audiences">
  <a href="/swaps" class="<?= $show === 'open' ? 'active' : '' ?>">Open <span><?= ($counts['new'] ?? 0) + ($counts['offered'] ?? 0) ?></span></a>
  <a href="/swaps?show=done" class="<?= $show === 'done' ? 'active' : '' ?>">Finished <span><?= ($counts['done'] ?? 0) + ($counts['cancelled'] ?? 0) ?></span></a>
  <a href="/swaps?show=all" class="<?= $show === 'all' ? 'active' : '' ?>">All</a>
</nav>
<p class="hint">Requests come in by email (WhatsApp requests: ask them to email). To log one, open the child, go to their class and choose <b>Change… → Swap request</b>.</p>
<div class="table-wrap">
<table class="list">
  <thead><tr><th>Received</th><th>Child</th><th>From</th><th>Wants</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $days = (int) floor((time() - strtotime($r['received_on'])) / 86400); ?>
    <tr class="<?= in_array($r['status'], ['done', 'cancelled'], true) ? 'faded' : '' ?>">
      <td class="nowrap small"><?= fdate($r['received_on'], 'j M') ?><?= in_array($r['status'], ['new', 'offered'], true) && $days > 2 ? '<div class="small ' . ($days > 6 ? 'bad-text' : 'muted') . '">' . $days . ' days</div>' : '' ?></td>
      <td><a href="/children/<?= (int) $r['child_id'] ?>"><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></a>
        <?php if ($r['family_id']): ?><div class="small muted"><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family']) ?></a></div><?php endif; ?></td>
      <td class="small"><?= e($r['from_class'] ?? '') ?><?= $r['to_class'] ? '<div>→ ' . e($r['to_class']) . '</div>' : '' ?></td>
      <td class="small"><?= e($r['wanted'] ?? '') ?></td>
      <td><span class="badge <?= ['new' => 'warn', 'offered' => '', 'done' => 'good', 'cancelled' => ''][$r['status']] ?>"><?= e(SWAP_STATUSES[$r['status']]) ?></span></td>
      <td><a class="btn small" href="/swaps/<?= (int) $r['id'] ?>">Open</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="muted">No swap requests here.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
