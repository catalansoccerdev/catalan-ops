<p class="crumbs"><a href="/families">Families</a></p>
<h1>Text templates</h1>
<p class="muted">These appear in the Template list on the text screen (Families → tick families → With ticked… → Send a text). {parent} becomes the parent's first name and {child} the child's name. Up to 160 characters is one text credit.</p>
<?php foreach ($templates as $t): ?>
  <form method="post" action="/sms/templates" class="card stack"><?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
    <label>Name <input name="name" value="<?= e($t['name']) ?>" maxlength="80" required></label>
    <label>Message <span class="small muted">(<?= mb_strlen((string) $t['body']) ?> characters)</span>
      <textarea name="body" rows="3" maxlength="<?= SMS_MAX ?>" required><?= e($t['body']) ?></textarea></label>
    <div class="row actions">
      <button class="primary">Save</button>
      <?php if ($t['slug'] === 'tried'): ?>
        <span class="small muted">Also used by the "Send failed call text" button on family pages, so it can't be deleted.</span>
      <?php else: ?>
        <button name="action" value="delete" class="danger" data-confirm-click="Delete the &quot;<?= e($t['name']) ?>&quot; template?">Delete</button>
      <?php endif; ?>
    </div>
  </form>
<?php endforeach; ?>
<form method="post" action="/sms/templates" class="card stack"><?= csrf_field() ?>
  <h2>Add a template</h2>
  <label>Name <input name="name" maxlength="80" required placeholder="e.g. Kit ready to collect"></label>
  <label>Message <textarea name="body" rows="3" maxlength="<?= SMS_MAX ?>" required placeholder="Hi {parent}, …"></textarea></label>
  <div class="row actions"><button class="primary">Add template</button></div>
</form>
