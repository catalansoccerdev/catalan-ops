<?php
/** @var array $term @var array $nextTerm @var array $grid @var array $tot @var array $red @var string $only */
$prevTerm = date('Y-m-d', strtotime($term['from'] . ' -1 day'));
$nextTermDate = date('Y-m-d', strtotime($term['to'] . ' +1 day'));
$isCurrent = $term['from'] === term_range(date('Y-m-d'))[0];
$short = $nextTerm['short'];
$bandWord = ['green' => 'Healthy', 'amber' => 'Watch', 'red' => 'Build up'];
$onlyLink = function (string $band) use ($term, $isCurrent, $only): string {
    $p = [];
    if (!$isCurrent) { $p['term'] = $term['from']; }
    if ($band !== '' && $band !== $only) { $p['only'] = $band; }
    return '/retention' . ($p ? '?' . http_build_query($p) : '');
};
$termLink = fn(string $d) => '/retention?' . http_build_query(['term' => $d] + ($only ? ['only' => $only] : []));
$pct = fn(int $a, int $b) => $b > 0 ? (int) round(100 * $a / $b) : 0;
?>
<div class="retg-headline">
  <h1>Retention</h1>
  <nav class="retg-terms" aria-label="Term">
    <a href="<?= e($termLink($prevTerm)) ?>">&larr; Earlier term</a>
    <b><?= e($term['label']) ?> &rarr; <?= e($nextTerm['label']) ?></b>
    <a href="<?= e($termLink($nextTermDate)) ?>">Later term &rarr;</a>
  </nav>
  <?php if ($isCurrent && function_exists('renew_chase_page')): ?><a class="btn small" href="/retention/chase">Renewal chase list</a><?php endif; ?>
</div>
<p class="muted small">Every <?= e($term['label']) ?> class, laid out like the staffing grid and coloured by how many children are booked into that class for <?= e($nextTerm['label']) ?>.
<?php if (!$nextTerm['ready']): ?><strong><?= e($nextTerm['label']) ?> classes aren't set up yet, so the numbers are an estimate: children now minus those not renewing.</strong><?php endif; ?></p>

<div class="retg-legend">
  <a class="retg-key retg-green<?= $only === 'green' ? ' on' : '' ?>" href="<?= e($onlyLink('green')) ?>"><b><?= (int) $green ?>+</b> Healthy</a>
  <a class="retg-key retg-amber<?= $only === 'amber' ? ' on' : '' ?>" href="<?= e($onlyLink('amber')) ?>"><b><?= (int) $amber ?>–<?= (int) $green - 1 ?></b> Watch</a>
  <a class="retg-key retg-red<?= $only === 'red' ? ' on' : '' ?>" href="<?= e($onlyLink('red')) ?>"><b>Under <?= (int) $amber ?></b> Build up</a>
  <?php if ($only): ?><a class="retg-showall" href="<?= e($onlyLink('')) ?>">Show every class</a><?php endif; ?>
  <span class="muted small">out of <?= (int) $max ?> per class · click a colour to show only those classes</span>
</div>

<div class="stats">
  <a class="stat retg-stat-green" href="<?= e($onlyLink('green')) ?>"><b><?= (int) $tot['green'] ?></b><span>Healthy classes</span></a>
  <a class="stat retg-stat-amber" href="<?= e($onlyLink('amber')) ?>"><b><?= (int) $tot['amber'] ?></b><span>Classes to watch</span></a>
  <a class="stat retg-stat-red" href="<?= e($onlyLink('red')) ?>"><b><?= (int) $tot['red'] ?></b><span>Classes to build up</span></a>
  <div class="stat"><b><?= (int) $tot['now'] ?></b><span>Children in classes now</span></div>
  <div class="stat"><b><?= (int) $tot['nr'] ?></b><span>Marked not renewing</span></div>
  <div class="stat"><b><?= (int) $tot['stay'] ?> <small class="muted">(<?= $pct((int) $tot['stay'], (int) $tot['now']) ?>%)</small></b><span>Of them in a <?= e($short) ?> class</span></div>
  <div class="stat"><b><?= (int) $tot['next'] ?></b><span>Booked into <?= e($short) ?> classes<?= $nextTerm['ready'] ? '' : ' (estimate)' ?></span></div>
</div>

<?php require __DIR__ . '/_coach_tally.php'; ?>

<?php if ($red && $only !== 'green' && $only !== 'amber'): ?>
<section class="card retg-flags">
  <h2>Classes to build up (<?= count($red) ?>)</h2>
  <table class="list">
    <thead><tr><th>Class</th><th class="num"><?= e($short) ?></th><th class="num">Now</th><th class="num">Not renewing</th><th class="num">Not in a <?= e($short) ?> class</th><th class="num">New in <?= e($short) ?></th></tr></thead>
    <tbody><?php foreach ($red as $b): ?>
      <tr>
        <td><a href="/classes/<?= (int) ($b['new_class'] ? $b['next_id'] : $b['id']) ?>"><?= e($b['name']) ?></a><?php if ($b['new_class']): ?> <span class="badge neutral">New for <?= e($short) ?></span><?php endif; ?></td>
        <td class="num"><b><?= (int) $b['score'] ?></b><?= $b['estimate'] ? '*' : '' ?></td>
        <td class="num"><?= (int) $b['now'] ?></td>
        <td class="num"><?= (int) $b['nr'] ?></td>
        <td class="num"><?= (int) $b['gone'] ?></td>
        <td class="num"><?= (int) $b['new'] ?></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table>
  <?php if (array_filter($red, fn($b) => $b['estimate'])): ?><p class="muted small">* estimate: no <?= e($short) ?> class found for it yet.</p><?php endif; ?>
