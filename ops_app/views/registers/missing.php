<p class="crumbs"><a href="/">Dashboard</a></p>
<div class="card-head">
  <h1>Registers to chase</h1>
  <a class="btn" href="/coach/registers">Open coach registers</a>
</div>
<p class="muted">Classes that ran in the last <?= CREG_DAYS ?> days (from <?= e(fdate($from)) ?>, when coach registers started) with no register yet. Coaches submit them at <b>ops.catalansoccer.com/coach/registers</b>. If a class didn't run (half term, weather), mark it here so it stops showing.</p>

<?php if (!$byDate): ?><section class="card"><p class="muted">All registers are in. Nothing to chase.</p></section><?php endif; ?>

<?php foreach ($byDate as $d => $rows): ?>
<section class="card">
  <div class="card-head">
    <h2><?= e(fdate($d, 'l j M Y')) ?> <span class="muted small"><?= count($rows) ?> missing</span></h2>
    <details class="confirm"><summary>All didn't run…</summary>
      <form method="post" action="/registers/no-session" class="inline-form"><?= csrf_field() ?>
        <input type="hidden" name="date" value="<?= e($d) ?>">
        <input name="reason" maxlength="120" placeholder="Half term" aria-label="Reason">
        <button class="small">Mark all <?= count($rows) ?> as didn't run</button>
      </form>
    </details>
  </div>
  <table class="list">
    <?php foreach ($rows as $r): ?>
    <tr>
      <td><a href="/classes/<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a><?php if ($r['coaches']): ?><div class="small muted">Rota: <?= e($r['coaches']) ?></div><?php endif; ?></td>
      <td class="num nowrap"><?= (int) $r['enrolled'] ?> enrolled</td>
      <td class="num nowrap">
        <a class="btn small" href="/classes/<?= (int) $r['id'] ?>/register?date=<?= e($d) ?>">Take register</a>
        <form method="post" action="/registers/no-session" class="inline-form"><?= csrf_field() ?>
          <input type="hidden" name="date" value="<?= e($d) ?>"><input type="hidden" name="programme_id" value="<?= (int) $r['id'] ?>">
          <button class="small">Didn't run</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
</section>
<?php endforeach; ?>

<section class="card">
  <h2>Trial players added by coaches</h2>
  <table class="list">
    <thead><tr><th>Date</th><th>Child</th><th>Parent</th><th>Class</th><th>Coach</th></tr></thead>
    <?php foreach ($recentTrials as $t): ?>
    <tr>
      <td class="nowrap"><?= e(fdate($t['session_date'], 'D j M')) ?></td>
      <td><?= e(trim($t['child_first'] . ' ' . $t['child_last'])) ?><?= $t['child_age'] ? ' <span class="muted small">age ' . e($t['child_age']) . '</span>' : '' ?><?= $t['new_family'] ? ' <span class="badge warn">New</span>' : '' ?></td>
      <td><?php if ($t['family_id']): ?><a href="/families/<?= (int) $t['family_id'] ?>"><?= e($t['parent_name'] ?: 'Family') ?></a><?php else: ?><?= e($t['parent_name'] ?? '') ?><?php endif; ?><?= $t['phone'] ? ' · <a href="tel:' . e($t['phone']) . '">' . e($t['phone']) . '</a>' : '' ?></td>
      <td class="small"><a href="/classes/<?= (int) $t['programme_id'] ?>"><?= e($t['class_name']) ?></a></td>
      <td><?= e($t['coach_name'] ?? '') ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$recentTrials): ?><tr><td colspan="5" class="muted">None yet.</td></tr><?php endif; ?>
  </table>
</section>
