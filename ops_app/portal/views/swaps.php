<?php /** Swaps tab (26 Nov 2026): each child's class, the other days with a space for their age, and Ask for a swap. */ ?>
<h1 class="pa-vh">Swaps</h1>
<?php if (!empty($sent)): ?>
  <p class="pa-done" role="status"><?= pa_icon('check') ?><span>Request sent. We’ll be in touch.</span></p>
<?php endif; ?>
<?php if (!$kids): ?>
  <section class="pa-card"><p><?= pa_icon('alert') ?> No children on your account yet. Call or WhatsApp us and we'll sort it.</p></section>
<?php endif; ?>
<?php foreach ($kids as $k): $classLines = pa_class_lines($k['classes']); ?>
  <section class="pa-card pa-kid">
    <div class="pa-kid-head">
      <span class="pa-avatar" aria-hidden="true"><?= e(pa_initial($k['name'])) ?></span>
      <h2><?= e($k['name']) ?></h2>
    </div>
    <?php require __DIR__ . '/_class_rows.php'; ?>
    <?php if ($k['classes']): ?>
      <div class="pa-row pa-swap-days" title="Other days with a class for <?= e($k['name']) ?>'s age that has a space<?= $k['swap']['term'] !== '' ? ' (' . e($k['swap']['term']) . ')' : '' ?>">
        <?= pa_icon('swap') ?><span class="pa-muted pa-small">Other days</span>
        <?php if ($k['swap']['days']): ?>
          <span class="pa-chips" aria-label="Other days with a space">
            <?php foreach ($k['swap']['days'] as $d): ?><span class="pa-chip pa-chip-day"><?= e(pa_short_day($d)) ?></span><?php endforeach; ?>
          </span>
        <?php else: ?>
          <span class="pa-muted pa-small">none free</span>
        <?php endif; ?>
      </div>
      <a class="pa-btn pa-btn-line" href="/account/swaps/<?= (int) $k['id'] ?>"><?= pa_icon('swap') ?>Ask for a swap</a>
    <?php endif; ?>
  </section>
<?php endforeach; ?>
<p class="pa-note pa-muted pa-small"><?= pa_icon('clock') ?>We offer a class. Nothing changes until you say yes.</p>
<?php if ($kids && function_exists('pa_leave_offer')): ?>
  <a class="pa-leave-link" href="/account/leave"><?= pa_icon('exit') ?><span>Need a break, or thinking of leaving?</span><?= pa_icon('chevron') ?></a>
<?php endif; ?>
