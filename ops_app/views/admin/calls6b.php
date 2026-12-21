<?php require __DIR__ . '/_tabs.php'; ?>
<h1>6B call history</h1>
<section class="card stack">
  <p>Calls copied from 6B: <b><?= number_format((int) $stats['n']) ?></b> on <?= number_format((int) $stats['fams']) ?> families
    <?php if ($stats['n']): ?>(<?= e(date('j M Y', strtotime($stats['first']))) ?> to <?= e(date('j M Y', strtotime($stats['last']))) ?>)<?php endif; ?>
    <?= $last ? '· last batch ' . e(date('j M Y H:i', strtotime($last))) : '' ?></p>
  <p class="small muted">Each call shows on the family's page with its date, outcome, notes and who made it in 6B. Running the copy again only adds calls that aren't already here.</p>
  <p class="small">Copy key (valid until <?= e($until) ?>): <input readonly class="copy-field" id="calls6b-token" value="<?= e($token) ?>"></p>
</section>

