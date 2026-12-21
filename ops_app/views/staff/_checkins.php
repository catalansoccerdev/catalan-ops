<?php
/* Today's check-ins on the office rota (3 Nov 2026), shown on the current week. */
$ciRows = function_exists('rota_today_checkins') ? rota_today_checkins() : [];
if ($ciRows):
    $ciNeed = array_values(array_filter($ciRows, fn($r) => empty($r['checkin_exempt'])));
    $ciIn = count(array_filter($ciNeed, fn($r) => !empty($r['checked_in_at'])));
    $ciNow = date('H:i:s');
    $ciPush = function_exists('coach_push_counts') ? coach_push_counts() : [];
    // Compact summary (7 Nov 2026): people not checked in after their start time are named; the full list opens on click
    $ciLate = [];
    $ciWait = [];
    foreach ($ciNeed as $r) {
        if (!empty($r['checked_in_at'])) {
            continue;
        }
        if (substr((string) $r['start_time'], 0, 8) <= $ciNow) {
            $ciLate[(int) $r['staff_id']] = $r['staff_name'];
        } else {
            $ciWait[(int) $r['staff_id']] = $r['staff_name'];
        }
    }
?>
<section class="card" id="checkins">
  <div class="card-head"><h2>Today's check-ins</h2><span class="badge <?= $ciIn === count($ciNeed) ? 'checkin' : 'warn' ?>"><?= $ciIn ?> of <?= count($ciNeed) ?> checked in</span></div>
  <p class="ci-sum">
    <?php if ($ciLate): ?><span class="badge bad">Not checked in: <?= e(implode(', ', $ciLate)) ?></span><?php endif; ?>
    <?php if ($ciWait): ?><span class="muted small">Still to check in (not started yet): <?= e(implode(', ', $ciWait)) ?></span><?php endif; ?>
    <?php if (!$ciLate && !$ciWait): ?><span class="small">&#10003; Everyone working today has checked in.</span><?php endif; ?>
  </p>
  <details class="ci-more"<?= isset($_GET['checkins']) ? ' open' : '' ?>><summary class="btn small">See the full list (<?= count($ciRows) ?> shift<?= count($ciRows) === 1 ? '' : 's' ?>)</summary>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Time</th><th>Coach</th><th>Role</th><th>Class</th><th>Checked in</th><th>Reminders</th></tr></thead>
    <tbody>
    <?php foreach ($ciRows as $r): $late = empty($r['checkin_exempt']) && empty($r['checked_in_at']) && substr((string) $r['start_time'], 0, 8) <= $ciNow; ?>
      <tr><td class="nowrap"><?= e(time_label($r['start_time'])) ?><?= $r['pitch'] !== '' ? ' · P' . e($r['pitch']) : '' ?></td>
        <td><a href="/staff/<?= (int) $r['staff_id'] ?>"><?= e($r['staff_name']) ?></a></td>
        <td><?= e($r['role_label'] ?? ($r['role'] === 'lead' ? 'Lead' : 'Assistant')) ?></td>
        <td class="small"><?= e($r['class_name'] ?? '') ?></td>
        <td><?= !empty($r['checked_in_at']) ? '<span class="badge checkin">&#10003; ' . e(date('H:i', strtotime($r['checked_in_at']))) . '</span>' : (!empty($r['checkin_exempt']) ? '<span class="muted small">Not needed</span>' : ($late ? '<span class="badge bad">Not checked in</span>' : '<span class="muted small">Not yet</span>')) ?></td>
        <td class="small"><?= !empty($r['checkin_exempt']) ? '' : (!empty($ciPush[(int) $r['staff_id']]) ? '&#128276; On' : '<span class="muted">Off</span>') ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  </details>
  <p class="small muted ci-help">Coaches check in on My shifts in the coach area (their own PIN). &#128276; On = they get a phone reminder at 9:30am (7:30pm the night before for early starts) and 2 hours before if they haven't checked in. Coaches turn it on from My shifts on their phone.</p>
</section>
<?php endif; ?>
