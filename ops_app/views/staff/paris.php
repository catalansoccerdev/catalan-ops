<?php
/* Paris 2027 (6 Nov 2026), camp look. Needs $tab, $groups, $coaches, $costs, $sessions, $money, $byTeam, $byCat, $settings, $staff, $plans, $users. */
$m = $money;
$tabs = ['overview' => 'Overview', 'teams' => 'Schools & teams', 'coaches' => 'Coaches & wages', 'sessions' => 'Sessions', 'costs' => 'Costs'];
$coachOpts = function ($sel) use ($coaches) {
    $h = '<option value="">—</option>';
    foreach ($coaches as $c) {
        $h .= '<option value="' . (int) $c['id'] . '"' . ((string) $sel === (string) $c['id'] ? ' selected' : '') . '>' . e($c['name']) . '</option>';
    }
    return $h;
};
$coachChecks = function (array $sel) use ($coaches) {
    if (!$coaches) {
        return '<span class="small muted">Add coaches to the roster first.</span>';
    }
    $h = '<span class="paris-checks">';
    foreach ($coaches as $c) {
        $h .= '<label class="inline"><input type="checkbox" name="coach_ids[]" value="' . (int) $c['id'] . '"' . (in_array((int) $c['id'], $sel, true) ? ' checked' : '') . '> ' . e($c['name']) . '</label>';
    }
    return $h . '</span>';
};
$teamOpts = function ($sel, bool $blank = false) {
    $h = $blank ? '<option value="">All / mixed</option>' : '';
    foreach (PARIS_TEAMS as $t) {
        $h .= '<option' . ($sel === $t ? ' selected' : '') . '>' . e($t) . '</option>';
    }
    return $h;
};
$groupOpts = function ($sel) use ($groups) {
    $h = '<option value="">—</option>';
    foreach ($groups as $g) {
        $h .= '<option value="' . (int) $g['id'] . '"' . ((string) $sel === (string) $g['id'] ? ' selected' : '') . '>' . e($g['school'] . ' · ' . $g['team']) . '</option>';
    }
    return $h;
};
$planOpts = function ($sel) use ($plans) {
    $h = '<option value="">— no plan —</option>';
    foreach ([1 => 'Paris 2027 plans', 0 => 'Other plans'] as $flag => $label) {
        $list = array_filter($plans, fn($p) => (int) $p['paris'] === $flag);
        if (!$list) {
            continue;
        }
        $h .= '<optgroup label="' . $label . '">';
        foreach ($list as $p) {
            $h .= '<option value="' . (int) $p['id'] . '"' . ((string) $sel === (string) $p['id'] ? ' selected' : '') . '>' . e($p['title']) . ($p['status'] !== 'published' ? ' (draft)' : '') . '</option>';
        }
        $h .= '</optgroup>';
    }
    return $h;
};
$num = fn($v) => e(rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'));
$mon = fn($v) => e(number_format((float) $v, 2, '.', ''));
$teamChip = fn(?string $t) => $t ? '<span class="cc-chip ' . (str_contains($t, 'Girls') ? 'member' : 'early') . '">' . e($t) . '</span>' : '<span class="cc-chip">All</span>';
?>
<div class="cc cc-page cc-skin paris">
  <div class="cc-head">
    <div>
      <h1>Paris 2027</h1>
      <p class="muted small"><?= e($settings['client'] ?: 'Client not set') ?>
        <?php if ($settings['start']): ?> · <?= e(fdate($settings['start'], 'D j M Y')) ?><?= $settings['end'] ? ' to ' . e(fdate($settings['end'], 'D j M Y')) : '' ?><?php endif; ?>
        · <?= money($m['fee']) ?> per child</p>
    </div>
  </div>

  <nav class="audiences" aria-label="Paris sections">
    <?php foreach ($tabs as $k => $label): ?><a href="/paris?tab=<?= $k ?>" class="<?= $tab === $k ? 'active' : '' ?>"><?= e($label) ?></a><?php endforeach; ?>
  </nav>

  <div class="cc-stats">
    <div class="cc-stat sun"><b><?= money($m['income']) ?></b><span>Income · <?= (int) $m['billed'] ?> × <?= money($m['fee']) ?></span></div>
    <div class="cc-stat"><b><?= money($m['wages']) ?></b><span>Coach wages</span></div>
    <div class="cc-stat"><b><?= money($m['costs']) ?></b><span>Costs</span></div>
    <div class="cc-stat <?= $m['profit'] >= 0 ? 'go' : 'owe' ?>"><b><?= money($m['profit']) ?></b><span>Profit<?= $m['income'] > 0 ? ' · ' . round($m['profit'] / $m['income'] * 100) . '%' : '' ?></span></div>
  </div>

<?php if ($tab === 'overview'): ?>
  <section class="card">
    <div class="card-head"><h2>Profit</h2></div>
    <table class="list">
      <tr><td>Income: <?= (int) $m['billed'] ?> children × <?= money($m['fee']) ?></td><td class="num"><b><?= money($m['income']) ?></b></td></tr>
      <tr><td>Coach wages (<?= count($coaches) ?> on the roster)</td><td class="num">− <?= money($m['wages']) ?></td></tr>
      <?php foreach ($byCat as $cat => $amt): ?><tr><td><?= e($cat) ?></td><td class="num">− <?= money($amt) ?></td></tr><?php endforeach; ?>
      <tr><td><b>Profit</b></td><td class="num"><b class="<?= $m['profit'] >= 0 ? 'good-text' : 'bad-text' ?>"><?= money($m['profit']) ?></b></td></tr>
    </table>
    <p class="small muted">Costs paid so far <?= money($m['costs_paid']) ?> of <?= money($m['costs']) ?>.
      Income is worked out on <?= $settings['bill_on'] === 'allocated' ? 'the children put into school groups' : 'the expected number of children' ?> (change it below).</p>
  </section>

  <section class="card">
    <div class="card-head"><h2>Children by team</h2><a class="btn small" href="/paris?tab=teams">Schools &amp; teams</a></div>
    <p class="small muted"><?= (int) $m['allocated'] ?> of <?= (int) $m['expected'] ?> children put into school groups.</p>
    <div class="paris-teams">
      <?php foreach ($byTeam as $t => $b): ?>
        <div class="cc-camp">
          <div class="top"><h3><?= e($t) ?></h3><?= $teamChip($t) ?></div>
          <div class="nums"><span><b><?= (int) $b['children'] ?></b> children</span><span><?= (int) $b['groups'] ?> school<?= $b['groups'] === 1 ? '' : 's' ?></span></div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <?php $upcoming = array_slice(array_values(array_filter($sessions, fn($s) => $s['day'] >= date('Y-m-d'))), 0, 6); if ($upcoming): ?>
  <section class="card">
    <div class="card-head"><h2>Next sessions</h2><a class="btn small" href="/paris?tab=sessions">All sessions</a></div>
    <?php foreach ($upcoming as $s): ?>
      <div class="cc-staff"><span class="role coach"><?= e(fdate($s['day'], 'D j M')) ?></span><span class="name"><?= e(paris_t($s['start_time'])) ?> · <?= e($s['school'] ?: ($s['team'] ?: 'All teams')) ?></span><span class="hrs"><?= e($s['coach_names'] ?? '') ?></span></div>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

  <section class="card">
    <div class="card-head"><h2>Project details</h2></div>
    <form method="post" action="/paris/settings" class="cc-form stack"><?= csrf_field() ?>
      <div class="row">
        <label>Client<input name="client" value="<?= e($settings['client']) ?>" placeholder="Who's paying us"></label>
        <label>Fee per child (£)<input name="fee_per_child" inputmode="decimal" value="<?= $mon($m['fee']) ?>" size="7"></label>
        <label>Expected children<input name="expected_children" inputmode="numeric" value="<?= (int) $m['expected'] ?>" size="6"></label>
        <label>Uniform per coach (£)<input name="uniform_per_coach" inputmode="decimal" value="<?= $mon($m['uniform_each']) ?>" size="6"></label>
      </div>
      <div class="row">
        <label>First day<input type="date" name="start_date" value="<?= e($settings['start']) ?>"></label>
        <label>Last day<input type="date" name="end_date" value="<?= e($settings['end']) ?>"></label>
        <label>Work out income on
          <select name="bill_on"><option value="expected"<?= $settings['bill_on'] === 'expected' ? ' selected' : '' ?>>Expected children</option>
            <option value="allocated"<?= $settings['bill_on'] === 'allocated' ? ' selected' : '' ?>>Children in school groups</option></select></label>
      </div>
      <label>Notes<textarea name="notes" rows="3"><?= e($settings['notes']) ?></textarea></label>
      <div><button class="primary">Save</button></div>
    </form>
  </section>

  <?php if ($users): ?>
  <section class="card">
    <div class="card-head"><h2>Who can open Paris 2027</h2></div>
    <form method="post" action="/paris/access" class="stack"><?= csrf_field() ?>
      <div class="row paris-users">
        <?php foreach ($users as $u): ?><label class="inline"><input type="checkbox" name="users[]" value="<?= (int) $u['id'] ?>"<?= (int) $u['paris_access'] === 1 ? ' checked' : '' ?><?= (int) $u['id'] === (int) Auth::id() ? ' disabled checked' : '' ?>> <?= e($u['name']) ?></label><?php endforeach; ?>
      </div>
      <div><button class="small">Save access</button></div>
    </form>
  </section>
  <?php endif; ?>

<?php elseif ($tab === 'teams'): ?>
  <?php foreach (PARIS_TEAMS as $t): $rows = array_values(array_filter($groups, fn($g) => $g['team'] === $t)); ?>
  <section class="card">
    <div class="card-head"><h2><?= e($t) ?></h2><span class="muted small"><?= (int) $byTeam[$t]['children'] ?> children · <?= count($rows) ?> school<?= count($rows) === 1 ? '' : 's' ?></span></div>
    <?php if (!$rows): ?><p class="muted small">No schools in this team yet.</p><?php else: ?>
    <div class="table-wrap"><table class="list">
      <thead><tr><th>School</th><th class="num">Children</th><th>Coach</th><th>Contact</th><th></th></tr></thead>
      <?php foreach ($rows as $g): ?>
        <tr><td><b><?= e($g['school']) ?></b><?= $g['notes'] ? '<br><span class="small muted">' . e($g['notes']) . '</span>' : '' ?></td>
          <td class="num"><?= (int) $g['children'] ?></td><td><?= e($g['coach_name'] ?? '—') ?></td><td class="small"><?= e((string) $g['contact']) ?></td>
          <td class="nowrap">
            <details><summary class="btn small">Edit</summary>
              <form method="post" action="/paris/groups" class="cc-form stack"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $g['id'] ?>">
                <label>School<input name="school" value="<?= e($g['school']) ?>" required></label>
                <div class="row"><label>Team<select name="team"><?= $teamOpts($g['team']) ?></select></label>
                  <label>Children<input name="children" inputmode="numeric" value="<?= (int) $g['children'] ?>" size="5"></label>
                  <label>Coach<select name="coach_id"><?= $coachOpts($g['coach_id']) ?></select></label></div>
                <label>Contact<input name="contact" value="<?= e((string) $g['contact']) ?>" placeholder="Teacher, phone or email"></label>
                <label>Notes<input name="notes" value="<?= e((string) $g['notes']) ?>"></label>
                <div class="row"><button class="primary small">Save</button></div>
              </form>
              <form method="post" action="/paris/groups/<?= (int) $g['id'] ?>/delete" data-confirm="Remove <?= e($g['school']) ?> (<?= e($t) ?>)?"><?= csrf_field() ?><button class="small danger">Remove</button></form>
            </details></td></tr>
      <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
  </section>
  <?php endforeach; ?>
  <section class="card">
    <h2>Add a school group</h2>
    <form method="post" action="/paris/groups" class="cc-form stack"><?= csrf_field() ?>
      <div class="row">
        <label>School<input name="school" required placeholder="School name"></label>
        <label>Team<select name="team"><?= $teamOpts('') ?></select></label>
        <label>Children<input name="children" inputmode="numeric" size="5" required></label>
        <label>Coach<select name="coach_id"><?= $coachOpts('') ?></select></label>
      </div>
      <div class="row"><label>Contact<input name="contact" placeholder="Teacher, phone or email"></label><label>Notes<input name="notes"></label></div>
      <div><button class="primary">Add school</button></div>
    </form>
  </section>

<?php elseif ($tab === 'coaches'): ?>
  <section class="card">
    <div class="card-head"><h2>Roster</h2><span class="muted small"><?= count($coaches) ?> coach<?= count($coaches) === 1 ? '' : 'es' ?> · wages <?= money($m['wages']) ?></span></div>
    <?php if (!$coaches): ?><p class="muted">Nobody on the Paris roster yet. Add coaches below.</p><?php endif; ?>
    <?php foreach ($coaches as $c): $w = paris_wage($c); ?>
      <div class="cc-staff">
        <span class="role <?= $c['role'] === 'lead' ? 'lead' : 'coach' ?>"><?= e(PARIS_ROLES[$c['role']] ?? 'Coach') ?></span>
        <span class="name"><?= e($c['name']) ?><?= $c['staff_id'] ? '' : ' <span class="small muted">(not in Ops, so can\'t see Paris in the coach area)</span>' ?>
          <br><span class="small muted">Flat fee <?= money($c['fee']) ?><?= (float) $c['extras'] > 0 ? ' + ' . money($c['extras']) . ' extras' : '' ?>
          · <?= (int) $c['sessions'] ?> session<?= (int) $c['sessions'] === 1 ? '' : 's' ?> on <?= (int) $c['session_days'] ?> day<?= (int) $c['session_days'] === 1 ? '' : 's' ?><?= $c['notes'] ? ' · ' . e($c['notes']) : '' ?></span></span>
        <span class="hrs"><b><?= money($w) ?></b></span>
        <details><summary class="btn small">Edit</summary>
          <form method="post" action="/paris/coaches" class="cc-form stack"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
            <div class="row"><label>Name<input name="name" value="<?= e($c['name']) ?>"></label>
              <label>Role<select name="role"><?php foreach (PARIS_ROLES as $rk => $rl): ?><option value="<?= $rk ?>"<?= $c['role'] === $rk ? ' selected' : '' ?>><?= $rl ?></option><?php endforeach; ?></select></label></div>
            <div class="row"><label>Linked Ops coach (so they can see Paris in the coach area)<select name="staff_id"><option value="">— not in Ops —</option><?php foreach ($staff as $st): ?><option value="<?= (int) $st['id'] ?>"<?= (int) $c['staff_id'] === (int) $st['id'] ? ' selected' : '' ?>><?= e($st['name']) ?></option><?php endforeach; ?></select></label></div>
            <div class="row"><label>Flat fee (£)<input name="fee" inputmode="decimal" value="<?= $mon($c['fee']) ?>" size="8"></label>
              <label>Extras (£)<input name="extras" inputmode="decimal" value="<?= $mon($c['extras']) ?>" size="7" title="Expenses, bonus…"></label></div>
            <div class="row"><label>Phone<input name="phone" value="<?= e((string) $c['phone']) ?>"></label><label>Notes<input name="notes" value="<?= e((string) $c['notes']) ?>"></label></div>
            <div><button class="primary small">Save</button></div>
          </form>
          <form method="post" action="/paris/coaches/<?= (int) $c['id'] ?>/delete" data-confirm="Take <?= e($c['name']) ?> off the Paris roster? Their wages come off and their sessions are left without a coach."><?= csrf_field() ?><button class="small danger">Remove from roster</button></form>
        </details>
      </div>
    <?php endforeach; ?>
  </section>
  <section class="card">
    <h2>Add to the roster</h2>
    <form method="post" action="/paris/coaches" class="cc-form stack"><?= csrf_field() ?>
      <div class="row">
        <label>Ops coach<select name="staff_id"><option value="">— not in Ops —</option><?php foreach ($staff as $st): ?><option value="<?= (int) $st['id'] ?>"><?= e($st['name']) ?></option><?php endforeach; ?></select></label>
        <label>or name<input name="name" placeholder="If they're not in Ops"></label>
        <label>Role<select name="role"><?php foreach (PARIS_ROLES as $rk => $rl): ?><option value="<?= $rk ?>"<?= $rk === 'coach' ? ' selected' : '' ?>><?= $rl ?></option><?php endforeach; ?></select></label>
      </div>
      <div class="row">
        <label>Flat fee (£)<input name="fee" inputmode="decimal" size="8" required></label>
        <label>Extras (£)<input name="extras" inputmode="decimal" size="7" placeholder="0"></label>
        <label>Phone<input name="phone"></label>
      </div>
      <label>Notes<input name="notes" placeholder="e.g. passport checked, travelling from Leeds"></label>
      <div><button class="primary">Add coach</button></div>
    </form>
    <p class="small muted">Wages = each coach's own flat fee for the trip + any extras (expenses, bonus). They come off the Paris profit only (not the weekly wage bill).</p>
  </section>

<?php elseif ($tab === 'sessions'): ?>
  <?php $days = []; foreach ($sessions as $s) { $days[$s['day']][] = $s; } ?>
  <?php if (!$days): ?><section class="card"><p class="muted">No sessions on the schedule yet.</p></section><?php endif; ?>
  <?php foreach ($days as $d => $list): ?>
  <section class="card">
    <div class="card-head"><h2><?= e(fdate($d, 'l j F')) ?></h2><span class="muted small"><?= count($list) ?> session<?= count($list) === 1 ? '' : 's' ?></span></div>
    <div class="table-wrap"><table class="list">
      <thead><tr><th>Time</th><th>Team</th><th>School</th><th>Coach</th><th>Venue</th><th>Session plan</th><th></th></tr></thead>
      <?php foreach ($list as $s): ?>
        <tr><td class="nowrap"><b><?= e(paris_t($s['start_time'])) ?></b><?= $s['end_time'] ? '–' . e(paris_t($s['end_time'])) : '' ?></td>
          <td><?= $teamChip($s['team']) ?></td><td><?= e($s['school'] ?? '—') ?></td><td><?= e($s['coach_names'] ?: '—') ?></td><td><?= e((string) $s['venue']) ?></td>
          <td><?= $s['plan_id'] ? '<a href="/plans/' . (int) $s['plan_id'] . '/edit">' . e($s['plan_title'] ?? 'Plan') . '</a>' : '' ?><?= $s['notes'] ? '<br><span class="small muted">' . e($s['notes']) . '</span>' : '' ?></td>
          <td class="nowrap"><details><summary class="btn small">Edit</summary>
            <form method="post" action="/paris/sessions" class="cc-form stack"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
              <div class="row"><label>Day<input type="date" name="day" value="<?= e($s['day']) ?>" required></label>
                <label>Starts<input type="time" name="start_time" value="<?= e(substr((string) $s['start_time'], 0, 5)) ?>" required></label>
                <label>Ends<input type="time" name="end_time" value="<?= e(substr((string) $s['end_time'], 0, 5)) ?>"></label></div>
              <div class="row"><label>Team<select name="team"><?= $teamOpts((string) $s['team'], true) ?></select></label>
                <label>School<select name="group_id"><?= $groupOpts($s['group_id']) ?></select></label>
</div>
              <div class="row"><label>Coaches<?= $coachChecks($s['coach_ids']) ?></label></div>
              <div class="row"><label>Venue<input name="venue" value="<?= e((string) $s['venue']) ?>"></label>
                <label>Session plan<select name="plan_id"><?= $planOpts($s['plan_id']) ?></select></label></div>
              <label>Notes<input name="notes" value="<?= e((string) $s['notes']) ?>"></label>
              <div><button class="primary small">Save</button></div>
            </form>
            <form method="post" action="/paris/sessions/<?= (int) $s['id'] ?>/delete" data-confirm="Remove this session?"><?= csrf_field() ?><button class="small danger">Remove</button></form>
          </details></td></tr>
      <?php endforeach; ?>
    </table></div>
  </section>
  <?php endforeach; ?>
  <section class="card">
    <h2>Add a session</h2>
    <form method="post" action="/paris/sessions" class="cc-form stack"><?= csrf_field() ?>
      <div class="row">
        <label>Day<input type="date" name="day" value="<?= e($settings['start']) ?>" required></label>
        <label>Starts<input type="time" name="start_time" required></label>
        <label>Ends<input type="time" name="end_time"></label>
      </div>
      <div class="row">
        <label>Team<select name="team"><?= $teamOpts('', true) ?></select></label>
        <label>School<select name="group_id"><?= $groupOpts('') ?></select></label>
      </div>
      <div class="row"><label>Coaches<?= $coachChecks([]) ?></label></div>
      <div class="row">
        <label>Venue<input name="venue" placeholder="Pitch / ground"></label>
        <label>Session plan<select name="plan_id"><?= $planOpts('') ?></select></label>
      </div>
      <label>Notes<input name="notes"></label>
      <div><button class="primary">Add session</button></div>
    </form>
    <p class="small muted">Build Paris plans in <a href="/plans/new">Sessions → New session</a> and choose the topic <b>Paris 2027</b>. They're hidden from the normal coach catalogue and only coaches on the Paris roster see them, in the coach area's Paris 2027 tab, along with the sessions they're ticked on. Choosing a school fills in its team.</p>
  </section>

<?php elseif ($tab === 'costs'): ?>
  <section class="card">
    <div class="card-head"><h2>Costs</h2><span class="muted small"><?= money($m['costs']) ?> total · <?= money($m['costs_paid']) ?> paid · <?= money($m['costs'] - $m['costs_paid']) ?> to pay</span></div>
    <?php if ($m['uniform_each'] > 0): ?><p class="small"><b>Coach uniform: <?= money($m['uniform']) ?></b> <span class="muted">(<?= count($coaches) ?> coach<?= count($coaches) === 1 ? '' : 'es' ?> on the roster × <?= money($m['uniform_each']) ?>, added automatically; change the amount on the Overview)</span></p><?php endif; ?>
    <?php if (!$costs): ?><p class="muted">No other costs added yet.</p><?php else: ?>
    <div class="table-wrap"><table class="list">
      <thead><tr><th>Date</th><th>What</th><th>Category</th><th class="num">Amount</th><th>Paid</th><th></th></tr></thead>
      <?php foreach ($costs as $c): ?>
        <tr><td class="nowrap"><?= e(fdate($c['spent_on'], 'j M Y')) ?></td><td><?= e($c['description']) ?></td><td><?= e($c['category']) ?></td>
          <td class="num"><b><?= money($c['amount']) ?></b></td>
          <td><?= $c['paid'] ? '<span class="cc-chip paid">Paid</span>' : '<span class="cc-chip owes">To pay</span>' ?></td>
          <td class="nowrap"><details><summary class="btn small">Edit</summary>
            <form method="post" action="/paris/costs" class="cc-form stack"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
              <div class="row"><label>Date<input type="date" name="spent_on" value="<?= e((string) $c['spent_on']) ?>"></label>
                <label>Category<select name="category"><?php foreach (PARIS_COST_CATS as $cat): ?><option<?= $c['category'] === $cat ? ' selected' : '' ?>><?= e($cat) ?></option><?php endforeach; ?></select></label>
                <label>Amount (£)<input name="amount" inputmode="decimal" value="<?= $mon($c['amount']) ?>" size="8"></label></div>
              <label>What<input name="description" value="<?= e($c['description']) ?>" required></label>
              <label class="inline"><input type="checkbox" name="paid" value="1"<?= $c['paid'] ? ' checked' : '' ?>> Paid</label>
              <div><button class="primary small">Save</button></div>
            </form>
            <form method="post" action="/paris/costs/<?= (int) $c['id'] ?>/delete" data-confirm="Remove this cost?"><?= csrf_field() ?><button class="small danger">Remove</button></form>
          </details></td></tr>
      <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
  </section>
  <section class="card">
    <h2>Add a cost</h2>
    <form method="post" action="/paris/costs" class="cc-form stack"><?= csrf_field() ?>
      <div class="row">
        <label>Date<input type="date" name="spent_on"></label>
        <label>Category<select name="category"><?php foreach (PARIS_COST_CATS as $cat): ?><option><?= e($cat) ?></option><?php endforeach; ?></select></label>
        <label>Amount (£)<input name="amount" inputmode="decimal" size="8" required></label>
      </div>
      <label>What<input name="description" required placeholder="e.g. Eurostar for 8 coaches"></label>
      <label class="inline"><input type="checkbox" name="paid" value="1"> Already paid</label>
      <div><button class="primary">Add cost</button></div>
    </form>
  </section>
<?php endif; ?>
</div>
