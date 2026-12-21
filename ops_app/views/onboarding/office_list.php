<?php /* Office: coach onboarding list (24 Nov 2026). Vars: $rows, $stats, $contacts, $ready, $enforced */
$defs = onb_steps_def(); $admin = Auth::isAdmin(); ?>
<?php require APP_ROOT . '/views/staff/_tabs.php'; ?>
<div class="card-head">
  <h1>Coach onboarding</h1>
</div>
<p class="muted">Coaches fill these in from the coach area (Coaching Lab), signed in with their personal PIN: their details, the safeguarding induction, the general staff contract and conduct &amp; standards.</p>

<div class="stats onb-stats">
  <div class="stat"><b><?= (int) $stats['complete'] ?> / <?= (int) $stats['required'] ?></b><span>coaches finished</span></div>
  <div class="stat"><b><?= (int) $stats['office'] ?></b><span>waiting for the office</span></div>
  <div class="stat"><b><?= $enforced ? 'On' : 'Off' ?></b><span>blocking the coach area</span></div>
</div>

<section class="card">
  <h2>Block the coach area until it's done</h2>
  <?php if ($enforced): ?>
    <p><span class="badge good">On</span> Coaches who need onboarding go straight to the forms when they sign in, and can't open sessions, registers, the rota or check in until all 4 steps are sent.</p>
  <?php else: ?>
    <p><span class="badge neutral">Off</span> Coaches can use the coach area as normal. Switch this on when you're ready for everyone to complete the forms.</p>
    <?php if (!$ready): ?><p class="small"><span class="badge warn">First</span> Fill in the safeguarding contacts below. The safeguarding form says management must complete them before it's issued.</p><?php endif; ?>
  <?php endif; ?>
  <?php if ($admin): ?>
    <form method="post" action="/onboarding/settings" class="inline-form"><?= csrf_field() ?><input type="hidden" name="what" value="enforce"><input type="hidden" name="on" value="<?= $enforced ? '0' : '1' ?>">
      <button class="<?= $enforced ? '' : 'primary' ?>" <?= !$enforced && !$ready ? 'disabled' : '' ?> data-confirm="<?= $enforced ? 'Let coaches use the coach area without finishing onboarding?' : 'Coaches who haven\'t finished will be sent to the forms next time they open the coach area, including registers and check-in. Switch on now?' ?>"><?= $enforced ? 'Switch off' : 'Switch on' ?></button></form>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Coaches</h2>
  <div class="table-wrap">
  <table>
    <thead><tr><th>Coach</th><?php foreach ($defs as $d): ?><th><?= e($d['title']) ?></th><?php endforeach; ?><th>Office to do</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $s = $r['s']; ?>
      <tr class="<?= $r['required'] ? '' : 'muted' ?>">
        <td><a href="/onboarding/<?= (int) $s['id'] ?>"><?= e($s['name']) ?></a>
          <?php if (!$r['required']): ?> <span class="badge neutral">not needed</span><?php elseif ($r['done'] === 4): ?> <span class="badge good">done</span><?php elseif (!$s['has_pin']): ?> <span class="badge warn" title="They need a personal PIN to sign in to the coach area">no PIN</span><?php endif; ?></td>
        <?php foreach (array_keys($defs) as $k): $st = $r['steps'][$k] ?? null; ?>
          <td><?php if (!$st): ?><span class="muted">&ndash;</span><?php elseif ($st['status'] === 'redo'): ?><span class="badge warn">sent back</span><?php else: ?>
            <span class="badge <?= $st['status'] === 'approved' ? 'good' : 'blue' ?>"><?= $st['status'] === 'approved' ? ($k === 'contract' ? 'countersigned' : 'reviewed') : 'sent' ?></span>
            <?php if ($k === 'safeguarding'): $sd = json_decode((string) $st['data'], true) ?: []; ?> <span class="small"><?= (int) ($sd['score'] ?? 0) ?>/5</span><?php endif; ?>
            <br><span class="small muted"><?= e(fdate(substr((string) $st['signed_at'], 0, 10), 'j M')) ?></span><?php endif; ?></td>
        <?php endforeach; ?>
        <td><?php foreach ($r['office'] as $o): ?><span class="badge warn"><?= e($o) ?></span> <?php endforeach; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>

<section class="card">
  <h2>Safeguarding contacts</h2>
  <p class="small muted">Shown to coaches on the safeguarding induction.</p>
  <form method="post" action="/onboarding/settings" class="onb-contacts-form"><?= csrf_field() ?><input type="hidden" name="what" value="contacts">
    <?php foreach (onb_setting_keys() as $k => $label): ?>
      <label><?= e($label) ?><input name="<?= e($k) ?>" value="<?= e($contacts[$k]) ?>" maxlength="190" <?= $admin ? '' : 'disabled' ?>></label>
    <?php endforeach; ?>
    <?php if ($admin): ?><button class="primary">Save contacts</button><?php endif; ?>
  </form>
</section>
