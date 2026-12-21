<?php
$sfid = (int) $family['id'];
$sLast = Db::one('SELECT outcome, called_at FROM calls WHERE family_id = ? ORDER BY called_at DESC, id DESC LIMIT 1', [$sfid]);
try {
    $sSwap = (int) Db::value("SELECT COUNT(*) FROM swap_requests WHERE family_id = ? AND status NOT IN ('done','completed','declined','cancelled','closed')", [$sfid]);
} catch (Throwable) {
    $sSwap = (int) Db::value('SELECT COUNT(*) FROM swap_requests WHERE family_id = ?', [$sfid]);
}
$sInv = Db::one("SELECT COUNT(*) AS n,
        COALESCE(SUM(CASE WHEN status = 'paid' THEN total END), 0) AS paid,
        COALESCE(SUM(CASE WHEN status = 'not_paid' THEN total - paid_amount END), 0) AS unpaid,
        COALESCE(SUM(CASE WHEN status = 'part_paid' THEN total - paid_amount END), 0) AS part
    FROM invoices WHERE family_id = ? AND status <> 'void'", [$sfid]);
$sRc = Db::value("SELECT t.name FROM taggings tg JOIN tags t ON t.id = tg.tag_id WHERE tg.related_type = 'family' AND tg.related_id = ? AND t.name LIKE 'RC %' ORDER BY tg.source = 'ops' DESC LIMIT 1", [$sfid]);
$sBy = !empty($family['created_by']) ? Db::value('SELECT name FROM users WHERE id = ?', [(int) $family['created_by']]) : null;
$sBy = $sBy ?: Db::value("SELECT author_name FROM notes WHERE related_type = 'family' AND related_id = ? AND author_name IS NOT NULL AND user_id IS NULL ORDER BY created_at, id LIMIT 1", [$sfid]);
$sStatuses = customer_statuses((string) $family['membership_status']);
$sDays = array_filter(explode(',', (string) ($family['pref_days'] ?? '')));
$sTags = tags_for('family', [$sfid])[$sfid] ?? [];
$sAct = '/families/' . $sfid . '/side';
?>
<aside class="fam-side" id="side">
  <section class="card side-card">
    <h2>Tasks</h2>
    <?php if ($tasks): ?>
      <?php $back = "/families/{$family['id']}#side"; $tUsers = function_exists('task_users') ? array_column(task_users(), 'name', 'id') : [];
        foreach ($tasks as $t) { $t['assignee'] = $t['assigned_to'] ? ($tUsers[(int) $t['assigned_to']] ?? $t['assignee_name']) : ($t['assignee_name'] ?? null); require APP_ROOT . '/views/tasks/_row.php'; } ?>
    <?php else: ?><p class="small muted">No open tasks.</p><?php endif; ?>
    <?php if (function_exists('task_types')): ?>
    <?php
      $waCodes = [];
      foreach (($enrolments ?? []) as $en) {
          if (($en['status'] ?? 'active') === 'active' && strtolower((string) $en['programme_status']) === 'live') {
              $waCodes[] = trim(strtok((string) $en['programme'], '.')) ?: (string) $en['programme'];
          }
      }
      $waTitle = 'Add to WhatsApp group' . ($waCodes ? ' – ' . implode(', ', array_unique($waCodes)) : '');
    ?>
    <form method="post" action="/tasks" class="task-quick"><?= csrf_field() ?>
      <input type="hidden" name="back" value="/families/<?= (int) $family['id'] ?>#side">
      <input type="hidden" name="related_type" value="family"><input type="hidden" name="related_id" value="<?= (int) $family['id'] ?>">
      <input type="hidden" name="title" value="<?= e($waTitle) ?>">
      <input type="hidden" name="board" value="Whatsapp">
      <input type="hidden" name="assigned_to" value="<?= (int) Auth::id() ?>">
      <input type="hidden" name="due_on" value="<?= date('Y-m-d') ?>">
      <button class="small wa-task-btn" title="<?= e($waTitle) ?>"><svg class="wa-logo" viewBox="0 0 24 24" aria-hidden="true"><path fill="#25D366" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2z"/><path fill="#fff" d="M17 14.4c-.3-.1-1.6-.8-1.8-.9-.3-.1-.4-.1-.6.1l-.8 1c-.2.2-.3.2-.6.1a6.8 6.8 0 0 1-3.4-3c-.3-.4.3-.4.8-1.4.1-.2 0-.3 0-.5l-.8-1.9c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.8 11.9 11.9 0 0 0 4.6 4c1.7.7 2.4.8 3.2.7.5-.1 1.6-.7 1.8-1.3s.2-1.2.2-1.3c-.1-.2-.2-.2-.5-.4z"/></svg> WhatsApp task</button>
    </form>
    <details class="task-add"><summary class="btn small">+ Add task</summary>
      <form method="post" action="/tasks" class="stack"><?= csrf_field() ?>
        <input type="hidden" name="back" value="/families/<?= (int) $family['id'] ?>#side">
        <input type="hidden" name="related_type" value="family"><input type="hidden" name="related_id" value="<?= (int) $family['id'] ?>">
        <label>Task <textarea name="title" rows="2" required></textarea></label>
        <label>Type <select name="board" required><?php foreach (task_types() as $tp): ?><option><?= e($tp) ?></option><?php endforeach; ?></select></label>
        <label>Assign to <select name="assigned_to"><option value="">Nobody</option><?php foreach (task_users() as $usr): ?><option value="<?= (int) $usr['id'] ?>" <?= (int) $usr['id'] === (int) Auth::id() ? 'selected' : '' ?>><?= e($usr['name']) ?></option><?php endforeach; ?></select></label>
        <label>Due <input type="date" name="due_on" value="<?= date('Y-m-d') ?>"></label>
        <button class="primary small">Add task</button>
      </form>
    </details>
    <?php endif; ?>
  </section>

  <section class="card side-card">
    <h2>Details</h2>
    <dl class="side-facts">
      <dt>Status</dt>
      <dd><form method="post" action="<?= $sAct ?>" class="side-inline"><?= csrf_field() ?>
        <select name="status" aria-label="Status"><?php if (trim((string) $family['membership_status']) === ''): ?><option value="" selected disabled>Not set</option><?php endif; ?><?php foreach ($sStatuses as $s): ?><option <?= $s === $family['membership_status'] ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
        <button class="small status-save" data-status-save>Save</button></form></dd>
      <dt>Renewal</dt>
<dd><?php $sMs = (string) $family['membership_status']; $sLp = function_exists('lapse_pending') ? lapse_pending($sfid) : null; ?>
<?php if (stripos($sMs, 'not renewing') === 0 || $sLp): ?><span class="badge nr-badge">⏏ Not renewing</span><?= $sLp ? ' <span class="small">lapses ' . e(fdate($sLp['effective_on'])) . ' → ' . e($sLp['to_status']) . '</span>' : '' ?>
<div class="side-inline"><form method="post" action="/families/<?= $sfid ?>/not-renewing"><?= csrf_field() ?><input type="hidden" name="on" value="0"><button class="small">Renewing after all</button></form> <a class="btn small" href="/families/<?= $sfid ?>/lapse">Change lapse</a></div>
<?php elseif (stripos($sMs, 'lapse') !== false): ?><span class="muted small">Lapsed</span>
<?php else: ?><a class="btn small nr-btn" href="/families/<?= $sfid ?>/lapse">⏏ Lapse this account</a><?php endif; ?></dd>
<dt>Category</dt><dd><?= e(ucfirst((string) $family['kind'])) ?></dd>
      <dt>Tags</dt><dd class="side-tags">
        <?= $sTags ? tag_chips($sTags, '/families/' . $sfid . '/tags') : '<span class="muted">No tags</span>' ?>
        <form method="post" action="/families/<?= $sfid ?>/tags" class="side-inline side-tag-add"><?= csrf_field() ?>
          <input name="tag_name" list="side-tag-list" maxlength="60" placeholder="Add a tag…" required aria-label="Add a tag">
          <button class="small">Add</button></form>
        <datalist id="side-tag-list"><?php foreach (tag_names() as $tn): ?><option value="<?= e($tn) ?>"><?php endforeach; ?></datalist>
      </dd>
      <?php $sPayTop = tags_for('family', [$sfid], ['rc', 'oo', 'dd', 'so', 'pay', 'split', 'full'])[$sfid] ?? []; ?>
      <?php $sDdTop = array_filter($sPayTop, fn($p) => $p['kind'] === 'dd'); $sMethTop = array_filter($sPayTop, fn($p) => $p['kind'] !== 'dd'); ?>
      <?php if ($sDdTop): ?><dt>DD reference</dt><dd class="side-tags"><?php foreach ($sDdTop as $pt): ?><span class="tag pay-dd" title="Direct Debit reference (used for the DD run)"><?= e($pt['name']) ?></span> <?php endforeach; ?></dd><?php endif; ?>
      <?php if ($sMethTop): ?><dt>Payment method</dt><dd class="side-tags"><?php foreach ($sMethTop as $pt): ?><span class="tag pay-<?= e($pt['kind']) ?>" title="<?= e(TAG_KINDS[$pt['kind']] ?? '') ?>"><small><?= e(TAG_KIND_SHORT[$pt['kind']] ?? '') ?></small> <?= e($pt['name']) ?></span> <?php endforeach; ?></dd><?php endif; ?>
      <dt>Email</dt><dd class="wrap"><?= $family['email'] ? '<a href="mailto:' . e($family['email']) . '">' . e($family['email']) . '</a>' : '<span class="muted">—</span>' ?></dd>
      <dt>Swap request</dt><dd><?= $sSwap ? '<span class="badge warn">Yes</span>' : 'No' ?></dd>
      <dt>Most recent call</dt><dd><?php if ($sLast): ?><?= status_badge($sLast['outcome']) ?><?= function_exists('call_fail_badge') ? ' ' . call_fail_badge(call_fail_streak((int) $sfid)) : '' ?> <span class="small"><?= fdate($sLast['called_at'], 'j M Y H:i') ?></span><br><span class="small muted"><?= (int) floor((time() - strtotime($sLast['called_at'])) / 86400) ?> days ago</span><?php else: ?><span class="muted">Never called</span><?php endif; ?></dd>
      <dt>Tariff</dt>
      <dd><form method="post" action="<?= $sAct ?>" class="side-inline"><?= csrf_field() ?>
        <input name="tariff" value="<?= e((string) ($family['tariff'] ?? '')) ?>" maxlength="60" aria-label="Tariff"><button class="small">Save</button></form></dd>
    </dl>
    <p class="side-label">Preferred days</p>
    <form method="post" action="<?= $sAct ?>" class="seg"><?= csrf_field() ?>
      <?php foreach (FAM_DAYS as $k => $label): ?><button name="toggle_day" value="<?= $k ?>" class="<?= in_array($k, $sDays, true) ? 'on' : '' ?>"><?= e($label) ?></button><?php endforeach; ?>
    </form>
    <p class="side-label">DD</p>
    <form method="post" action="<?= $sAct ?>" class="seg"><?= csrf_field() ?>
      <?php foreach (FAM_DD as $k): ?><button name="dd" value="<?= $k ?>" class="<?= strcasecmp((string) ($family['dd_status'] ?: 'None'), $k) === 0 ? 'on' : '' ?>"><?= $k ?></button><?php endforeach; ?>
    </form>
    <p class="side-label">Type</p>
    <form method="post" action="<?= $sAct ?>" class="seg"><?= csrf_field() ?>
      <?php foreach (FAM_TYPES as $k): ?><button name="type" value="<?= $k ?>" class="<?= ($family['pay_type'] ?? '') === $k ? 'on' : '' ?>"><?= $k ?></button><?php endforeach; ?>
    </form>
  </section>

  <section class="card side-card">
    <h2>Customer value</h2>
    <dl class="side-facts">
      <dt>Total invoices</dt><dd><?= (int) $sInv['n'] ?></dd>
      <dt>Total value</dt>
      <dd><?php if (Auth::canSeeFinance()): ?><?= money((float) $sInv['paid']) ?> Paid<br><?php endif; ?>
        <span class="<?= $sInv['unpaid'] > 0 ? 'bad-text' : '' ?>"><?= money((float) $sInv['unpaid']) ?> Not paid</span><br>
        <span class="<?= $sInv['part'] > 0 ? 'warn-text' : '' ?>"><?= money((float) $sInv['part']) ?> Part payment</span></dd>
    </dl>
  </section>

  <section class="card side-card">
    <h2>Payments &amp; references</h2>
    <p class="side-label">Card</p>
    <form method="post" action="<?= $sAct ?>" class="seg"><?= csrf_field() ?>
      <button name="card" value="0" class="<?= empty($family['pays_card']) && !$sRc ? 'on' : '' ?>">None</button>
      <button name="card" value="1" class="<?= !empty($family['pays_card']) || $sRc ? 'on' : '' ?>">Card</button>
    </form>
    <p class="side-label">Schedule</p>
    <form method="post" action="/families/<?= $sfid ?>/rc-day" class="side-inline"><?= csrf_field() ?>
      <input type="hidden" name="back" value="/families/<?= $sfid ?>#side">
      <label class="small">Day of month <input type="number" name="day" min="0" max="31" value="<?= $sRc && preg_match('/RC (\d+)/', $sRc, $mm) ? (int) $mm[1] : '' ?>" style="width:4.5em"></label>
      <button class="small">Set</button></form>
    <?php if ($sRc): ?><p class="small muted"><?= e($sRc) ?></p><?php endif; ?>
    <?php $sPay = tags_for('family', [$sfid], ['rc', 'oo', 'dd', 'so', 'pay', 'split', 'full'])[$sfid] ?? []; ?>
    <?php $sDd = array_filter($sPay, fn($p) => $p['kind'] === 'dd'); $sMeth = array_filter($sPay, fn($p) => $p['kind'] !== 'dd'); ?>
    <p class="side-label">DD reference <span class="muted small">(used for the Direct Debit run)</span></p>
    <div class="side-tags">
    <?php if ($sDd): foreach ($sDd as $pt): ?><span class="tag pay-<?= e($pt['kind']) ?>" title="<?= e(TAG_KINDS[$pt['kind']] ?? '') ?>"><?= $pt['kind'] !== 'dd' ? '<small>' . e(TAG_KIND_SHORT[$pt['kind']] ?? '') . '</small> ' : '' ?><?= e($pt['name']) ?><form method="post" action="/families/<?= $sfid ?>/tags/<?= (int) $pt['id'] ?>/remove"><?= csrf_field() ?><button class="tag-x" title="Remove <?= e($pt['name']) ?>" aria-label="Remove <?= e($pt['name']) ?>">×</button></form></span> <?php endforeach; else: ?><span class="muted small">None</span><?php endif; ?>
    </div>
    <form method="post" action="/families/<?= $sfid ?>/payref" class="side-inline payref-add"><?= csrf_field() ?><input type="hidden" name="kind" value="dd">
      <input name="ref" maxlength="20" placeholder="e.g. CS12345 or BCS12345" aria-label="DD reference" required>
      <button class="small">Add</button></form>
    <p class="side-label">Payment method</p>
    <div class="side-tags">
    <?php if ($sMeth): foreach ($sMeth as $pt): ?><span class="tag pay-<?= e($pt['kind']) ?>" title="<?= e(TAG_KINDS[$pt['kind']] ?? '') ?>"><?= $pt['kind'] !== 'dd' ? '<small>' . e(TAG_KIND_SHORT[$pt['kind']] ?? '') . '</small> ' : '' ?><?= e($pt['name']) ?><form method="post" action="/families/<?= $sfid ?>/tags/<?= (int) $pt['id'] ?>/remove"><?= csrf_field() ?><button class="tag-x" title="Remove <?= e($pt['name']) ?>" aria-label="Remove <?= e($pt['name']) ?>">×</button></form></span> <?php endforeach; else: ?><span class="muted small">None</span><?php endif; ?>
    </div>
    <form method="post" action="/families/<?= $sfid ?>/payref" class="side-inline payref-add"><?= csrf_field() ?>
      <select name="kind" aria-label="Payment method"><?php foreach (TAG_KINDS as $k => $label): if ($k === 'tag' || $k === 'dd') continue; ?><option value="<?= $k ?>"><?= e($label) ?></option><?php endforeach; ?></select>
      <input name="ref" maxlength="60" placeholder="e.g. RC 1/M £45 (blank for Option 3 / Full term)" aria-label="Details">
      <button class="small">Add</button></form>
  </section>

  <section class="card side-card">
    <h2>Information</h2>
    <dl class="side-facts">
      <dt>Date added</dt><dd><?= fdate($family['created_at'], 'd/m/Y') ?><?= $sBy ? ' by ' . e($sBy) : '' ?></dd>
      <?php if (!empty($family['updated_at'])): ?><dt>Last edited</dt><dd><?= fdate($family['updated_at'], 'd/m/Y') ?></dd><?php endif; ?>
    </dl>
  </section>
</aside>