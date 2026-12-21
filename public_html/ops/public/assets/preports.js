/* Player reports (26 Nov 2026). The pages work without this; it adds the Player Report Builder's quick scoring:
   tapping a topic's level moves its four skills (keeping the differences once they've been nudged), the topic's score
   updates as you go, observations stop at 3 and 2, and "Write all with AI" writes a class's reports one at a time. */
(function () {
  'use strict';
  var BANDS = [[3, 'Developing', 'rb-1'], [5, 'Working on it', 'rb-2'], [7, 'Good', 'rb-3'], [10, 'Excellent', 'rb-4']];
  function band(v) { for (var i = 0; i < BANDS.length; i++) { if (v <= BANDS[i][0]) { return BANDS[i]; } } return BANDS[3]; }
  function tband(v) { return band(v <= 39 ? 3 : v <= 59 ? 5 : v <= 79 ? 7 : 10); }
  function jsRound(v) { return Math.floor(v + 0.5); }

  function scoringForm(form) {
    var flag = form.querySelector('[data-js-flag]');
    if (flag) { flag.value = '1'; }
    function effortValues() {
      var out = [];
      ['effort', 'attitude', 'resilience'].forEach(function (k) {
        var c = form.querySelector('input[name="effort[' + k + ']"]:checked');
        out.push(c ? +c.value : 5);
      });
      return out;
    }
    function skills(topic) { return Array.prototype.slice.call(topic.querySelectorAll('[data-skill]')); }
    function refresh(topic) {
      var vals = skills(topic).map(function (s) { return +s.value; });
      var touched = topic.getAttribute('data-touched') === '1';
      var res = topic.querySelector('[data-res]');
      var all = vals.concat(effortValues());
      var tot = jsRound(all.reduce(function (a, b) { return a + b; }, 0) / all.length * 10);
      var tb = tband(tot);
      ['rb-1', 'rb-2', 'rb-3', 'rb-4'].forEach(function (c) { topic.classList.remove(c); });
      topic.classList.toggle('scored', touched);
      if (touched) { topic.classList.add(tb[2]); }
      if (res) { res.textContent = touched ? tot + ' · ' + tb[1] : 'Not scored'; }
      var same = topic.querySelector('[data-same]');
      if (same) { same.hidden = !(touched && vals.every(function (v) { return v === vals[0]; })); }
      var avg = jsRound(vals.reduce(function (a, b) { return a + b; }, 0) / vals.length);
      topic.querySelectorAll('[data-level] input').forEach(function (r) { r.checked = touched && +r.value === avg; });
    }
    form.querySelectorAll('[data-topic]').forEach(function (topic) {
      topic.querySelectorAll('[data-level] input').forEach(function (r) {
        r.addEventListener('change', function () {
          var v = +r.value, list = skills(topic), vals = list.map(function (s) { return +s.value; });
          var touched = topic.getAttribute('data-touched') === '1';
          var same = vals.every(function (x) { return x === vals[0]; });
          if (touched && !same) {
            var d = v - jsRound(vals.reduce(function (a, b) { return a + b; }, 0) / vals.length);
            list.forEach(function (s) { s.value = String(Math.max(1, Math.min(10, +s.value + d))); });
          } else {
            list.forEach(function (s) { s.value = String(v); });
          }
          topic.setAttribute('data-touched', '1');
          refresh(topic);
        });
      });
      skills(topic).forEach(function (s) {
        s.addEventListener('change', function () { topic.setAttribute('data-touched', '1'); refresh(topic); });
      });
      topic.querySelectorAll('.prp-chips, textarea, .prp-chals').forEach(function (el) {
        el.addEventListener('change', function () { topic.setAttribute('data-touched', '1'); refresh(topic); });
      });
    });
    form.querySelectorAll('input[name^="effort["]').forEach(function (r) {
      r.addEventListener('change', function () { form.querySelectorAll('[data-topic]').forEach(refresh); });
    });
    form.querySelectorAll('.prp-chips[data-max]').forEach(function (box) {
      var max = +box.getAttribute('data-max');
      function update() { box.classList.toggle('full', box.querySelectorAll('input:checked').length >= max); }
      box.addEventListener('change', function (ev) {
        if (box.querySelectorAll('input:checked').length > max) { ev.target.checked = false; }
        update();
      });
      update();
    });
  }

  function aiAll(btn) {
    var rows = Array.prototype.slice.call(document.querySelectorAll('tr[data-ai-url]'));
    var out = document.querySelector('[data-ai-progress]');
    var token = btn.getAttribute('data-csrf');
    if (!rows.length) { return; }
    btn.disabled = true;
    if (out) { out.hidden = false; }
    var done = 0, failed = 0;
    function next(i) {
      if (i >= rows.length) {
        if (out) { out.textContent = 'Finished: ' + done + ' written' + (failed ? ', ' + failed + ' couldn\'t be written (see each row)' : '') + '. Refreshing…'; }
        setTimeout(function () { window.location.reload(); }, 1200);
        return;
      }
      var row = rows[i], cell = row.querySelector('[data-ai-cell]');
      if (out) { out.textContent = 'Writing ' + (i + 1) + ' of ' + rows.length + '… (about 20 seconds each; keep this page open)'; }
      if (cell) { cell.insertAdjacentHTML('beforeend', ' <span class="badge blue" data-ai-busy>Writing…</span>'); }
      var body = new FormData();
      body.append('_csrf', token);
      fetch(row.getAttribute('data-ai-url'), { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          var busy = cell && cell.querySelector('[data-ai-busy]');
          if (j && j.ok) { done++; if (busy) { busy.textContent = 'AI wording'; } }
          else { failed++; if (busy) { busy.className = 'badge bad'; busy.textContent = (j && j.error) || 'Couldn\'t write'; } }
        })
        .catch(function () {
          failed++;
          var busy = cell && cell.querySelector('[data-ai-busy]');
          if (busy) { busy.className = 'badge bad'; busy.textContent = 'Couldn\'t write'; }
        })
        .then(function () { next(i + 1); });
    }
    next(0);
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-prp-form]').forEach(scoringForm);
    var all = document.querySelector('[data-ai-all]');
    if (all) { all.addEventListener('click', function () { aiAll(all); }); }
    document.querySelectorAll('form[data-busy]').forEach(function (f) {
      f.addEventListener('submit', function () {
        var b = f.querySelector('button');
        if (b) { b.disabled = true; b.textContent = f.getAttribute('data-busy'); }
      });
    });
  });
})();
