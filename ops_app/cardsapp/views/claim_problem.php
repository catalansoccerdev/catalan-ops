<?php /* Cards app: a code that can't be added (14 Nov 2026). */ $isPack = !empty($row['pack']); ?>
<section class="panel narrow center">
  <?php if ($problem === 'yours' && $isPack): ?>
    <h1>Already opened</h1>
    <p>This pack was opened for <?= e($row['claimed_name'] ?? 'your child') ?>. The players inside are in their Dream Team.</p>
    <a class="btn big" href="<?= e(ca_url('/kid/' . (int) ($row['claimed_child_id'] ?? 0))) ?>">See <?= e($row['claimed_name'] ?? 'the') ?>’s team</a>
  <?php elseif ($problem === 'taken' && $isPack): ?>
    <h1>This pack has already been opened</h1>
    <p>Each pack’s code works once. If you think that’s wrong, ask us at class and bring the card.</p>
    <a class="btn" href="<?= e(ca_url('/')) ?>">Back to my Dream Team</a>
  <?php elseif ($problem === 'notyet' && $isPack): ?>
    <h1>Not quite ready!</h1>
    <p>This pack can’t be opened just yet. Keep the card safe and try again in a few days.</p>
    <a class="btn" href="<?= e(ca_url('/')) ?>">Back to my Dream Team</a>
  <?php elseif ($problem === 'yours'): ?>
    <h1>Already in your team</h1>
    <p>This card is already in <?= e($row['claimed_name'] ?? 'your') ?>’s Dream Team.</p>
    <a class="btn big" href="<?= e(ca_url('/kid/' . (int) ($row['claimed_child_id'] ?? 0))) ?>">See <?= e($row['claimed_name'] ?? 'the') ?>’s team</a>
  <?php elseif ($problem === 'taken'): ?>
    <h1>This card has already been added</h1>
    <p>Each card’s code works once, and this one has already joined a Dream Team. If you think that’s wrong, ask us at class and bring the card.</p>
    <a class="btn" href="<?= e(ca_url('/')) ?>">Back to my Dream Team</a>
  <?php elseif ($problem === 'notyet'): ?>
    <h1>Not quite ready!</h1>
    <p>This player hasn’t joined the app yet. Keep the card safe and try again in a few days.</p>
    <a class="btn" href="<?= e(ca_url('/')) ?>">Back to my Dream Team</a>
  <?php else: ?>
    <h1>We can’t find that code</h1>
    <p>Check the code on the back of the card. It’s 6 letters and numbers, like K7P-4QM (capitals and the dash don’t matter).</p>
    <a class="btn big" href="<?= e(ca_url('/add')) ?>">Type it again</a>
  <?php endif; ?>
</section>
