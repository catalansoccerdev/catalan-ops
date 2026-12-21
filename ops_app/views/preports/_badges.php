<?php /* Where a report is up to. Needs $st (prp_status()). */ ?>
<span class="badge <?= $st['scored'] === 0 ? '' : ($st['scored'] >= $st['of'] ? 'good' : 'warn') ?>"><?= $st['scored'] === 0 ? 'Not started' : $st['scored'] . ' of ' . $st['of'] . ' topics' ?></span>
<?php if ($st['scored'] > 0): ?>
  <?php if ($st['wording'] === 'ai'): ?><span class="badge blue" title="Written by AI from the scores">AI wording</span>
  <?php elseif ($st['wording'] === 'edited'): ?><span class="badge blue" title="Wording edited by staff">Edited wording</span>
  <?php elseif ($st['wording'] === 'stale'): ?><span class="badge warn" title="The scores or settings changed after the wording was written">Scores changed</span>
  <?php else: ?><span class="badge" title="The builder's standard wording">Standard wording</span><?php endif; ?>
  <?php if ($st['checked']): ?><span class="badge good">Checked</span><?php endif; ?>
  <?php if ($st['released']): ?><span class="badge purple">With parents</span><?php endif; ?>
<?php endif; ?>
