<?php /* Dream Team cards: one child's coins (14 Nov 2026). */
$c = $account['counts'];
$name = trim($child['first_name'] . ' ' . $child['last_name']);
?>
<?php require APP_ROOT . '/views/cards/_tabs.php'; ?>
<div class="card-head">
  <h2><?= e($name) ?>: <?= number_format((int) $account['balance']) ?> coins</h2>
  <span><a class="btn" href="/cards/children/<?= (int) $child['id'] ?>">Dream Team</a> <a class="btn" href="/cards/coins">Back to coins</a></span>
</div>

<section class="card">
  <dl class="facts">
    <dt>Child</dt><dd><a href="/children/<?= (int) $child['id'] ?>"><?= e($name) ?></a><?= $child['family_name'] ? ' (' . e($child['family_name']) . ')' : '' ?></dd>
    <dt>Starter coins</dt><dd><?= number_format((int) $account['starter']) ?></dd>
    <dt>Classes</dt><dd><?= number_format($c['class']) ?> × <?= number_format($s['class']) ?></dd>
    <dt>Player of the Week</dt><dd><?= number_format($c['potw']) ?> × <?= number_format($s['potw']) ?></dd>
    <dt>Camp days</dt><dd><?= number_format($c['camp']) ?> × <?= number_format($s['camp_day']) ?><?= $c['week'] ? ', plus ' . number_format($c['week']) . ' full-week top-up' . ($c['week'] === 1 ? '' : 's') : '' ?></dd>
    <dt>Earned</dt><dd><?= number_format((int) $account['earned']) ?></dd>
    <dt>Given or taken by staff</dt><dd><?= ((int) $account['staff'] > 0 ? '+' : '') . number_format((int) $account['staff']) ?></dd>
    <?php if ((int) $account['bonus'] !== 0): ?><dt>Prestige bonuses</dt><dd>+<?= number_format((int) $account['bonus']) ?></dd><?php endif; ?>
    <dt>Spent in the shop</dt><dd><?= number_format((int) $account['spent']) ?></dd>
    <dt>Coins now</dt><dd><b><?= number_format((int) $account['balance']) ?></b></dd>
  </dl>
  <p class="small muted"><?= $s['on'] ? 'Counting registers from ' . e(fdate($s['from'])) . '.' : 'Earning is switched off on Cards > Coins, so registers don’t count yet.' ?></p>
</section>

<?php if (Auth::isAdmin()): ?>
<form method="post" action="/cards/coins/child/<?= (int) $child['id'] ?>" class="card stack">
  <?= csrf_field() ?>
  <h2>Give or take coins</h2>
  <div class="row">
    <label>Coins<input class="dtc-qty" name="coins" inputmode="numeric" pattern="[+-]?[0-9]{1,6}" required placeholder="e.g. 300 or -100"></label>
    <label>Reason <span class="small">(the family sees this)</span><input name="note" maxlength="160" required placeholder="e.g. Camp raffle prize"></label>
  </div>
  <p class="small muted">Use a minus to take coins off, for example after a register mistake. To give a pack as a prize, use a pack code from Print batches instead.</p>
  <div><button class="primary">Save</button></div>
</form>
<?php endif; ?>

<section class="card">
  <h2>Coin history</h2>
  <?php if (!$account['entries']): ?><p class="muted">No coins yet.</p><?php else: ?>
  <div class="table-wrap">
  <table class="list">
    <thead><tr><th>Date</th><th>What</th><th>Coins</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($account['entries'] as $en): ?>
      <tr>
        <td><?= $en['date'] !== '' ? e(fdate($en['date'], 'D j M Y')) : '<span class="muted">From the start</span>' ?></td>
        <td><?= e(dtcoin_entry_label($en)) ?></td>
        <td><?= (int) $en['coins'] > 0 ? '+' : '' ?><?= number_format((int) $en['coins']) ?></td>
        <td class="small">
          <?php if ($en['kind'] === 'shop' && !empty($en['code'])): ?><a class="dtc-codetext" href="<?= e(url('/cards/codes', ['code' => $en['code']])) ?>"><?= e($en['code']) ?></a>
          <?php elseif ($en['kind'] === 'staff'): ?><span class="muted"><?= e($staffNames[(int) $en['id']] ?? 'Staff') ?></span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</section>
