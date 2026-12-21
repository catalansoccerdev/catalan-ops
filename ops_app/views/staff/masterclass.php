<?php
/* Catalan Masterclass (8 Dec 2026), camp look. Needs $tab, $templates, $rows, $ready, $filter, $money, $unmatched, $events, $ev (+ add / settings data).
   More than one Masterclass (9 Dec 2026): the switcher at the top picks which one; links carry ?ev=. */
$m = $money;
$evId = (int) $ev['id'];
$evq = 'ev=' . $evId;
$evSorted = $events;
uasort($evSorted, fn($a, $b) => [$a['status'] === 'open' ? 0 : 1, (string) ($b['s']['event_date'] ?? '')] <=> [$b['status'] === 'open' ? 0 : 1, (string) ($a['s']['event_date'] ?? '')]);
$tabs = ['overview' => 'Overview', 'players' => 'Players', 'add' => 'Add players', 'emails' => 'Emails', 'settings' => 'Settings'];
$date = mc_setting('event_date');
$tplById = array_column($templates, null, 'id');
$activeTpl = array_values(array_filter($templates, fn($t) => (int) $t['active'] === 1));
$chip = fn(array $st) => '<span class="cc-chip ' . e($st[1]) . '">' . e($st[0]) . '</span>';
// Still waiting on them: not paid, not held, not a hot lead, not on the reserve list or out (9 Dec 2026)
$waiting = fn($r) => !mc_out($r['e']) && !mc_paid($r['e']) && !in_array($r['e']['status'], ['reserve', 'held', 'hot'], true);
$filters = [
    'all' => ['Everyone', fn($r) => true],
    'going' => ['Confirmed (paid + held)', fn($r) => !mc_out($r['e']) && (mc_paid($r['e']) || $r['e']['status'] === 'held')],
    'hot' => ['Hot leads', fn($r) => !mc_out($r['e']) && mc_hot($r['e'])],
    'held' => ['Place held', fn($r) => !mc_out($r['e']) && mc_held($r['e'])],
    'due' => ['Email due now', fn($r) => $r['tl']['next'] && $r['tl']['due']],
    'new' => ['Not invited yet', fn($r) => $waiting($r) && !$r['sent']],
    'waiting' => ['Waiting to pay', fn($r) => $waiting($r) && $r['sent']],
    'confirm' => ['Paid: needs confirmation', fn($r) => mc_paid($r['e']) && $r['stage'][1] === 'first'],
    'booked' => ['Paid', fn($r) => mc_paid($r['e'])],
    'reserve' => ['Reserve list', fn($r) => $r['e']['status'] === 'reserve'],
    'no' => ['Not interested', fn($r) => $r['e']['status'] === 'declined'],
    'out' => ['Cancelled', fn($r) => $r['e']['status'] === 'cancelled'],
];
$filter = isset($filters[$filter]) ? $filter : 'all';
$counts = array_map(fn($f) => count(array_filter($rows, $f[1])), $filters);
$planned = fn(?string $d) => $d ? fdate($d, 'D j M') : 'when they pay';
// Top tabs: Confirmed, Hot leads and Not interested are lists of the Players tab
$nav = [['overview', 'Overview', null, ''], ['players', 'Players', null, (string) count($rows)], ['players', 'Confirmed', 'going', $counts['going'] . '/' . (int) $m['places']],
    ['players', 'Hot leads', 'hot', (string) $counts['hot']], ['players', 'Not interested', 'no', (string) $counts['no']],
    ['add', 'Add players', null, ''], ['emails', 'Emails', null, ''], ['settings', 'Settings', null, '']];
