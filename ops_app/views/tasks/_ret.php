<?php /* Retention task at a glance (23 Nov 2026): $ri = ret_info($t), $t = the task */ $pc = ['High' => 'bad', 'Medium' => 'warn', 'Low' => 'neutral'][$ri['priority']]; ?>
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
