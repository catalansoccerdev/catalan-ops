<?php /** @var array $t  @var string $back */ $overdue = $t['due_on'] && $t['due_on'] < date('Y-m-d') && !$t['done_at']; ?>
<div class="task<?= $t['done_at'] ? ' done' : '' ?>">
  <?php if (!$t['done_at']): ?>
    <form method="post" action="/tasks/<?= (int) $t['id'] ?>/done" class="tick">
      <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>">
      <button title="Mark done" aria-label="Mark done">✓</button>
    </form>
  <?php else: ?>
    <form method="post" action="/tasks/<?= (int) $t['id'] ?>/reopen" class="tick">
      <?= csrf_field() ?><button title="Reopen" aria-label="Reopen">↺</button>
    </form>
  <?php endif; ?>
  <div class="body">
    <?php $ri = function_exists('ret_info') ? ret_info($t) : null; ?>
    <?php if ($ri): $pc = ['High' => 'bad', 'Medium' => 'warn', 'Low' => 'neutral'][$ri['priority']]; ?>
    <div class="ret-head"><span class="badge <?= $pc ?>"><?= e($ri['priority']) ?> priority</span> <b><?= e($ri['child']) ?></b>
      <span class="small muted"><?= $ri['class_id'] ? '<a href="/classes/' . (int) $ri['class_id'] . '">' . e($ri['class']) . '</a>' : e($ri['class']) ?></span></div>
    <div class="ret-chips">
      <?php if ($ri['in_class'] === false): ?><span class="badge neutral">No longer in this class</span><?php endif; ?>
      <span class="badge <?= $ri['streak'] >= 3 ? 'bad' : ($ri['streak'] >= 2 ? 'warn' : 'neutral') ?>"><?= $ri['streak'] ? 'Missed ' . (int) $ri['streak'] . ' in a row' : 'Back at the last session' ?></span>
      <?php if ($ri['att'] !== null): ?><span class="badge <?= $ri['att'] < 50 ? 'bad' : ($ri['att'] < 75 ? 'warn' : 'good') ?>"><?= (int) $ri['att'] ?>% attendance this term (<?= (int) ($ri['regs'] - $ri['missed']) ?>/<?= (int) $ri['regs'] ?>)</span><?php endif; ?>
      <span class="badge <?= $ri['nr'] ? 'bad' : 'neutral' ?>"><?= $ri['nr'] ? 'Marked not renewing' : 'Renewing' ?></span>
      <span class="badge <?= $ri['dd_ok'] ? 'good' : 'bad' ?>"><?= e($ri['dd']) ?></span>
      <?php if ($ri['phone']): ?><a class="small" href="tel:<?= e($ri['phone']) ?>"><?= e($ri['phone']) ?></a><?php endif; ?>
    </div>
    <details class="small muted"><summary>Task text</summary><?= nl2br(e($t['title'])) ?></details>
    <?php else: ?>
    <div><?= nl2br(e($t['title'])) ?></div>
    <?php endif; ?>
    <div class="meta">
      <span class="badge <?= function_exists('task_type_class') ? task_type_class((string) $t['board']) : 'neutral' ?>"><?= e($t['board']) ?></span>
      <?php if (!empty($t['assignee'] ?? $t['assignee_name'] ?? null)): ?><span><?= e($t['assignee'] ?? $t['assignee_name']) ?></span><?php endif; ?>
      <?php if ($t['due_on']): ?><span class="<?= $overdue ? 'bad-text' : '' ?>">Due <?= fdate($t['due_on']) ?></span><?php endif; ?>
      <?php $cust = function_exists('task_customer') ? task_customer($t) : null; $here = isset($family['id']) && $cust && (int) $cust['family_id'] === (int) $family['id']; ?>
      <?php if ($cust && !$here): ?><a class="task-cust" href="<?= e($cust['url']) ?>"><?= e($cust['label']) ?></a><?= $cust['cs'] ? ' <span class="small muted">CS' . (int) $cust['cs'] . '</span>' : '' ?>
      <?php elseif (!$cust && ($link = related_link($t['related_type'], $t['related_id'] ? (int) $t['related_id'] : null))): ?><a href="<?= e($link) ?>">Open record</a><?php endif; ?>
    </div>
  <?php if (!$t['done_at'] && function_exists('task_users')): ?>
    <details class="task-edit"><summary class="small">Edit</summary>
      <form method="post" action="/tasks/<?= (int) $t['id'] ?>" class="stack"><?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= e($back) ?>">
        <label>Task <textarea name="title" rows="2" required><?= e($t['title']) ?></textarea></label>
        <label>Type <select name="board"><?php foreach (task_types() as $tp): ?><option <?= $tp === $t['board'] ? 'selected' : '' ?>><?= e($tp) ?></option><?php endforeach; ?></select></label>
        <label>Assign to <select name="assigned_to"><option value=""><?= !$t['assigned_to'] && !empty($t['assignee_name']) ? e($t['assignee_name']) . ' (from 6B)' : 'Nobody' ?></option><?php foreach (task_users() as $usr): ?><option value="<?= (int) $usr['id'] ?>" <?= (int) $usr['id'] === (int) $t['assigned_to'] ? 'selected' : '' ?>><?= e($usr['name']) ?></option><?php endforeach; ?></select></label>
        <label>Due <input type="date" name="due_on" value="<?= e((string) $t['due_on']) ?>"></label>
        <button class="primary small">Save</button>
      </form>
    </details>
    <?php endif; ?>
  </div>
</div>
