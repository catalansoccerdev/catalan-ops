<?php /* Report settings for a class: what parents see as the class, Auto / Narrative / Scored, topics and date. Needs $b. */
$topicsOn = json_decode((string) $b['topics'], true) ?: RP_TOPICS_DEFAULT; ?>
<div class="row">
  <label>Class name on the reports<input name="label" maxlength="120" value="<?= e($b['label']) ?>"><span class="hint">Parents see this, e.g. "Monday 4:30pm Mini Maestros". No coach or pitch.</span></label>
  <label>Report date<input type="date" name="report_date" value="<?= e($b['report_date']) ?>"><span class="hint">Shown on each report; ages are worked out on this date.</span></label>
</div>
<fieldset class="prp-seg"><legend>Report style</legend><div class="prp-seg-box">
  <?php foreach (['auto' => 'Auto', 'narrative' => 'Narrative', 'scored' => 'Scored'] as $k => $l): ?>
    <label><input type="radio" name="style" value="<?= $k ?>" <?= $b['style'] === $k ? 'checked' : '' ?>><span><?= $l ?></span></label>
  <?php endforeach; ?>
</div></fieldset>
<p class="hint">Auto: for 6 and under, a read-aloud report that talks to the child as "you"; written report for 7 to 9; scored report for 10 and over. Narrative gives the written report (still read-aloud for 6 and under).</p>
<fieldset class="prp-topics"><legend>Topics in this term's reports</legend>
  <?php foreach (RP_TOPICS_DEFAULT as $t): ?>
    <label class="prp-chip"><input type="checkbox" name="topics[]" value="<?= e($t) ?>" <?= in_array($t, $topicsOn, true) ? 'checked' : '' ?>><span><?= RP_ICON[$t] ?> <?= e($t) ?></span></label>
  <?php endforeach; ?>
  <div class="hint prp-topics-more">Other topics (the original builder's four), if a class covered them:</div>
  <?php foreach (array_diff(RP_TOPICS, RP_TOPICS_DEFAULT) as $t): ?>
    <label class="prp-chip"><input type="checkbox" name="topics[]" value="<?= e($t) ?>" <?= in_array($t, $topicsOn, true) ? 'checked' : '' ?>><span><?= RP_ICON[$t] ?> <?= e($t) ?></span></label>
  <?php endforeach; ?>
</fieldset>
