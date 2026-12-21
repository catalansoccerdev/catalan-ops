/* Catalan Dream Team: the first-time tour and one-off tips (22 Nov 2026).
   The app renders the steps, hidden, in #tour (views/_tour.php). This shows them one at a time: it darkens the page,
   lights up each step's target (data-target, a CSS selector) and puts the step's card next to it, or in the middle when
   there's nothing to point at. When the tour is finished or skipped, or a tip is dismissed, it tells the app (POST /tips)
   so the family doesn't see it again. Escape skips; focus stays in the card. */
(function () {
  'use strict';
  var root = document.getElementById('tour');
  if (!root || !window.fetch) { return; }
  var steps = Array.prototype.slice.call(root.querySelectorAll('.tour-step'));
  if (!steps.length) { return; }
  var mode = root.getAttribute('data-mode');
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var counted = steps.filter(function (s) { return !s.classList.contains('splash'); });

  var layer = document.createElement('div');
  layer.className = 'tour-layer' + (reduce ? ' still' : '');
  var shade = document.createElement('div');
  shade.className = 'tour-shade';
  var spot = document.createElement('div');
  spot.className = 'tour-spot';
  var card = document.createElement('div');
  card.className = 'tour-card';
  card.setAttribute('role', 'dialog');
  card.setAttribute('aria-modal', 'true');
  var arrow = document.createElement('span');
  arrow.className = 'tour-arrow';
  layer.appendChild(shade);
  layer.appendChild(spot);
  layer.appendChild(card);

  var idx = -1;
  var target = null;
  var sent = {};
  var lastFocus = document.activeElement;

  function mark(tip) {
    if (!tip || sent[tip]) { return; }
    sent[tip] = true;
    var fd = new FormData();
    fd.append('_csrf', root.getAttribute('data-csrf'));
    fd.append('tip', tip);
    try {
      fetch(root.getAttribute('data-url'), { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true });
    } catch (e) { /* not remembered: it shows again next time, which is fine */ }
  }

  function px(n) { return Math.round(n) + 'px'; }

  function place() {
    if (!target) { return; }
    var r = target.getBoundingClientRect();
    var pad = 8;
    var vw = window.innerWidth;
    var vh = window.innerHeight;
    spot.style.left = px(r.left - pad);
    spot.style.top = px(r.top - pad);
    spot.style.width = px(r.width + pad * 2);
    spot.style.height = px(r.height + pad * 2);
    var w = Math.min(360, vw - 24);
    var left = Math.max(12, Math.min(vw - w - 12, r.left + r.width / 2 - w / 2));
    card.style.width = px(w);
    card.style.left = px(left);
    var below = r.top + r.height / 2 < vh / 2;
    card.classList.toggle('below', below);
    card.classList.toggle('above', !below);
    if (below) {
      card.style.top = px(Math.min(r.bottom + pad + 16, vh - 120));
      card.style.bottom = 'auto';
    } else {
      card.style.top = 'auto';
      card.style.bottom = px(Math.min(vh - r.top + pad + 16, vh - 120));
    }
    arrow.style.left = px(Math.max(18, Math.min(w - 36, r.left + r.width / 2 - left - 9)));
  }

  function clearPlace() {
    ['left', 'top', 'bottom', 'width'].forEach(function (k) { card.style[k] = ''; });
    card.classList.remove('below', 'above');
  }

  function findTarget(sel) {
    if (!sel) { return null; }
    var el = document.querySelector(sel);
    return el && el.offsetWidth > 0 && el.offsetHeight > 0 ? el : null;
  }

  function show(i) {
    idx = i;
    var step = steps[i];
    card.innerHTML = '';
    Array.prototype.forEach.call(step.childNodes, function (n) { card.appendChild(n.cloneNode(true)); });
    card.className = 'tour-card' + (step.classList.contains('splash') ? ' splash' : '');
    card.setAttribute('aria-labelledby', (step.querySelector('h2') || {}).id || '');
    if (mode === 'tour' && !step.classList.contains('splash') && counted.length > 1) {
      var dots = document.createElement('div');
      dots.className = 'tour-dots';
      counted.forEach(function (s) {
        var d = document.createElement('span');
        if (s === step) { d.className = 'on'; }
        dots.appendChild(d);
      });
      card.appendChild(dots);
    }
    target = findTarget(step.getAttribute('data-target'));
    layer.classList.toggle('centered', !target);
    if (target) {
      card.appendChild(arrow);
      target.scrollIntoView({ block: 'center', behavior: reduce ? 'auto' : 'smooth' });
      place();
      window.setTimeout(place, reduce ? 0 : 420);
    } else {
      clearPlace();
    }
    card.classList.remove('enter');
    void card.offsetWidth; // restart the entrance animation
    card.classList.add('enter');
    Array.prototype.forEach.call(card.querySelectorAll('[data-act]'), function (b) {
      b.addEventListener('click', function (ev) { act(b.getAttribute('data-act'), b, ev); });
    });
    var first = card.querySelector('.tour-actions [data-act="next"], .tour-actions [data-act="done"], .tour-actions [data-act="go"]');
    if (first) { first.focus({ preventScroll: true }); }
  }

  function end(href) {
    if (mode === 'tour') { mark(root.getAttribute('data-tip')); }
    window.removeEventListener('resize', place);
    window.removeEventListener('scroll', place, true);
    document.removeEventListener('keydown', onKey);
    document.removeEventListener('focusin', onFocus);
    document.documentElement.classList.remove('tour-on');
    if (layer.parentNode) { layer.parentNode.removeChild(layer); }
    if (href) {
      window.setTimeout(function () { window.location.href = href; }, 60);
    } else if (lastFocus && lastFocus.focus) {
      lastFocus.focus({ preventScroll: true });
    }
  }

  function act(what, el, ev) {
    if (what === 'go') {
      ev.preventDefault();
      end(el.getAttribute('href'));
      return;
    }
    if (what === 'skip' || what === 'done') {
      end();
      return;
    }
    if (what === 'back') {
      show(Math.max(0, idx - 1));
      return;
    }
    // next
    if (mode === 'tips') { mark(steps[idx].getAttribute('data-tip')); }
    if (idx + 1 < steps.length) {
      show(idx + 1);
    } else {
      end();
    }
  }

  function onKey(ev) {
    if (ev.key === 'Escape') {
      ev.preventDefault();
      if (mode === 'tips') { act('next'); } else { end(); }
    }
  }

  function onFocus(ev) {
    if (!card.contains(ev.target)) {
      var b = card.querySelector('[data-act]');
      if (b) { b.focus({ preventScroll: true }); }
    }
  }

  function start() {
    document.body.appendChild(layer);
    document.documentElement.classList.add('tour-on');
    window.addEventListener('resize', place);
    window.addEventListener('scroll', place, true);
    document.addEventListener('keydown', onKey);
    document.addEventListener('focusin', onFocus);
    show(0);
  }

  // Let the page settle (fonts, pictures) before measuring where things are
  if (document.readyState === 'complete') {
    window.setTimeout(start, 300);
  } else {
    window.addEventListener('load', function () { window.setTimeout(start, 300); });
  }
}());
