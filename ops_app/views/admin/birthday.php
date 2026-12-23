<?php
/* Admin → Birthday email (23 Dec 2026). Controller: controllers/birthdaymail.php */
$canEdit = Auth::isAdmin();
$kindLabel = ['member' => 'In class', 'leaver' => 'Left recently'];
$cs = fn ($r) => !empty($r['legacy_id']) ? 'CS' . (int) $r['legacy_id'] : '';
$dueKids = array_sum(array_map('count', $due));
?>
<?php require __DIR__ . '/_tabs.php'; ?>
<h1>Birthday email</h1>
<p class="hint">A present idea for parents a few weeks before their child's birthday: a Mega Card of their football hero and Catalan kit, with an "order by" date so there's time to make it.
  No discount. It goes to children with a class place, and children who left a class in the last 6 months (not trials or joined by mistake), once per birthday.
  Every morning from 9am, one email per family per day. The button signs the parent in and opens the Shop tab in their account.</p>

<section class="card">
  <h2>Switch</h2>
  <p>Now: <b><?= $cfg['on'] ? 'On: sending every morning' : 'Off: nothing is sent' ?></b><?= $lastRun ? ' · last run ' . e($lastRun) : '' ?>.</p>
  <?php if (!$cfg['on']): ?><p class="small muted">Read the email below and send yourself a test before switching on. On the first morning it goes to everyone whose birthday is already <?= (int) $cfg['to'] / 7 ?>–<?= (int) $cfg['from'] / 7 ?> weeks away (<?= $dueKids ?> child<?= $dueKids === 1 ? '' : 'ren' ?> today).</p><?php endif; ?>
  <form method="post" action="/admin/birthday-email/test" class="inline-form"><?= csrf_field() ?>
    <button>Send a test to me</button> <span class="small muted">to <?= e((string) (Auth::user()['email'] ?? '')) ?>, written for the next family. It doesn't count as their email.</span>
  </form>
</section>

<?php if ($preview): [$pSubject, $pText, $pHtml] = $preview; ?>
<section class="card">
  <h2>The email</h2>
  <p class="small muted">As <?= e($sample[0]['family']) ?> (<?= e($cs($sample[0])) ?>) would get it for <?= e(implode(' and ', array_column($sample, 'first_name'))) ?>
    (<?= e($kindLabel[$sample[0]['kind']]) ?>). The button here goes to the Shop tab without signing in.</p>
  <p><b>Subject:</b> <?= e($pSubject) ?></p>
  <iframe title="Email preview" sandbox="" style="width:100%;max-width:620px;height:900px;border:1px solid #ddd;border-radius:8px;background:#f4f4f6" srcdoc="<?= e($pHtml) ?>"></iframe>
  <details><summary class="small">Plain-text version</summary><pre class="small" style="white-space:pre-wrap"><?= e($pText) ?></pre></details>
</section>
<?php else: ?>
<section class="card"><h2>The email</h2><p class="muted">Nobody has a birthday coming up in the next couple of months to preview it with.</p></section>
<?php endif; ?>

