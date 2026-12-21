<?php
/* The purple Prestige badge (18 Nov 2026). Needs $plevel (1+). Optional $pclass: extra class, e.g. 'sm' for home tiles.
   Drawn as an SVG with presentation attributes only (the app's CSP doesn't allow inline styles). */
$pcls = 'prestige-badge' . (!empty($pclass) ? ' ' . $pclass : '');
?>
<span class="<?= e($pcls) ?>" role="img" aria-label="Prestige <?= (int) $plevel ?>">
  <svg viewBox="0 0 100 112" aria-hidden="true">
    <defs>
      <linearGradient id="pb-fill" x1="0" y1="0" x2="0" y2="1">
        <stop offset="0" stop-color="#c77dff"/><stop offset=".45" stop-color="#8a2be2"/><stop offset="1" stop-color="#3c096c"/>
      </linearGradient>
      <linearGradient id="pb-rim" x1="0" y1="0" x2="0" y2="1">
        <stop offset="0" stop-color="#fff0a0"/><stop offset=".5" stop-color="#ffd23a"/><stop offset="1" stop-color="#c98a00"/>
      </linearGradient>
    </defs>
    <path d="M50 3 L94 17 V55 C94 82 75 99 50 109 C25 99 6 82 6 55 V17 Z" fill="url(#pb-fill)" stroke="url(#pb-rim)" stroke-width="5" stroke-linejoin="round"/>
    <path d="M50 12 L85 23 V55 C85 77 70 91 50 99 C30 91 15 77 15 55 V23 Z" fill="none" stroke="#e9c6ff" stroke-opacity=".45" stroke-width="1.5"/>
    <path d="M50 17 l4.1 8.3 9.2 1.3 -6.6 6.5 1.6 9.1 -8.3 -4.3 -8.3 4.3 1.6 -9.1 -6.6 -6.5 9.2 -1.3 z" fill="url(#pb-rim)"/>
    <text x="50" y="73" text-anchor="middle" font-family="Avenir Next Condensed, Roboto Condensed, Arial Narrow, Arial, sans-serif" font-weight="800" font-size="34" fill="#ffffff"><?= (int) $plevel ?></text>
    <text x="50" y="85" text-anchor="middle" font-family="Avenir Next Condensed, Roboto Condensed, Arial Narrow, Arial, sans-serif" font-weight="800" font-size="8.5" letter-spacing=".6" fill="#ffe9a8">PRESTIGE</text>
  </svg>
</span>
