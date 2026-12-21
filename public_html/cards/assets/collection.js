/* Catalan Dream Team: filter and search the collection on a team page (5 Dec 2026).
   views/_collection.php renders every player as a .player-set with data-name, data-have and data-total, plus a hidden
   #coll-tools (All / Got / Still to get, and a search box). This shows the tools and hides the players that don't match.
   Without JavaScript the whole list shows. */
(function () {
  'use strict';
  var tools = document.getElementById('coll-tools');
  if (!tools) { return; }
  var sections = Array.prototype.slice.call(document.querySelectorAll('section.collection'));
  var sets = Array.prototype.slice.call(document.querySelectorAll('section.collection .player-set'));
  if (sets.length < 6) { return; }
  var chips = Array.prototype.slice.call(tools.querySelectorAll('[data-show]'));
  var input = tools.querySelector('.coll-search');
  var show = 'all';

  function fold(s) {
    s = String(s || '').toLowerCase();
    return s.normalize ? s.normalize('NFD').replace(/[̀-ͯ]/g, '') : s;
  }
  var names = sets.map(function (el) { return fold(el.getAttribute('data-name')); });

  function apply() {
    var q = fold(input ? input.value.trim() : '');
    sets.forEach(function (el, i) {
      var have = parseInt(el.getAttribute('data-have'), 10) || 0;
      var total = parseInt(el.getAttribute('data-total'), 10) || 0;
      var ok = show === 'all' || (show === 'got' && have > 0) || (show === 'need' && have < total);
      if (ok && q !== '') { ok = names[i].indexOf(q) !== -1; }
      el.hidden = !ok;
    });
    sections.forEach(function (sec) {
      var any = sec.querySelector('.player-set:not([hidden])');
      var none = sec.querySelector('.coll-none');
      if (none) { none.hidden = !!any; }
    });
  }

  chips.forEach(function (c) {
    c.addEventListener('click', function () {
      show = c.getAttribute('data-show');
      chips.forEach(function (o) {
        var on = o === c;
        o.classList.toggle('on', on);
        o.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
      apply();
    });
  });
  if (input) {
    input.addEventListener('input', apply);
    input.addEventListener('search', apply);
  }
  tools.hidden = false;
})();
