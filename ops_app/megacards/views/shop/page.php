<?php
/** @var array $settings @var bool $open @var int $price @var array $sections @var int $cardCount
 *  @var array $featured @var string $error @var array $old @var bool $cancelled */
$title = 'Catalan Mega Cards';
$showNav = true;
$bodyAttrs = 'data-price="' . (int)$price . '"' . ($open ? ' data-open="1"' : '');
$priceStr = mc_money($price);
$o = fn($k, $d = '') => e($old[$k] ?? $d);
require __DIR__ . '/_head.php';
?>
<section class="hero" id="top" aria-label="Catalan Mega Cards">
  <div class="wrap hero-row">
    <div class="hero-copy">
      <?php if ($open): ?>
        <p class="pill-sun"><?= $settings['deadline_label'] !== '' ? 'ORDER BY ' . e(mb_strtoupper($settings['deadline_label'])) : 'ORDER ANY TIME' ?></p>
      <?php else: ?>
        <p class="pill-sun">ORDERS CLOSED</p>
      <?php endif; ?>
      <h1><?= e($settings['hero_title']) ?></h1>
      <p class="hero-text"><?= $open ? e($priceStr) . ' each. ' : '' ?><?= e($settings['hero_text']) ?></p>
      <?php if (!$open): ?><p class="hero-closed"><?= e($settings['closed_text']) ?></p><?php endif; ?>
      <p class="hero-cta"><a class="btn btn-sun btn-big" href="#designs">Browse the designs</a><?php if ($open): ?><a class="btn btn-ghost btn-big" href="#how">How it works</a><?php endif; ?></p>
    </div>
    <?php if ($featured): ?>
    <div class="hero-cards">
      <?php foreach ($featured as $i => $f): ?>
        <span class="hero-card hero-card-<?= $i + 1 ?>"><img src="cards/<?= e(rawurlencode($f['image'])) ?>" alt="<?= e($f['name']) ?> Mega Card" width="240" height="336"><span class="shine" aria-hidden="true"></span></span>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>
</div>

<main id="main">
<div class="wrap facts-wrap">
  <ul class="facts">
    <li class="fact"><span class="fact-big"><?= e($priceStr) ?></span><span class="fact-label">PER CARD</span></li>
    <li class="fact fact-sun"><span class="fact-big"><?= $open ? e($settings['deadline_label'] ?: 'Open now') : 'Closed' ?></span><span class="fact-label"><?= $open ? ($settings['deadline_label'] !== '' ? 'LAST DAY TO ORDER' : 'ANY TIME OF YEAR') : 'ORDERS HAVE CLOSED' ?></span></li>
    <li class="fact"><span class="fact-big">At class</span><span class="fact-label">HANDED OUT BY YOUR COACH</span></li>
    <li class="fact"><span class="fact-big"><?= (int)$cardCount ?></span><span class="fact-label">DESIGNS TO PICK FROM</span></li>
  </ul>
</div>

