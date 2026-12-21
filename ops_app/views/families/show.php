<p class="crumbs"><a href="/families">Families</a></p>
<div class="card-head">
  <h1><?= e($family['name']) ?> <?= $family['membership_status'] ? status_badge($family['membership_status']) : '' ?>
    <?php if ($family['hot_lead']): ?><span class="badge hot">Hot lead</span><?php endif; ?>
    <?php $ddOpen = (int) Db::value('SELECT COUNT(*) FROM dd_failures WHERE family_id = ? AND resolved_at IS NULL', [$family['id']]); ?>
    <?php if ($ddOpen): ?><a class="badge bad" href="/reports/failed-dd">DD failed<?= $ddOpen > 1 ? ' ×' . $ddOpen : '' ?></a><?php endif; ?></h1>
  <div class="inline-form"><?php if (Auth::isAdmin()): ?><a class="btn" href="/families/<?= (int) $family['id'] ?>/merge">Merge duplicate…</a><?php endif; ?><?php if (function_exists('archive6b_has_record') && archive6b_has_record($family)): ?><a class="btn" href="/families/<?= (int)$family['id'] ?>/6b" title="Everything copied from 6B before it was switched off">6B record</a><?php endif; ?><a class="btn primary" href="/families/<?= (int) $family['id'] ?>/process-sale">Process sale</a><a class="btn" href="/families/<?= (int) $family['id'] ?>/lapse">Lapse this account</a><a class="btn" href="/sales/new?family=<?= (int) $family['id'] ?>">Log a sale</a>
<?php $ddI = function_exists('ddlink_info') ? ddlink_info($family) : null; if ($ddI): ?>
<a class="btn" href="/families/<?= (int) $family['id'] ?>/dd-link" title="Opens the Direct Debit text, filled in for this family, to check or change before sending">Send DD link<?= $ddI['last'] ? ' · sent ' . e(fdate(substr($ddI['last'], 0, 10), 'j M')) : '' ?></a>
<?php endif; ?>
<form method="post" action="/families/<?= (int) $family['id'] ?>/hot"><?= csrf_field() ?>
    <button class="<?= $family['hot_lead'] ? '' : 'hot-btn' ?>"><?= $family['hot_lead'] ? 'Remove hot lead tag' : 'Tag as hot lead' ?></button></form></div>
</div>

<?php $famTags = tags_for('family', [(int) $family['id']])[(int) $family['id']] ?? []; ?>
<div class="tag-row">
  <?= tag_chips($famTags, '/families/' . (int) $family['id'] . '/tags') ?>
  <details class="add-tag"><summary class="small">+ Tag</summary>
    <form method="post" action="/families/<?= (int) $family['id'] ?>/tags" class="inline-form"><?= csrf_field() ?>
      <input name="tag_name" list="family-tag-list" maxlength="60" placeholder="e.g. NEW" required aria-label="Tag"> <button class="small">Add</button></form>
    <datalist id="family-tag-list"><?php foreach (tag_names() as $tn): ?><option value="<?= e($tn) ?>"><?php endforeach; ?></datalist>
  </details>
</div>

<?php require __DIR__ . '/_term_attendance.php'; ?>
<?php $famDupes = merge_possible_dupes($family); if ($famDupes): ?>
<div class="dupe-banner"><b>Possible duplicate record:</b>
  <?php foreach ($famDupes as $d): ?><span class="dupe-item"><a href="/families/<?= (int) $d['id'] ?>"><?= e($d['name']) ?><?= $d['legacy_id'] ? ' (CS' . (int) $d['legacy_id'] . ')' : '' ?></a><?php if (Auth::isAdmin()): ?> <a class="btn small" href="/families/<?= (int) $family['id'] ?>/merge?with=<?= (int) $d['id'] ?>">Review &amp; merge</a><?php endif; ?></span><?php endforeach; ?>
