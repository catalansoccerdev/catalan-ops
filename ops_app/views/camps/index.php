<?php /* Camps list (Catalan Camps look, 5 Nov 2026). */ ?>
<div class="cc cc-page cc-skin">
<div class="card-head">
  <h1>Camps</h1>
  <div class="row"><?php if ($todayCamp): ?><a class="cc-btn primary" href="/camps/register?day=<?= e($today) ?>">Today's register</a><?php endif; ?>
    <a class="cc-btn" href="/camps/vouchers">Gift vouchers</a>
    <?php if (Auth::isAdmin()): ?><a class="cc-btn" href="/admin/camp-import">Copy from Camp CRM</a><?php endif; ?></div>
</div>
<?php if ($todayCamp): ?><div class="cc-today"><span>Camp on today: <a href="/camps/<?= (int) $todayCamp['id'] ?>"><?= e($todayCamp['title']) ?></a></span><a class="cc-btn small" href="/camps/register?day=<?= e($today) ?>">Open the register</a></div><?php endif; ?>
<?php if (!$camps): ?><div class="cc-empty">No camps yet. <?php if (Auth::isAdmin()): ?><a href="/admin/camp-import">Copy them from the Camp CRM</a>.<?php endif; ?></div><?php endif; ?>
<div class="cc-camps">
<?php foreach ($camps as $c): $past = $c['last_week'] && $c['last_week'] < date('Y-m-d', strtotime('-6 days')); ?>
  <article class="cc-camp<?= $past ? ' past' : '' ?>">
    <div class="top">
      <div><h3><a href="/camps/<?= (int) $c['id'] ?>"><?= e($c['title']) ?></a></h3>
        <div class="when"><?= $c['first_week'] ? fdate($c['first_week'], 'j M Y') . ((int) $c['weeks'] > 1 ? ' – ' . fdate(date('Y-m-d', strtotime($c['last_week'] . ' +4 days')), 'j M') : '') . ' · ' . (int) $c['weeks'] . ' week' . ((int) $c['weeks'] === 1 ? '' : 's') : 'No weeks set yet' ?></div></div>
      <?= $c['live'] ? '<span class="cc-chip paid">Live</span>' : ($past ? '<span class="cc-chip">Finished</span>' : '<span class="cc-chip">Not live</span>') ?>
    </div>
    <div class="foot">
      <div><div class="big"><?= (int) $c['bookings'] ?></div><div class="when">day bookings</div></div>
      <a class="cc-btn small" href="/camps/<?= (int) $c['id'] ?>">Open</a>
    </div>
  </article>
<?php endforeach; ?>
</div>
</div>
