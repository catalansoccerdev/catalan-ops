<?php
$prev = date('Y-m-d', strtotime($week . ' -7 days'));
$next = date('Y-m-d', strtotime($week . ' +7 days'));
$code = fn(?string $n) => $n ? (preg_match('/^\s*([A-Za-z]{1,3}\d+)\./', $n, $m) ? $m[1] : '') : '';
$age = fn(?string $n) => $n ? (preg_match('/\b(NINO\/SUPER|SUPER\/MINI|MINI\/MAESTROS|NINOS?|SUPER|MINI|MAESTROS?)\s*$/i', $n, $m) ? strtoupper($m[1]) : '') : '';
$myName = $me['name'] ?? null;
// Same colours as the office rota: each assistant gets a colour in order of first appearance this week; leads are black
$acMap = [];
foreach ($grid as $gs) { foreach ($gs as $gsl) { foreach ($gsl['people'] as $gp) { if ($gp['role'] === 'assistant' && !isset($acMap[$gp['staff_name']])) { $acMap[$gp['staff_name']] = 'ac-' . (count($acMap) % 16); } } } }
$blk = fn(array $r) => 'blk ' . ($r['role'] === 'lead' ? 'lead' : 'asst ' . ($acMap[$r['staff_name']] ?? ''));
$gridView = (string) ($_GET['view'] ?? '') === 'grid';
$vq = $gridView ? '&view=grid' : '';
?>
<header class="cl-top"><meta charset="utf-8">
  <div>
    <div class="cl-eyebrow">Catalan Soccer / Coaching Lab</div>
    <h1>Coach <span>rota</span></h1>
  </div>
  <form class="cl-datepick" method="get" action="/coach/rota">
    <a class="cl-btn" href="/coach/rota?w=<?= e($prev) . $vq ?>">&larr;</a>
    <span>w/c <?= e(fdate($week, 'j M')) ?></span>
    <a class="cl-btn" href="/coach/rota?w=<?= e($next) . $vq ?>">&rarr;</a>
    <span class="cl-viewtoggle"><a href="/coach/rota?w=<?= e($week) ?>" class="<?= $gridView ? '' : 'on' ?>">List</a><a href="/coach/rota?w=<?= e($week) ?>&view=grid" class="<?= $gridView ? 'on' : '' ?>">See grid</a><a href="/coach/gaps">Gaps</a></span>
  </form>
