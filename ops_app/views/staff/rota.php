<?php
$fin = Auth::canSeeStaffPay();
$admin = Auth::isAdmin();
$prev = date('Y-m-d', strtotime($week . ' -7 days'));
$next = date('Y-m-d', strtotime($week . ' +7 days'));
$thisWeek = week_monday(date('Y-m-d'));
$cost = array_sum(array_column($people, 'cost'));
$missing = array_sum(array_column($people, 'missing'));
$sessions = 0;
foreach ($people as $p) { $sessions += $p['lead'] + $p['assistant']; }
$band = !$people ? null : ($cost > $budget['max'] && $budget['max'] > 0 ? 'over' : ($cost < $budget['min'] ? 'under' : 'on'));
$acolMap = [];
foreach ($shifts as $sh) { if ($sh['role'] === 'assistant' && !isset($acolMap[(int) $sh['staff_id']])) { $acolMap[(int) $sh['staff_id']] = 'ac-' . (count($acolMap) % 16); } }
$acol = fn(int $sid) => $acolMap[$sid] ?? '';
$code = fn(?string $n) => $n ? (preg_match('/^\s*([A-Za-z]{1,3}\d+)\./', $n, $m) ? $m[1] : mb_substr($n, 0, 12)) : '';
// Minimum staffing (29 Oct 2026): every session needs a lead and an assistant unless ticked "OK as one coach"; cover offers from coaches
$weekEnd = date('Y-m-d', strtotime("$week +6 days"));
$okMap = function_exists('rota_one_ok_map') ? rota_one_ok_map($week) : ['date' => [], 'class' => []];
$offersBySlot = function_exists('rota_offers_waiting') ? rota_offers_waiting($week, $weekEnd) : [];
$offersCount = array_sum(array_map('count', $offersBySlot));
$planned = fn(array $rows) => count(array_filter($rows, fn($r) => $r['status'] === 'planned'));
$needAsst = 0;
foreach ($grid as $gd => $gtimes) { foreach ($gtimes as $gt => $gslots) { foreach ($gslots as $gp => $gsl) {
    if (function_exists('rota_short_of') && rota_short_of($planned($gsl['lead']), $planned($gsl['assistant']), $gd, (string) $gt, (string) $gp, $gsl['class_id'] ? (int) $gsl['class_id'] : null, $okMap) === 'assistant') { $needAsst++; }
} } }
// Double bookings: the same person on more than one class at the same day and time (absent ones don't count).
$dupKey = fn(string $d, string $t, int $sid) => $d . '|' . substr($t, 0, 5) . '|' . $sid;
$dupCount = [];
foreach ($shifts as $sh) { if ($sh['status'] === 'planned') { $k = $dupKey($sh['shift_date'], $sh['start_time'], (int) $sh['staff_id']); $dupCount[$k] = ($dupCount[$k] ?? 0) + 1; } }
$dupes = [];
foreach ($shifts as $sh) { if ($sh['status'] === 'planned' && ($dupCount[$dupKey($sh['shift_date'], $sh['start_time'], (int) $sh['staff_id'])] ?? 0) > 1) { $dupes[$dupKey($sh['shift_date'], $sh['start_time'], (int) $sh['staff_id'])][] = $sh; } }
// Sunday classes are sometimes merged, so a Sunday double is shown in amber and not counted as a clash.
$isSun = fn(string $d) => date('N', strtotime($d)) === '7';
$dupes = array_filter($dupes, fn($g) => !$isSun($g[0]['shift_date']));
$isDup = fn(string $d, string $t, int $sid) => !$isSun($d) && ($dupCount[$dupKey($d, $t, $sid)] ?? 0) > 1;
$isMerge = fn(string $d, string $t, int $sid) => $isSun($d) && ($dupCount[$dupKey($d, $t, $sid)] ?? 0) > 1;
?>
<div class="card-head">
  <h1>Staffing</h1>
  <span class="row"><a class="btn" href="/staffing/coach-activity">Coach activity</a><?php if ($admin): ?><a class="btn" href="/staff/new">+ Add staff</a><?php endif; ?></span>
</div>
<?php require __DIR__ . '/_tabs.php'; ?>

