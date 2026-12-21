<?php
/* One Masterclass player. Needs $e, $templates, $sent, $tl, $stage, $sends, $payments, $link, $age. */
$paid = mc_paid($e);
$wa = 'Hi ' . mc_first($e['parent_name'] ?? '', 'there') . ', ' . strtok((string) $e['child_name'], ' ') . ' has been picked for the Catalan Masterclass on '
    . fdate(mc_setting('event_date'), 'l j F') . ' (' . mc_setting('times') . ', ' . mc_price_text((float) $e['price']) . '). Book the place here: ' . $link;
$phone = preg_replace('/\D+/', '', (string) ($e['phone'] ?? ''));
$waPhone = str_starts_with($phone, '0') ? '44' . substr($phone, 1) : $phone;
?>
<link rel="stylesheet" href="/assets/masterclass.css?v=5">
<div class="cc cc-page cc-skin mc">
  <p class="crumbs"><a href="<?= e(mc_url('players')) ?>"><?= e(mc_event_label(mc_event())) ?></a> › <?= e($e['child_name']) ?></p>
  <div class="cc-head">
    <div>
      <h1><?= e($e['child_name']) ?></h1>
      <p class="muted small"><?= $age !== null ? (int) $age . ' on the day · ' : '' ?><?= e($e['class_name'] ?? '') ?><?= $e['picked_by'] ? ' · picked by ' . e($e['picked_by']) : '' ?>
        <?php if ($e['family_id']): ?> · <a href="/families/<?= (int) $e['family_id'] ?>"><?= e($e['family_name'] ?? 'Family record') ?></a><?php endif; ?></p>
    </div>
    <div class="cc-head-actions">
      <span class="cc-chip <?= e($stage[1]) ?>"><?= e($stage[0]) ?></span>
      <a class="btn small" href="/masterclass/p/<?= (int) $e['id'] ?>/invoice"><?= e(mc_invoice_no($e)) ?> invoice</a>
    </div>
  </div>

  <div class="mc-cols">
    <section class="card">
      <div class="card-head"><h2>Emails</h2></div>
      <ol class="mc-steps">
        <?php foreach ($templates as $t): $s = $sent[(int) $t['id']] ?? null; $isNext = $tl['next'] && (int) $tl['next']['id'] === (int) $t['id']; $fits = mc_fits($t, $e); ?>
          <li class="<?= $s ? 'done' : ($isNext ? ($tl['due'] ? 'due' : 'next') : '') ?><?= (int) $t['active'] === 1 ? '' : ' mc-out' ?>">
            <div class="mc-step-main">
              <b><?= $s ? '✓ ' : '' ?><?= e($t['name']) ?></b>
              <span class="small muted"><?php if ($s): ?>Sent <?= e(fdate($s['sent_at'], 'D j M, g:ia')) ?><?php else: ?><?= e(MC_AUDIENCES[$t['audience']] ?? '') ?><?= $t['planned_on'] ? ' · planned ' . e(fdate($t['planned_on'], 'D j M')) : '' ?><?= $isNext ? ' · next' : '' ?><?php endif; ?></span>
            </div>
            <a class="btn small <?= $isNext && $tl['due'] ? 'primary' : '' ?>" href="/masterclass/send?e=<?= (int) $e['id'] ?>&amp;t=<?= (int) $t['id'] ?>"><?= $s ? 'Send again' : ($fits ? 'Preview & send' : 'Preview') ?></a>
          </li>
        <?php endforeach; ?>
      </ol>
    </section>

    <section class="card">
      <div class="card-head"><h2>Payment</h2></div>
      <?php if ($paid): ?>
        <p><span class="cc-chip paid">Paid <?= money($e['paid_amount']) ?></span> <?= e(MC_METHODS[$e['pay_method']] ?? '') ?> · <?= e(fdate($e['paid_at'], 'D j M Y')) ?></p>
        <form method="post" action="/masterclass/p/<?= (int) $e['id'] ?>/unpay" class="row"><?= csrf_field() ?><button class="small danger">Remove the payment tick</button></form>
      <?php else: ?>
        <p><?= (float) $e['paid_amount'] > 0 ? '<span class="cc-chip late">Part paid ' . money($e['paid_amount']) . '</span> of ' : '' ?><b><?= money($e['price']) ?></b> due<?= mc_setting('deadline') ? ' by ' . e(mc_setting('deadline')) : '' ?>.
          Stripe payments tick themselves off.</p>
        <form method="post" action="/masterclass/p/<?= (int) $e['id'] ?>/pay" class="cc-form stack"><?= csrf_field() ?>
          <div class="row">
            <label>Amount (£)<input name="amount" inputmode="decimal" value="<?= e(number_format((float) $e['price'], 2, '.', '')) ?>" size="6"></label>
            <label>How<select name="method"><?php foreach (MC_METHODS as $k => $l): ?><option value="<?= $k ?>"<?= $k === 'bank' ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
            <label>Paid on<input type="date" name="paid_on" value="<?= date('Y-m-d') ?>"></label>
            <button class="primary small">Tick off as paid</button>
          </div>
        </form>
        <div class="mc-hold">
          <h3>Not paying today?</h3>
          <?php if (in_array($e['status'], ['held', 'hot', 'declined'], true)): ?><p><span class="cc-chip <?= e($stage[1]) ?>"><?= e($stage[0]) ?></span></p><?php endif; ?>
          <form method="post" action="/masterclass/p/<?= (int) $e['id'] ?>/mark" class="cc-form stack"><?= csrf_field() ?><input type="hidden" name="to" value="held">
            <div class="row">
              <label>Paying on<input type="date" name="promise_on" value="<?= $e['status'] === 'held' ? e((string) ($e['promise_on'] ?? '')) : '' ?>"></label>
              <label>How<select name="promise_how"><?php $how = $e['status'] === 'held' && $e['promise_how'] ? $e['promise_how'] : 'cash';
                foreach (MC_METHODS as $k => $l): ?><option value="<?= $k ?>"<?= $k === $how ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
              <button class="small primary"><?= $e['status'] === 'held' ? 'Update the held place' : 'Hold the place' ?></button>
            </div>
            <span class="small muted">They've promised to pay (e.g. cash on Monday): it takes a place and the "not paid yet" reminders skip them.</span>
          </form>
          <form method="post" action="/masterclass/p/<?= (int) $e['id'] ?>/mark" class="cc-form stack"><?= csrf_field() ?><input type="hidden" name="to" value="hot">
            <div class="row">
              <label>Follow up on<input type="date" name="promise_on" value="<?= $e['status'] === 'hot' ? e((string) ($e['promise_on'] ?? '')) : '' ?>"></label>
              <button class="small"><?= $e['status'] === 'hot' ? 'Update the hot lead' : 'Hot lead' ?></button>
            </div>
            <span class="small muted">Checking dates and coming back to you: goes to the top of the list.</span>
          </form>
          <form method="post" action="/masterclass/p/<?= (int) $e['id'] ?>/mark" class="row"><?= csrf_field() ?>
            <?php if ($e['status'] !== 'declined'): ?><button class="small danger" name="to" value="declined">Not interested</button><?php endif; ?>
            <?php if (in_array($e['status'], ['held', 'hot', 'declined', 'cancelled', 'reserve'], true)): ?><button class="small" name="to" value="back">Back to waiting</button><?php endif; ?>
          </form>
        </div>
      <?php endif; ?>
      <h3>Their booking link</h3>
      <?php if ($link): ?>
        <div class="mc-copy"><input readonly value="<?= e($link) ?>" id="mc-link" aria-label="Booking link"><button type="button" class="small" data-mc-copy="mc-link">Copy</button></div>
        <p class="small muted">Personal to <?= e(strtok((string) $e['child_name'], ' ')) ?>: when it's paid, Ops ticks them off by itself.</p>
        <h3>WhatsApp message</h3>
        <div class="mc-copy"><textarea readonly rows="4" id="mc-wa" aria-label="WhatsApp message"><?= e($wa) ?></textarea><button type="button" class="small" data-mc-copy="mc-wa">Copy</button></div>
        <?php if ($waPhone !== ''): ?><p><a class="btn small" href="https://wa.me/<?= e($waPhone) ?>?text=<?= rawurlencode($wa) ?>" target="_blank" rel="noopener">Open in WhatsApp</a></p><?php endif; ?>
      <?php else: ?>
        <p class="small muted">Add the Stripe payment link in <a href="<?= e(mc_url('settings')) ?>">Settings</a> to get a personal booking link.</p>
      <?php endif; ?>
    </section>
  </div>

  <section class="card">
    <div class="card-head"><h2>Details</h2></div>
    <form method="post" action="/masterclass/p/<?= (int) $e['id'] ?>" class="cc-form stack"><?= csrf_field() ?>
      <div class="row">
        <label>Status<select name="status"><?php foreach (MC_STATUSES as $k => $l): ?><option value="<?= $k ?>"<?= $e['status'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>Group<select name="grp"><option value="">—</option><?php for ($g = 1; $g <= 4; $g++): ?><option value="<?= $g ?>"<?= (int) $e['grp'] === $g ? ' selected' : '' ?>>Group <?= $g ?></option><?php endfor; ?></select></label>
        <label>Picked by<input name="picked_by" value="<?= e($e['picked_by'] ?? '') ?>" size="14"></label>
        <label>Price (£)<input name="price" inputmode="decimal" value="<?= e(number_format((float) $e['price'], 2, '.', '')) ?>" size="6"></label>
        <label class="inline"><input type="checkbox" name="attended" value="1"<?= $e['attended'] ? ' checked' : '' ?>> Came on the day</label>
      </div>
      <div class="row">
        <label>Parent<input name="parent_name" value="<?= e($e['parent_name'] ?? '') ?>" size="20"></label>
        <label>Email<input type="email" name="email" value="<?= e($e['email'] ?? '') ?>" size="26"></label>
        <label>Phone<input name="phone" value="<?= e($e['phone'] ?? '') ?>" size="14"></label>
      </div>
      <label>Notes<textarea name="notes" rows="2"><?= e($e['notes'] ?? '') ?></textarea></label>
      <?php if (!empty($e['medical_info'])): ?><p class="small"><b>Medical (from their record):</b> <?= e($e['medical_info']) ?></p><?php endif; ?>
      <div><button class="primary">Save</button></div>
    </form>
  </section>

  <section class="card">
    <div class="card-head"><h2>History</h2></div>
    <?php if (!$sends && !$payments): ?><p class="muted small">Nothing sent or paid yet.</p><?php endif; ?>
    <ul class="mc-history">
      <?php foreach ($sends as $s): ?>
        <li><span class="small muted"><?= e(fdate($s['sent_at'], 'D j M, g:ia')) ?></span>
          <?= $s['ok'] ? 'Email' : '<span class="bad-text">Not sent</span>' ?> "<?= e($s['subject']) ?>" to <?= e($s['to_email']) ?><?= $s['by_name'] ? ' · ' . e($s['by_name']) : '' ?>
          <?= $s['error'] ? ' · ' . e($s['error']) : '' ?><?= $s['mail_msg_id'] ? ' · <a href="/mail/m/' . (int) $s['mail_msg_id'] . '">open</a>' : '' ?></li>
      <?php endforeach; ?>
      <?php foreach ($payments as $p): ?>
        <li><span class="small muted"><?= e(fdate($p['created_at'], 'D j M, g:ia')) ?></span> Stripe payment <?= money($p['amount']) ?><?= $p['email'] ? ' from ' . e($p['email']) : '' ?></li>
      <?php endforeach; ?>
    </ul>
    <?php if ((float) $e['paid_amount'] <= 0): ?>
      <form method="post" action="/masterclass/p/<?= (int) $e['id'] ?>/delete" class="row mc-remove"><?= csrf_field() ?>
        <label class="inline"><input type="checkbox" name="sure" value="1"> Yes, take them off</label>
        <button class="small danger">Remove from the Masterclass</button>
      </form>
    <?php endif; ?>
  </section>
</div>
<script src="/assets/masterclass.js?v=1" defer></script>
