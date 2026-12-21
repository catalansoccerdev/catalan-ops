<?php require __DIR__ . '/_tabs.php'; ?>
<h1>SMS (Esendex)</h1>
<p class="muted">Ops sends texts through your Esendex account using an <b>API key</b> (Esendex portal → Developer Tools) and your <b>account reference</b> (Esendex portal → My Account).</p>
<form method="post" action="/admin/sms" class="card stack"><?= csrf_field() ?>
  <div class="row">
        <label>API key <input type="password" name="esendex_pass" autocomplete="new-password" placeholder="<?= $hasPass ? 'Saved (leave blank to keep)' : 'Paste it here' ?>" size="26"></label>
    <label>Account reference <input name="esendex_account" value="<?= e($account) ?>" placeholder="EX0000000" size="12"></label>
    <label>Sender name <input name="sms_from" value="<?= e($from) ?>" maxlength="11" placeholder="Up to 11 letters" size="12"></label>
  </div>
  <label>"We tried to call" text <span class="small muted">({parent} and {child} are filled in for each family)</span>
    <textarea name="sms_tried_text" rows="3" maxlength="255"><?= e($tried) ?></textarea></label>
  <button class="primary">Save SMS settings</button>
</form>
<form method="post" action="/admin/sms" class="card inline-form"><?= csrf_field() ?>
  <input type="hidden" name="action" value="test">
  <label>Send a test text to <input name="test_to" placeholder="07…" size="14"></label>
  <button>Send test</button>
  <?php if ($last): ?><span class="small muted">Last test: <?= e($last) ?></span><?php endif; ?>
  <?php if (!empty($lastError)): ?><p class="small bad-text">Last Esendex error: <?= e($lastError) ?></p><?php endif; ?>
</form>
