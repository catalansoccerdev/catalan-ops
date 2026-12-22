<link rel="stylesheet" href="/assets/mail.css?v=<?= (int) @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . '/assets/mail.css') ?>">
<script src="/assets/mail.js?v=<?= (int) @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . '/assets/mail.js') ?>" defer></script>
<p class="crumbs"><a href="<?= $replyId ? '/mail/m/' . (int) $replyId : '/mail?b=' . (int) $box['id'] ?>">← Back</a></p>
<h1><?= e($title) ?><?php if ($family): ?> <a class="pill mx-fam" href="/families/<?= (int) $family['id'] ?>"><?= e($family['name']) ?></a><?php endif; ?></h1>

<script type="application/json" id="mx-templates"><?= json_encode(array_map(fn($t) => ['id' => (int) $t['id'], 'name' => $t['name'], 'subject' => (string) $t['subject'], 'body' => $t['body']], $templates), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>

<form method="post" action="/mail/send" enctype="multipart/form-data" class="card stack mx-compose" id="mx-compose"
      data-parent="<?= e($parent) ?>" data-child="<?= e($child) ?>" data-cs="<?= $family && !empty($family['legacy_id']) ? 'CS' . (int) $family['legacy_id'] : '' ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="reply_id" value="<?= (int) $replyId ?>">
  <input type="hidden" name="fwd_id" value="<?= (int) $fwdId ?>">
  <input type="hidden" name="family_id" value="<?= (int) ($family['id'] ?? 0) ?>">
  <div class="row">
    <label class="grow">From
      <select name="box_id" <?= $replyId || $fwdId ? 'disabled' : '' ?>>
        <?php foreach ($boxes as $bx): ?><option value="<?= (int) $bx['id'] ?>" <?= (int) $bx['id'] === (int) $box['id'] ? 'selected' : '' ?>><?= e(($bx['from_name'] ?: 'Catalan Soccer') . ' <' . mx_box_address($bx) . '>') ?></option><?php endforeach; ?>
      </select>
      <?php if ($replyId || $fwdId): ?><input type="hidden" name="box_id" value="<?= (int) $box['id'] ?>"><?php endif; ?>
    </label>
    <?php if ($templates): ?>
    <label>Template
      <select id="mx-template" aria-label="Insert a template"><option value="">Insert a template…</option>
        <?php foreach ($templates as $t): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <?php endif; ?>
  </div>
  <label>To <input name="to" value="<?= e($to) ?>" placeholder="name@example.com, another@example.com" autocomplete="off" <?= $to === '' ? 'autofocus' : '' ?>></label>
  <details class="mx-ccbcc" <?= $cc !== '' || $bcc !== '' ? 'open' : '' ?>>
    <summary class="small">Cc / Bcc</summary>
    <label>Cc <input name="cc" value="<?= e($cc) ?>" autocomplete="off"></label>
    <label>Bcc <input name="bcc" value="<?= e($bcc) ?>" autocomplete="off"></label>
  </details>
  <label>Subject <input name="subject" value="<?= e($subject) ?>" id="mx-subject"></label>
  <?php if (!empty($aiOn)): ?>
  <div class="mx-ai" id="mx-ai" data-msg="<?= (int) $replyId ?>" data-auto="<?= !empty($aiAuto) ? 1 : 0 ?>">
    <input type="hidden" name="ai_draft_id" id="mx-ai-id" value="">
    <div class="row mx-ai-row">
      <button type="button" class="btn mx-ai-btn" id="mx-ai-go">✨ Draft a reply</button>
      <input id="mx-ai-steer" maxlength="500" placeholder="Optional: what should it say? e.g. offer the Saturday 10am class instead" aria-label="What the reply should say (optional)">
    </div>
    <p class="hint">Ops writes a suggested reply from <?= $family ? 'the account, ' : '' ?>our terms (catalansoccer.com/terms) and the emails. Read it, fill in anything in [square brackets] and change what you like before you press Send. Nothing is sent on its own.</p>
    <?php if (!$family): ?><p class="hint mx-ai-warn">No customer is linked to this email, so the draft can't use their account. To link one, go back to the email and use More ▾ → Customer (CS number).</p><?php endif; ?>
    <p class="hint mx-ai-status" id="mx-ai-status" hidden></p>
    <div class="mx-ai-notes" id="mx-ai-notes" hidden></div>
  </div>
  <?php endif; ?>
  <label>Message <textarea name="body" rows="18" id="mx-body" <?= $to !== '' ? 'autofocus' : '' ?>><?= e($body) ?></textarea></label>
  <?php if ($fwdAtts): ?>
    <fieldset class="mx-fwdatts"><legend>Attachments from the original email</legend>
      <?php foreach ($fwdAtts as $i => $fn): ?><label class="inline"><input type="checkbox" name="fwd_att[]" value="<?= (int) $i ?>" checked> <?= e($fn) ?></label><?php endforeach; ?>
    </fieldset>
  <?php endif; ?>
  <label>Attach files <input type="file" name="files[]" multiple></label>
  <div class="actions">
    <button class="primary big">Send</button>
    <span class="hint">Sent from <?= e(mx_box_address($box)) ?>. A copy goes in its Sent folder<?= $replyId ? ', and the conversation is marked as handled' : '' ?>.</span>
  </div>
</form>
