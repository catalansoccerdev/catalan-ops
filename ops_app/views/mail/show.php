<link rel="stylesheet" href="/assets/mail.css?v=<?= (int) @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . '/assets/mail.css') ?>">
<script src="/assets/mail.js?v=<?= (int) @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . '/assets/mail.js') ?>" defer></script>
<?php
$id = (int) $m['id'];
$done = ($state['status'] ?? '') === 'done';
$latest = end($thread);
$listUrl = url('/mail', ['b' => $box['id'], 'f' => $m['folder_id']]);
?>
<p class="crumbs"><a href="<?= e($listUrl) ?>">← <?= e($box['label']) ?> · <?= e($m['folder']['name'] ?? '') ?></a></p>

<div class="mx-msghead">
  <h1><?= e($m['subject'] ?: '(no subject)') ?></h1>
  <div class="mx-state">
    <?php if ($family): ?>
      <a class="pill mx-fam" href="/families/<?= (int) $family['id'] ?>#comms" title="Open the customer"><?= e($family['name']) ?><?= $family['legacy_id'] ? ' · CS' . (int) $family['legacy_id'] : '' ?></a>
    <?php endif; ?>
    <?php if (!empty($state['assignee'])): ?><span class="badge blue">Assigned to <?= e($state['assignee']) ?></span><?php endif; ?>
    <?php if ($done): ?><span class="badge good">Handled<?= !empty($state['done_name']) ? ' by ' . e($state['done_name']) : '' ?></span><?php endif; ?>
    <?php if (!empty($state['task_id'])): ?><a class="badge warn" href="/tasks">Task made</a><?php endif; ?>
  </div>
</div>