$ownList = in_array($filter, ['going', 'hot', 'no'], true);
?>
<link rel="stylesheet" href="/assets/masterclass.css?v=5">
<div class="cc cc-page cc-skin mc">
  <div class="mc-events">
    <form method="get" action="/masterclass" class="row"><input type="hidden" name="tab" value="<?= e($tab) ?>">
      <label>Masterclass
        <select name="ev" data-mc-autosubmit>
          <?php foreach ($evSorted as $id => $x): ?><option value="<?= (int) $id ?>"<?= (int) $id === $evId ? ' selected' : '' ?>><?= e(mc_event_label($x) . ($x['status'] !== 'open' ? ' (finished)' : '')) ?></option><?php endforeach; ?>
        </select></label>
      <noscript><button class="small">Show</button></noscript>
    </form>
    <span><a class="btn small" href="/masterclass/dashboard">Dashboard</a>
    <a class="btn small primary" href="/masterclass/new?<?= $evq ?>">+ New masterclass</a></span>
  </div>
  <div class="cc-head">
    <div>
      <h1><?= e(mc_setting('title')) ?><?= $ev['status'] !== 'open' ? ' <span class="cc-chip">finished</span>' : '' ?></h1>
      <p class="muted small">Invitation only<?= $date ? ' · ' . e(fdate($date, 'l j F Y')) : ' · <span class="warn-text">date not set</span>' ?> · <?= e(mc_setting('times')) ?> · <?= e(mc_price_text((float) mc_setting('price'))) ?> per child
        · ages <?= (int) mc_setting('age_min') ?>–<?= (int) mc_setting('age_max') ?><?= mc_setting('coaches') !== '' ? ' · run by ' . e(mc_setting('coaches')) : '' ?>.
        Separate from classes: nothing here counts towards renewals, Direct Debits or reports.</p>
    </div>
    <div class="cc-head-actions">
      <a class="btn small" href="/masterclass/register?<?= $evq ?>">Register</a>
      <a class="btn small" href="/masterclass/export?<?= $evq ?>">Download CSV</a>
    </div>
  </div>

  <nav class="audiences" aria-label="Masterclass sections">
    <?php foreach ($nav as [$k, $label, $f, $count]):
      $on = $tab === $k && ($k !== 'players' || ($f === null ? !$ownList : $filter === $f)); ?><a href="/masterclass?<?= $evq ?>&amp;tab=<?= $k ?><?= $f ? '&amp;f=' . $f : '' ?>" class="<?= $on ? 'active' : '' ?>"><?= e($label) ?><?= $count !== '' ? ' <span class="mc-count' . ($f ? ' mc-count-' . $f : '') . '">' . e($count) . '</span>' : '' ?></a><?php endforeach; ?>
  </nav>

  <div class="cc-stats">
    <div class="cc-stat sun"><b><?= (int) $m['booked'] + (int) $m['held'] ?>/<?= (int) $m['places'] ?></b><span>Places taken (<?= (int) $m['booked'] ?> paid<?= $m['held'] ? ', ' . (int) $m['held'] . ' held' : '' ?>)</span></div>
    <div class="cc-stat go"><b><?= money($m['paid']) ?></b><span>Paid in</span></div>
    <div class="cc-stat"><b><?= money($m['outstanding']) ?></b><span>Still to pay</span></div>
    <div class="cc-stat <?= $m['pot'] >= 0 ? 'go' : 'owe' ?>"><b><?= money($m['pot']) ?></b><span>Bonus pot so far</span></div>
  </div>

<?php if ($unmatched): ?>
  <section class="card mc-alert">
    <div class="card-head"><h2>Stripe payments to match (<?= count($unmatched) ?>)</h2></div>
    <p class="small muted">These came through the Masterclass Stripe link but Ops couldn't tell who they were for. Choose the player (tick two for brothers and sisters), or set it aside if it isn't a Masterclass payment.</p>
    <?php $unpaidRows = array_values(array_filter($rows, fn($r) => !mc_paid($r['e']) && !mc_out($r['e']))); ?>
    <?php foreach ($unmatched as $p): $f = $p['fields'] ? (json_decode((string) $p['fields'], true) ?: []) : []; ?>
      <form method="post" action="/masterclass/payments/<?= (int) $p['id'] ?>" class="mc-match"><?= csrf_field() ?>
        <div><b><?= money($p['amount']) ?></b> · <?= e(fdate($p['created_at'], 'D j M, g:ia')) ?><br>
          <span class="small"><?= e(trim(($p['name'] ?? '') . ' ' . ($p['email'] ? '<' . $p['email'] . '>' : ''))) ?><?= $p['phone'] ? ' · ' . e($p['phone']) : '' ?></span>
          <?php foreach ($f as $label => $val): ?><br><span class="small muted"><?= e($label) ?>: <b><?= e($val) ?></b></span><?php endforeach; ?></div>
        <select name="entry_ids[]" multiple size="3" aria-label="Who it was for">
          <?php foreach ($unpaidRows as $r): ?><option value="<?= (int) $r['e']['id'] ?>"><?= e($r['e']['child_name'] . ' · ' . ($r['e']['parent_name'] ?? '') . ' · ' . money($r['e']['price'])) ?></option><?php endforeach; ?>
        </select>
        <div class="actions"><button class="primary small">Tick off</button><button class="small" name="ignore" value="1">Not a Masterclass payment</button></div>
      </form>
    <?php endforeach; ?>
  </section>
