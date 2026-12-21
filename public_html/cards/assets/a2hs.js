/* Catalan Dream Team: the one-time "Keep it on your home screen" banner (5 Dec 2026).
   views/home.php renders #a2hs, hidden, for a signed-in family that has seen the tour and hasn't dismissed the banner.
   This shows it on phones and tablets only, with the right steps: Safari's Share > Add to Home Screen on iPhones and iPads,
   a real install button where the browser offers one (Android Chrome), or the menu steps otherwise. It never shows inside
   the installed app. "Not now", installing, or opening the installed app tells the app (POST /tips, tip homescreen),
   so the family doesn't see it again. */
(function () {
  'use strict';
  var box = document.getElementById('a2hs');
  if (!box || !window.fetch) { return; }
  var sent = false;

  function mark() {
    if (sent) { return; }
    sent = true;
    var fd = new FormData();
    fd.append('_csrf', box.getAttribute('data-csrf'));
    fd.append('tip', 'homescreen');
    try {
      fetch(box.getAttribute('data-url'), { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true });
    } catch (e) { /* not remembered: it shows again next time */ }
  }
  function part(name) { return box.querySelector('.a2hs-' + name); }
  var closed = false;
  function hide() { closed = true; box.hidden = true; }

  var standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
  if (standalone) { mark(); return; }

  var ua = window.navigator.userAgent || '';
  var ios = /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && window.navigator.maxTouchPoints > 1);
  var touch = (window.matchMedia && window.matchMedia('(pointer: coarse)').matches) || /Android|Mobile/.test(ua);
  if (!ios && !touch) { return; }

  var deferred = null;
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    deferred = e;
    part('other').hidden = true;
    part('ready').hidden = false;
    part('install').hidden = false;
    box.hidden = false;
  });
  window.addEventListener('appinstalled', function () { mark(); hide(); });

  part('install').addEventListener('click', function () {
    if (!deferred) { return; }
    deferred.prompt();
    var choice = deferred.userChoice;
    deferred = null;
    if (choice && choice.then) {
      choice.then(function (r) { if (r && r.outcome === 'accepted') { mark(); hide(); } });
    }
  });
  part('close').addEventListener('click', function () { mark(); hide(); });

  if (ios) {
    part('ios').hidden = false;
    box.hidden = false;
  } else {
    // Give the browser a moment to offer its own install button before showing the menu steps
    window.setTimeout(function () {
      if (closed || deferred || !box.hidden) { return; }
      part('other').hidden = false;
      box.hidden = false;
    }, 1500);
  }
})();
