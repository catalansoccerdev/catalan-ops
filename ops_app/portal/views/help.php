<?php
/** Help (21 Dec 2026): how each part of the parent account works. Open signed in or not, so it can help with signing in too. */
$signedIn = !empty($family);
$sections = [
    'signin' => ['Signing in', 'mail', [
        'Use the email address we have for you. We email you a 6-digit code and a link: type in the code, or tap the link.',
        'There’s no password to remember. This phone stays signed in for 6 months, or until you log out.',
        'If we have two email addresses for your family, you can both sign in, and you’ll both see the same things.',
        'No email? Check your junk folder. If it’s still not there, call us and we’ll check the email we have for you.',
    ]],
    'pay' => ['Payments', 'card', [
        'Each child has a pill for each payment in their plan this term: one for a full term, two for split payments, three for Pay in 3 and four for monthly.',
        '<b class="pa-k-paid">Green ✓</b> means paid. <b class="pa-k-todo">Grey</b> means still to come. <b class="pa-k-failed">Red !</b> means a payment didn’t go through: we’ll be in touch, or call us and we’ll sort it.',
        'Direct Debits take a few days to reach us, so a pill turns green a few days after the payment date.',
        'Next term’s pills appear once next term’s payments are set up.',
        'We don’t show amounts here. If you’d like to check an amount, or need a receipt, email us.',
    ]],
    'swaps' => ['Swaps', 'swap', [
        'The Swaps tab shows each child’s class and the other days with a class for their age that has a space.',
        'Tap <b>Ask for a swap</b>, tick the days that suit you and send it.',
        'We’ll offer you a class. Nothing changes until you say yes, then we move them over.',
    ]],
    'leave' => ['Taking a break or leaving', 'exit', [
        'At the bottom of the Swaps tab, tap <b>Need a break, or thinking of leaving?</b>',
        'Pick your child and the reason. We’ll show you something that might help, like a break for half a term or a different day.',
        'Still want to leave? Send the request. The last page shows when their last class is and which payments still go ahead.',
        'We’ll confirm by email to both parents within 2 working days.',
    ]],
    'reports' => ['Reports', 'report', [
        'Your coaches write a player report for each child at the end of every term.',
        'When it’s ready it shows on the Reports tab, marked <b>New</b>. Read it on your phone or download the PDF.',
        'Until then, the Reports tab tells you when the next one is due.',
    ]],
    'cards' => ['Dream Team cards', 'cards', [
        'The Cards tab opens each child’s Dream Team cards. You’re already signed in, so there’s no second login.',
        'Got a new card at class? Tap <b>Add a card</b>.',
    ]],
    'camps' => ['Holiday camps', 'sun', [
        'Book camp days on the Camps tab: tick the days for each child, add Early Kick-Off (from 9am) or Extra-Time Club (until 5pm) if you need them, and you’ll see the price.',
        'Pay by card now at the card price, or pay on the day, when cash is £2.50 a day cheaper. If it’s your first camp with us, please pay in advance.',
        'Paying by childcare vouchers or Tax-Free Childcare? Choose it when you book. Vouchers need sending at least 48 hours before camp, and Tax-Free Childcare at least 3 working days before. These payments can’t be refunded.',
        'Brothers and sisters get 10% off. Moving a day in the same week is free, and so is cancelling with 5 or more working days’ notice: email inbox@catalansoccer.com.',
    ]],
    'shop' => ['Shop', 'bag', [
        'Order Catalan kit and Mega Cards from the Shop tab. Choose who it’s for, then pay by card.',
        'Your order goes straight on your account, and <b>Your orders</b> shows when it’s ready.',
        'We hand everything out at your child’s class, so there’s no postage. Mega Cards go to print once you’ve paid.',
    ]],
];
if (!function_exists('pa_camps_on') || !pa_camps_on()) {
    unset($sections['camps']);
}
?>
<h1>Help</h1>
<nav class="pa-help-nav" aria-label="Help topics">
  <?php foreach ($sections as $id => $s): ?><a class="pa-chip" href="#<?= $id ?>"><?= e($s[0]) ?></a><?php endforeach; ?>
</nav>

<?php foreach ($sections as $id => $s): ?>
  <section class="pa-card pa-help" id="<?= $id ?>" aria-labelledby="h-<?= $id ?>">
    <h2 id="h-<?= $id ?>"><?= pa_icon($s[1]) ?><span><?= e($s[0]) ?></span></h2>
    <ul>
      <?php foreach ($s[2] as $l): ?><li><?= $l ?></li><?php endforeach; ?>
    </ul>
  </section>
<?php endforeach; ?>

<section class="pa-card pa-help" id="contact" aria-labelledby="h-contact">
  <h2 id="h-contact"><?= pa_icon('chat') ?><span>Get in touch</span></h2>
  <ul>
    <li>Call or WhatsApp us on <a href="tel:07378342588">07378 342588</a>.</li>
    <li>Email <a href="mailto:inbox@catalansoccer.com">inbox@catalansoccer.com</a>.</li>
  </ul>
</section>

<?php if ($signedIn): ?>
  <p class="pa-center"><a class="pa-btn pa-btn-line pa-help-tour" href="/account/welcome"><?= pa_icon('book') ?>Take the quick tour again</a></p>
<?php else: ?>
  <p class="pa-center"><a class="pa-btn" href="/account/login">Log in <?= pa_icon('arrow') ?></a></p>
<?php endif; ?>
