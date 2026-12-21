<div class="card-head"><h1>Calls</h1>
  <?php if (Auth::isAdmin()): ?><a class="btn small" href="/admin/aircall">Aircall settings</a><?php endif; ?></div>
<?php if (!$connected): ?>
  <p class="card warn-text">Aircall isn't connected yet<?= Auth::isAdmin() ? ' — <a href="/admin/aircall">connect it here</a>' : '' ?>. Calls will appear here automatically once it is.</p>
<?php endif; ?>

<section class="card">
  <h2>This week</h2>
  <?php if ($missedToday): ?><p class="bad-text"><b><?= $missedToday ?> missed incoming call<?= $missedToday === 1 ? '' : 's' ?> today</b> · <a href="/calls?show=missed&from=<?= e(date('Y-m-d')) ?>">see them</a></p><?php endif; ?>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Person</th><th class="num">Today</th><th class="num">This week</th><th class="num">Outgoing</th><th class="num">Spoke to someone</th><th class="num">Talk time</th></tr></thead>
    <tbody>
    <?php foreach ($people as $p): ?>
      <tr><td><?= $p['user_id'] ? '<a href="/calls?user=' . (int) $p['user_id'] . '">' . e($p['who']) . '</a>' : e($p['who']) ?></td>
        <td class="num"><?= (int) $p['today'] ?></td><td class="num"><?= (int) $p['week'] ?></td><td class="num"><?= (int) $p['out_week'] ?></td>
        <td class="num"><?= (int) $p['talked_week'] ?></td><td class="num"><?= e(aircall_talk_label((int) $p['talk_week'])) ?: '—' ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$people): ?><tr><td colspan="6" class="muted">No calls in the last 7 days.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>

<form method="get" class="filters">
  <label>From<input type="date" name="from" value="<?= e($from) ?>"></label>
  <label>To<input type="date" name="to" value="<?= e($to) ?>"></label>
  <select name="user"><option value="0">Everyone</option><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>" <?= $who === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?></select>
  <select name="show">
    <option value="all">All calls</option>
    <option value="unknown" <?= $show === 'unknown' ? 'selected' : '' ?>>Unknown numbers</option>
    <option value="missed" <?= $show === 'missed' ? 'selected' : '' ?>>Missed incoming</option>
  </select>
  <button>Show</button>
</form>

<div class="table-wrap"><table class="list">
  <thead><tr><th>When</th><th>Who</th><th></th><th>Family / number</th><th>Outcome</th><th class="num">Talk</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($calls as $c): $missed = $c['direction'] === 'inbound' && !$c['answered_at']; ?>
    <tr class="<?= $missed ? 'missed' : '' ?>">
      <td class="nowrap"><?= $c['started_at'] ? e(date('D j M H:i', strtotime($c['started_at']))) : '' ?></td>
      <td><?= e($c['staff'] ?? $c['agent_name'] ?? '') ?></td>
      <td class="nowrap small"><?= $c['direction'] === 'inbound' ? '↙ In' : '↗ Out' ?></td>
      <td><?php if ($c['family_id']): ?><a href="/families/<?= (int) $c['family_id'] ?>"><?= e($c['family']) ?></a><div class="small muted"><?= e($c['number'] ?? '') ?></div>
        <?php else: ?><b><?= e($c['number'] ?? 'Withheld') ?></b> <span class="badge warn">Unknown</span>
          <?php if ($c['phone10']): ?><div class="small"><a href="/families?q=<?= e($c['phone10']) ?>">Search families</a></div><?php endif; ?><?php endif; ?>
        <?= $c['line_name'] ? '<div class="small muted">on ' . e($c['line_name']) . '</div>' : '' ?></td>
      <td><?= $c['outcome'] ? status_badge($c['outcome']) : status_badge(aircall_outcome($c)) ?>
        <?= $c['tags'] ? '<div class="small muted">' . e($c['tags']) . '</div>' : '' ?>
        <?= $c['comments'] ? '<div class="small">' . nl2br(e(mb_substr($c['comments'], 0, 300))) . '</div>' : '' ?>
        <?php if (!empty($c['ai_summary'])): ?><details class="small"><summary>AI summary<?= !empty($c['ai_sentiment']) ? ' · ' . e($c['ai_sentiment']) : '' ?></summary><?= nl2br(e($c['ai_summary'])) ?>
          <?= !empty($c['ai_actions']) ? '<div><b>To do:</b> ' . nl2br(e($c['ai_actions'])) . '</div>' : '' ?>
          <?= !empty($c['ai_topics']) ? '<div class="muted">Topics: ' . e($c['ai_topics']) . '</div>' : '' ?></details><?php endif; ?></td>
      <td class="num nowrap"><?= e(aircall_talk_label($c['talk_seconds'] !== null ? (int) $c['talk_seconds'] : null)) ?: '—' ?></td>
      <td class="nowrap small"><?= $c['asset_url'] ? '<a href="' . e($c['asset_url']) . '" target="_blank" rel="noopener">' . ($c['recorded'] || $c['voicemail'] ? '▶ Listen' : 'Aircall') . '</a>' : '' ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$calls): ?><tr><td colspan="7" class="muted">No calls for these filters.</td></tr><?php endif; ?>
  </tbody>
</table></div>
