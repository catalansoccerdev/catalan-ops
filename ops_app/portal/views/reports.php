<?php /** Reports tab (26 Nov 2026): each child's end-of-term player reports, once staff have released them in Ops. */ ?>
<h1 class="pa-vh">Reports</h1>
<?php foreach ($kids as $k): ?>
  <section class="pa-card pa-kid">
    <div class="pa-kid-head">
      <span class="pa-avatar" aria-hidden="true"><?= e(pa_initial($k['name'])) ?></span>
      <h2><?= e($k['name']) ?></h2>
    </div>
    <ul class="pa-rows">
      <?php if (!$k['reports']): ?>
        <li class="pa-row pa-muted"><?= pa_icon('report') ?><span><?= $k['next'] !== '' ? 'Your next report is due at the end of the ' . e($k['next']) . ' term' : 'No reports yet' ?></span></li>
      <?php endif; ?>
      <?php foreach ($k['reports'] as $r): ?>
        <li class="pa-row pa-rep-row">
          <a class="pa-rep-link" href="<?= e(pa_url('/reports/' . (int) $r['id'])) ?>">
            <?= pa_icon('report') ?>
            <span class="pa-row-main"><b><?= e($r['term'] !== '' ? $r['term'] . ' report' : 'Player report') ?></b><span class="pa-sub"><?= e((string) $r['label']) ?></span></span>
            <?php if ($r['new']): ?><span class="pa-chip pa-chip-new">New</span><?php endif; ?>
            <?= pa_icon('chevron') ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endforeach; ?>
<p class="pa-note pa-muted pa-small"><?= pa_icon('clock') ?>Your coaches’ reports appear here at the end of each term</p>
