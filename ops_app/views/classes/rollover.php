<?php
$fin = Auth::canSeeFinance();
$src = $s['source'];
$label = class_term_label($s['start']);
?>
<p class="crumbs"><a href="/classes">Classes</a></p>
<h1>Roll over to next term</h1>

<?php if ($done): ?>
  <section class="card">
    <h2>Done</h2>
    <ul class="done-list">
      <li><b><?= (int) $done['classes_new'] ?></b> new classes created for <?= e($label) ?><?= $done['classes_existing'] ? ' (' . (int) $done['classes_existing'] . ' already existed and were used as they were)' : '' ?></li>
      <li><b><?= (int) $done['children'] ?></b> children carried across<?= $done['skipped'] ? ' (' . (int) $done['skipped'] . ' were already in next term\'s class)' : '' ?></li>
    <?php if (!empty($done['empty'])): ?><li><b><?= (int) $done['empty'] ?></b> classes created empty, with nobody moved into them (Lapsed Members, Paid Lapse, New Members and similar lists)</li><?php endif; ?>
      <?php if ($s['invoices']): ?><li><b><?= (int) $done['invoices'] ?></b> invoices raised<?= $fin ? ', ' . money($done['invoice_total']) . ' in total' : '' ?>, dated <?= fdate($s['issue']) ?></li><?php endif; ?>
    </ul>
    <p class="hint">The new classes are <b>Pending</b> until they start. Children marked "not renewing" were left out. Running the rollover again won't double anyone up.</p>
    <div class="row"><a class="btn primary" href="/classes?status=pending">See next term's classes</a><a class="btn" href="/staff/import">Next: the rota</a></div>
  </section>
<?php return; endif; ?>

<form method="get" action="/classes/rollover" class="card">
  <input type="hidden" name="preview" value="1">
  <p class="hint">Copies a term's classes into the next term, moves every child across except those marked <b>Not renewing</b>, and raises their invoices. You'll see exactly what will happen before anything is saved.</p>
  <div class="row">
    <label>Roll over from
      <select name="source"><?php foreach ($s['terms'] as $t): ?><option value="<?= e($t['from']) ?>" <?= $src && $src['from'] === $t['from'] ? 'selected' : '' ?>><?= e($t['label']) ?> (<?= (int) $t['n'] ?> classes)</option><?php endforeach; ?></select></label>
    <label>Next term starts<input type="date" name="start" value="<?= e($s['start']) ?>" required></label>
    <label>Next term ends<input type="date" name="end" value="<?= e($s['end']) ?>" required></label>
  </div>
  <span class="hint">Each class's first and last session are moved onto its own day within these dates.</span>
  <div class="row gap-top">
    <?php if ($fin): ?>
      <label class="inline"><input type="checkbox" name="invoices" value="1" <?= $s['invoices'] ? 'checked' : '' ?>> Raise next term's invoices</label>
      <label>Invoice date<input type="date" name="issue" value="<?= e($s['issue']) ?>"></label>
    <?php else: ?>
      <input type="hidden" name="invoices" value="0"><span class="hint">Invoices will be left for someone with full finance access to raise.</span>
    <?php endif; ?>
    <button class="primary">Preview</button>
  </div>
</form>