<div class="week-nav">
  <a class="btn" href="/rota?w=<?= e($prev) ?>">&larr; <?= e(fdate($prev, 'j M')) ?></a>
  <h2>Week commencing <?= e(fdate($week, 'l j F Y')) ?></h2>
  <a class="btn" href="/rota?w=<?= e($next) ?>"><?= e(fdate($next, 'j M')) ?> &rarr;</a>
  <?php if ($week !== $thisWeek): ?><a href="/rota">This week</a><?php endif; ?>
</div>

<?php if ($admin): $wkStatus = rota_week_status($week); ?>
<div class="row rota-status">
  <span class="pill"><?= $wkStatus === 'draft' ? 'Draft: coaches can&#39;t see this week yet' : ($shifts ? 'Published to coaches' : 'Not built yet') ?></span>
  <form method="post" action="/rota/build" data-confirm="Build this week from the classes? Only classes with nobody on them yet are filled in (leads from the coach named in the class, assistants from the last time it ran). Anything already set up is left exactly as it is."><?= csrf_field() ?><input type="hidden" name="w" value="<?= e($week) ?>"><button<?= $shifts ? '' : ' class="primary"' ?>><?= $shifts ? 'Fill in missing classes' : 'Build this week from the classes' ?></button></form>
  <?php if ($shifts): ?><form method="post" action="/rota/publish"><?= csrf_field() ?><input type="hidden" name="w" value="<?= e($week) ?>"><?php if ($wkStatus === 'draft'): $pubWarn = array_filter([$dupes ? count($dupes) . ' double booking' . (count($dupes) === 1 ? '' : 's') : '', $needAsst ? $needAsst . ' session' . ($needAsst === 1 ? '' : 's') . ' with no assistant' : '', $gaps ? count($gaps) . ' class' . (count($gaps) === 1 ? '' : 'es') . ' with no lead' : '']); ?><button class="primary"<?= $pubWarn ? ' data-confirm-click="Still on this week: ' . e(implode(', ', $pubWarn)) . '. Publish anyway' . chr(63) . '"' : '' ?>>Publish to coaches</button><?php else: ?><input type="hidden" name="draft" value="1"><button>Hide from coaches</button><?php endif; ?></form><?php endif; ?>
  <a class="small" href="/coach/rota?w=<?= e($week) ?>">See the coaches' view</a>
</div>
<div class="row rota-ahead">
  <form method="post" action="/rota/build-ahead" class="inline-form" data-confirm="Build the weeks from the classes? Only classes with nobody on them are filled in; anything already set up is left alone, and published weeks are skipped. New weeks stay as drafts until you publish."><?= csrf_field() ?><input type="hidden" name="w" value="<?= e($week) ?>">
    <label class="small">Build <select name="n"><?php foreach ([2, 3, 4, 5, 6, 8] as $nn): ?><option value="<?= $nn ?>"<?= $nn === 5 ? ' selected' : '' ?>><?= $nn ?> weeks</option><?php endforeach; ?></select> from this week</label> <button>Build ahead</button></form>
  <form method="post" action="/rota/publish-ahead" class="inline-form" data-confirm="Publish the built weeks to coaches?"><?= csrf_field() ?><input type="hidden" name="w" value="<?= e($week) ?>">
    <label class="small">Publish <select name="n"><?php foreach ([2, 3, 4, 5, 6, 8] as $nn): ?><option value="<?= $nn ?>"<?= $nn === 5 ? ' selected' : '' ?>><?= $nn ?> weeks</option><?php endforeach; ?></select></label> <button>Publish ahead</button></form>
  <?php if (function_exists('rota_weeks_ahead')): ?><span class="weeks-strip small"><?php foreach (rota_weeks_ahead($week, 6) as $ww => $wi): ?><a href="/rota?w=<?= e($ww) ?>" class="wk <?= !$wi['shifts'] ? 'none' : ($wi['status'] === 'draft' ? 'draft' : 'pub') ?><?= $ww === $week ? ' on' : '' ?>" title="<?= !$wi['shifts'] ? 'Not built' : ($wi['status'] === 'draft' ? 'Draft' : 'Published') ?>"><?= e(fdate($ww, 'j M')) ?></a><?php endforeach; ?> <span class="muted">grey not built · amber draft · green published</span></span><?php endif; ?>
