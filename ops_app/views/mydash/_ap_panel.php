<?php
// Autopilot panels (16 Nov 2026): at risk, speed to lead, next term forecast. $key, $d and $fam come from views/mydash/index.php.
if ($key === 'at_risk'): ?>
  <p class="dash-big"><b><?= (int) $d['high'] ?></b> <span class="muted">high risk · <?= (int) $d['total'] ?> families listed</span></p>
  <?php if (!$d['rows']): ?><p class="muted">Nobody at risk right now.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($d['rows'] as $r): ?>
    <tr><td><?= $fam($r) ?><div class="small muted"><?= e(implode(' · ', $r['why'])) ?></div></td>
      <td class="num"><span class="badge <?= $r['level'] === 'High' ? 'bad' : ($r['level'] === 'Medium' ? 'warn' : 'neutral') ?>"><?= (int) $r['score'] ?></span></td></tr>
  <?php endforeach; ?>
  </table>
  <p class="small"><a href="/reports/at-risk">Everyone at risk</a></p>
<?php elseif ($key === 'lead_speed'): $s = $d['stats']; ?>
  <p class="dash-big"><b><?= e(ap_mins($s['median'])) ?></b> <span class="muted">typical wait for a first call · <?= (int) $s['in60'] ?>% within an hour (last 30 days, <?= (int) $s['n'] ?> enquiries)</span></p>
  <?php if (!$d['waiting']): ?><p class="muted">Every enquiry from the last week has had a call.</p><?php endif; ?>
  <table class="list">
  <?php foreach ($d['waiting'] as $r): ?>
    <tr><td><?= $fam($r, 'family_id') ?><div class="small muted"><?= e((string) $r['lead_type']) ?></div></td>
      <td class="num"><span class="badge <?= $r['waiting'] > 240 ? 'bad' : 'warn' ?>">waiting <?= e(ap_mins($r['waiting'])) ?></span></td></tr>
  <?php endforeach; ?>
  </table>
  <p class="small"><a href="/reports/autopilot">Autopilot</a> · waits count from 8am for enquiries made overnight</p>
<?php elseif ($key === 'forecast'): $f = $d['f']; ?>
  <?php if (!$f['key']): ?><p class="muted">Next term's classes aren't set up yet.</p><?php else: ?>
  <p class="dash-big"><b><?= money($f['net']) ?></b> <span class="muted">projected for <?= e($f['label']) ?></span></p>
  <table class="list">
    <tr><td>If everyone renewed (<?= (int) $f['places'] ?> places)</td><td class="num"><?= money($f['gross']) ?></td></tr>
    <tr><td>Not renewing</td><td class="num">− <?= money($f['nr']) ?></td></tr>
    <tr><td>Already paid</td><td class="num"><?= money($f['paid']) ?></td></tr>
    <tr><td>No place next term yet</td><td class="num"><?= (int) $f['unplaced']['kids'] ?> children</td></tr>
    <?php if ($f['gap'] !== null): ?><tr><td><b>Gap to target</b></td><td class="num"><b class="<?= $f['gap'] > 0 ? 'bad-text' : '' ?>"><?= $f['gap'] > 0 ? money($f['gap']) . ' short' : money(-$f['gap']) . ' over' ?></b></td></tr><?php endif; ?>
  </table>
  <p class="small"><a href="/reports/forecast">Forecast and target</a></p>
  <?php endif; ?>
<?php endif;
