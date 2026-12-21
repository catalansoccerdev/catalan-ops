<div class="cc cc-page cc-skin"><?php /* Catalan Camps look (5 Nov 2026): assets/camp.css */ ?>
<p class="crumbs"><a href="/camps">Camps</a> · <a href="/camps/<?= (int) $camp['id'] ?>"><?= e($camp['title']) ?></a></p>
<h1>New booking: <?= e($camp['title']) ?></h1>

<form method="get" action="/camps/<?= (int) $camp['id'] ?>/book" class="card row">
  <label class="grow">Find the parent<input name="q" value="<?= e($q) ?>" placeholder="Parent or child name, email, mobile or postcode" autofocus></label>
  <div class="actions"><button class="primary">Search</button></div>
</form>

<?php if ($q !== ''): ?>
<section class="card">
  <h2><?= $results ? count($results) . ' match' . (count($results) === 1 ? '' : 'es') : 'No matches' ?></h2>
  <?php if ($results): ?>
  <div class="table-wrap"><table class="list">
    <tbody>
    <?php foreach ($results as $f): ?>
      <tr>
        <td><b><?= e($f['name']) ?></b><?= $f['membership_status'] ? ' <span class="badge">' . e($f['membership_status']) . '</span>' : '' ?>
          <div class="small muted"><?= e(implode(' · ', array_filter([$f['phone'], $f['email'], $f['postcode']]))) ?></div></td>
        <td class="small"><?= $f['kids'] ? e($f['kids']) : '<span class="muted">No children yet</span>' ?></td>
        <td class="num"><a class="btn small primary" href="/camps/<?= (int) $camp['id'] ?>/book?family=<?= (int) $f['id'] ?>">Choose</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
  <p class="small muted">Not here? Add them below.</p>
</section>
<?php endif; ?>

<details class="card" <?= $q !== '' && !$results ? 'open' : '' ?>>
  <summary><b>New parent</b></summary>
  <form method="post" action="/camps/<?= (int) $camp['id'] ?>/book/family" class="stack">
    <?= csrf_field() ?>
    <div class="row">
      <label class="grow">Parent's name<input name="name" required></label>
      <label class="grow">Mobile<input name="phone" inputmode="tel"></label>
      <label class="grow">Email<input name="email" type="email"></label>
      <label>Postcode<input name="postcode" size="9"></label>
    </div>
    <p class="small muted">Name plus a mobile or email. If they're already in Ops (same email or mobile), we'll use that account instead.</p>
    <h3 class="small">Child</h3>
    <div class="row">
      <label class="grow">First name<input name="child_first"></label>
      <label class="grow">Last name<input name="child_last"></label>
      <label>Date of birth<input name="child_dob" type="date"></label>
    </div>
    <label>Medical / allergies (shows in red on the register)<input name="child_medical"></label>
    <div class="row actions"><button class="primary">Add and choose days</button></div>
  </form>
</details>

</div>
