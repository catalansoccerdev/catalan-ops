<?php
/* End-of-day camp cash-up (21 Dec 2026). Controller: controllers/campcashup.php. Live sums: /assets/cashup.js. */
$m2 = fn ($v) => money(round((float) $v, 2));
$g = $exp['groups'];
$prevD = date('Y-m-d', strtotime($day . (date('N', strtotime($day)) == 1 ? ' -3 days' : ' -1 day')));
$nextD = date('Y-m-d', strtotime($day . (date('N', strtotime($day)) == 5 ? ' +3 days' : ' +1 day')));
$diffWords = function (float $d): string {
    if (abs($d) < 0.01) {
        return 'matches';
    }
    return $d > 0 ? money($d) . ' over' : money(-$d) . ' short';
};
// What to put in the boxes: a refused sign-off's entries, else the saved cash-up, else last time's float
$val = function (string $k, $fallback = '') use ($draft) {
    return $draft !== null ? (string) ($draft[$k] ?? '') : (string) $fallback;
};
$till = [];
foreach ([1, 2] as $t) {
    $s = null;
    foreach (($saved['tills'] ?? []) as $x) {
        if ((int) $x['till'] === $t) { $s = $x; }
    }
    $last = null;
    foreach ($lastTills as $x) {
        if ((int) $x['till'] === $t) { $last = $x; }
    }
    $till[$t] = [
        'float' => $val("till{$t}_float", $s ? number_format((float) $s['float'], 2, '.', '') : ($last ? number_format((float) $last['float'], 2, '.', '') : '')),
        'counted' => $val("till{$t}_counted", $s ? number_format((float) $s['counted'], 2, '.', '') : ''),
    ];
}
$rn = $val('card_receipts_n', $saved && $saved['card_receipts_n'] !== null ? (string) (int) $saved['card_receipts_n'] : '');
$rt = $val('card_receipts_total', $saved && $saved['card_receipts_total'] !== null ? number_format((float) $saved['card_receipts_total'], 2, '.', '') : '');
$note = $val('note', $saved['note'] ?? '');
$changed = $saved && (abs($exp['cash'] - (float) $saved['cash_expected']) >= 0.01 || abs($exp['card'] - (float) $saved['card_expected']) >= 0.01);
$rowsTable = function (array $rows, string $empty) {
    if (!$rows) {
        return '<p class="small muted">' . e($empty) . '</p>';
    }
    $h = '<div class="table-wrap"><table class="list"><thead><tr><th>Time</th><th>Family</th><th>For</th><th>Taken by</th><th class="num">Amount</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr><td>' . e(date('H:i', strtotime($r['at']))) . '</td><td>' . ($r['family_id'] ? '<a href="/families/' . (int) $r['family_id'] . '/camps">' . e((string) $r['family']) . '</a>' : '—')
            . '</td><td class="small">' . e($r['what']) . '</td><td class="small">' . e((string) $r['who']) . '</td><td class="num">' . e(money($r['amount'])) . '</td></tr>';
    }
    return $h . '</tbody></table></div>';
};
$cuV = fn ($p) => (int) @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . $p);
?>
<script src="/assets/cashup.js?v=<?= $cuV('/assets/cashup.js') ?>" defer></script>
<div class="cc cc-page">
<p class="cc-crumbs"><a href="/camps">Camps</a><?= $camp ? ' · <a href="/camps/' . (int) $camp['id'] . '">' . e($camp['title']) . '</a>' : '' ?> · <a href="/camps/register?day=<?= e($day) ?>">Register</a></p>
<div class="cc-head">
  <h1 class="cc-title">Cash-up · <?= e(fdate($day, 'D j M')) ?></h1>
  <div class="cc-head-actions">
    <nav class="cc-daynav" aria-label="Day">
      <a href="/camps/cashup?day=<?= e($prevD) ?>">&larr; <?= e(fdate($prevD, 'D j')) ?></a>
      <a href="/camps/cashup?day=<?= e(date('Y-m-d')) ?>"<?= $day === date('Y-m-d') ? ' class="now"' : '' ?>>Today</a>
      <a href="/camps/cashup?day=<?= e($nextD) ?>"><?= e(fdate($nextD, 'D j')) ?> &rarr;</a>
    </nav>
    <a class="cc-btn" href="/camps/register?day=<?= e($day) ?>">Back to register</a>
  </div>
</div>