</div>
<?php endif; ?>
<div class="fam-layout">
<?php require __DIR__ . '/_side.php'; ?>
<div class="fam-main">
<?php
$fid = (int) $family['id'];
$credit = credit_balance($fid);
$creditRows = Db::all('SELECT fc.*, u.name AS who FROM family_credits fc LEFT JOIN users u ON u.id = fc.user_id WHERE fc.family_id = ? ORDER BY fc.created_at DESC, fc.id DESC LIMIT 8', [$fid]);
$kitOrders = kit_orders_for_family($fid);
$kitItems = kit_item_options();
$unpaidInv = $credit > 0.004 ? Db::all("SELECT id, total, paid_amount, issued_on, description FROM invoices WHERE family_id = ? AND status IN ('not_paid','part_paid') ORDER BY issued_on DESC LIMIT 5", [$fid]) : [];
?>
<?php require __DIR__ . '/_famtabs.php'; ?>
<div class="grid2">
  <section class="card">
    <div class="card-head"><h2>Contact</h2><a class="btn small" href="/families/<?= (int) $family['id'] ?>/edit">Edit details</a></div>
    <dl class="facts">
      <?php if ($family['email']): ?><dt>Email</dt><dd><a href="mailto:<?= e($family['email']) ?>"><?= e($family['email']) ?></a></dd><?php endif; ?>
      <?php if ($family['email2']): ?><dt>Email 2</dt><dd><?= e($family['email2']) ?></dd><?php endif; ?>
      <?php if ($family['phone']): ?><dt>Phone</dt><dd><a href="tel:<?= e($family['phone']) ?>"><?= e($family['phone']) ?></a></dd><?php endif; ?>
      <?php if ($family['phone2']): ?><dt>Phone 2</dt><dd><?= e($family['phone2']) ?></dd><?php endif; ?>
      <?php if ($family['address1'] || $family['address2'] || $family['city'] || $family['postcode']): ?><dt>Address</dt><dd><?= e(implode(', ', array_filter([$family['address1'], $family['address2'], $family['city'], $family['postcode']]))) ?></dd><?php endif; ?>
      <?php if ($family['legacy_id']): ?><dt>CS Ref</dt><dd><?= (int) $family['legacy_id'] ?> <a class="muted small" href="https://c269.d16b.ws/contact?id=<?= (int) $family['legacy_id'] ?>" target="_blank" rel="noopener">open in 6B</a></dd><?php endif; ?>
      <dt>Direct Debit</dt><dd><?= e($family['dd_status'] ?: '—') ?></dd>
      <dt>Privacy consent</dt><dd><?= $family['privacy_consent'] ? 'Yes' : 'Not recorded' ?></dd>
    </dl>
  </section>
  <?= function_exists('dd_skip_family_panel') ? dd_skip_family_panel($family) : '' ?>
  <section class="card">
    <div class="card-head"><h2>Children</h2><a class="btn small" href="/families/<?= (int) $family['id'] ?>/children/new">+ Add child</a></div>
    <?php if (!$children): ?><p class="muted">No children linked.</p><?php endif; ?>
    <ul class="plainlist">
      <?php $fNr = lapse_children_not_renewing(array_column($children, 'id')); foreach ($children as $c): ?>
        <li><a href="/children/<?= (int) $c['id'] ?>"><?= e(trim($c['first_name'] . ' ' . $c['last_name'])) ?></a><?= isset($fNr[(int) $c['id']]) ? not_renewing_badge() : '' ?>
          <?php if ($c['date_of_birth']): ?><?php $cAge = (new DateTime($c['date_of_birth']))->diff(new DateTime('today')); ?><span class="child-age">· Age <?= (int) $cAge->y ?><?= $cAge->m ? ' <span class="small">(' . (int) $cAge->y . 'y ' . (int) $cAge->m . 'm)</span>' : '' ?></span> <span class="muted">· born <?= fdate($c['date_of_birth']) ?></span><?php endif; ?> <a class="small muted" href="/children/<?= (int) $c['id'] ?>/remove" title="Delete this child, or merge a duplicate record">remove</a>
          <?php if ($c['medical_info']): ?><span class="badge warn">Medical info</span><?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?= function_exists('pills_family_card') ? pills_family_card((int) $family['id']) : '' ?>
