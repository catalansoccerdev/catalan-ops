<p class="crumbs"><a href="/plans">Sessions</a> › Import</p>
<h1>Import sessions</h1>
<?php if ($errors): ?><div class="flash bad"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>

<?php if ($preview !== null): ?>
<section class="card">
  <h2>Check before importing</h2>
  <table class="list">
    <thead><tr><th>#</th><th>Session</th><th>Topic</th><th>Age groups</th><th class="num">Stages</th><th>Status</th><th>Problems</th></tr></thead>
    <tbody>
    <?php $ok = 0; foreach ($preview as $p): $ok += $p['errors'] ? 0 : 1; ?>
      <tr class="<?= $p['errors'] ? 'faded' : '' ?>">
        <td><?= (int) $p['n'] ?></td>
        <td><b><?= e($p['fields']['title'] ?: '(no title)') ?></b><?php if ($p['fields']['subtitle']): ?><br><span class="muted small"><?= e($p['fields']['subtitle']) ?></span><?php endif; ?></td>
        <td><?= e($p['topic']) ?><?= $p['topic'] !== '' && !Db::value('SELECT id FROM session_topics WHERE name = ?', [$p['topic']]) ? ' <span class="badge blue">new</span>' : '' ?></td>
        <td><?= e(sesscat_age_labels($p['fields']['age_groups'])) ?></td>
        <td class="num"><?= count($p['stages']) ?></td>
        <td><?= $p['fields']['status'] === 'published' ? '<span class="badge good">Published</span>' : '<span class="badge warn">Draft</span>' ?></td>
        <td class="bad-text"><?= e(implode(' ', $p['errors'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <form method="post" action="/plans/import" class="actions gap-top"><?= csrf_field() ?>
    <textarea name="json" hidden><?= e($json) ?></textarea>
    <input type="hidden" name="go" value="1">
    <?php if ($ok): ?><button class="primary">Import <?= $ok ?> session<?= $ok === 1 ? '' : 's' ?></button><?php else: ?><span class="bad-text">Nothing can be imported. Fix the problems and check again.</span><?php endif; ?>
    <a class="btn" href="/plans/import">Start again</a>
  </form>
</section>
<?php endif; ?>

<form method="post" action="/plans/import" enctype="multipart/form-data" class="card gap-top stack"><?= csrf_field() ?>
  <p class="muted">Paste session JSON (or upload a .json file). Claude prepares this from your session plans. Each import adds new sessions; it never changes existing ones.</p>
  <label>JSON file <input type="file" name="file" accept=".json,application/json"></label>
  <label>…or paste it <textarea name="json" rows="12" spellcheck="false"><?= $preview === null ? e($json) : '' ?></textarea></label>
  <button class="primary">Check</button>
</form>

<details class="card gap-top">
  <summary><b>JSON format</b></summary>
<pre class="small">[
  {
    "topic": "Passing",
    "age_groups": ["super", "mini"],
    "title": "Passing &amp; Dribbling",
    "subtitle": "Rice, Saka &amp; Bellingham",
    "ages": "6–13", "minutes": 30, "players": "14", "area": "20 × 25m",
    "equipment": "Balls, gate poles, bibs",
    "summary": "…",
    "status": "draft",
    "stages": [
      {
        "title": "Introduction", "word": "exploration", "minutes": 3,
        "description": "…", "cue": "…", "questions": ["…", "…"],
        "diagram": { "pitch": "full", "label": "20 × 25m TRAINING AREA",
          "items": [ {"t":"p","team":"a","label":"A1","x":46,"y":24}, {"t":"ball","x":46.5,"y":25.9},
                     {"t":"gate","c":"red","x":34,"y":20}, {"t":"pass","pts":[[45,24],[54,19]]} ] }
      }
    ]
  }
]</pre>
  <p class="small muted">Age groups: <?= e(implode(', ', array_keys(sesscat_ages()))) ?>. Pitch is 120 × 80 units; the playing area runs from x 10 to 110 and y 8 to 72. Items: p (team a / d / n), ball, gate, cone, box, goal, pass, run, dribble.</p>
</details>
