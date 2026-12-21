/* Catalan Dream Team: the daily reward on the Challenges tab (7 Dec 2026). Claiming posts to the app (views/challenges.php has a
   plain form, so it works without this), then the coins burst out of the button and fly into the balance, which counts up,
   and the streak and the week strip update. The number on the Challenges tab goes down by one. */
(function () {
  'use strict';
  var box = document.getElementById('daily');
  if (!box || !window.fetch || !window.FormData) { return; }
  var form = box.querySelector('.cd-form');
  if (!form) { return; }
  var btn = form.querySelector('button');
  var bal = document.querySelector('[data-balance]');
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function fmt(n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    btn.disabled = true;
    btn.classList.add('busy');
    fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d || !d.ok) { window.location.reload(); return; }
        celebrate(d);
      })
      .catch(function () { form.submit(); });
  });

  function celebrate(d) {
    var from = parseInt(bal ? bal.getAttribute('data-balance') : '0', 10) || 0;
    var to = typeof d.balance === 'number' ? d.balance : from + (d.coins || 0);
    if (bal && !reduce) { burst(btn, bal); }
    window.setTimeout(function () { count(from, to); }, reduce ? 0 : 650);
    box.classList.add('done', 'just');
    var days = d.streak ? d.streak.days : 1;
    var dn = box.querySelector('.cd-days');
    var dw = box.querySelector('.cd-days-word');
    if (dn) { dn.textContent = String(days); }
    if (dw) { dw.textContent = (days === 1 ? 'day' : 'days') + ' in a row'; }
    var today = box.querySelector('.cd-week li.today');
    if (today) { today.classList.add('got'); }
    var hint = box.querySelector('.cd-hint');
    if (hint) { hint.textContent = 'Come back tomorrow to make it ' + (days + 1) + ' days in a row.'; }
    window.setTimeout(function () { form.hidden = true; }, reduce ? 0 : 450);
    var badge = document.querySelector('.tab-badge');
    if (badge && typeof d.todo === 'number') {
      if (d.todo > 0) { badge.firstChild.nodeValue = String(d.todo); } else { badge.parentNode.removeChild(badge); }
    }
  }

  function count(from, to) {
    if (!bal) { return; }
    var chip = bal.closest ? bal.closest('.coin-chip') : null;
    if (chip) { chip.classList.add('pulse'); }
    var start = null, ms = reduce ? 1 : 750;
    function step(t) {
      if (start === null) { start = t; }
      var p = Math.min(1, (t - start) / ms);
      bal.textContent = fmt(Math.round(from + (to - from) * (1 - Math.pow(1 - p, 3))));
      if (p < 1) { window.requestAnimationFrame(step); } else { bal.setAttribute('data-balance', String(to)); }
    }
    window.requestAnimationFrame(step);
    if (chip) {
      var plus = document.createElement('span');
      plus.className = 'coin-plus';
      plus.textContent = '+' + fmt(to - from);
      chip.appendChild(plus);
      window.setTimeout(function () { if (plus.parentNode) { plus.parentNode.removeChild(plus); } chip.classList.remove('pulse'); }, 1600);
    }
  }

  function burst(fromEl, toEl) {
    var a = fromEl.getBoundingClientRect();
    var b = toEl.getBoundingClientRect();
    var bx = b.left + b.width / 2, by = b.top + b.height / 2;
    for (var i = 0; i < 14; i++) {
      (function (i) {
        var c = document.createElement('i');
        c.className = 'fly-coin';
        var x = a.left + a.width / 2 + (Math.random() - 0.5) * a.width * 0.7;
        var y = a.top + a.height / 2 + (Math.random() - 0.5) * 16;
        c.style.left = x + 'px';
        c.style.top = y + 'px';
        document.body.appendChild(c);
        // Up and out first, then into the balance
        var upX = (Math.random() - 0.5) * 120, upY = -40 - Math.random() * 70;
        window.setTimeout(function () {
          c.style.transform = 'translate(' + upX + 'px,' + upY + 'px) scale(1.15)';
        }, 20 + i * 25);
        window.setTimeout(function () {
          c.classList.add('home');
          c.style.transform = 'translate(' + (bx - x) + 'px,' + (by - y) + 'px) scale(.55)';
        }, 260 + i * 35);
        window.setTimeout(function () { if (c.parentNode) { c.parentNode.removeChild(c); } }, 1300 + i * 35);
      })(i);
    }
  }
})();