</div>
<?php endif; ?>
<?php $closedDays = []; for ($ci = 0; $ci < 7; $ci++) { $cd = date('Y-m-d', strtotime("$week +$ci days")); if (function_exists('class_closed') && ($why = class_closed($cd))) { $closedDays[$cd] = $why; } } ?>
<?php if ($closedDays): ?><p class="small"><span class="badge warn">No classes</span> <?= e(implode(', ', array_map(fn($d, $w) => fdate($d, 'D j') . ' (' . $w . ')', array_keys($closedDays), $closedDays))) ?> · <a href="/rota/closed">Closed days</a></p><?php endif; ?>

<div class="stats">
  <div class="stat"><b><?= (int) $sessions ?></b><span>sessions staffed</span></div>
  <div class="stat"><b><?= count($people) ?></b><span>people working</span></div>
  <?php if ($dupes): ?><a class="stat bad" href="#double-booked"><b><?= count($dupes) ?></b><span>double-booked</span></a><?php endif; ?>
  <div class="stat <?= $needAsst ? 'warn' : 'quiet' ?>"><b><?= (int) $needAsst ?></b><span>sessions need an assistant</span></div>
  <?php if ($offersCount): ?><div class="stat warn"><b><?= (int) $offersCount ?></b><span>cover offer<?= $offersCount === 1 ? '' : 's' ?> from coaches</span></div><?php endif; ?>
  <a class="stat <?= $gaps ? 'bad' : 'quiet' ?>" href="#gaps"><b><?= count($gaps) ?></b><span>classes with no lead coach</span></a>
  <?php if ($fin): ?>
    <a class="stat" href="/wages?range=week&amp;w=<?= e($week) ?>"><b><?= money($cost) ?></b>
      <span>wage bill<?php if ($band): ?> · <span class="pill band-<?= $band ?>"><?= ['over' => 'Over budget', 'under' => 'Under budget', 'on' => 'On budget'][$band] ?></span><?php endif; ?><?php if (!empty($budget['calc'])): ?><br><span class="small muted" title="<?= e(function_exists('rota_budget_label') ? rota_budget_label($budget['calc']) : '') ?>">budget <?= money($budget['calc']['amount']) ?> · <?= (int) $budget['calc']['classes'] ?> classes</span><?php endif; ?>
      <?php if ($missing): ?><br><span class="badge bad"><?= (int) $missing ?> sessions have no rate</span><?php endif; ?></span></a>
  <?php endif; ?>
</div>

<?php if ($week === $thisWeek) { require __DIR__ . '/_checkins.php'; } ?>

<?php if ($dupes): ?>
<section class="card flash bad" id="double-booked">
  <b>Double-booked: <?= count($dupes) ?> clash<?= count($dupes) === 1 ? '' : 'es' ?> this week</b>
  <?php foreach ($dupes as $grp): $f = $grp[0]; ?>
    <div class="small"><a href="#d-<?= e($f['shift_date']) ?>"><?= e(fdate($f['shift_date'], 'D j M')) ?> <?= e(time_label($f['start_time'])) ?></a> — <b><?= e($f['staff_name']) ?></b> is on <?= count($grp) ?> classes at once: <?= e(implode(' and ', array_map(fn($x) => ($x['class_name'] ? $code($x['class_name']) . ' ' : '') . ($x['pitch'] !== '' && $x['pitch'] !== null ? 'pitch ' . $x['pitch'] . ' ' : '') . '(' . ($x['role'] === 'lead' ? 'lead' : 'assistant') . ')', $grp))) ?></div>
  <?php endforeach; ?>
  <div class="small">Take them off one of these, or drag someone else onto their name. The clashing names are outlined in red on the grid. Sundays aren't counted here (classes are sometimes merged) but show in amber.</div>
</section>
<?php endif; ?>
<?php if (!empty($offClashes)): ?>
<section class="card flash bad">
  <b>Booked off but on the rota this week:</b>
  <?php foreach ($offClashes as $c): ?>
    <div class="small"><a href="#d-<?= e($c['shift_date']) ?>"><?= e(fdate($c['shift_date'], 'D j M')) ?> <?= e(time_label($c['start_time'])) ?></a> — <?= e($c['staff_name']) ?> (<?= e(strtolower(LEAVE_KINDS[$c['off']['kind']])) ?><?= $c['off']['note'] ? ': ' . e($c['off']['note']) : '' ?>)</div>
  <?php endforeach; ?>
  <div class="small">Find cover, or open their name on the rota and mark them absent. <a href="/staff/leave">Holidays &amp; sickness</a></div>
