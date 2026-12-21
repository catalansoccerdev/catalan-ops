<?php /** @var array $groups */ ?>
<div class="mca-head">
  <h1>Hand-out list</h1>
  <?php if ($groups): ?><button class="mca-btn mca-btn-white mca-noprint" type="button" data-print>Print for coaches</button><?php endif; ?>
</div>
<p class="mca-muted">Paid and printed orders still to hand out, by class. "Parent" means give the cards to the parent at pick-up so it stays a surprise.</p>

<?php if (!$groups): ?>
  <p class="mca-empty">Nothing to hand out right now.</p>
<?php endif; ?>
<?php foreach ($groups as $class => $orders): ?>
<section class="mca-card mca-flush mca-group">
  <h2 class="mca-group-h"><?= e($class) ?> <span class="mca-muted">· <?= count($orders) ?> famil<?= count($orders) === 1 ? 'y' : 'ies' ?></span></h2>
  <div class="mca-table-wrap">
    <table class="mca-table">
      <thead><tr><th scope="col">Child</th><th scope="col">Cards</th><th scope="col">Give to</th><th scope="col">Status</th><th scope="col" class="mca-noprint"><span class="mca-sr">Action</span></th></tr></thead>
      <tbody>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td><span class="mca-strong"><?= e($o['child_name']) ?></span><br><span class="mca-muted"><?= e($o['parent_name']) ?> · <a href="?p=order&amp;id=<?= (int)$o['id'] ?>"><?= e($o['ref']) ?></a></span></td>
          <td><?= e($o['items_text']) ?></td>
          <td><?= $o['handover'] === 'parent' ? '<span class="mca-chip mca-chip-sun">Parent</span>' : '<span class="mca-chip">Child</span>' ?></td>
          <td><span class="mca-status mca-status-<?= e($o['status']) ?>"><?= e(MC_STATUSES[$o['status']]) ?></span></td>
          <td class="mca-noprint">
            <form method="post"><?= mc_csrf_field() ?><input type="hidden" name="do" value="collected"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><button class="mca-btn mca-btn-white mca-btn-sm" type="submit">Handed out</button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endforeach; ?>
