<?php
/**
 * The checklist itself, shared by the office page and the coach page.
 * Needs: $run, $board, $opt, $mode ('office' or 'coach'), $baseUrl, $tickUrl, and $hidden (hidden form fields, already escaped).
 */
$q = function (array $over = []) use ($opt, $baseUrl): string {
    $p = array_merge([
        's' => $opt['status'],
        'leaving' => $opt['leaving'] ? '1' : '',
        'hide' => $opt['hide_done'] ? '1' : '',
    ], $over);
    $p = array_filter($p, fn ($v) => $v !== '' && $v !== null);
    return $baseUrl . ($p ? '?' . http_build_query($p) : '');
};
$counts = $board['counts'];
$allFam = array_sum(array_column($counts, 'families'));
$allDone = array_sum(array_column($counts, 'done'));
$pct = $board['total'] ? (int) round(100 * $board['total_done'] / $board['total']) : 0;
$isOffice = $mode === 'office';
$dayShort = ['Monday' => 'Mon', 'Tuesday' => 'Tue', 'Wednesday' => 'Wed', 'Thursday' => 'Thu', 'Friday' => 'Fri', 'Saturday' => 'Sat', 'Sunday' => 'Sun', 'Other' => 'Other'];
?>
<div class="wa-board" data-run="<?= (int) $run['id'] ?>">
  <div class="wa-summary">
    <div class="wa-progress">
      <div class="wa-progress-text"><strong class="wa-done-count"><?= (int) $board['total_done'] ?></strong> of <strong class="wa-total-count"><?= (int) $board['total'] ?></strong> added<?= $opt['status'] !== '' ? ' (' . e(WA_STATUSES[$opt['status']][0]) . ')' : '' ?></div>
      <progress class="wa-bar" max="<?= max(1, (int) $board['total']) ?>" value="<?= (int) $board['total_done'] ?>"><?= $pct ?>%</progress>
    </div>
    <p class="wa-muted">Checked <?= e(fdate($run['checked_at'], 'j M Y')) ?>: <?= (int) $run['families_checked'] ?> families with a child in a class<?= (int) $run['families_ok'] ? ', ' . (int) $run['families_ok'] . ' already in their class group' : '' ?>. Tick each parent once they're in the group.</p>
  </div>

  <div class="wa-chips" role="navigation" aria-label="Show">
    <a class="wa-chip <?= $opt['status'] === '' ? 'on' : '' ?>" href="<?= e($q(['s' => ''])) ?>">Everyone <b><?= $allFam ?></b></a>
    <?php foreach (WA_STATUSES as $k => [$label, $tone]): if (!$counts[$k]['families']) continue; ?>
      <a class="wa-chip wa-<?= $tone ?> <?= $opt['status'] === $k ? 'on' : '' ?>" href="<?= e($q(['s' => $k])) ?>"><?= e($label) ?> <b><?= $counts[$k]['families'] ?></b><?php if ($counts[$k]['done']): ?> <small><?= $counts[$k]['done'] ?> done</small><?php endif; ?></a>
    <?php endforeach; ?>
  </div>
  <div class="wa-toggles">
    <a href="<?= e($q(['hide' => $opt['hide_done'] ? '' : '1'])) ?>" class="<?= $opt['hide_done'] ? 'on' : '' ?>"><?= $opt['hide_done'] ? '☑' : '☐' ?> Hide parents already added</a>
    <a href="<?= e($q(['leaving' => $opt['leaving'] ? '' : '1'])) ?>" class="<?= $opt['leaving'] ? 'on' : '' ?>"><?= $opt['leaving'] ? '☑' : '☐' ?> Include children not in a January class</a>
  </div>

  <?php if ($board['days']): ?>
  <nav class="wa-days" aria-label="Days">
    <?php foreach ($board['days'] as $day => $d): ?>
      <a href="#wa-<?= e(strtolower($day)) ?>"><?= e($dayShort[$day] ?? $day) ?> <span class="wa-day-count" data-day="<?= e(strtolower($day)) ?>"><?= (int) $d['done'] ?>/<?= (int) $d['rows'] ?></span></a>
    <?php endforeach; ?>
  </nav>
  <?php else: ?>
    <p class="wa-empty"><?= $opt['hide_done'] ? 'Everyone here has been added. 🎉' : 'Nobody to show.' ?></p>
  <?php endif; ?>

  <?php foreach ($board['days'] as $day => $d): ?>
  <section class="wa-day" id="wa-<?= e(strtolower($day)) ?>" data-day="<?= e(strtolower($day)) ?>">
    <h2><?= e($day) ?> <span class="wa-muted"><span class="wa-day-done"><?= (int) $d['done'] ?></span> of <?= (int) $d['rows'] ?> added</span></h2>
    <?php foreach ($d['classes'] as $c): ?>
    <div class="wa-class">
      <div class="wa-class-head">
        <div>
          <strong><?= e($c['label']) ?></strong>
          <?php if ($c['term'] === 'now'): ?><span class="wa-tag">Sep–Dec class</span><?php endif; ?>
          <div class="wa-group-to">
            <?php if ($c['groups']): $how = $c['groups'][0]['how'] ?? 'exact'; ?>
              <?= $how === 'pitch' ? 'Probably' : 'Add to WhatsApp group:' ?> <?php foreach ($c['groups'] as $i => $g): ?><?= $i ? ' or ' : '' ?><b><?= e($g['name']) ?></b> <span class="wa-muted">(<?= (int) $g['members'] ?>)</span><?php endforeach; ?>
              <?php if ($how === 'pitch'): ?><span class="wa-warn-soft">named after another coach, so check it's this class's group</span><?php elseif ($how === 'coach'): ?><span class="wa-muted">· same coach, the group says another pitch</span><?php endif; ?>
            <?php else: ?>
              <span class="wa-warn">No WhatsApp group found for this class</span>
            <?php endif; ?>
          </div>
        </div>
        <span class="wa-class-count"><span class="wa-class-done"><?= (int) $c['done'] ?></span>/<?= (int) $c['all'] ?></span>
      </div>
      <ul class="wa-rows">
        <?php foreach ($c['rows'] as $r): [$stLabel, $tone] = WA_STATUSES[$r['status']] ?? [$r['status'], 'grey']; $done = $r['tick'] !== null; ?>
        <li class="wa-row <?= $done ? 'is-done' : '' ?>">
          <form method="post" action="<?= e($tickUrl) ?>" class="wa-tick">
            <?= $hidden ?>
            <input type="hidden" name="run" value="<?= (int) $run['id'] ?>">
            <input type="hidden" name="family" value="<?= (int) $r['family_id'] ?>">
            <input type="hidden" name="programme" value="<?= (int) $c['id'] ?>">
            <input type="hidden" name="s" value="<?= e($opt['status']) ?>">
            <input type="hidden" name="leaving" value="<?= $opt['leaving'] ? '1' : '' ?>">
            <input type="hidden" name="hide" value="<?= $opt['hide_done'] ? '1' : '' ?>">
            <input type="hidden" name="done" value="<?= $done ? '' : '1' ?>">
            <button type="submit" class="wa-box" aria-pressed="<?= $done ? 'true' : 'false' ?>" title="<?= $done ? 'Added. Tap to untick' : 'Tick when added to the group' ?>"><span aria-hidden="true">✓</span><span class="wa-sr"><?= $done ? 'Added. Untick' : 'Mark as added' ?></span></button>
          </form>
          <div class="wa-who">
            <div class="wa-line1">
              <?php if ($isOffice): ?><a href="/families/<?= (int) $r['family_id'] ?>" class="wa-name"><?= e($r['name']) ?></a><?php else: ?><span class="wa-name"><?= e($r['name']) ?></span><?php endif; ?>
              <span class="wa-kids"><?= e(implode(', ', array_unique($r['children']))) ?></span>
            </div>
            <div class="wa-line2">
              <span class="wa-st wa-<?= e($tone) ?>"><?= e($stLabel) ?></span>
              <?php foreach ($r['flags'] as $f): ?><span class="wa-tag"><?= e($f) ?></span><?php endforeach; ?>
              <?php if ($r['groups_in'] !== '' && in_array($r['status'], ['other', 'slot'], true)): ?><span class="wa-muted">In: <?= e($r['groups_in']) ?></span><?php endif; ?>
            </div>
            <div class="wa-done-by"><?php if ($done): ?>Added · <?= e($r['tick']['done_by'] ?? '') ?>, <?= e(wa_when($r['tick']['done_at'])) ?><?php endif; ?></div>
          </div>
          <div class="wa-phone">
            <?php if (!$r['phones']): ?><span class="wa-muted">No phone</span><?php endif; ?>
            <?php foreach ($r['phones'] as $ph): $waMe = wa_me($ph); ?>
              <span class="wa-ph"><a href="tel:<?= e(wa_phone_digits($ph)) ?>"><?= e($ph) ?></a><?php if ($waMe): ?> <a class="wa-chat" href="https://wa.me/<?= e($waMe) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?></span>
            <?php endforeach; ?>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endforeach; ?>
  </section>
  <?php endforeach; ?>

  <?php if ($board['no_class'] && $opt['status'] === ''): ?>
  <section class="wa-day wa-noclass">
    <h2>No weekly class now <span class="wa-muted"><?= count($board['no_class']) ?></span></h2>
    <p class="wa-muted">On the check, but they have no child in a Sep–Dec or January class any more, so there's no group to add them to.</p>
    <ul class="wa-plain">
      <?php foreach ($board['no_class'] as $n): ?>
        <li><?php if ($isOffice): ?><a href="/families/<?= (int) $n['family_id'] ?>"><?= e($n['name']) ?></a><?php else: ?><?= e($n['name']) ?><?php endif; ?> <span class="wa-muted"><?= e(WA_STATUSES[$n['status']][0] ?? $n['status']) ?></span></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
</div>
