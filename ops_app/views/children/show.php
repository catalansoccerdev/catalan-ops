<p class="crumbs"><?php if ($child['family_id']): ?><a href="/families/<?= (int) $child['family_id'] ?>"><?= e($child['family_name']) ?></a><?php endif; ?></p>
<div class="card-head"><h1><?= e(trim($child['first_name'] . ' ' . $child['last_name'])) ?> <?= $child['status'] ? status_badge($child['status']) : '' ?><?= isset(lapse_children_not_renewing([(int) $child['id']])[(int) $child['id']]) ? not_renewing_badge() : '' ?></h1>
<span><a class="btn" href="/children/<?= (int) $child['id'] ?>/edit">Edit details</a> <a class="btn small" href="/children/<?= (int) $child['id'] ?>/remove" title="Delete this child, or merge a duplicate record">Remove…</a></span></div>
<?php $childTags = tags_for('child', [(int) $child['id']])[(int) $child['id']] ?? []; ?>
<div class="tag-row">
  <?= tag_chips($childTags, '/children/' . (int) $child['id'] . '/tags') ?>
  <details class="add-tag"><summary class="small">+ Tag</summary>
    <form method="post" action="/children/<?= (int) $child['id'] ?>/tags" class="inline-form"><?= csrf_field() ?>
      <input name="tag_name" list="child-tag-list" maxlength="60" required aria-label="Tag"> <button class="small">Add</button></form>
    <datalist id="child-tag-list"><?php foreach (tag_names() as $tn): ?><option value="<?= e($tn) ?>"><?php endforeach; ?></datalist>
  </details>
</div>

<div class="grid2">
  <section class="card">
    <h2>Details</h2>
    <dl class="facts">
      <dt>Date of birth</dt><dd><?= fdate($child['date_of_birth']) ?: '—' ?></dd>
      <?php if (array_key_exists('gender', $child)): ?><dt>Boy or girl</dt><dd><?= e(gender_label($child['gender'])) ?><?= ($child['gender_src'] ?? '') === 'guess' ? ' <span class="small muted">(guessed from name)</span>' : '' ?>
        <details class="inline-edit"><summary class="small">Change</summary><form method="post" action="/children/<?= (int) $child['id'] ?>/gender" class="inline-form"><?= csrf_field() ?><select name="g" aria-label="Boy or girl"><?php foreach (['M' => 'Boy', 'F' => 'Girl', '' => 'Not sure'] as $gk => $gl): ?><option value="<?= $gk ?>" <?= (string) ($child['gender'] ?? '') === $gk ? 'selected' : '' ?>><?= $gl ?></option><?php endforeach; ?></select> <button class="small">Save</button></form></details></dd><?php endif; ?>
      <dt>Ability</dt><dd><?= e($child['ability'] ?: '—') ?></dd>
      <dt>Kit</dt><dd><?= e($child['kit'] ?: '—') ?></dd>
      <dt>Medical</dt>
      <dd><?php if (!$child['medical_info']): ?>None recorded
        <?php elseif ($showMedical): ?><div class="medical"><?= nl2br(e($child['medical_info'])) ?></div>
        <?php else: ?><a class="btn small" href="?medical=1">Show medical info</a> <span class="muted">(viewing is logged)</span><?php endif; ?></dd>
    </dl>
  </section>
  <section class="card">
    <h2>Notes</h2>
    <form method="post" action="/children/<?= (int) $child['id'] ?>/notes" class="stack">
      <?= csrf_field() ?><textarea name="body" rows="2" placeholder="Add a note…" required></textarea><button>Add note</button>
    </form>
    <?php foreach ($notes as $n): ?>
      <div class="note"><div class="meta"><?= e($n['author'] ?? '') ?> · <?= fdate($n['created_at'], 'j M Y H:i') ?></div><?= nl2br(e($n['body'])) ?></div>
    <?php endforeach; ?>
  </section>
</div>
<?php
$reasonSelect = function (array $reasons, string $label) {
    if (function_exists('lr_fields')) {
        return lr_fields($reasons, '', '', '', true, $reasons !== LEAVING_REASONS); // shared reasons + how they told us (leavereasons.php)
    }
    $h = '<label>' . e($label) . '<select name="reason"><option value="">Choose…</option>';
    foreach ($reasons as $r) { $h .= '<option>' . e($r) . '</option>'; }
    return $h . '</select></label><label>Details (optional)<input name="reason_other" maxlength="200"></label>';
};
// Current = still in a live or upcoming class. Old classes that finished stay under "Previous classes".
$isCurrent = fn($en) => $en['status'] === 'active' && in_array($en['programme_status'], ['live', 'pending'], true);
$current = array_filter($enrolments, $isCurrent);
$past = array_filter($enrolments, fn($en) => !$isCurrent($en));
?>
<section class="card" id="classes">
  <h2>Classes and attendance</h2>
  <div class="places">
    <?php foreach ($current as $en): $pct = $en['marked'] ? round(100 * $en['present'] / $en['marked']) : null; $eid = (int) $en['id']; ?>
      <div class="place">
        <div class="place-head">
          <div>
            <a href="/classes/<?= (int) $en['programme_id'] ?>"><b><?= e($en['programme']) ?></b></a>
            <div class="small muted"><?= fdate($en['starts_on']) ?> – <?= fdate($en['ends_on']) ?> · Attendance <?= $pct === null ? '—' : $pct . '% (' . (int) $en['present'] . '/' . (int) $en['marked'] . ')' ?></div>
          </div>
          <div class="place-status">