<?php endif; ?>

<?php if ($tab === 'overview'):
  // Held places (overdue first, then by the promised date) and hot leads (by follow-up date)
  $watch = array_values(array_filter($rows, fn($r) => !mc_out($r['e']) && (mc_held($r['e']) || mc_hot($r['e']))));
  usort($watch, fn($a, $b) => [$a['e']['status'] === 'held' ? 0 : 1, mc_promise_due($a['e']) ? 0 : 1, $a['e']['promise_on'] ?: '9999', $a['e']['child_name']]
      <=> [$b['e']['status'] === 'held' ? 0 : 1, mc_promise_due($b['e']) ? 0 : 1, $b['e']['promise_on'] ?: '9999', $b['e']['child_name']]); ?>
  <?php if ($watch): ?>
  <section class="card">
    <div class="card-head"><h2>Held places and hot leads</h2>
      <span><a class="btn small" href="/masterclass?<?= $evq ?>&amp;tab=players&amp;f=going">Confirmed list</a> <a class="btn small" href="/masterclass?<?= $evq ?>&amp;tab=players&amp;f=hot">Hot leads</a></span></div>
    <p class="small muted"><?= (int) $m['held'] ?> place<?= (int) $m['held'] === 1 ? '' : 's' ?> held (promised to pay later) and <?= (int) $counts['hot'] ?> hot lead<?= (int) $counts['hot'] === 1 ? '' : 's' ?>.
      <?= (int) $m['left'] ?> of <?= (int) $m['places'] ?> places left. When a held place pays, tick it off on their page (or Stripe does it) and they move to Booked.</p>
    <div class="table-wrap"><table class="list mc-table">
      <thead><tr><th>Player</th><th>Parent</th><th>Where</th><th>To pay</th></tr></thead>
      <tbody>
      <?php foreach ($watch as $r): $e = $r['e']; ?>
        <tr class="<?= e(mc_row_class($e)) ?>">
          <td><a href="/masterclass/p/<?= (int) $e['id'] ?>"><b><?= e($e['child_name']) ?></b></a></td>
          <td><?= e($e['parent_name'] ?? '') ?><?= $e['phone'] ? '<br><span class="small muted">' . e($e['phone']) . '</span>' : '' ?></td>
          <td><?= $chip($r['stage']) ?></td>
          <td class="num"><?= money(max(0, (float) $e['price'] - (float) $e['paid_amount'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>
  <?php endif; ?>

  <section class="card">
    <div class="card-head"><h2>Email timeline</h2><a class="btn small" href="/masterclass?<?= $evq ?>&amp;tab=emails">Edit the emails</a></div>
    <p class="small muted">Each player moves along this line. "Ready" means it's the next email for them; Ops never sends anything until you press Send on the preview.</p>
    <ol class="mc-steps">
      <?php foreach ($activeTpl as $t): $readyIds = $ready[(int) $t['id']] ?? []; $sentN = (int) Db::value('SELECT COUNT(DISTINCT entry_id) FROM mc_sends WHERE template_id = ? AND ok = 1', [(int) $t['id']]);
        $isDue = !$t['planned_on'] || $t['planned_on'] <= date('Y-m-d'); ?>
        <li class="<?= $readyIds && $isDue ? 'due' : '' ?>">
          <div class="mc-step-main">
            <b><?= e($t['name']) ?></b>
            <span class="small muted"><?= e(MC_AUDIENCES[$t['audience']] ?? $t['audience']) ?> · planned <?= e($planned($t['planned_on'])) ?> · sent to <?= $sentN ?></span>
          </div>
          <?php if ($readyIds): ?>
            <form method="post" action="/masterclass/send/preview"><?= csrf_field() ?><input type="hidden" name="template_id" value="<?= (int) $t['id'] ?>">
              <?php foreach ($readyIds as $rid): ?><input type="hidden" name="entry_ids[]" value="<?= $rid ?>"><?php endforeach; ?>
              <button class="<?= $isDue ? 'primary ' : '' ?>small">Preview for <?= count($readyIds) ?> ready</button>
            </form>
          <?php else: ?><span class="small muted">No one ready</span><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>
  </section>

  <section class="card">
    <div class="card-head"><h2>Where everyone is</h2><a class="btn small" href="/masterclass?<?= $evq ?>&amp;tab=players">All players</a></div>
    <div class="cc-chips">
      <?php foreach ($filters as $k => [$label]): if ($k === 'all') continue; ?>
        <a class="cc-chip <?= $counts[$k] ? 'member' : '' ?>" href="/masterclass?<?= $evq ?>&amp;tab=players&amp;f=<?= $k ?>"><?= e($label) ?> · <?= (int) $counts[$k] ?></a>
      <?php endforeach; ?>
    </div>
    <?php if (!$rows): ?><p class="mc-empty">No players yet. <a href="/masterclass?<?= $evq ?>&amp;tab=add">Add players</a> from their classes, then send the invitation.</p><?php endif; ?>
  </section>

  <section class="card">
    <div class="card-head"><h2>Money (Maki and Olly's bonus pot)</h2></div>
    <table class="list">
      <tr><td>Paid in so far</td><td class="num"><b><?= money($m['paid']) ?></b></td></tr>
      <tr><td>Venue (Goals)</td><td class="num">− <?= money(mc_setting('cost_venue')) ?></td></tr>
      <tr><td>Assistant coach</td><td class="num">− <?= money(mc_setting('cost_assistant')) ?></td></tr>
      <tr><td>Extras: <?= (int) $m['booked'] ?> × <?= money(mc_setting('cost_per_child')) ?></td><td class="num">− <?= money((float) mc_setting('cost_per_child') * $m['booked']) ?></td></tr>
      <tr><td>Stripe fees (1.5% + 20p a payment)</td><td class="num">− <?= money($m['fees']) ?></td></tr>
      <tr><td><b>Bonus pot</b> (each of 2)</td><td class="num"><b class="<?= $m['pot'] >= 0 ? 'good-text' : 'bad-text' ?>"><?= money($m['pot']) ?></b> (<?= money($m['pot'] / 2) ?>)</td></tr>
    </table>
    <p class="small muted">If everyone still to pay does: <?= money($m['paid'] + $m['outstanding']) ?> in. Costs and price are in Settings.</p>
  </section>

<?php elseif ($tab === 'players'): $shown = array_values(array_filter($rows, $filters[$filter][1])); ?>
  <div class="cc-chips">
    <?php foreach ($filters as $k => [$label]): ?>
      <a class="cc-chip <?= $filter === $k ? 'first' : '' ?>" href="/masterclass?<?= $evq ?>&amp;tab=players&amp;f=<?= $k ?>"><?= e($label) ?> · <?= (int) $counts[$k] ?></a>
    <?php endforeach; ?>
  </div>
  <?php if ($filter === 'going'): ?>
    <p class="mc-lead"><b><?= (int) $m['booked'] + (int) $m['held'] ?> of <?= (int) $m['places'] ?> places taken</b>: <?= (int) $m['booked'] ?> paid, <?= (int) $m['held'] ?> held (still to pay).
      <?= (int) $m['left'] ?> left. <a href="/masterclass/register?<?= $evq ?>">Print the register</a></p>
  <?php elseif ($filter === 'hot'): ?>
    <p class="mc-lead">Parents who are checking dates and coming back to you. They still get the reminder emails. Hold the place on their page when they say yes.</p>
  <?php elseif ($filter === 'no'): ?>
    <p class="mc-lead">Not going for it this time. They get no more Masterclass emails and stay at the bottom of the list. "Back to waiting" undoes it.</p>
  <?php endif; ?>
  <?php if (!$rows): ?>
    <section class="card"><p class="mc-empty">No players yet. <a href="/masterclass?<?= $evq ?>&amp;tab=add">Add players</a> from their classes.</p></section>
  <?php else: ?>
  <form method="post" action="/masterclass/send/preview" class="mc-bulk-form"><?= csrf_field() ?><input type="hidden" name="ev" value="<?= $evId ?>"><input type="hidden" name="f" value="<?= e($filter) ?>">
    <div class="mc-bulk" data-mc-bulk>
      <span><b data-mc-selected>0</b> ticked</span>
      <label>Email <select name="template_id">
        <?php foreach ($activeTpl as $t): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?>
      </select></label>
      <button class="primary small" data-mc-needs-tick>Preview</button>
      <label>or mark as <select name="mark">
        <option value="hot">Hot lead</option><option value="held">Place held</option><option value="declined">Not interested</option><option value="back">Back to waiting</option>
      </select></label>
      <button class="small" formaction="/masterclass/mark" data-mc-needs-tick>Mark</button>
      <span class="small muted">Nothing is sent until you press Send on the next page.</span>
    </div>
    <div class="table-wrap">
      <table class="list mc-table">
        <thead><tr>
          <th><input type="checkbox" data-mc-all aria-label="Tick everyone shown"></th>
          <th>Player</th><th>Parent</th><th>Stage</th><th>Paid</th><th>Next email</th><th>Grp</th>
        </tr></thead>
        <tbody>
        <?php foreach ($shown as $r): $e = $r['e']; $tl = $r['tl']; ?>
          <tr class="<?= e(mc_row_class($e)) ?>">
            <td><input type="checkbox" name="entry_ids[]" value="<?= (int) $e['id'] ?>" data-mc-row aria-label="Tick <?= e($e['child_name']) ?>"></td>
            <td><a href="/masterclass/p/<?= (int) $e['id'] ?>"><b><?= e($e['child_name']) ?></b></a>
              <br><span class="small muted"><?= e($e['class_name'] ?? '') ?><?= $e['picked_by'] ? ' · ' . e($e['picked_by']) : '' ?></span></td>
            <td><?= e($e['parent_name'] ?? '') ?><br><span class="small muted"><?= $e['email'] ? e($e['email']) : '<span class="bad-text">no email</span>' ?></span></td>
            <td><?= $chip($r['stage']) ?><?php if ($tl['last']): ?><br><span class="small muted"><?= e($tl['last']['name']) ?> · <?= e(fdate($tl['last']['sent_at'], 'D j M')) ?></span><?php endif; ?></td>
            <td><?php if (mc_paid($e)): ?><span class="cc-chip paid"><?= money($e['paid_amount']) ?></span><br><span class="small muted"><?= e(MC_METHODS[$e['pay_method']] ?? '') ?> · <?= e(fdate($e['paid_at'], 'j M')) ?></span>
              <?php elseif ((float) $e['paid_amount'] > 0): ?><span class="cc-chip late">Part <?= money($e['paid_amount']) ?></span>
              <?php else: ?><span class="muted"><?= money($e['price']) ?> due</span><?php endif; ?></td>
            <td><?php if ($tl['next']): ?>
                <a class="btn small <?= $tl['due'] ? 'primary' : '' ?>" href="/masterclass/send?e=<?= (int) $e['id'] ?>&amp;t=<?= (int) $tl['next']['id'] ?>"><?= e($tl['next']['name']) ?></a>
                <?php if (!$tl['due']): ?><br><span class="small muted">planned <?= e(fdate($tl['next']['planned_on'], 'D j M')) ?></span><?php endif; ?>
              <?php else: ?><span class="small muted">—</span><?php endif; ?></td>
            <td class="num"><?= $e['grp'] ? (int) $e['grp'] : '' ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$shown): ?><tr><td colspan="7" class="muted">No one here.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </form>
  <?php endif; ?>

<?php elseif ($tab === 'add'): ?>
  <section class="card">
    <div class="card-head"><h2>Add players</h2></div>
    <div class="mc-pick">
      <form method="get" action="/masterclass" class="row"><input type="hidden" name="tab" value="add"><input type="hidden" name="ev" value="<?= $evId ?>">
        <label>From a class
          <select name="class" data-mc-autosubmit>
            <option value="">Choose a class…</option>
            <?php foreach ($classes as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === $classId ? ' selected' : '' ?>><?= e($c['name'] . ($c['lead_coach'] ? ' · ' . $c['lead_coach'] : '')
              . ' (' . (int) $c['kids'] . ' children, ages ' . (int) $c['min_age'] . ((int) $c['max_age'] !== (int) $c['min_age'] ? '–' . (int) $c['max_age'] : '') . ')') ?></option><?php endforeach; ?>
          </select></label>
        <button class="small">Show</button>
        <span class="small muted mc-pick-note"><?= count($classes) ?> weekly classes where the children are <?= (int) $pickLo ?>–<?= (int) $pickHi ?> on average on the day (<a href="/masterclass?<?= $evq ?>&amp;tab=settings">change</a>).</span>
      </form>
      <form method="get" action="/masterclass" class="row"><input type="hidden" name="tab" value="add"><input type="hidden" name="ev" value="<?= $evId ?>">
        <label>Or find a child<input type="search" name="q" value="<?= e($q) ?>" placeholder="Child, parent or email" minlength="2"></label>
        <button class="small">Search</button>
      </form>
    </div>
  </section>

  <?php if ($classId || $q !== ''): $min = (int) mc_setting('age_min'); $max = (int) mc_setting('age_max'); ?>
  <section class="card">
    <form method="post" action="/masterclass/add" class="stack"><?= csrf_field() ?><input type="hidden" name="ev" value="<?= $evId ?>">
      <input type="hidden" name="class" value="<?= (int) $classId ?>">
      <div class="card-head"><h2><?= $chosenClass ? e($chosenClass['name']) : 'Children matching "' . e($q) . '"' ?></h2>
        <span class="small muted">Ages are on the day (<?= e(fdate($date, 'j M')) ?>). <?= $min ?>–<?= $max ?> year olds are highlighted.</span></div>
      <div class="table-wrap"><table class="list mc-table">
        <thead><tr><th><input type="checkbox" data-mc-all aria-label="Tick everyone"></th><th>Child</th><th>Age</th><th>Parent</th><th>Classes</th></tr></thead>
        <tbody>
        <?php foreach ($kids as $k): $fits = $k['age'] !== null && $k['age'] >= $min && $k['age'] <= $max; ?>
          <tr class="<?= $k['mc_id'] ? 'mc-out' : ($fits ? 'mc-fit' : '') ?>">
            <td><?php if ($k['mc_id']): ?><span class="cc-chip paid" title="Already on it">✓</span><?php else: ?><input type="checkbox" name="child_ids[]" value="<?= (int) $k['id'] ?>" data-mc-row aria-label="Tick <?= e($k['first_name']) ?>"><?php endif; ?></td>
            <td><b><?= e(trim($k['first_name'] . ' ' . ($k['last_name'] ?? ''))) ?></b><?= $k['mc_id'] ? ' <a class="small" href="/masterclass/p/' . (int) $k['mc_id'] . '">on the Masterclass</a>' : '' ?></td>
            <td><?= $k['age'] !== null ? (int) $k['age'] : '<span class="muted">?</span>' ?></td>
            <td><?= e($k['family_name'] ?? '') ?><br><span class="small muted"><?= $k['email'] ? e($k['email']) : '<span class="bad-text">no email</span>' ?></span></td>
            <td class="small"><?= e($k['classes'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$kids): ?><tr><td colspan="5" class="muted">No children found.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
      <div class="row">
        <label>Picked by (goes in the invitation)<input name="picked_by" value="<?= e($chosenClass && $chosenClass['lead_coach'] ? 'Coach ' . strtok((string) $chosenClass['lead_coach'], ' ') : '') ?>" placeholder="e.g. Coach Maki" size="16"></label>
        <label>Price (£)<input name="price" inputmode="decimal" value="<?= e(number_format((float) mc_setting('price'), 2, '.', '')) ?>" size="6"></label>
        <label>Add as<select name="status"><option value="picked">Picked (to invite)</option><option value="held">Place held (paying later)</option>
          <option value="hot">Hot lead (checking dates)</option><option value="reserve">Reserve list</option></select></label>
        <button class="primary" data-mc-needs-tick>Add <b data-mc-selected>0</b> ticked</button>
      </div>
      <div class="row">
        <label>Paying on / follow up on<input type="date" name="promise_on"></label>
        <label>Paying by<select name="promise_how"><option value="">—</option><?php foreach (MC_METHODS as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
        <span class="small muted">Only for a held place (when and how they said they'd pay) or a hot lead (when to call back).</span>
      </div>
    </form>
  </section>
  <?php endif; ?>

<?php elseif ($tab === 'emails'): ?>
  <section class="card">
    <div class="card-head"><h2>Emails, in timeline order</h2></div>
    <p class="small muted">Each email has who it's for and a planned date. Ops suggests the next one for each player but never sends on its own.
      Placeholders: <?php foreach (MC_VARS as $v): ?><code>{<?= e($v) ?>}</code> <?php endforeach; ?></p>
    <div class="table-wrap"><table class="list">
      <thead><tr><th>#</th><th>Email</th><th>Subject</th><th>For</th><th>Planned</th><th>Sent to</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($templates as $t): ?>
        <tr class="<?= (int) $t['active'] === 1 ? '' : 'mc-out' ?>">
          <td class="num"><?= (int) $t['sort'] ?></td>
          <td><b><?= e($t['name']) ?></b><?= (int) $t['active'] === 1 ? '' : ' <span class="cc-chip">off</span>' ?></td>
          <td class="small"><?= e($t['subject']) ?></td>
          <td><?= e(MC_AUDIENCES[$t['audience']] ?? $t['audience']) ?></td>
          <td><?= e($planned($t['planned_on'])) ?></td>
          <td class="num"><?= (int) Db::value('SELECT COUNT(DISTINCT entry_id) FROM mc_sends WHERE template_id = ? AND ok = 1', [(int) $t['id']]) ?></td>
          <td><a class="btn small" href="/masterclass/t/<?= (int) $t['id'] ?>">Edit / preview</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <form method="post" action="/masterclass/t/new" class="row mc-newtpl"><?= csrf_field() ?><input type="hidden" name="ev" value="<?= $evId ?>">
      <label>New email<input name="name" placeholder="e.g. Snow update" size="22" required></label>
      <label>Start from<select name="copy"><?php foreach ($templates as $t): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?></select></label>
      <button class="small">Add email</button>
    </form>
  </section>

<?php elseif ($tab === 'settings'): ?>
  <section class="card">
    <div class="card-head"><h2>This Masterclass</h2></div>
    <form method="post" action="/masterclass/settings" class="cc-form stack"><?= csrf_field() ?><input type="hidden" name="ev" value="<?= $evId ?>">
      <div class="row">
        <label>Name<input name="title" value="<?= e(mc_setting('title')) ?>" size="22"></label>
        <label>Date<input type="date" name="event_date" value="<?= e(mc_setting('event_date')) ?>"></label>
        <label>Times {time}<input name="times" value="<?= e(mc_setting('times')) ?>" size="14"></label>
        <label>Book by {deadline}<input name="deadline" value="<?= e(mc_setting('deadline')) ?>" size="18"></label>
      </div>
      <div class="row">
        <label>Run by {coaches}<input name="coaches" value="<?= e(mc_setting('coaches')) ?>" placeholder="e.g. Maki and Olly" size="22"></label>
        <label>Status<select name="ev_status"><option value="open"<?= $ev['status'] === 'open' ? ' selected' : '' ?>>Open</option><option value="finished"<?= $ev['status'] !== 'open' ? ' selected' : '' ?>>Finished</option></select></label>
      </div>
      <div class="row">
        <label>Price per child (£)<input name="price" inputmode="decimal" value="<?= e(mc_setting('price')) ?>" size="6"></label>
        <label class="inline"><input type="checkbox" name="apply_price" value="1"> Also change it for everyone not paid yet</label>
        <label>Places<input name="places" inputmode="numeric" value="<?= (int) mc_setting('places') ?>" size="4"></label>
        <label>Ages from<input name="age_min" inputmode="numeric" value="<?= (int) mc_setting('age_min') ?>" size="3"></label>
        <label>to<input name="age_max" inputmode="numeric" value="<?= (int) mc_setting('age_max') ?>" size="3"></label>
        <label>Class list: average age from<input name="pick_age_min" inputmode="numeric" value="<?= (int) mc_setting('pick_age_min') ?>" size="3"></label>
        <label>to<input name="pick_age_max" inputmode="numeric" value="<?= (int) mc_setting('pick_age_max') ?>" size="3"></label>
      </div>
      <div class="row">
        <label>Venue cost (£)<input name="cost_venue" inputmode="decimal" value="<?= e(mc_setting('cost_venue')) ?>" size="6"></label>
        <label>Assistant coach (£)<input name="cost_assistant" inputmode="decimal" value="<?= e(mc_setting('cost_assistant')) ?>" size="6"></label>
        <label>Extras per child (£)<input name="cost_per_child" inputmode="decimal" value="<?= e(mc_setting('cost_per_child')) ?>" size="6"></label>
      </div>
      <h3>Links in the emails</h3>
      <label>Stripe payment link {link}<input name="stripe_link" value="<?= e(mc_setting('stripe_link')) ?>" placeholder="https://buy.stripe.com/…" class="mc-wide"></label>
      <p class="small muted">Each family gets their own version of this link, so their payment ticks off the right child by itself.
        Stripe link ID: <?= mc_setting('stripe_link_id') !== '' ? '<b>' . e(mc_setting('stripe_link_id')) . '</b>' : 'not known yet' ?> (found from Stripe when you save, or after the first payment).
        It lets Ops recognise payments made through the plain link too.</p>
      <input type="hidden" name="stripe_link_id" value="<?= e(mc_setting('stripe_link_id')) ?>">
      <label>Gift voucher download {voucher}<input name="voucher_link" value="<?= e(mc_setting('voucher_link')) ?>" placeholder="https://… (the printable voucher)" class="mc-wide"></label>
      <p class="small muted">While this is empty, the voucher box is left out of the booked and joining emails.</p>
      <h3>Shared by every Masterclass</h3>
      <label>Badge picture {badge}<input name="badge_url" value="<?= e(mc_setting('badge_url')) ?>" class="mc-wide"></label>
      <label>Send from mailbox<input name="from_box" value="<?= e(mc_setting('from_box')) ?>" size="10"> <span class="small muted">@catalansoccer.com
        <?= $box ? '· found in Ops Mail' : '<span class="bad-text">· not found in Ops Mail</span>' ?></span></label>
      <label>Notes<textarea name="notes" rows="3"><?= e(mc_setting('notes')) ?></textarea></label>
      <div><button class="primary">Save</button></div>
    </form>
  </section>

  <section class="card">
    <div class="card-head"><h2>Who can open the Masterclass</h2></div>
    <form method="post" action="/masterclass/access" class="stack"><?= csrf_field() ?>
      <div class="mc-users">
        <?php foreach ($users as $u): ?><label class="inline"><input type="checkbox" name="users[]" value="<?= (int) $u['id'] ?>"<?= $u['on_mc'] ? ' checked' : '' ?>> <?= e($u['name']) ?></label><?php endforeach; ?>
      </div>
      <div><button class="small">Save access</button></div>
    </form>
  </section>
<?php endif; ?>
</div>
<script src="/assets/masterclass.js?v=1" defer></script>
