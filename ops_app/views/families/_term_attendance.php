<?php /* Attendance this term, top of the family page (26 Nov 2026). Needs $family. */
$ta = function_exists('fam_term_attendance') ? fam_term_attendance((int) $family['id']) : null;
if ($ta && $ta['rows']): ?>
<div class="att-strip"><span class="att-label">Attendance <?= e($ta['label']) ?></span>
  <?php foreach ($ta['rows'] as $r): ?>
    <a class="att-item att-<?= e($r['level']) ?>" href="/classes/<?= (int) $r['class_id'] ?>" title="<?= e($r['child'] . ' · ' . $r['class']) ?>">
      <b><?= e($r['first']) ?></b> <span class="att-class"><?= e(strtok($r['class'], ' ')) ?></span>
      <?php if ($r['regs']): ?><span class="att-num"><?= (int) $r['went'] ?>/<?= (int) $r['regs'] ?> (<?= (int) $r['pct'] ?>%)</span><?php else: ?><span class="att-num muted">no registers yet</span><?php endif; ?>
      <?php if ($r['streak'] >= 2): ?><span class="badge bad">missed last <?= (int) $r['streak'] ?></span><?php endif; ?>
      <?php if ($r['left']): ?><span class="badge">left</span><?php elseif ($r['nr']): ?><span class="badge warn">not renewing</span><?php endif; ?>
      <?php if ($r['trial']): ?><span class="badge blue">trial</span><?php endif; ?>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>