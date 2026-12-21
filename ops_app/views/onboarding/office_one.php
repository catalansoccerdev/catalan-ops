<?php /* Office: one coach's onboarding (24 Nov 2026). Vars: $staff, $prog, $person, $pay, $payShown, $log, $reviewers, $contacts */
$defs = onb_steps_def(); $rows = $prog['rows']; $admin = Auth::isAdmin(); $sid = (int) $staff['id'];
$when = fn($dt) => $dt ? fdate(substr((string) $dt, 0, 10), 'j M Y') . ' ' . substr((string) $dt, 11, 5) : '';
$redo = function (string $step) use ($sid, $admin) {
    if (!$admin) { return ''; }
    return '<details class="onb-redo"><summary class="small">Ask them to do this again</summary><form method="post" action="/onboarding/' . $sid . '" class="inline-form">' . csrf_field()
        . '<input type="hidden" name="what" value="redo"><input type="hidden" name="step" value="' . e($step) . '"><input name="note" maxlength="500" placeholder="Reason (they\'ll see this)" size="40"> <button>Send back</button></form></details>';
};
?>
<p class="crumbs"><a href="/onboarding">Coach onboarding</a> · <a href="/staff/<?= $sid ?>"><?= e($staff['name']) ?></a></p>
<div class="card-head">
  <h1><?= e($staff['name']) ?> <span class="badge <?= $prog['complete'] ? 'good' : 'neutral' ?>"><?= (int) $prog['done'] ?> of <?= (int) $prog['total'] ?> done</span>
    <?php if (!(int) $person['required']): ?><span class="badge neutral">not needed</span><?php endif; ?></h1>
  <?php if ($admin): ?>
  <form method="post" action="/onboarding/<?= $sid ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="what" value="required"><input type="hidden" name="required" value="<?= (int) $person['required'] ? '0' : '1' ?>">
    <button class="small"><?= (int) $person['required'] ? 'Doesn\'t need onboarding' : 'Needs onboarding' ?></button></form>
  <?php endif; ?>
</div>
<?php if (empty($staff['coach_pin_hash'])): ?><p><span class="badge warn">No PIN</span> <?= e($staff['name']) ?> needs a personal PIN (on their <a href="/staff/<?= $sid ?>">staff page</a>) to sign in and fill these in.</p><?php endif; ?>

<?php $r = $rows['details'] ?? null; $d = $r['d'] ?? []; ?>
<section class="card">
  <h2>1. Your details <?= $r ? '<span class="small muted">sent ' . e($when($r['signed_at'])) . '</span>' : '<span class="badge neutral">not started</span>' ?></h2>
  <?php if ($r): ?>
  <div class="grid2">
    <dl class="facts">
      <dt>Full name</dt><dd><?= e($d['full_name'] ?? '') ?></dd>
      <dt>Date of birth</dt><dd><?= e(!empty($d['dob']) ? fdate($d['dob'], 'j M Y') : '') ?></dd>
      <dt>Address</dt><dd><?= nl2br(e($d['address'] ?? '')) ?><br><?= e($d['postcode'] ?? '') ?></dd>
      <dt>Mobile</dt><dd><?= e($d['phone'] ?? '') ?></dd>
      <dt>Email</dt><dd><?= e($d['email'] ?? '') ?></dd>
      <dt>Emergency contact</dt><dd><?= e($d['ec_name'] ?? '') ?> (<?= e($d['ec_rel'] ?? '') ?>)<br><?= e($d['ec_phone'] ?? '') ?></dd>
    </dl>
    <div>
      <h3>Pay details</h3>
      <?php if (!onb_can_see_pay()): ?><p class="small muted">Only logins with staff pay access can see pay details.</p>
      <?php elseif (!$pay): ?><p class="small muted">Not saved.</p>
      <?php elseif (!empty($pay['error'])): ?><p class="badge bad"><?= e($pay['error']) ?></p>
      <?php else: ?>
        <dl class="facts">
          <dt>NI number</dt><dd><?= e($payShown ? $pay['ni'] : onb_mask($pay['ni'], 3)) ?></dd>
          <dt>Account name</dt><dd><?= e($pay['acct_name']) ?></dd>
          <dt>Sort code</dt><dd><?= e($payShown ? implode('-', str_split($pay['sort'], 2)) : '••-••-' . substr($pay['sort'], -2)) ?></dd>
          <dt>Account number</dt><dd><?= e($payShown ? $pay['acct'] : onb_mask($pay['acct'], 4)) ?></dd>
        </dl>
        <?php if (!$payShown): ?><a class="btn small" href="/onboarding/<?= $sid ?>?reveal=1">Show in full</a> <span class="small muted">Viewing is logged.</span><?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
  <?= $redo('details') ?>
  <?php endif; ?>
</section>