</section>
<?php endif; ?>
<?php if (!empty($offWeek)): ?>
<p class="small muted">Off this week: <?php foreach ($offWeek as $o): ?><span class="badge <?= $o['kind'] === 'sickness' ? 'bad' : 'warn' ?>"><?= e($o['name']) ?> · <?= e(leave_label($o)) ?></span> <?php endforeach; ?></p>
<?php endif; ?>

<?php if (!$shifts): ?>
  <section class="card">
    <h2>Nothing on the rota for this week yet</h2>
    <?php if ($admin): ?>
      <div class="row">
        <?php if ($prevCount): ?>
          <form method="post" action="/rota/copy" data-confirm="Copy last week's rota (<?= (int) $prevCount ?> sessions) into this week?">
            <?= csrf_field() ?><input type="hidden" name="w" value="<?= e($week) ?>">
            <button class="primary">Copy last week's rota</button>
          </form>
        <?php endif; ?>
        <a class="btn" href="/staff/import">Import from the Operations Master sheet</a>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($admin): ?>
<template id="staff-options"><?php foreach ($staffList as $st): ?><option value="<?= (int) $st['id'] ?>"><?= e($st['name']) ?><?= $st['pay_type'] !== 'freelance' ? ' (' . e(PAY_TYPES[$st['pay_type']]) . ')' : '' ?></option><?php endforeach; ?></template>
<?php foreach (rota_free_by_slot($week, $shifts) as $fk => $fl): ?><template id="free-<?= e(str_replace([' ', ':', '|'], '-', $fk)) ?>"><?php foreach ($fl as $fid => $fn): ?><option value="<?= (int) $fid ?>"><?= e($fn) ?></option><?php endforeach; ?></template><?php endforeach; ?>
<?php if ($admin): $undo = $_SESSION['rota_undo'] ?? null; ?>
<?php if ($undo && ($undo['week'] ?? '') === $week): ?><form method="post" action="/rota/undo" class="inline-form rota-undo"><?= csrf_field() ?><button>&#8630; Undo: <?= e($undo['label']) ?></button></form><?php endif; ?>
<?php if ($shifts): ?>
<aside class="rota-bench" id="rota-bench">
  <b>Drag a name onto the grid</b> <input type="search" class="bench-filter" placeholder="Find…" aria-label="Find a coach">
  <div class="bench-list"><?php foreach ($staffList as $st): ?><span class="bench-chip <?= e($acol((int) $st['id'])) ?>" draggable="true" data-staff="<?= (int) $st['id'] ?>"><?= e($st['name']) ?></span><?php endforeach; ?></div>
  <div class="small muted">Onto a class: adds them (as lead if it has none). Onto a name: they cover that person (it asks why). Drag a block already on the grid onto another block to swap them over, or onto an empty box to move them. Lead coaches show in black, each assistant in their own colour.</div>
