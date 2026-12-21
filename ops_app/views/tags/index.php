<?php require APP_ROOT . '/views/families/_tabs.php'; ?>
<p class="muted">Tags show where a customer is in the system: META leads, hot leads, not renewing, camp lists and so on. Payment references (recurring card, one-off payments, standing orders and Direct Debit references for Smart Debit) are kept separately: they show under <b>Payments &amp; references</b> on the family page, not in the tag lists. If something is in the wrong list, use <b>Move to</b>.</p>
<nav class="audiences">
  <?php foreach (TAG_KINDS as $k => $label): ?>
    <a href="/tags?kind=<?= $k ?>" class="<?= $kind === $k ? 'active' : '' ?>"><?= e($label === 'Tag' ? 'Tags' : $label) ?> <span><?= number_format($kindCounts[$k] ?? 0) ?></span></a>
  <?php endforeach; ?>
</nav>
<p class="inline-form"><?php if ($lapsedOnly): ?><a class="btn small" href="/tags?kind=<?= e($kind) ?>">Show all</a> <span class="muted small">Showing only tags on families who are currently <b>Lapsed</b> (any “Lapsed …” status), most first. A tag that is only on lapsed families is probably out of date.</span><?php else: ?><a class="btn small" href="/tags?kind=<?= e($kind) ?>&amp;lapsed=1">Sense check: tags on lapsed members</a><?php endif; ?></p>
<div class="table-wrap">
<table class="list">
  <thead><tr><th><?= e(TAG_KINDS[$kind]) ?></th><th class="num">Families</th><th class="num">Lapsed</th><th class="num">Children</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $t): ?>
    <tr>
      <td><span class="tag<?= $kind !== 'tag' ? ' pay-' . e($kind) : '' ?>"><?= e($t['name']) ?></span><?php if ((int) $t['from_6b']): ?> <span class="muted small">from 6B</span><?php endif; ?></td>
      <td class="num"><?= (int) $t['families'] ? '<a href="/families?kind=all&amp;tag=' . (int) $t['id'] . '">' . number_format((int) $t['families']) . '</a>' : '0' ?></td>
      <?php $lp = (int) ($lapsed[$t['id']] ?? 0); ?><td class="num"><?= $lp ? ($lp === (int) $t['families'] ? '<span class="badge bad" title="Every family with this tag is lapsed">' . $lp . ' · all</span>' : $lp) : '<span class="muted">0</span>' ?></td>
      <td class="num"><?= (int) $t['children'] ? '<a href="/children?tag=' . (int) $t['id'] . '">' . number_format((int) $t['children']) . '</a>' : '0' ?></td>
      <td class="num nowrap">
        <details class="confirm"><summary>Move to</summary>
          <form method="post" action="/tags/<?= (int) $t['id'] ?>/kind"><?= csrf_field() ?><input type="hidden" name="back" value="/tags?kind=<?= e($kind) ?>">
            <select name="kind" aria-label="Move to"><?php foreach (TAG_KINDS as $k => $label): if ($k === $kind) continue; ?><option value="<?= $k ?>"><?= e($label) ?></option><?php endforeach; ?></select>
            <button class="small">Move</button></form>
        </details>
        <details class="confirm"><summary>Rename</summary>
          <form method="post" action="/tags/<?= (int) $t['id'] ?>"><?= csrf_field() ?>
            <input name="name" value="<?= e($t['name']) ?>" maxlength="60" required aria-label="New name"> <button class="small">Save</button>
            <span class="hint">Renaming to an existing name merges the two.</span></form>
        </details>
        <details class="confirm"><summary>Delete</summary>
          <form method="post" action="/tags/<?= (int) $t['id'] ?>/delete"><?= csrf_field() ?>
            <span>Take “<?= e($t['name']) ?>” off everyone and delete it?</span> <button class="danger small">Delete</button></form>
        </details>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="5" class="muted">None.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>