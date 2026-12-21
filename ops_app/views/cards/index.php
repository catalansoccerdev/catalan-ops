<?php /* Dream Team cards: the card catalogue (14 Nov 2026). */ ?>
<?php require APP_ROOT . '/views/cards/_tabs.php'; ?>
<p class="muted">The cards children collect at class. Every printed card has its own single-use code, which a parent claims in the cards app to add it to their child’s Dream Team. Only <b>Live</b> cards can be claimed.</p>

<div class="stats">
  <div class="stat"><b><?= (int) ($counts['live'] ?? 0) ?></b><span>Live cards<?= (int) ($counts['draft'] ?? 0) ? ' · ' . (int) $counts['draft'] . ' draft' : '' ?></span></div>
  <a class="stat" href="/cards/batches"><b><?= number_format((int) ($totals['printed'] ?? 0)) ?></b><span>Codes printed in <?= (int) ($totals['batches'] ?? 0) ?> batch<?= (int) ($totals['batches'] ?? 0) === 1 ? '' : 'es' ?></span></a>
  <div class="stat"><b><?= number_format((int) ($totals['claimed'] ?? 0)) ?></b><span>Cards claimed</span></div>
  <div class="stat"><b><?= number_format((int) ($totals['collectors'] ?? 0)) ?></b><span>Children collecting</span></div>
</div>

<?php $keep = ['series' => $series]; ?>
<nav class="audiences">
  <a href="<?= e(url('/cards', $keep)) ?>" class="<?= $status === '' ? 'active' : '' ?>">All <span><?= (int) ($counts['total'] ?? 0) ?></span></a>
  <?php foreach (DTC_STATUSES as $k => $l): ?>
    <a href="<?= e(url('/cards', $keep + ['status' => $k])) ?>" class="<?= $status === $k ? 'active' : '' ?>"><?= e($l) ?> <span><?= (int) ($counts[$k] ?? 0) ?></span></a>
  <?php endforeach; ?>
</nav>

<form method="get" action="/cards" class="filters">
  <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
  <select name="series"><option value="">All series</option>
    <?php foreach ($allSeries as $s): ?><option value="<?= e($s['series']) ?>" <?= $series === $s['series'] ? 'selected' : '' ?>><?= e($s['series']) ?> (<?= (int) $s['n'] ?>)</option><?php endforeach; ?>
  </select>
  <button>Show</button>
  <a class="btn primary" href="<?= e(url('/cards/new', ['series' => $series])) ?>">+ New card</a>
  <?php if (Auth::isAdmin()): ?><a class="btn" href="/cards/import">Upload cards</a><?php endif; ?>
</form>

<?php if (!$designs): ?>
  <section class="card">
    <?php if (!$allSeries): ?>
      <p>No cards yet. <a href="/cards/new">Add the first card</a> to start Series 1.</p>
    <?php else: ?>
      <p class="muted">No cards match.</p>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php $dtcSeries = null; foreach ($designs as $d): ?>
  <?php if ($d['series'] !== $dtcSeries): ?>
    <?php if ($dtcSeries !== null): ?></div><?php endif; $dtcSeries = $d['series']; ?>
    <h2 class="dtc-series"><?= e($dtcSeries) ?> <a class="small" href="<?= e(url('/cards/new', ['series' => $dtcSeries])) ?>">+ add a card to this series</a></h2>
    <div class="dtc-grid">
  <?php endif; ?>
  <a class="dtc-item" href="/cards/<?= (int) $d['id'] ?>">
    <?php $cardSize = 'sm'; require APP_ROOT . '/views/cards/_card.php'; ?>
    <span class="dtc-meta"><?= dtc_status_badge((string) $d['status']) ?> <?= dtc_rarity_pill((string) $d['rarity']) ?></span>
    <?php if (!in_array((string) $d['rarity'], DTC_SPECIAL, true)): ?>
      <span class="dtc-meta muted small"><?= number_format((int) $d['printed']) ?> printed · <?= number_format((int) $d['claimed']) ?> claimed</span>
    <?php endif; ?>
  </a>
<?php endforeach; ?>
<?php if ($dtcSeries !== null): ?></div><?php endif; ?>

<?php if ($accessUsers): ?>
<section class="card" id="access">
  <h2>Who can open Cards</h2>
  <p class="muted small">Only these logins see Cards in the menu and can open these pages. Everyone else gets a “not open to you” page. This doesn’t affect the parents’ cards app.</p>
  <form method="post" action="/cards/access" class="stack">
    <?= csrf_field() ?>
    <div class="row">
      <?php foreach ($accessUsers as $u): $uid = (int) $u['id']; ?>
        <label class="inline"><input type="checkbox" name="users[]" value="<?= $uid ?>" <?= in_array($uid, $accessIds, true) ? 'checked' : '' ?> <?= $uid === (int) Auth::id() ? 'disabled' : '' ?>> <?= e($u['name']) ?><?= $uid === (int) Auth::id() ? ' (you)' : '' ?></label>
      <?php endforeach; ?>
    </div>
    <div><button>Save</button></div>
  </form>
</section>
<?php endif; ?>
