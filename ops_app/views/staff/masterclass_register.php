<?php
/* Printable register for the day. Needs $rows (booked players and held places, by group). */
$date = mc_setting('event_date');
$nHeld = count(array_filter($rows, fn($r) => mc_held($r)));
$groups = [];
foreach ($rows as $r) {
    $groups[$r['grp'] ? 'Group ' . (int) $r['grp'] : 'No group yet'][] = $r;
}
?>
<main class="mc-doc mc-reg">
  <div class="mc-doc-top">
    <img src="/assets/masterclass-badge.png" alt="Catalan Soccer" width="56" height="64">
    <div><h1><?= e(mc_setting('title')) ?> register</h1><p><?= $date ? e(fdate($date, 'l j F Y')) . ' · ' : '' ?><?= e(mc_setting('times')) ?> · <?= count($rows) - $nHeld ?> booked<?= $nHeld ? ' · ' . $nHeld . ' held (still to pay)' : '' ?></p></div>
  </div>
  <?php foreach ($groups as $g => $list): ?>
    <h2><?= e($g) ?> (<?= count($list) ?>)</h2>
    <table class="mc-doc-lines">
      <thead><tr><th>✓</th><th>Player</th><th>Age</th><th>Parent and phone</th><th>Medical / notes</th><th>Picked up</th></tr></thead>
      <tbody>
      <?php foreach ($list as $r): ?>
        <tr><td class="mc-box"></td>
          <td><b><?= e($r['child_name']) ?></b><br><span><?= e($r['class_name'] ?? '') ?></span>
            <?php if (mc_held($r)): $p = mc_promise_text($r); ?><br><b>Held: <?= money(max(0, (float) $r['price'] - (float) $r['paid_amount'])) ?> to pay<?= $p !== '' ? ' (' . e($p) . ')' : '' ?></b><?php endif; ?></td>
          <td><?= ($a = mc_age_on($r['date_of_birth'] ?? null, $date)) !== null ? (int) $a : '' ?></td>
          <td><?= e($r['parent_name'] ?? '') ?><br><?= e($r['phone'] ?? '') ?></td>
          <td><?= e(trim(($r['medical_info'] ?? '') . ($r['notes'] ? ' · ' . $r['notes'] : ''), ' ·')) ?></td>
          <td class="mc-box"></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endforeach; ?>
  <?php if (!$rows): ?><p>No one is booked or held yet.</p><?php endif; ?>
</main>
