<?php /** Family page → Comms: the family's emails. Needs $family, $rows. */ ?>
<section class="card mx-famcard">
  <div class="card-head"><h2>Emails</h2>
    <a class="btn small primary" href="/mail/compose?family=<?= (int) $family['id'] ?>">✎ Email this family</a></div>
  <?php if (!$rows): ?>
    <p class="muted">No emails matched to this family in the last 12 months. Emails are matched by the family's email address<?= $family['email'] ? ' (' . e($family['email']) . ')' : '' ?>.</p>
  <?php else: ?>
    <table class="list">
      <thead><tr><th>When</th><th></th><th>Email</th><th>Mailbox</th></tr></thead>
      <?php foreach ($rows as $r): ?>
        <tr class="<?= $r['seen'] ? '' : 'mx-unread' ?>">
          <td class="nowrap"><?= e(fdate($r['msg_date'], 'j M Y H:i')) ?></td>
          <td class="nowrap"><?= $r['outgoing'] ? '<span class="badge neutral">Sent</span>' : '<span class="badge blue">Received</span>' ?></td>
          <td><a href="/mail/m/<?= (int) $r['id'] ?>"><b><?= e($r['subject'] ?: '(no subject)') ?></b></a><?= $r['has_att'] ? ' 📎' : '' ?>
            <div class="muted small"><?= e(mb_strimwidth((string) $r['snippet'], 0, 140, '…')) ?></div></td>
          <td class="small"><?= e($r['box']) ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
</section>
