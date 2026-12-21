<?php
/* The Player Report Builder's scoring form for one child (26 Nov 2026). Works without JavaScript; with it, tapping a
   topic's level moves its four skills like the builder does and the topic's score updates as you go. */
require __DIR__ . '/_head.php';
$tab = 'scores';
require __DIR__ . '/_childnav.php';
$crit = RP_CRITERIA;
$obs = RP_OBS;
$chal = RP_CHALLENGES;
$info = rp_profile_info($pl, $settings);
$scale = function (string $name, int $value, bool $none = false): string {
    $h = '<div class="prp-scale" role="radiogroup">';
    for ($i = 1; $i <= 10; $i++) {
        $h .= '<label class="prp-sc ' . prp_band_class(rp_band($i)) . '"><input type="radio" name="' . e($name) . '" value="' . $i . '"' . (!$none && $i === $value ? ' checked' : '') . '><span>' . $i . '</span></label>';
    }
    return $h . '</div>';
};
?>
<form method="post" action="/player-reports/<?= (int) $b['id'] ?>/child/<?= (int) $c['id'] ?>" class="prp-form" data-prp-form>
  <?= csrf_field() ?>
  <input type="hidden" name="js" value="0" data-js-flag>

  <section class="card">
    <div class="row">
      <fieldset class="prp-seg"><legend>In the report</legend><div class="prp-seg-box">
        <?php foreach (['they' => 'They', 'he' => 'He', 'she' => 'She'] as $k => $l): ?>
          <label><input type="radio" name="pronoun" value="<?= $k ?>" <?= $pl['profile']['pronoun'] === $k ? 'checked' : '' ?>><span><?= $l ?></span></label>
        <?php endforeach; ?>
      </div></fieldset>
      <?php if ($hasDob): ?>
        <p class="prp-age">Age <b><?= (int) $info['age'] ?></b> <span class="small muted">from date of birth: <?= $info['age'] <= RP_YOUNG_AGE ? 'read-aloud report that talks to the child' : ($info['age'] <= 9 ? 'written report only' : 'scored report') ?><?= $settings['style'] !== 'auto' ? ' (class set to ' . e($settings['style']) . ')' : '' ?></span></p>
      <?php else: ?>
        <label class="prp-age-input">Age <input name="age" inputmode="numeric" maxlength="2" value="<?= e($pl['profile']['age']) ?>"><span class="hint">No date of birth in Ops. 9 and under get the written report only.</span></label>
      <?php endif; ?>
    </div>
    <details class="prp-more" <?= ($pl['profile']['pos'] . $pl['profile']['strength'] . $pl['profile']['goal'] . $pl['profile']['personality']) !== '' ? 'open' : '' ?>>
      <summary>More details <span class="small muted">(optional)</span></summary>
      <div class="row">
        <label>Preferred position<select name="position"><option value="">Not specified</option><?php foreach (RP_POSITIONS as $o): ?><option <?= $pl['profile']['pos'] === $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select></label>
        <label>Key strength<select name="strength"><option value="">Select a strength…</option><?php foreach (RP_STRENGTHS as $o): ?><option <?= $pl['profile']['strength'] === $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select></label>
        <label>Development goal<select name="goal"><option value="">Select a goal…</option><?php foreach (array_keys(RP_GOALS) as $o): ?><option <?= $pl['profile']['goal'] === $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select></label>
      </div>
      <label>Personality / character notes<textarea name="personality" rows="2" maxlength="300" placeholder="Finish the sentence “<?= e($info['first'] ?: 'Harry') ?> is…” — e.g. shy at first but very competitive"><?= e($pl['profile']['personality']) ?></textarea>
        <?php $pline = rp_personality_line($info); ?><span class="hint"><?= $pline !== '' ? 'Reads as: “' . e($pline) . '”' : '' ?></span></label>
    </details>
  </section>

  <section class="card prp-effort">
    <h2>Effort &amp; attitude <span class="small muted">across all sessions</span></h2>
    <?php foreach (RP_EFFORT as $ef): ?>
      <div class="prp-crit">
        <div class="prp-crit-name"><?= e($ef['l']) ?> <small><?= e($ef['d']) ?></small></div>
        <?= $scale('effort[' . $ef['k'] . ']', (int) $pl['effort'][$ef['k']]) ?>
      </div>
    <?php endforeach; ?>
  </section>

  <?php foreach ($settings['topics'] as $t): $tp = $pl['topics'][$t]; $tot = rp_calc_total($pl, $t); $tb = rp_tband($tot); $avg = rp_round(rp_skill_avg($pl, $t)); ?>
    <section class="card prp-topic <?= $tp['touched'] ? 'scored ' . prp_band_class($tb) : '' ?>" data-topic data-touched="<?= $tp['touched'] ? '1' : '0' ?>">
      <div class="prp-topic-head"><h2><?= RP_ICON[$t] ?> <?= e($t) ?></h2><span class="prp-topic-res" data-res><?= $tp['touched'] ? $tot . ' · ' . e($tb['l']) : 'Not scored' ?></span></div>
      <p class="hint">Overall level, then adjust any skill that stands out.</p>
      <div class="prp-quick" data-level><?= $scale('level[' . $t . ']', $avg, !$tp['touched']) ?></div>
      <div class="prp-skills">
        <?php foreach ($crit[$t] as $cr): $v = (int) $tp['scores'][$cr['id']]; ?>
          <label class="prp-skill" title="<?= e($cr['d']) ?>"><span><?= e($cr['l']) ?></span>
            <select name="skill[<?= e($t) ?>][<?= e($cr['id']) ?>]" data-skill><?php for ($i = 1; $i <= 10; $i++): ?><option value="<?= $i ?>" <?= $i === $v ? 'selected' : '' ?>><?= $i ?>/10</option><?php endfor; ?></select></label>
        <?php endforeach; ?>
      </div>
      <p class="prp-same" data-same <?= $tp['touched'] && count(array_unique(array_values($tp['scores']))) === 1 ? '' : 'hidden' ?>>All four skills are the same: nudge the strongest and weakest so the report reads true to <?= e($info['first'] ?: 'the player') ?>.</p>
      <details class="prp-obs" <?= ($tp['pos'] || $tp['imp'] || $tp['note'] !== '' || $tp['challenge'] !== 3) ? 'open' : '' ?>>
        <summary>Observations · home challenge · note</summary>
        <div class="prp-obs-head"><b>What went well</b> <span class="small muted">up to 3</span></div>
        <div class="prp-chips" data-max="3">
          <?php foreach ($obs[$t]['positive'] as $i => $o): ?><label class="prp-chip"><input type="checkbox" name="pos[<?= e($t) ?>][]" value="<?= $i ?>" <?= in_array($i, $tp['pos'], true) ? 'checked' : '' ?>><span><?= e($o['label']) ?></span></label><?php endforeach; ?>
        </div>
        <div class="prp-obs-head"><b>Areas to develop</b> <span class="small muted">up to 2</span></div>
        <div class="prp-chips" data-max="2">
          <?php foreach ($obs[$t]['improve'] as $i => $o): ?><label class="prp-chip"><input type="checkbox" name="imp[<?= e($t) ?>][]" value="<?= $i ?>" <?= in_array($i, $tp['imp'], true) ? 'checked' : '' ?>><span><?= e($o['label']) ?></span></label><?php endforeach; ?>
        </div>
        <div class="prp-obs-head"><b>Home challenge</b></div>
        <div class="prp-chals">
          <?php foreach ([1, 2, 3] as $i): ?><label class="prp-chal"><input type="radio" name="chal[<?= e($t) ?>]" value="<?= $i ?>" <?= $tp['challenge'] === $i ? 'checked' : '' ?>><span class="prp-chal-n"><?= $i ?></span><span><?= e(rp_say($chal[$t][$i], $info)) ?></span></label><?php endforeach; ?>
        </div>
        <label>Note to parents <span class="small">(optional, goes in the report word for word)</span><textarea name="note[<?= e($t) ?>]" rows="2" maxlength="400" placeholder="e.g. showed real leadership today…"><?= e($tp['note']) ?></textarea></label>
        <?php if ($tp['touched']): ?><label class="inline prp-clear"><input type="checkbox" name="clear[<?= e($t) ?>]" value="1"> Clear <?= e($t) ?> for this player</label><?php endif; ?>
      </details>
    </section>
  <?php endforeach; ?>

  <div class="actions prp-save">
    <button class="primary" name="go" value="stay">Save</button>
    <button name="go" value="report">Save and see the report</button>
    <button name="go" value="next">Save and next child ›</button>
  </div>
</form>
