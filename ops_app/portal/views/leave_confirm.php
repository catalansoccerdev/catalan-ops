<?php /** Leaving, step 3 (11 Dec 2026, built 18 Dec): what happens and when, in plain words, then send. No amounts. */ ?>
<a class="pa-back" href="<?= e($back) ?>"><?= pa_icon('back') ?>Back</a>
<section class="pa-card pa-kid">
  <div class="pa-kid-head">
    <span class="pa-avatar" aria-hidden="true"><?= e(pa_initial((string) $kid['first_name'])) ?></span>
    <h1 class="pa-h2"><?= e((string) $kid['first_name']) ?> is leaving</h1>
  </div>
  <?php $classLines = pa_class_lines($classes); require __DIR__ . '/_class_rows.php'; ?>
  <h2 class="pa-rp-h pa-gap">What happens</h2>
  <ul class="pa-rows pa-steps">
    <?php foreach ($steps as $s): ?>
      <li class="pa-row"><?= pa_icon($s[0]) ?><span class="pa-row-main"><b><?= e($s[1]) ?></b><?php if ($s[2] !== ''): ?><span class="pa-sub"><?= e($s[2]) ?></span><?php endif; ?></span></li>
    <?php endforeach; ?>
  </ul>
  <form class="pa-form" method="post" action="/account/leave/<?= (int) $kid['id'] ?>">
    <?= pa_csrf_field() ?>
    <input type="hidden" name="reason" value="<?= e($reason) ?>">
    <label for="pa-note">Anything you’d like us to know? <span class="pa-muted">(optional)</span></label>
    <textarea id="pa-note" name="note" maxlength="500" rows="2"></textarea>
    <button class="pa-btn pa-btn-big" type="submit">Send leaving request</button>
  </form>
  <p class="pa-note pa-muted pa-small"><?= pa_icon('mail') ?>We’ll confirm by email to both of you. Nothing changes until we do.</p>
</section>
<a class="pa-btn pa-btn-quiet" href="/account/">Changed your mind? Keep <?= e((string) $kid['first_name']) ?>’s place</a>
