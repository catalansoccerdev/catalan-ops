<?php
/** @var array $settings @var bool $open @var string $stripeMode */
$s = $settings;
?>
<div class="mca-head">
  <h1>Settings</h1>
  <p class="mca-chip <?= $open ? 'mca-chip-green' : 'mca-chip-red' ?>"><?= $open ? 'Shop open' : 'Shop closed' ?></p>
</div>

<form method="post" class="mca-stack mca-settings">
  <?= mc_csrf_field() ?><input type="hidden" name="do" value="settings_save">

  <div class="mca-card mca-stack">
    <h2>Shop</h2>
    <label class="mca-check"><input type="checkbox" name="shop_open" value="1"<?= $s['shop_open'] === '1' ? ' checked' : '' ?>> Shop is taking orders</label>
    <div class="mca-fields">
      <div><label for="price">Price per card (£)</label><input id="price" name="price" type="text" inputmode="decimal" value="<?= e(number_format((int)$s['price_pence'] / 100, 2, '.', '')) ?>"></div>
      <div><label for="dd">Last day to order</label><input id="dd" name="deadline_date" type="date" value="<?= e($s['deadline_date']) ?>"><span class="mca-hint">The shop closes itself at midnight that day.</span></div>
      <div><label for="dl">Deadline as parents see it</label><input id="dl" name="deadline_label" type="text" maxlength="40" value="<?= e($s['deadline_label']) ?>" placeholder="Fri 11 Dec"></div>
      <div><label for="ne">Order emails go to</label><input id="ne" name="notify_email" type="email" value="<?= e($s['notify_email']) ?>"></div>
    </div>
  </div>

  <div class="mca-card mca-stack">
    <h2>Members only</h2>
    <p class="mca-muted">Parents need the members' code to open the shop. Send it to class and camp families in the Christmas email. Capitals, spaces and dashes don't matter. Leave it empty to open the shop to everyone. If you change it, parents need the new code.</p>
    <div class="mca-fields">
      <div><label for="ac">Members' code</label><input id="ac" name="access_code" type="text" maxlength="40" value="<?= e($s['access_code']) ?>" placeholder="e.g. MEGA-2176" autocomplete="off"></div>
      <?php if (mc_members_only($s)): ?>
      <div><label for="ml">Members' link (opens the shop without typing the code)</label><input id="ml" type="text" readonly value="<?= e(mc_members_link($s)) ?>"></div>
      <?php endif; ?>
    </div>
  </div>

  <div class="mca-card mca-stack">
    <h2>Wording on the shop</h2>
    <div><label for="ht">Main heading</label><input id="ht" name="hero_title" type="text" maxlength="120" value="<?= e($s['hero_title']) ?>"></div>
    <div><label for="hx">Intro text (the price is added in front automatically)</label><textarea id="hx" name="hero_text" rows="3" maxlength="400"><?= e($s['hero_text']) ?></textarea></div>
    <div><label for="ct">When and where cards are handed out</label><input id="ct" name="collection_text" type="text" maxlength="300" value="<?= e($s['collection_text']) ?>"></div>
    <div><label for="cs">Card size (shown in the questions; leave empty to hide)</label><input id="cs" name="card_size" type="text" maxlength="200" value="<?= e($s['card_size']) ?>" placeholder="e.g. A4, printed on thick gloss card"></div>
    <div><label for="cl">Message when orders are closed</label><input id="cl" name="closed_text" type="text" maxlength="300" value="<?= e($s['closed_text']) ?>"></div>
  </div>

  <div class="mca-card mca-stack">
    <h2>Card payments</h2>
    <?php if ($stripeMode === 'live'): ?>
      <p class="mca-chip mca-chip-green">Stripe checkout is on (live)</p>
      <p class="mca-muted">Parents pay on Stripe's page and orders are marked paid automatically.</p>
    <?php elseif ($stripeMode === 'test'): ?>
      <p class="mca-chip mca-chip-sun">Stripe checkout is in test mode</p>
      <p class="mca-muted">Use Stripe's test card 4242 4242 4242 4242. Swap in the live key before parents order.</p>
    <?php else: ?>
      <p class="mca-chip mca-chip-red">Stripe checkout is not set up yet</p>
      <p class="mca-muted">Matt adds the Stripe secret key on the server. Until then you can paste a Stripe payment link below (set it to £25 with "let customers adjust quantity" on); those orders need marking paid by hand.</p>
    <?php endif; ?>
    <div><label for="pl">Stripe payment link (only used if checkout isn't set up)</label><input id="pl" name="stripe_payment_link" type="url" value="<?= e($s['stripe_payment_link']) ?>" placeholder="https://buy.stripe.com/..."></div>
  </div>

  <div><button class="mca-btn mca-btn-red" type="submit">Save settings</button></div>
</form>
