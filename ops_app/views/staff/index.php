<?php $fin = Auth::canSeeStaffPay(); ?>
<div class="card-head">
  <h1>Staffing</h1>
  <?php if (Auth::isAdmin()): ?><a class="btn primary" href="/staff/new">+ Add staff</a><?php endif; ?>
</div>
<?php require __DIR__ . '/_tabs.php'; ?>

<nav class="audiences">
  <a href="/staff" class="<?= $show === 'active' ? 'active' : '' ?> st-active">Current staff <span><?= (int) $counts['active'] ?></span></a>
  <a href="/staff?show=left" class="<?= $show === 'left' ? 'active' : '' ?> st-left">Left <span><?= (int) $counts['left_'] ?></span></a>
  <a href="/staff?show=all" class="<?= $show === 'all' ? 'active' : '' ?>">Everyone</a>
</nav>

<div class="table-wrap">
<table class="list">
  <thead><tr>
    <th>Name</th><th>Pay</th>
    <?php if ($fin): ?><th class="num">Lead rate</th><th class="num">Assistant rate</th><th class="num">Camp day</th><?php endif; ?>
    <th>Available</th>
    <th class="num" title="Sessions on the rota this week (w/c <?= e(fdate($from, 'j M')) ?>)">This week</th>
    <?php if ($fin): ?><th class="num">This week's pay</th><?php endif; ?>
  </tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr class="<?= $r['active'] ? '' : 'muted' ?>">
      <td><a href="/staff/<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a>
        <?php if (!$r['active']): ?> <span class="badge neutral">left</span><?php endif; ?>
        <?php if ($fin && $r['pay_type'] === 'freelance' && ($r['lead_rate'] === null || $r['assistant_rate'] === null)): ?> <span class="badge bad">rate needed</span><?php endif; ?>
      </td>
      <td><span class="pill pay-<?= e($r['pay_type']) ?>"><?= e(PAY_TYPES[$r['pay_type']]) ?></span></td>
      <?php if ($fin): ?>
        <td class="num"><?= $r['pay_type'] === 'freelance' ? ($r['lead_rate'] === null ? '—' : money($r['lead_rate'])) : '' ?></td>
        <td class="num"><?= $r['pay_type'] === 'freelance' ? ($r['assistant_rate'] === null ? '—' : money($r['assistant_rate'])) : '' ?></td>
        <td class="num"><?= ($r['camp_rate'] ?? null) === null ? '—' : money($r['camp_rate']) ?></td>
      <?php endif; ?>
      <td class="small"><?= e($r['available_days'] ? str_replace(',', ' ', $r['available_days']) : '') ?></td>
      <td class="num"><?= (int) $r['week_sessions'] ?: '' ?></td>
      <?php if ($fin): ?><td class="num"><?= $r['pay_type'] === 'freelance' && $r['week_sessions'] ? money($r['week_cost']) : '' ?></td><?php endif; ?>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="7" class="muted">Nobody here.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?php if (!$fin): ?><p class="muted small">Pay rates and wages are only shown to people with full finance access.</p><?php endif; ?>
