<section class="card" id="comms">
  <div class="card-head"><h2>Comms record</h2></div>
  <form method="post" action="/families/<?= (int) $family['id'] ?>/notes" class="stack comms-form">
    <?= csrf_field() ?>
    <textarea name="body" rows="3" placeholder="Add a note about <?= e($family['name']) ?>…"></textarea>
    <div class="comms-actions">
      <label class="inline small wa-tick"><input type="checkbox" name="whatsapp" value="1"> <svg class="wa-logo" viewBox="0 0 24 24" role="img" aria-label="Conversation on WhatsApp"><title>Conversation on WhatsApp</title><path fill="#25D366" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2z"/><path fill="#fff" d="M17 14.4c-.3-.1-1.6-.8-1.8-.9-.3-.1-.4-.1-.6.1l-.8 1c-.2.2-.3.2-.6.1a6.8 6.8 0 0 1-3.4-3c-.3-.4.3-.4.8-1.4.1-.2 0-.3 0-.5l-.8-1.9c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.8 11.9 11.9 0 0 0 4.6 4c1.7.7 2.4.8 3.2.7.5-.1 1.6-.7 1.8-1.3s.2-1.2.2-1.3c-.1-.2-.2-.2-.5-.4z"/></svg> Conversation on WhatsApp</label>
      <button class="primary">Add note</button>
      <span class="comms-or">or log it as a call:</span>
      <select name="outcome" aria-label="Call outcome"><option value="">Outcome…</option><?php foreach ($outcomes as $o): ?><option><?= e($o) ?></option><?php endforeach; ?></select>
      
      <button formaction="/families/<?= (int) $family['id'] ?>/calls">&#9742; Log call</button>
      <?php $smsPrev = function_exists('sms_tried_list') ? (sms_tried_list([(int) $family['id']], bk_get('sms_tried_text', SMS_TRIED_DEFAULT))[0][0] ?? null) : null; ?>
      <?php if ($smsPrev): ?>
        <input type="hidden" name="back" value="/families/<?= (int) $family['id'] ?>#comms">
        <button class="sms-tried-btn" formaction="/sms/tried" name="ids[]" value="<?= (int) $family['id'] ?>" data-confirm-click="<?= e('Send this text to ' . $smsPrev['to'] . '?' . "\n\n" . $smsPrev['body']) ?>" title="Text them: we tried to call">&#128241; Send failed call text</button>
      <?php else: ?>
        <span class="small muted" title="No UK mobile number on the account">No mobile for a text</span>
      <?php endif; ?>
      <?php $cmPrev = function_exists('contact_email_for') ? contact_email_for($family) : null; ?>
      <?php if ($cmPrev): ?>
        <button class="sms-tried-btn" formaction="/families/<?= (int) $family['id'] ?>/contact-email" data-confirm-click="<?= e('Send this email to ' . $cmPrev[0] . '?' . "\n\n" . $cmPrev[1] . "\n\n" . $cmPrev[2]) ?>" title="Email them: we've been trying to contact you">&#9993; Email: trying to contact you</button>
      <?php else: ?>
        <span class="small muted" title="No email address on the account">No email address</span>
      <?php endif; ?>
    </div>
  </form>
