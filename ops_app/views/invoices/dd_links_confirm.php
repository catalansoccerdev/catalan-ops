<p class="crumbs"><a href="<?= e($back) ?>">Direct Debit file</a></p>
<h1>Send the Direct Debit link</h1>
<?php $ok = array_values(array_filter($rows, fn ($r) => $r['i']['to'] !== '' && $r['i']['cs'] !== '')); $no = count($rows) - count($ok); ?>
<section class="card">
  <p><b><?= count($ok) ?></b> parent<?= count($ok) === 1 ? '' : 's' ?> will get a text with their own sign-up link and CS reference (1 text credit each). A note goes on each account.<?= $no ? ' <span class="bad-text">' . $no . ' can\'t be texted (see below).</span>' : '' ?></p>
  <?php if ($sample): ?><p class="small muted">Example: <?= e($sample) ?></p><?php endif; ?>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Family</th><th>Mobile</th><th>Ref</th><th>DD link last sent</th></tr></thead>
    <?php foreach ($rows as $r): $f = $r['f']; $i = $r['i']; ?>
      <tr><td><a href="/families/<?= (int) $f['id'] ?>"><?= e($f['name']) ?></a><?= !empty($f['hot_lead']) ? ' <span class="badge hot">Hot lead</span>' : '' ?></td>
        <td><?= $i['to'] !== '' ? e('0' . substr($i['to'], 2)) : '<span class="bad-text">No mobile</span>' ?></td>
        <td><?= $i['cs'] !== '' ? '<b>' . e($i['cs']) . '</b>' : '<span class="bad-text">No CS number</span>' ?><?= $i['why'] !== '' ? '<div class="small muted">' . e($i['why']) . '</div>' : '' ?></td>
        <td class="small <?= $i['last'] ? 'warn-text' : 'muted' ?>"><?= $i['last'] ? e(fdate(substr($i['last'], 0, 10), 'j M')) : 'never' ?></td></tr>
    <?php endforeach; ?>
  </table></div>
  <?php if ($ok): ?>
  <form method="post" action="/invoices/dd-export/bulk" class="inline-form"><?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e($back) ?>"><input type="hidden" name="action" value="ddlinks_send">
    <?php foreach ($ok as $r): ?><input type="hidden" name="ids[]" value="<?= (int) $r['f']['id'] ?>"><?php endforeach; ?>
    <button class="primary">Send <?= count($ok) ?> text<?= count($ok) === 1 ? '' : 's' ?></button> <a class="btn" href="<?= e($back) ?>">Cancel</a>
  </form>
  <?php else: ?><p><a class="btn" href="<?= e($back) ?>">Back</a></p><?php endif; ?>
</section>