</header>
<main class="cl-wrap">
  <p class="cl-muted"><?= $me ? 'Signed in as ' . e($me['name']) . ': your sessions are highlighted. <a class="cl-link" href="/coach/me">My shifts &amp; pay</a>' : '<a class="cl-link" href="/coach/me">Sign in to My shifts</a> to see your own sessions and pay.' ?></p>
  <?php if (!$visible): ?>
    <p class="cl-muted">This week's rota isn't out yet. Check back once the office has published it.</p>
  <?php elseif (!$grid): ?>
    <p class="cl-muted">Nothing on the rota this week.</p>
  <?php endif; ?>
  <?php if ($gridView): foreach ($grid as $date => $slots):
    // Day grid: times down the side, pitches across the top (like the office rota)
    $times = []; $pitches = [];
    foreach ($slots as $s) { $times[$s['time']] = true; $pitches[(string) $s['pitch']] = true; }
    ksort($times); $pitches = array_keys($pitches); usort($pitches, fn($a, $b) => strnatcmp((string) $a, (string) $b));
    $cell = [];
    foreach ($slots as $s) { $cell[$s['time']][(string) $s['pitch']] = $s; } ?>
    <h2 class="cl-h"><?= e(fdate($date, 'l')) ?> <span><?= e(fdate($date, 'j F')) ?></span></h2>
    <div class="cl-gridwrap"><table class="cl-grid">
      <thead><tr><th></th><?php foreach ($pitches as $p): ?><th><?= $p === '' ? '—' : 'Pitch ' . e($p) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
      <?php foreach (array_keys($times) as $t): ?>
        <tr><th class="tm"><?= e(time_label($t)) ?></th>
        <?php foreach ($pitches as $p): $s = $cell[$t][$p] ?? null; ?>
          <?php if (!$s): ?><td class="empty"></td><?php else:
            $mine = $myName && array_filter($s['people'], fn($r) => $r['staff_name'] === $myName && $r['status'] === 'planned');
            $people = $s['people']; usort($people, fn($a, $b) => ($a['role'] === 'lead' ? 0 : 1) <=> ($b['role'] === 'lead' ? 0 : 1)); ?>
          <td class="<?= $mine ? 'mine' : '' ?>">
            <?php if ($s['class']): ?><div class="c"><?= e(trim($code($s['class']) . ' ' . $age($s['class']))) ?></div><?php endif; ?>
            <?php foreach ($people as $r): ?>
              <?php if ($r['status'] === 'absent'): ?><div class="off"><s><?= e($r['staff_name']) ?></s></div>
              <?php else: ?><div class="<?= $blk($r) ?><?= $myName && $r['staff_name'] === $myName ? ' me' : '' ?>"><?= e($r['staff_name']) ?><?= str_starts_with((string) $r['note'], 'Cover for') ? ' <span class="cl-tag">cover</span>' : '' ?></div><?php endif; ?>
            <?php endforeach; ?>
            <?php if (!array_filter($s['people'], fn($r) => $r['role'] === 'lead' && $r['status'] === 'planned')): ?><span class="cl-tag todo">needs cover</span><?php endif; ?>
          </td>
          <?php endif; ?>
        <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <div class="cl-vgrid">
      <?php foreach (array_chunk(array_keys($times), 2) as $pair): ?>
        <div class="vrow vhead"><?php foreach ($pair as $t): ?><div class="vt"><?= e(time_label($t)) ?></div><?php endforeach; ?></div>
        <?php foreach ($pitches as $p): if (!array_filter($pair, fn($t) => isset($cell[$t][$p]))) continue; ?>
          <div class="vp"><?= $p === '' ? 'No pitch' : 'Pitch ' . e($p) ?></div>
          <div class="vrow">
          <?php foreach ($pair as $t): $s = $cell[$t][$p] ?? null; ?>
            <?php if (!$s): ?><div class="vc empty"></div><?php else:
              $mine = $myName && array_filter($s['people'], fn($r) => $r['staff_name'] === $myName && $r['status'] === 'planned');
              $people = $s['people']; usort($people, fn($a, $b) => ($a['role'] === 'lead' ? 0 : 1) <=> ($b['role'] === 'lead' ? 0 : 1)); ?>
            <div class="vc<?= $mine ? ' mine' : '' ?>">
              <?php if ($s['class']): ?><div class="c"><?= e(trim($code($s['class']) . ' ' . $age($s['class']))) ?></div><?php endif; ?>
              <?php foreach ($people as $r): ?>
                <?php if ($r['status'] === 'absent'): ?><div class="off"><s><?= e($r['staff_name']) ?></s></div>
                <?php else: ?><div class="<?= $blk($r) ?><?= $myName && $r['staff_name'] === $myName ? ' me' : '' ?>"><?= e($r['staff_name']) ?><?= str_starts_with((string) $r['note'], 'Cover for') ? ' <span class="cl-tag">cover</span>' : '' ?></div><?php endif; ?>
              <?php endforeach; ?>
              <?php if (!array_filter($s['people'], fn($r) => $r['role'] === 'lead' && $r['status'] === 'planned')): ?><span class="cl-tag todo">needs cover</span><?php endif; ?>
            </div>
            <?php endif; ?>
          <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </div>
  <?php endforeach; else: ?>
  <?php foreach ($grid as $date => $slots): ?>
    <h2 class="cl-h"><?= e(fdate($date, 'l')) ?> <span><?= e(fdate($date, 'j F')) ?></span></h2>
    <div class="cl-list">
      <?php foreach ($slots as $s): $mine = $myName && array_filter($s['people'], fn($r) => $r['staff_name'] === $myName && $r['status'] === 'planned'); ?>
        <div class="cl-reg<?= $mine ? ' todo' : '' ?>">
          <span class="t"><?= e(time_label($s['time'])) ?><?= $s['pitch'] !== '' ? ' · Pitch ' . e($s['pitch']) : '' ?><?= $s['class'] ? ' · ' . e(trim($code($s['class']) . ' ' . $age($s['class']))) : '' ?></span>
          <span class="m">
            <?php foreach ($s['people'] as $i => $r): ?><?php if ($r['status'] === 'absent'): ?><s><?= e($r['staff_name']) ?></s><?php else: ?><b class="<?= $blk($r) ?><?= $myName && $r['staff_name'] === $myName ? ' me' : '' ?>"><?= e($r['staff_name']) ?></b><?= str_starts_with((string) $r['note'], 'Cover for') ? ' <span class="cl-tag">cover</span>' : '' ?><?php endif; ?><?php endforeach; ?>
            <?php if (!array_filter($s['people'], fn($r) => $r['role'] === 'lead' && $r['status'] === 'planned')): ?> <span class="cl-tag todo">needs cover</span><?php endif; ?>
          </span>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
  <?php endif; ?>
</main>