</div>


<div class="tab-panel" data-tab="comms" id="tab-comms">
<?php require __DIR__ . '/_comms.php'; ?>
</div>

<div class="tab-panel" data-tab="emails" id="tab-emails">
<?= function_exists('mail_family_panel') ? mail_family_panel($family) : '' ?>
<?php require __DIR__ . '/_emails.php'; ?>
</div>


<div class="tab-panel" data-tab="classes" id="tab-classes">
<section class="card">
  <?php $fcClasses = enrollable_classes(); $fcBack = '/families/' . (int) $family['id'] . '#classes'; ?>
  <div class="card-head"><h2>Classes</h2>
    <?php if ($children): ?>
    <details class="add-class"><summary class="btn small primary">+ Add a class</summary>
      <form method="post" action="/families/<?= (int) $family['id'] ?>/enrol" class="stack add-class-form"><?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= e($fcBack) ?>">
        <div class="row">
          <label>Child<select name="child_id" required><?php foreach ($children as $ch): ?><option value="<?= (int) $ch['id'] ?>"><?= e(trim($ch['first_name'] . ' ' . $ch['last_name'])) ?></option><?php endforeach; ?></select></label>
          <label class="grow">Class
            <select name="programme_id" required><option value="">Choose a class…</option>
              <?php foreach (['live' => 'Live classes', 'pending' => 'Upcoming classes', 'complete' => 'New Members / Lapsed members'] as $st => $lbl): ?><optgroup label="<?= e($lbl) ?>">
                <?php foreach ($fcClasses as $c): if ($c['status'] !== $st) continue; $full = $c['capacity'] && $c['enrolled'] >= $c['capacity']; ?>
                  <option value="<?= (int) $c['id'] ?>"<?= class_price_attrs($c) ?>><?= e($c['name']) ?> — <?= (int) $c['enrolled'] ?><?= $c['capacity'] ? '/' . (int) $c['capacity'] : '' ?><?= $full ? ' FULL' : '' ?><?= $c['price'] !== null ? ' · ' . money($c['price']) : '' ?></option>
                <?php endforeach; ?></optgroup><?php endforeach; ?>
            </select></label>
        </div>
        <div class="row">
          <label class="inline"><input type="checkbox" name="raise_invoice" value="1" checked> Raise an invoice</label>
          <label>Invoice amount (£)<input name="invoice_amount" class="enrol-amount" inputmode="decimal" placeholder="Class price" size="8"><span class="hint enrol-hint"></span></label>
          <label class="grow">Reason for a different price (optional)<input name="invoice_note" maxlength="200" placeholder="e.g. joined week 5"></label>
        </div>
        <div class="row">
          <label class="inline"><input type="checkbox" name="trial" value="1"> Trial only: add as a trialist, no invoice</label>
          <label>Trial date<input type="date" name="trial_on"></label>
          <button class="primary">Add to class</button>
        </div>
      </form>
    </details>
    <?php else: ?><span class="small muted">Add a child first to put them in a class.</span><?php endif; ?>
  </div>
  <table class="list">
    <thead><tr><th>Child</th><th>Class</th><th>Status</th><th>Ends</th><th></th></tr></thead>
    <?php foreach ($enrolments as $en): ?>
      <?php $enLeft = ($en['status'] ?? 'active') === 'left'; ?>
      <?php $enNr = !$enLeft && !empty($en['not_renewing']); ?><tr class="<?= $enLeft ? 'row-left' : 'row-prog-' . e(strtolower(trim((string) $en['programme_status']))) ?><?= $enNr ? ' row-nr' : '' ?>"><td><?= e($en['first_name']) ?><?= $enNr ? not_renewing_badge($en['not_renewing_reason'] ?? null) : '' ?><?= !empty($en['trial']) ? ' <span class="badge warn">Trial</span>' : '' ?></td><td><a href="/classes/<?= (int) $en['programme_id'] ?>"><?= e($en['programme']) ?></a><?= $enLeft && !empty($en['left_reason']) ? ' <span class="muted small">(' . e((string) $en['left_reason']) . ')</span>' : '' ?></td>
      <td><?= $enLeft ? '<span class="badge neutral">Left' . (!empty($en['left_on']) ? ' ' . fdate($en['left_on']) : '') . '</span>' : status_badge($en['programme_status']) ?></td><td><?= fdate($en['ends_on']) ?></td>
      <td><?php if (($en['status'] ?? '') === 'active' && in_array(strtolower((string) $en['programme_status']), ['live', 'pending'], true)): ?>
        <details class="move-class"><summary class="btn small">Change class</summary>
          <form method="post" action="/enrolments/<?= (int) $en['id'] ?>/move" class="stack move-class-form"><?= csrf_field() ?>
            <input type="hidden" name="back" value="<?= e($fcBack) ?>">
            <label>Move to
              <select name="programme_id" required><option value="">Choose a class…</option>
                <?php foreach (['live' => 'Live classes', 'pending' => 'Upcoming classes', 'complete' => 'New Members / Lapsed members'] as $st => $lbl): ?><optgroup label="<?= e($lbl) ?>">
                  <?php foreach ($fcClasses as $c): if ($c['status'] !== $st || (int) $c['id'] === (int) $en['programme_id']) continue; $full = $c['capacity'] && $c['enrolled'] >= $c['capacity']; ?>
                    <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?> — <?= (int) $c['enrolled'] ?><?= $c['capacity'] ? '/' . (int) $c['capacity'] : '' ?><?= $full ? ' FULL' : '' ?></option>
                  <?php endforeach; ?></optgroup><?php endforeach; ?>
              </select></label>
            <label>From<input type="date" name="moved_on" value="<?= date('Y-m-d') ?>"></label>
            <label class="inline"><input type="checkbox" name="move_invoice" value="1" checked> Move their invoice to the new class</label>
            <button class="primary">Move</button>
          </form>
        </details>
      <?php endif; ?>
      <?php if (($en['status'] ?? 'active') === 'active'): $enNm = stripos((string) $en['programme'], 'new member') !== false; ?>
        <details class="move-class"><summary class="btn small">Remove</summary>
          <form method="post" action="/enrolments/<?= (int) $en['id'] ?>/remove" class="stack move-class-form" data-confirm="Remove <?= e($en['first_name']) ?> from <?= e($en['programme']) ?>?"><?= csrf_field() ?>
            <input type="hidden" name="back" value="<?= e($fcBack) ?>">
            <p class="hint"><?= $enNm ? 'Takes them out of New Members, e.g. if they changed their mind about signing up.' : 'Takes them off the class and its register now. To keep them until the end of term, use "Not renewing" on the child\'s page instead.' ?></p>
            <label>Left on<input type="date" name="left_on" value="<?= date('Y-m-d') ?>"></label>
            <label>Why?<select name="reason"><?php foreach (LEAVING_REASONS as $lr): ?><option <?= ($enNm ? 'Joined by mistake' : '') === $lr ? 'selected' : '' ?>><?= e($lr) ?></option><?php endforeach; ?></select></label>
            <label>Details (optional)<input name="reason_other" maxlength="200" placeholder="e.g. changed their mind"></label>
            <label class="inline"><input type="checkbox" name="void_invoice" value="1"> Void their unpaid invoice for this class</label>
            <span class="hint">Invoices with any payment on them are never voided here.</span>
            <button class="danger">Remove from class</button>
          </form>
        </details>
      <?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$enrolments): ?><tr><td colspan="5" class="muted">No classes.</td></tr><?php endif; ?>
  </table>
