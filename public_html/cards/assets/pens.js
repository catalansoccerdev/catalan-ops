/* Catalan Dream Team: the penalty shootout (7 Dec 2026). views/pens.php draws the goal, the keeper and six corners to aim at
   (buttons in a form, so it works without this). Tapping a corner posts the kick; the app decides on the server whether it
   goes in. Then the ball flies to that corner, the keeper dives (the same corner for a save, the wrong way for a goal),
   GOAL! or SAVED! flashes up, the dots and coins update, and the next kick is set up. After five kicks, the full-time panel. */
(function () {
  'use strict';
  var root = document.getElementById('pens');
  if (!root || !window.fetch || !window.FormData) { return; }
  var form = root.querySelector('.pg-zones');
  var zones = Array.prototype.slice.call(root.querySelectorAll('.pg-zone'));
  var scene = root.querySelector('.pg-scene');
  var ball = root.querySelector('.pg-ball');
  var keeper = root.querySelector('.pg-keeper');
  var flash = root.querySelector('.pg-flash');
  var msg = root.querySelector('.pg-msg');
  var sub = root.querySelector('.pg-sub');
  var taker = root.querySelector('.pg-taker');
  var mood = root.querySelector('.pg-mood');
  var dots = Array.prototype.slice.call(root.querySelectorAll('.pg-dots li'));
  var done = root.querySelector('.pg-done');
  var kick = parseInt(root.getAttribute('data-kick'), 10) || 1;
  var takers = (root.getAttribute('data-takers') || '').split('|').filter(function (t) { return t !== ''; });
  var moods = (root.getAttribute('data-moods') || '').split('|');
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var KICKS = dots.length || 5;
  var busy = false;

  function fmt(n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
  function setAll(off) { zones.forEach(function (z) { z.disabled = off; }); }
  function later(fn, ms) { window.setTimeout(fn, reduce ? Math.min(ms, 60) : ms); }

  scene.classList.remove('at-rest');
  scene.classList.add('ready');

  zones.forEach(function (z) {
    z.addEventListener('click', function (ev) {
      ev.preventDefault();
      shoot(parseInt(z.value, 10), z);
    });
  });

  function shoot(zone, btn) {
    if (busy) { return; }
    busy = true;
    setAll(true);
    btn.classList.add('aim');
    scene.classList.add('shooting');
    var fd = new FormData(form);
    fd.set('zone', String(zone));
    fd.set('kick', String(kick));
    fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d || !d.ok || !d.kick) { window.location.reload(); return; }   // already taken, switched off: show the real state
        play(d);
      })
      .catch(function () {
        var h = document.createElement('input');
        h.type = 'hidden'; h.name = 'zone'; h.value = String(zone);
        form.appendChild(h);
        form.submit();
      });
  }

  function play(d) {
    var k = d.kick;
    ball.className = 'pg-ball to-z' + k.z + (k.g ? ' in' : ' stopped');
    later(function () { keeper.className = 'pg-keeper dive-z' + k.k; }, 80);
    later(function () {
      flash.textContent = k.g ? 'GOAL!' : 'SAVED!';
      flash.className = 'pg-flash show ' + (k.g ? 'goal' : 'saved');
      if (k.g) { scene.classList.add('net-shake'); }
      var dot = dots[k.n - 1];
      if (dot) {
        dot.className = k.g ? 'goal pop' : 'saved pop';
        var sr = dot.querySelector('.sr-only');
        if (sr) { sr.textContent = 'Kick ' + k.n + ': ' + (k.g ? 'goal' : 'saved'); }
      }
      Array.prototype.forEach.call(root.querySelectorAll('[data-goals]'), function (el) { el.textContent = String(d.pens.goals); });
      Array.prototype.forEach.call(root.querySelectorAll('[data-coins]'), function (el) { el.textContent = fmt(d.pens.coins); });
      var word = root.querySelector('.pg-goals span');
      if (word) { word.textContent = d.pens.goals === 1 ? 'goal' : 'goals'; }
      msg.textContent = k.g ? 'GOAL!' : 'Saved! The keeper guessed right.';
      var badge = document.querySelector('.tab-badge');
      if (badge && typeof d.todo === 'number') {
        if (d.todo > 0) { badge.firstChild.nodeValue = String(d.todo); } else { badge.parentNode.removeChild(badge); }
      }
    }, 640);
    later(function () {
      if (d.pens.done) { finish(d); return; }
      kick = d.pens.taken + 1;
      reset();
      msg.textContent = 'Kick ' + kick + ' of ' + KICKS + ': tap where you want to shoot.';
      if (taker) { taker.textContent = takers[kick - 1] ? takers[kick - 1] + ' steps up. ' : ''; }
      if (mood) { mood.textContent = moods[kick - 1] || ''; }
      busy = false;
      setAll(false);
    }, 2100);
  }

  function reset() {
    // Back to the spot without flying backwards
    ball.classList.add('snap');
    keeper.classList.add('snap');
    ball.className = 'pg-ball b-spot snap';
    keeper.className = 'pg-keeper k-idle snap';
    void ball.offsetWidth;
    ball.classList.remove('snap');
    keeper.classList.remove('snap');
    flash.className = 'pg-flash';
    scene.classList.remove('net-shake', 'shooting');
    zones.forEach(function (z) { z.classList.remove('aim'); });
  }

  function finish(d) {
    setAll(true);
    scene.classList.add('over');
    msg.textContent = 'That’s today’s shootout done.';
    if (sub) { sub.hidden = true; }
    var v = done.querySelector('.pg-verdict');
    if (v) {
      var list = (v.getAttribute('data-verdicts') || '').split('|');
      if (list[d.pens.goals]) { v.textContent = list[d.pens.goals]; }
    }
    done.hidden = false;
    done.classList.add('pop');
    later(function () { done.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'center' }); }, 200);
  }
})();