<section class="card">
  <h2>Today (<?= $dueKids ?>)</h2>
  <p class="small muted">Who the next morning run sends to<?= $cfg['on'] ? '' : ', once it\'s switched on' ?>.</p>
  <?php if (!$due): ?><p class="good-text">Nobody due.</p><?php else: ?>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Child</th><th>Family</th><th>Birthday</th><th>Order by</th><th></th><th>To</th></tr></thead>
    <tbody>
    <?php foreach ($due as $g): foreach ($g as $c): ?>
      <tr><td><?= e($c['first_name']) ?> (turns <?= (int) $c['age'] ?>)</td><td><a href="/families/<?= (int) $c['family_id'] ?>"><?= e($c['family']) ?></a> <span class="small muted"><?= e($cs($c)) ?></span></td>
        <td><?= e(date('D j M', strtotime($c['birthday']))) ?> <span class="small muted">in <?= (int) $c['days'] ?> days</span></td><td><?= e(date('D j M', strtotime($c['order_by']))) ?></td>
        <td class="small"><?= e($kindLabel[$c['kind']]) ?></td><td class="small"><?= e($c['to']) ?></td></tr>
    <?php endforeach; endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Coming up</h2>
  <p class="small muted">The next 30 days: the day each email goes, when the birthday is <?= (int) $cfg['from'] / 7 ?> weeks away.
    <?= $noDob ? $noDob . ' child' . ($noDob === 1 ? '' : 'ren') . ' in a class now ' . ($noDob === 1 ? 'has' : 'have') . ' no date of birth in Ops, so can\'t get one.' : '' ?></p>
  <?php $later = array_values(array_filter($coming, fn ($c) => $c['goes'] > date('Y-m-d'))); ?>
  <?php if (!$later): ?><p class="muted">Nobody else in the next 30 days.</p><?php else: ?>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Goes</th><th>Child</th><th>Family</th><th>Birthday</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($later as $c): ?>
      <tr><td><?= e(date('D j M', strtotime($c['goes']))) ?></td><td><?= e($c['first_name']) ?> (turns <?= (int) $c['age'] ?>)</td>
        <td><a href="/families/<?= (int) $c['family_id'] ?>"><?= e($c['family']) ?></a> <span class="small muted"><?= e($cs($c)) ?></span></td>
        <td><?= e(date('D j M', strtotime($c['birthday']))) ?></td><td class="small"><?= e($kindLabel[$c['kind']]) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Ordered for a birthday (<?= count($orders) ?>)</h2>
  <p class="small muted">Mega Cards and kit ordered by families after their birthday email, for birthdays still to come. Make these first.</p>
  <?php if (!$orders): ?><p class="muted">None yet.</p><?php else: ?>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Birthday</th><th>Child</th><th>Family</th><th>Ordered</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($orders as $o): ?>
      <tr><td><?= e(date('D j M', strtotime($o['birthday']))) ?></td><td><?= e($o['first_name']) ?></td><td><a href="/families/<?= (int) $o['family_id'] ?>"><?= e($o['family']) ?></a></td>
        <td><?= e($o['what']) ?> <span class="small muted"><?= e(date('j M', strtotime($o['ordered']))) ?></span></td><td class="small"><?= e(ucfirst(str_replace('_', ' ', (string) $o['status']))) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Sent (last 60 days, <?= count($sent) ?>)</h2>
  <?php if (!$sent): ?><p class="muted">None yet.</p><?php else: ?>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Sent</th><th>Child</th><th>Family</th><th>Birthday</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($sent as $s): ?>
      <tr><td><?= e(date('D j M H:i', strtotime($s['sent_at']))) ?></td><td><?= e($s['first_name']) ?></td>
        <td><a href="/families/<?= (int) $s['family_id'] ?>"><?= e($s['family']) ?></a> <span class="small muted"><?= e($cs($s)) ?></span></td>
        <td><?= e(date('j M', strtotime($s['birthday']))) ?></td><td class="small"><?= (int) $s['ok'] ? e($s['to_addr']) : '<span class="bad-text">Didn\'t send</span>' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<section class="card" id="stopped">
  <h2>Stopped (<?= count($stopped) ?>)</h2>
  <p class="small muted">Families who pressed "Stop these emails", or were stopped here. They get no more birthday emails. Other emails from Ops aren't affected.</p>
  <form method="post" action="/admin/birthday-email/stop" class="inline-form"><?= csrf_field() ?>
    <label>Stop a family (Ops family number, from the address bar of their page) <input name="family_id" inputmode="numeric" size="8" required></label> <button>Stop</button>
  </form>
  <?php if ($stopped): ?>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Family</th><th>How</th><th>When</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($stopped as $s): ?>
      <tr><td><a href="/families/<?= (int) $s['family_id'] ?>"><?= e($s['name']) ?></a> <span class="small muted"><?= e($cs($s)) ?></span></td>
        <td class="small"><?= $s['how'] === 'link' ? 'Pressed the link' : 'Staff' ?></td><td class="small"><?= e(date('j M Y', strtotime($s['created_at']))) ?></td>
        <td><form method="post" action="/admin/birthday-email/stop"><?= csrf_field() ?><input type="hidden" name="family_id" value="<?= (int) $s['family_id'] ?>"><input type="hidden" name="restart" value="1"><button class="small">Start again</button></form></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Settings and wording</h2>
  <?php if (!$canEdit): ?><p class="muted">Only an admin can change these.</p><?php else: ?>
  <form method="post" action="/admin/birthday-email" class="stack"><?= csrf_field() ?>
    <label class="inline"><input type="checkbox" name="on" value="1"<?= $cfg['on'] ? ' checked' : '' ?>> <b>Send birthday emails every morning</b></label>
    <div class="row">
      <label>Send from (days before the birthday)<input type="number" name="from_days" min="1" max="120" value="<?= (int) $cfg['from'] ?>"></label>
      <label>Last day to send (days before)<input type="number" name="to_days" min="1" max="120" value="<?= (int) $cfg['to'] ?>"></label>
      <label>Order by (days before)<input type="number" name="cutoff_days" min="1" max="120" value="<?= (int) $cfg['cutoff'] ?>"></label>
    </div>
    <label>Subject<input name="subject" maxlength="150" value="<?= e($cfg['subject']) ?>"></label>
    <label>Email<textarea name="text" rows="18"><?= e($cfg['text']) ?></textarea></label>
    <p class="small muted">Fill-ins: {parent} {child} {age} {birthday} {order_by} {mega_price} {mega_handover} {kit_handover}. On a line of their own:
      {megacards} (three Mega Card designs, featured first), {kit} (three kit items with photos and prices) and {button} (the "Choose a present" button).
      A short first line with no full stop shows as a heading. Clear the box to go back to the standard wording.</p>
    <div class="row">
      <label>Mega Cards, class families<input name="member_mega" value="<?= e($cfg['member_mega']) ?>"></label>
      <label>Kit, class families<input name="member_kit" value="<?= e($cfg['member_kit']) ?>"></label>
    </div>
    <div class="row">
      <label>Mega Cards, recent leavers<input name="leaver_mega" value="<?= e($cfg['leaver_mega']) ?>"></label>
      <label>Kit, recent leavers<input name="leaver_kit" value="<?= e($cfg['leaver_kit']) ?>"></label>
    </div>
    <?php $kitAll = bday_kit_all(); $picked = array_filter(array_map('trim', explode(',', bk_get('bday_kit_slugs', '')))); ?>
    <label>Kit to show (shop names, in order, separated by commas; empty = the first three on sale in shop order)
      <input name="kit_slugs" value="<?= e(implode(', ', $picked)) ?>" placeholder="e.g. <?= e(implode(', ', array_slice(array_column(array_filter($kitAll, fn ($k) => (int) $k['active']), 'shop_slug'), 0, 3))) ?>"></label>
    <?php if ($kitAll): ?><p class="small muted">On the shop: <?= e(implode(' · ', array_map(fn ($k) => $k['shop_slug'] . ((int) $k['active'] ? '' : ' (off)'), $kitAll))) ?></p><?php endif; ?>
    <button class="primary">Save</button>
  </form>
  <?php endif; ?>
</section>
