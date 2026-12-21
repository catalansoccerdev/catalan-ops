<div class="card-head">
  <h1>Programmes</h1>
  <div class="actions">
    <a class="btn" href="/plans">Session catalogue</a>
    <a class="btn" href="/coach/programmes">Open coach view</a>
  </div>
</div>
<p class="muted">A programme is a set of catalogue sessions in a fixed order, e.g. The Gauntlet, weeks 1 to 6. Coaches see the programme on the coach view, and every session in it shows <b>Week 3 of 6</b> with previous and next links. Draft programmes are only visible to staff.</p>

<div class="grid2 gap-top">
  <section class="card">
    <table class="list">
      <thead><tr><th>Programme</th><th>Type</th><th class="num">Sessions</th><th>Status</th><th class="num">Order</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><a href="/plans/programmes/<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a></td>
          <td><?= ($r['kind'] ?? '') === 'series' ? 'Guide series' : 'Weekly' ?></td>
          <td class="num"><?= (int) $r['n'] ?></td>
          <td><?= $r['status'] === 'published' ? 'Published' : 'Draft' ?></td>
          <td class="num"><?= (int) $r['sort_order'] ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="5" class="muted">No programmes yet. Add the first one here.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </section>

  <section class="card">
    <h2>Add a programme</h2>
    <form method="post" action="/plans/programmes"><?= csrf_field() ?>
      <label>Name<br><input name="name" maxlength="100" required placeholder="e.g. The Gauntlet"></label>
      <p><label>Type<br><select name="kind">
        <?php foreach (prog_kinds() as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
      </select></label></p>
      <button class="btn primary">Add programme</button>
    </form>
  </section>
</div>
