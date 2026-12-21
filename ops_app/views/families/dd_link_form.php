<p class="crumbs"><a href="/families/<?= (int) $family['id'] ?>">&larr; <?= e($family['name']) ?></a></p>
<h1>Send the Direct Debit link</h1>
<section class="card">
  <?php if ($i['to'] === ''): ?><p class="bad-text">There's no mobile number on this account. Add one on <a href="/families/<?= (int) $family['id'] ?>/edit">Edit details</a> first.</p><?php endif; ?>
  <?php if ($i['cs'] === ''): ?><p class="bad-text">This family has no CS number yet, so there's no Direct Debit reference. You can still type your own message below.</p><?php endif; ?>
  <dl class="facts">
    <dt>To</dt><dd><?= $i['to'] !== '' ? e('0' . substr($i['to'], 2)) : '—' ?></dd>
    <dt>Reference</dt><dd><b><?= e($i['cs'] ?: '—') ?></b><?= $i['why'] !== '' ? ' <span class="small muted">' . e($i['why']) . '</span>' : '' ?></dd>
    <?php if ($i['last']): ?><dt>Last sent</dt><dd class="warn-text"><?= e(fdate(substr($i['last'], 0, 10), 'D j M Y')) ?></dd><?php endif; ?>
  </dl>
  <form method="post" action="/families/<?= (int) $family['id'] ?>/dd-link" class="stack"><?= csrf_field() ?>
    <label>Message <span class="small muted">(change anything you like, including the reference at the end of the link: e.g. CS12345 → BCS12345 for a new mandate after a cancelled one. Up to 160 characters is 1 text credit.)</span>
      <textarea name="body" rows="5" maxlength="612" required><?= e($body) ?></textarea></label>
    <p class="small muted">The link opens the Smart Debit sign-up form with the reference after <code>dd/?</code> already filled in.</p>
    <div class="inline-form"><button class="primary"<?= $i['to'] === '' ? ' disabled' : '' ?>>Send text</button> <a class="btn" href="/families/<?= (int) $family['id'] ?>">Cancel</a></div>
  </form>
</section>