</section>
<?php require __DIR__ . '/_suggest.php'; ?>
</div>

<div class="tab-panel" data-tab="camps" id="tab-camps">
<?php require __DIR__ . '/_camps.php'; ?>
<?php if (empty($tCamps)): ?><section class="card"><h2>Camps</h2><p class="muted">No camp bookings. <a href="/camps">Book a camp</a></p></section><?php endif; ?>
</div>


<div class="tab-panel" data-tab="one2one" id="tab-one2one">
<?php require __DIR__ . '/_one2one.php'; ?>
</div>

<div class="tab-panel" data-tab="invoices" id="tab-invoices">
<section class="card" id="invoices">
  <div class="card-head"><h2>Invoices</h2><div class="row"><a class="btn small" href="/families/<?= (int) $family['id'] ?>/payments">Payment history</a><a class="btn small" href="/invoices/new?family=<?= (int) $family['id'] ?>">+ New invoice</a></div></div>
  <?php
  // 13 Nov 2026: what was paid and when, not just "paid so far"
  $payRows = function_exists('family_payment_rows') ? family_payment_rows((int) $family['id']) : [];
  $payByInv = [];
  foreach ($payRows as $pr) { $payByInv[(int) $pr['invoice']['id']][] = $pr; }
  $payShort = fn (string $l) => preg_match('/^\s*([A-Za-z]{1,3}\d+)\./', $l, $mm) ? $mm[1] . (preg_match('/\(([^)]*\d{2,4})\)/', $l, $tt) ? ' ' . $tt[1] : '') : mb_strimwidth($l, 0, 40, '…');
  $recent = array_slice(array_reverse($payRows), 0, 8);
  ?>
  <div class="pay-timeline">
    <h3>Payments <span class="small muted"><?= count($payRows) ?> in total<?= $payRows ? ' · last ' . e(fdate((string) end($payRows)['date'])) : '' ?></span></h3>
    <?php if (!$payRows): ?><p class="muted small">No payments recorded yet.</p><?php else: ?>
    <ol class="pay-tl">
      <?php foreach ($recent as $pr): $pv = $pr['invoice']['status'] === 'void'; ?>
        <li class="<?= $pv ? 'faded' : '' ?>"><span class="pay-tl-date"><?= $pr['date'] ? e(fdate((string) $pr['date'], 'j M Y')) : '—' ?></span>
          <b><?= money($pr['amount']) ?></b> <span class="pay-tl-meth"><?= e(method_label($pr['method'])) ?></span>
          <span class="muted">for <a href="/invoices/<?= (int) $pr['invoice']['id'] ?>"><?= e($payShort((string) $pr['invoice']['label'])) ?></a><?= $pr['source'] === 'Ops' ? ($pr['who'] ? ' · recorded by ' . e($pr['who']) : '') : ' · from 6B' ?><?= $pr['note'] ? ' · ' . e($pr['note']) : '' ?></span></li>
      <?php endforeach; ?>
    </ol>
    <?php if (count($payRows) > 8): ?><p class="small"><a href="/families/<?= (int) $family['id'] ?>/payments">See all <?= count($payRows) ?> payments</a></p><?php endif; ?>
    <?php endif; ?>
  </div>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Date</th><th>For</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Owed</th><th>Status</th><th>Method</th><th>Payment</th></tr></thead>
    <?php $pmTo = function_exists('proof_to') ? proof_to($family) : ''; ?>
    <?php foreach ($invoices as $i): $iowed = $i['status'] === 'void' ? 0 : (float) $i['total'] - (float) $i['paid_amount']; ?>
      <tr class="row-inv-<?= e(strtolower((string) $i['status'])) ?>"><td class="nowrap"><a href="/invoices/<?= (int) $i['id'] ?>"><?= fdate($i['issued_on']) ?: '#' . (int) $i['id'] ?></a></td>
      <td><a href="/invoices/<?= (int) $i['id'] ?>"><?= e($i['programme'] ?: ($i['description'] ?: ($i['notes'] ?: 'Invoice'))) ?></a></td><td class="num"><?= money($i['total']) ?></td>
      <td class="num"><?= money($i['paid_amount']) ?><?php foreach ($payByInv[(int) $i['id']] ?? [] as $pp): ?><div class="pay-line"><?= $pp['date'] ? e(fdate((string) $pp['date'], 'j M')) : '—' ?> · <?= money($pp['amount']) ?> <span class="muted"><?= e(method_label($pp['method'])) ?></span></div><?php endforeach; ?></td><td class="num"><?= $iowed > 0.005 ? '<b>' . money($iowed) . '</b>' : '—' ?></td>
      <td><?= status_badge($i['status']) ?></td><td><?= e(method_label($i['method'])) ?></td>
      <td class="inv-actions"><a class="btn small" href="/invoices/<?= (int) $i['id'] ?>/edit">Edit</a><?php if ($i['status'] !== 'void' && $pmTo !== ''): ?><form method="post" action="/invoices/<?= (int) $i['id'] ?>/email" class="inline-form" data-confirm="Email this <?= $i['status'] === 'paid' ? 'receipt' : 'invoice' ?> (PDF) to <?= e($pmTo) ?>?"><?= csrf_field() ?><input type="hidden" name="back" value="/families/<?= (int) $family['id'] ?>#invoices"><button class="small" title="Email the PDF to the parent">&#9993; Email</button></form><?php endif; ?><?php if ($i['status'] !== 'void' && $iowed > 0.005): ?><details class="pay-inline"><summary class="btn small">+ Add payment</summary>
        <form method="post" action="/invoices/<?= (int) $i['id'] ?>/payments" class="pay-inline-form"><?= csrf_field() ?>
          <input type="hidden" name="back" value="/families/<?= (int) $family['id'] ?>#invoices">
          <label>£<input name="amount" inputmode="decimal" value="<?= e(number_format($iowed, 2, '.', '')) ?>" required size="7" aria-label="Amount"></label>
          <input type="date" name="paid_on" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" aria-label="Date paid">
          <select name="method" aria-label="Method"><?php foreach (PAY_METHODS as $k => $l): ?><option value="<?= $k ?>" <?= ($i['method'] ?: 'CARD') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
          <input name="note" maxlength="255" placeholder="Note (optional)" aria-label="Note">
          <button class="primary small">Record</button>
        </form></details><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$invoices): ?><tr><td colspan="8" class="muted">No invoices.</td></tr><?php endif; ?>
  </table>
  </div>
