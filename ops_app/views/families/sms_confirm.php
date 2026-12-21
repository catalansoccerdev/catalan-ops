<p class="crumbs"><a href="<?= e($back) ?>">Families</a></p>
<h1>Send "we tried to call" text</h1>
<?php if (!$ready): ?>
  <section class="card"><p class="bad-text">Texts aren't set up yet. An admin needs to add the Esendex details on <a href="/admin/sms">Admin → SMS</a> first.</p></section>
<?php else: ?>
<?php $parts = array_sum(array_map(fn($s) => sms_parts($s['body']), $send)); ?>
<form method="post" action="/sms/tried" class="stack" data-confirm="Send these texts now?"><?= csrf_field() ?>
  <?php foreach ($ids as $i): ?><input type="hidden" name="ids[]" value="<?= (int) $i ?>"><?php endforeach; ?>
  <section class="card">
    <div class="card-head"><h2><?= count($send) ?> <?= count($send) === 1 ? 'parent' : 'parents' ?> will get a text</h2>
      <span class="muted"><?= $parts ?> text credit<?= $parts === 1 ? '' : 's' ?></span></div>
    <label>Message <span class="small muted">({parent} and {child} are filled in for each family; keep it under 160 characters for one credit each)</span>
      <textarea name="template" rows="3" maxlength="255" required><?= e($template) ?></textarea></label>
    <p class="small muted">Changing the wording here only changes this send. The saved wording is on Admin → SMS.</p>
    <?php if ($send): ?>
      <button class="primary">Send <?= count($send) ?> text<?= count($send) === 1 ? '' : 's' ?></button>
    <?php endif; ?>
  </section>
</form>
<section class="card">
  <h2>Preview</h2>
  <table class="list">
    <thead><tr><th>Family</th><th>Mobile</th><th>Text</th><th class="num">Characters</th></tr></thead>
    <?php foreach ($send as $s): ?>
      <tr><td><a href="/families/<?= (int) $s['id'] ?>"><?= e($s['name']) ?></a></td><td class="nowrap"><?= e('0' . substr($s['to'], 2)) ?></td>
        <td><?= e($s['body']) ?></td><td class="num<?= mb_strlen($s['body']) > 160 ? ' bad-text' : '' ?>"><?= mb_strlen($s['body']) ?></td></tr>
    <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>
<?php if ($skip): ?>
<section class="card">
  <h2><?= count($skip) ?> skipped: no mobile number</h2>
  <p class="small"><?= implode(', ', array_map(fn($f) => '<a href="/families/' . (int) $f['id'] . '">' . e($f['name']) . '</a>', $skip)) ?></p>
</section>
<?php endif; ?>
