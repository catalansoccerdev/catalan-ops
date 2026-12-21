<?php $n = count($families); $kidsN = array_sum(array_map(fn($r) => count(array_unique(array_column($r['kids'], 'id'))), $families));
$chased = count(array_filter($families, fn($r) => $r['chases'] > 0)); ?>
<div class="card-head"><h1>Renewal chase list</h1><div class="inline-form"><a class="btn small" href="/retention">Retention grid</a></div></div>
<p class="hint">Families with a child in a <?= e($label) ?> class who isn't in a class for <?= e($next_label) ?> yet. Children marked not renewing are left off (<?= (int) $not_renewing ?> of them). Text or email in one tap, then log how it went. A family drops off as soon as their child is in a <?= e($next_label) ?> class.</p>

<?php if (!$next_ready): ?>
  <section class="card"><p class="muted"><?= e($next_label) ?> classes aren't set up yet, so there's nothing to check against. Once next term's classes exist (Classes → Roll over to next term), this list fills in.</p></section>
<?php else: ?>
<nav class="audiences">
  <a href="/retention/chase" class="<?= $show === 'all' ? 'active' : '' ?> inv-part_paid">To chase <span><?= $n ?></span></a>
  <a href="/retention/chase?show=new" class="<?= $show === 'new' ? 'active' : '' ?> inv-not_paid">Not contacted yet <span><?= $n - $chased ?></span></a>
  <span class="muted small"><?= $kidsN ?> child<?= $kidsN === 1 ? '' : 'ren' ?> · <?= $chased ?> famil<?= $chased === 1 ? 'y' : 'ies' ?> contacted this term</span>
</nav>
<?php if (!$smsReady): ?><p class="small bad-text">Texts can't be sent until Esendex is set up (Admin → SMS). Email still works.</p><?php endif; ?>
<p class="small muted">The text says: “<?= e($smsText) ?>”</p>

<?php if (!$rows): ?>
  <section class="card"><p class="muted"><?= $show === 'new' ? 'Everyone on the list has been contacted.' : 'Nobody to chase: every child is in a class for ' . e($next_label) . ' or has said they\'re not renewing.' ?></p></section>
<?php else: ?>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Family</th><th>Not in a <?= e($next_label) ?> class yet</th><th>Contact</th><th>So far</th><th>Log how it went</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $fid => $r): $f = $r['family']; $mob = sms_mobile($f['phone']) ?: sms_mobile($f['phone2']);
    $mail = filter_var(trim((string) $f['email']), FILTER_VALIDATE_EMAIL) ? trim((string) $f['email']) : (filter_var(trim((string) $f['email2']), FILTER_VALIDATE_EMAIL) ? trim((string) $f['email2']) : ''); ?>
    <tr id="f<?= (int) $fid ?>">
      <td><a href="/families/<?= (int) $fid ?>"><?= e($f['name']) ?></a><?= $f['legacy_id'] ? ' <span class="muted small">CS' . (int) $f['legacy_id'] . '</span>' : '' ?>
        <?php if ($f['membership_status']): ?><div><?= status_badge($f['membership_status']) ?></div><?php endif; ?></td>
      <td class="small"><?php foreach ($r['kids'] as $k): ?><div><a href="/children/<?= (int) $k['id'] ?>"><?= e($k['name']) ?></a> · <a class="muted" href="/classes/<?= (int) $k['class_id'] ?>"><?= e(mb_strimwidth($k['class'], 0, 46, '…')) ?></a></div><?php endforeach; ?></td>
      <td class="small nowrap">
        <?php if ($f['phone'] || $f['phone2']): ?><div><a href="tel:<?= e($f['phone'] ?: $f['phone2']) ?>"><?= e($f['phone'] ?: $f['phone2']) ?></a></div><?php endif; ?>
        <form method="post" action="/retention/chase/<?= (int) $fid ?>/text" class="inline-form"><?= csrf_field() ?><button class="small" <?= $mob && $smsReady ? '' : 'disabled' ?> title="<?= $mob ? 'Send the renewal text to ' . e($mob) : 'No mobile number' ?>">Text</button></form>
        <form method="post" action="/retention/chase/<?= (int) $fid ?>/email" class="inline-form"><?= csrf_field() ?><button class="small" <?= $mail ? '' : 'disabled' ?> title="<?= $mail ? 'Send the renewal email to ' . e($mail) : 'No email address' ?>">Email</button></form>
      </td>
      <td class="small"><?php if ($r['last']): $l = $r['last']; ?>
          <?= $l['kind'] === 'result' ? e(RENEW_OUTCOMES[$l['outcome']] ?? $l['outcome']) : ($l['kind'] === 'text' ? 'Texted' : 'Emailed') ?>
          <div class="muted"><?= e($l['who'] ?: 'Ops') ?> · <?= fdate($l['created_at'], 'D j M H:i') ?><?= $r['chases'] > 1 ? ' · ' . (int) $r['chases'] . ' contacts' : '' ?></div>
          <?php if (!empty($r['outcome']) && $r['outcome']['id'] !== $l['id']): ?><div class="muted">Last result: <?= e(RENEW_OUTCOMES[$r['outcome']['outcome']] ?? '') ?></div><?php endif; ?>
          <?php if ($l['kind'] === 'result' && $l['note']): ?><div class="muted"><?= e($l['note']) ?></div><?php endif; ?>
        <?php else: ?><span class="muted">Not contacted yet</span><?php endif; ?></td>
      <td>
        <form method="post" action="/retention/chase/<?= (int) $fid ?>/result" class="inline-form">
          <?= csrf_field() ?>
          <select name="outcome" required aria-label="How it went"><option value="">How did it go?</option><?php foreach (RENEW_OUTCOMES as $k => $lbl): ?><option value="<?= e($k) ?>"><?= e($lbl) ?></option><?php endforeach; ?></select>
          <input name="note" maxlength="500" placeholder="Note" aria-label="Note" size="10">
          <button class="small">Log</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
<?php endif; ?>
