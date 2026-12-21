<div class="cc cc-page cc-skin"><?php /* Catalan Camps look (5 Nov 2026): assets/camp.css */ ?>
<?php $cid0 = (int) $camp['id']; $fid = (int) $family['id']; ?>
<p class="crumbs"><a href="/camps">Camps</a> · <a href="/camps/<?= $cid0 ?>"><?= e($camp['title']) ?></a> · <a href="/camps/<?= $cid0 ?>/book">New booking</a></p>
<h1>Book <?= e($camp['title']) ?>: <?= e($family['name']) ?></h1>
<p class="small">Non-members <?= money($rates['card']) ?> a day by card or childcare vouchers, <?= money($rates['cash']) ?> cash · members <?= money($rates['member']) ?> card, <?= money($rates['member_cash']) ?> cash · <b>Full week (all 5 days) <?= money($rates['week']) ?></b> · Early KO +<?= money($rates['am']) ?> · Extra Time +<?= money($rates['pm']) ?>
  · <a href="/families/<?= $fid ?>/camps">Camp account</a></p>

<?php if (!$weeks): ?><p class="card muted">This camp has no weeks set yet.</p><?php endif; ?>

<?php if ($children && $weeks): ?>
<form method="post" action="/camps/<?= $cid0 ?>/book" class="stack" data-camp-book
      data-rates="<?= e(json_encode($rates)) ?>">
  <?= csrf_field() ?><input type="hidden" name="family" value="<?= $fid ?>">
  <?php foreach ($children as $c): $id = (int) $c['id']; $mine = $booked[$id] ?? []; ?>
  <section class="card camp-child" data-child="<?= $id ?>" data-name="<?= e($c['first_name']) ?>" data-member="<?= $c['member'] ? 1 : 0 ?>">
    <div class="card-head"><h2><?= e(trim($c['first_name'] . ' ' . $c['last_name'])) ?></h2>
      <span class="small"><?= $c['age'] !== null ? 'Age ' . (int) $c['age'] : '<span class="muted">No date of birth</span>' ?>
        · <?= $c['member'] ? '<span class="badge good">Member</span>' : '<span class="badge">Non-member</span>' ?></span></div>
    <?php if (trim((string) $c['camp_notes']) !== '' && preg_match('/\[[A-Z]!\]/', (string) $c['camp_notes'])): ?>
      <details class="flag small"><summary><span class="badge bad">⚑ Medical / alert</span></summary><div class="bad-text"><?= nl2br(e(implode("\n", array_map(fn($l) => trim(preg_replace('/\[[A-Z]!\]/', '', $l)), array_filter(preg_split('/\R/', (string) $c['camp_notes']), fn($l) => (bool) preg_match('/\[[A-Z]!\]/', $l)))))) ?></div></details>
    <?php endif; ?>
    <?php foreach ($weeks as $start => $days):
        if ($days[4]['day'] < $today) continue;
        $open = array_filter($days, fn($d) => !$d['closed'] && $d['day'] >= $today && !isset($mine[$d['day']]));
        $canWeek = count(array_filter($days, fn($d) => isset($mine[$d['day']]) || (!$d['closed'] && $d['day'] >= $today))) === 5 && $open; ?>
    <div class="table-wrap"><table class="list camp-week" data-week="<?= e($start) ?>">
      <thead><tr><th>w/c <?= fdate($start, 'j M') ?></th>
        <?php foreach ($days as $d): ?><th class="center"><?= fdate($d['day'], 'D') ?><div class="small muted"><?= fdate($d['day'], 'j') ?></div></th><?php endforeach; ?>
        <th class="center">Full week</th></tr></thead>
      <tbody>
      <?php foreach (['day' => 'Book', 'am' => 'Early KO', 'pm' => 'Extra Time'] as $k => $label): ?>
        <tr><td class="nowrap"><?= $label ?></td>
        <?php foreach ($days as $d): $b = $mine[$d['day']] ?? null; ?>
          <td class="center">
          <?php if ($b): ?>
            <?= $k === 'day' ? '<span class="badge good" data-booked>Booked</span>' : (($k === 'am' && $b['addon_am']) || ($k === 'pm' && $b['addon_pm']) ? '✓' : '') ?>
          <?php elseif ($d['closed'] || $d['day'] < $today): ?>
            <?= $k === 'day' ? '<span class="small muted">' . ($d['closed'] ? 'Closed' : 'Past') . '</span>' : '' ?>
          <?php else: ?>
            <input type="checkbox" name="<?= $k ?>[<?= $id ?>][]" value="<?= e($d['day']) ?>" data-kind="<?= $k ?>" data-day="<?= e($d['day']) ?>" aria-label="<?= $label ?> <?= fdate($d['day'], 'D j M') ?>">
          <?php endif; ?>
          </td>
        <?php endforeach; ?>
          <td class="center"><?php if ($k === 'day' ? $canWeek : $open): ?><input type="checkbox" data-all="<?= $k ?>" aria-label="<?= $k === 'day' ? 'Full week' : $label . ' every day' ?>"><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endforeach; ?>
  </section>
  <?php endforeach; ?>

  <div class="card camp-total">
    <div data-total-lines class="small"></div>
    <p><b>Total for these new days:</b> <span data-total-card>£0.00</span> card / childcare vouchers · <span data-total-cash>£0.00</span> cash</p>
    <p class="small muted">The full-week price applies once a child has all 5 days of a week. You'll take payment on the next screen.</p>
    <div class="row actions"><button class="primary">Book and take payment</button></div>
  </div>
</form>
<?php endif; ?>

<details class="card" <?= !$children ? 'open' : '' ?>>
  <summary><b><?= $children ? 'Add another child' : 'Add their child' ?></b></summary>
  <form method="post" action="/camps/<?= $cid0 ?>/book/child" class="stack">
    <?= csrf_field() ?><input type="hidden" name="family" value="<?= $fid ?>">
    <div class="row">
      <label class="grow">First name<input name="child_first" required></label>
      <label class="grow">Last name<input name="child_last"></label>
      <label>Date of birth<input name="child_dob" type="date"></label>
    </div>
    <label>Medical / allergies (shows in red on the register)<input name="child_medical"></label>
    <div class="row actions"><button>Add child</button></div>
  </form>
</details>

</div>