<?php $r = $rows['safeguarding'] ?? null; ?>
<section class="card">
  <h2>2. Safeguarding induction <?= $r ? '<span class="small muted">sent ' . e($when($r['signed_at'])) . '</span>' : '<span class="badge neutral">not started</span>' ?></h2>
  <?php if ($r && $r['status'] !== 'redo'): $ans = $r['d']['answers'] ?? []; ?>
    <p>Score <b><?= (int) ($r['d']['score'] ?? 0) ?> out of 5</b> · signed &ldquo;<?= e($r['signed_name']) ?>&rdquo;</p>
    <ol class="onb-answers">
      <?php foreach (onb_sg_quiz() as $n => [$q, $opts, $right]): $a = $ans[$n] ?? ''; ?>
        <li><?= e($q) ?><br><span class="badge <?= $a === $right ? 'good' : 'bad' ?>"><?= $a === $right ? 'Right' : 'Wrong' ?></span> <?= e($a . ': ' . ($opts[$a] ?? '')) ?><?= $a !== $right ? '<br><span class="small muted">Correct: ' . e($right . ': ' . $opts[$right]) . '</span>' : '' ?></li>
      <?php endforeach; ?>
    </ol>
    <?php if ($r['status'] === 'approved'): ?>
      <p><span class="badge good">Reviewed</span> by <?= e($reviewers[(int) $r['reviewed_by']] ?? '') ?> on <?= e($when($r['reviewed_at'])) ?><?= $r['review_note'] ? '. Follow up: ' . e($r['review_note']) : '' ?></p>
    <?php elseif ($admin): ?>
      <form method="post" action="/onboarding/<?= $sid ?>" class="onb-review"><?= csrf_field() ?><input type="hidden" name="what" value="review_sg">
        <label class="check"><input type="checkbox" name="discussed" value="1" required> All answers discussed and any gaps corrected.</label>
        <label>Follow up needed (optional)<input name="note" maxlength="1000" size="60"></label>
        <button class="primary">Record manager review</button>
      </form>
    <?php endif; ?>
    <?= $redo('safeguarding') ?>
  <?php elseif ($r): ?><p><span class="badge warn">Sent back</span> <?= e((string) $r['review_note']) ?></p><?php endif; ?>
</section>

<?php $r = $rows['contract'] ?? null; ?>
<section class="card">
  <h2>3. General staff contract <?= $r ? '<span class="small muted">signed ' . e($when($r['signed_at'])) . '</span>' : '<span class="badge neutral">not signed</span>' ?></h2>
  <form method="post" action="/onboarding/<?= $sid ?>" class="inline-form onb-terms-form"><?= csrf_field() ?><input type="hidden" name="what" value="terms">
    <label>Role <input name="role" value="<?= e((string) $person['role']) ?>" maxlength="80" placeholder="e.g. Assistant coach" <?= $admin ? '' : 'disabled' ?>></label>
    <label>Start date <input type="date" name="start_date" value="<?= e((string) $person['start_date']) ?>" <?= $admin ? '' : 'disabled' ?>></label>
    <label>Individual terms document and date <input name="terms_doc" value="<?= e((string) $person['terms_doc']) ?>" maxlength="190" size="34" <?= $admin ? '' : 'disabled' ?>></label>
    <?php if ($admin): ?><button>Save</button><?php endif; ?>
  </form>
  <p class="small muted">Shown to the coach on the contract. Fill these in before they sign if you can: the copy they sign keeps what was there at the time.</p>
  <?php if ($r && $r['status'] !== 'redo'): $cd = $r['d']; ?>
    <p>Signed &ldquo;<b><?= e($r['signed_name']) ?></b>&rdquo; on <?= e($when($r['signed_at'])) ?>. At signing: role <?= e($cd['role'] ?: 'not set') ?>, start <?= e(!empty($cd['start_date']) ? fdate($cd['start_date'], 'j M Y') : 'not set') ?>, terms <?= e($cd['terms_doc'] ?: 'not set') ?>.</p>
    <?php if ($person['countersigned_at']): ?>
      <p><span class="badge good">Countersigned</span> by <?= e($person['countersign_name']) ?> (<?= e($person['countersign_role']) ?>) on <?= e($when($person['countersigned_at'])) ?></p>
    <?php elseif ($admin): ?>
      <form method="post" action="/onboarding/<?= $sid ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="what" value="countersign">
        <span>For Catalan Soccer: <b><?= e(Auth::user()['name'] ?? '') ?></b></span> <input name="cs_role" maxlength="80" placeholder="Your role, e.g. Director" required> <button class="primary">Countersign</button></form>
    <?php endif; ?>
    <?= $redo('contract') ?>
  <?php elseif ($r): ?><p><span class="badge warn">Sent back</span> <?= e((string) $r['review_note']) ?></p><?php endif; ?>
</section>

<?php $r = $rows['conduct'] ?? null; ?>
<section class="card">
  <h2>4. Conduct and standards <?= $r ? '<span class="small muted">sent ' . e($when($r['signed_at'])) . '</span>' : '<span class="badge neutral">not started</span>' ?></h2>
  <?php if ($r && $r['status'] !== 'redo'): ?>
    <p>All 33 standards read and confirmed, signed &ldquo;<?= e($r['signed_name']) ?>&rdquo;.</p>
    <?= $redo('conduct') ?>
  <?php elseif ($r): ?><p><span class="badge warn">Sent back</span> <?= e((string) $r['review_note']) ?></p><?php endif; ?>
</section>

<?php if ($log): ?>
<section class="card">
  <h2>History</h2>
  <table><tbody>
  <?php foreach ($log as $l): ?>
    <tr><td class="small"><?= e($when($l['created_at'])) ?></td><td><?= e($defs[$l['step']]['title'] ?? $l['step']) ?></td><td><?= e(['submitted' => 'Sent by coach', 'reviewed' => 'Reviewed', 'countersigned' => 'Countersigned', 'redo' => 'Sent back'][$l['action']] ?? $l['action']) ?></td><td class="small muted"><?= e($l['user_name'] ?? ($l['signed_name'] ?? '')) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</section>
<?php endif; ?>
