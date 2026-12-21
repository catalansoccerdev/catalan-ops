/* Catalan Dream Team walkout reveal (14 Nov 2026).
   The page arrives already 'armed' (card back up, name hidden), so the card can't show before this script runs (24 Nov 2026).
   With reduced motion this script takes 'armed' off and the finished card shows; without JavaScript, noscript.css does that.
   'armed' pauses every animation at its start; 'go' runs them, as soon as the tunnel video is playing
   (so the top cards flip on the video's flash) or after 1.2s if the video can't play. Tapping skips to the end. */
(function () {
  var w = document.querySelector('.walkout');
  if (!w) { return; }
  var v = w.querySelector('.walk-video');
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduce) {
    w.classList.remove('armed');
    if (v) { v.pause(); v.removeAttribute('autoplay'); w.classList.add('vid-end'); }
    return;
  }
  w.classList.add('armed');
  var started = false;
  function go() {
    if (started) { return; }
    started = true;
    w.classList.add('go');
    var flip = parseFloat(getComputedStyle(w).getPropertyValue('--flip')) || 2;
    window.setTimeout(function () { w.classList.add('done'); }, (flip + .8) * 1000);
  }
  function skip() {
    w.classList.remove('armed', 'go');
    w.classList.add('done', 'skipped');
    if (v) { v.pause(); w.classList.add('vid-end'); }
  }
  if (v) {
    v.addEventListener('playing', go);
    v.addEventListener('error', go);
    v.addEventListener('ended', function () { w.classList.add('vid-end'); });
    var p = v.play();
    if (p && p.catch) { p.catch(go); }
  }
  window.setTimeout(go, 1200);
  var btn = w.querySelector('.walk-skip');
  if (btn) { btn.addEventListener('click', skip); }
  var stage = w.querySelector('.walk-stage');
  if (stage) { stage.addEventListener('click', function () { if (!w.classList.contains('done')) { skip(); } }); }
})();
