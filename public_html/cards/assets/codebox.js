/* Catalan Dream Team: the code box on Add a card (5 Dec 2026).
   Children type the code from the back of a card. This tidies it as they type (capitals, the dash after 3: K7P-4QM),
   says how many characters are left, and points out a letter our codes never use (no 0/O, 1/I/L, 2/Z or 5/S).
   Old long codes (DT-XXXX-XXXX) still work. The app checks the code again when it's sent (ca_norm / ca_valid_code). */
(function () {
  'use strict';
  var input = document.querySelector('input[data-codebox]');
  if (!input) { return; }
  var hint = document.getElementById('code-hint');
  var alphabet = input.getAttribute('data-alphabet') || '';

  function clean(raw) { return String(raw || '').toUpperCase().replace(/[^A-Z0-9]/g, ''); }

  function long(c) { return c.length > 6 && c.indexOf('DT') === 0; }

  function format(c) {
    if (long(c)) {
      c = c.slice(0, 10);
      return 'DT-' + c.slice(2, 6) + (c.length > 6 ? '-' + c.slice(6) : '');
    }
    c = c.slice(0, 6);
    return c.length > 3 ? c.slice(0, 3) + '-' + c.slice(3) : c;
  }

  function say(text, kind) {
    if (!hint) { return; }
    hint.textContent = text;
    hint.className = 'code-hint' + (kind ? ' ' + kind : '');
  }

  function check(c) {
    var bad = '';
    for (var i = 0; i < c.length; i++) {
      if (alphabet.indexOf(c.charAt(i)) === -1) { bad = c.charAt(i); break; }
    }
    input.setAttribute('aria-invalid', bad ? 'true' : 'false');
    if (bad) {
      say('There’s no “' + bad + '” in our codes. Look at that one on the card again.', 'bad');
      return;
    }
    var need = long(c) ? 10 : 6;
    if (c.length === 0) {
      say('6 letters and numbers, like K7P-4QM.', '');
    } else if (c.length < need) {
      var left = need - c.length;
      say(left === 1 ? '1 more to go' : left + ' more to go', '');
    } else {
      say('That’s the whole code. Tap Find my card!', 'ok');
    }
  }

  function tidy() {
    var raw = input.value;
    var pos = typeof input.selectionStart === 'number' ? input.selectionStart : raw.length;
    var before = clean(raw.slice(0, pos)).length;
    var c = clean(raw);
    var out = format(c);
    if (out !== raw) {
      input.value = out;
      var n = 0, at = out.length;
      if (before < c.length) {
        for (var i = 0; i < out.length; i++) {
          if (n === before) { at = i; break; }
          if (out.charAt(i) !== '-') { n++; }
        }
      }
      try { input.setSelectionRange(at, at); } catch (e) { /* some inputs can't set the caret */ }
    }
    check(clean(out));
  }

  input.addEventListener('input', tidy);
  if (input.value) { tidy(); }
})();
