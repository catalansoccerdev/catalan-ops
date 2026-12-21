<?php /* Dream Team cards: find a child, or see who's collecting (18 Nov 2026). */ ?>
<?php require APP_ROOT . '/views/cards/_tabs.php'; ?>
<p class="muted">Each child’s Dream Team: their cards, team rating, Player of the Week cards, rewards and coins. Useful when a parent asks about a card.</p>

<div class="stats">
  <div class="stat"><b><?= number_format((int) ($stats['collectors'] ?? 0)) ?></b><span>Children collecting</span></div>
  <div class="stat"><b><?= number_format((int) ($stats['families'] ?? 0)) ?></b><span>Families signed in to the app</span></div>
  <a class="stat" href="/cards/rewards"><b><?= number_format((int) ($stats['to_collect'] ?? 0)) ?></b><span>Rewards to collect</span></a>
  <a class="stat" href="/cards/rewards#prestige"><b><?= number_format((int) ($stats['prestiges'] ?? 0)) ?></b><span>Prestiges reached</span></a>
</div>

<section class="card">
  <form method="get" action="/cards/children" class="row">
    <label>Child’s name<input name="q" value="<?= e($q) ?>" maxlength="60" autocomplete="off" placeholder="First or last name"></label>
    <button class="primary">Find</button>
    <?php if ($q !== ''): ?><a class="btn" href="/cards/children">Show top collectors</a><?php endif; ?>
  </form>
</section>

<?php if ($q !== '' && !$rows): ?><p class="muted">No children match “<?= e($q) ?>”.</p><?php endif; ?>
<?php if ($q === '' && !$rows): ?><p class="muted">No child has collected a card yet.</p><?php endif; ?>
<?php if ($rows): ?>
<h2><?= $q !== '' ? 'Children matching “' . e($q) . '”' : 'Top collectors' ?></h2>
<div class="table-wrap">
<table class="list">
  <thead><tr><th>Child</th><th>Family</th><th>Cards</th><th>Team rating</th><th>Prestige</th><th>Coins</th><th>Rewards to collect</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><a href="/cards/children/<?= (int) $r['id'] ?>"><b><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></b></a></td>
      <td><?= e((string) $r['family_name']) ?></td>
      <td><?= number_format((int) $r['cards']) ?></td>
      <td><?= $r['rating'] !== null ? (int) $r['rating'] : '<span class="muted">–</span>' ?></td>
      <td><?= (int) $r['prestige'] > 0 ? '<span class="dtc-prestige">' . (int) $r['prestige'] . '</span>' : '' ?></td>
      <td><?= number_format((int) $r['coins']) ?></td>
      <td><?= $r['to_collect'] ? '<span class="badge warn">' . (int) $r['to_collect'] . '</span>' : '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
