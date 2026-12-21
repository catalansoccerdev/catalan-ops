<h1>Choose a class</h1>
<?php if ($error): ?><div class="bk-error"><?= e($error) ?></div><?php endif; ?>
<form method="post" action="/book/classes?ref=<?= e($b['ref']) ?>" class="bk-form">
  <?= csrf_field() ?>
  <?php foreach ($kids as $k): ?>
  <fieldset class="bk-card">
    <legend><?= e($k['first_name']) ?> <span class="bk-tag"><?= e($k['age_group']) ?></span></legend>
    <?php if (!$k['options']): ?>
      <p>Sorry, there are no <?= e($k['age_group']) ?> classes open for online booking right now. Please call us and we'll help.</p>
    <?php else: $day = null; ?>
      <div class="bk-classes">
      <?php foreach ($k['options'] as $c): $full = $c['spaces'] <= 0; ?>
        <?php if ($c['day'] !== $day): $day = $c['day']; ?><h3><?= e(ucfirst($day)) ?></h3><?php endif; ?>
        <label class="bk-class <?= $full ? 'is-full' : '' ?>">
          <input type="radio" name="class[<?= (int) $k['id'] ?>]" value="<?= (int) $c['id'] ?>" <?= $full ? 'disabled' : '' ?> <?= (int) $k['programme_id'] === (int) $c['id'] ? 'checked' : '' ?> required>
          <span class="bk-time"><?= e($c['time'] ?: ucfirst($c['day'])) ?></span>
          <span class="bk-age"><?= e($c['label']) ?><?= $c['public_note'] ? '<small>' . e($c['public_note']) . '</small>' : '' ?></span>
          <span class="bk-spaces"><?= $full ? 'Full' : ($c['spaces'] <= 3 ? $c['spaces'] . ' space' . ($c['spaces'] === 1 ? '' : 's') . ' left' : 'Spaces available') ?></span>
          <span class="bk-starts">Next session <?= e(date('D j M', strtotime($c['dates'][0]))) ?></span>
        </label>
      <?php endforeach; ?>
      </div>
      <label class="bk-short">Start
        <select name="start[<?= (int) $k['id'] ?>]">
          <option value="0">At the next session</option>
          <option value="1">The week after</option>
          <option value="2">In two weeks</option>
          <option value="3">In three weeks</option>
        </select></label>
    <?php endif; ?>
  </fieldset>
  <?php endforeach; ?>
  <p class="bk-small">All classes are in Kirkstall, Leeds. We'll send the exact pitch, meeting point and your coach's name when we confirm your place.</p>
  <button class="bk-btn">Next: reserve for <?= money($fee * count($kids)) ?></button>
  <p><a href="/book">Start again</a></p>
</form>
