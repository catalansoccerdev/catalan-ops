<?php
/* Preview before sending a Masterclass email. Needs $t, $recipients, $back, $templates, $box. */
$ticked = count(array_filter($recipients, fn($r) => $r['tick']));
$firstId = 0;
foreach ($recipients as $r) {
    if ($r['tick']) {
        $firstId = (int) $r['e']['id'];
        break;
    }
}
if (!$firstId && $recipients) {
    $firstId = (int) $recipients[0]['e']['id'];
}
$subjectFor = fn(array $e) => mc_render($t, $e)[0];
$firstRow = null;
foreach ($recipients as $r) {
    if ((int) $r['e']['id'] === $firstId) {
        $firstRow = $r;
    }
}
?>
<link rel="stylesheet" href="/assets/masterclass.css?v=3">
<div class="cc cc-page cc-skin mc">
  <p class="crumbs"><a href="<?= e(mc_url()) ?>"><?= e(mc_event_label(mc_event())) ?></a> › <a href="<?= e($back) ?>">Back</a> › Send</p>
  <div class="cc-head">
    <div>
      <h1><?= e($t['name']) ?></h1>
      <p class="muted small">For: <?= e(MC_AUDIENCES[$t['audience']] ?? $t['audience']) ?> · from <?= $box ? e(mx_box_address($box)) : '<span class="bad-text">mailbox not found</span>' ?>
        · <a href="/masterclass/t/<?= (int) $t['id'] ?>">edit this email</a></p>
    </div>
  </div>

  <form method="post" action="/masterclass/send" class="mc-cols mc-send"><?= csrf_field() ?>
    <input type="hidden" name="template_id" value="<?= (int) $t['id'] ?>">
    <input type="hidden" name="back" value="<?= e($back) ?>">
    <section class="card">
      <div class="card-head"><h2>Send to</h2><span class="small muted"><b data-mc-selected><?= $ticked ?></b> ticked</span></div>
      <?php if (!$recipients): ?><p class="muted">No one to send to.</p><?php endif; ?>
      <ul class="mc-rcpt">
        <?php foreach ($recipients as $r): $e = $r['e']; ?>
          <li class="<?= $r['problem'] !== '' ? 'mc-out' : '' ?>">
            <label class="inline">
              <input type="checkbox" name="entry_ids[]" value="<?= (int) $e['id'] ?>" data-mc-row<?= $r['tick'] ? ' checked' : '' ?><?= $r['problem'] !== '' ? ' disabled' : '' ?>>
              <span><b><?= e($e['child_name']) ?></b> · <?= e($e['parent_name'] ?? '') ?><br><span class="small muted"><?= e($e['email'] ?: 'no email') ?></span>
                <?php if ($r['problem'] !== ''): ?><br><span class="small bad-text"><?= e($r['problem']) ?></span><?php endif; ?>
                <?php if ($r['already']): ?><br><span class="small warn-text">Already sent <?= e(fdate($r['already']['sent_at'], 'D j M')) ?></span><?php endif; ?>
                <?php if ($r['problem'] === '' && !$r['fits']): ?><br><span class="small warn-text">Not who this email is for (<?= e(MC_AUDIENCES[$t['audience']] ?? '') ?>)</span><?php endif; ?>
              </span>
            </label>
            <button type="button" class="small link" data-mc-show="<?= (int) $e['id'] ?>">preview</button>
          </li>
        <?php endforeach; ?>
      </ul>
      <p class="small muted">Unticked people are skipped. Each email goes to one family, from inbox@, with a copy in Sent and a note on their record.</p>
      <div class="actions"><button class="primary" data-mc-needs-tick>Send <span data-mc-selected><?= $ticked ?></span> email<?= $ticked === 1 ? '' : 's' ?></button><a class="btn" href="<?= e($back) ?>">Cancel</a></div>
    </section>

    <section class="card mc-preview">
      <div class="card-head"><h2>Preview</h2>
        <?php if ($firstRow): ?><span class="small muted">Subject: <b data-mc-subject><?= e($subjectFor($firstRow['e'])) ?></b></span><?php endif; ?></div>
      <?php foreach ($recipients as $r): ?><template data-mc-subject-for="<?= (int) $r['e']['id'] ?>"><?= e($subjectFor($r['e'])) ?></template><?php endforeach; ?>
      <?php if ($firstId): ?>
        <iframe class="mc-frame" src="/masterclass/render?e=<?= $firstId ?>&amp;t=<?= (int) $t['id'] ?>" data-mc-frame data-mc-template="<?= (int) $t['id'] ?>"
          sandbox="allow-popups allow-popups-to-escape-sandbox" title="Email preview"></iframe>
      <?php endif; ?>
    </section>
  </form>
</div>
<script src="/assets/masterclass.js?v=1" defer></script>
