<?php
$open = in_array($swap['status'], ['new', 'offered'], true);
$childName = trim($swap['first_name'] . ' ' . $swap['last_name']);
$parentFirst = strtok((string) $swap['family'], ' ') ?: 'there';
$range = fn($c) => $c['starts_on'] ? fdate($c['starts_on'], 'j M') . ' – ' . fdate($c['ends_on'], 'j M') : '';
$emailLines = array_map(fn($c) => '- ' . $c['name'] . ($c['starts_on'] ? ' (' . $range($c) . ')' : ''), $offeredClasses);
$email = "Hi $parentFirst,\n\nThanks for getting in touch about moving " . $swap['first_name'] . ' from ' . $swap['from_class'] . ".\n\n"
    . ($offeredClasses ? "We have space in:\n" . implode("\n", $emailLines) . "\n\nJust reply to let us know which one you'd like and we'll move " . $swap['first_name'] . " across. Anything you've already paid moves across with them."
        : "[Tick the classes to offer above, then save]")
    . "\n\nThanks,\nCatalan Soccer";
?>
<p class="crumbs"><a href="/swaps">Swap requests</a></p>
<div class="card-head">
  <h1>Swap request: <?= e($childName) ?> <span class="badge <?= ['new' => 'warn', 'offered' => '', 'done' => 'good', 'cancelled' => ''][$swap['status']] ?>"><?= e(SWAP_STATUSES[$swap['status']]) ?></span></h1>
</div>

<div class="grid2">
<section class="card">
  <dl class="facts">
    <dt>Child</dt><dd><a href="/children/<?= (int) $swap['child_id'] ?>"><?= e($childName) ?></a><?= $age !== null ? ' · age ' . $age : '' ?></dd>
    <dt>Family</dt><dd><?= $swap['family_id'] ? '<a href="/families/' . (int) $swap['family_id'] . '">' . e($swap['family']) . '</a>' : '—' ?><?= $swap['email'] ? ' · <a href="mailto:' . e($swap['email']) . '">' . e($swap['email']) . '</a>' : '' ?><?= $swap['phone'] ? ' · ' . e($swap['phone']) : '' ?></dd>
    <dt>Now in</dt><dd><a href="/classes/<?= (int) $swap['from_programme_id'] ?>"><?= e($swap['from_class'] ?? '') ?></a></dd>
    <dt>Received</dt><dd><?= fdate($swap['received_on']) ?></dd>
    <?php if ($swap['to_class']): ?><dt>Moved to</dt><dd><a href="/classes/<?= (int) $swap['to_programme_id'] ?>"><?= e($swap['to_class']) ?></a> on <?= fdate($swap['done_at']) ?></dd><?php endif; ?>
  </dl>
