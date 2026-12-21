<?php
/* Admin → Parent account payments (21 Dec 2026). Controller: controllers/portalpay.php */
$liveN = count(array_filter($preview, fn ($f) => $f['live']));
?>
<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Parent account payments</h1>
<p class="hint">Parents can pay one-off invoices (1-1s, kit and other invoices made in Ops) by card in their parent account, instead of being sent a payment link.
  Term fees are never payable there when they're collected by Direct Debit or a recurring card plan, so nobody pays twice. A class invoice only shows if it's set to be paid by card
  and the family isn't on Direct Debit. Invoices carried over from 6B never show. Payments are recorded on the invoice automatically, with a note on the family.</p>

<section class="card">
  <h2>Switch</h2>
  <p>Now: <b><?= e(['off' => 'Off', 'test' => 'Test families only', 'on' => 'On for everyone'][$mode] ?? $mode) ?></b><?= $mode === 'test' ? ' (' . count($test) . ' test famil' . (count($test) === 1 ? 'y' : 'ies') . ')' : '' ?>.</p>
  <?php if ($canEdit): ?>
  <form method="post" action="/admin/parent-account" class="stack"><?= csrf_field() ?>
    <label class="inline"><input type="radio" name="mode" value="off"<?= $mode === 'off' ? ' checked' : '' ?>> Off</label>
    <label class="inline"><input type="radio" name="mode" value="test"<?= $mode === 'test' ? ' checked' : '' ?>> Test families only</label>
    <label>Test families (CS numbers, separated by spaces or commas)<input name="test_cs" value="<?= e(implode(', ', array_map(fn ($t) => $t['legacy_id'] ? 'CS' . $t['legacy_id'] : '', $test))) ?>" placeholder="e.g. CS5157"></label>
    <label class="inline"><input type="radio" name="mode" value="on"<?= $mode === 'on' ? ' checked' : '' ?>> On for everyone</label>
    <button class="primary">Save</button>
  </form>
  <?php endif; ?>
</section>

<section class="card">
  <h2>What parents would see (<?= count($preview) ?> famil<?= count($preview) === 1 ? 'y' : 'ies' ?>, <?= money(array_sum(array_column($preview, 'total'))) ?>)</h2>
  <p class="small muted">Every family with something payable right now. Check it before switching on: anything here that's already been paid (cash, say) should be recorded first, or it'll show as owing.
    <?= $mode !== 'off' ? $liveN . ' of them can see it now.' : '' ?></p>
  <?php if (!$preview): ?><p class="good-text">Nothing to pay for anyone at the moment.</p><?php else: ?>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Family</th><th>What</th><th class="num">To pay</th><th>Sees it now</th></tr></thead>
    <tbody>
    <?php foreach ($preview as $f): ?>
      <tr><td><a href="/families/<?= (int) $f['id'] ?>"><?= e($f['name']) ?></a><br><span class="small muted"><?= $f['legacy_id'] ? 'CS' . (int) $f['legacy_id'] : '' ?><?= portal_family_email($f) === '' ? ' · no email, so they can\'t log in' : '' ?></span></td>
        <td class="small"><?php foreach ($f['items'] as $it): ?><div><a href="/invoices/<?= (int) $it['invoice_id'] ?>"><?= e($it['title']) ?></a> · <?= e($it['detail']) ?> · <?= money($it['owed']) ?></div><?php endforeach; ?></td>
        <td class="num"><?= money($f['total']) ?></td><td><?= $f['live'] ? 'Yes' : '' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Paid in the parent account</h2>
  <?php if (!$paid): ?><p class="small muted">None yet.</p><?php else: ?>
  <table class="list small"><thead><tr><th>When</th><th>Family</th><th>Invoice</th><th class="num">Amount</th></tr></thead><tbody>
    <?php foreach ($paid as $p): ?><tr><td><?= e(date('j M H:i', strtotime($p['paid_at']))) ?></td><td><a href="/families/<?= (int) $p['family_id'] ?>"><?= e((string) $p['family']) ?></a></td>
      <td><a href="/invoices/<?= (int) $p['invoice_id'] ?>">#<?= (int) $p['invoice_id'] ?></a></td><td class="num"><?= money($p['amount']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Emails with a link into the parent account</h2>
  <ul class="small">
    <li><b>Welcome</b> ("membership is live"): ticked by default when you press Finalise sale on Process sale.</li>
    <li><b>1-1 booked</b>: ticked by default when you book a 1-1. It only says "pay in your parent account" when payments are on for that family.</li>
  </ul>
  <p class="small muted">Each has a one-tap login link that works once, for <?= (int) PORTAL_LINK_HOURS ?> hours. Sent from bookings@ (replies go to inbox@), and each is saved on the family's notes.</p>
</section>
