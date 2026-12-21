// WhatsApp group check: tick a parent off without reloading the page. Without JavaScript the forms post as normal.
(function () {
  'use strict';
  var board = document.querySelector('.wa-board');
  if (!board) return;

  function bump(el, by) {
    if (el) el.textContent = String(Math.max(0, (parseInt(el.textContent, 10) || 0) + by));
  }

  function count(row, by) {
    bump(board.querySelector('.wa-done-count'), by);
    var bar = board.querySelector('.wa-bar');
    if (bar) bar.value = Math.max(0, (Number(bar.value) || 0) + by);
    var cls = row.closest('.wa-class');
    if (cls) bump(cls.querySelector('.wa-class-done'), by);
    var day = row.closest('.wa-day');
    if (day) {
      bump(day.querySelector('.wa-day-done'), by);
      var chip = board.querySelector('.wa-day-count[data-day="' + day.getAttribute('data-day') + '"]');
      if (chip) {
        var p = chip.textContent.split('/');
        chip.textContent = Math.max(0, (parseInt(p[0], 10) || 0) + by) + '/' + (p[1] || '0');
      }
    }
  }

  board.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (!form.classList || !form.classList.contains('wa-tick') || !window.fetch || !window.FormData) return;
    ev.preventDefault();
    var row = form.closest('.wa-row');
    var box = form.querySelector('.wa-box');
    var doneField = form.querySelector('input[name="done"]');
    var wantDone = doneField.value === '1';
    row.classList.add('is-busy');
    fetch(form.action, {
      method: 'POST',
      body: new FormData(form),
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' }
    }).then(function (r) {
      return r.json().then(function (j) { return { ok: r.ok, j: j }; });
    }).then(function (res) {
      row.classList.remove('is-busy');
      if (!res.ok || !res.j || !res.j.ok) {
        alertMsg(row, (res.j && res.j.error) || 'That didn\u2019t save. Please reload the page.');
        return;
      }
      var nowDone = !!res.j.done;
      var was = box.getAttribute('aria-pressed') === 'true';
      box.setAttribute('aria-pressed', nowDone ? 'true' : 'false');
      box.title = nowDone ? 'Added. Tap to untick' : 'Tick when added to the group';
      var sr = box.querySelector('.wa-sr');
      if (sr) sr.textContent = nowDone ? 'Added. Untick' : 'Mark as added';
      doneField.value = nowDone ? '' : '1';
      row.classList.toggle('is-done', nowDone);
      var by = row.querySelector('.wa-done-by');
      if (by) by.style.color = '';
      if (by) by.textContent = nowDone ? 'Added \u00b7 ' + (res.j.by || '') + ', ' + (res.j.when || 'just now') : '';
      if (nowDone !== was) count(row, nowDone ? 1 : -1);
    }).catch(function () {
      row.classList.remove('is-busy');
      doneField.value = wantDone ? '1' : '';
      form.submit();
    });
  });

  function alertMsg(row, text) {
    var by = row.querySelector('.wa-done-by');
    if (by) {
      by.textContent = text;
      by.style.color = '#d9480f';
    }
  }
})();
