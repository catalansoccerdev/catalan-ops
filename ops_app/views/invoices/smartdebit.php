<p class="crumbs"><a href="/invoices">Invoices</a> · <a href="/invoices/bulk-pay">Bulk payments</a></p>
<h1>Smart Debit import</h1>
<?php if (!$plan): ?>
<p class="hint">After each Direct Debit run, download the payments list from Smart Debit and upload it here. Paid collections are recorded on each family's
  unpaid invoices (oldest first), and returned/unpaid ones are recorded as failed Direct Debits with a chase task. You'll see a preview before anything is saved,
  and anything already recorded (from 6B, a bulk payment or an earlier upload) isn't recorded twice.</p>
<form method="post" action="/invoices/smart-debit" enctype="multipart/form-data" class="card stack">
  <?= csrf_field() ?>
  <label>Smart Debit payments CSV<input type="file" name="csv" accept=".csv" required></label>
  <p class="small muted">In Access PaySuite: Reports &amp; Analytics → Disbursements → <b>View Report</b> → Search → the eye icon on the run → <b>Download CSV</b>. (The old Smart Debit "List Disbursement Payments" CSV still works.)</p>
  <div class="row actions"><button class="primary">Upload and preview</button></div>
</form>
<?php if ($recent): ?>
<section class="card">
  <h2>Previous imports</h2>
  <table class="list small">
    <?php foreach ($recent as $b): ?>
      <tr><td><a href="/invoices/batches/<?= (int) $b['id'] ?>"><?= e($b['note'] ?? '') ?></a></td><td><?= e(date('j M Y H:i', strtotime($b['created_at']))) ?> · <?= e($b['user_name'] ?? '') ?></td>
        <td class="num"><?= money($b['total']) ?> · <?= (int) $b['invoice_count'] ?> invoices</td><td><?= $b['undone_at'] && !str_ends_with((string) $b['note'], '(nothing new)') ? '<span class="badge">Undone</span>' : '' ?> <a class="small" href="/invoices/smart-debit/run/<?= (int) $b['id'] ?>">Review: to sort, still owing</a></td></tr>
    <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>
<?php else: $t = $plan['totals']; ?>
<p class="small muted"><?= e($filename) ?> · run due <?= $plan['due'] ? fdate($plan['due']) : '?' ?></p>
<div class="card dash-figures">
  <div><b><?= money($t['paid']) ?></b><span>collected in the file</span></div>
  <div><b class="good-text"><?= money($t['record']) ?></b><span>to record now</span></div>
  <div><b><?= money($t['already']) ?></b><span>already in Ops</span></div>
  <div><b class="<?= $t['unpaid'] > 0 ? 'bad-text' : '' ?>"><?= money($t['unpaid']) ?></b><span>returned unpaid</span></div>
  <?php if ($t['over'] > 0): ?><div><b class="warn-text"><?= money($t['over']) ?></b><span>more than is owed (not recorded)</span></div><?php endif; ?>
</div>

<form method="post" action="/invoices/smart-debit/confirm" class="card stack">
  <?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
  <p>Recording <b><?= money($t['record']) ?></b> as Direct Debit payments dated <?= $plan['due'] ? fdate(min($plan['due'], date('Y-m-d'))) : '' ?>,
    and <b><?= count(array_filter($plan['families'], fn($g) => $g['fail'])) ?></b> families as failed Direct Debits. It's saved as one batch you can undo.</p>
  <?php if ($plan['checks']): ?>
  <div class="card">
    <h3>Check these (<?= count($plan['checks']) ?>) — the CS Ref doesn't match the payer's name</h3>
    <p class="small muted">The ref may be mistyped in Smart Debit. Ops couldn't find the payer by name either, so these are <b>left out</b> unless you tick them
      (ticked = record against the family the ref points to). Otherwise record them by hand on the right family and fix the ref in Smart Debit.</p>
    <table class="list small">
      <?php foreach ($plan['checks'] as $c): ?>
        <tr><td><label class="inline"><input type="checkbox" name="include[]" value="<?= e($c['ref']) ?>"> <?= e($c['ref']) ?></label></td>
          <td>Payer <b><?= e(trim($c['first'] . ' ' . $c['last'])) ?></b></td>
          <td>Ref points to <a href="/families/<?= (int) $c['family']['id'] ?>" target="_blank"><?= e($c['family']['name']) ?></a></td>
          <td class="num"><?= money($c['amount']) ?> <?= $c['paid'] ? '' : '<span class="badge bad">Unpaid</span>' ?></td>
          <td><a href="/families?q=<?= e(rawurlencode($c['last'])) ?>" target="_blank">Find <?= e($c['last']) ?></a></td></tr>
      <?php endforeach; ?>
    </table>
  </div>
  <?php endif; ?>
  <div class="row actions"><button class="primary">Record these payments</button> <a class="btn" href="/invoices/smart-debit">Cancel</a></div>