</section>
</div>

<div class="tab-panel" data-tab="credit" id="tab-credit">
<section class="card" id="credit">
  <div class="card-head"><h2>Credit</h2><b class="<?= $credit > 0.004 ? 'good-note' : 'muted' ?>"><?= money($credit) ?></b></div>
  <?php if ($unpaidInv): ?>
    <p class="small">Use it on an unpaid invoice:
    <?php foreach ($unpaidInv as $ui): ?><a href="/invoices/<?= (int) $ui['id'] ?>">#<?= (int) $ui['id'] ?> (<?= money((float) $ui['total'] - (float) $ui['paid_amount']) ?> owed)</a> <?php endforeach; ?></p>
  <?php endif; ?>
  <?php foreach ($creditRows as $cr): ?>
    <div class="note"><div class="meta"><?= fdate($cr['created_at'], 'j M Y') ?><?= $cr['who'] ? ' · ' . e($cr['who']) : '' ?></div>
      <b class="<?= (float) $cr['amount'] < 0 ? 'muted' : '' ?>"><?= (float) $cr['amount'] < 0 ? '−' . money(-(float) $cr['amount']) : '+' . money($cr['amount']) ?></b>
      <?= e($cr['reason']) ?><?php if ($cr['invoice_id']): ?> <a href="/invoices/<?= (int) $cr['invoice_id'] ?>">view invoice</a><?php endif; ?></div>
  <?php endforeach; ?>
  <details class="gap-top"><summary class="small">Add or take off credit</summary>
    <form method="post" action="/families/<?= $fid ?>/credits" class="stack"><?= csrf_field() ?>
      <div class="row">
        <label>Amount (£)<input name="amount" inputmode="decimal" required></label>
        <label>Add or take off<select name="direction"><option value="add">Add credit</option><option value="remove">Take off credit</option></select></label>
      </div>
      <input name="reason" maxlength="255" required placeholder="Why, e.g. Missed 2 sessions (injury), credit for next term">
      <button class="primary">Save</button>
    </form>
  </details>
