<?php $ages = sesscat_ages(); $v = fn($f) => @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . $f) ?: 1; ?>
<script src="/assets/sessions-list.js?v=<?= $v('/assets/sessions-list.js') ?>" defer></script>
<div class="card-head">
  <h1>Session catalogue</h1>
  <div class="actions">
    <a class="btn" href="/coach">Open coach view</a>
    <a class="btn" href="/plans/programmes">Programmes</a>
 <a class="btn" href="/plans/import">Import</a>
    <a class="btn primary" href="/plans/new<?= $topic ? '?topic=' . $topic : '' ?>">New session</a>
  </div>
</div>
<p class="muted">Coaching sessions by topic and age group. Published sessions show on the coach view at <b>ops.catalansoccer.com/coach</b>, which coaches open on their phones with the coach PIN. Drafts are only visible here.</p>

<nav class="audiences">
  <a href="<?= e(url('/plans', ['topic' => $topic ?: null, 'q' => $q])) ?>" class="<?= $age === '' ? 'active' : '' ?>">All ages</a>
  <?php foreach ($ages as $k => $g): ?>
    <a href="<?= e(url('/plans', ['topic' => $topic ?: null, 'age' => $k, 'q' => $q])) ?>" class="age-<?= e($k) ?> <?= $age === $k ? 'active' : '' ?>"><?= e($g['label']) ?> <?= e($g['ages']) ?> <span><?= (int) $ageCounts[$k] ?></span></a>
  <?php endforeach; ?>
</nav>

<form class="filters" method="get" action="/plans">
  <label>Topic
    <select name="topic">
      <option value="">All topics</option>
      <?php foreach ($topics as $t): ?><option value="<?= (int) $t['id'] ?>" <?= $topic === (int) $t['id'] ? 'selected' : '' ?>><?= ($t['kind'] ?? '') === 'technique' ? 'Technique · ' : '' ?><?= e($t['name']) ?> (<?= (int) $t['sessions'] ?>)</option><?php endforeach; ?>
    </select>
  </label>
  <?php if ($age): ?><input type="hidden" name="age" value="<?= e($age) ?>"><?php endif; ?>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search sessions" aria-label="Search sessions">
  <button>Filter</button>
</form>

<?php $back = http_build_query(array_filter(['topic' => $topic ?: null, 'age' => $age ?: null, 'q' => $q !== '' ? $q : null])); ?>
<form method="post" action="/plans/bulk" class="pick" id="sess-pick" data-total="<?= count($rows) ?>">
<?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>"><input type="hidden" name="confirm_delete" value="">
<div class="pick-bar">
  <span class="pick-count" id="sess-pick-count">Tick sessions to change several at once</span>
  <select name="action" id="sess-pick-action" aria-label="What to do">
    <option value="">With ticked…</option>
    <option value="publish">Publish</option>
    <option value="draft">Unpublish (back to draft)</option>
    <option value="topic">Move to topic</option>
    <option value="age_add">Add an age group</option>
    <option value="age_remove">Remove an age group</option>
    <option value="delete">Delete permanently…</option>
  </select>
  <select class="pick-field" data-for="topic" name="topic_id" aria-label="Topic">
    <option value="">Choose topic…</option>
    <?php foreach ($topics as $t): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?>
  </select>
  <input class="pick-field" data-for="topic" name="new_topic" maxlength="80" placeholder="…or a new topic" aria-label="New topic">
  <select class="pick-field" data-for="age_add age_remove" name="age_group" aria-label="Age group">
    <option value="">Choose age group…</option>
    <?php foreach ($ages as $k => $g): ?><option value="<?= e($k) ?>"><?= e($g['label']) ?> <?= e($g['ages']) ?></option><?php endforeach; ?>
  </select>
  <button class="primary small">Apply</button>
