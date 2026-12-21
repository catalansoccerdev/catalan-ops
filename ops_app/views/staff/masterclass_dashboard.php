<?php
/* Masterclass dashboard (10 Dec 2026): every open Masterclass on one page, for Ben.
   Needs $rows, $total, $methods, $chase, $recent, $unmatched, $showAll, $finished (from mc_dashboard). Read only. */
$t = $total;
$taken = (int) $t['booked'] + (int) $t['held'];
$short = fn(string $d) => $d !== '' ? fdate($d, 'D j M') : 'Date not set';
$plural = fn(int $n, string $one, string $many = '') => $n . ' ' . ($n === 1 ? $one : ($many !== '' ? $many : $one . 's'));
$byId = array_column($rows, null, 'id');
// Places bar: paid (green), held (blue), left (track)
$bar = function (int $paid, int $held, int $places) use ($plural): string {
    $of = max($places, $paid + $held, 1);
    $p = round(100 * $paid / $of, 2);
    $h = round(100 * $held / $of, 2);
    $label = $paid . ' paid, ' . $held . ' held, ' . max(0, $places - $paid - $held) . ' left';
    return '<svg class="mc-bar" viewBox="0 0 100 10" preserveAspectRatio="none" role="img" aria-label="' . e($label) . '">'
        . '<rect class="mc-bar-track" x="0" y="0" width="100" height="10"></rect>'
        . ($p > 0 ? '<rect class="mc-bar-paid" x="0" y="0" width="' . $p . '" height="10"></rect>' : '')
        . ($h > 0 ? '<rect class="mc-bar-held" x="' . $p . '" y="0" width="' . $h . '" height="10"></rect>' : '')
        . '</svg>';
};
$paidWhen = fn(string $at) => substr($at, 11, 8) === '00:00:00' ? fdate($at, 'D j M') : fdate($at, 'D j M, g:ia');
$minus = fn(float $v) => $v > 0 ? '−' . money($v) : money(0);
?>
<link rel="stylesheet" href="/assets/masterclass.css?v=6">
<div class="cc cc-page cc-skin mc mc-dash">
  <div class="mc-events">
    <a class="btn small" href="/masterclass">Back to the Masterclass</a>
    <?php if ($finished): ?><a class="btn small" href="/masterclass/dashboard<?= $showAll ? '' : '?show=all' ?>"><?= $showAll ? 'Open ones only' : 'Include finished (' . (int) $finished . ')' ?></a><?php endif; ?>
  </div>
  <div class="cc-head">
    <div>
      <h1>Masterclass dashboard</h1>
      <p class="muted small"><?= $showAll ? 'Every Masterclass' : 'Every open Masterclass' ?> (<?= count($rows) ?>) on one page. Figures as of <?= e(date('D j M, g:ia')) ?>: refresh for the latest.
        Stripe payments tick themselves off, so this stays up to date on its own.</p>
    </div>
  </div>

<?php if (!$rows): ?>
  <section class="card"><p class="mc-empty">No open Masterclasses right now.</p></section>
