/* Catalan Dream Team pack opening (14 Nov 2026).
   The page arrives already 'armed' (sealed pack, cards hidden), so no card can show before this script runs (24 Nov 2026).
   With reduced motion this script takes 'armed' off and the opened cards show; without JavaScript, noscript.css does that.
   'armed' shows the sealed pack; tapping it (or waiting 8 seconds) adds 'go', which runs the opening in cards.css.
   Tapping the skip button jumps to the opened cards. */
(function () {
  var w = document.querySelector('.packout');
  if (!w) { return; }
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) { w.classList.remove('armed'); return; }
  w.classList.add('armed');
  var pack = w.querySelector('.pack');
  var opened = false;
  var timer;
  function open() {
    if (opened) { return; }
    opened = true;
    window.clearTimeout(timer);
    w.classList.add('go');
    var best = parseFloat(getComputedStyle(w).getPropertyValue('--best')) || 3.4;
    window.setTimeout(function () { w.classList.add('done'); }, (best + 1.1) * 1000);
  }
  function skip() {
    opened = true;
    window.clearTimeout(timer);
    w.classList.remove('armed', 'go');
    w.classList.add('done', 'skipped');
  }
  if (pack) { pack.addEventListener('click', open); }
  timer = window.setTimeout(open, 8000);
  var btn = w.querySelector('.walk-skip');
  if (btn) { btn.addEventListener('click', skip); }
})();
