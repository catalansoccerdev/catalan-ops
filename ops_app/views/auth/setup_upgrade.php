<h1>Database updates</h1>
<?php if ($applied): ?>
  <div class="flash ok">Applied: <?= e(implode(', ', $applied)) ?></div>
<?php elseif (!$pending): ?>
  <p>The database is up to date.</p>
<?php else: ?>
  <p>These updates are waiting: <?= e(implode(', ', $pending)) ?></p>
  <form method="post" action="/setup"><?= csrf_field() ?><button class="primary">Apply updates</button></form>
<?php endif; ?>
