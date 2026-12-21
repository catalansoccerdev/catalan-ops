<?php
$v = fn($f) => @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . $f) ?: 1;
$pid = (int) $class['id'];
$here = count(array_filter($children, fn($c) => $c['attended'] === 1 || $c['attended'] === '1'));
?>
<script src="/assets/coachreg.js?v=<?= $v('/assets/coachreg.js') ?>" defer></script>
<header class="cl-top"><meta charset="utf-8">
  <div>
    <a class="cl-back" href="/coach/registers?date=<?= e($date) ?>">← Registers</a>
    <div class="cl-eyebrow"><?= e(fdate($date, 'l j F')) ?><?= $time ? ' · ' . e($time) : '' ?></div>
    <h1 class="cl-reg-title"><?= e($class['name']) ?></h1>
    <?php if ($coachNames): ?><p class="cl-muted">On the rota: <?= e($coachNames) ?></p><?php endif; ?>
  </div>
</header>

<main class="cl-wrap cl-register">
<?php if ($locked): ?>
  <div class="cl-done">
    <?php if ($session['no_session']): ?>
      <p><b>Marked as didn't run</b><?= $session['no_session_reason'] ? ': ' . e($session['no_session_reason']) : '' ?><?= $session['coach_name'] ? ' · by ' . e($session['coach_name']) : '' ?></p>
    <?php else: ?>
      <p><b>Register submitted</b> · <?= $here ?> here, <?= count($children) - $here ?> absent<?= $session['coach_name'] ? ' · by ' . e($session['coach_name']) : ($session['source'] === 'ops' ? ' · taken by the office' : '') ?><?= $session['submitted_at'] ? ' · ' . e(fdate($session['submitted_at'], 'D j M H:i')) : '' ?></p>
    <?php endif; ?>
    <p class="cl-muted small">It's locked now. If something needs changing, tell the office.</p>
  </div>
  <?php if (!$session['no_session']): ?>
  <div class="cl-rows">
    <?php foreach ($children as $c): $a = $c['attended']; ?>
      <div class="cl-row">
        <span class="who"><?= e(trim($c['first_name'] . ' ' . $c['last_name'])) ?><?= $c['guest'] ? ' <b class="cl-tag">Trial / guest</b>' : '' ?><?= in_array((int) $c['id'], $medalsNow, true) ? ' <b class="cl-tag award">🏅 Medal</b>' : '' ?><?= in_array((int) $c['id'], $starsNow, true) ? ' <b class="cl-tag award">⭐ Player of the Week</b>' : '' ?></span>
        <span class="mark <?= $a === null ? '' : ((int) $a ? 'yes' : 'no') ?>"><?= $a === null ? '—' : ((int) $a ? 'Here' : 'Absent') ?></span>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
