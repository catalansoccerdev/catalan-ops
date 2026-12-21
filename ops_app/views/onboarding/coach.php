<?php
/* Coach onboarding (24 Nov 2026). Vars: $me, $step, $prog, $person, $contacts, $blocked, $errors, $old */
$defs = onb_steps_def();
$rows = $prog['rows'];
$err = fn($k) => !empty($errors[$k]) ? '<span class="onb-err">' . e($errors[$k]) . '</span>' : '';
$row = $step !== '' ? ($rows[$step] ?? null) : null;
$done = $row && onb_step_done($row);
$editing = $step === 'details' && (string) input('edit', '') === '1';
$showForm = $step !== '' && (!$done || $editing || $errors);
$det = $rows['details']['d'] ?? [];
$fullName = (string) ($det['full_name'] ?? $me['name']);
$v = function (string $k, string $fallback = '') use ($old, $det) { return (string) ($old[$k] ?? $det[$k] ?? $fallback); };
?>
<header class="cl-top">
  <div>
    <div class="cl-eyebrow">Catalan Soccer / Coaching Lab</div>
    <h1>Getting <span>started</span></h1>
  </div>
  <?php if ($step !== ''): ?><a class="cl-btn" href="/coach/onboarding">&larr; All steps</a><?php elseif (!$blocked): ?><a class="cl-btn" href="/coach/me">&larr; My shifts</a><?php endif; ?>
</header>
<main class="cl-wrap onb">
<?php if ($step === ''): ?>
  <div class="cl-card">
    <h2 class="cl-h">Hi <?= e(explode(' ', trim($me['name']))[0]) ?></h2>
    <?php if ($prog['complete']): ?>
      <p>You've completed all <?= (int) $prog['total'] ?> steps. Thank you. You can open any of them below to read what you signed.</p>
    <?php else: ?>
      <p>Before you work with Catalan Soccer we need a few things from you. It takes about 15 minutes. <?= $blocked ? '<b>You\'ll be able to use the rest of the coach area once all ' . (int) $prog['total'] . ' steps are done.</b>' : '' ?></p>
    <?php endif; ?>
    <div class="onb-bar" aria-label="<?= (int) $prog['done'] ?> of <?= (int) $prog['total'] ?> done"><i style="width:<?= (int) round($prog['done'] / max(1, $prog['total']) * 100) ?>%"></i></div>
    <p class="small cl-muted"><?= (int) $prog['done'] ?> of <?= (int) $prog['total'] ?> done</p>
  </div>
  <div class="onb-steps">
    <?php foreach ($defs as $k => $d): $r = $rows[$k] ?? null; $ok = onb_step_done($r); $redo = ($r['status'] ?? '') === 'redo'; ?>
      <a class="onb-step<?= $ok ? ' done' : '' ?><?= $redo ? ' redo' : '' ?>" href="/coach/onboarding/<?= e($k) ?>">
        <span class="n"><?= $ok ? '&#10003;' : (int) $d['n'] ?></span>
        <span class="t"><b><?= e($d['title']) ?></b><small><?= $redo ? 'The office has asked you to do this again' . (!empty($r['review_note']) ? ': ' . e($r['review_note']) : '.') : ($ok ? 'Done ' . e(fdate(substr((string) $r['signed_at'], 0, 10), 'j M Y')) : e($d['blurb'])) ?></small></span>
        <span class="go"><?= $ok ? 'View' : ($redo ? 'Redo' : 'Start') ?> &rarr;</span>
      </a>
    <?php endforeach; ?>
  </div>
  <?php if ($blocked): ?>
    <form method="post" action="/coach/me/out" class="onb-out"><?= csrf_field() ?><button class="cl-btn small">Not you? Sign out</button></form>
  <?php endif; ?>

