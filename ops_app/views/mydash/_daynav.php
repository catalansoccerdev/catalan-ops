<?php
// Dashboard history (20 Nov 2026): previous / next day, for people who can see other dashboards.
if (function_exists('dash_can_view_others') && dash_can_view_others()):
    $navUid = isset($u['id']) ? (int) $u['id'] : (int) (($viewing['id'] ?? 0) ?: Auth::id());
    $navBase = $navUid === Auth::id() ? '/' : '/dashboard/staff/' . $navUid;
    $navToday = date('Y-m-d');
    $navDay = $pastDay ?? $navToday;
    $navPrev = date('Y-m-d', strtotime($navDay . ' -1 day'));
    $navNext = date('Y-m-d', strtotime($navDay . ' +1 day'));
    $navFirst = dash_snap_first($navUid);
?>
<nav class="dash-daynav">
  <?php if ($navFirst && $navPrev >= $navFirst): ?><a class="btn small" href="<?= e($navBase) ?>?day=<?= e($navPrev) ?>">&larr; <?= e(fdate($navPrev, 'D j M')) ?></a><?php else: ?><span class="btn small disabled" title="Dashboards are saved every night at 11:55pm">&larr; No earlier days saved</span><?php endif; ?>
  <b><?= $navDay === $navToday ? 'Today (live)' : e(fdate($navDay, 'l j F')) ?></b>
  <?php if ($navDay < $navToday): ?><a class="btn small" href="<?= e($navNext >= $navToday ? $navBase : $navBase . '?day=' . $navNext) ?>"><?= $navNext >= $navToday ? 'Today' : e(fdate($navNext, 'D j M')) ?> &rarr;</a><?php endif; ?>
  <form method="get" action="<?= e($navBase) ?>" class="inline-form"><input type="date" name="day" max="<?= e(date('Y-m-d', strtotime('-1 day'))) ?>"<?= $navFirst ? ' min="' . e($navFirst) . '"' : '' ?> value="<?= $navDay < $navToday ? e($navDay) : '' ?>" aria-label="Pick a day"> <button class="small">Go</button></form>
</nav>
<?php endif; ?>
