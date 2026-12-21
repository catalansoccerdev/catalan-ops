/* Catalan Dream Team: a match playing out (5 Dec 2026). views/match_view.php renders the finished match: the score, every
   event with its minute, the penalty kicks and the result. This rewinds it to kick-off and plays it back: the clock runs
   round 90 minutes in about 12 seconds (with a pause at half time), goals and chances pop up as they happen and the score
   ticks up, then after a draw the penalties go one kick at a time, then the result. "Skip to the result" jumps to the end.
   Without JavaScript, or with reduced motion, the finished match just shows. */
(function () {
  'use strict';
  var root = document.getElementById('match');
  if (!root) { return; }
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }

  var MS_PER_MIN = 130, HALF_PAUSE = 1100, KICK_GAP = 1100;
  var clock = root.querySelector('.clock-min');
  var dial = root.querySelector('.clock');
  // The ring round the clock fills as the 90 minutes go (a custom property set from script, so no inline style in the page)
  function ring(m) { if (dial) { dial.style.setProperty('--p', Math.round(m / 90 * 1000) / 10 + '%'); } }
  var goals = { a: root.querySelector('.goals[data-side="a"]'), b: root.querySelector('.goals[data-side="b"]') };
  var events = Array.prototype.slice.call(root.querySelectorAll('.events .ev'));
  var pens = root.querySelector('#pens');
  var kicks = pens ? Array.prototype.slice.call(pens.querySelectorAll('.kick')) : [];
  var dots = { a: [], b: [] };
  var ptotal = { a: null, b: null };
  if (pens) {
    dots.a = Array.prototype.slice.call(pens.querySelectorAll('.pen-row.a .pdot'));
    dots.b = Array.prototype.slice.call(pens.querySelectorAll('.pen-row.b .pdot'));
    ptotal.a = pens.querySelector('.ptotal[data-side="a"]');
    ptotal.b = pens.querySelector('.ptotal[data-side="b"]');
  }
  var result = root.querySelector('#result');
  var skip = root.querySelector('.match-skip');
  var status = root.querySelector('.sr-status');
  var timers = [];
  var done = false;
  var score = { a: 0, b: 0 }, pscore = { a: 0, b: 0 }, pused = { a: 0, b: 0 };

  function later(fn, ms) { timers.push(window.setTimeout(fn, ms)); }
  function say(t) { if (status) { status.textContent = t; } }

  // Rewind to kick-off
  root.classList.add('live');
  goals.a.textContent = '0';
  goals.b.textContent = '0';
  clock.textContent = '0’';
  ring(0);
  events.forEach(function (li) { li.classList.add('wait'); });
  if (pens) {
    pens.classList.add('wait');
    kicks.forEach(function (k) { k.classList.add('wait'); });
    dots.a.concat(dots.b).forEach(function (d) { d.classList.add('wait'); });
    if (ptotal.a) { ptotal.a.textContent = '0'; ptotal.b.textContent = '0'; }
  }
  result.classList.add('wait');
  if (skip) { skip.hidden = false; }

  function show(li) {
    li.classList.remove('wait');
    li.classList.add('pop');
    var side = li.getAttribute('data-goal');
    if (side) {
      score[side]++;
      goals[side].textContent = String(score[side]);
      goals[side].classList.remove('flash');
      void goals[side].offsetWidth;
      goals[side].classList.add('flash');
      root.classList.remove('goal-a', 'goal-b');
      void root.offsetWidth;
      root.classList.add('goal-' + side);
    }
    say(li.textContent.replace(/\s+/g, ' ').trim());
    keep(li);
  }

  // Keep the newest moment on screen (a long match or shootout runs past the bottom of a phone)
  function keep(el, where) {
    if (el && el.scrollIntoView) { el.scrollIntoView({ behavior: 'smooth', block: where || 'nearest' }); }
  }

  function finish() {
    if (done) { return; }
    done = true;
    timers.forEach(window.clearTimeout);
    events.forEach(function (li) { li.classList.remove('wait'); });
    goals.a.textContent = goals.a.getAttribute('data-final');
    goals.b.textContent = goals.b.getAttribute('data-final');
    clock.textContent = 'FT';
    ring(90);
    if (pens) {
      pens.classList.remove('wait');
      kicks.forEach(function (k) { k.classList.remove('wait'); });
      dots.a.concat(dots.b).forEach(function (d) { d.classList.remove('wait'); });
      if (ptotal.a) {
        ptotal.a.textContent = String(dots.a.filter(function (d) { return d.classList.contains('in'); }).length);
        ptotal.b.textContent = String(dots.b.filter(function (d) { return d.classList.contains('in'); }).length);
      }
    }
    result.classList.remove('wait');
    result.classList.add('reveal');
    keep(result, 'start');
    root.classList.add('ended');
    if (skip) { skip.hidden = true; }
    var h = result.querySelector('h2');
    say(h ? h.textContent : '');
  }

  function playPens(at) {
    later(function () {
      pens.classList.remove('wait');
      pens.classList.add('pop');
      keep(pens, 'start');
    }, at);
    at += 900;
    kicks.forEach(function (k) {
      later(function () {
        var side = k.getAttribute('data-side');
        var dot = dots[side][pused[side]++];
        if (dot) { dot.classList.remove('wait'); dot.classList.add('pop'); }
        k.classList.remove('wait');
        k.classList.add('pop');
        if (k.getAttribute('data-in') === '1') {
          pscore[side]++;
          if (ptotal[side]) { ptotal[side].textContent = String(pscore[side]); }
        }
        say(k.textContent.replace(/\s+/g, ' ').trim());
        keep(k);
      }, at);
      at += KICK_GAP;
    });
    return at;
  }

  // The clock: minute by minute, with a pause at half time
  var at = 400;
  var byMin = {};
  events.forEach(function (li) {
    var m = parseInt(li.getAttribute('data-min'), 10) || 0;
    (byMin[m] = byMin[m] || []).push(li);
  });
  for (var min = 0; min <= 90; min++) {
    (function (m) {
      later(function () {
        clock.textContent = m === 45 ? 'HT' : m + '’';
        ring(m);
        (byMin[m] || []).forEach(show);
      }, at);
    })(min);
    at += MS_PER_MIN;
    if (min === 45) { at += HALF_PAUSE; }
  }
  later(function () { clock.textContent = 'FT'; root.classList.add('fulltime'); }, at);
  at += 900;
  if (pens) { at = playPens(at) + 400; }
  later(finish, at);

  if (skip) { skip.addEventListener('click', finish); }
})();