<?php else: ?>
  <div class="cc-stats">
    <div class="cc-stat sun"><b><?= $taken ?>/<?= (int) $t['places'] ?></b><span>Places taken across <?= $plural(count($rows), 'day') ?></span></div>
    <div class="cc-stat go"><b><?= (int) $t['booked'] ?></b><span>Booked and paid</span></div>
    <div class="cc-stat"><b><?= (int) $t['held'] ?></b><span>Places held (<?= e(money($t['held_due'])) ?> to come)</span></div>
    <div class="cc-stat"><b><?= (int) $t['left'] ?></b><span>Places left</span></div>
    <div class="cc-stat go"><b><?= e(money($t['paid'])) ?></b><span>Total revenue paid in</span></div>
    <div class="cc-stat <?= $t['pot'] >= 0 ? 'go' : 'owe' ?>"><b><?= e(money($t['pot'])) ?></b><span>Bonus pot so far (after costs)</span></div>
  </div>

  <?php if ($unmatched): ?>
  <section class="card mc-alert">
    <div class="card-head"><h2>Stripe payments to match (<?= (int) array_sum($unmatched) ?>)</h2></div>
    <p class="small">Ops couldn't tell who these were for, so they aren't in the figures yet. Open the Masterclass to tick them off:
      <?php $links = [];
      foreach ($unmatched as $uid => $n) {
          $links[] = '<a href="/masterclass' . (isset($byId[$uid]) ? '?ev=' . (int) $uid : '') . '">' . e(isset($byId[$uid]) ? $short($byId[$uid]['date']) : 'no Masterclass yet') . ' (' . (int) $n . ')</a>';
      }
      echo implode(', ', $links); ?>.</p>
  </section>
  <?php endif; ?>

  <section class="card">
    <div class="card-head"><h2>By Masterclass</h2>
      <span class="small"><span class="mc-key mc-key-paid">Paid</span><span class="mc-key mc-key-held">Held</span><span class="mc-key">Left</span></span></div>
    <div class="table-wrap"><table class="list mc-dash-table">
      <thead><tr><th>Masterclass</th><th>Places taken</th><th class="num">Paid</th><th class="num">Held</th><th class="num">Left</th><th class="num">Hot leads</th>
        <th class="num">Not paid yet</th><th class="num">Paid in</th><th class="num">Held to come</th><th class="num">Bonus pot</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><a href="/masterclass?ev=<?= (int) $r['id'] ?>"><b><?= e($short($r['date'])) ?></b></a><?= $r['ev']['status'] !== 'open' ? ' <span class="cc-chip">finished</span>' : '' ?>
            <br><span class="small muted"><?= e(($r['coaches'] !== '' ? $r['coaches'] . ' · ' : '') . mc_price_text($r['price']) . ' · ' . $r['times']) ?></span></td>
          <td><?= $bar((int) $r['booked'], (int) $r['held'], (int) $r['places']) ?><span class="small"><b><?= (int) $r['booked'] + (int) $r['held'] ?>/<?= (int) $r['places'] ?></b><?= $r['late'] ? ' · <span class="mc-late-text">' . (int) $r['late'] . ' overdue</span>' : '' ?></span></td>
          <td class="num"><?= (int) $r['booked'] ?></td>
          <td class="num"><?= (int) $r['held'] ?></td>
          <td class="num"><?= (int) $r['left'] ?></td>
          <td class="num"><?= (int) $r['hot'] ?><?= $r['hot_due'] ? '<br><span class="small mc-late-text">' . (int) $r['hot_due'] . ' to call</span>' : '' ?></td>
          <td class="num"><?= (int) $r['waiting'] ?></td>
          <td class="num"><?= e(money($r['paid'])) ?></td>
          <td class="num"><?= e(money($r['held_due'])) ?></td>
          <td class="num<?= $r['pot'] < 0 ? ' mc-neg' : '' ?>"><?= e(money($r['pot'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <?php if (count($rows) > 1): ?>
      <tfoot><tr>
        <td>All <?= count($rows) ?></td>
        <td><?= $bar((int) $t['booked'], (int) $t['held'], (int) $t['places']) ?><span class="small"><?= $taken ?>/<?= (int) $t['places'] ?></span></td>
        <td class="num"><?= (int) $t['booked'] ?></td>
        <td class="num"><?= (int) $t['held'] ?></td>
        <td class="num"><?= (int) $t['left'] ?></td>
        <td class="num"><?= (int) $t['hot'] ?></td>
        <td class="num"><?= (int) $t['waiting'] ?></td>
        <td class="num"><?= e(money($t['paid'])) ?></td>
        <td class="num"><?= e(money($t['held_due'])) ?></td>
        <td class="num<?= $t['pot'] < 0 ? ' mc-neg' : '' ?>"><?= e(money($t['pot'])) ?></td>
      </tr></tfoot>
      <?php endif; ?>
    </table></div>
    <p class="small muted">Places taken = paid plus held. "Not paid yet" is everyone invited or picked who hasn't paid, held a place or become a hot lead (the reserve list and not interested are left out).</p>
  </section>

  <div class="mc-cols">
    <section class="card">
      <div class="card-head"><h2>Money</h2></div>
      <div class="table-wrap"><table class="list mc-dash-money">
        <tbody>
        <?php foreach ($methods as $k => $x): ?>
          <tr><td><?= e(MC_METHODS[$k] ?? 'Other') ?> <span class="small muted">(<?= e($plural((int) $x['n'], 'payment')) ?>)</span></td><td class="num"><?= e(money($x['amount'])) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$methods): ?><tr><td colspan="2" class="muted">Nothing paid in yet.</td></tr><?php endif; ?>
          <tr class="mc-dash-sum"><td><b>Total revenue paid in</b></td><td class="num"><b><?= e(money($t['paid'])) ?></b></td></tr>
          <tr><td>Venue</td><td class="num"><?= e($minus((float) $t['venue'])) ?></td></tr>
          <tr><td>Assistant coaches</td><td class="num"><?= e($minus((float) $t['assistant'])) ?></td></tr>
          <tr><td>Extras for each child booked</td><td class="num"><?= e($minus((float) $t['extras'])) ?></td></tr>
          <tr><td>Stripe fees <span class="small muted">(estimated)</span></td><td class="num"><?= e($minus((float) $t['fees'])) ?></td></tr>
          <tr class="mc-dash-sum"><td><b>Bonus pot so far</b></td><td class="num<?= $t['pot'] < 0 ? ' mc-neg' : '' ?>"><b><?= e(money($t['pot'])) ?></b></td></tr>
        </tbody>
      </table></div>
      <p class="small muted">If every held place pays: <b><?= e(money((float) $t['paid'] + (float) $t['held_due'])) ?></b> paid in.
        A full house on every day would bring in <?= e(money($t['full'])) ?>. Costs come from each Masterclass's Settings.</p>
    </section>

    <section class="card">
      <div class="card-head"><h2>Held places to chase (<?= count($chase) ?>)</h2></div>
      <?php if (!$chase): ?>
        <p class="mc-empty">No places held right now.</p>
      <?php else: ?>
        <p class="small muted">Promised to pay later. Overdue ones are at the top.<?= $t['hot'] ? ' There ' . ((int) $t['hot'] === 1 ? 'is ' : 'are ') . e($plural((int) $t['hot'], 'hot lead')) . ' too' . ($t['hot_due'] ? ', ' . (int) $t['hot_due'] . ' due a call back' : '') . '.' : '' ?></p>
        <div class="table-wrap"><table class="list mc-dash-chase">
          <thead><tr><th>Player</th><th>Day</th><th>Promised</th><th class="num">To pay</th></tr></thead>
          <tbody>
          <?php foreach ($chase as $c): $e = $c['e']; ?>
            <tr class="<?= e(mc_row_class($e)) ?>">
              <td><a href="/masterclass/p/<?= (int) $e['id'] ?>"><b><?= e($e['child_name']) ?></b></a><?= !empty($e['parent_name']) ? '<br><span class="small muted">' . e($e['parent_name']) . (!empty($e['phone']) ? ' · ' . e($e['phone']) : '') . '</span>' : '' ?></td>
              <td><?= e($short($c['date'])) ?></td>
              <td><?= $c['late'] ? '<span class="cc-chip mc-c-late">Overdue</span> ' : '' ?><?= e(mc_promise_text($e) ?: 'No date given') ?></td>
              <td class="num"><?= e(money($c['due'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </section>
  </div>

  <section class="card">
    <div class="card-head"><h2>Latest payments</h2></div>
    <?php if (!$recent): ?>
      <p class="mc-empty">No payments yet.</p>
    <?php else: ?>
      <div class="table-wrap"><table class="list mc-dash-recent">
        <thead><tr><th>When</th><th>Player</th><th>Day</th><th>How</th><th class="num">Amount</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $x): $e = $x['e']; ?>
          <tr>
            <td><?= e($paidWhen((string) $e['paid_at'])) ?></td>
            <td><a href="/masterclass/p/<?= (int) $e['id'] ?>"><?= e($e['child_name']) ?></a><?= !mc_paid($e) ? ' <span class="small muted">(part paid)</span>' : '' ?></td>
            <td><?= e($short($x['date'])) ?></td>
            <td><?= e(MC_METHODS[$e['pay_method'] ?? ''] ?? 'Other') ?></td>
            <td class="num"><?= e(money($e['paid_amount'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </section>
<?php endif; ?>
</div>
