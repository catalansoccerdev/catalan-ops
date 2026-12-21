<?php
/* Cards app: rewards just unlocked by the card(s) on this page (18 Nov 2026). Needs $newRewards and $kid['first_name']. */
if (empty($newRewards)) {
    return;
}
?>
<div class="new-rewards">
  <?php foreach ($newRewards as $nr): ?>
    <div class="new-reward<?= $nr['status'] === 'unlocked' ? ' has-prize' : '' ?>">
      <span class="badge-mark" aria-hidden="true"></span>
      <div>
        <p class="nr-kicker"><?= $nr['status'] === 'unlocked' ? 'Reward unlocked!' : 'New badge!' ?></p>
        <p class="nr-name"><?= e($nr['reward']) ?></p>
        <?php if ($nr['status'] === 'unlocked'): ?>
          <p class="small"><?= e(rtrim((string) $nr['description'], '. ')) ?>. It’s saved on <?= e($kid['first_name']) ?>’s team page, and our coaches will see it at camp.</p>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
</div>
