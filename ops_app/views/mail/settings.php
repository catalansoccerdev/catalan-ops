<link rel="stylesheet" href="/assets/mail.css?v=<?= (int) @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . '/assets/mail.css') ?>">
<p class="crumbs"><a href="/mail">← Mail</a></p>
<h1>Mail settings</h1>

<section class="card">
  <div class="card-head"><h2>Mailboxes</h2></div>
  <p class="hint">Ops reads these mailboxes straight from the server, so no passwords are needed. Shared mailboxes can be opened by every Ops login; a personal mailbox only by its owner. Ops copies in the last 12 months of each folder; older mail can be found with “Search older mail”.</p>
  <?php foreach ($boxes as $b): $st = $b['stats']; ?>
    <details class="mx-boxset">
      <summary>
        <b><?= e($b['local']) ?>@<?= e(MX_DOMAIN) ?></b> · <?= e($b['label']) ?>
        <?= $b['shared'] ? '<span class="badge good">Shared</span>' : '<span class="badge blue">Personal: ' . e($b['owner_name'] ?: 'no owner yet') . '</span>' ?>
        <?= $b['active'] ? '' : '<span class="badge bad">Off</span>' ?>
        <span class="muted small"><?= number_format((int) ($st['msgs'] ?? 0)) ?> emails in <?= (int) ($st['folders'] ?? 0) ?> folders<?= (int) ($st['pending'] ?? 0) ? ' · still copying ' . (int) $st['pending'] . ' folder(s)' : '' ?><?= $st['scanned'] ? ' · checked ' . e(fdate($st['scanned'], 'j M H:i')) : '' ?></span>
      </summary>
      <form method="post" action="/mail/settings/box/<?= (int) $b['id'] ?>" class="stack"><?= csrf_field() ?>
        <?php if (Auth::isAdmin()): ?>
        <div class="row">
          <label>Name in Ops <input name="label" value="<?= e($b['label']) ?>"></label>
          <label>Who can open it
            <select name="shared"><option value="1" <?= $b['shared'] ? 'selected' : '' ?>>Everyone (shared)</option><option value="0" <?= $b['shared'] ? '' : 'selected' ?>>Only the owner (personal)</option></select></label>
          <label>Owner (personal mailboxes)
            <select name="owner_user_id"><option value="">Nobody</option>
              <?php foreach ($staff as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $b['owner_user_id'] === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
            </select></label>
          <label class="inline"><input type="checkbox" name="active" value="1" <?= $b['active'] ? 'checked' : '' ?>> Show in Ops</label>
        </div>
        <?php endif; ?>
        <label>Sender name (what customers see) <input name="from_name" value="<?= e((string) $b['from_name']) ?>" placeholder="Catalan Soccer"></label>
        <label>Signature (added to new emails and replies) <textarea name="signature" rows="6"><?= e((string) $b['signature']) ?></textarea></label>
        <button class="small primary">Save</button>
      </form>
    </details>
  <?php endforeach; ?>
  <?php if (Auth::isAdmin()): ?>
    <form method="post" action="/mail/settings/add" class="inline-form gap-top"><?= csrf_field() ?>
      <label>Add another mailbox <input name="local" placeholder="e.g. memberships" size="16"></label><span class="muted">@<?= e(MX_DOMAIN) ?></span>
      <button class="small">Add</button>
    </form>
  <?php endif; ?>
</section>

<section class="card" id="templates">
  <div class="card-head"><h2>Email templates</h2></div>
  <p class="hint">Pick these from “Insert a template” when writing an email. <code>{parent}</code> becomes the parent's first name, <code>{child}</code> the child's first name and <code>{cs}</code> their CS number (when the email is linked to a customer). The subject is used when writing a new email; replies keep their “Re:” subject. Fill in anything in [square brackets] before sending. The mailbox signature is added separately.</p>
  <?php foreach ($templates as $t): ?>
    <details class="mx-boxset">
      <summary><b><?= e($t['name']) ?></b> <span class="muted small"><?= e(mb_strimwidth((string) $t['body'], 0, 90, '…')) ?></span></summary>
      <form method="post" action="/mail/templates/<?= (int) $t['id'] ?>" class="stack"><?= csrf_field() ?>
        <div class="row"><label class="grow">Name <input name="name" value="<?= e($t['name']) ?>" required></label><label>Order <input name="sort" value="<?= (int) $t['sort'] ?>" size="3"></label></div>
        <label>Subject (optional) <input name="subject" value="<?= e((string) $t['subject']) ?>"></label>
        <label>Wording <textarea name="body" rows="9" required><?= e($t['body']) ?></textarea></label>
        <div class="actions"><button class="small primary">Save</button>
          <button class="small danger" name="delete" value="1" data-confirm="Delete this template?">Delete</button></div>
      </form>
    </details>
  <?php endforeach; ?>
  <details class="card add">
    <summary>Add a template</summary>
    <form method="post" action="/mail/templates" class="stack"><?= csrf_field() ?>
      <label>Name <input name="name" required></label>
      <label>Subject (optional) <input name="subject"></label>
      <label>Wording <textarea name="body" rows="8" required>Hi {parent},

</textarea></label>
      <button class="primary small">Add template</button>
    </form>
  </details>
</section>
