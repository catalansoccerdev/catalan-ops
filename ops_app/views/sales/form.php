<?php
$s = $sale ?? ($prefill ?? []);
$v = fn(string $k, $d = '') => $s[$k] ?? $d;
$m = fn(string $k) => isset($s[$k]) && (float) $s[$k] > 0 ? number_format((float) $s[$k], 2, '.', '') : '';
$action = $sale ? '/sales/' . (int) $sale['id'] : '/sales';
$payNow = $sale ? ($sale['payment'] === 'link' ? 'link' : ($sale['payment'] === 'cash' ? 'cash' :  ($sale['payment'] === 'none' ? 'none' : ($sale['payment'] === 'part' ? 'part' : 'full')))) : ''; // 16 Nov 2026: nothing ticked for a new sale
?>
<p class="crumbs"><a href="/sales">Sales</a></p>
<h1><?= $sale ? 'Edit sale' : 'Log a sale' ?></h1>

<?php if (!$sale && !$family): ?>
<section class="card">
  <h2>Who was it?</h2>
  <form method="get" action="/sales/new" class="inline-form">
    <input name="q" value="<?= e($q) ?>" placeholder="Parent or child name, email, phone or CS ref" aria-label="Find family" autofocus>
    <button class="primary">Find</button>
  </form>
  <?php if ($q !== ''): ?>
    <?php if ($matches): ?>
      <table class="list gap-top">
      <?php foreach ($matches as $f): ?>
        <tr><td><b><?= e($f['name']) ?></b> <?= $f['membership_status'] ? status_badge($f['membership_status']) : '' ?>
          <div class="small muted"><?= e(implode(' · ', array_filter([$f['legacy_id'] ? 'CS ' . $f['legacy_id'] : null, $f['email'], $f['phone']]))) ?></div></td>
          <td class="num"><a class="btn small primary" href="/sales/new?family=<?= (int) $f['id'] ?>">Log sale</a></td></tr>
      <?php endforeach; ?>
      </table>
    <?php else: ?><p class="muted">No family found. You can still log it below with their names.</p><?php endif; ?>
  <?php endif; ?>
  <p class="small muted">Tip: on a family's page, use <b>Log a sale</b> to skip this step.</p>