<div class="mx-actions">
  <a class="btn primary" href="/mail/compose?reply=<?= (int) $latest['id'] ?>">↩ Reply</a>
  <?php if ($family && function_exists('lr_fields')): ?>
    <a class="btn" href="/families/<?= (int) $family['id'] ?>/lapse?msg=<?= $id ?>" title="The customer is leaving: opens the lapse form for <?= e($family['name']) ?>, marked as told us by email and linked to this email">⏏ Record leaving</a>
  <?php endif; ?>
  <?php if (function_exists('mdraft_on') && mdraft_on()): ?>
    <a class="btn mx-ai-btn" href="/mail/compose?reply=<?= (int) $latest['id'] ?>&amp;ai=1" title="Opens the reply with a suggested answer written from <?= $family ? 'the account, ' : '' ?>our terms and the emails. You check it and send it.">✨ Draft reply</a>
  <?php endif; ?>
  <a class="btn" href="/mail/compose?reply=<?= (int) $latest['id'] ?>&amp;all=1">↩↩ Reply all</a>
  <a class="btn" href="/mail/compose?fwd=<?= (int) $latest['id'] ?>">↪ Forward</a>
  <?php if (!$done): ?>
    <form method="post" action="/mail/m/<?= $id ?>/done" class="inline-form"><?= csrf_field() ?><button title="Nothing more to do: hides it from To do">✓ Mark handled</button></form>
  <?php else: ?>
    <form method="post" action="/mail/m/<?= $id ?>/reopen" class="inline-form"><?= csrf_field() ?><button>Re-open</button></form>
  <?php endif; ?>
  <?php if (($m['folder']['kind'] ?? '') !== 'archive'): ?>
    <form method="post" action="/mail/m/<?= $id ?>/move" class="inline-form"><?= csrf_field() ?><input type="hidden" name="to" value="archive"><button>🗄 Archive</button></form>
  <?php endif; ?>
  <?php if (($m['folder']['kind'] ?? '') !== 'trash'): ?>
    <form method="post" action="/mail/m/<?= $id ?>/move" class="inline-form"><?= csrf_field() ?><input type="hidden" name="to" value="trash"><button title="Moves it to the Trash folder">🗑 Delete</button></form>
  <?php else: ?>
    <form method="post" action="/mail/m/<?= $id ?>/move" class="inline-form"><?= csrf_field() ?><input type="hidden" name="to" value="inbox"><button>Back to Inbox</button></form>
  <?php endif; ?>
  <form method="post" action="/mail/m/<?= $id ?>/move" class="inline-form" id="mx-moveform"><?= csrf_field() ?><input type="hidden" name="to" value=""><button type="button" class="mx-js" data-mx-open-pick data-form="mx-moveform" data-input="to" data-prefix="">📁 Move ▾</button></form>
  <form method="post" action="/mail/m/<?= $id ?>/flag" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="unread"><button>Mark unread</button></form>

  <details class="mx-pop">
    <summary class="btn">More ▾</summary>
    <div class="mx-popbody">
      <form method="post" action="/mail/m/<?= $id ?>/assign" class="stack"><?= csrf_field() ?>
        <label>Assign to
          <select name="user_id"><option value="">Nobody</option>
            <?php foreach ($staff as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) ($state['assigned_to'] ?? 0) === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
          </select></label>
        <button class="small">Save</button>
      </form>
      <form method="post" action="/mail/m/<?= $id ?>/move" class="stack"><?= csrf_field() ?>
        <label>Move to folder
          <select name="to">
            <?php foreach ($folders as $fd): if ((int) $fd['id'] === (int) $m['folder_id']) continue; ?><option value="<?= (int) $fd['id'] ?>"><?= e($fd['name']) ?></option><?php endforeach; ?>
          </select></label>
        <button class="small">Move</button>
      </form>
      <form method="post" action="/mail/m/<?= $id ?>/family" class="stack"><?= csrf_field() ?>
        <label>Customer (CS number)<input name="customer" placeholder="e.g. CS22545" value="<?= $family && $family['legacy_id'] ? 'CS' . (int) $family['legacy_id'] : '' ?>"></label>
        <button class="small"><?= $family ? 'Change customer' : 'Link to customer' ?></button>
        <?php if ($family): ?><span class="hint">Clear the box and save to unlink.</span><?php endif; ?>
      </form>
    </div>
  </details>

  <details class="mx-pop">
    <summary class="btn">+ Make a task</summary>
    <div class="mx-popbody">
      <form method="post" action="/mail/m/<?= $id ?>/task" class="stack"><?= csrf_field() ?>
        <label>Task <textarea name="title" rows="3" required><?php $fromIn = null; foreach ($thread as $tt) { if (!$tt['outgoing']) { $fromIn = $tt; } } $fromIn ??= $m; ?><?= e('Email from ' . ($fromIn['from_name'] ?: $fromIn['from_addr']) . ': ' . ($m['subject'] ?: '(no subject)')) ?></textarea></label>
        <label>Type <select name="board"><?php foreach ($types as $tp): ?><option><?= e(is_array($tp) ? ($tp['name'] ?? '') : $tp) ?></option><?php endforeach; ?></select></label>
        <label>Assign to <select name="assigned_to"><option value="">Nobody</option><?php foreach ($staff as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></label>
        <label>Due <input type="date" name="due_on"></label>
        <button class="primary small">Add task</button>
        <span class="hint">The task links back to this email<?= $family ? ' and to ' . e($family['name']) : '' ?>.</span>
      </form>
    </div>
  </details>
</div>

<div class="mx-thread">
  <?php foreach ($thread as $k => $t):
    $tid = (int) $t['id'];
    $l = $loaded[$tid] ?? null;
    $open = $tid === $id || $tid === (int) $latest['id'] || count($thread) <= 3; ?>
    <details class="card mx-msg<?= $t['outgoing'] ? ' out' : '' ?>" <?= $open ? 'open' : '' ?> id="m<?= $tid ?>">
      <summary class="mx-msgsum">
        <b><?= e($t['from_name'] ?: $t['from_addr']) ?></b>
        <?php if ($t['from_name']): ?><span class="muted small">&lt;<?= e($t['from_addr']) ?>&gt;</span><?php endif; ?>
        <span class="mx-when muted"><?= e(fdate($t['msg_date'], 'D j M Y, H:i')) ?></span>
        <?php if ($t['folder_id'] !== $m['folder_id']): ?><span class="pill"><?= e($t['folder_name']) ?></span><?php endif; ?>
        <span class="mx-snip muted"><?= e((string) $t['snippet']) ?></span>
      </summary>
      <div class="mx-hdrs small">
        <div><span class="muted">To:</span> <?= e((string) $t['to_addrs']) ?></div>
        <?php if ($t['cc_addrs']): ?><div><span class="muted">Cc:</span> <?= e((string) $t['cc_addrs']) ?></div><?php endif; ?>
        <?php if ($tid !== $id): ?><div><a href="/mail/m/<?= $tid ?>">Open this email on its own</a> · <a href="/mail/compose?reply=<?= $tid ?>">Reply to this one</a></div><?php endif; ?>
      </div>
      <?php if (!$l): ?>
        <p><a href="/mail/m/<?= $tid ?>">Show this email</a></p>
      <?php elseif ($l['html'] !== null): ?>
        <?php $remote = mx_has_remote_images($l['html']); ?>
        <?php if ($remote): ?>
          <p class="mx-imgs small muted">Pictures from the internet are hidden to protect privacy. <a href="/mail/m/<?= $tid ?>/body?img=1" target="_blank" rel="noopener" data-mx-images="<?= $tid ?>">Show pictures</a></p>
        <?php endif; ?>
        <iframe class="mx-frame" src="/mail/m/<?= $tid ?>/body" sandbox="allow-popups allow-popups-to-escape-sandbox" title="Email" loading="lazy" data-mx-frame="<?= $tid ?>"></iframe>
        <p class="small"><a href="/mail/m/<?= $tid ?>/body" target="_blank" rel="noopener">Open full size</a></p>
      <?php else: ?>
        <div class="mx-text"><?= nl2br(e((string) $l['plain'])) ?></div>
      <?php endif; ?>
      <?php if ($l && $l['atts']): ?>
        <ul class="mx-atts">
          <?php foreach ($l['atts'] as $i => $p): $sz = strlen((string) $p['body']) * ($p['enc'] === 'base64' ? 0.75 : 1); ?>
            <li>📎 <a href="/mail/m/<?= $tid ?>/att/<?= (int) $i ?>"><?= e($p['fn']) ?></a> <span class="muted small"><?= $sz > 1048576 ? number_format($sz / 1048576, 1) . ' MB' : max(1, (int) round($sz / 1024)) . ' KB' ?></span>
              <?php if (in_array($p['type'], ['application/pdf', 'image/png', 'image/jpeg', 'image/gif'], true)): ?> · <a class="small" href="/mail/m/<?= $tid ?>/att/<?= (int) $i ?>?view=1" target="_blank" rel="noopener">view</a><?php endif; ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </details>
  <?php endforeach; ?>
</div>
<?= mail_folder_picker(array_values(array_filter($folders, fn($fd) => (int) $fd['id'] !== (int) $m['folder_id']))) ?>
