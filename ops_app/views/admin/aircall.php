<p class="crumbs"><a href="/calls">Calls</a></p>
<h1>Aircall</h1>

<section class="card stack">
  <h2>Status</h2>
  <p><?= $hasToken ? '<span class="badge good">Connected</span>' : ($pairing ? '<span class="badge warn">Waiting for a call to pair</span>' : '<span class="badge bad">Not connected</span>') ?>
    · <?= (int) ($stats['n'] ?? 0) ?> calls received<?= !empty($stats['last']) ? ', last ' . e(date('j M H:i', strtotime($stats['last']))) : '' ?></p>
</section>

<section class="card stack">
  <h2>Set up in Aircall</h2>
  <ol class="small">
    <li>In the Aircall dashboard go to <b>Integrations &amp; API</b> → <b>Webhook</b> → <b>Install</b>.</li>
    <li>Give it a name (e.g. <i>Ops</i>) and paste this URL:<br><input readonly value="<?= e($url) ?>" style="width:100%;max-width:32rem"></li>
    <li>Tick the <b>call</b> events (at least call.created, call.answered, call.ended, call.tagged, call.commented, call.voicemail_left) and save.</li>
    <li>Aircall then shows a <b>token</b>. Paste it below. Or press <b>Pair automatically</b> and make one test call within 30 minutes.</li>
  </ol>
  <form method="post" action="/admin/aircall" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="token">
    <label class="grow">Webhook token<input name="token" autocomplete="off" placeholder="Paste the token from Aircall"></label>
    <div class="actions"><button class="primary">Save token</button></div></form>
  <div class="row">
    <form method="post" action="/admin/aircall"><?= csrf_field() ?><input type="hidden" name="action" value="pair"><button>Pair automatically</button></form>
    <?php if ($hasToken): ?><form method="post" action="/admin/aircall"><?= csrf_field() ?><input type="hidden" name="action" value="disconnect"><button class="danger">Disconnect</button></form><?php endif; ?>
  </div>
  <p class="small muted">Each person's Aircall login email must match their Ops login email for calls to be credited to them.
    Aircall tags named like an Ops outcome (Connected, Converted, Hot Lead, Failed, Dodged, Left message) set the outcome in Ops.</p>
</section>

<?php if ($unmatchedUsers): ?>
<section class="card">
  <h2>Aircall users not matched to an Ops login</h2>
  <table class="list small"><?php foreach ($unmatchedUsers as $u): ?><tr><td><?= e($u['agent_name'] ?? '') ?></td><td><?= e($u['agent_email']) ?></td><td class="num"><?= (int) $u['n'] ?> calls</td>
    <td><form method="post" action="/admin/aircall" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="link"><input type="hidden" name="agent_email" value="<?= e($u['agent_email']) ?>">
      <select name="user_id"><option value="">Credit to…</option><?php foreach ($opsUsers as $o): ?><option value="<?= (int) $o['id'] ?>"><?= e($o['name']) ?></option><?php endforeach; ?></select><button class="small">Link</button></form></td></tr><?php endforeach; ?></table>
  <p class="small muted">Link each one to the right Ops user (their past and future calls are credited), or make the emails match.</p>
</section>
<?php endif; ?>

<section class="card">
  <h2>Recent messages from Aircall</h2>
  <table class="list small">
    <thead><tr><th>Received</th><th>Event</th><th>Call</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($events as $ev): ?>
      <tr><td class="nowrap"><?= e(date('j M H:i:s', strtotime($ev['received_at']))) ?></td><td><?= e($ev['event'] ?? '') ?></td><td><?= e((string) ($ev['aircall_id'] ?? '')) ?></td>
        <td><?= $ev['ok'] ? '<span class="badge good">OK</span>' : '<span class="badge bad">Rejected</span>' ?> <?= e($ev['note'] ?? '') ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$events): ?><tr><td colspan="4" class="muted">Nothing received yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</section>
