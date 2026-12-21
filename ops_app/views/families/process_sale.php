<?php $fid = (int) $family['id']; ?>
<p class="crumbs"><a href="/families/<?= $fid ?>"><?= e($family['name']) ?></a></p>
<h1>Process sale <span class="muted small"><?= e($family['name']) ?><?= $family['legacy_id'] ? ' · CS' . (int) $family['legacy_id'] : '' ?></span></h1>
<p class="muted">Work down the page, then press <b>Finalise sale</b>. Everything you enter goes onto the account notes. Any required step left blank becomes a task for you, due in 48 hours, and an audit task is raised for accounts.</p>
<?php if ($previous): ?>
  <p class="small warn-text">Already processed: <?php foreach ($previous as $i => $p): ?><?= $i ? ', ' : '' ?><?= e(fdate($p['created_at'], 'j M Y H:i')) ?> by <?= e($p['name'] ?? '?') ?><?= $p['missing'] ? ' (' . (int) $p['missing'] . ' left to do)' : '' ?><?php endforeach; ?></p>
<?php endif; ?>

<form method="post" action="/families/<?= $fid ?>/process-sale" class="ps-form" id="ps-form"><?= csrf_field() ?>

<section class="card ps-step">
  <h2><span class="ps-n">1</span> Customer status &amp; tag</h2>
  <div class="row">
    <label>Status <span class="req">required</span>
      <select name="status">
        <option value="">Choose…</option>
        <?php foreach ($statuses as $s): ?><option <?= $s === $family['membership_status'] ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
      </select></label>
    <label>Add a tag <span class="req">required</span>
      <input name="tag" list="ps-tags" maxlength="60" placeholder="e.g. RC 28/m, DEFERRED DD, CS number"></label>
    <datalist id="ps-tags"><?php foreach ($tagNames as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist>
  </div>
</section>

<section class="card ps-step">
  <h2><span class="ps-n">2</span> Direct Debit</h2>
  <label>Direct Debit proof <span class="req">required</span> <span class="small muted">paste the Smart Debit confirmation</span>
    <textarea name="dd_proof" rows="4" placeholder="Paste the Direct Debit confirmation here"></textarea></label>
  <div class="radio-row">
    <label class="inline"><input type="checkbox" name="dd_on" value="1" <?= ($family['dd_status'] ?? '') === 'DD' ? 'checked disabled' : 'checked' ?>> Switch Direct Debit on (DD)<?= ($family['dd_status'] ?? '') === 'DD' ? ' – already on' : '' ?></label>
    <label class="inline"><input type="checkbox" name="no_dd" value="1"> No Direct Debit for this customer</label>
  </div>
</section>

<section class="card ps-step">
  <h2><span class="ps-n">3</span> Payment</h2>
  <?php // 23 Nov 2026: payments already recorded for this family recently (usually taken when the sale was logged) so they aren't recorded again here
  $psRecent = Db::all("SELECT ip.amount, ip.paid_on, ip.method, i.id AS invoice_id, COALESCE(p.name, i.description, 'Invoice') AS what FROM invoice_payments ip JOIN invoices i ON i.id = ip.invoice_id LEFT JOIN programmes p ON p.id = i.programme_id WHERE i.family_id = ? AND ip.created_at >= NOW() - INTERVAL 30 DAY ORDER BY ip.created_at DESC", [(int) $family['id']]); ?>
  <?php if ($psRecent): ?>
  <div class="ps-recent warn-box"><b>Already recorded in the last 30 days</b> (e.g. taken when the sale was logged): don't record these again here.
    <ul class="small"><?php foreach ($psRecent as $rp): ?><li><?= money($rp['amount']) ?> <?= e(method_label((string) $rp['method'])) ?> on <?= e(fdate((string) $rp['paid_on'], 'j M')) ?> · invoice #<?= (int) $rp['invoice_id'] ?> <?= e((string) $rp['what']) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>
  <?php if ($invoices): ?>
  <label>Invoice <span class="small muted">the payment only goes on the invoice picked here: this term and next term are kept separate</span>
    <select name="invoice_id">
      <?php foreach ($invoices as $i): $owed = (float) $i['total'] - (float) $i['paid_amount']; ?>
        <option value="<?= (int) $i['id'] ?>" data-total="<?= e(number_format((float) $i['total'], 2, '.', '')) ?>" data-paid="<?= e(number_format((float) $i['paid_amount'], 2, '.', '')) ?>">#<?= (int) $i['id'] ?> · <?= ($i['prog_status'] ?? '') === 'pending' ? 'NEXT TERM · ' : (($i['prog_status'] ?? '') === 'live' ? 'This term · ' : '') ?><?= e($i['what']) ?> · <?= money($i['total']) ?><?= $owed > 0.004 ? ' · ' . money($owed) . ' owed' : ' · paid' ?></option>
      <?php endforeach; ?>
    </select></label>
  <?php else: ?>
    <p class="warn-text">This family has no invoice yet. Raise one from their page (or Log a sale) first, then come back.</p>
  <?php endif; ?>
  <div class="radio-row">
    <label class="inline"><input type="radio" name="pay_action" value="paid"<?= empty($psRecent) ? ' checked' : '' ?>> <?= empty($psRecent) ? 'Payment taken' : 'A new payment taken now' ?></label>
    <label class="inline"><input type="radio" name="pay_action" value="scheduled"> Card payment scheduled</label>
    <label class="inline"><input type="radio" name="pay_action" value="none"<?= empty($psRecent) ? '' : ' checked' ?>> <?= empty($psRecent) ? 'Nothing taken yet' : 'Nothing new taken (already recorded above)' ?></label>
  </div>
  <div class="row">
    <label class="ps-paid">Amount paid now (£)<input name="pay_amount" inputmode="decimal" placeholder="e.g. 80"></label>
    <?php if (!empty($psRecent)): ?><label class="inline small ps-paid"><input type="checkbox" name="confirm_new" value="1"> This is a new, separate payment (not one listed above)</label><?php endif; ?>
    <label class="ps-paid">Paid by<select name="pay_method"><option value="CARD">Card</option><option value="CASH">Cash</option><option value="BACS">Bank transfer</option></select></label>
    <label class="ps-sched">Card payment date<input type="date" name="sched_on"></label>
    <label>Balance due (shown in the message)<input name="owed_due" placeholder="e.g. 30/10/2026"></label>
  </div>
  <label>Payment proof <span class="req">required</span> <span class="small muted">paste the transaction / TXN details</span>
    <textarea name="pay_proof" rows="4" placeholder="Paste the payment or card schedule confirmation here"></textarea></label>
</section>

<section class="card ps-step">
  <h2><span class="ps-n">4</span> WhatsApp activation</h2>
  <?php // 18 Dec 2026: next term's places can go in the message too; ticked when the child has no place this term (starts next term)
    $psLiveKids = array_flip(array_map(fn($p) => $p['child'], $live));
    $psMsg = array_merge(array_map(fn($p) => $p + ['is_next' => false, 'tick' => true], $live),
        array_map(fn($p) => $p + ['is_next' => true, 'tick' => !isset($psLiveKids[$p['child']])], $next)); ?>
  <?php if ($psMsg): ?>
    <p class="small muted">Classes in the message:</p>
    <div class="radio-row">
      <?php foreach ($psMsg as $p): ?>
        <label class="inline"><input type="checkbox" name="places[]" value="<?= (int) $p['id'] ?>"<?= $p['tick'] ? ' checked' : '' ?>
          data-when="<?= e($p['when']) ?>" data-child="<?= e($p['child']) ?>" data-dates="<?= e($p['dates']) ?>" data-cls="<?= e($p['cls']) ?>"> <?= e($p['first_name']) ?> · <?= e($p['name']) ?><?= $p['is_next'] ? ' <span class="badge">Next term</span>' : '' ?></label>
      <?php endforeach; ?>
    </div>
    <?php if (!$live): ?><p class="small muted">Starts next term: the message uses next term's class.</p><?php endif; ?>
  <?php else: ?>
    <p class="warn-text">No class places on this account yet. Add the child to their class first: this term's LIVE class, or next term's PENDING class if they start next term.</p>
  <?php endif; ?>
  <div class="row">
    <label>Renewal payment amount<input name="renew_amount" value="<?= e($defaults['renew_amount']) ?>" placeholder="£170.00 approx (£95/90 Split Payments)"></label>
    <label>Renewal payment date<input type="date" name="renew_on" value="<?= e($defaults['renew_on']) ?>"></label>
    <label>Opt-out deadline<input type="date" name="optout_on" value="<?= e($defaults['optout_on']) ?>"></label>
    <label>Renewal dates included<input name="renew_dates" value="<?= e($defaults['renew_dates']) ?>" placeholder="Jan-March27"></label>
  </div>
  <label>Activation message <span class="small muted">builds itself from the boxes above; you can edit it before copying</span>
    <textarea name="activation_text" id="ps-activation" rows="22" class="ps-activation"></textarea></label>
  <div class="inline-form">
    <button type="button" class="primary" data-copy="#ps-activation">Copy for WhatsApp</button>
    <button type="button" id="ps-rebuild">Rebuild message</button>
  </div>
</section>

<section class="card ps-step">
  <h2><span class="ps-n">5</span> WhatsApp checklist</h2>
  <div class="ps-ticks">
    <?php foreach (PS_TICKS as $k => $label): ?>
      <label class="ps-tick"><input type="checkbox" name="<?= $k ?>" value="1"> <?= e($label) ?></label>
    <?php endforeach; ?>
  </div>
</section>

<section class="card ps-step">
  <h2><span class="ps-n">6</span> Finalise</h2>
  <label>Audit task goes to
    <select name="audit_user"><option value="">Anyone (unassigned)</option>
      <?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>" <?= (int) $u['id'] === $auditUser ? 'selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?>
    </select></label>
  <?php if (function_exists('portal_family_email')): $psMail = portal_family_email($family); ?>
    <label class="ps-tick"><input type="checkbox" name="welcome_email" value="1"<?= $psMail !== '' ? ' checked' : ' disabled' ?>>
      Email the "membership is live" welcome with a link to their parent account <span class="small muted">(<?= $psMail !== '' ? e($psMail) : 'no email on the account' ?>)</span></label>
  <?php endif; ?>
  <p class="small muted ps-missing" id="ps-missing"></p>
  <button class="primary big">Finalise sale</button>
  <a class="btn" href="/families/<?= $fid ?>">Cancel</a>
</section>
</form>