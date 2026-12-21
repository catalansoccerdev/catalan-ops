<?php require __DIR__ . '/_tabs.php'; ?>
<?php $lvl = ['High' => 'bad', 'Medium' => 'warn', 'Low' => 'neutral']; ?>
<h1>Families at risk</h1>
<p class="muted small">Current members (a paid place in a class running now), scored on what usually comes before someone leaving: marked not renewing (40), missed sessions (8 each in their last 4 registers, +12 if the last 2 or more were in a row), a failed Direct Debit (30), a declined card (20), no Direct Debit set up with money to bill (15), and invoices unpaid for over 3 weeks (10). 50+ is high, 30+ medium. Only scores of 20 or more are listed.</p>
<div class="stats">
  <div class="stat"><b><?= (int) $risk['high'] ?></b><span>High risk</span></div>
  <div class="stat"><b><?= (int) $risk['total'] ?></b><span>Families listed</span></div>
  <div class="stat quiet"><b><?= (int) $risk['members'] ?></b><span>Current member families</span></div>
</div>
<section class="card">
  <?php if (!$risk['rows']): ?><p class="muted">Nobody at risk right now.</p><?php endif; ?>
  <table class="list">
    <?php if ($risk['rows']): ?><tr><th>Family</th><th>Why</th><th class="num">Score</th></tr><?php endif; ?>
    <?php foreach ($risk['rows'] as $r): ?>
    <tr><td><a href="/families/<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a><?= $r['legacy_id'] ? ' <span class="small muted">CS' . (int) $r['legacy_id'] . '</span>' : '' ?>
        <?= $r['phone'] ? '<div class="small"><a class="muted" href="tel:' . e($r['phone']) . '">' . e($r['phone']) . '</a></div>' : '' ?></td>
      <td class="small"><?= implode('<br>', array_map('e', $r['why'])) ?></td>
      <td class="num"><span class="badge <?= $lvl[$r['level']] ?>"><?= e($r['level']) ?> · <?= (int) $r['score'] ?></span></td></tr>
    <?php endforeach; ?>
  </table>
</section>
