// Camp cash-up (views/camps/cashup.php): note-and-coin counter per till, and live "matches / over / short" lines.
(function () {
  var form = document.getElementById('cashup');
  if (!form) { return; }
  var num = function (s) {
    var v = parseFloat(String(s || '').replace(/[£,\s]/g, ''));
    return isNaN(v) ? null : v;
  };
  var gbp = function (v) {
    return '£' + Math.abs(v).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  };
  var words = function (d) {
    if (Math.abs(d) < 0.005) { return ['matches', 'good-text']; }
    return [gbp(d) + (d > 0 ? ' over' : ' short'), 'bad-text'];
  };
  var cashExp = num(form.getAttribute('data-cash-expected')) || 0;
  var cardExp = num(form.getAttribute('data-card-expected')) || 0;
  var cardN = parseInt(form.getAttribute('data-card-n') || '0', 10);
  var cashOut = form.querySelector('[data-cash-result]');
  var cardOut = form.querySelector('[data-card-result]');

  var show = function (el, text, cls) {
    el.textContent = text;
    el.className = 'cu-result ' + (cls || '');
  };

  var update = function () {
    var counted = 0, flt = 0, any = false;
    form.querySelectorAll('[data-till]').forEach(function (t) {
      var c = num(t.querySelector('[data-counted]').value);
      var f = num(t.querySelector('[data-float]').value);
      if (c !== null) { counted += c; any = true; }
      if (f !== null) { flt += f; }
    });
    if (any) {
      var taken = Math.round((counted - flt) * 100) / 100;
      var w = words(Math.round((taken - cashExp) * 100) / 100);
      show(cashOut, 'Cash taken: ' + gbp(taken) + ' (' + gbp(counted) + ' counted less ' + gbp(flt) + ' float) — ' + w[0] + '.', w[1]);
    } else {
      show(cashOut, '', '');
    }
    var tot = num(form.querySelector('[data-card-total]').value);
    var cnt = form.querySelector('[data-card-count]').value;
    if (tot !== null || cnt !== '') {
      var parts = [], bad = false;
      if (tot !== null) {
        var w2 = words(Math.round((tot - cardExp) * 100) / 100);
        parts.push('Total ' + w2[0]);
        bad = bad || w2[1] === 'bad-text';
      }
      if (cnt !== '') {
        var n = parseInt(cnt, 10);
        parts.push(n === cardN ? 'receipts match' : n + ' receipts, Ops has ' + cardN);
        bad = bad || n !== cardN;
      }
      show(cardOut, parts.join('; ') + '.', bad ? 'bad-text' : 'good-text');
    } else {
      show(cardOut, '', '');
    }
  };

  // Notes-and-coins counter fills the till's "counted" box
  form.querySelectorAll('[data-till]').forEach(function (t) {
    var boxes = t.querySelectorAll('[data-note], [data-coins]');
    boxes.forEach(function (b) {
      b.addEventListener('input', function () {
        var sum = 0, used = false;
        t.querySelectorAll('[data-note]').forEach(function (n) {
          var c = parseInt(n.value, 10);
          if (!isNaN(c)) { sum += c * parseInt(n.getAttribute('data-note'), 10); used = true; }
        });
        var coins = num(t.querySelector('[data-coins]').value);
        if (coins !== null) { sum += coins; used = true; }
        if (used) {
          t.querySelector('[data-counted]').value = sum.toFixed(2);
          update();
        }
      });
    });
  });
  form.addEventListener('input', update);
  update();
})();