<?php if (!empty($smsPrev) && function_exists('sms_templates')): $smsFid = (int) $family['id']; ?>
<details class="sms-quick"><summary class="btn small">&#128241; Send a text…</summary>
<div class="sms-quick-list">
<?php foreach (sms_templates() as $smsTpl): if (str_contains((string) $smsTpl['name'], '(automatic)')) { continue; } $smsPv = sms_tried_list([$smsFid], (string) $smsTpl['body'])[0][0] ?? null; if (!$smsPv) continue; ?>
<form method="post" action="/sms/send" class="sms-quick-item"><?= csrf_field() ?>
<input type="hidden" name="ids[]" value="<?= $smsFid ?>"><input type="hidden" name="back" value="/families/<?= $smsFid ?>#comms">
<input type="hidden" name="template_id" value="<?= (int) $smsTpl['id'] ?>"><input type="hidden" name="body" value="<?= e($smsTpl['body']) ?>">
<button class="small" data-confirm-click="<?= e('Send this text to ' . $smsPv['to'] . '?' . "\n\n" . $smsPv['body']) ?>"><b><?= e($smsTpl['name']) ?></b></button>
<span class="small muted"><?= e(mb_strimwidth($smsPv['body'], 0, 120, '…')) ?></span>
</form>
<?php endforeach; ?>
<form method="post" action="/sms/compose" class="sms-quick-item"><?= csrf_field() ?>
<input type="hidden" name="ids[]" value="<?= $smsFid ?>"><input type="hidden" name="back" value="/families/<?= $smsFid ?>#comms"><input type="hidden" name="template_id" value="0"><input type="hidden" name="body" value="">
<button class="small">&#9998; Write my own…</button> <a class="small" href="/sms/templates">Manage templates</a>
</form>
</div>
</details>
<?php endif; ?>
  <?php
  $feed = [];
  $emailCount = 0;
  foreach ($notes as $n) {
      // 16 Nov 2026: email notes live on the Emails tab, so big email histories don't swamp the Comms record
      if (function_exists('family_note_is_email') && family_note_is_email($n)) { $emailCount++; continue; }
      $feed[] = ['kind' => 'note', 'at' => $n['created_at'], 'who' => $n['author'] ?? '', 'body' => (string) $n['body'], 'wa' => !empty($n['whatsapp'])];
  }
  foreach ($calls as $c) {
      $feed[] = ['kind' => 'call', 'at' => $c['called_at'], 'who' => $c['author'] ?? '', 'body' => (string) $c['notes'], 'outcome' => $c['outcome'], 'wa' => !empty($c['whatsapp'])];
  }
  $emailCount += function_exists('custmail_for_family') ? count(custmail_for_family((int) $family['id'])) : 0;
  usort($feed, fn($a, $b) => strcmp((string) $b['at'], (string) $a['at']));
  ?>
  <?php if ($emailCount): ?><p class="small muted">&#9993; Emails are on the <a href="#emails" data-tab-link="emails">Emails tab</a>.</p><?php endif; ?>
  <?php foreach ($feed as $f): ?>
    <div class="note comms-<?= $f['kind'] ?>">
      <div class="meta">
        <?php if ($f['wa']): ?><svg class="wa-logo" viewBox="0 0 24 24" role="img" aria-label="Conversation on WhatsApp"><title>Conversation on WhatsApp</title><path fill="#25D366" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2z"/><path fill="#fff" d="M17 14.4c-.3-.1-1.6-.8-1.8-.9-.3-.1-.4-.1-.6.1l-.8 1c-.2.2-.3.2-.6.1a6.8 6.8 0 0 1-3.4-3c-.3-.4.3-.4.8-1.4.1-.2 0-.3 0-.5l-.8-1.9c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.8 11.9 11.9 0 0 0 4.6 4c1.7.7 2.4.8 3.2.7.5-.1 1.6-.7 1.8-1.3s.2-1.2.2-1.3c-.1-.2-.2-.2-.5-.4z"/></svg> <?php endif; ?><?php if ($f['kind'] === 'call'): ?><span class="comms-icon" title="Call">&#9742;</span> <?= status_badge($f['outcome']) ?><?php endif; ?><?php if ($f['kind'] === 'email'): ?><span class="comms-icon" title="Email to inbox@">&#9993;</span> <?= custmail_badge($f['cat']) ?> <?php endif; ?>
        <?= e($f['who']) ?> · <?= fdate($f['at'], 'j M Y H:i') ?>
      </div>
      <?php if ($f['kind'] === 'email'): ?><b><?= e($f['subject'] ?: '(no subject)') ?></b><br><?php endif; ?>
      <?= nl2br(e($f['body'])) ?>
    </div>
  <?php endforeach; ?>
  <?php if (!$feed): ?><p class="small muted">No notes or calls yet.</p><?php endif; ?>
</section>