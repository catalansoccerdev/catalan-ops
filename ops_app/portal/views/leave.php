<?php /** Leaving, step 1 (11 Dec 2026, built 18 Dec): which child, and why. One tap on a reason. "Still leaving" is always one tap away. */ ?>
<a class="pa-back" href="/account/swaps"><?= pa_icon('back') ?>Swaps</a>
<h1 class="pa-h1">Thinking of stopping?</h1>
<p class="pa-lead">We’d love to help first. Tell us why, and we’ll show you what we can do.</p>
<?php if (!empty($error)): ?><p class="pa-error" role="alert"><?= pa_icon('alert') ?><span><?= e($error) ?></span></p><?php endif; ?>
<form class="pa-form pa-leave" method="post" action="/account/leave">
  <?= pa_csrf_field() ?>
  <?php if (count($kids) > 1): ?>
    <fieldset class="pa-days pa-kidpick">
      <legend>Who for?</legend>
      <?php foreach ($kids as $k): ?>
        <label class="pa-daybox"><input type="radio" name="child" value="<?= (int) $k['id'] ?>"<?= (int) $k['id'] === (int) $pick ? ' checked' : '' ?>><span><?= e($k['name']) ?></span></label>
      <?php endforeach; ?>
    </fieldset>
  <?php else: ?>
    <input type="hidden" name="child" value="<?= (int) $kids[0]['id'] ?>">
  <?php endif; ?>
  <fieldset class="pa-reasons">
    <legend>What’s the main reason?</legend>
    <?php foreach (PA_LEAVE_REASONS as $key => $label): ?>
      <button class="pa-choice" type="submit" name="reason" value="<?= e($key) ?>"><span><?= e($label) ?></span><?= pa_icon('chevron') ?></button>
    <?php endforeach; ?>
  </fieldset>
</form>
