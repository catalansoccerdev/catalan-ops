<p class="crumbs"><a href="/classes/<?= (int) $class['id'] ?>"><?= e($class['name']) ?></a></p>
<h1>Register</h1>
<form method="get" class="filters">
  <label>Date <input type="date" name="date" value="<?= e($date) ?>"></label>
  <button>Change date</button>
  <?php if ($session): ?><span class="badge good">Already taken — saving updates it</span><?php endif; ?>
</form>
<form method="post" action="/classes/<?= (int) $class['id'] ?>/register" class="register">
  <?= csrf_field() ?>
  <input type="hidden" name="date" value="<?= e($date) ?>">
  <div class="register-tools"><button type="button" data-all-present>Mark everyone present</button> <span class="muted"><?= count($children) ?> children</span></div>
  <?php $medalsNow = medals_for_session((int) $class['id'], $date); $medalHist = medals_for_class((int) $class['id']); ?>
<?php $starsNow = stars_for_session((int) $class['id'], $date); $starHist = stars_for_class((int) $class['id']); ?>
<?php $medalOk = medals_allowed($class, $date); if (!$medalOk): ?><p class="small muted">🏅 <?= e(medals_rule_text($class)) ?></p><?php endif; ?>
<?php foreach ($children as $c): $cid = (int) $c['id']; $a = $c['attended']; ?>
    <div class="reg-row<?= !empty($c['not_renewing']) ? ' row-nr' : '' ?>">
      <div class="who"><?= e(trim($c['first_name'] . ' ' . $c['last_name'])) ?><?= $c['has_medical'] ? ' <span class="badge warn" title="Has medical info">Medical</span>' : '' ?> <?= trial_badge($c) ?><?= !empty($c['not_renewing']) ? not_renewing_badge($c['not_renewing_reason'] ?? null) : '' ?></div>
      <div class="choice">
        <label class="present"><input type="radio" name="attended[<?= $cid ?>]" value="1" <?= $a === 1 || $a === '1' ? 'checked' : '' ?>> Here</label>
        <label class="absent"><input type="radio" name="attended[<?= $cid ?>]" value="0" <?= $a === 0 || $a === '0' ? 'checked' : '' ?>> Absent</label>
      </div>
      <input class="note-in" name="note[<?= $cid ?>]" value="<?= e($c['note']) ?>" placeholder="Note">
    <?php $mh = $medalHist[$cid] ?? null; $on = in_array($cid, $medalsNow, true); ?>
    <div class="medal-cell"><?php if ($medalOk): ?><label class="medal<?= $on ? ' on' : '' ?>" title="Tick if this child won a medal today"><input type="checkbox" name="medal[<?= $cid ?>]" value="1" <?= $on ? 'checked' : '' ?>> 🏅 Medal</label><?php elseif ($on): ?><span class="medal on">🏅 Medal</span><?php endif; ?>
    <?php $sh = $starHist[$cid] ?? null; $son = in_array($cid, $starsNow, true); ?><label class="star<?= $son ? ' on' : '' ?>" title="Tick if this child is Player of the Week"><input type="checkbox" name="star[<?= $cid ?>]" value="1" <?= $son ? 'checked' : '' ?>> ⭐ Player of the week</label>
    <?php if ($sh): ?><span class="star-hist small muted" title="Player of the Week: <?= e(implode(', ', array_map(fn($d) => fdate($d), $sh['dates']))) ?>">⭐ <?= (int) $sh['n'] ?> · last <?= e(fdate($sh['dates'][0])) ?></span><?php endif; ?>
    <?php if ($mh): ?><span class="medal-hist small muted" title="Medals: <?= e(implode(', ', array_map(fn($d) => fdate($d), $mh['dates']))) ?>">🏅 <?= (int) $mh['n'] ?> · last <?= e(fdate($mh['dates'][0])) ?></span><?php endif; ?></div>
    </div>
  <?php endforeach; ?>
  <?php if (!$children): ?><p class="muted">Nobody is enrolled in this class.</p><?php endif; ?>
  <button class="primary big">Save register</button>
</form>