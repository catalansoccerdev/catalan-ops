<?php /** Ask for a swap (26 Nov 2026): tick the days that suit; it's emailed to the office. */ ?>
<a class="pa-back" href="/account/swaps"><?= pa_icon('back') ?>Swaps</a>
<section class="pa-card pa-kid">
  <div class="pa-kid-head">
    <span class="pa-avatar" aria-hidden="true"><?= e(pa_initial((string) $kid['first_name'])) ?></span>
    <h1 class="pa-h2">Swap for <?= e((string) $kid['first_name']) ?></h1>
  </div>
  <?php $classLines = pa_class_lines($classes); require __DIR__ . '/_class_rows.php'; ?>
  <?php if ($error !== ''): ?><p class="pa-error" role="alert"><?= pa_icon('alert') ?><span><?= e($error) ?></span></p><?php endif; ?>
  <form class="pa-form" method="post" action="/account/swaps/<?= (int) $kid['id'] ?>">
    <?= pa_csrf_field() ?>
    <?php if ($swap['days']): ?>
      <fieldset class="pa-days">
        <legend>Days that suit<?= $swap['term'] !== '' ? ' · ' . e(pa_short_term($swap['term'])) : '' ?></legend>
        <?php foreach ($swap['days'] as $d): ?>
          <label class="pa-daybox"><input type="checkbox" name="days[]" value="<?= e($d) ?>"><span><?= e(pa_short_day($d)) ?></span></label>
        <?php endforeach; ?>
      </fieldset>
    <?php else: ?>
      <p class="pa-muted"><?= pa_icon('alert') ?> No other days free right now. Tell us what would suit and we’ll keep a look out.</p>
    <?php endif; ?>
    <label for="pa-note">Anything else? <span class="pa-muted">(optional)</span></label>
    <textarea id="pa-note" name="note" maxlength="300" rows="3" placeholder="e.g. after 5pm, or with a friend"></textarea>
    <button class="pa-btn pa-btn-big" type="submit">Send <?= pa_icon('arrow') ?></button>
  </form>
  <p class="pa-note pa-muted pa-small"><?= pa_icon('clock') ?>We offer a class. Nothing changes until you say yes.</p>
</section>
