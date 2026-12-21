<p class="crumbs"><a href="<?= e($back) ?>">Families</a></p>
<h1>Send a text</h1>
<?php if (!$ready): ?>
  <section class="card"><p class="bad-text">Texts aren't set up yet. An admin needs to add the Esendex details on <a href="/admin/sms">Admin → SMS</a> first.</p></section>
<?php else: ?>
<?php $parts = array_sum(array_map(fn($s) => $s['body'] !== '' ? sms_parts($s['body']) : 0, $send)); $n = count($send); ?>
<form method="post" action="/sms/send" class="stack" id="sms-form"><?= csrf_field() ?>
  <input type="hidden" name="back" value="<?= e($back) ?>">
  <?php foreach ($ids as $i): ?><input type="hidden" name="ids[]" value="<?= (int) $i ?>"><?php endforeach; ?>
  <section class="card">
    <div class="card-head"><h2><?= $n ?> <?= $n === 1 ? 'parent' : 'parents' ?> will get a text</h2>
      <span class="muted"><?= $parts ?> text credit<?= $parts === 1 ? '' : 's' ?></span></div>
    <label>Template
      <select name="template_id" id="sms-template">
        <?php foreach ($templates as $t): ?>
          <option value="<?= (int) $t['id'] ?>" data-body="<?= e($t['body']) ?>" <?= (int) $t['id'] === (int) $templateId ? 'selected' : '' ?>><?= e($t['name']) ?></option>
        <?php endforeach; ?>
        <option value="0" data-body="" <?= !$templateId ? 'selected' : '' ?>>✎ Write my own message</option>
      </select></label>
    <label>Message <span class="small muted">({parent} and {child} are filled in for each family)</span>
      <textarea name="body" id="sms-body" rows="4" maxlength="<?= SMS_MAX ?>" required><?= e($body) ?></textarea></label>
    <p class="small muted"><span id="sms-count"><?= mb_strlen($body) ?></span> characters. Up to 160 is one text credit per family.</p>
    <label class="inline"><input type="checkbox" name="save_template" value="1" id="sms-save"> Save this message as a new template</label>
    <label class="sms-save-name">Template name <input name="save_as" maxlength="80" placeholder="e.g. Kit ready to collect"></label>
    <div class="row actions">
      <?php if ($send): ?><button class="primary" data-confirm-click="Send <?= $n ?> text<?= $n === 1 ? '' : 's' ?> now?">Send <?= $n ?> text<?= $n === 1 ? '' : 's' ?></button><?php endif; ?>
      <button type="submit" formaction="/sms/compose" formnovalidate>Update preview</button>
      <a class="btn" href="/sms/templates">Manage templates</a>
    </div>
  </section>
</form>
<section class="card" id="sms-preview">
  <h2>Preview</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Family</th><th>Mobile</th><th>Text</th><th class="num">Characters</th></tr></thead>
    <?php foreach ($send as $s): ?>
      <tr><td><a href="/families/<?= (int) $s['id'] ?>"><?= e($s['name']) ?></a></td><td class="nowrap"><?= e('0' . substr($s['to'], 2)) ?></td>
        <td><?= $s['body'] !== '' ? e($s['body']) : '<span class="muted">Write the message, then press Update preview</span>' ?></td>
        <td class="num<?= mb_strlen($s['body']) > 160 ? ' bad-text' : '' ?>"><?= mb_strlen($s['body']) ?></td></tr>
    <?php endforeach; ?>
  </table></div>
</section>
<?php endif; ?>
<?php if ($skip): ?>
  <section class="card">
    <h2><?= count($skip) ?> skipped: no mobile number</h2>
    <p class="small"><?= implode(', ', array_map(fn($f) => '<a href="/families/' . (int) $f['id'] . '">' . e($f['name']) . '</a>', $skip)) ?></p>
  </section>
<?php endif; ?>
