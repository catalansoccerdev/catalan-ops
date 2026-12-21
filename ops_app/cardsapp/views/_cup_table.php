<?php
/* Cards app: the Champions Cup group table (17 Dec 2026). $table from dtcup_table (best first), $first = the child's first name.
   The top two go through. */
?>
<div class="panel cup-table-wrap">
  <table class="cup-table">
    <caption class="sr-only">Group table: the top two go through</caption>
    <thead><tr><th scope="col">#</th><th scope="col" class="ct-team">Team</th><th scope="col">P</th><th scope="col">W</th><th scope="col">D</th><th scope="col">L</th><th scope="col">GD</th><th scope="col">Pts</th></tr></thead>
    <tbody>
      <?php foreach ($table as $i => $row): $mine = $row['team'] === 0; ?>
        <tr class="<?= $mine ? 'mine' : '' ?><?= $i < 2 ? ' thru' : '' ?>">
          <td><?= $i + 1 ?></td>
          <th scope="row" class="ct-team"><?= ca_crest($mine ? -1 : (int) $row['kit'], $mine ? $first : (string) $row['name']) ?><span><?= e($mine ? $first . '’s team' : (string) $row['name']) ?></span></th>
          <td><?= (int) $row['played'] ?></td><td><?= (int) $row['won'] ?></td><td><?= (int) $row['drawn'] ?></td><td><?= (int) $row['lost'] ?></td>
          <td><?= $row['gd'] > 0 ? '+' : '' ?><?= (int) $row['gd'] ?></td><td class="ct-pts"><?= (int) $row['pts'] ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <p class="small muted ct-key">The top two go through to the last 16.</p>
</div>
