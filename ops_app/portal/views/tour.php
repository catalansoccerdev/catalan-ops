<?php
/**
 * Welcome tour (21 Dec 2026): shown once per phone after signing in, and again from Help.
 * Swipe between the cards, or tap Next. No JavaScript: the page's rules allow none inline, and the cards scroll on their own.
 */
$list = function (array $n): string {
    if (!$n) {
        return '';
    }
    if (count($n) === 1) {
        return $n[0];
    }
    $last = array_pop($n);
    return implode(', ', $n) . ' and ' . $last;
};
$all = $list($names);
$poss = $all !== '' ? $all . '’s' : 'your child’s';
$one = count($names) === 1;
$agePoss = $one ? $names[0] . '’s' : (count($names) > 1 ? 'each child’s' : 'your child’s');

$slides = [
    [
        'icon' => '<img src="/cards/assets/fx/catalan-badge.webp" alt="" width="52" height="60">',
        'title' => 'Welcome to your Catalan account',
        'body' => '<p>Everything for ' . e($poss) . ' football in one place. Here’s a quick look round.</p>'
            . '<p class="pa-muted pa-small">If we have two email addresses for your family, you can both sign in.</p>',
        'next' => 'Show me',
    ],
    [
        'icon' => '<span class="pa-pound" aria-hidden="true">£</span>',
        'title' => 'Payments',
        'body' => '<p>A pill for each payment this term.</p>'
            . '<p class="pp-row pa-slide-pills" aria-hidden="true"><span class="pp pp-paid"><span class="pp-tick">✓</span>1st</span><span class="pp pp-todo">2nd</span></p>'
            . '<ul class="pa-slide-key"><li><b class="pa-k-paid">Green</b> paid</li><li><b class="pa-k-todo">Grey</b> still to come</li><li><b class="pa-k-failed">Red</b> a payment didn’t go through, and we’ll be in touch</li></ul>'
            . '<p class="pa-muted pa-small">We don’t show amounts here.</p>',
        'next' => 'Next',
    ],
    [
        'icon' => pa_icon('swap'),
        'title' => 'Swaps',
        'body' => '<p>Want a different day or time? See the other days with a class for ' . e($agePoss) . ' age, and ask for a swap.</p>'
            . '<p class="pa-muted pa-small">We offer you a class. Nothing changes until you say yes.</p>',
        'next' => 'Next',
    ],
    [
        'icon' => pa_icon('report'),
        'title' => 'Reports',
        'body' => '<p>' . e(ucfirst($poss)) . ' player report' . (count($names) > 1 ? 's' : '') . ' from the coaches ' . (count($names) > 1 ? 'appear' : 'appears') . ' here at the end of each term.</p>',
        'next' => 'Next',
    ],
    [
        'icon' => pa_icon('cards'),
        'title' => 'Cards',
        'body' => '<p>Open ' . e($poss) . ' Dream Team cards. You’re already signed in.</p>'
            . '<p class="pa-muted pa-small">Got a new card at class? Tap Add a card.</p>',
        'next' => 'Next',
    ],
    [
        'icon' => pa_icon('sun'),
        'title' => 'Camps',
        'body' => '<p>Book holiday camp days for ' . e($all !== '' ? $all : 'your child') . ' and pay by card, or on the day.</p>'
            . '<p class="pa-muted pa-small">Cash on the day is £2.50 a day cheaper.</p>',
        'next' => 'Next',
        'camps' => true,
    ],
    [
        'icon' => pa_icon('bag'),
        'title' => 'Shop',
        'body' => '<p>Catalan kit and Mega Cards. Pick who it’s for and pay by card.</p>'
            . '<p class="pa-muted pa-small">We hand orders out at class, so there’s no postage.</p>',
        'next' => '',
    ],
];
if (!function_exists('pa_camps_on') || !pa_camps_on()) {
    $slides = array_values(array_filter($slides, function ($s) { return empty($s['camps']); }));
}
$count = count($slides);
?>
<h1 class="pa-vh">Welcome tour</h1>
<section class="pa-tour" aria-label="Quick tour of your account">
  <div class="pa-tour-bar">
    <span class="pa-muted pa-small">Quick tour</span>
    <a class="pa-tour-skip" href="/account/">Skip</a>
  </div>
  <ol class="pa-slides">
    <?php foreach ($slides as $i => $s): ?>
      <li class="pa-slide" id="t<?= $i + 1 ?>" aria-label="<?= $i + 1 ?> of <?= $count ?>: <?= e($s['title']) ?>">
        <span class="pa-slide-ico"><?= $s['icon'] ?></span>
        <h2><?= e($s['title']) ?></h2>
        <?= $s['body'] ?>
        <div class="pa-slide-foot">
          <span class="pa-dots">
            <?php for ($j = 0; $j < $count; $j++): ?><a class="pa-dot<?= $j === $i ? ' is-on' : '' ?>" href="#t<?= $j + 1 ?>" aria-label="Card <?= $j + 1 ?>"<?= $j === $i ? ' aria-current="step"' : '' ?>></a><?php endfor; ?>
          </span>
          <?php if ($s['next'] !== ''): ?>
            <a class="pa-btn" href="#t<?= $i + 2 ?>"><?= e($s['next']) ?><?= pa_icon('arrow') ?></a>
          <?php else: ?>
            <a class="pa-btn" href="/account/">Let’s go<?= pa_icon('arrow') ?></a>
          <?php endif; ?>
        </div>
      </li>
    <?php endforeach; ?>
  </ol>
  <p class="pa-muted pa-small pa-center">Swipe, or tap Next. Help is at the bottom of every page.</p>
</section>