<?php if ($saved && $saved['signed_at']):
    $cd = round(((float) $saved['counted_total'] - (float) $saved['float_total']) - (float) $saved['cash_expected'], 2);
    $kd = $saved['card_receipts_total'] !== null ? round((float) $saved['card_receipts_total'] - (float) $saved['card_expected'], 2) : null; ?>
  <section class="card">
    <p><b>Signed off</b> by <?= e((string) ($saved['signed_name'] ?? 'someone')) ?> at <?= e(date('H:i \o\n D j M', strtotime($saved['signed_at']))) ?>.
      Cash <?= e($m2((float) $saved['counted_total'] - (float) $saved['float_total'])) ?> (<span class="<?= abs($cd) < 0.01 ? 'good-text' : 'bad-text' ?>"><?= e($diffWords($cd)) ?></span>)<?php if ($kd !== null): ?>,
      card <?= e($m2($saved['card_receipts_total'])) ?> (<span class="<?= abs($kd) < 0.01 ? 'good-text' : 'bad-text' ?>"><?= e($diffWords($kd)) ?></span>)<?php endif; ?>.
      <?= $saved['note'] ? '<br><span class="small">Note: ' . e($saved['note']) . '</span>' : '' ?></p>
    <?php if ($changed): ?><p class="warn-text">Payments for this day have changed since it was signed off (Ops now expects <?= e($m2($exp['cash'])) ?> cash and <?= e($m2($exp['card'])) ?> card). Check the lists below and sign off again.</p><?php endif; ?>
    <p class="small muted">To correct it, change the numbers below and sign off again. The first version stays in the audit log.</p>
  </section>
<?php endif; ?>

<form method="post" action="/camps/cashup" id="cashup" data-cash-expected="<?= e(number_format($exp['cash'], 2, '.', '')) ?>" data-card-expected="<?= e(number_format($exp['card'], 2, '.', '')) ?>" data-card-n="<?= (int) $exp['card_n'] ?>">
<?= csrf_field() ?>
<input type="hidden" name="day" value="<?= e($day) ?>">
<div class="grid2">
  <section class="card">
    <h2>Cash</h2>
    <p>Ops expects <b><?= e($m2($exp['cash'])) ?></b> in cash taken today
      <span class="small muted">(<?= (int) $g['cash']['n'] ?> payment<?= $g['cash']['n'] === 1 ? '' : 's' ?><?= $g['refund']['n'] ? ', less ' . e($m2($g['refund']['total'])) . ' handed back' : '' ?>)</span>.</p>
    <p class="small muted">Money taken today, whatever days it was for: a Monday payment for the whole week is Monday's cash. Count everything in the till, float included, then put the float you started with (the £5 notes and change) in its own box.</p>
    <?php foreach ([1, 2] as $t): ?>
      <fieldset class="stack" data-till="<?= $t ?>">
        <legend><b>Till <?= $t ?></b><?= $t === 2 ? ' <span class="small muted">(leave empty if only one till)</span>' : '' ?></legend>
        <label>Float you started with (£)<input name="till<?= $t ?>_float" inputmode="decimal" value="<?= e($till[$t]['float']) ?>" placeholder="about 25.00" data-float></label>
        <label>Counted in the till now, float included (£)<input name="till<?= $t ?>_counted" inputmode="decimal" value="<?= e($till[$t]['counted']) ?>" placeholder="0.00" data-counted></label>
        <details class="add"><summary>Count it by notes and coins</summary>
          <div class="cu-notes">
            <?php foreach (['50' => '£50', '20' => '£20', '10' => '£10', '5' => '£5'] as $n => $l): ?>
              <label class="inline"><?= $l ?> ×<input class="short" type="number" min="0" step="1" inputmode="numeric" data-note="<?= $n ?>" aria-label="Number of <?= $l ?> notes in till <?= $t ?>"></label>
            <?php endforeach; ?>
            <label class="inline">Coins £<input class="short" inputmode="decimal" data-coins aria-label="Coins in till <?= $t ?>"></label>
          </div>
          <p class="small muted">Fills in the till's count as you type.</p>
        </details>
      </fieldset>
    <?php endforeach; ?>
    <p class="cu-result" data-cash-result aria-live="polite"></p>
  </section>

  <section class="card">
    <h2>Card</h2>
    <p>Ops expects <b><?= (int) $exp['card_n'] ?> card payment<?= $exp['card_n'] === 1 ? '' : 's' ?></b> for <b><?= e($m2($exp['card'])) ?></b> on the card machine today.</p>
    <p class="small muted">From the card machine's end-of-day report, or count the receipts. Online payments in the parent account aren't on the machine, so they're not in this number.</p>
    <div class="stack">
      <label>Card machine receipts (how many)<input name="card_receipts_n" type="number" min="0" step="1" inputmode="numeric" value="<?= e($rn) ?>" data-card-count></label>
      <label>Card machine total (£)<input name="card_receipts_total" inputmode="decimal" value="<?= e($rt) ?>" placeholder="0.00" data-card-total></label>
    </div>
    <p class="cu-result" data-card-result aria-live="polite"></p>
    <h3>Not in the tills or on the machine</h3>
    <ul class="small">
      <li>Paid online in the parent account: <?= e($m2($g['online']['total'])) ?> (<?= (int) $g['online']['n'] ?>)</li>
      <li>Childcare vouchers: <?= e($m2($g['ccv']['total'])) ?> (<?= (int) $g['ccv']['n'] ?>)</li>
      <li>Paid from a camp account balance: <?= e($m2($g['account']['total'])) ?> (<?= (int) $g['account']['n'] ?>)</li>
    </ul>
  </section>
