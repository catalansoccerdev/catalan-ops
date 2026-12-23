<?php
/* Book or change a 1-1 from the customer's account (6 Nov 2026). Needs $family, $children, $o, $staffList, $slot. */
$editing = !empty($o['id']);
$fid = (int) $family['id'];
$v = fn($k) => e((string) ($o[$k] ?? ''));
$t = fn($k) => e(substr((string) ($o[$k] ?? ''), 0, 5));
$m = fn($k) => ($o[$k] ?? '') === '' || $o[$k] === null ? '' : e(number_format((float) $o[$k], 2, '.', ''));
?>
<p class="small"><a href="/families/<?= $fid ?>#one2one">&larr; <?= e($family['name']) ?></a></p>
<h1><?= $editing ? 'Change 1-1' : 'Book a 1-1' ?></h1>
<?php if ($editing && ($o['status'] ?? '') === 'cancelled'): ?><div class="flash warn">This 1-1 was cancelled.</div><?php endif; ?>
<?php if (!$editing && (string) ($o['session_date'] ?? '') !== '' && (string) $o['session_date'] < date('Y-m-d')): $o2oMon = fdate((string) $o['session_date'], 'F'); ?>
  <div class="flash warn">You're adding a 1-1 that has already happened. The invoice is dated <?= e(fdate((string) $o['session_date'], 'j F')) ?> and the coach's pay goes into <?= e($o2oMon) ?>'s pay. If the coach has already sent their invoice for <?= e($o2oMon) ?>, they'll need to send an updated one.</div>
<?php endif; ?>

<section class="card">
  <form method="post" action="<?= $editing ? '/one2one/' . (int) $o['id'] : "/families/$fid/one2one" ?>" class="stack o2o-form"><?= csrf_field() ?>
    <?php if (!$editing && ($o2oReq = (int) input('req', 0)) > 0): ?><input type="hidden" name="req" value="<?= $o2oReq ?>"><div class="flash">Approving a coach's 1-1 request. Check the customer has paid or will be invoiced, set the cost and the coach's pay, then book it.</div><?php endif; ?>
    <?php if ($slot): ?><input type="hidden" name="slot" value="<?= (int) $slot['id'] ?>"><?php endif; ?>
    <div class="row">
      <label>Child
        <select name="child_id"<?= $children ? ' required' : '' ?>>
          <?php if (count($children) !== 1): ?><option value="">Choose…</option><?php endif; ?>
          <?php foreach ($children as $ch): ?><option value="<?= (int) $ch['id'] ?>"<?= (string) $ch['id'] === (string) ($o['child_id'] ?? '') ? ' selected' : '' ?>><?= e(trim($ch['first_name'] . ' ' . $ch['last_name'])) ?></option><?php endforeach; ?>
        </select></label>
      <label>Coach
        <select name="staff_id" required><option value="">Choose…</option>
          <?php foreach ($staffList as $st): ?><option value="<?= (int) $st['id'] ?>"<?= (string) $st['id'] === (string) ($o['staff_id'] ?? '') ? ' selected' : '' ?>><?= e($st['name']) ?></option><?php endforeach; ?>
        </select></label>
    </div>
    <div class="row">
      <label>Date<input type="date" name="session_date" value="<?= $v('session_date') ?>" required></label>
      <label>Starts<input type="time" name="start_time" value="<?= $t('start_time') ?>" required></label>
      <label>Ends<input type="time" name="end_time" value="<?= $t('end_time') ?>"></label>
    </div>
    <div class="row">
      <label>Cost to the parent (£)<input name="price" inputmode="decimal" value="<?= $m('price') ?>" required size="8"></label>
      <?php if (Auth::canSeeStaffPay()): ?><label>Coach is paid (£)<input name="coach_pay" inputmode="decimal" value="<?= $m('coach_pay') ?>" required size="8"></label><?php endif; ?>
      <?php if (!$editing): ?>
        <label>Repeat
          <select name="repeat"><option value="1">Just this date</option>
            <?php for ($n = 2; $n <= 12; $n++): ?><option value="<?= $n ?>">Weekly for <?= $n ?> weeks</option><?php endfor; ?></select></label>
      <?php endif; ?>
    </div>
    <label>Note (optional)<input name="note" maxlength="255" value="<?= $v('note') ?>" placeholder="e.g. Working on weaker foot"></label>
    <?php if (!$editing && function_exists('portal_family_email')): $o2oMail = portal_family_email($family); ?>
      <label class="inline"><input type="checkbox" name="email_parent" value="1"<?= $o2oMail !== '' ? ' checked' : ' disabled' ?>>
        Email the parent that it's booked<?= function_exists('ppay_enabled') && ppay_enabled(Db::pdo(), (int) $family['id']) ? ', with a link to pay in their parent account' : '' ?>
        <?= $o2oMail !== '' ? '<span class="small muted">(' . e($o2oMail) . ')</span>' : '<span class="small muted">(no email on the account)</span>' ?></label>
    <?php endif; ?>
    <p class="muted small">The invoice and the coach's pay are dated on the day of the 1-1, so they count in that month<?= $editing ? '' : '. Weekly repeats get one invoice per 1-1' ?>.
      Leave "Ends" blank for an hour.</p>
    <?php if ($editing && !empty($invoice)): ?>
      <p class="small">Invoice: <a href="/invoices/<?= (int) $invoice['id'] ?>"><?= money($invoice['total']) ?> · <?= e(str_replace('_', ' ', (string) $invoice['status'])) ?></a>
        <?= (float) $invoice['paid_amount'] > 0.004 ? '(' . money($invoice['paid_amount']) . ' paid)' : '' ?></p>
    <?php endif; ?>
    <div class="row"><button class="primary"><?= $editing ? 'Save changes' : 'Book 1-1' ?></button></div>
  </form>
  <?php if ($editing && ($o['status'] ?? '') === 'booked'): ?>
    <form method="post" action="/one2one/<?= (int) $o['id'] ?>/cancel" class="gap-top" data-confirm="Cancel this 1-1? Its unpaid invoice is voided and the coach's pay is taken off."><?= csrf_field() ?>
      <button class="danger">Cancel this 1-1</button></form>
  <?php endif; ?>
</section>
