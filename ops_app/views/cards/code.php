<?php /* Dream Team cards: look up one code (14 Nov 2026). */ ?>
<?php require APP_ROOT . '/views/cards/_tabs.php'; ?>
<section class="card">
  <form method="get" action="/cards/codes" class="row">
    <label>Card code<input name="code" value="<?= e($raw) ?>" required autocomplete="off" placeholder="K7P-4QM"></label>
    <button class="primary">Find</button>
  </form>
  <p class="small muted">Typing it without the DT or the dashes works too.</p>
</section>

<?php if ($code !== '' && !$c): ?>
  <section class="card"><p>No card has the code <b class="dtc-codetext"><?= e($code) ?></b>. Check for a mistyped letter.</p></section>
<?php endif; ?>

<?php if ($c && ($d || $c['pack'] !== null || $c['player_id'] !== null)): $isPack = $c['pack'] !== null; ?>
<section class="card dtc-code">
  <div>
    <?php if (!$isPack && $d): $cardSize = 'sm'; require APP_ROOT . '/views/cards/_card.php'; ?>
    <?php elseif (!$isPack): ?><div class="dtc-packmark">?<small>picked when scanned</small></div>
    <?php else: ?><div class="dtc-packmark">Pack<small>of <?= count(dtc_pack_list($c['pack'])) ?></small></div><?php endif; ?>
  </div>
  <div>
    <h2 class="dtc-codetext"><?= e($c['code']) ?> <?= dtc_code_badge((string) $c['status']) ?></h2>
    <dl class="facts">
      <?php if ($isPack && !empty($shop)): ?>
        <dt>Pack</dt><dd><?= e(DTCOIN_PACKS[$shop['pack']]['name'] ?? 'Pack') ?> bought in the coin shop for <?= number_format(-(int) $shop['coins']) ?> coins. It held <?= e(dtc_pack_label($c['pack'])) ?></dd>
      <?php elseif ($isPack): ?>
        <dt>Pack</dt><dd>Opens <?= e(dtc_pack_label($c['pack'])) ?>, picked when it’s opened</dd>
      <?php elseif ($c['player_id'] !== null): ?>
        <dt>Printed card</dt><dd><?= $pl ? e($pl['name']) . ' · front no. ' . sprintf('%02d', (int) $pl['no']) : 'A player no longer in the print list' ?><?= (int) $c['potw'] === 1 ? ' · <span class="dtc-pill dtc-r-potw">Player of the Week</span> (never Base)' : '' ?></dd>
        <?php if ($d): ?>
          <dt>Scan gave</dt><dd><a href="/cards/<?= (int) $d['id'] ?>"><?= e($d['name']) ?></a> <?= dtc_rarity_pill((string) $d['rarity']) ?> <?= e((string) ($d['version'] ?? '')) ?> · <?= e($d['series']) ?> #<?= (int) $d['card_no'] ?><?= $c['status'] !== 'claimed' ? ' <span class="muted small">(taken back: it gives this again when added)</span>' : '' ?></dd>
        <?php else: ?>
          <dt>Version</dt><dd><?= $plOdds !== '' ? 'Picked when it’s scanned: ' . e($plOdds) : '<span class="badge warn">No Live version yet</span> It says “Not quite ready” until one is Live.' ?></dd>
        <?php endif; ?>
      <?php else: ?>
        <dt>Card</dt><dd><a href="/cards/<?= (int) $d['id'] ?>"><?= e($d['name']) ?></a> · <?= e($d['series']) ?> #<?= (int) $d['card_no'] ?> <?= dtc_status_badge((string) $d['status']) ?></dd>
      <?php endif; ?>
      <dt>Batch</dt><dd><a href="/cards/batches/<?= (int) $c['batch_id'] ?>"><?= e($c['batch_name']) ?></a></dd>
      <dt>QR link</dt><dd class="small"><?= e(dtc_qr_url((string) $c['code'])) ?></dd>
      <?php if ($c['status'] === 'claimed'): ?>
        <dt>Claimed by</dt><dd><?php if ($c['claimed_child_id']): ?><a href="/children/<?= (int) $c['claimed_child_id'] ?>"><?= e(trim($c['first_name'] . ' ' . $c['last_name'])) ?></a><?php else: ?><span class="muted">A child no longer in Ops</span><?php endif; ?></dd>
        <dt>Claimed</dt><dd><?= e(fdate($c['claimed_at'], 'j M Y, H:i')) ?></dd>
      <?php endif; ?>
      <?php if ($c['status'] === 'void' && $c['void_reason']): ?><dt>Why cancelled</dt><dd><?= e($c['void_reason']) ?></dd><?php endif; ?>
    </dl>

    <?php if ($isPack && $packCards): ?>
      <p class="small muted">Cards it gave</p>
      <div class="dtc-packcards">
        <?php foreach ($packCards as $d): ?><a href="/cards/<?= (int) $d['id'] ?>"><?php $cardSize = 'sm'; require APP_ROOT . '/views/cards/_card.php'; ?></a><?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if (Auth::isAdmin() && $c['status'] === 'unclaimed'): ?>
      <form method="post" action="/cards/codes/<?= (int) $c['id'] ?>/void" class="row">
        <?= csrf_field() ?>
        <label>Reason <span class="small">(optional)</span><input name="reason" maxlength="160" placeholder="e.g. card lost, misprinted"></label>
        <button class="danger">Cancel this code</button>
      </form>
    <?php elseif ($c['status'] === 'claimed' && !empty($gone)): ?>
      <p class="small"><span class="badge">Can’t be taken back</span>
        <?php $g = $gone[0]; ?><?= $isPack ? 'A card from this pack was' : 'This card was' ?> <?= $g['state'] === 'traded' ? 'traded in for an upgrade' : 'archived when ' . ($c['claimed_child_id'] ? e($c['first_name']) : 'the child') . ' reached Prestige ' . (int) $g['archived_level'] ?>.</p>
    <?php elseif (Auth::isAdmin() && $c['status'] === 'claimed'): ?>
      <form method="post" action="/cards/codes/<?= (int) $c['id'] ?>/takeback" class="row">
        <?= csrf_field() ?>
        <?php if ($isPack && !empty($shop)): ?>
          <label class="inline"><input type="checkbox" name="confirm" value="1" required> Take this pack’s <?= count($packCards) ?> cards out of <?= $c['claimed_child_id'] ? e($c['first_name']) . '’s' : 'the' ?> collection and give back its <?= number_format(-(int) $shop['coins']) ?> coins</label>
          <button class="danger">Take this pack back</button>
        <?php elseif ($isPack): ?>
          <label class="inline"><input type="checkbox" name="confirm" value="1" required> Take this pack’s <?= count($packCards) ?> cards out of <?= $c['claimed_child_id'] ? e($c['first_name']) . '’s' : 'the' ?> collection so the code can be opened again (for example, it went to the wrong child)</label>
          <button class="danger">Take this pack back</button>
        <?php else: ?>
          <label class="inline"><input type="checkbox" name="confirm" value="1" required> Take this card out of <?= $c['claimed_child_id'] ? e($c['first_name']) . '’s' : 'the' ?> collection so the code can be added again (for example, it went to the wrong child)</label>
          <button class="danger">Take this card back</button>
        <?php endif; ?>
      </form>
    <?php elseif (Auth::isAdmin() && $c['status'] === 'void' && (int) $c['batch_id'] !== dtc_shop_batch()): ?>
      <form method="post" action="/cards/codes/<?= (int) $c['id'] ?>/void">
        <?= csrf_field() ?>
        <button>Restore this code</button>
      </form>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>