</section>
</div>

<div class="tab-panel" data-tab="kit" id="tab-kit">
<section class="card" id="kit">
  <div class="card-head"><h2>Kit</h2><a class="small" href="/kit">All kit orders</a></div>
  <?php if (!$kitOrders): ?><p class="muted">No kit ordered.</p><?php endif; ?>
  <?php $back = '/families/' . $fid . '#kit'; foreach ($kitOrders as $o): ?>
    <div class="note <?= $o['status'] === 'cancelled' ? 'faded' : '' ?>">
      <div class="meta"><?= fdate($o['created_at']) ?> · <span class="badge <?= $o['status'] === 'ready' ? 'warn' : ($o['status'] === 'collected' ? 'good' : '') ?>"><?= e(KIT_STATUSES[$o['status']]) ?></span>
        <?= $o['paid'] ? '<span class="badge good">Paid</span>' : ($o['invoice_id'] ? '<a href="/invoices/' . (int) $o['invoice_id'] . '">Invoice #' . (int) $o['invoice_id'] . '</a>' : '') ?></div>
      <?= e($o['product']) ?><?= $o['size'] !== '' ? ' · <b>' . e($o['size']) . '</b>' : '' ?><?= (int) $o['quantity'] > 1 ? ' × ' . (int) $o['quantity'] : '' ?><?= $o['first_name'] ? ' <span class="muted">for ' . e($o['first_name']) . '</span>' : '' ?>
      <?php require APP_ROOT . '/views/kit/_order_actions.php'; ?>
    </div>
  <?php endforeach; ?>
  <?php if ($kitItems): ?>
  <details class="gap-top"><summary class="small">+ Order kit</summary>
    <form method="post" action="/families/<?= $fid ?>/kit" class="stack"><?= csrf_field() ?>
      <label>Item
        <select name="item" required><option value="">Choose…</option>
          <?php foreach ($kitItems as $it): ?><option value="<?= (int) $it['id'] ?>:<?= e($it['size']) ?>"><?= e($it['name']) ?><?= $it['size'] !== '' ? ' — ' . e($it['size']) : '' ?> (<?= (int) $it['stock'] ?> in stock<?php $ip = kit_price_for($it, (string) $it['size']); echo $ip !== null ? ', ' . money($ip) : ''; ?>)</option><?php endforeach; ?>
        </select></label>
      <div class="row">
        <label>For<select name="child_id"><option value="">—</option><?php foreach ($children as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['first_name']) ?></option><?php endforeach; ?></select></label>
        <label>Quantity<input name="quantity" type="number" min="1" max="50" value="1"></label>
        <label>Price each (£)<input name="price" inputmode="decimal" placeholder="Product price"></label>
      </div>
      <input name="note" maxlength="255" placeholder="Note (optional), e.g. name on back">
      <label class="inline"><input type="checkbox" name="raise_invoice" value="1"> Raise an invoice for it</label>
      <label class="inline"><input type="checkbox" name="paid" value="1"> Already paid</label>
      <label class="inline"><input type="checkbox" name="ready_now" value="1"> Packed and ready to collect now (takes it out of stock)</label>
      <button class="primary">Order</button>
    </form>
  </details>
  <?php else: ?><p class="small muted">Add products under <a href="/kit/stock">Kit › Products &amp; stock</a> to order kit here.</p><?php endif; ?>
</section>
</div>
</div>
</div>