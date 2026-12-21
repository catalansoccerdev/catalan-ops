<?php
/** "How this works" box at the top of each tab (21 Dec 2026): open the first time this phone opens the tab, then folded to one tap. */
$howLines = [
    'pay' => [
        'A pill for each payment this term, in the order they’re due.',
        '<b class="pa-k-paid">Green</b> paid · <b class="pa-k-todo">grey</b> still to come · <b class="pa-k-failed">red</b> a payment didn’t go through: call us and we’ll sort it.',
        'Direct Debits show here a few days after the payment date.',
        'We don’t show amounts. Questions about a payment? Call or email us.',
    ],
    'swaps' => [
        'Each child’s class, and the other days with a class for their age that has a space.',
        'Tap <b>Ask for a swap</b>, tick the days that suit you and send it.',
        'We offer you a class. Nothing changes until you say yes.',
        'Need a break, or thinking of leaving? It’s at the bottom of this page.',
    ],
    'reports' => [
        'Your coaches write a player report for each child at the end of every term.',
        'It shows here, marked <b>New</b>, when it’s ready. Read it on your phone or download the PDF.',
    ],
    'cards' => [
        'Each child’s Dream Team cards. Tap a child to see theirs.',
        'Got a new card at class? Tap <b>Add a card</b>.',
    ],
    'camps' => [
        'Tick the camp days for each child, with Early Kick-Off or Extra-Time Club if you need them, then see the price.',
        'Pay by card now, or on the day (cash is £2.50 a day cheaper). You can also pay by childcare vouchers or Tax-Free Childcare.',
        'It’s booked straight away, and <b>Your camp days</b> shows what’s booked and anything still to pay.',
    ],
    'shop' => [
        'Catalan kit and Mega Cards. Pick who it’s for and pay by card.',
        'Orders go straight on your account, and <b>Your orders</b> shows when they’re ready.',
        'We hand everything out at class, so there’s no postage.',
    ],
];
$lines = isset($howLines[$paHow]) ? $howLines[$paHow] : [];
if ($lines): ?>
<details class="pa-how"<?= !empty($paHowOpen) ? ' open' : '' ?>>
  <summary><?= pa_icon('help') ?><span>How this works</span></summary>
  <ul>
    <?php foreach ($lines as $l): ?><li><?= $l ?></li><?php endforeach; ?>
  </ul>
  <a class="pa-how-more" href="/account/help#<?= e($paHow) ?>">More help</a>
</details>
<?php endif; ?>
