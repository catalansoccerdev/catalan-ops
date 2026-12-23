<div class="cc cc-page cc-skin"><?php /* Catalan Camps look (5 Nov 2026): assets/camp.css */ ?>
<p class="crumbs"><a href="/camps">Camps</a> · <a href="/camps/<?= (int) $camp['id'] ?>"><?= e($camp['title']) ?></a></p>
<div class="card-head"><h1>Staffing · <?= e($camp['title']) ?></h1><a class="btn" href="/camps/<?= (int) $camp['id'] ?>">Bookings</a></div>
<?php
$grand = 0.0; $tbc = 0; $shifts = 0;
foreach ($byDay as $list) { foreach ($list as $s) { $shifts++; if ($s['pay'] === null) { $tbc++; } else { $grand += $s['pay']; } } }
$fmtT = fn($t) => $t ? substr((string) $t, 0, 5) : '';
?>
<div class="card dash-figures">
  <div><b><?= count($days) ?></b><span>camp days</span></div>
  <div><b><?= $shifts ?></b><span>staff days</span></div>
  <?php if (Auth::canSeeStaffPay()): ?><div><b><?= money($grand) ?></b><span>staff cost<?= $tbc ? ' + ' . $tbc . ' rate TBC' : '' ?></span></div><?php endif; ?>
</div>

<?php if (Auth::canSeeStaffPay()): ?>
<details class="card add">
  <summary>Camp pay settings: 3–5pm adds <?= money($lateExtra) ?> · default day rates <?= e(implode(' · ', array_map(fn($k, $l) => $l . ' ' . ($rates[$k] === null ? 'not set' : money((float) $rates[$k])), array_keys(CAMP_ROLES), CAMP_ROLES))) ?></summary>
  <p class="small muted">Each coach's own <b>Camp day</b> rate (on their staff page) is used first. These defaults are only for anyone without one.</p>
  <form method="post" action="/camps/<?= (int) $camp['id'] ?>/staff" class="row"><?= csrf_field() ?><input type="hidden" name="act" value="rates">
    <?php foreach (CAMP_ROLES as $k => $l): ?><label><?= e($l) ?> (£ a day)<input name="rate_<?= $k ?>" inputmode="decimal" value="<?= $rates[$k] === null ? '' : e(number_format($rates[$k], 2, '.', '')) ?>"></label><?php endforeach; ?>
    <label>3–5pm adds (£)<input name="late_extra" inputmode="decimal" value="<?= e(number_format($lateExtra, 2, '.', '')) ?>"></label>
    <button class="primary">Save</button>
    <span class="muted small">Salaried staff cost nothing unless they have a Camp day rate. A paid camp day goes into the coach's pay (wage bill, coach invoice and My shifts) as a "Camp day".</span>
  </form>
</details>
<?php endif; ?>

