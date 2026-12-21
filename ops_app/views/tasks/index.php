<h1>Tasks</h1>

<section class="card">
  <div class="card-head"><h2>Open tasks by type</h2><span class="muted"><?= (int) $openTotal ?> open</span></div>
  <div class="task-types">
    <a class="task-type<?= $board === '' ? ' active' : '' ?>" href="/tasks"><b><?= (int) $openTotal ?></b><span>All types</span></a>
    <?php foreach ($breakdown as $b): ?>
      <a class="task-type <?= task_type_class($b['board']) ?><?= $board === $b['board'] ? ' active' : '' ?><?= $b['n'] ? '' : ' empty' ?>" href="/tasks?board=<?= e(rawurlencode($b['board'])) ?>">
        <b><?= (int) $b['n'] ?></b><span><?= e($b['board']) ?></span>
        <?php if ($b['overdue']): ?><em class="bad-text"><?= (int) $b['overdue'] ?> overdue</em><?php elseif ($b['today']): ?><em><?= (int) $b['today'] ?> due today</em><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<form method="get" class="filters">
  <select name="board" aria-label="Task type"><option value="">All types</option>
    <?php foreach ($types as $tp): ?><option <?= $board === $tp ? 'selected' : '' ?>><?= e($tp) ?></option><?php endforeach; ?>
  </select>
  <select name="who" aria-label="Assigned to"><option value="">Anyone</option><option value="me" <?= $who === 'me' ? 'selected' : '' ?>>Me</option>
    <?php foreach ($users as $usr): ?><option <?= $who === $usr['name'] ? 'selected' : '' ?>><?= e($usr['name']) ?></option><?php endforeach; ?>
  </select>
  <select name="show" aria-label="Show">
    <?php foreach (['open' => 'Open', 'overdue' => 'Overdue', 'done' => 'Done'] as $k => $v): ?><option value="<?= $k ?>" <?= $show === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
  </select>
  <button>Filter</button>
</form>

<details class="card add">
  <summary>Add a task</summary>
  <form method="post" action="/tasks" class="stack">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '/tasks') ?>">
    <label>Task <textarea name="title" rows="2" required></textarea></label>
    <div class="row">
      <label>Type <select name="board" required>
        <?php foreach ($types as $tp): ?><option <?= ($board ?: '') === $tp ? 'selected' : '' ?>><?= e($tp) ?></option><?php endforeach; ?>
      </select></label>
      <label>Customer (CS number) <input name="customer" placeholder="e.g. CS22545" size="12"></label>
      <label>Assign to <select name="assigned_to"><option value="">Nobody</option><?php foreach ($users as $usr): ?><option value="<?= (int) $usr['id'] ?>"><?= e($usr['name']) ?></option><?php endforeach; ?></select></label>
      <label>Due <input type="date" name="due_on"></label>
    </div>
    <button class="primary">Add task</button>
  </form>
</details>

<?php $back = $_SERVER['REQUEST_URI'] ?? '/tasks'; ?>
<section class="card">
  <div class="card-head"><h2><?= $board !== '' ? e($board) : ($show === 'done' ? 'Done tasks' : 'All open tasks') ?></h2><span class="muted"><?= number_format($total) ?> task<?= $total === 1 ? '' : 's' ?></span></div>
  <div class="table-wrap">
  <table class="list task-table">
    <thead><tr><th></th><th>Type</th><th>Customer</th><th>Task</th><th>Assigned to</th><th>Due</th></tr></thead>
    <?php foreach ($rows as $t): $overdue = $t['due_on'] && $t['due_on'] < date('Y-m-d') && !$t['done_at']; ?>
      <tr class="task-row <?= task_type_class($t['board']) ?><?= $t['done_at'] ? ' row-left' : ($overdue ? ' is-overdue' : '') ?>">
        <td>
          <?php if (!$t['done_at']): ?>
            <form method="post" action="/tasks/<?= (int) $t['id'] ?>/done" class="tick"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>"><button title="Mark done" aria-label="Mark done">✓</button></form>
          <?php else: ?>
            <form method="post" action="/tasks/<?= (int) $t['id'] ?>/reopen" class="tick"><?= csrf_field() ?><button title="Reopen" aria-label="Reopen">↺</button></form>
          <?php endif; ?>
        </td>
        <td><a class="badge <?= task_type_class($t['board']) ?>" href="/tasks?board=<?= e(rawurlencode($t['board'])) ?>"><?= e($t['board']) ?></a></td>
        <td>
          <?php if ($t['cust_family_id']): ?>
            <a href="/families/<?= (int) $t['cust_family_id'] ?>"><?= e((string) $t['cust_family']) ?></a>
            <?= $t['cust_cs'] ? '<span class="small muted">CS' . (int) $t['cust_cs'] . '</span>' : '' ?>
            <?php if ($t['cust_child_id']): ?><div class="small"><a href="/children/<?= (int) $t['cust_child_id'] ?>"><?= e((string) $t['cust_child']) ?></a></div><?php endif; ?>
          <?php elseif ($t['cust_child_id']): ?>
            <a href="/children/<?= (int) $t['cust_child_id'] ?>"><?= e((string) $t['cust_child']) ?></a>
          <?php elseif ($t['cust_programme_id']): ?>
            <a href="/classes/<?= (int) $t['cust_programme_id'] ?>"><?= e((string) $t['cust_programme']) ?></a>
          <?php else: ?><span class="muted">—</span><?php endif; ?>
        </td>
        <td><?php $ri = function_exists('ret_info') ? ret_info($t) : null; if ($ri) { require APP_ROOT . '/views/tasks/_ret.php'; } else { echo nl2br(e($t['title'])); } ?></td>
        <td><?= e((string) ($t['assignee'] ?? '')) ?></td>
        <td class="nowrap<?= $overdue ? ' bad-text' : '' ?>"><?= $t['due_on'] ? fdate($t['due_on']) : '' ?><?= $overdue ? '<div class="small">Overdue</div>' : '' ?><?= $t['done_at'] ? '<div class="small muted">Done ' . fdate($t['done_at']) . '</div>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">No tasks here.</td></tr><?php endif; ?>
  </table>
  </div>
  <?= pager_links($total, $per, $page, '/tasks', compact('board', 'who', 'show')) ?>
</section>

<?php if (Auth::isAdmin()): ?>
<details class="card">
  <summary>Edit task types</summary>
  <form method="post" action="/tasks/types" class="stack"><?= csrf_field() ?>
    <label>One type per line <textarea name="types" rows="12"><?= e(implode("\n", $savedTypes)) ?></textarea></label>
    <p class="small muted">Types that still have open tasks always show in the breakdown, even if you take them off this list.</p>
    <button class="primary">Save task types</button>
  </form>
</details>
<?php endif; ?>
