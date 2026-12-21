<link rel="stylesheet" href="/assets/mail.css?v=<?= (int) @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . '/assets/mail.css') ?>">
<script src="/assets/mail.js?v=<?= (int) @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . '/assets/mail.js') ?>" defer></script>
<?php
$isInbox = $folder && $folder['kind'] === 'inbox' && $q === '';
$base = ['b' => (int) $box['id'], 'f' => $folder ? (int) $folder['id'] : null, 'q' => $q !== '' ? $q : null];
$here = $_SERVER['REQUEST_URI'] ?? '/mail';
?>
<div class="mx-wrap">
  <?php require __DIR__ . '/_side.php'; ?>
  <section class="mx-main">
    <div class="mx-head">
      <h1><?= e($box['label']) ?> <span class="muted mx-sub"><?= $q !== '' ? 'Search: “' . e($q) . '”' : e($folder['name'] ?? '') ?></span></h1>
      <form method="get" action="/mail" class="mx-search" role="search">
        <input type="hidden" name="b" value="<?= (int) $box['id'] ?>">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search this mailbox (name, email, subject, words)" aria-label="Search mail">
        <button>Search</button>
      </form>
    </div>

    <div class="mx-tools">
      <nav class="audiences mx-views">
        <?php foreach (['all' => 'All', 'unread' => 'Unread', 'todo' => 'To do', 'unassigned' => 'Unassigned', 'mine' => 'Mine', 'done' => 'Handled'] as $k => $lbl):
          if (!$isInbox && in_array($k, ['todo', 'unassigned', 'mine', 'done'], true)) continue; ?>
          <a class="<?= $v === $k ? 'active' : '' ?>" href="<?= e(url('/mail', $base + ['v' => $k === 'all' ? null : $k])) ?>"><?= $lbl ?></a>
        <?php endforeach; ?>
      </nav>
      <form method="post" action="/mail/sync" class="inline-form"><?= csrf_field() ?>
        <input type="hidden" name="b" value="<?= (int) $box['id'] ?>"><input type="hidden" name="back" value="<?= e($here) ?>">
        <button class="small" title="Check the server for new emails now (it also checks every 2 minutes)">↻ Check now</button>
      </form>
      <?php if ($folder && (int) $folder['unread'] > 0 && $q === ''): ?>
      <form method="post" action="/mail/read-all" class="inline-form" data-confirm="Mark all <?= (int) $folder['unread'] ?> unread emails in <?= e($folder['name']) ?> as read?"><?= csrf_field() ?>
        <input type="hidden" name="b" value="<?= (int) $box['id'] ?>"><input type="hidden" name="f" value="<?= (int) $folder['id'] ?>"><input type="hidden" name="back" value="<?= e($here) ?>">
        <button class="small">✓ Mark all read</button>
      </form>
      <?php endif; ?>
    </div>

    <?php if ($undo = mail_undo_offer()): ?>
      <form method="post" action="/mail/undo" class="mx-undo"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e($here) ?>">
        <span><?= e($undo['label']) ?>.</span> <button class="small">↶ Undo</button></form>
    <?php endif; ?>
    <?php if ($syncing): ?>
      <p class="hint mx-syncing">Ops is still copying in this mailbox's last 12 months of email (<?= (int) $syncing ?> folder<?= $syncing === 1 ? '' : 's' ?> to go). New emails show first; older ones fill in over the next few minutes.</p>
    <?php endif; ?>

    <?php if (!$rows): ?>
      <div class="card"><p class="muted"><?= $q !== '' ? 'No emails match that search in the last 12 months.' : 'Nothing here.' ?></p></div>
    <?php else: ?>
      <form method="post" action="/mail/bulk" id="mx-bulk"><?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= e($here) ?>"><input type="hidden" name="quick" value="">
      <div class="mx-bulkbar">
        <label class="mx-tick" title="Tick all"><input type="checkbox" data-mx-all aria-label="Tick all"></label>
        <button class="small" name="do" value="trash" title="Move the ticked emails to Trash">🗑 Delete</button>
        <button class="small" name="do" value="archive">🗄 Archive</button>
        <span class="mx-moveto">
          <select name="to" aria-label="Move ticked emails to"><option value="">Move to…</option>
            <?php foreach ($folders as $fd): if ($folder && (int) $fd['id'] === (int) $folder['id']) continue; ?><option value="<?= (int) $fd['id'] ?>"><?= e($fd['name']) ?></option><?php endforeach; ?>
          </select>
          <button class="small" name="do" value="move">Move</button>
        </span>
        <button class="small" name="do" value="read">Mark read</button>
        <button class="small" name="do" value="unread">Mark unread</button>
        <span class="muted small mx-tickcount" data-mx-count></span>
      </div>
      <ul class="mx-list">
        <?php foreach ($rows as $r):
          $who = $r['outgoing'] ? 'To: ' . (mx_addrs((string) $r['to_addrs'])[0][1] ?? '' ?: (mx_addrs((string) $r['to_addrs'])[0][0] ?? '')) : ($r['from_name'] ?: $r['from_addr']);
          $t = strtotime((string) $r['msg_date']);
          $when = $t >= strtotime('today') ? date('H:i', $t) : ($t >= strtotime('-6 days 00:00') ? date('D H:i', $t) : date($t >= strtotime('1 January') ? 'j M' : 'j M Y', $t)); ?>
          <li class="mx-row<?= $r['seen'] ? '' : ' unread' ?><?= $r['status'] === 'done' ? ' handled' : '' ?>">
            <label class="mx-tick"><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>" aria-label="Tick this email"></label>
            <a href="/mail/m/<?= (int) $r['id'] ?>">
              <span class="mx-from"><?= e($who) ?></span>
              <span class="mx-subj"><?= e($r['subject'] ?: '(no subject)') ?><?= $r['has_att'] ? ' <span class="mx-clip" title="Has attachments">📎</span>' : '' ?>
                <span class="mx-snip"><?= e((string) $r['snippet']) ?></span></span>
              <span class="mx-meta">
                <?php if ($q !== ''): ?><span class="pill"><?= e($r['folder_name']) ?></span><?php endif; ?>
                <?php if ($r['family_id']): ?><span class="pill mx-fam" title="Matched to a customer"><?= e($r['cs'] ? 'CS' . $r['cs'] : $r['family_name']) ?></span><?php endif; ?>
                <?php if ($r['assignee']): ?><span class="badge blue" title="Assigned to"><?= e($r['assignee']) ?></span><?php endif; ?>
                <?php if ($r['status'] === 'done'): ?><span class="badge good">Handled</span><?php elseif ($r['answered']): ?><span class="badge neutral">Replied</span><?php endif; ?>
                <time class="mx-when"><?= e($when) ?></time>
              </span>
            </a>
            <span class="mx-quick">
              <?php if (($folder['kind'] ?? '') !== 'trash' || $q !== ''): ?><button type="submit" name="quick" value="trash:<?= (int) $r['id'] ?>" title="Delete (move to Trash)" aria-label="Delete">🗑</button><?php endif; ?>
              <?php if (($folder['kind'] ?? '') !== 'archive' || $q !== ''): ?><button type="submit" name="quick" value="archive:<?= (int) $r['id'] ?>" title="Archive" aria-label="Archive">🗄</button><?php endif; ?>
              <button type="button" class="mx-js" data-mx-open-pick data-form="mx-bulk" data-input="quick" data-prefix="move:<?= (int) $r['id'] ?>:" title="Move to a folder">Move ▾</button>
            </span>
          </li>
        <?php endforeach; ?>
      </ul>
      </form>
      <?= mail_folder_picker(array_values(array_filter($folders, fn($fd) => !$folder || (int) $fd['id'] !== (int) $folder['id']))) ?>
      <?= pager_links($total, $per, $page, '/mail', array_filter($base + ['v' => $v === 'all' ? null : $v])) ?>
    <?php endif; ?>

    <?php if ($q !== '' && mb_strlen($q) >= 3): ?>
      <form method="post" action="/mail/older" class="card mx-older"><?= csrf_field() ?>
        <input type="hidden" name="b" value="<?= (int) $box['id'] ?>"><input type="hidden" name="q" value="<?= e($q) ?>">
        <span class="muted">Search only covers the last 12 months.</span>
        <button class="small">Search older mail for “<?= e($q) ?>”</button>
        <span class="hint">Looks in the sender, recipient and subject of older emails; can take up to a minute.</span>
      </form>
    <?php endif; ?>
  </section>
</div>