</section>
<?php endif; ?>

<?php if (!$grid): ?>
<section class="card"><p>No classes found for <?= e($term['label']) ?>.</p></section>
<?php else: ?>
<p class="retg-days"><?php foreach (array_keys($grid) as $day): ?><a href="#rd-<?= e(strtolower($day ?: 'other')) ?>"><?= e($day ?: 'Other') ?></a><?php endforeach; ?></p>

<?php foreach ($grid as $day => $times):
  $pitches = [];
  foreach ($times as $slots) { foreach (array_keys($slots) as $p) { $pitches[(string) $p] = true; } }
  $pitches = array_keys($pitches);
  usort($pitches, fn($a, $b) => strnatcmp($a, $b));
  $dayBlocks = 0; $dayRed = 0;
  foreach ($times as $slots) { foreach ($slots as $list) { foreach ($list as $b) { $dayBlocks++; $dayRed += $b['band'] === 'red' ? 1 : 0; } } } ?>
<section class="card rota-day retg-day" id="rd-<?= e(strtolower($day ?: 'other')) ?>">
  <h2><?= e($day ?: 'Other classes') ?> <small class="muted"><?= $dayBlocks ?> class<?= $dayBlocks === 1 ? '' : 'es' ?><?= $dayRed ? ' · ' . $dayRed . ' to build up' : '' ?></small></h2>
  <div class="table-wrap">
  <?php $retgLead ??= function_exists('retg_leads') ? retg_leads($blocks) : []; ?>
  <table class="rota retg">
    <thead><tr><th></th><?php foreach ($pitches as $p): ?><th><?= $p === '' ? '—' : 'Pitch ' . e($p) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach ($times as $time => $slots): ?>
      <tr><th><?= $time === '' ? '—' : e(time_label((string) $time)) ?></th>
      <?php foreach ($pitches as $p): $list = $slots[$p] ?? []; ?>
        <td class="<?= $list ? '' : 'empty' ?>">
          <?php foreach ($list as $b): $dim = $only && $b['band'] !== $only; $bid = (int) ($b['new_class'] ? $b['next_id'] : $b['id']); ?>
          <span class="retg-coach"><?= e($retgLead[$bid] ?? 'No coach on the rota') ?></span>
          <a class="retg-block retg-<?= e($b['band']) ?><?= $dim ? ' retg-dim' : '' ?>" href="/classes/<?= (int) ($b['new_class'] ? $b['next_id'] : $b['id']) ?>" title="<?= e($b['name']) ?>">
            <span class="retg-top"><b><?= e($b['code'] ?: '?') ?></b><?= $b['age'] !== '' ? ' ' . e($b['age']) : '' ?><span class="retg-word"><?= e($bandWord[$b['band']]) ?></span></span>
            <span class="retg-score"><b><?= (int) $b['score'] ?></b><small>/<?= (int) $max ?> for <?= e($short) ?><?= $b['estimate'] ? ' (est.)' : '' ?></small></span>
            <?php if ($b['new_class']): ?>
            <span class="retg-line">New class for <?= e($short) ?></span>
            <?php else: ?>
            <span class="retg-line">Now <b><?= (int) $b['now'] ?></b> · Not renewing <b><?= (int) $b['nr'] ?></b></span>
            <span class="retg-line">In a <?= e($short) ?> class <b><?= (int) $b['stay'] ?></b> · Not <b><?= (int) $b['gone'] ?></b></span>
            <?php if ($b['new'] || $b['moved']): ?><span class="retg-line retg-extra"><?= $b['new'] ? '+' . (int) $b['new'] . ' new' : '' ?><?= $b['new'] && $b['moved'] ? ' · ' : '' ?><?= $b['moved'] ? (int) $b['moved'] . ' moving to another class' : '' ?></span><?php endif; ?>
            <?php endif; ?>
          </a>
          <?php endforeach; ?>
        </td>
      <?php endforeach; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
<?php endforeach; ?>
<?php endif; ?>

<p class="muted small">How it's worked out: <b>Now</b> = children in the class this term (not trials; anyone marked not renewing still counts until they lapse). <b>In a <?= e($short) ?> class</b> = of those, who has a place in any <?= e($nextTerm['label']) ?> class. The big number = children in this class's <?= e($nextTerm['label']) ?> version, including anyone new. Green <?= (int) $green ?>+, amber <?= (int) $amber ?>–<?= (int) $green - 1 ?>, red under <?= (int) $amber ?>.</p>
