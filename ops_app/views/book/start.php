<?php $o = fn(string $k) => e((string) ($old[$k] ?? '')); $oc = fn(int $i, string $k) => e((string) ($old['child'][$i][$k] ?? '')); ?>
<h1>Book a Catalan Class</h1>
<?php if (!$open): ?>
  <div class="bk-card"><p>Online booking isn't open at the moment. Please get in touch and we'll find a class for your child.</p></div>
<?php else: ?>
<div class="bk-card bk-intro">
  <h2>Reserve your place for <?= money($fee) ?></h2>
  <p>Your <?= money($fee) ?> booking fee secures your child's space in a class. <b>We won't take the money yet</b>: it's held on your card until we confirm your booking,
    usually within 24 hours. Once confirmed, a member of our team will be in touch to arrange the remaining amount owed for the term and to set up your payments.
    The booking fee comes off the term fee.</p>
  <p class="bk-groups"><?php foreach ($groups as $g): ?><span><b><?= e($g['label']) ?></b> <?= $g['min'] ?><?= $g['max'] >= 16 ? '+' : '–' . $g['max'] ?> years</span><?php endforeach; ?></p>
</div>
<?php if ($error): ?><div class="bk-error"><?= e($error) ?></div><?php endif; ?>
<form method="post" action="/book" class="bk-form">
  <?= csrf_field() ?>
  <div class="bk-hp" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
  <fieldset class="bk-card">
    <legend>Your details</legend>
    <label>Your name<input name="parent_name" value="<?= $o('parent_name') ?>" required autocomplete="name"></label>
    <div class="bk-two">
      <label>Email<input type="email" name="email" value="<?= $o('email') ?>" required autocomplete="email"></label>
      <label>Mobile<input type="tel" name="phone" value="<?= $o('phone') ?>" required autocomplete="tel"></label>
    </div>
    <label class="bk-short">Postcode<input name="postcode" value="<?= $o('postcode') ?>" autocomplete="postal-code"></label>
    <div class="bk-two">
      <label>Emergency contact name<input name="emergency_name" value="<?= $o('emergency_name') ?>" required></label>
      <label>Emergency contact number<input type="tel" name="emergency_phone" value="<?= $o('emergency_phone') ?>" required></label>
    </div>
  </fieldset>
  <?php for ($i = 0; $i < 4; $i++): $has = ($old['child'][$i]['first'] ?? '') !== ''; ?>
    <?php if ($i > 0): ?><details class="bk-more" <?= $has ? 'open' : '' ?>><summary>+ Add another child</summary><?php endif; ?>
    <fieldset class="bk-card">
      <legend><?= $i === 0 ? 'Your child' : 'Child ' . ($i + 1) ?></legend>
      <div class="bk-two">
        <label>First name<input name="child[<?= $i ?>][first]" value="<?= $oc($i, 'first') ?>" <?= $i === 0 ? 'required' : '' ?>></label>
        <label>Last name<input name="child[<?= $i ?>][last]" value="<?= $oc($i, 'last') ?>"></label>
      </div>
      <label class="bk-short">Date of birth<input type="date" name="child[<?= $i ?>][dob]" value="<?= $oc($i, 'dob') ?>" <?= $i === 0 ? 'required' : '' ?>></label>
      <label>Medical conditions, allergies or anything we should know<textarea name="child[<?= $i ?>][medical]" rows="2"><?= $oc($i, 'medical') ?></textarea></label>
    </fieldset>
  <?php endfor; ?>
  <?= str_repeat('</details>', 3) ?>
  <div class="bk-card">
    <label class="bk-check"><input type="checkbox" name="photo" value="1" <?= !empty($old['photo']) ? 'checked' : '' ?>> <span>I'm happy for photos and videos of my child at sessions to be used by Catalan Soccer.</span></label>
    <label class="bk-check"><input type="checkbox" name="privacy" value="1" required <?= !empty($old['privacy']) ? 'checked' : '' ?>> <span>I agree to Catalan Soccer keeping these details to run my child's classes, as set out in the <a href="https://catalansoccer.com/privacy-policy" target="_blank" rel="noopener">privacy policy</a>.</span></label>
  </div>
  <button class="bk-btn">Next: choose a class</button>
</form>
<?php endif; ?>
