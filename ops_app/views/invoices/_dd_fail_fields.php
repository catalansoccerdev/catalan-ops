<div class="row">
  <label>Failed on<input type="date" name="failed_on" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></label>
  <label>Reason
    <select name="fail_reason"><option value="">Not known</option><?php foreach (DD_FAIL_REASONS as $r): ?><option><?= e($r) ?></option><?php endforeach; ?></select></label>
  <label>Chase task for
    <select name="assign_to"><option value="">Anyone</option><?php foreach ($staffUsers as $u): ?><option value="<?= (int) $u['id'] ?>"><?= e($u['name']) ?></option><?php endforeach; ?></select></label>
</div>
<label>Note (optional)<input name="fail_note" maxlength="255" placeholder="e.g. GoCardless failure email 30 Sep"></label>
<label class="inline"><input type="checkbox" name="cancel_dd" value="1"> Their Direct Debit has been cancelled — mark the family as DD cancelled</label>
