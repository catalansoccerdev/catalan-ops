<?php
/** @var array $family */
/** @var array $records */
$pre = static fn($s) => '<div class="small" style="white-space:pre-wrap">' . e((string)$s) . '</div>';
?>
<p><a href="<?= e(url('/families/' . (int)$family['id'])) ?>">← Back to <?= e($family['name']) ?></a></p>
<h1>6B record · <?= e($family['name']) ?></h1>
<p class="small muted">Copied from 6B before it was switched off (23 Nov 2026). Read-only. 6B only showed the latest 50 notes for each parent.</p>

<?php if (!$records): ?>
  <section class="card"><p class="muted">No 6B record was found for this family.</p></section>
<?php endif; ?>

<?php foreach ($records as $r): $p = $r['page']; $l = $r['list']; ?>
<section class="card stack">
  <h2>CS<?= (int)$r['contact_id'] ?> · <?= e($p['name'] ?? ($l['name'] ?? '')) ?></h2>
  <table class="table">
    <tr><th>6B status</th><td><?= e($p['status'] ?? ($l['status'] ?? '')) ?></td></tr>
    <?php if (!empty($p['tags']) || !empty($l['tags'])): ?><tr><th>Tags</th><td><?= e($p['tags'] ?? $l['tags']) ?></td></tr><?php endif; ?>
    <?php if (!$l && !empty($p['toggles'])): ?>
      <?php foreach (['dd' => 'DD', 'card' => 'Card', 'type' => 'Type (OO / HT / AN)'] as $k => $label): ?><tr><th><?= e($label) ?></th><td><?= e($p['toggles'][$k] ?? '') ?></td></tr><?php endforeach; ?>
    <?php endif; ?>
    <?php if ($l): ?>
      <tr><th>DD</th><td><?= e($l['dd'] ?? '') ?></td></tr>
      <tr><th>Card</th><td><?= e($l['card'] ?? '') ?></td></tr>
      <tr><th>Type (OO / HT / AN)</th><td><?= e($l['type'] ?? '') ?></td></tr>
      <?php foreach (['schedule' => 'Schedule', 'tariff' => 'Tariff', 'callback' => 'Callback', 'call_outcome' => 'Call outcome', 'call_date' => 'Most recent call', 'calls' => 'Calls', 'start_date' => 'Start date', 'school' => 'Postcode / school', 'activity' => 'Last activity', 'invoice' => 'Invoice total', 'category' => 'Category'] as $k => $label): ?>
        <?php if (($l[$k] ?? '') !== ''): ?><tr><th><?= e($label) ?></th><td><?= e($l[$k]) ?></td></tr><?php endif; ?>
      <?php endforeach; ?>
      <tr><th>Privacy consent</th><td><?= !empty($l['consent']) ? 'Yes' : 'No' ?></td></tr>
    <?php endif; ?>
    <?php if (!empty($p['emails'])): ?><tr><th>Email</th><td><?= e(implode(', ', $p['emails'])) ?></td></tr><?php endif; ?>
    <?php if (!empty($p['phones'])): ?><tr><th>Phone</th><td><?= e(implode(', ', $p['phones'])) ?></td></tr><?php endif; ?>
    <?php foreach ((array)($p['more_info'] ?? []) as $row): ?>
      <tr><th><?= e((string)($row[0] ?? '')) ?></th><td><?= e(implode(' · ', array_slice((array)$row, 1))) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <?php if (!empty($p['details'])): ?>
    <details><summary>Everything on the 6B Details panel</summary><?= $pre($p['details']) ?></details>
  <?php endif; ?>
  <p class="small muted">Page copied <?= $r['page_at'] ? e(date('j M Y H:i', strtotime((string)$r['page_at']))) : '—' ?><?= $r['list_at'] ? ' · list row copied ' . e(date('j M Y H:i', strtotime((string)$r['list_at']))) : '' ?></p>
</section>

<?php if (!empty($p['notes'])): ?>
<section class="card stack">
  <h3>6B comms record (<?= count($p['notes']) ?>)</h3>
  <table class="table">
    <thead><tr><th>When</th><th>By</th><th>Note</th></tr></thead>
    <tbody>
    <?php foreach ($p['notes'] as $n): ?>
      <tr><td style="white-space:nowrap"><?= e($n['at'] ?? '') ?></td><td><?= e($n['by'] ?? '') ?></td>
          <td><?php if (($n['type'] ?? '') === 'task'): ?><b>Task<?= !empty($n['done']) ? ' (done)' : '' ?>:</b> <?php elseif (($n['type'] ?? '') === 'call'): ?><b>Call</b> <?php endif; ?><?= $pre($n['text'] ?? '') ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>

