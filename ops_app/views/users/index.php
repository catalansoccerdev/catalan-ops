<?php require APP_ROOT . '/views/admin/_tabs.php'; ?>
<?php $full = Auth::isFull(); $me = Auth::id(); ?>
<h1>Staff logins</h1>
<?php if (!$full): ?><p class="hint">Only Ben, Matt or Shelley can add logins, switch them on or off, reset passwords or change access.</p><?php endif; ?>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Name</th><th>Email</th><th>Role</th>
    <?php foreach (USER_ACCESS as $k => [$label, $help]): ?><th title="<?= e($help) ?>"><?= e($label) ?></th><?php endforeach; ?>
    <th>Last sign-in</th><th></th></tr></thead>
  <?php foreach ($users as $usr): $uid = (int) $usr['id']; ?>
    <tr class="<?= $usr['active'] ? '' : 'faded' ?>"><td><?= e($usr['name']) ?></td><td><?= e($usr['email']) ?></td><td><?= e(ucfirst($usr['role'])) ?></td>
    <?php foreach (USER_ACCESS as $k => [$label, $help]): $on = (int) ($usr[$k] ?? 0) === 1; $own = $uid === $me && $k !== 'coach_invoice_access'; ?>
      <td><form method="post" action="/admin/users/<?= $uid ?>/access"><?= csrf_field() ?><input type="hidden" name="field" value="<?= e($k) ?>">
        <?= $on ? '<span class="badge ' . ($k === 'daily_only' ? 'warn' : 'good') . '">Yes</span>' : '<span class="muted">No</span>' ?>
        <?php if ($full && !$own): ?> <input type="hidden" name="on" value="<?= $on ? '0' : '1' ?>"><button class="small"><?= $on ? 'Remove' : 'Allow' ?></button><?php endif; ?></form></td>
    <?php endforeach; ?>
    <td><?= fdate($usr['last_login_at'], 'j M Y H:i') ?: 'Never' ?></td>
    <td><?php if ($full && $uid !== $me): ?><form method="post" action="/admin/users/<?= $uid ?>/toggle"><?= csrf_field() ?><button class="small"><?= $usr['active'] ? 'Switch off' : 'Switch on' ?></button></form>
<details class="inline"><summary class="small">Reset password</summary><form method="post" action="/admin/users/<?= $uid ?>/password" class="row"><?= csrf_field() ?><input type="password" name="password" minlength="12" required autocomplete="new-password" placeholder="New temporary password (12+)" aria-label="New temporary password"><button class="small">Set</button></form></details><?php endif; ?></td></tr>
  <?php endforeach; ?>
</table></div>
<ul class="small muted">
  <?php foreach (USER_ACCESS as $k => [$label, $help]): ?><li><b><?= e($label) ?>:</b> <?= e($help) ?>.</li><?php endforeach; ?>
  <li>The profit and loss page is only for Ben and Matt.</li>
</ul>
<?php if ($full): ?>
<form method="post" action="/admin/users" class="card narrow stack">
  <?= csrf_field() ?>
  <h2>Add a login</h2>
  <?php foreach ($errors as $err): ?><div class="flash bad"><?= e($err) ?></div><?php endforeach; ?>
  <label>Name <input name="name" required></label>
  <label>Email <input type="email" name="email" required></label>
  <label>Role <select name="role"><option value="staff">Staff</option><option value="coach">Coach</option><option value="admin">Admin</option></select></label>
  <label>Temporary password (12+ characters) <input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
  <p class="muted">Tell them the temporary password in person; they change it under My account. New logins start with no money access.</p>
  <button class="primary">Create login</button>
</form>
<?php endif; ?>
