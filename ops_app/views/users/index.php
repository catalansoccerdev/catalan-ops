<?php require APP_ROOT . '/views/admin/_tabs.php'; ?>
<h1>Staff logins</h1>
<table class="list">
  <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Full finance</th><th>Last sign-in</th><th></th></tr></thead>
  <?php foreach ($users as $usr): ?>
    <tr class="<?= $usr['active'] ? '' : 'faded' ?>"><td><?= e($usr['name']) ?></td><td><?= e($usr['email']) ?></td><td><?= e(ucfirst($usr['role'])) ?></td>
    <td><form method="post" action="/admin/users/<?= (int) $usr['id'] ?>/finance"><?= csrf_field() ?>
      <?php if ($usr['finance_access']): ?><span class="badge good">Yes</span><?php if (Auth::canSeeFinance() && (int) $usr['id'] !== Auth::id()): ?> <input type="hidden" name="on" value="0"><button class="small">Remove</button><?php endif; ?>
      <?php else: ?><span class="muted">No</span><?php if (Auth::canSeeFinance()): ?> <input type="hidden" name="on" value="1"><button class="small">Allow</button><?php endif; ?><?php endif; ?></form></td>
    <td><?= fdate($usr['last_login_at'], 'j M Y H:i') ?: 'Never' ?></td>
    <td><?php if ((int) $usr['id'] !== Auth::id()): ?><form method="post" action="/admin/users/<?= (int) $usr['id'] ?>/toggle"><?= csrf_field() ?><button class="small"><?= $usr['active'] ? 'Switch off' : 'Switch on' ?></button></form>
<details class="inline"><summary class="small">Reset password</summary><form method="post" action="/admin/users/<?= (int) $usr['id'] ?>/password" class="row"><?= csrf_field() ?><input type="password" name="password" minlength="12" required autocomplete="new-password" placeholder="New temporary password (12+)" aria-label="New temporary password"><button class="small">Set</button></form></details><?php endif; ?></td></tr>
  <?php endforeach; ?>
</table>
<p class="muted">Full finance lets someone see Direct Debit totals awaiting collection and paid invoices. Everyone else sees only unpaid and part-paid amounts. Only people with full finance can give it to others.</p>
<form method="post" action="/admin/users" class="card narrow stack">
  <?= csrf_field() ?>
  <h2>Add a login</h2>
  <?php foreach ($errors as $err): ?><div class="flash bad"><?= e($err) ?></div><?php endforeach; ?>
  <label>Name <input name="name" required></label>
  <label>Email <input type="email" name="email" required></label>
  <label>Role <select name="role"><option value="staff">Staff</option><option value="coach">Coach</option><option value="admin">Admin</option></select></label>
  <label>Temporary password (12+ characters) <input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
  <p class="muted">Tell them the temporary password in person; they change it under My account.</p>
  <button class="primary">Create login</button>
</form>
