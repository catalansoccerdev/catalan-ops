<?php /* Book someone off. Needs $staffList (or $fixedStaff) and $leaveBack. */ ?>
<form method="post" action="/staff/leave" class="stack">
  <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($leaveBack) ?>">
  <div class="row">
    <?php if (!empty($fixedStaff)): ?><input type="hidden" name="staff_id" value="<?= (int) $fixedStaff['id'] ?>">
    <?php else: ?>
    <label>Who<select name="staff_id" required><option value="">Choose…</option><?php foreach ($staffList as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
    <label>First day off<input type="date" name="starts_on" required></label>
    <label>Last day off<input type="date" name="ends_on"><span class="hint">Leave blank for one day</span></label>
    <label>Type<select name="kind"><?php foreach (LEAVE_KINDS as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
  </div>
  <input name="note" maxlength="255" placeholder="Note (optional), e.g. family wedding, back sprain">
  <label class="inline"><input type="checkbox" name="mark_absent" value="1"> Mark any of their rota sessions in those dates as absent (not paid)</label>
  <button class="primary">Book off</button>
</form>