<?php foreach ($days as $d): $day = $d['day']; $list = $byDay[$day] ?? []; $cost = 0.0; foreach ($list as $s) { $cost += (float) ($s['pay'] ?? 0); } ?>
<section class="card" id="day-<?= e($day) ?>">
  <div class="card-head"><h2><?= e(fdate($day, 'l j F')) ?></h2>
    <span class="muted small"><?= (int) ($booked[$day] ?? 0) ?> children booked · <?= count($list) ?> staff<?= count($list) && ($booked[$day] ?? 0) ? ' · 1 to ' . (int) ceil(($booked[$day] ?? 0) / count($list)) : '' ?><?= Auth::canSeeStaffPay() ? ' · ' . money($cost) : '' ?></span></div>
  <div class="table-wrap"><table class="list">
    <?php $seePay = Auth::canSeeStaffPay(); ?><thead><tr><th>Role</th><th>Name</th><th>Hours</th><?php if ($seePay): ?><th class="num">Pay</th><?php endif; ?><th></th></tr></thead>
    <?php foreach ($list as $s): ?>
      <tr>
        <td><span class="badge <?= $s['role'] === 'lead' ? 'camp-lead' : '' ?>"><?= e(CAMP_ROLES[$s['role']] ?? $s['role']) ?></span></td>
        <td><?= $s['staff'] ? '<a href="/staff/' . (int) $s['staff_id'] . '">' . e($s['staff']['name']) . '</a>' : '<span class="muted">Removed staff</span>' ?></td>
        <td class="nowrap"><?= e(camp_hours_label($s['start_time'], $s['end_time'])) ?><?= !empty($s['late']) ? ' <span class="badge good">3–5pm</span>' : '' ?></td>
        <?php if ($seePay): ?><td class="num nowrap"><?= $s['staff'] && ($s['staff']['pay_type'] ?? '') !== 'freelance' ? '<span class="muted">Salaried</span>' : ($s['pay'] === null ? '<span class="badge warn">Rate TBC</span>' : money($s['pay']) . ' <span class="small muted">' . e(['day' => 'set for this day', 'staff' => 'camp rate', 'role' => 'default'][$s['pay_src']] ?? '') . (!empty($s['late']) ? ' + 3–5pm' : '') . '</span>') ?></td><?php endif; ?>
        <td class="nowrap">
          <details class="inline-edit"><summary class="small">Change</summary>
            <form method="post" action="/camps/<?= (int) $camp['id'] ?>/staff" class="inline-form"><?= csrf_field() ?><input type="hidden" name="act" value="add"><input type="hidden" name="day" value="<?= e($day) ?>"><input type="hidden" name="staff_id" value="<?= (int) $s['staff_id'] ?>"><input type="hidden" name="was_late" value="<?= (int) !empty($s['late']) ?>">
              <select name="role" aria-label="Role"><?php foreach (CAMP_ROLES as $k => $l): ?><option value="<?= $k ?>" <?= $s['role'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
              <input type="time" name="start_time" value="<?= e($fmtT($s['start_time'])) ?>" aria-label="Start"> to <input type="time" name="end_time" value="<?= e($fmtT($s['end_time'])) ?>" aria-label="Finish">
              <?php if ($seePay): ?><input name="rate" inputmode="decimal" size="6" placeholder="£ for this day" value="<?= $s['rate'] !== null ? e(number_format((float) $s['rate'], 2, '.', '')) : '' ?>" aria-label="Pay for this day (blank = role rate)"><?php endif; ?>
              <label class="inline"><input type="checkbox" name="late" value="1" <?= !empty($s['late']) ? 'checked' : '' ?>> 3–5pm</label>
              <button class="small">Save</button></form></details>
          <form method="post" action="/camps/<?= (int) $camp['id'] ?>/staff" class="inline-form"><?= csrf_field() ?><input type="hidden" name="act" value="remove"><input type="hidden" name="shift_id" value="<?= (int) $s['id'] ?>"><button class="small" title="Take off this day">Remove</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$list): ?><tr><td colspan="<?= $seePay ? 5 : 4 ?>" class="muted">Nobody on this day yet.</td></tr><?php endif; ?>
  </table></div>
  <form method="post" action="/camps/<?= (int) $camp['id'] ?>/staff" class="row gap-top"><?= csrf_field() ?><input type="hidden" name="act" value="add"><input type="hidden" name="day" value="<?= e($day) ?>">
    <label>Add<select name="staff_id" required><option value="">Choose…</option><?php $on = array_flip(array_map(fn($s) => (int) $s['staff_id'], $list)); foreach ($active as $st): if (isset($on[(int) $st['id']])) continue; ?><option value="<?= (int) $st['id'] ?>"><?= e($st['name']) ?></option><?php endforeach; ?></select></label>
    <label>Role<select name="role"><?php foreach (CAMP_ROLES as $k => $l): ?><option value="<?= $k ?>" <?= $k === 'coach' ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
    <label>Start<input type="time" name="start_time" value="08:30"></label>
    <label>Finish<input type="time" name="end_time" value="15:30"></label>
    <label class="inline"><input type="checkbox" name="late" value="1"> 3–5pm<?= Auth::canSeeStaffPay() ? ' (+' . money($lateExtra) . ')' : '' ?></label>
    <?php if (Auth::canSeeStaffPay()): ?><label>Pay for this day (optional)<input name="rate" inputmode="decimal" size="6" placeholder="Camp rate"></label><?php endif; ?>
    <button class="primary">Add</button>
  </form>
  <?php if ($list && count($days) > 1): ?>
  <form method="post" action="/camps/<?= (int) $camp['id'] ?>/staff" class="row small"><?= csrf_field() ?><input type="hidden" name="act" value="copy"><input type="hidden" name="from_day" value="<?= e($day) ?>">
    <span class="muted">Copy this day's staff to:</span>
    <?php foreach ($days as $d2): if ($d2['day'] === $day) continue; ?><label class="inline"><input type="checkbox" name="to[]" value="<?= e($d2['day']) ?>"> <?= e(fdate($d2['day'], 'D j M')) ?></label><?php endforeach; ?>
    <button class="small">Copy</button>
  </form>
  <?php endif; ?>
</section>
<?php endforeach; ?>
<?php if (!$days): ?><p class="muted">This camp has no open days.</p><?php endif; ?>

</div>
