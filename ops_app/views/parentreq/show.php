<?php /* One parent request (18 Dec 2026): what they asked for, what they were told, and the form to mark it done. */
$name = trim($r['first_name'] . ' ' . $r['last_name']); ?>
<p><a href="/parent-requests">← Parent requests</a></p>
<h1><?= preq_kind_badge($r) ?> <?= e($name !== '' ? $name : $f['name']) ?> <span class="small muted">#<?= (int) $r['id'] ?>, sent <?= e(fdate((string) $r['created_at'], 'D j M Y, H:i')) ?></span></h1>
<section class="card">
  <table class="list">
    <tbody>
      <tr><th>Family</th><td><a href="/families/<?= (int) $f['id'] ?>"><?= e($f['name']) ?></a> <span class="small muted"><?= e(implode(', ', preq_parent_emails($f))) ?><?= $f['phone'] ? ' · ' . e($f['phone']) : '' ?></span></td></tr>
      <?php if ($r['child_id']): ?><tr><th>Child</th><td><a href="/children/<?= (int) $r['child_id'] ?>"><?= e($name) ?></a></td></tr><?php endif; ?>
      <tr><th>Class they saw</th><td><?= e($r['class_text'] !== '' ? $r['class_text'] : '—') ?></td></tr>
      <?php if ($r['reason'] !== ''): ?><tr><th>Reason</th><td><?= e(PREQ_REASONS[$r['reason']] ?? $r['reason']) ?></td></tr><?php endif; ?>
      <tr><th>They asked for</th><td><b><?= e(preq_what($r)) ?></b></td></tr>
      <?php if ($r['note'] !== ''): ?><tr><th>Their note</th><td>“<?= e($r['note']) ?>”</td></tr><?php endif; ?>
      <?php if ($r['told']): ?><tr><th>What they were told</th><td><?= nl2br(e($r['told'])) ?></td></tr><?php endif; ?>
      <tr><th>Emailed</th><td class="small">inbox@ and <?= e($r['sent_to'] !== '' ? $r['sent_to'] : 'no parent email') ?></td></tr>
    </tbody>
  </table>
</section>
<section class="card">
  <h2>Classes in Ops now</h2>
  <?php if ($classes): ?>
    <ul>
      <?php foreach ($classes as $c): ?>
        <li><a href="/classes/<?= (int) $c['id'] ?>"><?= e($c['name']) ?></a><?= $c['ends_on'] ? ' <span class="small muted">until ' . e(fdate((string) $c['ends_on'])) . '</span>' : '' ?><?= (int) $c['not_renewing'] === 1 ? ' <span class="badge bad">Not renewing</span>' : '' ?></li>
      <?php endforeach; ?>
    </ul>
  <?php else: ?>
    <p class="muted">No current or upcoming class.</p>
  <?php endif; ?>
  <?php if ($r['kind'] === 'leave'): ?>
    <p><a class="btn" href="/families/<?= (int) $f['id'] ?>/lapse?req=<?= (int) $r['id'] ?>">Lapse this account →</a>
      <span class="small muted">Opens the lapse form with their reason filled in (told us through the parent account). Then mark this request done.</span></p>
  <?php endif; ?>
</section>
<?php if ($r['status'] === 'done'): ?>
  <section class="card">
    <h2>Done</h2>
    <p><b><?= e(PREQ_OUTCOMES[$r['outcome']] ?? $r['outcome']) ?></b> <span class="muted">by <?= e($handler) ?>, <?= e(fdate((string) $r['handled_at'], 'j M Y, H:i')) ?></span></p>
    <?php if ($r['staff_note'] !== ''): ?><p><?= e($r['staff_note']) ?></p><?php endif; ?>
  </section>
<?php else: ?>
  <section class="card">
    <h2>Mark done</h2>
    <form method="post" action="/parent-requests/<?= (int) $r['id'] ?>" class="stack"><?= csrf_field() ?>
      <label>What happened
        <select name="outcome" required>
          <option value="">Choose…</option>
          <?php foreach (PREQ_OUTCOMES as $k => $v): ?><option value="<?= e($k) ?>"<?= ($r['kind'] === 'leave' && $k === 'left') ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Note for the family's notes (optional)<input name="staff_note" maxlength="500"></label>
      <label class="inline"><input type="checkbox" name="send" value="1"<?= $r['kind'] === 'leave' ? ' checked' : '' ?>> Email both parents (<?= e(implode(', ', preq_parent_emails($f)) ?: 'no email on the family') ?>)</label>
      <label>Subject<input name="subject" value="<?= e($draft['subject']) ?>" maxlength="150"></label>
      <label>Message<textarea name="body" rows="12"><?= e($draft['body']) ?></textarea></label>
      <div class="actions"><button class="primary">Mark done</button></div>
    </form>
    <p class="small muted">The email only goes if the box is ticked. Check the last class date against the class before you send.</p>
  </section>
<?php endif; ?>
<?php if ($others): ?>
  <section class="card">
    <h2>Other requests from this family</h2>
    <ul>
      <?php foreach ($others as $o): ?>
        <li><a href="/parent-requests/<?= (int) $o['id'] ?>"><?= e(fdate((string) $o['created_at'], 'j M')) ?></a> <?= preq_kind_badge($o) ?> <?= e(trim((string) $o['first_name'])) ?>: <?= e(preq_what($o)) ?> <span class="small muted"><?= $o['status'] === 'done' ? e(PREQ_OUTCOMES[$o['outcome']] ?? 'done') : 'open' ?></span></li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>
