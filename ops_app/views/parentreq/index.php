<?php /* Parent requests (18 Dec 2026): leaving requests, offers taken and swaps from the parent account. */ ?>
<h1>Parent requests</h1>
<p class="muted">What parents send from their account. Nothing has changed in Ops for any of these: do the change the usual way, then mark the request done.</p>
<p>
  <a class="btn<?= $show === 'open' ? ' primary' : '' ?>" href="/parent-requests">Open (<?= (int) $open ?>)</a>
  <a class="btn<?= $show === 'done' ? ' primary' : '' ?>" href="/parent-requests?show=done">Done</a>
</p>
<section class="card">
  <?php if ($rows): ?>
    <table class="list">
      <thead><tr><th>Sent</th><th>Type</th><th>Child</th><th>Family</th><th>Reason</th><th>They asked for</th><?= $show === 'done' ? '<th>Outcome</th>' : '' ?></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="nowrap"><a href="/parent-requests/<?= (int) $r['id'] ?>"><?= e(fdate((string) $r['created_at'], 'j M, H:i')) ?></a></td>
          <td><?= preq_kind_badge($r) ?></td>
          <td><?= $r['child_id'] ? '<a href="/children/' . (int) $r['child_id'] . '">' . e(trim($r['first_name'] . ' ' . $r['last_name'])) . '</a>' : '' ?></td>
          <td><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family_name']) ?></a></td>
          <td><?= e(PREQ_REASONS[$r['reason']] ?? '') ?></td>
          <td><?= e(preq_what($r)) ?><?= $r['note'] !== '' ? ' <span class="small muted">“' . e($r['note']) . '”</span>' : '' ?></td>
          <?php if ($show === 'done'): ?><td><?= e(PREQ_OUTCOMES[$r['outcome']] ?? $r['outcome']) ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php else: ?>
    <p class="muted"><?= $show === 'open' ? 'Nothing waiting.' : 'None done yet.' ?></p>
  <?php endif; ?>
</section>
<section class="card">
  <h2>Why families leave <span class="small muted">last 90 days</span></h2>
  <?php if ($why): ?>
    <table class="list">
      <thead><tr><th>Reason</th><th class="num">Still leaving</th><th class="num">Took an offer</th><th class="num">Offer kept them</th></tr></thead>
      <tbody>
      <?php foreach ($why as $w): ?>
        <tr><td><?= e(PREQ_REASONS[$w['reason']] ?? $w['reason']) ?></td><td class="num"><?= (int) $w['leaving'] ?></td><td class="num"><?= (int) $w['offers'] ?></td><td class="num"><?= (int) $w['kept'] ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <p class="small muted">"Offer kept them" counts offers marked done as "Stayed (offer sorted)".</p>
  <?php else: ?>
    <p class="muted">No leaving requests yet.</p>
  <?php endif; ?>
</section>
