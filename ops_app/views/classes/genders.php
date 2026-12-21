<p class="crumbs"><a href="/classes">Classes</a></p>
<h1>Boys and girls</h1>
<p class="muted">Parents aren't asked, so Ops guesses from each child's first name. This lists the children in live classes so you can check the guesses and set the ones it isn't sure about. Anything set by staff (here or on the child's page) sticks.</p>
<nav class="audiences">
  <a href="/classes/genders?show=unsure" class="<?= $show === 'unsure' ? 'active' : '' ?>">Not sure <span><?= (int) $counts['unsure'] ?></span></a>
  <a href="/classes/genders?show=F" class="<?= $show === 'F' ? 'active' : '' ?>">Girls <span><?= (int) $counts['F'] ?></span></a>
  <a href="/classes/genders?show=M" class="<?= $show === 'M' ? 'active' : '' ?>">Boys <span><?= (int) $counts['M'] ?></span></a>
</nav>
<?php $src = ['guess' => 'Guessed from name', 'class' => 'In a girls\' class', 'staff' => 'Set by staff']; $back = '/classes/genders?show=' . $show; ?>
<div class="table-wrap">
<table class="list">
  <thead><tr><th>Child</th><th>Age</th><th>Family</th><th>Class</th><th>How</th><th>Change</th></tr></thead>
  <?php foreach ($list as $r): $cid = (int) $r['id']; ?>
    <tr>
      <td><a href="/children/<?= $cid ?>"><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></a></td>
      <td class="nowrap"><?= $r['date_of_birth'] ? (int) (new DateTime($r['date_of_birth']))->diff(new DateTime('today'))->y : '—' ?></td>
      <td><?php if ($r['family_id']): ?><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family']) ?></a><?php endif; ?></td>
      <td class="small"><?= e(implode(' | ', array_map(fn($n) => trim(preg_replace('/\s*\(.*$/', '', $n)), explode(' | ', (string) $r['classes'])))) ?></td>
      <td class="small muted"><?= e($r['gender'] === null && $r['gender_src'] !== 'staff' ? 'Name not recognised' : ($src[$r['gender_src']] ?? '')) ?></td>
      <td class="nowrap">
        <?php foreach (['M' => 'Boy', 'F' => 'Girl', '' => 'Not sure'] as $g => $l): if ((string) ($r['gender'] ?? '') === $g) continue; ?>
          <form method="post" action="/children/<?= $cid ?>/gender" class="inline-form"><?= csrf_field() ?><input type="hidden" name="g" value="<?= $g ?>"><input type="hidden" name="back" value="<?= e($back) ?>"><button class="small"><?= $l ?></button></form>
        <?php endforeach; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="6" class="muted"><?= $show === 'unsure' ? 'Nothing left to check.' : 'Nobody here.' ?></td></tr><?php endif; ?>
</table>
</div>