<?php else: ?>
  <form method="post" action="/coach/registers/<?= $pid ?>" id="reg-form" class="cl-regform">
    <?= csrf_field() ?>
    <input type="hidden" name="date" value="<?= e($date) ?>">
    <div class="cl-regbar">
      <button type="button" class="cl-btn" data-all-here>Everyone here</button>
      <span class="cl-count" id="reg-count" aria-live="polite"><?= count($children) ?> to mark</span>
    </div>
    <?php if (!$children): ?><p class="cl-muted">Nobody is enrolled in this class yet. Add any trial players below.</p><?php endif; ?>
    <?php $medalOk = medals_allowed($class, $date); if (!$medalOk): ?><p class="cl-muted small">🏅 <?= e(medals_rule_text($class)) ?></p><?php endif; ?>
    <div class="cl-rows">
      <?php foreach ($children as $c): $cid = (int) $c['id']; ?>
        <div class="cl-row" data-child>
          <div class="who">
            <?= e(trim($c['first_name'] . ' ' . $c['last_name'])) ?>
            <?= !empty($c['trial']) ? ' <b class="cl-tag todo">Trial</b>' : '' ?>
            <?php if (trim((string) $c['medical_info']) !== ''): ?>
              <details class="cl-med"><summary>Medical</summary><p><?= nl2br(e($c['medical_info'])) ?></p></details>
            <?php endif; ?>
          </div>
          <div class="cl-toggle" role="radiogroup" aria-label="<?= e($c['first_name']) ?>">
            <label class="here"><input type="radio" name="attended[<?= $cid ?>]" value="1"> Here</label>
            <label class="away"><input type="radio" name="attended[<?= $cid ?>]" value="0"> Absent</label>
          </div>
          <?php $mh = $medalHist[$cid] ?? null; $sh = $starHist[$cid] ?? null; ?>
          <div class="cl-awards">
            <label class="cl-award"<?= $medalOk ? '' : ' hidden' ?>><input type="checkbox" name="medal[<?= $cid ?>]" value="1" disabled<?= $medalOk ? '' : ' data-medal-off' ?>> 🏅 Medal</label>
            <label class="cl-award"><input type="checkbox" name="star[<?= $cid ?>]" value="1" disabled> ⭐ Player of the Week</label>
            <?php if ($mh || $sh): ?><span class="cl-award-hist"><?= $mh ? '🏅 ' . (int) $mh['n'] . ' (last ' . e(fdate($mh['dates'][0], 'j M')) . ')' : '' ?><?= $mh && $sh ? ' · ' : '' ?><?= $sh ? '⭐ ' . (int) $sh['n'] . ' (last ' . e(fdate($sh['dates'][0], 'j M')) . ')' : '' ?></span><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <h2 class="cl-h">Trial or guest players <span>not on the list</span></h2>
    <p class="cl-muted small">Add any child who joined in today but isn't on the register. The office gets their details and follows up.</p>
    <div id="trials">
      <fieldset class="cl-trial" data-trial hidden>
        <legend>Trial player</legend>
        <label>First name <input name="trial[0][first]" maxlength="120" autocomplete="off"></label>
        <label>Last name <input name="trial[0][last]" maxlength="120" autocomplete="off"></label>
        <label>Age <input name="trial[0][age]" maxlength="20" inputmode="numeric" autocomplete="off"></label>
        <label>Parent's name <input name="trial[0][parent]" maxlength="190" autocomplete="off"></label>
        <label>Parent's phone <input name="trial[0][phone]" maxlength="40" inputmode="tel" autocomplete="off"></label>
        <label>Parent's email <input name="trial[0][email]" maxlength="190" inputmode="email" autocomplete="off"></label>
      </fieldset>
    </div>
    <button type="button" class="cl-link" data-add-trial>+ Add a trial player</button>

    <div class="cl-submit">
      <label>Your name <input name="coach_name" id="coach-name" list="staff-names" maxlength="80" required autocomplete="off" placeholder="e.g. Ollie" value="<?= e((string) (function_exists('coach_me') ? (coach_me()['name'] ?? '') : '')) ?>"></label>
      <datalist id="staff-names"><?php foreach ($staff as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>
      <p class="cl-muted small" id="award-sum" hidden></p>
      <button class="cl-btn primary" id="reg-submit">Submit register</button>
      <p class="cl-muted small">Once submitted it's locked. The office can still make changes.</p>
    </div>
  </form>

  <details class="cl-norun">
    <summary>Class didn't run?</summary>
    <form method="post" action="/coach/registers/<?= $pid ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="date" value="<?= e($date) ?>">
      <input type="hidden" name="no_session" value="1">
      <label>Why? <input name="reason" maxlength="120" placeholder="Weather, pitch closed, half term…"></label>
      <label>Your name <input name="coach_name" class="coach-name-copy" list="staff-names" maxlength="80" required autocomplete="off" value="<?= e((string) (function_exists('coach_me') ? (coach_me()['name'] ?? '') : '')) ?>"></label>
      <button class="cl-btn">Mark as didn't run</button>
    </form>
  </details>
<?php endif; ?>
</main>
