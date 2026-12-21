<div class="card-head">
  <h1><?= $isMe ? 'My dashboard' : e($u['name']) . '\'s dashboard' ?> <span class="muted small"><?= e(fdate($pastDay, 'l j F Y')) ?></span></h1>
  <div class="inline-form"><a class="btn small" href="<?= $isMe ? '/' : '/dashboard/staff/' . (int) $u['id'] ?>">Back to today</a></div>
</div>
<?php if ($staffList): ?>
<nav class="audiences dash-staff">
  <span class="small muted">Staff dashboards:</span>
  <?php foreach ($staffList as $su): $suMe = (int) $su['id'] === Auth::id(); ?>
    <a href="<?= $suMe ? '/' : '/dashboard/staff/' . (int) $su['id'] ?>?day=<?= e($pastDay) ?>" class="<?= (int) $su['id'] === (int) $u['id'] ? 'active' : '' ?>"><?= e($suMe ? 'Me' : strtok($su['name'], ' ')) ?></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
<?php require __DIR__ . '/_daynav.php'; ?>
<?php if (!$snap): ?>
  <section class="card"><p class="muted">No saved dashboard for <?= e(fdate($pastDay, 'l j F')) ?>. Dashboards are saved every night at 11:55pm, starting 20 Nov 2026.</p></section>
<?php else: ?>
  <p class="small muted dash-past-note">As it was at <?= e(date('g:ia', strtotime((string) $snap['taken_at']))) ?> on <?= e(fdate((string) $snap['taken_at'], 'D j M')) ?>. Figures and lists are frozen from then; buttons are switched off.</p>
  <div class="dash-past"><?= $snap['html'] ?></div>
<?php endif; ?>
