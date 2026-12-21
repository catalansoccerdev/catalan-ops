<?php
/* Edit one Masterclass email. Needs $t, $sampleId, $hasDefault. */
?>
<link rel="stylesheet" href="/assets/masterclass.css?v=3">
<div class="cc cc-page cc-skin mc">
  <p class="crumbs"><a href="<?= e(mc_url('emails')) ?>"><?= e(mc_event_label(mc_event())) ?> · emails</a> › <?= e($t['name']) ?></p>
  <div class="cc-head"><div><h1><?= e($t['name']) ?></h1>
    <p class="muted small"><?= $t['updated_at'] ? 'Last changed ' . e(fdate($t['updated_at'], 'D j M, g:ia')) : 'Original wording' ?></p></div></div>

  <div class="mc-cols mc-tpl">
    <section class="card">
      <form method="post" action="/masterclass/t/<?= (int) $t['id'] ?>" class="cc-form stack"><?= csrf_field() ?>
        <div class="row">
          <label>Name<input name="name" value="<?= e($t['name']) ?>" size="20" required></label>
          <label>Order<input name="sort" inputmode="numeric" value="<?= (int) $t['sort'] ?>" size="3"></label>
          <label>For<select name="audience"><?php foreach (MC_AUDIENCES as $k => $l): ?><option value="<?= $k ?>"<?= $t['audience'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
          <label>Planned for<input type="date" name="planned_on" value="<?= e($t['planned_on'] ?? '') ?>"></label>
          <label class="inline"><input type="checkbox" name="active" value="1"<?= (int) $t['active'] === 1 ? ' checked' : '' ?>> In use</label>
        </div>
        <label>Subject<input name="subject" value="<?= e($t['subject']) ?>" class="mc-wide" required></label>
        <label>Email (HTML)<textarea name="html" rows="24" class="mc-code" spellcheck="false"><?= e($t['html']) ?></textarea></label>
        <p class="small muted">Placeholders: <?php foreach (MC_VARS as $v): ?><code>{<?= e($v) ?>}</code> <?php endforeach; ?><br>
          Wrap a part in <code>&lt;!--if:voucher--&gt;</code> … <code>&lt;!--/if:voucher--&gt;</code> to leave it out while that link is empty (works for any placeholder).
          Change words between the tags; leave the tags and styles alone.</p>
        <div class="actions"><button class="primary">Save</button></div>
      </form>
      <?php if ($hasDefault): ?>
        <form method="post" action="/masterclass/t/<?= (int) $t['id'] ?>/reset" class="row mc-reset"><?= csrf_field() ?>
          <button class="small danger">Go back to the original wording</button>
        </form>
      <?php endif; ?>
    </section>
    <section class="card mc-preview">
      <div class="card-head"><h2>Preview</h2><span class="small muted"><?= $sampleId ? 'With a real player\'s details' : 'With made-up details' ?> · save to update</span></div>
      <iframe class="mc-frame" src="/masterclass/render?e=<?= (int) $sampleId ?>&amp;t=<?= (int) $t['id'] ?>" sandbox="allow-popups allow-popups-to-escape-sandbox" title="Email preview"></iframe>
    </section>
  </div>
</div>
<script src="/assets/masterclass.js?v=1" defer></script>