<?php else: $d = $defs[$step]; ?>
  <p class="cl-eyebrow">Step <?= (int) $d['n'] ?> of <?= count($defs) ?></p>
  <h2 class="onb-title"><?= e($d['title']) ?></h2>
  <?php if (($row['status'] ?? '') === 'redo'): ?><div class="cl-card onb-note"><b>The office has asked you to do this again.</b><?= !empty($row['review_note']) ? '<br>' . e($row['review_note']) : '' ?></div><?php endif; ?>
  <?php if ($errors): ?><p class="cl-error">Some answers need checking. They're marked in red below.</p><?php endif; ?>

  <?php if ($step === 'details'): ?>
    <?php if ($showForm): ?>
    <form method="post" action="/coach/onboarding/details" class="onb-form" autocomplete="on"><?= csrf_field() ?>
      <div class="cl-card">
        <h3>About you</h3>
        <label>Full name<input name="full_name" value="<?= e($v('full_name', $me['name'])) ?>" maxlength="120" required autocomplete="name"><?= $err('full_name') ?></label>
        <label>Date of birth<input type="date" name="dob" value="<?= e($v('dob')) ?>" required autocomplete="bday"><?= $err('dob') ?></label>
        <label>Address<textarea name="address" rows="3" maxlength="300" required autocomplete="street-address"><?= e($v('address')) ?></textarea><?= $err('address') ?></label>
        <label>Postcode<input name="postcode" value="<?= e($v('postcode')) ?>" maxlength="12" required autocomplete="postal-code"><?= $err('postcode') ?></label>
        <label>Mobile number<input type="tel" name="phone" value="<?= e($v('phone', (string) ($me['phone'] ?? ''))) ?>" maxlength="30" required autocomplete="tel"><?= $err('phone') ?></label>
        <label>Email<input type="email" name="email" value="<?= e($v('email', (string) ($me['email'] ?? ''))) ?>" maxlength="190" required autocomplete="email"><?= $err('email') ?></label>
      </div>
      <div class="cl-card">
        <h3>Emergency contact</h3>
        <label>Name<input name="ec_name" value="<?= e($v('ec_name')) ?>" maxlength="120" required><?= $err('ec_name') ?></label>
        <label>Relationship to you<input name="ec_rel" value="<?= e($v('ec_rel')) ?>" maxlength="60" required placeholder="e.g. Mum, partner"><?= $err('ec_rel') ?></label>
        <label>Phone number<input type="tel" name="ec_phone" value="<?= e($v('ec_phone')) ?>" maxlength="30" required><?= $err('ec_phone') ?></label>
      </div>
      <div class="cl-card">
        <h3>Pay details</h3>
        <p class="small cl-muted">Stored securely and only seen by the people who run payroll.<?= $editing ? ' You need to enter these again to save changes.' : '' ?></p>
        <label>National Insurance number<input name="ni" maxlength="13" required autocomplete="off" autocapitalize="characters" placeholder="QQ 12 34 56 C"><?= $err('ni') ?></label>
        <label>Name on the bank account<input name="acct_name" value="<?= e((string) ($old['acct_name'] ?? '')) ?>" maxlength="120" required autocomplete="off"><?= $err('acct_name') ?></label>
        <div class="onb-two">
          <label>Sort code<input name="sort" inputmode="numeric" maxlength="8" required autocomplete="off" placeholder="12-34-56"><?= $err('sort') ?></label>
          <label>Account number<input name="acct" inputmode="numeric" maxlength="10" required autocomplete="off" placeholder="12345678"><?= $err('acct') ?></label>
        </div>
      </div>
      <button class="cl-btn primary onb-go">Save and continue</button>
    </form>
    <?php else: ?>
      <div class="cl-card onb-ro">
        <dl>
          <dt>Full name</dt><dd><?= e($det['full_name'] ?? '') ?></dd>
          <dt>Date of birth</dt><dd><?= e(!empty($det['dob']) ? fdate($det['dob'], 'j M Y') : '') ?></dd>
          <dt>Address</dt><dd><?= e(($det['address'] ?? '') . ' ' . ($det['postcode'] ?? '')) ?></dd>
          <dt>Mobile</dt><dd><?= e($det['phone'] ?? '') ?></dd>
          <dt>Email</dt><dd><?= e($det['email'] ?? '') ?></dd>
          <dt>Emergency contact</dt><dd><?= e(($det['ec_name'] ?? '') . ' (' . ($det['ec_rel'] ?? '') . ') ' . ($det['ec_phone'] ?? '')) ?></dd>
          <dt>Pay details</dt><dd>Saved securely</dd>
        </dl>
        <a class="cl-btn" href="/coach/onboarding/details?edit=1">Change my details</a>
      </div>
    <?php endif; ?>

  <?php elseif ($step === 'safeguarding'): $quiz = onb_sg_quiz(); $ans = $old['answers'] ?? ($row['d']['answers'] ?? []); ?>
    <p class="cl-muted">For Catalan Soccer classes, camps and other activities. Read the guidance, answer five questions and go through your answers with your manager.</p>
    <div class="onb-doc">
      <?php foreach (onb_sg_sections() as $i => [$h, $paras]): ?>
        <section class="cl-card"><h3><?= $i + 1 ?>. <?= e($h) ?></h3><?php foreach ($paras as $para): ?><p><?= e($para) ?></p><?php endforeach; ?></section>
      <?php endforeach; ?>
      <section class="cl-card onb-contacts">
        <h3>Your safeguarding contacts</h3>
        <dl>
          <dt>Safeguarding lead</dt><dd><?= e($contacts['onb_sg_lead'] ?: 'Ask the office') ?><?= $contacts['onb_sg_phone'] ? '<br><a href="tel:' . e(preg_replace('/\s+/', '', $contacts['onb_sg_phone'])) . '">' . e($contacts['onb_sg_phone']) . '</a>' : '' ?><?= $contacts['onb_sg_email'] ? '<br>' . e($contacts['onb_sg_email']) : '' ?></dd>
          <dt>Alternative senior contact</dt><dd><?= e($contacts['onb_sg_alt'] ?: 'Ask the office') ?><?= $contacts['onb_sg_alt_phone'] ? '<br><a href="tel:' . e(preg_replace('/\s+/', '', $contacts['onb_sg_alt_phone'])) . '">' . e($contacts['onb_sg_alt_phone']) . '</a>' : '' ?><?= $contacts['onb_sg_alt_email'] ? '<br>' . e($contacts['onb_sg_alt_email']) : '' ?></dd>
          <?php if ($contacts['onb_sg_policy']): ?><dt>Full policy</dt><dd><?= e($contacts['onb_sg_policy']) ?></dd><?php endif; ?>
        </dl>
        <h3>External reporting contacts</h3>
        <dl><?php foreach (onb_sg_external() as [$a, $b]): ?><dt><?= e($a) ?></dt><dd><?= e($b) ?></dd><?php endforeach; ?></dl>
      </section>
    </div>
    <?php if ($showForm): ?>
    <form method="post" action="/coach/onboarding/safeguarding" class="onb-form"><?= csrf_field() ?>
      <h3 class="cl-h">Safeguarding questions</h3>
      <?php foreach ($quiz as $n => [$q, $opts]): ?>
        <fieldset class="cl-card onb-q"><legend><?= (int) $n ?>. <?= e($q) ?></legend>
          <?php foreach ($opts as $l => $t): ?><label class="onb-opt"><input type="radio" name="q<?= (int) $n ?>" value="<?= e($l) ?>" <?= ($ans[$n] ?? '') === $l ? 'checked' : '' ?> required> <span><?= e($t) ?></span></label><?php endforeach; ?>
          <?= $err('q' . $n) ?>
        </fieldset>
      <?php endforeach; ?>
      <div class="cl-card">
        <label class="onb-opt"><input type="checkbox" name="confirm" value="1" required> <span>I have read and understood this guidance, know how to report a concern and agree to follow Catalan Soccer's safeguarding procedures.</span></label><?= $err('confirm') ?>
        <label>Type your full name<input name="signed_name" value="<?= e((string) ($old['signed_name'] ?? $fullName)) ?>" maxlength="160" required></label><?= $err('signed_name') ?>
      </div>
      <button class="cl-btn primary onb-go">Send my answers</button>
    </form>
    <?php else: $score = (int) ($row['d']['score'] ?? 0); ?>
      <div class="cl-card onb-ro">
        <h3>Your answers</h3>
        <?php foreach ($quiz as $n => [$q, $opts, $right]): $a = $ans[$n] ?? ''; ?>
          <p><b><?= (int) $n ?>. <?= e($q) ?></b><br><?= $a === $right ? '&#10003;' : '&#10007;' ?> <?= e($opts[$a] ?? '') ?></p>
        <?php endforeach; ?>
        <p>Score <b><?= $score ?> out of 5</b>. Signed by <?= e($row['signed_name']) ?> on <?= e(fdate(substr((string) $row['signed_at'], 0, 10), 'j M Y')) ?>.</p>
        <p class="cl-muted"><?= $row['status'] === 'approved' ? 'Reviewed with a manager.' : 'A manager will go through your answers with you.' ?></p>
      </div>
    <?php endif; ?>

  <?php elseif ($step === 'contract'): $cd = $done && !$showForm ? ($row['d'] ?? []) : []; ?>
    <div class="onb-doc">
      <div class="cl-card">
        <p><?= e(onb_contract_intro()) ?></p>
        <p class="small"><?= e(onb_contract_party()) ?></p>
        <dl class="onb-terms">
          <dt>Staff member</dt><dd><?= e($cd['staff_name'] ?? $fullName) ?></dd>
          <dt>Address</dt><dd><?= e($cd['address'] ?? trim(($det['address'] ?? '') . ' ' . ($det['postcode'] ?? ''))) ?: '<span class="cl-muted">From your details</span>' ?></dd>
          <?php $role = $cd['role'] ?? $person['role']; $sd = $cd['start_date'] ?? $person['start_date']; $td = $cd['terms_doc'] ?? $person['terms_doc']; ?>
          <dt>Role</dt><dd><?= $role ? e($role) : '<span class="cl-muted">The office will fill this in</span>' ?></dd>
          <dt>Start date</dt><dd><?= $sd ? e(fdate($sd, 'j M Y')) : '<span class="cl-muted">The office will fill this in</span>' ?></dd>
          <dt>Individual terms</dt><dd><?= $td ? e($td) : '<span class="cl-muted">The office will fill this in</span>' ?></dd>
        </dl>
      </div>
      <?php foreach (onb_contract_sections() as $i => [$h, $t]): ?>
        <section class="cl-card"><h3><?= $i + 1 ?>. <?= e($h) ?></h3><p><?= e($t) ?></p></section>
      <?php endforeach; ?>
    </div>
    <?php if ($showForm): ?>
    <form method="post" action="/coach/onboarding/contract" class="onb-form"><?= csrf_field() ?>
      <div class="cl-card">
        <h3>Agreement and signature</h3>
        <label class="onb-opt"><input type="checkbox" name="agree" value="1" required> <span><?= e(onb_contract_confirm()) ?></span></label><?= $err('agree') ?>
        <label>Type your full name to sign<input name="signed_name" value="<?= e((string) ($old['signed_name'] ?? '')) ?>" maxlength="160" required placeholder="<?= e($fullName) ?>"></label><?= $err('signed_name') ?>
        <p class="small cl-muted">Typing your name and pressing Sign counts as your signature. The date and time are recorded.</p>
      </div>
      <button class="cl-btn primary onb-go">Sign contract</button>
    </form>
    <?php else: ?>
      <div class="cl-card onb-ro">
        <p><?= e(onb_contract_confirm()) ?></p>
        <p>Signed by <b><?= e($row['signed_name']) ?></b> on <?= e(fdate(substr((string) $row['signed_at'], 0, 10), 'j M Y')) ?> at <?= e(substr((string) $row['signed_at'], 11, 5)) ?>.</p>
        <p><?= $person['countersigned_at'] ? 'Countersigned for Catalan Soccer by <b>' . e($person['countersign_name']) . '</b> (' . e($person['countersign_role']) . ') on ' . e(fdate(substr((string) $person['countersigned_at'], 0, 10), 'j M Y')) . '.' : '<span class="cl-muted">Waiting for the office to countersign.</span>' ?></p>
      </div>
    <?php endif; ?>

  <?php elseif ($step === 'conduct'): $groups = onb_conduct_groups(); $tick = $old['ticked'] ?? ($done ? ($row['d']['groups'] ?? array_keys($groups)) : []); ?>
    <p class="cl-muted"><?= e(onb_conduct_intro()) ?></p>
    <?php if ($showForm): ?>
    <form method="post" action="/coach/onboarding/conduct" class="onb-form"><?= csrf_field() ?>
      <p class="small cl-muted">Read each group of standards, then tick to confirm you understand and agree.</p>
      <?= $err('g') ?>
      <?php foreach ($groups as $gi => $g): ?>
        <div class="cl-card onb-group">
          <?php foreach ($g['sections'] as $sec => $items): ?><h3><?= e($sec) ?></h3><ul class="onb-bullets"><?php foreach ($items as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ul><?php endforeach; ?>
          <label class="onb-opt onb-confirm"><input type="checkbox" name="g[<?= (int) $gi ?>]" value="1" <?= in_array($gi, $tick, true) ? 'checked' : '' ?> required> <span>I have read and agree to the standards above.</span></label>
        </div>
      <?php endforeach; ?>
      <div class="cl-card">
        <h3>Read and agree</h3>
        <label class="onb-opt"><input type="checkbox" name="confirm" value="1" required> <span><?= e(onb_conduct_confirm()) ?></span></label><?= $err('confirm') ?>
        <label>Type your full name<input name="signed_name" value="<?= e((string) ($old['signed_name'] ?? $fullName)) ?>" maxlength="160" required></label><?= $err('signed_name') ?>
      </div>
      <button class="cl-btn primary onb-go">Agree and finish</button>
    </form>
    <?php else: ?>
      <?php foreach ($groups as $gi => $g): ?>
        <div class="cl-card onb-group">
          <?php foreach ($g['sections'] as $sec => $items): ?><h3><?= e($sec) ?></h3><ul class="onb-bullets"><?php foreach ($items as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ul><?php endforeach; ?>
          <p class="onb-confirm">&#10003; Read and agreed</p>
        </div>
      <?php endforeach; ?>
      <div class="cl-card onb-ro"><p>Agreed by <b><?= e($row['signed_name']) ?></b> on <?= e(fdate(substr((string) $row['signed_at'], 0, 10), 'j M Y')) ?>.</p></div>
    <?php endif; ?>
  <?php endif; ?>
<?php endif; ?>
</main>
