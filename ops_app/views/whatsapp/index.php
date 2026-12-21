<?php
/** Office page: /whatsapp. Inside layout/app. */
$baseUrl = '/whatsapp';
$tickUrl = '/whatsapp/tick';
$mode = 'office';
$hidden = csrf_field();
$pub = dirname(APP_ROOT) . '/public_html/ops/public/assets/';
$v = is_file($pub . 'whatsapp.css') ? filemtime($pub . 'whatsapp.css') : 1;
$jv = is_file($pub . 'whatsapp.js') ? filemtime($pub . 'whatsapp.js') : 1;
?>
<link rel="stylesheet" href="/assets/whatsapp.css?v=<?= (int) $v ?>">
<div class="wa">
  <div class="wa-top">
    <h1>WhatsApp groups</h1>
    <p class="wa-muted">Parents who weren't in their child's class WhatsApp group when we checked, by class day. Tick each one when they've been added.</p>
  </div>

  <?php if (!$run): ?>
    <p class="wa-empty">No WhatsApp check has been loaded yet.</p>
  <?php else: ?>
    <?php require __DIR__ . '/_board.php'; ?>
  <?php endif; ?>

  <section class="wa-panel" id="access">
    <h2>Coaches who can open this on their phone</h2>
    <p class="wa-muted">They sign in to the coach area with their own PIN, then go to <b>ops.catalansoccer.com/coach/whatsapp</b>. They see the same checklist and can tick parents off, without the rest of Ops.</p>
    <?php if ($isAdmin): ?>
    <form method="post" action="/whatsapp/access" class="wa-access">
      <?= csrf_field() ?>
      <div class="wa-access-list">
        <?php foreach ($staff as $s): ?>
          <label><input type="checkbox" name="coaches[]" value="<?= (int) $s['id'] ?>" <?= in_array((int) $s['id'], $coachIds, true) ? 'checked' : '' ?>> <?= e($s['name']) ?></label>
        <?php endforeach; ?>
      </div>
      <button type="submit" class="btn">Save</button>
    </form>
    <?php else: ?>
      <p><?php $names = array_column(array_filter($staff, fn ($s) => in_array((int) $s['id'], $coachIds, true)), 'name'); ?><?= $names ? e(implode(', ', $names)) : 'Nobody yet.' ?></p>
    <?php endif; ?>
  </section>

  <?php if ($isAdmin): ?>
  <details class="wa-panel" id="load">
    <summary>Load a new check</summary>
    <p class="wa-muted">A new check replaces this list (ticks stay with the old one). Claude fills this in from WhatsApp Web and Ops.</p>
    <form method="post" action="/whatsapp/import" class="wa-load">
      <?= csrf_field() ?>
      <label>Name <input type="text" name="label" value="WhatsApp check <?= e(date('j M Y')) ?>"></label>
      <label>Checked on <input type="date" name="checked_at" value="<?= e(date('Y-m-d')) ?>"></label>
      <label>Families checked <input type="number" name="families_checked" min="0"></label>
      <label>Already in their group <input type="number" name="families_ok" min="0"></label>
      <label>WhatsApp groups (one a line: name|members) <textarea name="groups" rows="4"></textarea></label>
      <label>Families (one a line: family id|status|groups they're in) <textarea name="items" rows="4"></textarea></label>
      <p class="wa-muted">Statuses: <?= e(implode(', ', array_keys(WA_STATUSES))) ?>.</p>
      <label>Note <input type="text" name="note"></label>
      <button type="submit" class="btn">Load</button>
    </form>
  </details>
  <?php endif; ?>
</div>
<script src="/assets/whatsapp.js?v=<?= (int) $jv ?>" defer></script>
