/* Catalan Masterclass (8 Dec 2026): tick-all, ticked counts, preview switcher, copy and print buttons. */
(function () {
  'use strict';

  function scopeOf(el) { return el.closest('form') || document; }

  function refresh(scope) {
    var rows = scope.querySelectorAll('[data-mc-row]');
    var n = 0;
    rows.forEach(function (r) {
      if (r.checked && !r.disabled) { n++; }
      var li = r.closest('li');
      if (li) { li.classList.toggle('mc-on', r.checked); }
    });
    scope.querySelectorAll('[data-mc-selected]').forEach(function (b) { b.textContent = String(n); });
    scope.querySelectorAll('[data-mc-needs-tick]').forEach(function (b) { b.disabled = n === 0; });
    var all = scope.querySelector('[data-mc-all]');
    if (all) {
      var live = Array.prototype.filter.call(rows, function (r) { return !r.disabled; });
      all.checked = live.length > 0 && live.every(function (r) { return r.checked; });
      all.indeterminate = n > 0 && !all.checked;
    }
  }

  document.querySelectorAll('[data-mc-all]').forEach(function (all) {
    all.addEventListener('change', function () {
      var scope = scopeOf(all);
      scope.querySelectorAll('[data-mc-row]').forEach(function (r) { if (!r.disabled) { r.checked = all.checked; } });
      refresh(scope);
    });
  });

  var scopes = [];
  document.querySelectorAll('[data-mc-row]').forEach(function (r) {
    var s = scopeOf(r);
    if (scopes.indexOf(s) < 0) { scopes.push(s); }
    r.addEventListener('change', function () { refresh(s); });
  });
  scopes.forEach(refresh);

  // Preview another recipient
  var frame = document.querySelector('[data-mc-frame]');
  document.querySelectorAll('[data-mc-show]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!frame) { return; }
      var id = b.getAttribute('data-mc-show');
      frame.src = '/masterclass/render?e=' + encodeURIComponent(id) + '&t=' + encodeURIComponent(frame.getAttribute('data-mc-template'));
      var tpl = document.querySelector('template[data-mc-subject-for="' + id + '"]');
      var subj = document.querySelector('[data-mc-subject]');
      if (tpl && subj) { subj.textContent = tpl.content ? tpl.content.textContent : tpl.textContent; }
    });
  });

  // Copy a link or message
  document.querySelectorAll('[data-mc-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var el = document.getElementById(b.getAttribute('data-mc-copy'));
      if (!el) { return; }
      el.select();
      var done = function () { var t = b.textContent; b.textContent = 'Copied'; setTimeout(function () { b.textContent = t; }, 1500); };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(el.value).then(done, function () { document.execCommand('copy'); done(); });
      } else { document.execCommand('copy'); done(); }
    });
  });

  // Class picker: show the class as soon as it's chosen
  document.querySelectorAll('[data-mc-autosubmit]').forEach(function (s) {
    s.addEventListener('change', function () { if (s.value && s.form) { s.form.submit(); } });
  });

  // Print pages
  document.querySelectorAll('[data-mc-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
  document.querySelectorAll('[data-mc-back]').forEach(function (a) {
    a.addEventListener('click', function (ev) { if (history.length > 1) { ev.preventDefault(); history.back(); } });
  });
})();