<?php $openSwap = Db::value("SELECT id FROM swap_requests WHERE enrolment_id = ? AND status IN ('new','offered')", [$eid]); if ($openSwap): ?><a class="badge warn" href="/swaps/<?= (int) $openSwap ?>">Swap requested</a><?php endif; ?>
            <?php if ($en['not_renewing']): $nrU = array_key_exists('not_renewing_until', $en) ? $en['not_renewing_until'] : Db::value('SELECT not_renewing_until FROM enrolments WHERE id = ?', [$eid]); ?><span class="badge warn">Not renewing</span><div class="small muted">Last session <?= e(fdate($nrU ?: $en['ends_on']) ?: 'end of term') ?></div><?= $en['not_renewing_reason'] ? '<div class="small muted">' . e($en['not_renewing_reason']) . '</div>' : '' ?>
            <?php elseif (!empty($en['trial'])): ?><?= trial_badge($en) ?><?php else: ?><span class="badge good">In class</span><?php endif; ?>
          </div>
        </div>
        <details class="place-actions"><summary class="btn small">Change…</summary>
          <div class="place-body">
<?php if (!empty($en['trial'])): ?>
<details open><summary>Trial: make them a member</summary>
<form method="post" action="/enrolments/<?= $eid ?>/convert" class="stack"><?= csrf_field() ?>
<label class="inline"><input type="checkbox" name="raise_invoice" value="1" checked> Raise the term invoice</label>
<label>Invoice amount (£)<input name="invoice_amount" inputmode="decimal" placeholder="Class price"></label>
<label>Reason for a different price (optional)<input name="invoice_note" maxlength="200" placeholder="e.g. joined week 5"></label>
<button class="primary">Make full member</button></form>
<p class="hint">Didn't join? Use "Remove from class" below with the reason "Failed trial".</p></details>
<?php endif; ?>

              <?php if ($en['not_renewing']): ?>
                <form method="post" action="/enrolments/<?= $eid ?>/not-renewing"><?= csrf_field() ?><input type="hidden" name="on" value="0">
                  <button>They're renewing after all</button></form>
              <?php else: ?>
                <details><summary>Not renewing next term</summary>
                  <form method="post" action="/enrolments/<?= $eid ?>/not-renewing" class="stack">
                    <?= csrf_field() ?><input type="hidden" name="on" value="1">
                    <p class="hint">They stay in the class (and in this term's numbers) until their last session, then come off it automatically, which frees the space. They won't be carried into next term.</p>
                    <?= $reasonSelect(NOT_RENEWING_REASONS, 'Why?') ?>
                    <label>Last session<input type="date" name="last_session" value="<?= e((string) $en['ends_on']) ?>" max="<?= e((string) $en['ends_on']) ?>"><span class="hint">Leave as the end of term, or pick an earlier date if they're stopping sooner.</span></label>
                    <?php $nrLc = function_exists('lapse_classes') ? lapse_classes() : []; if ($nrLc): $nrPick = null; foreach ($nrLc as $lc) { if (($lc['level'] ?? '') === 'Medium') { $nrPick = (int) $lc['id']; break; } } ?>
                    <label>Then move into<select name="lapse_to"><option value="">Don't move them</option><?php foreach ($nrLc as $lc): ?><option value="<?= (int) $lc['id'] ?>" <?= (int) $lc['id'] === $nrPick ? 'selected' : '' ?>><?= e($lc['name']) ?></option><?php endforeach; ?></select></label>
                    <?php endif; ?>
                    <button class="primary">Mark as not renewing</button>
                  </form></details>
              <?php endif; ?>
              <details><summary>Swap request</summary>
<form method="post" action="/enrolments/<?= $eid ?>/swap-request" class="stack">
<?= csrf_field() ?>
<p class="hint">The parent has emailed asking to move to a different day or time. Log it here, then offer classes with space.</p>
<label>What they're asking for<input name="wanted" maxlength="255" placeholder="e.g. Saturday morning, or any weekday after 5"></label>
<label>Email received<input type="date" name="received_on" value="<?= date('Y-m-d') ?>"></label>
<button class="primary">Log swap request</button>
</form></details>
<details><summary>Move to another class</summary>
                <form method="post" action="/enrolments/<?= $eid ?>/move" class="stack">
                  <?= csrf_field() ?>
                  <label>Move to
                    <select name="programme_id" required><option value="">Choose a class…</option>
                      <?php foreach (['live' => 'Live classes', 'pending' => 'Upcoming classes', 'complete' => 'New Members / Lapsed members'] as $st => $lbl): ?><optgroup label="<?= e($lbl) ?>">
                        <?php foreach ($classes as $c): if ($c['status'] !== $st || (int) $c['id'] === (int) $en['programme_id']) continue; $full = $c['capacity'] && $c['enrolled'] >= $c['capacity']; ?>
                          <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?> — <?= (int) $c['enrolled'] ?><?= $c['capacity'] ? '/' . (int) $c['capacity'] : '' ?><?= $full ? ' FULL' : '' ?></option>
                        <?php endforeach; ?></optgroup><?php endforeach; ?>
                    </select></label>
                  <label>From<input type="date" name="moved_on" value="<?= date('Y-m-d') ?>"></label>
                  <label class="inline"><input type="checkbox" name="move_invoice" value="1" checked> Move their invoice for this class to the new class</label>
                  <button class="primary">Move</button>
                </form></details>
              <details><summary>Remove from class</summary>
                <form method="post" action="/enrolments/<?= $eid ?>/remove" class="stack" data-confirm="Remove <?= e($child['first_name']) ?> from <?= e($en['programme']) ?>?">
                  <?= csrf_field() ?>
                  <p class="hint">Takes them off the class and its register now. To keep them until the end of term, use "Not renewing" instead.</p>
                  <label>Left on<input type="date" name="left_on" value="<?= date('Y-m-d') ?>"></label>
                  <?= $reasonSelect(LEAVING_REASONS, 'Why?') ?>
                  <label class="inline"><input type="checkbox" name="void_invoice" value="1"> Void their unpaid invoice for this class</label>
                  <span class="hint">Invoices with any payment on them are never voided here.</span>
                  <button class="danger">Remove from class</button>
                </form></details>
          </div>
        </details>
      </div>
    <?php endforeach; ?>
    <?php if (!$current): ?><p class="muted">Not in any class at the moment.</p><?php endif; ?>
  </div>

  <details class="enrol-new"><summary class="btn small">+ Enrol in a class</summary>
    <form method="post" action="/children/<?= (int) $child['id'] ?>/enrol" class="row">
      <?= csrf_field() ?>
      <label>Class
        <select name="programme_id" required><option value="">Choose a class…</option>
          <?php foreach (['live' => 'Live classes', 'pending' => 'Upcoming classes', 'complete' => 'New Members / Lapsed members'] as $st => $lbl): ?><optgroup label="<?= e($lbl) ?>">
            <?php foreach ($classes as $c): if ($c['status'] !== $st) continue; $full = $c['capacity'] && $c['enrolled'] >= $c['capacity']; ?>
              <option value="<?= (int) $c['id'] ?>"<?= class_price_attrs($c) ?>><?= e($c['name']) ?> — <?= (int) $c['enrolled'] ?><?= $c['capacity'] ? '/' . (int) $c['capacity'] : '' ?><?= $full ? ' FULL' : '' ?><?= $c['price'] !== null ? ' · ' . money($c['price']) : '' ?></option>
            <?php endforeach; ?></optgroup><?php endforeach; ?>
        </select></label>
      <label class="inline"><input type="checkbox" name="raise_invoice" value="1" checked> Raise an invoice</label>
<label>Invoice amount (£)<input name="invoice_amount" class="enrol-amount" inputmode="decimal" placeholder="Class price"><span class="hint enrol-hint"></span></label>
<label>Reason for a different price (optional)<input name="invoice_note" maxlength="200" placeholder="e.g. joined week 5, new member offer"></label>
      <label class="inline"><input type="checkbox" name="trial" value="1"> Trial only: add as a trialist, no invoice</label>
<label>Trial date<input type="date" name="trial_on"></label>
<button class="primary">Enrol</button>
    </form>
  </details>

  <?php if ($past): ?>
    <h3 class="gap-top">Previous classes</h3>
    <table class="list">
      <tbody>
      <?php foreach ($past as $en): $pct = $en['marked'] ? round(100 * $en['present'] / $en['marked']) : null; ?>
        <tr class="faded">
          <td><a href="/classes/<?= (int) $en['programme_id'] ?>"><?= e($en['programme']) ?></a></td>
          <td class="small"><?php if ($en['status'] === 'active'): ?>Finished <?= fdate($en['ends_on']) ?><?php elseif ($en['left_on']): ?>Left <?= fdate($en['left_on']) ?><?php endif; ?>
            <?php if ($en['moved_to'] && isset($movedTo[(int) $en['moved_to']])): ?> — moved to <a href="/classes/<?= (int) $en['moved_to'] ?>"><?= e($movedTo[(int) $en['moved_to']]) ?></a>
            <?php elseif ($en['left_reason']): ?> — <?= e($en['left_reason']) ?><?php endif; ?></td>
          <td class="num"><?= $pct === null ? '—' : $pct . '%' ?></td>
          <td><?php if ($en['status'] !== 'active' && in_array($en['programme_status'], ['live', 'pending'], true)): ?>
            <form method="post" action="/enrolments/<?= (int) $en['id'] ?>/rejoin" data-confirm="Put <?= e($child['first_name']) ?> back in <?= e($en['programme']) ?>?"><?= csrf_field() ?><button class="small">Put back in class</button></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>
<?= function_exists('prp_child_card') ? prp_child_card((int) $child['id']) : '' ?>
