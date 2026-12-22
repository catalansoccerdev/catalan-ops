<?php /* Quick editor for one camp day (8 Dec 2026). Needs $bk (booking with price/owed), $bkBack. Optional $bkLunch, $bkHead. */
$bkId = (int) $bk['id'];
$bkOv = isset($bk['price_override']) && $bk['price_override'] !== null && $bk['price_override'] !== '';
$bkR = camp_rates();
$bkPaid = (float) $bk['paid'];
$bkPrice = (float) ($bk['price'] ?? 0);
$bkOwed = (float) ($bk['owed'] ?? max(0, $bkPrice - $bkPaid));
$bkHid = csrf_field() . '<input type="hidden" name="back" value="' . e($bkBack) . '">';
?>
<div class="cc-bk">
  <?php if (!empty($bkHead)): ?><div class="cc-bk-head"><b><?= e((string) ($bk['first_name'] ?? '')) ?></b> · <?= fdate($bk['day'], 'D j M') ?></div><?php endif; ?>
  <div class="cc-bk-tools">
    <form method="post" action="/camps/bookings/<?= $bkId ?>/toggle"><?= $bkHid ?><input type="hidden" name="field" value="am"><button class="cc-tog<?= $bk['addon_am'] ? ' on' : '' ?>" title="Early KO 9–10am, +<?= money($bkR['am']) ?>. Tap to <?= $bk['addon_am'] ? 'take off' : 'add' ?>"><?= $bk['addon_am'] ? '&#10003;' : '+' ?> Early KO</button></form>
    <form method="post" action="/camps/bookings/<?= $bkId ?>/toggle"><?= $bkHid ?><input type="hidden" name="field" value="pm"><button class="cc-tog<?= $bk['addon_pm'] ? ' on' : '' ?>" title="Extra Time to 5pm, +<?= money($bkR['pm']) ?>. Tap to <?= $bk['addon_pm'] ? 'take off' : 'add' ?>"><?= $bk['addon_pm'] ? '&#10003;' : '+' ?> Extra Time</button></form>
    <?php if (!empty($bkLunch)): ?><form method="post" action="/camps/bookings/<?= $bkId ?>/toggle"><?= $bkHid ?><input type="hidden" name="field" value="lunch"><button class="cc-tog<?= !empty($bk['had_lunch']) ? ' on' : '' ?>" title="Had lunch"><?= !empty($bk['had_lunch']) ? '&#10003;' : '+' ?> Lunch</button></form><?php endif; ?>
    <details class="cc-icowrap"><summary class="cc-ico<?= $bkOv || !empty($bk['free_gift']) ? ' on' : '' ?>" title="Change the price" aria-label="Change the price">&pound;</summary>
      <div class="cc-pop">
        <form method="post" action="/camps/bookings/<?= $bkId ?>/price" class="cc-form"><?= $bkHid ?>
          <b><?= e((string) ($bk['first_name'] ?? '')) ?> · <?= fdate($bk['day'], 'D j M') ?>: <?= money($bkPrice) ?></b>
          <div class="cc-mode"><label class="cc-check"><input type="radio" name="mode" value="set" checked> Set the price</label><label class="cc-check"><input type="radio" name="mode" value="off"> Take an amount off</label></div>
          <label>Amount (£)<input name="amount" inputmode="decimal" required placeholder="e.g. <?= e(number_format($bkPrice, 2, '.', '')) ?> or 5"></label>
          <label>Reason<select name="reason" required><option value="">Choose…</option><?php foreach (CAMP_PRICE_REASONS as $rs): ?><option <?= ($bk['price_reason'] ?? '') === $rs ? 'selected' : '' ?>><?= e($rs) ?></option><?php endforeach; ?></select></label>
          <label>Note<input name="note" maxlength="255" value="<?= e((string) ($bk['price_note'] ?? '')) ?>" placeholder="optional (needed for Other)"></label>
          <?php // 21 Dec 2026: put the same change on more of the family's days at once
            $bkFam = (int) ($bk['family_id'] ?? 0);
            if ($bkFam && !isset($GLOBALS['cc_bk_fam'][$bkFam])) {
                $GLOBALS['cc_bk_fam'][$bkFam] = Db::all("SELECT b.id, b.day, b.price_override, c.first_name FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id
                    WHERE b.family_id = ? AND b.cancelled = 0 AND b.day >= CURDATE() - INTERVAL 14 DAY ORDER BY b.day, c.first_name LIMIT 40", [$bkFam]);
            }
            $bkOthers = $bkFam ? array_values(array_filter($GLOBALS['cc_bk_fam'][$bkFam], fn ($o) => (int) $o['id'] !== $bkId)) : []; ?>
          <?php if ($bkOthers): ?>
          <fieldset class="cc-also"><legend>Also change</legend>
            <label class="cc-check"><input type="checkbox" data-also-all> <b>All their other days (<?= count($bkOthers) ?>)</b></label>
            <?php foreach ($bkOthers as $o): ?><label class="cc-check"><input type="checkbox" name="also[]" value="<?= (int) $o['id'] ?>"> <?= e((string) $o['first_name']) ?> · <?= fdate($o['day'], 'D j M') ?><?= $o['price_override'] !== null ? ' <span class="cc-hint">(price already changed)</span>' : '' ?></label><?php endforeach; ?>
          </fieldset>
          <?php endif; ?>
          <button class="cc-btn small primary">Save price</button>
          <?php if ($bkOv): ?><button class="cc-btn small ghost" name="clear" value="1" formnovalidate>Back to normal price</button><?php endif; ?>
        </form>
        <div class="cc-form cc-row">
          <form method="post" action="/camps/bookings/<?= $bkId ?>/toggle"><?= $bkHid ?><input type="hidden" name="field" value="free"><button class="cc-btn small ghost"><?= !empty($bk['free_gift']) ? 'Not a free day' : 'Make it a free day' ?></button></form>
        </div>
      </div>
    </details>
    <details class="cc-icowrap"><summary class="cc-ico danger" title="Cancel this day" aria-label="Cancel this day">&times;</summary>
      <div class="cc-pop">
        <form method="post" action="/camps/bookings/<?= $bkId ?>/cancel" class="cc-form"><?= $bkHid ?>
          <b>Cancel <?= e((string) ($bk['first_name'] ?? '')) ?> on <?= fdate($bk['day'], 'D j M') ?>?</b>
          <input name="note" placeholder="Why cancelled?" maxlength="200" aria-label="Why cancelled?">
          <label>Cancellation charge (&pound;)<input name="charge" value="0" inputmode="decimal"></label>
          <?php if ($bkPaid > 0): ?><label class="cc-check"><input type="checkbox" name="to_credit" value="1" checked> Put the <?= money($bkPaid) ?> paid (less any charge) on their account</label><?php endif; ?>
          <button class="cc-btn small danger">Cancel this day</button>
        </form>
      </div>
    </details>
  </div>
  <div class="cc-bk-money"><b><?= money($bkPrice) ?></b><?php if ($bkOv): ?> <span class="cc-bk-why"><?= e((string) $bk['price_reason']) ?><?= !empty($bk['price_note']) ? ': ' . e((string) $bk['price_note']) : '' ?></span><?php elseif (!empty($bk['free_gift'])): ?> <span class="cc-bk-why">Free day</span><?php endif; ?>
    <?php if ($bkOwed > 0.004): ?><span class="owes"><?= money($bkOwed) ?> to pay</span><?= $bkPaid > 0 ? ' <span class="muted">' . money($bkPaid) . ' paid</span>' : '' ?>
    <?php elseif ($bkPaid > 0): ?><span class="paid">&#10003; Paid<?= !empty($bk['pay_method']) ? ' · ' . e((string) $bk['pay_method']) : '' ?></span>
    <?php elseif (!empty($bk['pre_pay'])): ?><span class="muted" title="Camps before <?= e(fdate(camp_pay_from(), 'j M Y')) ?> were paid through the old system">Paid in the old system</span><?php endif; ?></div>
</div>