</div>
<div class="table-wrap">
<table class="list">
  <thead><tr><th class="tick"><input type="checkbox" id="sess-pick-page" aria-label="Tick all on this page"></th><th>Session</th><th>Topic</th><th>Age groups</th><th class="num">Stages</th><th class="num">Mins</th><th>Status</th><th>Updated</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td class="tick"><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>" class="sess-row" aria-label="Tick <?= e($r['title']) ?>" data-title="<?= e($r['title']) ?>"></td>
      <td><a href="/plans/<?= (int) $r['id'] ?>/edit"><b><?= e($r['title']) ?></b></a><?php if ($r['subtitle']): ?><br><span class="muted small"><?= e($r['subtitle']) ?></span><?php endif; ?></td>
      <td><?= e($r['topic_name'] ?? '—') ?></td>
      <td><?= e(sesscat_age_labels($r['age_groups'])) ?><?php if ($r['ages_label']): ?><br><span class="muted small"><?= e($r['ages_label']) ?></span><?php endif; ?></td>
      <td class="num"><?= (int) $r['stage_count'] ?></td>
      <td class="num"><?= $r['minutes'] !== null ? (int) $r['minutes'] : '' ?></td>
      <td><?= $r['status'] === 'published' ? '<span class="badge good">Published</span>' : '<span class="badge warn">Draft</span>' ?></td>
      <td class="nowrap"><?= e(fdate($r['updated_at'])) ?><?php if ($r['updated_name']): ?><br><span class="muted small"><?= e($r['updated_name']) ?></span><?php endif; ?></td>
      <td class="num nowrap">
        <a class="btn small" href="/coach/sessions/<?= (int) $r['id'] ?>">View</a>
        <a class="btn small" href="/plans/<?= (int) $r['id'] ?>/edit">Edit</a>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="9" class="muted">No sessions yet<?= $topic || $age || $q ? ' for this filter' : '' ?>. Use <b>New session</b> or <b>Import</b>.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
</form>

<div class="grid2 gap-top">
  <section class="card">
    <h2>Topics</h2>
    <p class="muted small">Coaches pick a topic first, then an age group. Lower numbers show first.</p>
    <table class="list">
      <thead><tr><th>Topic</th><th class="num">Published</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($topics as $t): ?>
        <tr>
          <td><a href="/plans?topic=<?= (int) $t['id'] ?>"><?= e($t['name']) ?></a></td>
          <td class="num"><?= (int) $t['published'] ?> / <?= (int) $t['sessions'] ?></td>
          <td class="num nowrap">
            <details class="confirm"><summary>Edit</summary>
              <form method="post" action="/plans/topics/<?= (int) $t['id'] ?>"><?= csrf_field() ?>
                <input name="name" value="<?= e($t['name']) ?>" maxlength="80" required aria-label="Topic name">
                <input name="sort_order" type="number" class="short" value="<?= (int) $t['sort_order'] ?>" aria-label="Order">
                <button class="small">Save</button></form>
            </details>
            <?php if (!(int) $t['sessions']): ?>
            <details class="confirm"><summary>Delete</summary>
              <form method="post" action="/plans/topics/<?= (int) $t['id'] ?>/delete"><?= csrf_field() ?><button class="danger small">Delete topic</button></form>
            </details>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$topics): ?><tr><td colspan="3" class="muted">No topics yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
    <form method="post" action="/plans/topics" class="inline-form gap-top"><?= csrf_field() ?>
      <input name="name" maxlength="80" placeholder="New topic, e.g. Passing" aria-label="New topic" required>
      <button class="small">Add topic</button>
    </form>
  </section>

  <section class="card">
    <h2>Coach PIN</h2>
    <p class="muted small"><?= $pinSet ? 'A PIN is set. Changing it asks every coach for the new one.' : 'No PIN set yet. Coaches can\'t open the catalogue until you set one.' ?> Once entered, a phone stays unlocked for <?= SESSCAT_PIN_DAYS ?> days.</p>
    <form method="post" action="/plans/pin" class="inline-form"><?= csrf_field() ?>
      <input name="pin" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" placeholder="4–8 digits" aria-label="New coach PIN" required autocomplete="off">
      <button class="small primary"><?= $pinSet ? 'Change PIN' : 'Set PIN' ?></button>
    </form>
    <p class="hint">Share with coaches: <b>ops.catalansoccer.com/coach</b> + the PIN. They can add it to their home screen.</p>
  </section>
</div>