</form>

<?php if ($plan['unmatched']): ?>
<section class="card">
  <h2>Couldn't match (<?= count($plan['unmatched']) ?>) — record these by hand</h2>
  <table class="list small">
    <?php foreach ($plan['unmatched'] as $l): ?>
      <tr><td><?= e($l['ref']) ?></td><td><?= e(trim($l['first'] . ' ' . $l['last'])) ?></td><td class="num"><?= money($l['amount']) ?></td>
        <td><?= $l['paid'] ? '<span class="badge good">Paid</span>' : '<span class="badge bad">Unpaid</span>' ?></td>
        <td><a href="/families?q=<?= e(rawurlencode($l['last'])) ?>">Find family</a></td></tr>
    <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>

<section class="card">
  <h2>Families (<?= count($plan['families']) ?>)</h2>
  <div class="table-wrap"><table class="list small">
    <thead><tr><th>Family</th><th>DD ref</th><th class="num">Collected</th><th>What Ops will do</th></tr></thead>
    <tbody>
    <?php foreach ($plan['families'] as $g): $f = $g['family']; ?>
      <tr class="<?= $g['unpaid'] > 0 ? 'missed' : '' ?>">
        <td><a href="/families/<?= (int) $f['id'] ?>"><?= e($f['name']) ?></a><?= $f['by'] === 'name' ? ' <span class="badge warn">matched by name</span>' : '' ?>
          <?= $f['by'] === 'corrected' ? '<div class="small warn-text">Ref in Smart Debit is wrong' . (!empty($f['ref_family']) ? ' (points to ' . e($f['ref_family']) . ')' : '') . ' — matched by the payer\'s name. Fix the ref in Smart Debit.</div>' : '' ?>
          <?= $f['by'] === 'check' ? ' <span class="badge bad">ticked to include</span>' : '' ?></td>
        <td class="nowrap"><?= e(implode(', ', array_column($g['lines'], 'ref'))) ?>
          <?php $payers = array_unique(array_map(fn($l) => trim($l['first'] . ' ' . $l['last']), $g['lines'])); $ok = true;
            foreach ($g['lines'] as $l) { if ($l['last'] !== '' && stripos($f['name'], $l['last']) === false) { $ok = false; } } ?>
          <div class="small <?= $ok ? 'muted' : 'warn-text' ?>"><?= e(implode(', ', $payers)) ?><?= $ok ? '' : ' — name differs, check' ?></div></td>
        <td class="num"><?= money($g['paid']) ?><?= $g['unpaid'] > 0 ? '<div class="bad-text">' . money($g['unpaid']) . ' unpaid</div>' : '' ?></td>
        <td>
          <?php foreach ($g['alloc'] as $a): ?><div>Pay <b><?= money($a['amount']) ?></b> on #<?= (int) $a['invoice']['id'] ?> <?= e($a['invoice']['what'] ?? '') ?></div><?php endforeach; ?>
          <?php if ($g['already'] > 0): ?><div class="muted"><?= money($g['already']) ?> already recorded</div><?php endif; ?>
          <?php if ($g['over'] > 0): ?><div class="warn-text"><?= money($g['over']) ?> more than they owe — not recorded, check their invoices</div><?php endif; ?>
          <?php foreach ($g['fail'] as $inv): ?><div class="bad-text">Failed DD on #<?= (int) $inv['id'] ?> <?= e($inv['what'] ?? '') ?></div><?php endforeach; ?>
          <?php if ($g['unpaid'] > 0 && !$g['fail']): ?><div class="warn-text">Unpaid, but no outstanding invoice in Ops to flag</div><?php endif; ?>
          <?php if (!$g['alloc'] && $g['already'] <= 0 && $g['over'] <= 0 && $g['unpaid'] <= 0): ?><span class="muted">Nothing to do</span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php endif; ?>