</div>

<section class="card">
  <label>Note <span class="small muted">(needed if anything doesn't match: say why, e.g. "£5 change given twice")</span><textarea name="note" rows="2" maxlength="1000"><?= e($note) ?></textarea></label>
  <button type="submit"><?= $saved && $saved['signed_at'] ? 'Sign off again' : 'Sign off the cash-up' ?></button>
</section>
</form>

<section class="card">
  <h2>The payments behind these numbers</h2>
  <p class="small muted">Tap a family to open their camp page. If something's out, it's usually a payment ticked with the wrong method or one that wasn't put through.</p>
  <details class="add"<?= $g['cash']['n'] ? ' open' : '' ?>><summary>Cash: <?= (int) $g['cash']['n'] ?> payment<?= $g['cash']['n'] === 1 ? '' : 's' ?>, <?= e($m2($g['cash']['total'])) ?></summary>
    <?= $rowsTable($g['cash']['rows'], 'No cash taken today.') ?></details>
  <?php if ($g['refund']['n']): ?>
  <details class="add" open><summary>Cash handed back from a camp account: <?= e($m2($g['refund']['total'])) ?></summary>
    <?= $rowsTable($g['refund']['rows'], '') ?></details>
  <?php endif; ?>
  <details class="add"<?= $g['card']['n'] ? ' open' : '' ?>><summary>Card machine: <?= (int) $g['card']['n'] ?> payment<?= $g['card']['n'] === 1 ? '' : 's' ?>, <?= e($m2($g['card']['total'])) ?></summary>
    <?= $rowsTable($g['card']['rows'], 'No card payments on the machine today.') ?></details>
  <?php foreach (['online' => 'Online in the parent account', 'ccv' => 'Childcare vouchers', 'account' => 'From a camp account balance'] as $k => $l): if (!$g[$k]['n']) { continue; } ?>
  <details class="add"><summary><?= e($l) ?>: <?= (int) $g[$k]['n'] ?>, <?= e($m2($g[$k]['total'])) ?></summary>
    <?= $rowsTable($g[$k]['rows'], '') ?></details>
  <?php endforeach; ?>
</section>

<section class="card">
  <h2>This week</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Day</th><th class="num">Cash expected</th><th class="num">Cash counted</th><th></th><th class="num">Card expected</th><th class="num">Card machine</th><th></th><th>Signed off</th></tr></thead>
    <tbody>
    <?php foreach ($week['days'] as $d => $w): $e2 = $w['expected']; $s2 = $w['saved'];
        $taken = $s2 ? (float) $s2['counted_total'] - (float) $s2['float_total'] : null;
        $cd2 = $s2 ? round($taken - $e2['cash'], 2) : null; // against what Ops has now, so a payment added after sign-off shows up
        $kd2 = $s2 && $s2['card_receipts_total'] !== null ? round((float) $s2['card_receipts_total'] - $e2['card'], 2) : null; ?>
      <tr<?= $d === $day ? ' class="now"' : '' ?>>
        <td><a href="/camps/cashup?day=<?= e($d) ?>"><?= e(fdate($d, 'D j M')) ?></a></td>
        <td class="num"><?= $w['has_money'] || $s2 ? e($m2($e2['cash'])) : '—' ?></td>
        <td class="num"><?= $taken !== null ? e($m2($taken)) : '' ?></td>
        <td class="small <?= $cd2 === null ? '' : (abs($cd2) < 0.01 ? 'good-text' : 'bad-text') ?>"><?= $cd2 === null ? '' : e($diffWords($cd2)) ?></td>
        <td class="num"><?= $w['has_money'] || $s2 ? e($m2($e2['card'])) : '—' ?></td>
        <td class="num"><?= $s2 && $s2['card_receipts_total'] !== null ? e($m2($s2['card_receipts_total'])) : '' ?></td>
        <td class="small <?= $kd2 === null ? '' : (abs($kd2) < 0.01 ? 'good-text' : 'bad-text') ?>"><?= $kd2 === null ? '' : e($diffWords($kd2)) ?></td>
        <td class="small"><?= $s2 && $s2['signed_at'] ? e((string) ($s2['signed_name'] ?? '')) . ' ' . e(date('H:i', strtotime($s2['signed_at']))) : ($w['has_money'] ? '<span class="warn-text">Not yet</span>' : '') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th>Cash to bank</th><th></th><th class="num"><?= e($m2($week['bank']['cash'])) ?></th><th></th><th>Card</th><th class="num"><?= e($m2($week['bank']['card'])) ?></th><th></th>
      <th class="small"><?= (int) $week['bank']['signed'] ?> of <?= (int) max($week['bank']['with_money'], $week['bank']['signed']) ?> days signed off</th></tr></tfoot>
  </table></div>
  <p class="small muted">Cash to bank is what was counted less the float, for the days signed off. The float stays in the tills for the next day.</p>
</section>
</div>