</aside>
<?php endif; endif; ?>
<details class="card add" <?= !$shifts && !$prevCount ? 'open' : '' ?>>
  <summary>Add someone to the rota</summary>
  <form method="post" action="/rota/shifts" class="stack">
    <?= csrf_field() ?>
    <div class="row">
      <label>Day
        <select name="date" required><?php for ($i = 0; $i < 7; $i++): $d = date('Y-m-d', strtotime("$week +$i days")); ?>
          <option value="<?= $d ?>"><?= e(fdate($d, 'D j M')) ?></option><?php endfor; ?></select></label>
      <label>Class
        <select name="programme_id"><option value="">— pick a class, or enter a time and pitch —</option>
          <?php foreach ($weekClasses as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
    </div>
    <div class="row">
      <label>Time<input type="time" name="time" step="900"></label>
      <label>Pitch<input name="pitch" maxlength="10" placeholder="e.g. 3"></label>
      <label>Who
        <select name="staff_id" required><option value="">Choose…</option>
          <?php foreach ($staffList as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?><?= $s['pay_type'] !== 'freelance' ? ' (' . e(PAY_TYPES[$s['pay_type']]) . ')' : '' ?></option><?php endforeach; ?></select></label>
      <label>Role
        <select name="role"><option value="lead">Lead coach</option><option value="assistant">Assistant</option></select></label>
      <button class="primary">Add</button>
    </div>
    <span class="hint">Pick the class and the time and pitch fill in from its name. The day should match the class's day.</span>
  </form>
</details>
<?php endif; ?>

<?php if ($gaps): ?>
<section class="card" id="gaps">
  <h2>Classes with no lead coach this week</h2>
  <table class="list">
    <thead><tr><th>Day</th><th>Class</th><th class="num">Kids</th><?php if ($admin): ?><th>Put someone on</th><?php endif; ?></tr></thead>
    <tbody><?php foreach ($gaps as $g): ?>
      <tr>
        <td><?= e(fdate($g['date'], 'D j M')) ?> <?= e(time_label($g['time'])) ?></td>
        <td><a href="/classes/<?= (int) $g['id'] ?>"><?= e($g['name']) ?></a></td>
        <td class="num"><?= (int) $g['kids'] ?></td>
        <?php if ($admin): ?><td>
          <form method="post" action="/rota/shifts" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="date" value="<?= e($g['date']) ?>"><input type="hidden" name="programme_id" value="<?= (int) $g['id'] ?>"><input type="hidden" name="role" value="lead">
            <select name="staff_id" required aria-label="Lead coach for <?= e($g['name']) ?>"><option value="">Lead coach…</option>
              <?php foreach ($staffList as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select>
            <button>Add</button>
          </form>
        </td><?php endif; ?>
      </tr>
    <?php endforeach; ?></tbody>
  </table>
</section>
<?php endif; ?>

<?php foreach ($grid as $date => $times):
  $pitches = [];
  foreach ($times as $slots) { foreach (array_keys($slots) as $p) { $pitches[(string) $p] = true; } }
  $pitches = array_keys($pitches);
  usort($pitches, fn($a, $b) => strnatcmp($a, $b)); ?>
<section class="card rota-day" id="d-<?= e($date) ?>">
  <h2><?= e(fdate($date, 'l j F')) ?></h2>
  <div class="table-wrap">
  <table class="rota">
    <thead><tr><th></th><?php foreach ($pitches as $p): ?><th><?= $p === '' ? '—' : 'Pitch ' . e($p) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach ($times as $time => $slots): ?>
      <tr><th><?= e(time_label($time)) ?></th>
      <?php foreach ($pitches as $p): $s = $slots[$p] ?? null; ?>
        <td class="<?= $s ? '' : 'empty' ?>" data-date="<?= e($date) ?>" data-time="<?= e($time) ?>" data-pitch="<?= e((string) $p) ?>" data-prog="<?= $s && $s['class_id'] ? (int) $s['class_id'] : '' ?>">
          <?php if ($s):
            $over = $s['kids'] && $s['staffed'] && $s['kids'] / $s['staffed'] > $maxKids;
            $noLead = !array_filter($s['lead'], fn($r) => $r['status'] === 'planned'); ?>
            <div class="cell-head"><?php if ($s['class_id']): ?><a class="cls" href="/classes/<?= (int) $s['class_id'] ?>" title="<?= e($s['class']) ?>"><?= e($code($s['class'])) ?> · <?= (int) $s['kids'] ?> kids</a><?php endif; ?><?php if ($over): ?><span class="cell-flag" title="More than <?= (int) $maxKids ?> children per coach">1:<?= (int) ceil($s['kids'] / $s['staffed']) ?></span><?php endif; ?><?php if ($noLead): ?><span class="cell-flag">no lead</span><?php endif; ?><?php
              $sPid = $s['class_id'] ? (int) $s['class_id'] : null;
              $short = function_exists('rota_short_of') ? rota_short_of($planned($s['lead']), $planned($s['assistant']), $date, (string) $time, (string) $p, $sPid, $okMap) : null;
              $okRow = function_exists('rota_one_ok_for') && !$noLead && !$planned($s['assistant']) ? rota_one_ok_for($date, (string) $time, (string) $p, $sPid, $okMap) : null; ?><?php if ($short === 'assistant'): ?><span class="cell-flag amber">needs assistant</span><?php endif; ?></div>
            <?php if ($admin && $short === 'assistant'): ?><details class="one-ok"><summary>OK as one coach</summary>
              <form method="post" action="/rota/one-ok" class="inline-form"><?= csrf_field() ?><input type="hidden" name="date" value="<?= e($date) ?>"><input type="hidden" name="time" value="<?= e(substr((string) $time, 0, 5)) ?>"><input type="hidden" name="pitch" value="<?= e((string) $p) ?>"><input type="hidden" name="programme_id" value="<?= (int) $sPid ?>">
                <button name="act" value="date" class="small">Just <?= e(fdate($date, 'D j M')) ?></button><?php if ($sPid): ?> <button name="act" value="class" class="small">Every week for this class</button><?php endif; ?></form></details>
            <?php elseif ($admin && $okRow): ?><form method="post" action="/rota/one-ok" class="one-ok-on"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $okRow['id'] ?>"><input type="hidden" name="date" value="<?= e($date) ?>"><span>One coach OK<?= $okRow['every_week'] ? ' (every week)' : '' ?></span> <button name="act" value="undo" class="link small" title="Back to needing an assistant">undo</button></form><?php endif; ?>
            <?php $slotOffers = $offersBySlot[$date . '|' . $time . '|' . $p] ?? []; if ($admin && $slotOffers): ?><details class="offers" open><summary><?= count($slotOffers) ?> cover offer<?= count($slotOffers) === 1 ? '' : 's' ?></summary>
              <?php foreach ($slotOffers as $of): ?><form method="post" action="/rota/offers/<?= (int) $of['id'] ?>" class="offer-row"><?= csrf_field() ?><span><b><?= e($of['staff_name']) ?></b> as <?= $of['role'] === 'lead' ? 'lead' : 'assistant' ?><?= $of['note'] ? ': ' . e($of['note']) : '' ?></span> <button name="act" value="accept" class="small primary">Accept</button> <button name="act" value="decline" class="small">Decline</button></form><?php endforeach; ?>
            </details><?php endif; ?>
            <?php foreach (['lead', 'assistant'] as $role): ?><div class="line line-<?= $role ?>"><?php foreach ($s[$role] as $r): $absent = $r['status'] === 'absent'; ?>
              <div class="who <?= $role ?> <?= $absent ? 'struck' : '' ?><?= $role === 'assistant' ? ' ' . $acol((int) $r['staff_id']) : '' ?><?= !$absent && $isDup($date, (string) $time, (int) $r['staff_id']) ? ' dup' : '' ?><?= !$absent && $isMerge($date, (string) $time, (int) $r['staff_id']) ? ' dup-sun' : '' ?>"<?= $admin && !$absent ? ' draggable="true" data-shift="' . (int) $r['id'] . '" data-staff="' . (int) $r['staff_id'] . '"' : ($admin ? ' data-shift="' . (int) $r['id'] . '"' : '') ?>>
<?php if (!$absent && $isDup($date, (string) $time, (int) $r['staff_id'])): ?><span class="badge bad" title="On another class at the same time">Double-booked</span><?php endif; ?><?php if (!$absent && $isMerge($date, (string) $time, (int) $r['staff_id'])): ?><span class="badge warn" title="On two classes at once. Fine if the classes are merged today, otherwise needs sorting">Two classes</span><?php endif; ?>
<?php $off = leave_covering($leave ?? [], (int) $r['staff_id'], $date); if ($off): ?><span class="badge <?= $absent ? '' : ($off['kind'] === 'sickness' ? 'bad' : 'warn') ?>" title="<?= e(leave_label($off) . ($off['note'] ? ' — ' . $off['note'] : '')) ?>"><?= $off['kind'] === 'sickness' ? 'Off sick' : ($off['kind'] === 'holiday' ? 'On holiday' : 'Booked off') ?></span><?php endif; ?>
<?php if (!$absent && !empty($r['checked_in_at'])): ?><span class="badge checkin" title="Checked in <?= e(date('D j M H:i', strtotime($r['checked_in_at']))) ?>">&#10003; in</span><?php endif; ?>
                <?php if ($admin): ?>
                  <details class="shift"><summary title="<?= $role === 'lead' ? 'Lead coach' : 'Assistant' ?>: drag to move or onto someone to replace them, click for options"><?= e($r['staff_name']) ?><?= $absent ? ' <small>' . e($r['note'] ?: 'absent') . '</small>' : ($r['note'] ? ' <small>' . e($r['note']) . '</small>' : '') ?></summary>
                    <div class="shift-menu">
                      <form method="post" action="/rota/shifts/<?= (int) $r['id'] ?>/absent"><?= csrf_field() ?>
                        <input type="hidden" name="absent" value="<?= $absent ? '0' : '1' ?>">
                        <button><?= $absent ? 'Not absent after all' : 'Mark absent (not paid)' ?></button></form>
                      <?php if (!$absent): ?>
                      <form method="post" action="/rota/shifts/<?= (int) $r['id'] ?>/cover" class="cover-form"><?= csrf_field() ?>
                        <select name="reason" aria-label="Why"><option value="sickness">Off sick</option><option value="holiday">On holiday</option><option value="other">Off (other)</option><option value="swap">Swap for someone else</option><option value="error">On in error (just remove, no record)</option></select>
                        <select name="cover_id" data-free="free-<?= e(str_replace([' ', ':', '|'], '-', $date . '|' . $r['start_time'])) ?>" aria-label="Who covers"><option value="">No cover yet</option></select>
                        <button class="primary">Take off &amp; put cover on</button>
                      </form>
                      <?php endif; ?>
                      <form method="post" action="/rota/shifts/<?= (int) $r['id'] ?>/remove"><?= csrf_field() ?><button>Take off rota</button></form>
                      <a href="/staff/<?= (int) $r['staff_id'] ?>">View <?= e($r['staff_name']) ?></a>
                    </div>
                  </details>
                <?php else: ?>
                  <a href="/staff/<?= (int) $r['staff_id'] ?>"><?= e($r['staff_name']) ?></a><?= $role === 'assistant' ? ' <small>asst</small>' : '' ?><?= $absent ? ' <small>absent</small>' : '' ?>
                <?php endif; ?>
              </div>
            <?php endforeach; ?><?php if ($admin && ($role === 'assistant' || $noLead)): ?><div class="slot-empty" data-role="<?= $role ?>"><?= $role === 'lead' ? 'Drop lead here' : '+ assistant' ?></div><?php endif; ?></div><?php endforeach; ?>
          <?php endif; ?>
          <?php if ($admin): $hasLead = $s && !$noLead; ?>
            <details class="add-here">
              <summary title="Add someone to <?= e(fdate($date, 'D j M') . ' ' . time_label($time) . ($p !== '' ? ' pitch ' . $p : '')) ?>">+ <?= $hasLead ? 'assistant' : 'add' ?></summary>
              <form method="post" action="/rota/shifts" class="add-here-form">
                <?= csrf_field() ?>
                <input type="hidden" name="date" value="<?= e($date) ?>"><input type="hidden" name="time" value="<?= e(substr($time, 0, 5)) ?>"><input type="hidden" name="pitch" value="<?= e($p) ?>">
                <?php if ($s && $s['class_id']): ?><input type="hidden" name="programme_id" value="<?= (int) $s['class_id'] ?>"><?php endif; ?>
                <select name="staff_id" required aria-label="Who"><option value="">Who…</option></select>
                <select name="role" aria-label="Role"><option value="assistant" <?= $hasLead ? 'selected' : '' ?>>Assistant</option><option value="lead" <?= $hasLead ? '' : 'selected' ?>>Lead coach</option></select>
                <button class="small primary">Add</button>
              </form>
            </details>
          <?php endif; ?>
        </td>
      <?php endforeach; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
<?php endforeach; ?>

<?php if ($people): ?>
<section class="card">
  <h2>Who's working this week</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Name</th><th>Pay</th><th class="num">Lead</th><th class="num">Assistant</th><th class="num">Total</th><?php if ($fin): ?><th class="num">Pay</th><?php endif; ?><th></th></tr></thead>
    <tbody><?php foreach ($people as $id => $p): $n = $p['lead'] + $p['assistant']; ?>
      <tr>
        <td><a href="/staff/<?= (int) $id ?>"><?= e($p['name']) ?></a></td>
        <td><span class="pill pay-<?= e($p['pay_type']) ?>"><?= e(PAY_TYPES[$p['pay_type']]) ?></span></td>
        <td class="num"><?= $p['lead'] ?: '' ?></td><td class="num"><?= $p['assistant'] ?: '' ?></td>
        <td class="num"><b><?= $n ?></b></td>
        <?php if ($fin): ?><td class="num"><?= $p['pay_type'] === 'freelance' ? money($p['cost']) : '' ?><?= $p['missing'] ? ' <span class="badge bad">' . (int) $p['missing'] . ' no rate</span>' : '' ?></td><?php endif; ?>
        <td>
          <?php if ($n > $maxSessions): ?><span class="badge warn">over <?= (int) $maxSessions ?> sessions</span><?php endif; ?>
          <?php if ($p['unavailable']): ?><span class="badge bad">not available <?= e(implode('/', array_keys($p['unavailable']))) ?></span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
</section>
<?php endif; ?>