<?php if (!empty($p['invoices'])): ?>
<section class="card stack">
  <h3>6B invoices (<?= count($p['invoices']) ?>)</h3>
  <table class="table">
    <thead><tr><th>No.</th><th>Class</th><th>Amount</th><th>Date</th><th>Status</th><th>Payment 1</th><th>Payment 2</th></tr></thead>
    <tbody>
    <?php foreach ($p['invoices'] as $inv): $pp = (array)($inv['p'] ?? []); ?>
      <tr><td><?= e($inv['num'] ?? '') ?></td><td><?= e($inv['cls'] ?? '') ?></td><td><?= e($inv['amount'] ?? '') ?></td><td><?= e($inv['date'] ?? '') ?></td><td><?= e($inv['status'] ?? '') ?></td>
          <td><?= e(trim(($pp[0] ?? '') . ' ' . (($pp[1] ?? '') === '[No Date]' ? '' : ($pp[1] ?? '')) . ' ' . ($pp[2] ?? ''))) ?></td>
          <td><?= e(trim(($pp[3] ?? '') . ' ' . (($pp[4] ?? '') === '[No Date]' ? '' : ($pp[4] ?? '')) . ' ' . ($pp[5] ?? ''))) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>

<?php if (!empty($p['classes'])): ?>
<section class="card stack">
  <h3>6B classes (<?= count($p['classes']) ?>)</h3>
  <table class="table">
    <thead><tr><th>Class</th><th>Child</th></tr></thead>
    <tbody>
    <?php foreach ($p['classes'] as $c): ?><tr><td><?= e($c['name'] ?? '') ?></td><td><?= e($c['child'] ?? '') ?></td></tr><?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>

<?php foreach ($r['kids'] as $k): $kp = $k['page']; ?>
<section class="card stack">
  <h3>Child: <?= e($kp['name'] ?? ($k['row']['name'] ?? ($k['row']['row'] ?? ''))) ?></h3>
  <?php if (!empty($k['row']['row'])): ?><p class="small muted"><?= e($k['row']['row']) ?></p><?php endif; ?>
  <?php if (!empty($kp['details'])): ?><?= $pre($kp['details']) ?><?php endif; ?>
  <?php if (!empty($kp['notes'])): ?>
    <table class="table"><tbody>
    <?php foreach ($kp['notes'] as $n): ?><tr><td style="white-space:nowrap"><?= e($n['at'] ?? '') ?></td><td><?= e($n['by'] ?? '') ?></td><td><?= $pre($n['text'] ?? '') ?></td></tr><?php endforeach; ?>
    </tbody></table>
  <?php endif; ?>
  <?php if (!empty($k['attendance'])): ?>
    <h4>6B attendance</h4>
    <table class="table">
      <thead><tr><th>Class</th><th>Attended</th><th>Missed</th><th>Weeks (✔ attended · ✖ missed · – no register)</th></tr></thead>
      <tbody>
      <?php foreach ($k['attendance'] as $a): ?>
        <tr><td><?= e($a['class']) ?></td><td><?= e($a['attended']) ?></td><td><?= e($a['missed']) ?></td>
            <td style="white-space:nowrap"><?php foreach (str_split($a['marks']) as $i => $m): ?><span title="<?= e($a['dates'][$i] ?? '') ?>"><?= $m === 'Y' ? '✔' : ($m === 'N' ? '✖' : '–') ?></span><?php endforeach; ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
  <?php if (!$kp && empty($k['attendance'])): ?><p class="small muted">Child page not copied.</p><?php endif; ?>
</section>
<?php endforeach; ?>

<?php foreach (['swaps' => 'Swaps', 'quotes' => 'Quotes', 'costs' => 'Costs'] as $key => $label): ?>
  <?php if (!empty($p[$key])): ?><section class="card stack"><h3>6B <?= e($label) ?></h3><?= $pre($p[$key]) ?></section><?php endif; ?>
<?php endforeach; ?>

<?php $realFiles = array_filter((array)($p['files'] ?? []), fn($f) => !str_starts_with((string)($f['href'] ?? ''), '/change_document')); ?>
<?php if ($realFiles || $r['files']): ?>
<section class="card stack">
  <h3>6B files</h3>
  <ul>
    <?php foreach ($r['files'] as $f): ?>
      <li><a href="<?= e(url('/families/' . (int)$family['id'] . '/6b-file/' . (int)$f['id'])) ?>"><?= e($f['name'] ?: basename((string)$f['stored'])) ?></a> <span class="small muted">(<?= number_format(((int)$f['bytes']) / 1024) ?> KB)</span></li>
    <?php endforeach; ?>
    <?php if (!$r['files']): foreach ((array)$p['files'] as $f): if (str_starts_with((string)($f['href'] ?? ''), '/change_document')) { continue; } ?><li><?= e($f['name'] ?? '') ?> <span class="small muted">(not saved)</span></li><?php endforeach; endif; ?>
  </ul>
</section>
<?php endif; ?>
<?php endforeach; ?>
