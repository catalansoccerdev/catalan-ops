// Coach registers: Here/Absent toggles, "Everyone here", trial player rows, remembered coach name.
(function () {
  'use strict';
  var form = document.getElementById('reg-form');
  var KEY = 'creg-coach';
  var remember = function (v) { try { localStorage.setItem(KEY, v); } catch (e) { /* private mode */ } };
  var recall = function () { try { return localStorage.getItem(KEY) || ''; } catch (e) { return ''; } };

  document.querySelectorAll('#coach-name, .coach-name-copy').forEach(function (inp) {
    if (!inp.value) inp.value = recall();
    inp.addEventListener('change', function () { remember(inp.value.trim()); });
  });
  if (!form) return;

  var rows = Array.prototype.slice.call(form.querySelectorAll('[data-child]'));
  var count = document.getElementById('reg-count');
  var sync = function () {
    var here = 0, away = 0;
    rows.forEach(function (r) {
      var c = r.querySelector('input:checked');
      r.classList.toggle('is-here', !!c && c.value === '1');
      r.classList.toggle('is-away', !!c && c.value === '0');
      if (c) { r.classList.remove('missing'); if (c.value === '1') here++; else away++; }
      // Medals and Player of the Week only for children who are here
      var isHere = !!c && c.value === '1';
      r.querySelectorAll('.cl-award input').forEach(function (i) {
        i.disabled = !isHere;
        if (!isHere) i.checked = false;
        i.parentNode.classList.toggle('on', i.checked);
      });
    });
    var left = rows.length - here - away;
    count.textContent = here + ' here · ' + away + ' absent' + (left ? ' · ' + left + ' to mark' : '');
    var sum = document.getElementById('award-sum');
    if (sum) {
      var name = function (sel) {
        return Array.prototype.map.call(form.querySelectorAll(sel + ':checked'), function (i) {
          return i.closest('[data-child]').querySelector('.who').firstChild.textContent.trim().split(' ')[0];
        });
      };
      var m = name('input[name^="medal"]'), s = name('input[name^="star"]');
      sum.hidden = !m.length && !s.length;
      sum.textContent = (m.length ? '🏅 Medals: ' + m.join(', ') : '') + (m.length && s.length ? ' · ' : '') + (s.length ? '⭐ Player of the Week: ' + s.join(', ') : '');
    }
  };
  form.addEventListener('change', sync);
  var all = form.querySelector('[data-all-here]');
  if (all) all.addEventListener('click', function () {
    rows.forEach(function (r) { var i = r.querySelector('input[value="1"]'); if (i) i.checked = true; });
    sync();
  });

  // Trial players: clone the first block, clear it, renumber the names.
  var trials = document.getElementById('trials');
  var add = form.querySelector('[data-add-trial]');
  if (add && trials) add.addEventListener('click', function () {
    var blocks = trials.querySelectorAll('[data-trial]');
    if (blocks.length === 1 && blocks[0].hidden) {
      blocks[0].hidden = false;
      add.textContent = '+ Add another trial player';
      blocks[0].querySelector('input').focus();
      return;
    }
    var copy = blocks[0].cloneNode(true);
    var n = blocks.length;
    copy.querySelectorAll('input').forEach(function (i) {
      i.value = '';
      i.name = i.name.replace(/trial\[\d+\]/, 'trial[' + n + ']');
    });
    trials.appendChild(copy);
    copy.querySelector('input').focus();
  });

  form.addEventListener('submit', function (ev) {
    var first = null;
    rows.forEach(function (r) {
      if (!r.querySelector('input:checked')) { r.classList.add('missing'); if (!first) first = r; }
    });
    if (first) {
      ev.preventDefault();
      count.textContent = 'Mark everyone Here or Absent first';
      first.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    var bad = null;
    trials && trials.querySelectorAll('[data-trial]').forEach(function (t) {
      var f = t.querySelector('input[name$="[first]"]').value.trim();
      var ph = t.querySelector('input[name$="[phone]"]').value.replace(/\D/g, '');
      var em = t.querySelector('input[name$="[email]"]').value.trim();
      if (f && ph.length < 10 && !em && !bad) bad = t;
    });
    if (bad) {
      ev.preventDefault();
      bad.classList.add('missing');
      bad.querySelector('input[name$="[phone]"]').focus();
      count.textContent = 'Add a parent phone number for the trial player';
      return;
    }
    var name = document.getElementById('coach-name');
    if (name) remember(name.value.trim());
    var btn = document.getElementById('reg-submit');
    if (btn) { btn.disabled = true; btn.textContent = 'Submitting…'; }
  });
  sync();
})();
