<h1>Classes for new enquiries</h1>
<p class="hint">Each new enquiry (and hot lead) whose child isn't in a class yet, with the best classes for the child's age on the days they said they can do. Full classes are left out. Open the family for more detail.</p>
<nav class="audiences">
  <a href="/enquiries/matches" class="<?= $only ? '' : 'active' ?>">All new enquiries</a>
  <a href="/enquiries/matches?only=days" class="<?= $only ? 'active' : '' ?>">Only ones who gave days</a>
</nav>

<?php if (!$rows): ?><p class="card muted">Nothing to suggest right now.</p><?php endif; ?>

<?php foreach ($rows as $r): $s = $r['s']; $p = $s['prefs']; ?>
<section class="card">
  <div class="card-head">
    <h2><a href="/families/<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a>
      <?= $r['hot_lead'] ? '<span class="badge warn">Hot lead</span>' : '' ?>
      <span class="small muted"><?= e($r['phone'] ?? '') ?></span></h2>
    <span class="small muted">Enquired <?= $r['created_at'] ? fdate($r['created_at']) : '' ?></span>
  </div>
  <p class="small"><?= $p['raw'] ? 'Can do: <b>' . e($p['raw']) . '</b>' : '<span class="muted">No days given, so any day.</span>' ?></p>
  <div class="sib-cols">
  <?php foreach ($s['kids'] as $k): ?>
    <div>
      <h3 class="small"><?= e($k['first_name']) ?> · age <?= (int) $k['age'] ?></h3>
      <?php if (!$k['classes']): ?><p class="small muted">No classes with space on those days. <a href="<?= e($s['finder_url']) ?>">More options</a></p><?php else: ?>
      <table class="list"><tbody>
        <?php foreach ($k['classes'] as $c): ?>
        <tr class="<?= $c['time_ok'] === false ? 'faded' : '' ?>">
          <td class="nowrap"><b><?= ucfirst(substr($c['day'], 0, 3)) ?> <?= e($c['time']) ?></b></td>
          <td><a href="/classes/<?= (int) $c['id'] ?>"><?= e($c['name']) ?></a><?= $c['status'] === 'pending' ? ' <span class="badge">Next term</span>' : '' ?><?= $c['time_ok'] === true ? ' <span class="badge good">Their time</span>' : '' ?><?= $c['near'] ? ' <span class="badge warn">Age group either side</span>' : '' ?></td>
          <td class="num nowrap"><?= $c['spaces'] === null ? '' : '<span class="badge good">' . (int) $c['spaces'] . ' free</span>' ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody></table>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>
