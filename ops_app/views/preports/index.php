<?php /* Player reports home (26 Nov 2026): classes with reports, classes to start, and the AI settings. */ require __DIR__ . '/_head.php'; ?>
<h1>Player reports</h1>
<p class="muted">Score each child with the Player Report Builder, let the AI write it up, read it and mark it checked, then release the class's reports to parents.</p>

<section class="card">
  <h2>Classes with reports</h2>
  <?php if ($batches): ?>
    <table class="list">
      <thead><tr><th>Class</th><th>Term</th><th class="num">Reports</th><th class="num">Checked</th><th class="num">With parents</th></tr></thead>
      <tbody>
      <?php foreach ($batches as $bt): ?>
        <tr>
          <td><a href="/player-reports/<?= (int) $bt['id'] ?>"><?= e($bt['label']) ?></a> <span class="small muted"><?= e($bt['class_name']) ?></span></td>
          <td><?= e(prp_term_label(['name' => $bt['class_name'], 'starts_on' => $bt['starts_on']])) ?></td>
          <td class="num"><?= (int) $bt['n'] ?> / <?= (int) $bt['in_class'] ?></td>
          <td class="num"><?= (int) $bt['checked'] ?></td>
          <td class="num"><?= (int) $bt['released'] ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php else: ?>
    <p class="muted">None yet. Start with a class below, or use the Player reports button on any class page.</p>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Start reports for a class <span class="small muted">this term and next</span></h2>
  <table class="list">
    <tbody>
    <?php foreach ($start as $p): ?>
      <tr><td><?= e($p['label']) ?> <span class="small muted"><?= e($p['name']) ?></span></td><td><?= e($p['term']) ?></td><td class="num"><?= (int) $p['in_class'] ?> children</td><td><a class="btn small" href="/player-reports/class/<?= (int) $p['id'] ?>">Start</a></td></tr>
    <?php endforeach; ?>
    <?php if (!$start): ?><tr><td class="muted">Every class this term and next has reports started.</td></tr><?php endif; ?>
    </tbody>
  </table>
</section>

<section class="card" id="ai">
  <h2>AI writing</h2>
  <p><?= $hasKey ? '<span class="badge good">On</span> Reports can be written with AI (model: ' . e($model) . ').' : '<span class="badge">Off</span> No AI key yet, so reports use the builder\'s standard wording.' ?></p>
  <p class="small muted">The AI rewrites the standard wording so each report reads naturally, using only the scores and notes. It never sees a child's name: names are swapped out before anything is sent and put back after. The coach's note and the home challenge are never changed.</p>
  <?php if ($canAdmin): ?>
    <form method="post" action="/player-reports/ai-settings" class="stack" autocomplete="off"><?= csrf_field() ?>
      <div class="row">
        <label>Anthropic API key<input type="password" name="key" placeholder="<?= $hasKey ? 'Saved (leave blank to keep it)' : 'sk-ant-…' ?>" autocomplete="new-password"></label>
        <label>Model<input name="model" value="<?= e($model) ?>"></label>
      </div>
      <div class="actions"><button class="primary">Save AI settings</button>
        <?php if ($hasKey): ?><label class="inline"><input type="checkbox" name="remove" value="1"> Remove the key</label><?php endif; ?></div>
    </form>
  <?php else: ?>
    <p class="small muted">Only admins can change the AI settings.</p>
  <?php endif; ?>
</section>
