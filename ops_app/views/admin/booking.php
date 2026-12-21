<p class="crumbs"><a href="/bookings">Online bookings</a></p>
<h1>Online booking settings</h1>

<section class="card stack">
  <h2>Stripe</h2>
  <p><?= $keyHint ? '<span class="badge good">Key saved</span> ' . e($keyHint) . (str_starts_with($keyHint, 'sk_test') ? ' <span class="badge warn">TEST mode</span>' : ' <span class="badge bad">LIVE</span>') : '<span class="badge bad">No key yet</span>' ?>
    · Webhook secret: <?= $whHint ? '<span class="badge good">saved</span>' : '<span class="badge warn">not saved</span>' ?></p>
  <ol class="small">
    <li>In Stripe go to <b>Developers → API keys</b> and copy the <b>Secret key</b> (start with the <b>test</b> one: <code>sk_test_…</code>). Paste it below.</li>
    <li>In Stripe go to <b>Developers → Webhooks → Add endpoint</b>, paste this URL and pick the event <b>checkout.session.completed</b>:<br>
      <input readonly value="<?= e($webhook) ?>" class="copy-field"></li>
    <li>Open the new endpoint, reveal the <b>Signing secret</b> (<code>whsec_…</code>) and paste it below.</li>
  </ol>
  <form method="post" action="/admin/booking" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="settings">
    <div class="row">
      <label class="grow">Secret key<input name="stripe_secret" autocomplete="off" placeholder="<?= $keyHint ? 'Saved. Paste a new one to replace it' : 'sk_test_…' ?>"></label>
      <label class="grow">Webhook signing secret (test mode)<input name="stripe_webhook_secret" autocomplete="off" placeholder="<?= $whHint ? 'Saved. Paste a new one to replace it' : 'whsec_…' ?>"></label>
      <label class="grow">Webhook signing secret (live mode)<input name="stripe_webhook_secret_live" autocomplete="off" placeholder="<?= !empty($whLiveHint) ? 'Saved. Paste a new one to replace it' : 'whsec_… from the live Ops bookings destination' ?>"></label>
    </div>
    <div class="row">
      <label>Booking fee per child<input name="booking_fee" value="<?= e(number_format($fee, 2)) ?>" size="6"></label>
      <label>Most children per class<input type="number" name="booking_max" value="<?= (int) $max ?>" min="1" max="40"></label>
      <label class="grow">Emails come from<input type="email" name="booking_from" value="<?= e($from) ?>"></label>
      <label class="grow">Tell this address about new bookings<input type="email" name="booking_notify" value="<?= e($notify) ?>" placeholder="e.g. sales@catalansoccer.com"></label>
    </div>
    <label>Age groups (one per line: <i>Name | ages | class codes</i>)<textarea name="booking_groups" rows="4"><?= e($groups) ?></textarea></label>
    <p class="small muted">Ages are the child's age on 31 August at the start of the school year. A class goes in a group if its name contains one of the codes,
      so "SUPER/MINI" shows for both of those groups.</p>
    <div class="row actions"><button class="primary">Save settings</button>
      <label class="inline small"><input type="checkbox" name="clear_keys" value="1"> Remove the saved Stripe keys</label></div>
  </form>
  <?php if ($keyHint): ?><form method="post" action="/admin/booking"><?= csrf_field() ?><input type="hidden" name="action" value="test"><button>Test the Stripe connection</button></form><?php endif; ?>
  <p class="small">Booking page for the website: <a href="<?= e($bookUrl) ?>" target="_blank"><?= e($bookUrl) ?></a></p>
</section>

<section class="card" id="classes">
  <h2>Classes parents can book</h2>
  <p class="small muted">Tick the classes to show on the booking page. Parents only see the day, time, age group and spaces. The <b>confirmation details</b>
    (pitch, meeting point, coach, anything to bring) go only in the email sent when you confirm a booking.
    Leave them blank to use the pitch and coach from the class name (shown in grey); type over it to say something different.</p>
  <form method="post" action="/admin/booking"><?= csrf_field() ?><input type="hidden" name="action" value="classes">
    <div class="table-wrap"><table class="list small">
      <thead><tr><th>Online</th><th>Class</th><th>Age group shown</th><th class="num">In class</th><th>Limit</th><th>Note for parents</th><th>Confirmation details (email only)</th></tr></thead>
      <tbody>
      <?php foreach ($classes as $c): $p = 'p[' . (int) $c['id'] . ']'; ?>
        <tr>
          <td><input type="hidden" name="<?= $p ?>[online]" value=""><input type="checkbox" name="<?= $p ?>[online]" value="1" <?= $c['online_booking'] ? 'checked' : '' ?>></td>
          <td><a href="/classes/<?= (int) $c['id'] ?>"><?= e($c['name']) ?></a><div class="muted"><?= e(ucfirst($c['day'] ?: '?')) ?> · <?= e($c['status']) ?><?= $c['price'] !== null ? ' · ' . money($c['price']) : ' · <span class="warn-text">no price</span>' ?></div></td>
          <td><input name="<?= $p ?>[age_label]" value="<?= e((string) $c['age_label']) ?>" placeholder="<?= e($c['label'] ?: 'No group matched') ?>" size="16"></td>
          <td class="num"><?= (int) $c['enrolled'] ?></td>
          <td><input type="number" name="<?= $p ?>[capacity]" value="<?= $c['capacity'] !== null ? (int) $c['capacity'] : '' ?>" placeholder="<?= (int) $max ?>" min="1" max="99" class="num-input"></td>
          <td><input name="<?= $p ?>[public_note]" value="<?= e((string) $c['public_note']) ?>" size="18"></td>
          <td><textarea name="<?= $p ?>[confirm_info]" rows="2" cols="28" placeholder="<?= e(bk_auto_text((string) $c['name']) ?: 'Pitch 3, meet at the clubhouse. Coach: …') ?>"><?= e((string) $c['confirm_info']) ?></textarea></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <div class="row actions"><button class="primary">Save classes</button></div>
  </form>
</section>
