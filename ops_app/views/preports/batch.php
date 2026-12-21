<?php
/* A class's player reports: who's scored, AI wording, checked and released (26 Nov 2026). */
require __DIR__ . '/_head.php';
$count = count($rows);
$scored = count(array_filter($rows, fn($r) => $r['status']['scored'] > 0));
$checked = count(array_filter($rows, fn($r) => $r['status']['checked']));
$released = count(array_filter($rows, fn($r) => $r['status']['released']));
// "Write all with AI" leaves out reports already checked or with parents, so nothing anyone has read changes under them
$aiReady = fn($st) => $st['scored'] > 0 && in_array($st['wording'], ['standard', 'stale'], true) && !$st['checked'] && !$st['released'];
$needAi = array_filter($rows, fn($r) => $aiReady($r['status']));
?>
<p class="crumbs"><a href="/player-reports">Player reports</a></p>
<h1>Player reports: <?= e($b['label']) ?> <span class="badge"><?= e($term) ?></span></h1>
<p class="small muted">Class: <a href="/classes/<?= (int) $b['programme_id'] ?>"><?= e($b['class_name']) ?></a></p>

<div class="stats">
  <div class="stat"><b><?= $count ?></b><span>Children</span></div>
  <div class="stat <?= $scored ? '' : 'quiet' ?>"><b><?= $scored ?></b><span>Scored</span></div>
  <div class="stat <?= $checked ? '' : 'quiet' ?>"><b><?= $checked ?></b><span>Checked</span></div>
  <div class="stat <?= $released ? '' : 'quiet' ?>"><b><?= $released ?></b><span>With parents</span></div>
</div>

<div class="actions">
  <?php if ($rows): ?><a class="btn primary" href="/player-reports/<?= (int) $b['id'] ?>/child/<?= (int) $rows[0]['id'] ?>">Start scoring</a><?php endif; ?>
  <?php if ($hasKey && $needAi): ?>
    <button type="button" data-ai-all data-csrf="<?= e(csrf_token()) ?>" title="Writes each scored report that still has the standard wording and hasn't been checked, one at a time">Write <?= count($needAi) ?> with AI</button>
  <?php endif; ?>
  <?php if ($scored): ?><a class="btn" href="/player-reports/<?= (int) $b['id'] ?>/pdf" target="_blank" rel="noopener">All reports (one PDF)</a><?php endif; ?>
  <?php if ($releasable): ?>
    <form method="post" action="/player-reports/<?= (int) $b['id'] ?>/release" data-confirm="Release <?= $releasable ?> checked report<?= $releasable === 1 ? '' : 's' ?> to parents? They'll see them in their account."><?= csrf_field() ?><button>Release <?= $releasable ?> checked report<?= $releasable === 1 ? '' : 's' ?></button></form>
  <?php endif; ?>
</div>
<p class="small muted prp-ai-progress" data-ai-progress hidden></p>
<?php if (!$hasKey): ?><p class="small muted">Reports use the builder's standard wording. An admin can add an AI key on <a href="/player-reports">Player reports</a> to have them written with AI.</p><?php endif; ?>

<section class="card">
  <table class="list prp-roster">
    <thead><tr><th>Child</th><th>Age</th><th>Report</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $st = $r['status']; $base = '/player-reports/' . (int) $b['id'] . '/child/' . (int) $r['id']; ?>
      <tr <?= $aiReady($st) ? 'data-ai-url="' . $base . '/ai"' : '' ?>>
        <td><a href="<?= $base ?>"><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></a><?= $r['in_class'] ? '' : ' <span class="badge">Not in the class now</span>' ?></td>
        <td class="num"><?= $r['age'] ?: '—' ?></td>
        <td data-ai-cell><?php require __DIR__ . '/_badges.php'; ?></td>
        <td class="nowrap"><a href="<?= $base ?>">Scores</a> · <a href="<?= $base ?>/report">Report</a><?= $st['scored'] ? ' · <a href="' . $base . '/pdf" target="_blank" rel="noopener">PDF</a>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="4" class="muted">No children in this class.</td></tr><?php endif; ?>
    </tbody>
  </table>
</section>

<details class="card add">
  <summary>Report settings</summary>
  <form method="post" action="/player-reports/<?= (int) $b['id'] ?>/settings" class="stack"><?= csrf_field() ?>
    <?php require __DIR__ . '/_settings.php'; ?>
    <p class="hint">Changing these after reports are written marks their wording as "Scores changed" so you can rewrite them.</p>
    <div class="actions"><button class="primary">Save settings</button></div>
  </form>
</details>
