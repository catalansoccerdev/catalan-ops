<?php
/* Suggested classes for children in this family who aren't in a class yet. Included from families/show. */
$sg = function_exists('family_class_suggestions') ? family_class_suggestions((int) $family['id']) : null;
// Children not in a class yet but with no date of birth: suggestions need their age.
$noDob = Db::all(
    "SELECT c.id, c.first_name FROM children c WHERE c.family_id = ? AND c.date_of_birth IS NULL
       AND NOT EXISTS (SELECT 1 FROM enrolments e JOIN programmes p ON p.id = e.programme_id
                       WHERE e.child_id = c.id AND e.status = 'active' AND p.status IN ('live','pending') AND p.type = 'class')",
    [(int) $family['id']]
);
$noKids = !$sg && !$noDob && stripos((string) ($family['membership_status'] ?? ''), 'enquiry') !== false
    && !Db::value('SELECT COUNT(*) FROM children WHERE family_id = ?', [(int) $family['id']]);
if (!$sg && ($noDob || $noKids)): ?>
<section class="card suggest">
  <div class="card-head"><h2>Suggested classes</h2></div>
  <p class="small muted">
    <?php if ($noKids): ?>Add their child (with date of birth) and Ops will suggest classes for their age and the days they can do.
    <?php else: ?>Add a date of birth for <?= implode(', ', array_map(fn($c) => '<a href="/children/' . (int) $c['id'] . '">' . e($c['first_name']) . '</a>', $noDob)) ?> and Ops will suggest classes for their age and the days they can do.<?php endif; ?>
  </p>
</section>
<?php endif;
if ($sg):
    $p = $sg['prefs'];
?>
<section class="card suggest">
  <div class="card-head"><h2>Suggested classes</h2><a class="btn small" href="<?= e($sg['finder_url']) ?>">More options</a></div>
  <p class="small muted">
    <?php if ($p['raw']): ?>They said: <b><?= e($p['raw']) ?></b> (<?= e($p['source']) ?><?= $p['when'] ? ', ' . fdate($p['when']) : '' ?>).
      <?= $p['days'] ? 'Showing ' . e(implode(', ', array_map(fn($d) => ucfirst(substr($d, 0, 3)), $p['days']))) . ($p['time_words'] ? ', best times first (' . e(implode(', ', $p['time_words'])) . ')' : '') . '.' : 'No days recognised, so showing any day.' ?>
    <?php else: ?>No preferred days given, so showing any day.<?php endif; ?>
    Full classes are left out.
  </p>
  <?php foreach ($sg['kids'] as $k): ?>
    <h3 class="small"><a href="/children/<?= (int) $k['id'] ?>"><?= e($k['first_name']) ?></a> · age <?= (int) $k['age'] ?><?= $k['groups'] ? ' · ' . e(implode('/', $k['groups'])) : '' ?></h3>
    <?php if (!$k['classes']): ?>
      <p class="small muted">No classes with space on those days. Try <a href="<?= e($sg['finder_url']) ?>">more options</a>.</p>
    <?php else: ?>
    <div class="table-wrap"><table class="list">
      <tbody>
      <?php foreach ($k['classes'] as $c): ?>
        <tr class="<?= $c['time_ok'] === false ? 'faded' : '' ?>">
          <td class="nowrap"><b><?= ucfirst(substr($c['day'], 0, 3)) ?> <?= e($c['time']) ?></b></td>
          <td><a href="/classes/<?= (int) $c['id'] ?>"><?= e($c['name']) ?></a>
            <?= $c['status'] === 'pending' ? ' <span class="badge">Next term</span>' : '' ?>
            <?= $c['time_ok'] === true ? ' <span class="badge good">Their time</span>' : '' ?>
            <?= $c['near'] ? ' <span class="badge warn">Age group either side</span>' : '' ?>
            <?= $c['avg_age'] !== null ? '<div class="small muted">Avg age ' . e((string) $c['avg_age']) . '</div>' : '' ?></td>
          <td class="num nowrap"><?= $c['spaces'] === null ? '<span class="small muted">' . (int) $c['enrolled'] . ' in</span>' : '<span class="badge good">' . (int) $c['spaces'] . ' free</span>' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  <?php endforeach; ?>
</section>
<?php endif; ?>