<section class="wrap block" id="designs" aria-labelledby="designs-h">
  <div class="block-head">
    <div>
      <span class="kicker">The collection</span><h2 id="designs-h">Pick their hero</h2>
      <p class="muted">Every design is <?= e($priceStr) ?>. Add as many as you like, then head to your basket at the bottom.</p>
    </div>
    <p class="muted small" aria-live="polite" data-shown>Showing <?= (int)$cardCount ?> designs</p>
  </div>

  <?php if (!$sections): ?>
    <p class="empty-note">New designs are on their way. Check back soon.</p>
  <?php else: ?>
    <?php $teams = mc_teams(array_merge(...array_column($sections, 'cards'))); ?>
    <div class="finder-row" role="search" aria-label="Find a card">
      <div class="finder">
        <label class="sr-only" for="find">Search for a player</label>
        <svg aria-hidden="true" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        <input id="find" type="search" placeholder="Search for a player" autocomplete="off" data-find>
      </div>
      <?php if ($teams): ?>
      <div class="team-pick">
        <label class="sr-only" for="team">Choose a team</label>
        <svg class="team-ico" aria-hidden="true" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round"><path d="M12 3 4 6v6c0 4.5 3.4 7.9 8 9 4.6-1.1 8-4.5 8-9V6z"/></svg>
        <select id="team" data-team-pick>
          <option value="">All teams</option>
          <?php foreach ($teams as $t): ?>
          <option value="<?= e($t['slug']) ?>"><?= e($t['name']) ?> (<?= (int)$t['count'] ?>)</option>
          <?php endforeach; ?>
        </select>
        <svg class="team-chev" aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
      </div>
      <?php endif; ?>
      <button type="button" class="btn-clear" data-clear hidden>Clear filters</button>
    </div>
    <?php if (count($sections) > 1): ?>
    <div class="filters" role="group" aria-label="Show designs from">
      <button type="button" class="filter" aria-pressed="true" data-filter="all">All designs</button>
      <?php foreach ($sections as $s): ?>
        <button type="button" class="filter" aria-pressed="false" data-filter="s<?= (int)$s['id'] ?>"><?= e($s['name']) ?></button>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php foreach ($sections as $s): ?>
    <section class="cat" data-section="s<?= (int)$s['id'] ?>" aria-labelledby="cat-<?= (int)$s['id'] ?>">
      <div class="cat-head"><h3 id="cat-<?= (int)$s['id'] ?>"><?= e($s['name']) ?></h3><span class="muted small" data-cat-count><?= count($s['cards']) ?> card<?= count($s['cards']) === 1 ? '' : 's' ?></span></div>
      <ul class="grid">
        <?php foreach ($s['cards'] as $c): $cid = (int)$c['id']; ?>
        <li class="tile" data-card="<?= $cid ?>" data-name="<?= e($c['name']) ?>" data-sub="<?= e($c['subtitle'] !== '' ? $c['subtitle'] : $s['name']) ?>" data-full="cards/<?= e(rawurlencode($c['image'])) ?>" data-team="<?= e(mc_slug((string)($c['team'] ?? ''))) ?>" data-search="<?= e(mc_fold($c['name'] . ' ' . $c['subtitle'] . ' ' . ($c['team'] ?? '') . ' ' . $s['name'])) ?>">
          <button type="button" class="tile-zoom" data-zoom="<?= $cid ?>" aria-label="See the <?= e(mc_label($c['name'], $c['subtitle'])) ?> card bigger"><img class="tile-img" src="cards/<?= e(rawurlencode(mc_thumb($c['image']))) ?>" alt="" width="440" height="599" loading="lazy" decoding="async"><span class="shine" aria-hidden="true"></span></button>
          <div><p class="tile-name" id="card-<?= $cid ?>"><?= e($c['name']) ?></p><?php if ($c['subtitle'] !== ''): ?><p class="tile-sub"><?= e($c['subtitle']) ?></p><?php endif; ?><p class="tile-price"><?= e($priceStr) ?></p></div>
          <?php if ($open): ?>
          <button type="button" class="btn btn-add btn-block" data-add="<?= $cid ?>" aria-describedby="card-<?= $cid ?>">Add to basket</button>
          <div class="stepper" data-stepper="<?= $cid ?>" hidden>
            <button type="button" class="step" data-dec="<?= $cid ?>" aria-label="One less <?= e($c['name']) ?>">−</button>
            <span><span data-qty="<?= $cid ?>">0</span><span class="in-b"> in basket</span></span>
            <button type="button" class="step" data-inc="<?= $cid ?>" aria-label="One more <?= e($c['name']) ?>">+</button>
          </div>
          <?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
    </section>
    <?php endforeach; ?>
    <div class="empty-note" data-noresults hidden><p>No cards match. Try just a surname, or pick a different team.</p><button type="button" class="btn btn-add" data-clear>Clear filters</button></div>
  <?php endif; ?>
</section>

<section class="wrap block" id="how" aria-labelledby="how-h">
  <span class="kicker">Simple as that</span><h2 id="how-h">How it works</h2>
  <ol class="steps">
    <li class="step-card"><span class="step-num" aria-hidden="true">1</span><h3>Pick your cards</h3><p class="muted">Choose as many of the designs above as you like.</p></li>
    <li class="step-card"><span class="step-num" aria-hidden="true">2</span><h3>Pay securely online</h3><p class="muted">Add your details below and pay by card<?= $settings['deadline_label'] !== '' ? '. Orders close on ' . e($settings['deadline_label']) : '' ?>.</p></li>
    <li class="step-card"><span class="step-num" aria-hidden="true">3</span><h3>We print them</h3><p class="muted">Every Mega Card is printed to order once your payment is through.</p></li>
    <li class="step-card"><span class="step-num" aria-hidden="true">4</span><h3>Collect at class</h3><p class="muted"><?= e($settings['collection_text']) ?> Want a surprise? We give it to you at pick-up.</p></li>
  </ol>
</section>