<?php if ($plan !== null):
  $tot = ['classes' => 0, 'kids' => 0, 'nr' => 0, 'money' => 0.0];
  foreach ($plan as $p) {
      if (!$p['default_on']) continue;
      $tot['classes']++; $tot['kids'] += $p['start_empty'] ? 0 : $p['carry_n']; $tot['nr'] += (int) $p['source']['not_renewing_n'];
      $price = $p['existing'] ? $p['existing']['price'] : $p['source']['price'];
      $tot['money'] += ($p['start_empty'] ? 0 : $p['carry_n']) * (float) $price;
  } ?>
  <?php if (!$plan): ?>
    <section class="card"><p class="muted">No classes found in that term.</p></section>
  <?php else: ?>
  <form method="post" action="/classes/rollover" class="card rollover" id="rollover-form"
        data-confirm="Create next term's classes and move the children across<?= $s['invoices'] ? ', and raise their invoices' : '' ?>?">
    <?= csrf_field() ?>
    <input type="hidden" name="carry_form" value="1">
    <?php foreach (['source' => $src['from'], 'start' => $s['start'], 'end' => $s['end'], 'issue' => $s['issue'], 'invoices' => $s['invoices'] ? '1' : '0'] as $k => $v): ?>
      <input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>">
    <?php endforeach; ?>
    <h2><?= e($src['label']) ?> → <?= e($label) ?></h2>
    <div class="stats">
      <div class="stat"><b id="rt-classes"><?= $tot['classes'] ?></b><span>classes</span></div>
      <div class="stat"><b id="rt-kids"><?= $tot['kids'] ?></b><span>children moving across</span></div>
      <div class="stat quiet"><b><?= $tot['nr'] ?></b><span>not renewing — left behind</span></div>
      <?php if ($s['invoices'] && $fin): ?><div class="stat"><b id="rt-money"><?= money($tot['money']) ?></b><span>invoices to raise</span></div><?php endif; ?>
    </div>
    <p class="hint">Untick any class that isn't running next term. Prices can be changed here for new classes. Lapsed Members, Paid Lapse, New Members and similar lists are created empty: tick the number under Moving if you do want their children brought across.</p>
    <div class="table-wrap">
    <table class="list">
      <thead><tr><th><input type="checkbox" id="rt-all" checked aria-label="All classes"></th><th>Next term's class</th><th>Dates</th><th class="num">Moving</th><th class="num">Not renewing</th><th class="num">Price</th></tr></thead>
      <tbody>
      <?php foreach ($plan as $p): $c = $p['source']; $price = $p['existing'] ? $p['existing']['price'] : $c['price']; ?>
        <tr data-kids="<?= $p['start_empty'] ? 0 : (int) $p['carry_n'] ?>">
          <td><input type="checkbox" name="include[]" value="<?= (int) $c['id'] ?>" <?= $p['default_on'] ? 'checked' : '' ?> aria-label="Include <?= e($p['name']) ?>"></td>
          <td><?= e($p['name']) ?>
            <?php if ($p['existing']): ?> <span class="badge neutral" title="A class with this name already exists. Children are added to it.">already exists</span><?php endif; ?><?php if (!empty($p['start_empty'])): ?> <span class="badge neutral" title="Created for next term with nobody in it, unless you tick Moving">starts empty</span><?php endif; ?>
            <div class="small muted">from <a href="/classes/<?= (int) $c['id'] ?>"><?= e($c['name']) ?></a></div></td>
          <td class="small"><?= e(fdate($p['starts_on'], 'j M')) ?> – <?= e(fdate($p['ends_on'], 'j M')) ?></td>
          <td class="num"><?php if ($p['carry_n']): ?><label class="inline" title="Tick to move these children into next term's class"><input type="checkbox" name="carry[]" value="<?= (int) $c['id'] ?>" <?= $p['start_empty'] ? '' : 'checked' ?>> <?= (int) $p['carry_n'] ?></label><?php else: ?>0<?php endif; ?></td>
          <td class="num"><?= (int) $c['not_renewing_n'] ?: '' ?></td>
          <td class="num"><?php if ($p['existing']): ?><?= $price === null ? '—' : money($price) ?>
            <?php else: ?><input class="rt-price" name="price[<?= (int) $c['id'] ?>]" inputmode="decimal" value="<?= $price === null ? '' : number_format((float) $price, 2, '.', '') ?>" placeholder="no price" aria-label="Price for <?= e($p['name']) ?>"><?php endif; ?>
            <?php if ($price === null && $p['carry_n'] && $s['invoices']): ?><div class="small bad-text">No invoices without a price</div><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <div class="row actions gap-top">
      <button class="primary">Roll over<?= $s['invoices'] ? ' and raise invoices' : '' ?></button>
      <span class="hint">Nothing changes in this term's classes. Safe to run again — anyone already moved is skipped.</span>
    </div>
  </form>
  <?php endif; ?>
<?php endif; ?>