</section>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" class="card stack sale-form">
  <?= csrf_field() ?>
  <?php if ($family): ?>
    <input type="hidden" name="family_id" value="<?= (int) $family['id'] ?>">
    <?php if ($v('child_name') !== '' && !$v('child_id')): ?><input type="hidden" name="child_name" value="<?= e($v('child_name')) ?>"><?php endif; ?>
    <div class="card-head"><h2><a href="/families/<?= (int) $family['id'] ?>"><?= e($family['name']) ?></a> <?= $family['membership_status'] ? status_badge($family['membership_status']) : '' ?></h2>
      <?php if (!$sale): ?><a class="small" href="/sales/new">Different family</a><?php endif; ?></div>
    <?php if ($children): ?>
    <div class="row">
      <label>Child
        <select name="child_id">
          <option value="">—</option>
          <?php foreach ($children as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $v('child_id', count($children) === 1 ? $c['id'] : 0) === (int) $c['id'] ? 'selected' : '' ?>><?= e(trim($c['first_name'] . ' ' . $c['last_name'])) ?></option><?php endforeach; ?>
        </select></label>
    </div>
    <?php endif; ?>
    <?php if (!$sale): ?>
    <details <?= $children ? '' : 'open' ?>><summary class="small"><?= $children ? 'Or add a new child' : 'Child (not in Ops yet)' ?></summary>
      <div class="row gap-top">
        <label>First name<input name="new_first_name" maxlength="120"></label>
        <label>Last name<input name="new_last_name" maxlength="120" value="<?= e(trim((string) strrchr(' ' . $family['name'], ' '))) ?>"></label>
        <label>Date of birth<input type="date" name="new_date_of_birth"></label>
      </div>
      <p class="small muted">Leave the Child dropdown on — to use this instead.</p>
    </details>
    <?php endif; ?>
  <?php else: ?>
    <div class="row">
      <label>Parent name<input name="parent_name" value="<?= e($v('parent_name')) ?>" maxlength="190"></label>
      <label>Child name<input name="child_name" value="<?= e($v('child_name')) ?>" maxlength="190"></label>
      <label>CS Ref (if known)<input name="cs_ref" value="<?= e((string) $v('cs_ref')) ?>" inputmode="numeric" maxlength="7"></label>
    </div>
  <?php endif; ?>

  <div class="row">
    <label>Sold by
      <select name="seller" required>
        <option value="">Choose…</option>
        <?php foreach ($people as $p): ?><option <?= $v('seller', $defaultSeller) === $p ? 'selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?>
      </select></label>
    <label>Date<input type="date" name="sale_date" value="<?= e($v('sale_date', date('Y-m-d'))) ?>" required></label>
    <label>Where the enquiry came from
      <select name="source">
        <option value="">—</option>
        <?php $src = (string) $v('source'); foreach (array_unique(array_merge(SALE_SOURCES, $src !== '' ? [$src] : [])) as $o): ?><option <?= strcasecmp($src, $o) === 0 ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?>
      </select></label>
  </div>

  <div class="row">
    <label>Class
      <select name="programme_id" class="sale-class">
        <option value="">—</option>
        <?php foreach ($classes as $c): ?><option value="<?= (int) $c['id'] ?>" data-price="<?= $c['price'] !== null ? e(number_format((float) $c['price'], 2, '.', '')) : '' ?>" <?= (int) $v('programme_id') === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?><?= $c['status'] === 'pending' ? ' (upcoming)' : '' ?></option><?php endforeach; ?>
      </select></label>
    <?php if ($sale && !$sale['programme_id'] && $sale['class_label']): ?><label>Class (from sheet)<input name="class_label" value="<?= e($sale['class_label']) ?>" maxlength="80"></label><?php endif; ?>
    <label>Membership
      <select name="membership">
        <option value="">—</option>
        <?php foreach (SALE_MEMBERSHIPS as $o): ?><option <?= $v('membership') === $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?>
      </select></label>
  </div>

  <fieldset><legend>Outcome</legend>
    <div class="radio-row">
    <?php foreach (SALE_OUTCOMES as $k => $label): ?>
      <label class="inline"><input type="radio" name="outcome" value="<?= $k ?>" <?= $v('outcome', 'converted') === $k ? 'checked' : '' ?>> <?= e($k === 'converted' ? 'New member' : $label) ?></label>
    <?php endforeach; ?>
    </div>
  </fieldset>

  <?php $openTrials = (!$sale && $family && function_exists('sales_open_trials')) ? sales_open_trials((int) $family['id']) : []; if ($openTrials):
    $convPick = (int) ($s['convert_id'] ?? 0) ?: (count($openTrials) === 1 ? (int) $openTrials[0]['id'] : 0); ?>
  <fieldset class="sale-convert"><legend>Converting a trial? <span class="small muted">(New member only)</span></legend>
    <?php foreach ($openTrials as $t): ?>
      <label class="inline"><input type="radio" name="convert_trial" value="<?= (int) $t['id'] ?>" <?= $convPick === (int) $t['id'] ? 'checked' : '' ?>>
        Yes, convert <?= e($t['child_name'] ?: 'their') ?>'s trial<?= $t['class_name'] ? ' in ' . e(strtok((string) $t['class_name'], ' ')) : '' ?> on <?= e(fdate($t['sale_date'], 'j M')) ?> (<?= e($t['seller']) ?>)</label>
    <?php endforeach; ?>
    <label class="inline"><input type="radio" name="convert_trial" value="0" <?= $convPick ? '' : 'checked' ?>> No, this is a separate new sale</label>
    <p class="small muted">Converting turns the trial sale into this member sale, so it counts once: as a new member in the week of the trial, with the payment and invoice from this form.</p>
  </fieldset>
  <?php endif; ?>

  <fieldset><legend>Payment <span class="small muted">(pick one)</span></legend>
    <div class="radio-row">
      <label class="inline"><input required type="radio" name="payment" value="full" <?= $payNow === 'full' ? 'checked' : '' ?>> Full payment taken</label>
      <label class="inline"><input required type="radio" name="payment" value="part" <?= $payNow === 'part' ? 'checked' : '' ?>> Part payment taken</label>
      <label class="inline"><input required type="radio" name="payment" value="link" <?= $payNow === 'link' ? 'checked' : '' ?>> Link sent to pay later</label>
      <label class="inline"><input required type="radio" name="payment" value="cash" <?= $payNow === 'cash' ? 'checked' : '' ?>> Paying cash in person</label>
      <label class="inline"><input required type="radio" name="payment" value="none" <?= $payNow === 'none' ? 'checked' : '' ?>> No payment (trial)</label>
    </div>
    <div class="row">
      <label>Invoice total (£)<input name="invoice_total" class="sale-total" inputmode="decimal" value="<?= e($m('invoice_total')) ?>" placeholder="e.g. 130"></label>
      <label>Paid today (£)<input name="paid_now" class="sale-paid" inputmode="decimal" value="<?= e($m('paid_now')) ?>" placeholder="0"></label>
      <label>Paid by<select name="pay_method"><?php foreach (SALE_PAY_METHODS as $k => $label): ?><option value="<?= $k ?>"><?= $label ?></option><?php endforeach; ?></select></label>
      <label>Due date for link / cash (optional)<input type="date" name="link_due_on" value="<?= e((string) $v('link_due_on')) ?>"></label>
    </div>
    <details <?= $m('next_invoice') !== '' || $m('next_paid') !== '' ? 'open' : '' ?>><summary class="small">Also sold next term</summary>
<p class="small muted">Picking this term’s class picks next term’s version here automatically. Logging the sale puts the child in it too, and raises next term’s invoice for the amount below.</p>
      <div class="row gap-top">
        <label>Next term’s class<select name="next_programme_id" class="sale-next-class"><option value="">—</option><?php foreach ($classes as $c): if (($c['status'] ?? '') !== 'pending') { continue; } ?><option value="<?= (int) $c['id'] ?>" data-price="<?= $c['price'] !== null ? e(number_format((float) $c['price'], 2, '.', '')) : '' ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
<label>Next term invoice (£)<input name="next_invoice" inputmode="decimal" value="<?= e($m('next_invoice')) ?>"></label>
        <label>Paid towards next term (£)<input name="next_paid" inputmode="decimal" value="<?= e($m('next_paid')) ?>"></label>
      </div>
    </details>
    <p class="small muted sale-owing"></p>
  </fieldset>

  <?php if (!$sale && $family): ?>
  <details class="sale-second"><summary><b>+ Add a second class</b> <span class="small muted">(same child, its own invoice)</span></summary>
    <div class="row gap-top">
      <label>Second class
        <select name="programme_id2" class="sale-class2">
          <option value="">—</option>
          <?php foreach ($classes as $c): ?><option value="<?= (int) $c['id'] ?>" data-price="<?= $c['price'] !== null ? e(number_format((float) $c['price'], 2, '.', '')) : '' ?>"><?= e($c['name']) ?><?= $c['status'] === 'pending' ? ' (upcoming)' : '' ?></option><?php endforeach; ?>
        </select></label>
      <label>Invoice total (£)<input name="invoice_total2" class="sale-total2" inputmode="decimal" placeholder="e.g. 130"></label>
      <label>Paid today (£)<input name="paid_now2" class="sale-paid2" inputmode="decimal" placeholder="0"></label>
    </div>
    <details class="sale-next"><summary class="small">Also sold next term for the second class</summary>
      <p class="small muted">Picking the second class picks next term’s version here automatically. Logging the sale puts the child in it too, and raises its own next-term invoice.</p>
      <div class="row gap-top">
        <label>Next term’s class<select name="next_programme_id2" class="sale-next-class2"><option value="">—</option><?php foreach ($classes as $c): if (($c['status'] ?? '') !== 'pending') { continue; } ?><option value="<?= (int) $c['id'] ?>" data-price="<?= $c['price'] !== null ? e(number_format((float) $c['price'], 2, '.', '')) : '' ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
        <label>Next term invoice (£)<input name="next_invoice2" inputmode="decimal"></label>
        <label>Paid towards next term (£)<input name="next_paid2" inputmode="decimal"></label>
      </div>
    </details>
    <p class="small muted sale-owing2"></p>
    <p class="small muted">Uses the same outcome, payment choice and "Paid by" as above. Logged as its own sale ("Additional Class") with its own invoice.</p>
  </details>
  <?php endif; ?>

  <div class="row">
    <label>Call audit
      <select name="audit_ok">
        <option value="">Not done yet</option>
        <?php foreach (['yes' => 'Pass', 'no' => 'Fail', 'na' => 'N/A'] as $k => $label): ?><option value="<?= $k ?>" <?= $v('audit_ok') === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
      </select></label>
    <label class="grow">Note<input name="note" value="<?= e($v('note')) ?>" maxlength="255"></label>
  </div>

  <?php if (!$sale && $family): ?>
    <label class="inline"><input type="checkbox" name="enrol" value="1" checked> Put the child in the class. New member: raise the invoice for the total and record what was paid today. Trial: add them as a trialist (counts towards the class limit; no invoice unless you tick the box below)</label>
<label>Trial date (trials only)<input type="date" name="trial_on"></label>
    <label class="inline"><input type="checkbox" name="trial_invoice" value="1"> Trial: also raise an invoice now for the invoice total above, for the parent to pay later (anything in "Paid today" is recorded on it)</label>
    <label class="inline"><input type="checkbox" name="update_status" value="1" checked> Update the family's status (new member → Active Member, trial → TRIALIST)</label>
  <?php elseif (!$sale): ?>
    <p class="small muted">Pick the family at the top to enrol the child and raise the invoice in the same step.</p>
  <?php endif; ?>
  <?php if ($sale && $invoice): ?>
    <p class="small">This sale raised <a href="/invoices/<?= (int) $invoice['id'] ?>">invoice #<?= (int) $invoice['id'] ?></a> (<?= money($invoice['paid_amount']) ?> paid of <?= money($invoice['total']) ?>). Changes here don't alter the invoice: record payments or edit it on the invoice.</p>
  <?php endif; ?>

  <div class="row actions">
    <button class="primary"><?= $sale ? 'Save changes' : 'Log sale' ?></button>
    <a href="/sales">Cancel</a>
  </div>
</form>

<?php if ($sale): ?>
<details class="confirm"><summary class="small">Delete this sale</summary>
  <form method="post" action="/sales/<?= (int) $sale['id'] ?>/delete"><?= csrf_field() ?><span>Delete this sale record? Nothing else changes.</span> <button class="danger small">Delete</button></form>
</details>
<?php endif; ?>