<section class="wrap block" id="order" aria-labelledby="order-h">
  <span class="kicker">Nearly there</span><h2 id="order-h">Your order</h2>
  <?php if (!$open): ?>
    <p class="closed-box"><?= e($settings['closed_text']) ?> Questions? Call or WhatsApp <a href="tel:07378342588">07378&nbsp;342588</a>.</p>
  <?php else: ?>
  <?php if ($cancelled): ?><p class="note-box" role="status">Your payment wasn't finished, so nothing has been taken. Your basket is still here when you're ready.</p><?php endif; ?>
  <div class="order-row">
    <div class="panel basket">
      <h3>Basket</h3>
      <p class="basket-empty" data-basket-empty>Your basket is empty. <a href="#designs">Pick a design</a> to get started.</p>
      <ul class="basket-list" data-basket-list></ul>
      <p class="basket-total"><span class="label">TOTAL · <span data-basket-cards>0 CARDS</span></span><span class="basket-sum" data-basket-total>£0.00</span></p>
    </div>

    <form class="panel" method="post" action="./" data-order-form novalidate>
      <h3>Your details</h3>
      <?php if (!empty($parent)): ?><p class="muted small">Signed in as <?= e($parent['name']) ?>, so we've filled in your details from your Catalan account.</p><?php endif; ?>
      <?= mc_csrf_field() ?>
      <input type="hidden" name="do" value="order">
      <input type="hidden" name="items" value="" data-items>
      <div class="hp" aria-hidden="true"><label for="website">Leave this empty</label><input id="website" name="website" type="text" tabindex="-1" autocomplete="off"></div>
      <?php if ($error !== ''): ?><p class="error-box" role="alert" data-server-error><?= e($error) ?></p><?php endif; ?>
      <p class="error-box" role="alert" data-form-error hidden></p>
      <div class="fields">
        <div><label for="parent_name">Your name</label><input id="parent_name" name="parent_name" type="text" autocomplete="name" required maxlength="120" value="<?= $o('parent_name') ?>"></div>
        <div><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="email" required maxlength="190" value="<?= $o('email') ?>"></div>
        <div><label for="phone">Mobile <span class="opt">(optional)</span></label><input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="40" value="<?= $o('phone') ?>"></div>
        <div><label for="child_name">Child's name</label><input id="child_name" name="child_name" type="text" required maxlength="120" value="<?= $o('child_name') ?>"<?= !empty($parent['kids']) ? ' list="mc-kids" autocomplete="off"' : '' ?>><?php if (!empty($parent['kids'])): ?><datalist id="mc-kids"><?php foreach ($parent['kids'] as $k): ?><option value="<?= e($k['name']) ?>"></option><?php endforeach; ?></datalist><?php endif; ?></div>
      </div>
      <div><label for="class_text">Their class (day and time)</label><input id="class_text" name="class_text" type="text" maxlength="120" placeholder="<?= !empty($parent) ? 'Leave blank and we’ll use their class' : 'e.g. Saturday 10:45am' ?>" value="<?= $o('class_text') ?>"></div>
      <fieldset class="choices">
        <legend>Who should we give the cards to?</legend>
        <label class="choice"><input type="radio" name="handover" value="parent"<?= ($old['handover'] ?? 'parent') !== 'child' ? ' checked' : '' ?>> Me at pick-up, so it stays a surprise</label>
        <label class="choice"><input type="radio" name="handover" value="child"<?= ($old['handover'] ?? '') === 'child' ? ' checked' : '' ?>> My child, at the end of class</label>
      </fieldset>
      <button type="submit" class="btn btn-red btn-block btn-big" data-submit>Continue to secure payment · <span data-basket-total>£0.00</span></button>
      <p class="muted small center">You'll pay by card on Stripe's secure page. Cards go to print once payment is through.</p>
      <noscript><p class="error-box">Please turn on JavaScript to use the basket, or call us on 07378&nbsp;342588 to order.</p></noscript>
    </form>
  </div>
  <?php endif; ?>
</section>

<section class="wrap block faq" id="faq" aria-labelledby="faq-h">
  <span class="kicker">Good to know</span><h2 id="faq-h">Questions parents ask</h2>
  <div class="faq-grid">
    <?php if (trim($settings['card_size']) !== ''): ?>
    <details><summary>How big is a Mega Card?</summary><p><?= e($settings['card_size']) ?></p></details>
    <?php endif; ?>
    <details><summary>When will we get it?</summary><p><?= e($settings['collection_text']) ?><?= $settings['deadline_label'] !== '' ? ' Order by ' . e($settings['deadline_label']) . ' to make the print run.' : '' ?></p></details>
    <details><summary>Can I keep it a surprise?</summary><p>Yes. Pick "Me at pick-up" when you order and the coach will hand the card to you, not your child.</p></details>
    <details><summary>Can I order more than one?</summary><p>Of course. Add as many designs as you like at <?= e($priceStr) ?> each. Brothers and sisters can each have their own.</p></details>
    <details><summary>Is paying online safe?</summary><p>Yes. Payment is taken by Stripe on their secure page. We never see or store your card details.</p></details>
    <details><summary>We can't make class</summary><p>Call or WhatsApp us on <a href="tel:07378342588">07378&nbsp;342588</a> or email <a href="mailto:inbox@catalansoccer.com">inbox@catalansoccer.com</a> and we'll sort out collection.</p></details>
  </div>
</section>

<dialog class="lightbox" data-lightbox aria-labelledby="lb-name">
  <button type="button" class="lb-close" data-lb-close aria-label="Close">×</button>
  <div class="lb-card" data-lb-card><img class="lb-img" data-lb-img src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7" alt="" width="900" height="1226"><span class="shine" aria-hidden="true"></span></div>
  <div class="lb-info">
    <div><p class="lb-name" id="lb-name" data-lb-name></p><p class="lb-sub" data-lb-sub></p></div>
    <?php if ($open): ?><button type="button" class="btn btn-red" data-lb-add>Add to basket · <?= e($priceStr) ?></button><?php endif; ?>
  </div>
</dialog>
<p class="sr-only" aria-live="polite" data-announce></p>
<?php if ($open): ?><div class="mbar" data-mbar><a class="btn btn-red" href="#order">View basket · <span data-basket-count>0</span> · <span data-basket-total>£0.00</span></a></div><?php endif; ?>
</main>
<?php require __DIR__ . '/_foot.php'; ?>
