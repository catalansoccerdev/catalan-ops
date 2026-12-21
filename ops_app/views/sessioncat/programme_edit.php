<?php
$word = prog_step_word($p);
$groups = [];
foreach ($sessions as $s) {
    $groups[$s['topic_name'] ?? 'No topic'][] = $s;
}
$blank = ['position' => '', 'id' => 0, 'note' => ''];
$rowsOut = array_merge($items, array_fill(0, max(4, 8 - count($items)), $blank));
$select = function (int $current) use ($groups): string {
    $h = '<option value="">(empty)</option>';
    foreach ($groups as $topic => $list) {
        $h .= '<optgroup label="' . e($topic) . '">';
        foreach ($list as $s) {
            $h .= '<option value="' . (int) $s['id'] . '"' . ((int) $s['id'] === $current ? ' selected' : '') . '>'
                . e($s['title']) . ($s['subtitle'] ? ' / ' . e($s['subtitle']) : '') . ($s['status'] !== 'published' ? ' (draft)' : '') . '</option>';
        }
        $h .= '</optgroup>';
    }
    return $h;
};
?>
<div class="card-head">
  <h1><?= e($p['name']) ?></h1>
  <div class="actions">
    <a class="btn" href="/plans/programmes">All programmes</a>
    <a class="btn" href="/coach/programmes/<?= (int) $p['id'] ?>">Open coach view</a>
  </div>
</div>

<form method="post" action="/plans/programmes/<?= (int) $p['id'] ?>"><?= csrf_field() ?>
<div class="grid2">
  <section class="card">
    <h2>Details</h2>
    <p><label>Name<br><input name="name" value="<?= e($p['name']) ?>" maxlength="100" required></label></p>
    <p><label>Type<br><select name="kind">
      <?php foreach (prog_kinds() as $k => $label): ?><option value="<?= e($k) ?>"<?= $p['kind'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select></label></p>
    <p><label>Summary (shown to coaches at the top of the programme)<br><textarea name="summary" rows="4"><?= e($p['summary'] ?? '') ?></textarea></label></p>
    <p><label>Order on the programmes list (lower shows first)<br><input type="number" name="sort_order" value="<?= (int) $p['sort_order'] ?>"></label></p>
    <p>
      <label><input type="radio" name="status" value="draft"<?= $p['status'] !== 'published' ? ' checked' : '' ?>> Draft (staff only)</label>
      <label><input type="radio" name="status" value="published"<?= $p['status'] === 'published' ? ' checked' : '' ?>> Published (coaches can see it)</label>
    </p>
  </section>

  <section class="card">
    <h2>Sessions in order</h2>
    <p class="muted small">The number sets the order. To move a session, change its number, e.g. type 2.5 to put it between <?= strtolower($word) ?> 2 and <?= strtolower($word) ?> 3. On save the <?= strtolower($word) ?>s are renumbered 1, 2, 3 ... To remove one, set it to (empty). Save to get more empty rows.</p>
    <table class="list">
      <thead><tr><th class="num"><?= e($word) ?></th><th>Session</th><th>Note for coaches (optional)</th></tr></thead>
      <tbody>
      <?php foreach ($rowsOut as $it): ?>
        <tr>
          <td class="num"><input type="text" inputmode="decimal" name="pos[]" value="<?= e((string) $it['position']) ?>" size="3" aria-label="<?= e($word) ?> number"></td>
          <td><select name="session[]" aria-label="Session"><?= $select((int) $it['id']) ?></select></td>
          <td><input name="note[]" value="<?= e((string) ($it['note'] ?? '')) ?>" maxlength="150" placeholder="e.g. Alternative: Over the Mannequin" aria-label="Note"></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>
</div>

<p class="gap-top">
  <button class="btn primary">Save programme</button>
  <button class="btn" name="then" value="view">Save and view as coach</button>
</p>
</form>

<details class="confirm gap-top"><summary>Delete this programme…</summary>
  <form method="post" action="/plans/programmes/<?= (int) $p['id'] ?>/delete"><?= csrf_field() ?>
    <p class="muted small">This only removes the programme. The sessions stay in the catalogue.</p>
    <button class="btn danger">Delete programme</button>
  </form>
</details>
