<?php require __DIR__ . '/_tabs.php';
$labels = ['new_family' => ['New customer', 'good'], 'existing_family' => ['Existing customer', 'neutral'], 'error' => ['Error', 'bad'], 'ignored' => ['No contact details', 'warn'], 'received' => ['Waiting', 'warn']]; ?>
<h1>Meta leads</h1>

<section class="card stack">
  <p>
    <?= $connected ? '<span class="badge good">Connected</span> ' . e($pageName ?: $pageId) . ' <span class="muted small">since ' . e($connectedAt) . '</span>' : '<span class="badge warn">Not connected</span>' ?>
    · Last lead from Meta: <?= $lastHook ? e(date('j M Y H:i', strtotime($lastHook))) : '<span class="muted">none yet</span>' ?>
  </p>
  <?php if ($lastError): ?>
    <div class="flash bad"><?= e($lastError) ?>
      <form method="post" action="/admin/meta" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="clear_error"><button class="small">Clear</button></form></div>
  <?php endif; ?>
  <p class="small muted">Leads from Facebook and Instagram instant forms arrive here within seconds, just like website enquiries: a new family and child
    (or a note on an existing family), tagged <b>META</b>, with a task on the <a href="/tasks?board=<?= urlencode(WEB_ENQUIRY_BOARD) ?>"><?= e(WEB_ENQUIRY_BOARD) ?></a> board.
    A lead is never added twice.</p>

  <?php if ($connected): ?>
    <div class="row">
      <form method="post" action="/admin/meta" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="fetch">
        <label class="inline">Fetch leads from the last <input type="number" name="days" value="7" min="1" max="90" size="3"> days</label><button>Fetch now</button></form>
      <form method="post" action="/admin/meta"><?= csrf_field() ?><input type="hidden" name="action" value="connect"><button>Reconnect</button></form>
    </div>
    <p class="small muted">Fetch picks up anything the instant link missed (leads already in Ops are skipped).</p>
  <?php endif; ?>
</section>

<?php if (function_exists('meta_area_postcodes')): ?>
<section class="card stack">
  <h2>Out-of-area leads</h2>
  <p class="small muted">A Meta lead whose postcode isn't in these areas, or who answers that Goals Leeds is too far for them, is tagged <b>OUT OF AREA</b>,
    and the note and email say why. Leads with no postcode are left alone. Ranges like LS1-LS21 work, and an area on its own (e.g. LS) covers all of it.</p>
  <form method="post" action="/admin/meta" class="row"><?= csrf_field() ?><input type="hidden" name="action" value="area">
    <label class="grow">Postcode areas we cover<input name="areas" value="<?= e(meta_area_postcodes()) ?>" autocomplete="off"></label>
    <button>Save</button></form>
</section>
<?php endif; ?>

<details class="card" <?= $connected ? '' : 'open' ?>>
  <summary><b>Setup</b> (one-off, in Meta)</summary>
  <ol class="small stack">
    <li>Go to <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener">developers.facebook.com/apps</a> → <b>Create app</b>.
      Name it "Catalan Ops", choose <b>Other</b> then <b>Business</b>, and link it to the Catalan Soccer business portfolio.</li>
    <li>In the app, open <b>App settings → Basic</b>. Copy the <b>App ID</b> and the <b>App secret</b> into the boxes below.
      Set the Privacy policy URL to <code>https://catalansoccer.com/privacy-policy</code>, save, then switch the app to <b>Live</b>.</li>
    <li>Go to <a href="https://business.facebook.com/settings/system-users" target="_blank" rel="noopener">Business settings → Users → System users</a> → <b>Add</b> an Admin system user called "Ops".
      <b>Assign assets</b>: the Catalan Soccer <b>Page</b> (full control) and the <b>Catalan Ops app</b>.</li>
    <li>Click <b>Generate new token</b>, pick the Catalan Ops app, expiry <b>Never</b>, and tick:
      <code>leads_retrieval</code>, <code>pages_show_list</code>, <code>pages_read_engagement</code>, <code>pages_manage_metadata</code>, <code>pages_manage_ads</code>, <code>ads_management</code>.
      Paste the token below.</li>
    <li>Save, then press <b>Connect</b>. Ops sets up the webhook and links the Page itself.</li>
  </ol>
  <form method="post" action="/admin/meta" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="settings">
    <div class="row">
      <label class="grow">App ID<input name="app_id" value="<?= e($appId) ?>" autocomplete="off" inputmode="numeric"></label>
      <label class="grow">App secret<input name="app_secret" autocomplete="off" placeholder="<?= $hasSecret ? 'Saved. Paste a new one to replace it' : '' ?>"></label>
    </div>
    <label>System user access token<input name="user_token" autocomplete="off" placeholder="<?= $hasUserToken ? 'Saved. Paste a new one to replace it' : 'EAA…' ?>"></label>
    <label class="bk-short">Facebook Page ID <span class="muted small">(leave blank if the token only sees one Page)</span><input name="page_id" value="<?= e($pageId) ?>" autocomplete="off" inputmode="numeric"></label>
    <div class="row actions"><button class="primary">Save</button></div>
  </form>
  <?php if ($appId && $hasSecret && $hasUserToken && !$connected): ?>
    <form method="post" action="/admin/meta"><?= csrf_field() ?><input type="hidden" name="action" value="connect"><button class="primary">Connect</button></form>
  <?php endif; ?>
  <p class="small muted">For reference, the webhook Ops registers: <input readonly value="<?= e($callback) ?>" class="copy-field"> verify token <input readonly value="<?= e($verify) ?>" class="copy-field"></p>
  <p class="small muted">If leads still don't arrive: Meta Business Suite → Settings → Integrations → <b>Leads access</b> must allow the Catalan Ops app.</p>
  <?php if ($connected): ?>
    <form method="post" action="/admin/meta"><?= csrf_field() ?><input type="hidden" name="action" value="disconnect"><button class="small">Disconnect and remove the saved secret and token</button></form>
  <?php endif; ?>
</details>

<section class="card">
  <h2>Latest Meta leads</h2>
  <?php if (array_filter($rows, fn($r) => in_array($r['outcome'], ['error', 'received'], true))): ?>
    <form method="post" action="/admin/meta"><?= csrf_field() ?><input type="hidden" name="action" value="retry"><button class="primary">Retry the failed leads</button></form>
  <?php endif; ?>
  <div class="table-wrap"><table class="list">
    <thead><tr><th class="nowrap">Received</th><th>Name</th><th>Email</th><th>Form</th><th>Result</th><th>Family</th></tr></thead>
    <?php foreach ($rows as $r): [$l, $c] = $labels[$r['outcome']] ?? [$r['outcome'], 'neutral']; ?>
      <tr>
        <td class="nowrap"><?= fdate($r['received_at'], 'j M Y H:i') ?></td>
        <td><?= e((string) $r['parent_name']) ?></td>
        <td><?= e((string) $r['parent_email']) ?></td>
        <td><?= e((string) $r['lead_type']) ?></td>
        <td><span class="badge <?= $c ?>"><?= e($l) ?></span><?php if ($r['error']): ?> <span class="muted small"><?= e($r['error']) ?></span><?php endif; ?></td>
        <td><?php if ($r['family_id']): ?><a href="/families/<?= (int) $r['family_id'] ?>"><?= e($r['family'] ?? 'Open') ?></a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">No Meta leads yet.</td></tr><?php endif; ?>
  </table></div>
</section>
