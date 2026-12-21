<?php
$prev = date('Y-m', strtotime("$month-01 -1 month"));
$next = date('Y-m', strtotime("$month-01 +1 month"));
$totPay = array_sum(array_map(fn($r) => (float) $r['pay'], $rows));
?>
<div class="card-head"><h1>Coach invoices</h1></div>
<?php require __DIR__ . '/_tabs.php'; ?>
<div class="week-nav">
  <a class="btn" href="/wages/invoices?m=<?= e($prev) ?>">&larr; <?= e(date('M', strtotime("$prev-01"))) ?></a>
  <h2><?= e(date('F Y', strtotime("$month-01"))) ?></h2>
  <a class="btn" href="/wages/invoices?m=<?= e($next) ?>"><?= e(date('M', strtotime("$next-01"))) ?> &rarr;</a>
</div>
<p class="muted">Each freelance coach's sessions and pay for the month from the rota (sessions they were off for aren't paid), against what they invoiced. Enter the invoice amount when it comes in; anything that doesn't match is flagged. Coaches can see the same figures under My shifts in the coach area.</p>
<section class="card">
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Coach</th><th class="num">Sessions</th><th class="num">Rota pay</th><th>Invoiced</th><th>Check</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $i = $inv[(int) $r['id']] ?? null; $diff = $i ? round((float) $i['amount'] - (float) $r['pay'], 2) : null; ?>
      <tr id="s<?= (int) $r['id'] ?>">
        <td><a href="/staff/<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a></td>
        <td class="num"><?= (int) $r['sessions'] ?> <span class="small muted">(<?= (int) $r['leads'] ?> lead)</span><?= (int) $r['off'] ? '<br><span class="small muted">' . (int) $r['off'] . ' off</span>' : '' ?></td>
        <td class="num"><?= e(money((float) $r['pay'])) ?><?= !empty($r['extras']) ? '<br><span class="small muted">incl. ' . e(money((float) $r['extras'])) . ' extras</span>' : '' ?><?= (int) $r['no_rate'] ? '<br><span class="badge bad">' . (int) $r['no_rate'] . ' no rate</span>' : '' ?></td>
        <td>
          <form method="post" action="/wages/invoices" class="inline-form"><?= csrf_field() ?>
            <input type="hidden" name="m" value="<?= e($month) ?>"><input type="hidden" name="staff_id" value="<?= (int) $r['id'] ?>">
            <input name="amount" inputmode="decimal" size="7" placeholder="£" value="<?= $i ? e(number_format((float) $i['amount'], 2, '.', '')) : '' ?>" aria-label="Invoice amount">
            <input name="ref" size="8" placeholder="Invoice no." value="<?= e($i['ref'] ?? '') ?>" aria-label="Invoice number">
            <button class="small">Save</button>
          </form>
        </td>
        <td><?php if (!$i): ?><span class="muted small">waiting</span>
          <?php elseif (abs($diff) < 0.005): ?><span class="badge good">Matches</span>
          <?php elseif (str_starts_with((string) ($i['note'] ?? ''), 'Created in the coach area')): /* 26 Nov 2026: coach made the PDF, then the rota changed */ ?>
            <span class="badge warn">Rota changed since the invoice was made</span><br>
            <span class="small"><?= $diff > 0 ? 'Over by ' : 'Under by ' ?><?= e(money(abs($diff))) ?> · made <?= e(trim(substr((string) $i['note'], strlen('Created in the coach area')))) ?>.
            Ask <?= e(strtok((string) $r['name'], ' ')) ?> to download it again from My shifts.</span>
          <?php else: ?><span class="badge bad"><?= $diff > 0 ? 'Over by ' : 'Under by ' ?><?= e(money(abs($diff))) ?></span><?php endif; ?></td>
        <td><a class="small" href="/wages/invoices?m=<?= e($month) ?>&amp;staff=<?= (int) $r['id'] ?>#detail">Sessions</a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">No freelance sessions on the rota this month.</td></tr><?php endif; ?>
    </tbody>
    <?php if ($rows): ?><tfoot><tr><th>Total</th><th></th><th class="num"><?= e(money($totPay)) ?></th><th class="num"><?= e(money(array_sum(array_map(fn($i) => (float) $i['amount'], $inv)))) ?> invoiced</th><th colspan="2"></th></tr></tfoot><?php endif; ?>
  </table></div>
</section>
<?php if ($detail): ?>
<section class="card" id="detail">
  <h2>Sessions on the rota</h2>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Date</th><th>Class</th><th>Role</th><th class="num">Pay</th><th></th></tr></thead>
    <tbody><?php foreach ($shifts as $s): ?>
      <tr class="<?= $s['status'] === 'absent' ? 'muted' : '' ?>"><td><?= e(fdate($s['shift_date'], 'D j M')) ?> <?= e(time_label($s['start_time'])) ?></td>
        <td><?= e($s['class_name'] ?? ('Pitch ' . $s['pitch'])) ?></td><td><?= $s['role'] === 'lead' ? 'Lead' : 'Assistant' ?></td>
        <td class="num"><?= $s['status'] === 'absent' ? 'off' : ($s['rate'] === null ? '<span class="badge bad">no rate</span>' : e(money((float) $s['rate']))) ?></td>
        <td class="small muted"><?= e((string) $s['note']) ?></td></tr>
    <?php endforeach; ?>
    <?php foreach ($extrasDetail ?? [] as $x): ?>
      <tr><td><?= e(fdate($x['paid_for'], 'D j M')) ?></td><td colspan="2"><b><?= e(STAFF_EXTRA_KINDS[$x['kind']] ?? 'Other') ?></b><?= $x['description'] ? ' · ' . e($x['description']) : '' ?></td><td class="num"><?= e(money((float) $x['amount'])) ?></td><td class="small muted">extra payment</td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</section>
<?php endif; ?>
