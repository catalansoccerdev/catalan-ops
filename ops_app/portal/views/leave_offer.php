<?php /** Leaving, step 2 (11 Dec 2026, built 18 Dec): one offer that fits their reason, and a plain "still leaving" button under it. */ ?>
<a class="pa-back" href="/account/leave?child=<?= (int) $kid['id'] ?>"><?= pa_icon('back') ?>Back</a>
<p class="pa-kicker">Before you go</p>
<section class="pa-card pa-offer">
  <h1 class="pa-h1"><?= e($offer['title']) ?></h1>
  <p><?= e($offer['text']) ?></p>
  <?php if (!empty($error)): ?><p class="pa-error" role="alert"><?= pa_icon('alert') ?><span><?= e($error) ?></span></p><?php endif; ?>
  <form class="pa-form" method="post" action="/account/leave/<?= (int) $kid['id'] ?>/stay">
    <?= pa_csrf_field() ?>
    <input type="hidden" name="reason" value="<?= e($reason) ?>">
    <?php if ($offer['days'] !== null): ?>
      <?php if ($offer['days']): ?>
        <fieldset class="pa-days">
          <legend>Days with a space<?= $termShort !== '' ? ' · ' . e($termShort) : '' ?></legend>
          <?php foreach ($offer['days'] as $d): ?>
            <label class="pa-daybox"><input type="checkbox" name="days[]" value="<?= e($d) ?>"><span><?= e(pa_short_day($d)) ?></span></label>
          <?php endforeach; ?>
        </fieldset>
      <?php else: ?>
        <p class="pa-muted"><?= pa_icon('alert') ?> No other days free right now. Tell us what would suit and we’ll keep a look out.</p>
      <?php endif; ?>
      <?php if ($offer['note'] !== ''): ?><textarea name="note" maxlength="300" rows="2" placeholder="<?= e($offer['note']) ?>" aria-label="Anything else"></textarea><?php endif; ?>
      <button class="pa-btn pa-btn-big" type="submit" name="option" value="swap"><?= pa_icon('swap') ?>Ask for a swap</button>
    <?php else: ?>
      <?php if ($offer['note'] !== ''): ?><textarea name="note" maxlength="300" rows="2" placeholder="<?= e($offer['note']) ?>" aria-label="Anything else"></textarea><?php endif; ?>
      <?php foreach ($offer['options'] as $i => $opt): ?>
        <button class="pa-option<?= $i === 0 ? ' is-first' : '' ?>" type="submit" name="option" value="<?= e($opt[0]) ?>">
          <span><b><?= e($opt[1]) ?></b><span class="pa-sub"><?= e($opt[2]) ?></span></span><?= pa_icon('arrow') ?>
        </button>
      <?php endforeach; ?>
    <?php endif; ?>
  </form>
  <p class="pa-note pa-muted pa-small"><?= pa_icon('clock') ?>We’ll be in touch to sort it. Nothing changes until you say yes.</p>
</section>
<a class="pa-btn pa-btn-quiet" href="/account/leave/<?= (int) $kid['id'] ?>/confirm?reason=<?= e($reason) ?>">No thanks, <?= e($kid['first_name']) ?> is still leaving</a>
