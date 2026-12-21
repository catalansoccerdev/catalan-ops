<?php
/** Mailbox + folder list (left column). Needs $boxes, $box, $folders, optional $folder. */
$curF = isset($folder) && $folder ? (int) $folder['id'] : 0;
$icons = ['inbox' => '📥', 'sent' => '📤', 'archive' => '🗄', 'trash' => '🗑', 'junk' => '⚠', 'drafts' => '📝', 'other' => '📁'];
?>
<aside class="mx-side">
  <a class="btn primary mx-new" href="/mail/compose?b=<?= (int) $box['id'] ?>">✎ New email</a>
  <nav class="mx-boxes" aria-label="Mailboxes">
    <?php foreach ($boxes as $bx): ?>
      <a href="/mail?b=<?= (int) $bx['id'] ?>" class="<?= (int) $bx['id'] === (int) $box['id'] ? 'active' : '' ?>">
        <span><?= e($bx['label']) ?><?= $bx['shared'] ? '' : ' <small class="muted">(yours)</small>' ?></span>
        <small class="muted"><?= e($bx['local']) ?>@</small>
      </a>
    <?php endforeach; ?>
  </nav>
  <details class="mx-folders" open>
    <summary>Folders</summary>
    <ul>
      <?php foreach ($folders as $fd): $depth = substr_count((string) $fd['name'], ' / '); ?>
        <li class="mx-d<?= (int) min($depth, 4) ?><?= (int) $fd['id'] === $curF ? ' active' : '' ?>">
          <a href="/mail?b=<?= (int) $box['id'] ?>&amp;f=<?= (int) $fd['id'] ?>" title="<?= e($fd['name']) ?>">
            <span class="mx-ic"><?= $icons[$fd['kind']] ?? '📁' ?></span>
            <span class="mx-fn"><?= e($depth ? substr((string) $fd['name'], (int) strrpos((string) $fd['name'], ' / ') + 3) : $fd['name']) ?></span>
            <?php if ((int) $fd['unread'] > 0 && !in_array($fd['kind'], ['sent', 'trash', 'junk', 'drafts'], true)): ?><b class="mx-count"><?= (int) $fd['unread'] ?></b><?php endif; ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  </details>
  <p class="small"><a href="/mail/settings">Mail settings &amp; templates</a></p>
</aside>
