<div class="cc cc-page cc-skin"><?php /* Catalan Camps look (5 Nov 2026): assets/camp.css */ ?>
<p class="crumbs"><a href="/camps">Camps</a></p>
<div class="card-head"><h1><?= e($camp['title']) ?><?= $camp['live'] ? ' <span class="badge good">Live</span>' : '' ?></h1>
  <span><a class="btn" href="/camps/<?= (int) $camp['id'] ?>/staff">Staffing grid</a> <a class="btn primary" href="/camps/<?= (int) $camp['id'] ?>/book">New booking</a></span></div>
<div class="card dash-figures">
  <div><b><?= (int) $totals['children'] ?></b><span>children booked</span></div>
  <div><b><?= (int) $totals['booked'] ?></b><span>day bookings</span></div>
  <?php if (Auth::canSeeFinance()): ?><div><b><?= money($totals['paid']) ?></b><span>paid so far</span></div><?php endif; ?>
</div>
<p class="muted small">Close a day when it's full or not running: it then can't be booked in Ops or on the website. Anyone already booked stays booked.</p>
<?php foreach ($weeks as $start => $days): ?>
<section class="card">
  <h2>Week of <?= fdate($start, 'j M Y') ?></h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Day</th><th class="num">Booked</th><th class="num">Early KO</th><th class="num">Extra Time</th><th class="num">Members</th><th class="num">Arrived</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($days as $d): $s = $d['s']; ?>
      <tr id="d<?= e($d['day']) ?>" class="<?= $d['closed'] ? 'faded' : '' ?><?= $d['day'] === date('Y-m-d') ? ' current' : '' ?>">
        <td class="nowrap"><b><?= fdate($d['day'], 'D j M') ?></b><?= $d['closed'] ? ' <span class="badge bad">Closed</span>' : '' ?></td>
        <td class="num"><?= (int) ($s['booked'] ?? 0) ?><?= !empty($s['cancelled']) ? ' <span class="small muted">(' . (int) $s['cancelled'] . ' cancelled)</span>' : '' ?></td>
        <td class="num"><?= (int) ($s['am'] ?? 0) ?></td>
        <td class="num"><?= (int) ($s['pm'] ?? 0) ?></td>
        <td class="num"><?= (int) ($s['members'] ?? 0) ?></td>
        <td class="num"><?= (int) ($s['arrived'] ?? 0) ?></td>
        <td><div class="inline-form"><a class="btn small" href="/camps/register?day=<?= e($d['day']) ?>">Register</a><?php if ($d['day'] >= date('Y-m-d')): ?>
          <form method="post" action="/camps/<?= (int) $camp['id'] ?>/day" class="inline-form"><?= csrf_field() ?><input type="hidden" name="day" value="<?= e($d['day']) ?>">
          <?php if ($d['closed']): ?><button class="small" name="action" value="open" data-confirm-click="Open <?= e(fdate($d['day'], 'D j M')) ?> for bookings in Ops and on the website?">Open day</button>
          <?php else: ?><button class="small danger" name="action" value="close" data-confirm-click="Close <?= e(fdate($d['day'], 'D j M')) ?>? It won't be bookable in Ops or on the website. Anyone already booked stays booked.">Close day</button><?php endif; ?>
          </form><?php endif; ?></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php endforeach; ?>
<?php if (!$weeks): ?><p class="card muted">This camp has no weeks set.</p><?php endif; ?>

</div>