</section>
<section class="card">
  <?php if ($open): ?>
    <h2>Make the swap</h2>
    <?php if ($swap['enrolment_status'] !== 'active'): ?>
      <p class="bad-text">They're no longer in <?= e($swap['from_class']) ?>, so the swap can't be made from here.</p>
    <?php else: ?>
    <p class="small muted">Once the parent says which class they want:</p>
    <form method="post" action="/enrolments/<?= (int) $swap['enrolment_id'] ?>/move" class="stack">
      <?= csrf_field() ?><input type="hidden" name="swap_id" value="<?= (int) $swap['id'] ?>">
      <label>Move to
        <select name="programme_id" required><option value="">Choose…</option>
          <?php if ($offeredClasses): ?><optgroup label="Offered"><?php foreach ($offeredClasses as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></optgroup><?php endif; ?>
          <optgroup label="Other classes"><?php foreach ($options as $c): if ($c['offered']) continue; ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?><?= $c['spaces'] !== null ? ' — ' . max(0, $c['spaces']) . ' spaces' : '' ?></option><?php endforeach; ?></optgroup>
        </select></label>
      <label>From<input type="date" name="moved_on" value="<?= date('Y-m-d') ?>"></label>
      <label class="inline"><input type="checkbox" name="move_invoice" value="1" checked> Move their invoice to the new class</label>
      <button class="primary">Make the swap</button>
    </form>
    <?php endif; ?>
  <?php else: ?>
    <p class="muted">This request is <?= strtolower(SWAP_STATUSES[$swap['status']]) ?>.</p>
    <form method="post" action="/swaps/<?= (int) $swap['id'] ?>"><?= csrf_field() ?><input type="hidden" name="action" value="reopen"><button class="small">Re-open</button></form>
  <?php endif; ?>
</section>
</div>

<?php if ($open): ?>
<form method="post" action="/swaps/<?= (int) $swap['id'] ?>" class="card stack">
  <?= csrf_field() ?><input type="hidden" name="action" value="offer">
  <div class="row">
    <label class="grow">What they're asking for<input name="wanted" value="<?= e($swap['wanted'] ?? '') ?>" maxlength="255" placeholder="e.g. Saturday morning, or any weekday after 5"></label>
  </div>
  <div class="card-head">
    <h2>Classes with space<?= $words && !$all ? ' for ' . e(implode('/', $words)) : '' ?></h2>
    <a class="small" href="/swaps/<?= (int) $swap['id'] ?><?= $all ? '' : '?all=1' ?>"><?= $all ? 'Only matching classes with space' : 'Show every class' ?></a>
  </div>
  <p class="small muted">Tick the ones to offer, then save to get the email text.</p>
  <div class="table-wrap"><table class="list">
    <thead><tr><th></th><th>Class</th><th>Dates</th><th class="num">Places</th><th class="num">Price</th></tr></thead>
    <tbody>
    <?php foreach ($options as $c): $full = $c['spaces'] !== null && $c['spaces'] <= 0; ?>
      <tr class="<?= $full ? 'faded' : '' ?>">
        <td><input type="checkbox" name="offer[]" value="<?= (int) $c['id'] ?>" <?= $c['offered'] ? 'checked' : '' ?> aria-label="Offer"></td>
        <td><a href="/classes/<?= (int) $c['id'] ?>"><?= e($c['name']) ?></a><?= $c['status'] === 'pending' ? ' <span class="badge">Upcoming</span>' : '' ?><?= !$c['match'] ? ' <span class="small muted">(different age group)</span>' : '' ?></td>
        <td class="small nowrap"><?= $range($c) ?></td>
        <td class="num"><?= (int) $c['enrolled'] ?><?= $c['capacity'] ? '/' . (int) $c['capacity'] : '' ?> <?= $c['spaces'] === null ? '' : ($full ? '<span class="badge bad">Full</span>' : '<span class="badge good">' . (int) $c['spaces'] . ' free</span>') ?></td>
        <td class="num"><?= $c['price'] !== null ? money($c['price']) : '' ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$options): ?><tr><td colspan="5" class="muted">No matching classes with space. <a href="/swaps/<?= (int) $swap['id'] ?>?all=1">Show every class</a>.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <label>Notes<textarea name="note" rows="3"><?= e($swap['note'] ?? '') ?></textarea></label>
  <div class="row actions"><button class="primary">Save options</button></div>
</form>

<section class="card" id="email">
  <div class="card-head"><h2>Email to send</h2><button type="button" class="small" data-copy="#swap-email">Copy</button></div>
  <textarea id="swap-email" rows="<?= 10 + count($offeredClasses) ?>" readonly><?= e($email) ?></textarea>
  <?php if ($swap['email']): ?><p class="small">Send to <a href="mailto:<?= e($swap['email']) ?>?subject=<?= rawurlencode('Moving ' . $swap['first_name'] . "'s class") ?>"><?= e($swap['email']) ?></a></p><?php endif; ?>
</section>

<details class="confirm"><summary class="small">Cancel this request</summary>
  <form method="post" action="/swaps/<?= (int) $swap['id'] ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="cancel">
    <input name="reason" placeholder="Why? (e.g. no suitable class, changed their mind)" maxlength="200"> <button class="danger small">Cancel request</button></form>
</details>
<?php elseif ($swap['note']): ?>
<section class="card"><h2>Notes</h2><p><?= nl2br(e($swap['note'])) ?></p></section>
<?php endif; ?>
