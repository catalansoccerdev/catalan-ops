<?php $fid = (int) $family['id']; $today = date('Y-m-d'); ?>
<p class="crumbs"><a href="/families/<?= $fid ?>"><?= e($family['name']) ?></a></p>
<h1>Lapse this account <span class="muted small"><?= e($family['name']) ?><?= $family['legacy_id'] ? ' · CS' . (int) $family['legacy_id'] : '' ?> · <?= e($family['membership_status'] ?: 'No status') ?></span></h1>
<p class="muted">Fill in the steps, then press <b>Lapse the ticked classes</b>. Everything goes onto the account notes.</p>
<?php if ($pending): ?>
  <p class="flash bad">A lapse is already booked for <?= e(fdate($pending['effective_on'])) ?> (to <?= e($pending['to_status']) ?>). Saving this form replaces it.</p>
<?php endif; ?>

<form method="post" action="/families/<?= $fid ?>/lapse" class="ps-form"><?= csrf_field() ?>

<section class="card ps-step">
  <h2><span class="ps-n">1</span> Which classes are lapsing?</h2>
  <?php if ($places): ?>
    <input type="hidden" name="places_form" value="1">
    <ul class="plainlist">
      <?php foreach ($places as $p): ?>
        <li><label class="inline"><input type="checkbox" name="lapse_place[]" value="<?= (int) $p['id'] ?>" checked> <b><?= e($p['first_name']) ?></b> · <?= e($p['programme']) ?></label> ·
          <?php if ($p['programme_status'] === 'pending' && (!$p['starts_on'] || $p['starts_on'] > $today)): ?>
            <span class="badge bad">Next term: removed now</span> <span class="small muted">unpaid invoices for it with no payments are voided</span>
          <?php else: ?>
            <span class="badge nr-badge">⏏ Stays until the lapse date, then leaves</span>
          <?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
    <p class="hint">Untick any class they’re keeping. If they keep a class, only the ticked classes lapse and the account stays on <b><?= e($family['membership_status'] ?: 'its current status') ?></b>.</p>
  <?php else: ?><p class="muted">No current or upcoming class places.</p><?php endif; ?>
</section>

<section class="card ps-step">
  <h2><span class="ps-n">2</span> Status</h2>
  <label>Change the status to
    <select name="status" required>
      <?php foreach ($statuses as $s): ?><option <?= $s === $defaultStatus ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
    </select></label>
  <p class="hint">If the lapse takes effect later, they show as <b>Not Renewing</b> until then and change to this status on the day. If they keep a class, the status doesn’t change.</p>
</section>

<section class="card ps-step">
  <h2><span class="ps-n">3</span> Lapsed Members class</h2>
  <?php if (!$children): ?><p class="muted">No children on this account.</p><?php endif; ?>
  <?php foreach ($children as $ch): $has = (bool) array_filter($places, fn($p) => (int) $p['child_id'] === (int) $ch['id']); ?>
    <label><?= e(trim($ch['first_name'] . ' ' . $ch['last_name'])) ?>
      <select name="lapse_class[<?= (int) $ch['id'] ?>]" <?= $has ? 'required' : '' ?>>
        <option value=""><?= $has ? 'Choose soft, medium or hard…' : 'Not a member: don\'t add' ?></option>
        <?php foreach ($classes as $c): ?><option value="<?= (int) $c['id'] ?>"><?= $c['level'] ? e(strtoupper($c['level'])) . ' · ' : '' ?><?= e($c['name']) ?></option><?php endforeach; ?>
        <?php if ($has): ?><option value="0">Don't put them in a Lapsed Members class</option><?php endif; ?>
      </select></label>
  <?php endforeach; ?>
  <p class="hint">They go into this class when the lapse takes effect. No invoice is raised. Only for a child with no class left after the lapse.</p>
</section>

<section class="card ps-step">
  <h2><span class="ps-n">4</span> When does the lapse take effect?</h2>
  <label>Lapse from<input type="date" name="effective_on" value="<?= e($today) ?>" required></label>
  <p class="hint">Today = they lapse straight away and leave their class now.
    <?php if ($termEnd): ?>A later date (e.g. the end of term, <b><?= e(fdate($termEnd)) ?></b>) = they stay in their class until then, greyed out with a ⏏ Not renewing icon.<?php else: ?>A later date = they stay in their class until then, greyed out with a ⏏ Not renewing icon.<?php endif; ?></p>
</section>

<section class="card ps-step">
  <h2><span class="ps-n">5</span> Why are they leaving?</h2>
  <?php $pf = $prefill ?? []; ?>
  <?php if (!empty($pf['from'])): ?><p class="hint"><?= e($pf['from']) ?></p><?php endif; ?>
  <?php if (!empty($pf['req'])): ?><input type="hidden" name="req" value="<?= (int) $pf['req'] ?>"><?php endif; ?>
  <?php if (!empty($pf['msg'])): ?><input type="hidden" name="msg" value="<?= (int) $pf['msg'] ?>"><?php endif; ?>
  <div class="row">
    <?php if (function_exists('lr_fields')): ?>
      <?= lr_fields(NOT_RENEWING_REASONS, (string) ($pf['reason'] ?? ''), (string) ($pf['told'] ?? ''), (string) ($pf['detail'] ?? '')) ?>
    <?php else: ?>
      <label>Reason<select name="reason"><option value="">Choose…</option><?php foreach (NOT_RENEWING_REASONS as $r): ?><option><?= e($r) ?></option><?php endforeach; ?></select></label>
      <label class="grow">Details (optional)<input name="reason_other" maxlength="200"></label>
    <?php endif; ?>
  </div>
  <p class="hint">Counted on Reports → Leavers. Pick "Didn't say" if they gave no reason.</p>
</section>


<div class="row actions">
  <button class="primary big">Lapse the ticked classes</button>
  <a class="btn" href="/families/<?= $fid ?>">Cancel</a>
</div>
</form>
