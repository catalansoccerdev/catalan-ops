<?php
/* The tab bar along the bottom of a child's pages (Matt, 7 Dec 2026: "a taskbar at the bottom of the page, with your dream team,
   the full list of players, packs and challenges ... on their own individual tabs"). Needs $tabs from ca_tabs() in app.php:
   kid (child id), on (team, players, packs or challenges) and todo (challenges left today, shown on the Challenges tab). */
$tbId = (int) $tabs['kid'];
$tbTodo = (int) $tabs['todo'];
$tbItems = [
    'team' => ['/kid/' . $tbId, 'Team', '<path d="M8.5 3 3.5 6l2 4.2 2-.9V21h9V9.3l2 .9 2-4.2-5-3c-.6 1.8-2 3-3.5 3S9.1 4.8 8.5 3z"/>'],
    'players' => ['/kid/' . $tbId . '/players', 'Players', '<rect x="2.8" y="6" width="10.5" height="14.5" rx="1.8"/><path d="M9 4.6l.3-.9c.2-.9 1.2-1.4 2.1-1.1l7.5 2.4c.9.3 1.4 1.2 1.1 2.1l-3.6 11.3"/>'],
    'packs' => ['/kid/' . $tbId . '/shop', 'Packs', '<path d="M6 2.8h12l-.9 2.4.9 2.4v11.6l-.9 1.4.9 1.6H6l.9-1.6-.9-1.4V7.6l.9-2.4z"/><path d="m12 9.2 1.1 2.3 2.4.3-1.8 1.7.5 2.4-2.2-1.2-2.2 1.2.5-2.4-1.8-1.7 2.4-.3z"/>'],
    'challenges' => ['/kid/' . $tbId . '/challenges', 'Challenges', '<path d="M7 3.5h10v5a5 5 0 0 1-10 0z"/><path d="M7 5.5H4.2a3.2 3.2 0 0 0 3.3 4.6M17 5.5h2.8a3.2 3.2 0 0 1-3.3 4.6M12 13.5v3.5M8.5 21h7M9.5 17h5v4h-5z"/>'],
];
?>
<nav class="tabbar" aria-label="<?= e(isset($kid['first_name']) ? $kid['first_name'] . '’s Dream Team' : 'Dream Team') ?>">
  <?php foreach ($tbItems as $tbKey => $tb): $tbOn = $tbKey === $tabs['on']; ?>
    <a class="tab tab-<?= e($tbKey) ?><?= $tbOn ? ' on' : '' ?>" href="<?= e(ca_url($tb[0])) ?>"<?= $tbOn ? ' aria-current="page"' : '' ?>>
      <span class="tab-icon"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><?= $tb[2] ?></svg>
        <?php if ($tbKey === 'challenges' && $tbTodo > 0): ?><b class="tab-badge" data-todo="<?= $tbTodo ?>"><?= $tbTodo ?><span class="sr-only"> to do today</span></b><?php endif; ?></span>
      <span class="tab-label"><?= e($tb[1]) ?></span>
    </a>
  <?php endforeach; ?>
</nav>
