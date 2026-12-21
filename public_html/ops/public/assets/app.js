// Small progressive enhancements. Every page works without this file.
document.addEventListener('click', (ev) => {
  // "Mark everyone present" on the register
  if (ev.target.matches('[data-all-present]')) {
    document.querySelectorAll('.register input[type=radio][value="1"]').forEach((r) => { r.checked = true; });
  }
});

// Confirm before risky bulk actions
document.addEventListener('submit', (ev) => {
  const msg = ev.target.dataset.confirm;
  if (msg && !window.confirm(msg)) ev.preventDefault();
});

// Import page: run batches until finished
const runBtn = document.getElementById('import-run');
if (runBtn) {
  runBtn.addEventListener('click', async () => {
    const status = document.getElementById('import-status');
    runBtn.disabled = true;
    for (;;) {
      status.textContent = 'Importing… keep this page open.';
      const body = new URLSearchParams({ _csrf: runBtn.dataset.csrf });
      let data;
      try {
        const res = await fetch('/admin/import', { method: 'POST', body });
        data = await res.json();
      } catch (e) {
        status.textContent = 'The import stopped (' + e.message + '). Press Run import to carry on from where it got to.';
        break;
      }
      if (data.error) { status.textContent = data.error; break; }
      for (const [step, s] of Object.entries(data.steps || {})) {
        const row = document.querySelector(`tr[data-step="${step}"]`);
        if (row) {
          row.querySelector('.done-count').textContent = s.done.toLocaleString();
          row.querySelector('.finished').textContent = s.finished ? '✓' : '…';
        }
      }
      if (data.finished) { status.textContent = 'Import finished.'; break; }
    }
    runBtn.disabled = false;
  });
}

// Add / edit child: show age from date of birth, warn when the chosen class is full.
(function () {
  var dob = document.getElementById('date_of_birth'), age = document.getElementById('age');
  if (dob && age) {
    var showAge = function () {
      if (!dob.value) { age.textContent = ''; return; }
      var b = new Date(dob.value + 'T00:00:00'), n = new Date(), y = n.getFullYear() - b.getFullYear();
      if (n.getMonth() < b.getMonth() || (n.getMonth() === b.getMonth() && n.getDate() < b.getDate())) y--;
      age.textContent = y >= 0 ? 'Age ' + y : '';
    };
    dob.addEventListener('input', showAge); showAge();
  }
  var sel = document.getElementById('programme_id'), warn = document.getElementById('full-warning');
  if (sel && warn) {
    var check = function () { var o = sel.options[sel.selectedIndex]; warn.hidden = !(o && /FULL/.test(o.text)); };
    sel.addEventListener('change', check); check();
  }
})();

// Invoice form: fill the amount from the chosen class price, and only ask for a description when no class is picked.
(function () {
  var sel = document.getElementById('enrolment_id'), total = document.getElementById('total'), desc = document.getElementById('description-field');
  if (!sel || !total) return;
  var lastAuto = total.value;
  var sync = function (fromChange) {
    var o = sel.options[sel.selectedIndex], price = o ? o.getAttribute('data-price') : '';
    if (desc) desc.hidden = !!sel.value && !document.getElementById('description').value;
    if (fromChange && price && (total.value === '' || total.value === lastAuto)) { total.value = price; lastAuto = price; }
  };
  sel.addEventListener('change', function () { sync(true); });
  sync(false);
})();
// Add child: only offer the invoice when a class is chosen.
(function () {
  var sel = document.getElementById('programme_id'), f = document.getElementById('raise-invoice-field');
  if (!sel || !f) return;
  var sync = function () { f.hidden = !sel.value; if (f.nextElementSibling) f.nextElementSibling.hidden = !sel.value; };
  sel.addEventListener('change', sync); sync();
})();
// Rota: fill the "who" list when a "+ add" box in a rota cell is opened (the list is kept once on the page).
document.addEventListener('toggle', function (ev) {
  var d = ev.target;
  if (!d.classList || !d.classList.contains('add-here') || !d.open) return;
  var sel = d.querySelector('select[name=staff_id]'), tpl = document.getElementById('staff-options');
  if (sel && tpl && sel.options.length <= 1) sel.appendChild(tpl.content.cloneNode(true));
  if (sel) sel.focus();
}, true);
// New / edit class: build the class name from its parts (code, time, day, term, coach, pitch, ages).
(function () {
  var name = document.getElementById('cf-name');
  if (!name) return;
  var $ = function (id) { return document.getElementById(id); };
  var day = $('cf-day'), start = $('cf-start'), term = $('nb-term');
  var DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
  var termFor = function (d) {
    var m = +d.slice(5, 7), y = d.slice(0, 4);
    return (m <= 3 ? 'Jan-Mar' : m <= 8 ? 'Apr-Jul' : 'Sep-Dec') + ' ' + y;
  };
  var build = function () {
    if (name.dataset.auto !== '1') return;
    var code = $('nb-code').value.trim().toUpperCase(), ages = [];
    document.querySelectorAll('.nb-age:checked').forEach(function (c) { ages.push(c.value); });
    var bits = [
      code ? code + '.' : '',
      $('nb-time').value.trim(),
      day.value,
      term.value.trim() ? '(' + term.value.trim() + ')' : '',
      $('nb-coach').value.trim(),
      $('nb-pitch').value.trim() ? 'P' + $('nb-pitch').value.trim().replace(/^p/i, '') : '',
      ages.join('/')
    ];
    name.value = bits.filter(Boolean).join(' ');
  };
  name.addEventListener('input', function () { name.dataset.auto = '0'; });
  term.addEventListener('input', function () { term.dataset.auto = '0'; });
  document.querySelectorAll('.name-builder input').forEach(function (i) {
    i.addEventListener('input', function () { name.dataset.auto = '1'; build(); });
    i.addEventListener('change', function () { name.dataset.auto = '1'; build(); });
  });
  // Picking a day moves the first and last session dates onto that weekday.
  var end = document.querySelector('input[name=ends_on]');
  var shift = function (input, dir) {
    if (!input || !input.value || !day.value) return;
    var d = new Date(input.value + 'T12:00:00'), want = DAYS.indexOf(day.value);
    while (d.getDay() !== want) d.setDate(d.getDate() + dir);
    input.value = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  };
  day.addEventListener('change', function () { shift(start, 1); shift(end, -1); build(); });
  start.addEventListener('change', function () {
    if (!start.value) return;
    var d = new Date(start.value + 'T12:00:00');
    if (!day.value) day.value = DAYS[d.getDay()];
    if (!term.value.trim() || term.dataset.auto === '1') { term.value = termFor(start.value); term.dataset.auto = '1'; }
    build();
  });
})();
// Term rollover preview: keep the totals right as classes are ticked and prices changed.
(function () {
  var form = document.getElementById('rollover-form');
  if (!form) return;
  var rows = form.querySelectorAll('tbody tr'), all = document.getElementById('rt-all');
  var calc = function () {
    var classes = 0, kids = 0, money = 0;
    rows.forEach(function (r) {
      var cb = r.querySelector('input[type=checkbox]');
      if (!cb.checked) return;
      var k = +r.dataset.kids, p = r.querySelector('.rt-price'), price = p ? parseFloat(p.value.replace(/[£,]/g, '')) : NaN;
      if (!p) { var txt = r.cells[5].textContent.replace(/[£,\s]/g, ''); price = parseFloat(txt); }
      classes++; kids += k; if (!isNaN(price)) money += k * price;
    });
    document.getElementById('rt-classes').textContent = classes;
    document.getElementById('rt-kids').textContent = kids;
    var m = document.getElementById('rt-money');
    if (m) m.textContent = '£' + money.toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  };
  form.addEventListener('input', calc);
  form.addEventListener('change', calc);
  if (all) all.addEventListener('change', function () { rows.forEach(function (r) { r.querySelector('input[type=checkbox]').checked = all.checked; }); calc(); });
  calc();
})();
// Bulk payments: work out what each ticked invoice will get, and keep the totals and confirm message right.
(function () {
  var form = document.getElementById('bulk-form');
  if (!form) return;
  var rule = document.getElementById('bp-rule'), inst = document.getElementById('bp-inst'), fixed = document.getElementById('bp-fixed');
  var rows = form.querySelectorAll('tbody tr'), all = document.getElementById('bp-all');
  var fmt = function (n) { return '£' + n.toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
  var amountFor = function (total, owed) {
    var a = rule.value === 'split' ? Math.round(total / Math.max(1, +inst.value || 1) * 100) / 100
      : rule.value === 'fixed' ? parseFloat((fixed.value || '').replace(/[£,]/g, '')) || 0 : owed;
    if (owed - a < 1) a = owed;
    return Math.min(a, owed);
  };
  var calc = function () {
    document.getElementById('bp-inst-wrap').hidden = rule.value !== 'split';
    document.getElementById('bp-fixed-wrap').hidden = rule.value !== 'fixed';
    var n = 0, sum = 0, ticked = 0;
    rows.forEach(function (r) {
      var cb = r.querySelector('input[type=checkbox]'), cell = r.querySelector('.bp-amt');
      var a = amountFor(+r.dataset.total, +r.dataset.owed);
      cell.textContent = cb.checked ? fmt(a) : '—';
      if (cb.checked) { ticked++; if (a > 0) { n++; sum += a; } }
    });
    document.getElementById('bp-count').textContent = ticked;
    document.getElementById('bp-total').textContent = fmt(sum);
    if (all) all.checked = ticked === rows.length;
    form.dataset.confirm = 'Record ' + fmt(sum) + ' across ' + n + ' invoices?';
  };
  var goBtn = document.getElementById('bp-go');
  if (goBtn) goBtn.addEventListener('click', calc);
  var failBtn = document.getElementById('bp-fail');
  if (failBtn) failBtn.addEventListener('click', function () {
    var n = form.querySelectorAll('tbody input[type=checkbox]:checked').length;
    form.dataset.confirm = 'Record ' + n + ' ticked invoice' + (n === 1 ? '' : 's') + ' as failed Direct Debits and create chase tasks?';
  });
  form.addEventListener('input', calc);
  form.addEventListener('change', calc);
  if (all) all.addEventListener('change', function () { rows.forEach(function (r) { r.querySelector('input[type=checkbox]').checked = all.checked; }); calc(); });
  calc();
})();
// Families / Children lists: tick boxes and the "with ticked…" bar.
(function () {
  var form = document.getElementById('pick-form');
  if (!form) return;
  var bar = form.querySelector('.pick-bar'), count = document.getElementById('pick-count');
  var action = document.getElementById('pick-action'), pageBox = document.getElementById('pick-page');
  var allMatching = document.getElementById('pick-all-matching');
  var rows = form.querySelectorAll('.pick-row');
  var noun = form.dataset.noun || 'records', total = +form.dataset.total || 0;
  var one = noun === 'children' ? 'child' : 'family';
  var picked = function () { return form.querySelectorAll('.pick-row:checked').length; };
  var howMany = function () { return allMatching && allMatching.checked ? total : picked(); };
  var sync = function () {
    var n = picked(), all = allMatching && allMatching.checked;
    rows.forEach(function (r) { r.closest('tr').classList.toggle('picked', r.checked || all); });
    bar.classList.toggle('on', n > 0 || all);
    count.textContent = all ? 'All ' + total.toLocaleString() + ' matching ' + noun
      : n ? n + ' ' + (n === 1 ? one : noun) + ' ticked' : 'Tick ' + noun + ' to change several at once';
    if (pageBox) pageBox.checked = n > 0 && n === rows.length;
    form.querySelectorAll('.pick-field').forEach(function (el) {
      var f = el.dataset.for, show = el.dataset.show;
      el.hidden = show ? !(n > 0 && n === rows.length) && !(allMatching && allMatching.checked) : f.split(' ').indexOf(action.value) < 0;
    });
  };
  if (pageBox) pageBox.addEventListener('change', function () { rows.forEach(function (r) { r.checked = pageBox.checked; }); if (!pageBox.checked && allMatching) allMatching.checked = false; sync(); });
  form.addEventListener('change', sync);
  // Work out the confirm message before the generic confirm handler runs.
  form.addEventListener('submit', function (ev) {
    var n = howMany(), a = action.value;
    if (!n) { ev.preventDefault(); ev.stopImmediatePropagation(); window.alert('Tick at least one ' + one + ' first.'); return; }
    if (!a) { ev.preventDefault(); ev.stopImmediatePropagation(); action.focus(); return; }
    var what = { note: 'Add this note to', status: 'Change the status of', tag_add: 'Add the tag to', tag_remove: 'Remove the tag from' }[a];
    form.dataset.confirm = what ? what + ' ' + n.toLocaleString() + ' ' + (n === 1 ? one : noun) + '?' : '';
  }, true);
  // Delete permanently: a pop-up where you must type DELETE before anything is sent.
  form.addEventListener('submit', function (ev) {
    if (action.value !== 'delete' || form.dataset.deleteOk === '1') return;
    ev.preventDefault(); ev.stopImmediatePropagation();
    var n = picked();
    if (allMatching && allMatching.checked) { window.alert('Delete only works on families you tick one by one.'); return; }
    var names = [];
    form.querySelectorAll('.pick-row:checked').forEach(function (r) { var a = r.closest('tr').querySelector('a'); if (a) names.push(a.textContent.trim()); });
    var back = document.createElement('div'); back.className = 'modal-back';
    var box = document.createElement('div'); box.className = 'modal-box'; box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'true');
    var h = document.createElement('h2'); h.textContent = 'Permanently delete ' + n + ' ' + (n === 1 ? one : noun) + '?';
    var p = document.createElement('p'); p.textContent = 'This removes them, their children, class places, unpaid invoices, notes, tasks, tags, calls and camp bookings. It can\'t be undone. Families with payments or credit recorded are skipped.';
    var ul = document.createElement('ul'); ul.className = 'small';
    names.slice(0, 12).forEach(function (t) { var li = document.createElement('li'); li.textContent = t; ul.appendChild(li); });
    if (names.length > 12) { var more = document.createElement('li'); more.textContent = 'and ' + (names.length - 12) + ' more'; ul.appendChild(more); }
    var lab = document.createElement('label'); lab.textContent = 'Type DELETE to confirm';
    var inp = document.createElement('input'); inp.autocomplete = 'off'; inp.spellcheck = false; lab.appendChild(inp);
    var row = document.createElement('div'); row.className = 'row actions';
    var go = document.createElement('button'); go.type = 'button'; go.className = 'danger'; go.textContent = 'Delete permanently'; go.disabled = true;
    var no = document.createElement('button'); no.type = 'button'; no.textContent = 'Cancel';
    row.appendChild(go); row.appendChild(no);
    [h, p, ul, lab, row].forEach(function (el) { box.appendChild(el); });
    back.appendChild(box); document.body.appendChild(back); inp.focus();
    var close = function () { back.remove(); document.removeEventListener('keydown', esc); };
    var esc = function (e) { if (e.key === 'Escape') close(); };
    document.addEventListener('keydown', esc);
    back.addEventListener('click', function (e) { if (e.target === back) close(); });
    no.addEventListener('click', close);
    inp.addEventListener('input', function () { go.disabled = inp.value !== 'DELETE'; });
    inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); if (!go.disabled) go.click(); } });
    go.addEventListener('click', function () {
      if (inp.value !== 'DELETE') return;
      var c = form.querySelector('input[name=confirm_delete]'); if (c) c.value = 'DELETE';
      form.dataset.deleteOk = '1'; form.dataset.confirm = '';
      go.disabled = true; go.textContent = 'Deleting…';
      HTMLFormElement.prototype.submit.call(form);
    });
  }, true);

sync();
})();
// Enrolling in a class: show the class price, suggest a part-term price, and let staff type the invoice amount.
document.querySelectorAll('.enrol-amount').forEach(function (amt) {
  var form = amt.form, sel = form && form.querySelector('select[name=programme_id]'), hint = form && form.querySelector('.enrol-hint');
  if (!sel || !hint) return;
  var fmt = function (n) { return '£' + n.toFixed(2); };
  var sync = function () {
    var o = sel.options[sel.selectedIndex];
    var price = o && o.dataset.price ? parseFloat(o.dataset.price) : NaN;
    var left = o && o.dataset.left !== '' ? +o.dataset.left : NaN, total = o && o.dataset.total !== '' ? +o.dataset.total : NaN;
    amt.placeholder = isNaN(price) ? 'No class price set — type the amount' : fmt(price) + ' (class price)';
    hint.textContent = 'Leave blank to charge the class price. ';
    if (!isNaN(price) && total > 0 && left < total) {
      var pro = Math.min(price, Math.ceil(price * left / total / 5) * 5); // rounded up to the nearest £5
      hint.textContent = left + ' of ' + total + ' sessions left this term — part-term price ' + fmt(pro) + ' (rounded up to the nearest £5). ';
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'small'; b.textContent = 'Use ' + fmt(pro);
      b.addEventListener('click', function () { amt.value = pro.toFixed(2); });
      hint.appendChild(b);
    }
  };
  sel.addEventListener('change', sync);
  sync();
});

// Sales form: fill the invoice from the class price, keep "paid today" in step with the payment choice, show what's owing.
(function () {
  var f = document.querySelector('.sale-form');
  if (!f) return;
  var cls = f.querySelector('.sale-class'), tot = f.querySelector('.sale-total'), paid = f.querySelector('.sale-paid'), out = f.querySelector('.sale-owing');
  function num(v) { v = parseFloat(String(v || '').replace(/[£,\s]/g, '')); return isNaN(v) ? 0 : v; }
  function pay() { var r = f.querySelector('input[name=payment]:checked'); return r ? r.value : ''; }
  function upd() {
    if (!out || !tot || !paid) return;
    var t = num(tot.value), p = num(paid.value);
    if (pay() === 'full' && !paid.value) p = t;
    var o = Math.max(0, t - p);
    out.textContent = t ? (o > 0 ? '£' + o.toFixed(2) + ' still to pay' : 'Paid in full') : '';
  }
  if (cls && tot) cls.addEventListener('change', function () {
    var o = cls.options[cls.selectedIndex];
    if (o && o.dataset.price && !tot.value) tot.value = o.dataset.price;
    upd();
  });
  f.addEventListener('input', upd);
  f.addEventListener('change', function (e) {
    if (e.target.name === 'payment' && tot && paid) {
      if (e.target.value === 'full' && tot.value) paid.value = tot.value;
      if ((e.target.value === 'link' || e.target.value === 'cash' || e.target.value === 'none') && paid.value && num(paid.value) >= num(tot.value)) paid.value = '';
    }
    upd();
  });
  upd();
})();

// Sales form: second class (2 Nov 2026) — fill its invoice from the class price and show what's owing.
(function () {
  var f = document.querySelector('.sale-form');
  if (!f) return;
  var cls = f.querySelector('.sale-class2'), tot = f.querySelector('.sale-total2'), paid = f.querySelector('.sale-paid2'), out = f.querySelector('.sale-owing2');
  if (!cls || !tot || !paid) return;
  function num(v) { v = parseFloat(String(v || '').replace(/[£,\s]/g, '')); return isNaN(v) ? 0 : v; }
  function pay() { var r = f.querySelector('input[name=payment]:checked'); return r ? r.value : ''; }
  function upd() {
    var t = num(tot.value), p = num(paid.value);
    if (pay() === 'full' && !paid.value) p = t;
    var o = Math.max(0, t - p);
    if (out) out.textContent = cls.value && t ? 'Second class: ' + (o > 0 ? '£' + o.toFixed(2) + ' still to pay' : 'paid in full') : '';
  }
  cls.addEventListener('change', function () {
    var o = cls.options[cls.selectedIndex];
    if (o && o.dataset.price && !tot.value) tot.value = o.dataset.price;
    if (pay() === 'full' && tot.value && !paid.value) paid.value = tot.value;
    upd();
  });
  f.addEventListener('input', upd);
  f.addEventListener('change', function (e) {
    if (e.target.name === 'payment') {
      if (e.target.value === 'full' && tot.value) paid.value = tot.value;
      if ((e.target.value === 'link' || e.target.value === 'cash' || e.target.value === 'none') && paid.value && num(paid.value) >= num(tot.value)) paid.value = '';
    }
    upd();
  });
})();

// Copy buttons: <button data-copy="#textarea-id">
document.querySelectorAll('[data-copy]').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var el = document.querySelector(btn.getAttribute('data-copy'));
    if (!el) return;
    el.select();
    var done = function () { var t = btn.textContent; btn.textContent = 'Copied'; setTimeout(function () { btn.textContent = t; }, 1500); };
    if (navigator.clipboard) { navigator.clipboard.writeText(el.value).then(done, function () { document.execCommand('copy'); done(); }); } else { document.execCommand('copy'); done(); }
  });
});

// Dashboard panels: show the first 5 lines, with "Show all" to open the rest.
document.querySelectorAll('.dash-panel').forEach(function (panel) {
  var items = Array.prototype.slice.call(panel.querySelectorAll(':scope > table.list > tbody > tr, :scope > table.list > tr, :scope > .task'))
    .filter(function (el) { return !el.querySelector('th'); });
  if (items.length <= 5) return;
  items.slice(5).forEach(function (el) { el.classList.add('dash-hidden'); });
  var total = parseInt(panel.getAttribute('data-total') || '0', 10);
  var btn = document.createElement('button');
  btn.type = 'button';
  btn.className = 'link small dash-more';
  var label = 'Show all ' + items.length + (total > items.length ? ' of ' + total : '');
  btn.textContent = label;
  btn.addEventListener('click', function () {
    var open = btn.getAttribute('data-open') === '1';
    items.slice(5).forEach(function (el) { el.classList.toggle('dash-hidden', open); });
    btn.setAttribute('data-open', open ? '0' : '1');
    btn.textContent = open ? label : 'Show fewer';
  });
  var last = items[items.length - 1];
  var anchor = last.tagName === 'TR' ? last.closest('table') : last;
  anchor.parentNode.insertBefore(btn, anchor.nextSibling);
});

/* Camp CRM copy: runs each step in batches */
document.querySelectorAll('form[data-camp-sync]').forEach(function (form) {
  form.addEventListener('submit', async function (ev) {
    ev.preventDefault();
    var btn = form.querySelector('button');
    btn.disabled = true;
    var steps = Array.prototype.slice.call(form.querySelectorAll('[data-step]'));
    for (var i = 0; i < steps.length; i++) {
      var li = steps[i], step = li.getAttribute('data-step'), status = li.querySelector('[data-status]'), offset = 0, rounds = 0;
      status.textContent = '… working';
      while (true) {
        var fd = new FormData(form);
        fd.set('step', step);
        fd.set('offset', String(offset));
        var res, data;
        try {
          res = await fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin' });
          data = await res.json();
        } catch (e) {
          data = { ok: false, error: 'network or server error' };
        }
        if (!data.ok) { status.textContent = ' ✗ ' + (data.error || 'failed'); btn.disabled = false; return; }
        rounds++;
        if (data.done) { status.textContent = ' ✓ done' + (data.note ? ' (' + data.note + ')' : ''); break; }
        offset = data.next;
        status.textContent = ' … ' + offset + ' so far' + (data.note ? ' (' + data.note + ')' : '');
      }
    }
    btn.disabled = false;
    btn.textContent = 'Done. Reload to see the totals';
  });
});

/* Camp booking grid: full-week / every-day ticks, add-ons tick the day, running total */
document.querySelectorAll('form[data-camp-book]').forEach(function (form) {
  var r = JSON.parse(form.getAttribute('data-rates') || '{}');
  function gbp(n) { return '£' + n.toFixed(2); }
  function boxes(t, kind) { return Array.prototype.slice.call(t.querySelectorAll('input[data-kind="' + kind + '"]')); }
  function sync(t) {
    ['day', 'am', 'pm'].forEach(function (k) {
      var all = t.querySelector('input[data-all="' + k + '"]'), bs = boxes(t, k);
      if (all) all.checked = bs.length > 0 && bs.every(function (b) { return b.checked; });
    });
  }
  function total() {
    var card = 0, cash = 0, lines = [];
    form.querySelectorAll('.camp-child').forEach(function (sec) {
      var member = sec.getAttribute('data-member') === '1', cCard = 0, cCash = 0, n = 0, weeks = 0;
      sec.querySelectorAll('table.camp-week').forEach(function (t) {
        var picked = boxes(t, 'day').filter(function (b) { return b.checked; });
        if (!picked.length) return;
        var full = picked.length + t.querySelectorAll('[data-booked]').length >= 5;
        if (full) weeks++;
        picked.forEach(function (b) {
          var d = b.getAttribute('data-day');
          var am = t.querySelector('input[data-kind="am"][data-day="' + d + '"]'), pm = t.querySelector('input[data-kind="pm"][data-day="' + d + '"]');
          var extra = (am && am.checked ? r.am : 0) + (pm && pm.checked ? r.pm : 0);
          var dCard = full ? r.week / 5 : (member ? r.member : r.card), dCash = full ? r.week / 5 : (member ? (r.member_cash || r.member) : r.cash);
          cCard += dCard + extra; cCash += dCash + extra; n++;
        });
      });
      if (n) lines.push(sec.getAttribute('data-name') + ': ' + n + ' day' + (n === 1 ? '' : 's') + (weeks ? ' (' + weeks + ' full week' + (weeks === 1 ? '' : 's') + ')' : '') + ' · ' + gbp(cCard) + (cCash < cCard - 0.004 ? ' / ' + gbp(cCash) + ' cash' : ''));
      card += cCard; cash += cCash;
    });
    form.querySelector('[data-total-lines]').textContent = lines.join('  ·  ');
    form.querySelector('[data-total-card]').textContent = gbp(card);
    form.querySelector('[data-total-cash]').textContent = gbp(cash);
  }
  form.addEventListener('change', function (ev) {
    var el = ev.target, t = el.closest('table.camp-week');
    if (!t) return;
    var all = el.getAttribute('data-all');
    if (all) {
      boxes(t, all).forEach(function (b) { b.checked = el.checked; });
      if (all !== 'day' && el.checked) boxes(t, 'day').forEach(function (b) { if (t.querySelector('input[data-kind="' + all + '"][data-day="' + b.getAttribute('data-day') + '"]')) b.checked = true; });
      if (all === 'day' && !el.checked) ['am', 'pm'].forEach(function (k) { boxes(t, k).forEach(function (b) { b.checked = false; }); });
    } else {
      var d = el.getAttribute('data-day'), kind = el.getAttribute('data-kind');
      if (kind !== 'day' && el.checked) { var day = t.querySelector('input[data-kind="day"][data-day="' + d + '"]'); if (day) day.checked = true; }
      if (kind === 'day' && !el.checked) t.querySelectorAll('input[data-day="' + d + '"]').forEach(function (b) { b.checked = false; });
    }
    sync(t);
    total();
  });
  total();
});

/* Camp account: live subtotal of the ticked days for the chosen payment method */
document.querySelectorAll('form[data-camp-pay]').forEach(function (form) {
  var sel = form.querySelector('select[name="method"]');
  function gbp(n) { return '£' + n.toFixed(2); }
  function q(s) { return form.querySelector(s); }
  function update() {
    var cash = sel && sel.value === 'cash', n = 0, price = 0, paid = 0, due = 0;
    form.querySelectorAll('input[name="booking[]"]').forEach(function (b) {
      if (!b.checked) return;
      var p = parseFloat(b.getAttribute(cash ? 'data-price-cash' : 'data-price')) || 0, pd = parseFloat(b.getAttribute('data-paid')) || 0;
      n++; price += p; paid += pd; due += Math.max(0, p - pd);
    });
    q('[data-st-count]').textContent = n + ' day' + (n === 1 ? '' : 's') + ' ticked';
    q('[data-st-price]').textContent = gbp(price);
    q('[data-st-paid]').textContent = paid > 0 ? '−' + gbp(paid) : gbp(0);
    q('[data-st-due]').textContent = gbp(due);
    q('[data-st-how]').textContent = sel ? '(' + sel.options[sel.selectedIndex].text.replace(/\s*\(.*\)$/, '') + ')' : '';
    var btn = q('[data-st-button]');
    if (btn) btn.textContent = n ? 'Record ' + gbp(due) + ' payment' : 'Record payment';
  }
  form.addEventListener('change', update);
  update();
});

// Family page: tabs (Comms record, Classes, Camps, Invoices, Credit, Kit). Without JS every section shows.
(function () {
  var nav = document.querySelector('.fam-tabs');
  if (!nav) return;
  var links = nav.querySelectorAll('a[data-tab]'), panels = document.querySelectorAll('.tab-panel');
  var show = function (t, keep) {
    var found = false;
    panels.forEach(function (p) { if (p.dataset.tab === t) found = true; });
    if (!found) return false;
    panels.forEach(function (p) { p.hidden = p.dataset.tab !== t; });
    links.forEach(function (a) { a.classList.toggle('active', a.dataset.tab === t); });
    if (keep) history.replaceState(null, '', '#' + t);
    return true;
  };
  links.forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); show(a.dataset.tab, true); }); });
  if (!show(location.hash.slice(1), false)) show('comms', false);
})();

// Date of birth boxes: type or paste a date (e.g. 08/05/2018, 8.5.18, 8 May 2018) or pick it from the calendar.
// The real date field stays hidden and is what gets saved, so nothing changes on the server.
(function () {
  var months = {jan:1,feb:2,mar:3,apr:4,may:5,jun:6,jul:7,aug:8,sep:9,sept:9,oct:10,nov:11,dec:12};
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };
  var yy = new Date().getFullYear() % 100;
  var fullYear = function (y) { y = parseInt(y, 10); return y < 100 ? (y <= yy ? 2000 + y : 1900 + y) : y; };
  var valid = function (y, m, d) { var dt = new Date(y, m - 1, d); return dt.getFullYear() === y && dt.getMonth() === m - 1 && dt.getDate() === d; };
  function parse(s) {
    s = (s || '').trim().toLowerCase().replace(/(\d)(st|nd|rd|th)\b/g, '$1').replace(/,/g, ' ');
    var m, y, mo, d;
    if ((m = s.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/))) { y = +m[1]; mo = +m[2]; d = +m[3]; }
    else if ((m = s.match(/^(\d{1,2})[-\/. ](\d{1,2})[-\/. ](\d{2}|\d{4})$/))) { d = +m[1]; mo = +m[2]; y = fullYear(m[3]); }
    else if ((m = s.match(/^(\d{1,2})\s*([a-z]{3,9})\s*(\d{2}|\d{4})$/)) && months[m[2].slice(0, 4)] || (m && months[m[2].slice(0, 3)])) { d = +m[1]; mo = months[m[2].slice(0, 4)] || months[m[2].slice(0, 3)]; y = fullYear(m[3]); }
    else if ((m = s.match(/^(\d{2})(\d{2})(\d{4})$/))) { d = +m[1]; mo = +m[2]; y = +m[3]; }
    else { return null; }
    return valid(y, mo, d) ? y + '-' + pad(mo) + '-' + pad(d) : null;
  }
  var uk = function (iso) { var p = (iso || '').split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : ''; };
  document.querySelectorAll('input[type=date][name=date_of_birth]').forEach(function (real) {
    if (real.dataset.dobDone) return;
    real.dataset.dobDone = '1';
    var wrap = document.createElement('span'); wrap.className = 'dob-field';
    var text = document.createElement('input'); text.type = 'text'; text.className = 'dob-text';
    text.placeholder = 'dd/mm/yyyy'; text.autocomplete = 'off'; text.value = uk(real.value);
    text.setAttribute('aria-label', real.getAttribute('aria-label') || 'Date of birth');
    if (real.required) { text.required = true; real.required = false; }
    var btn = document.createElement('button'); btn.type = 'button'; btn.className = 'dob-cal'; btn.title = 'Pick from the calendar'; btn.setAttribute('aria-label', 'Pick from the calendar'); btn.textContent = '\uD83D\uDCC5';
    real.parentNode.insertBefore(wrap, real);
    wrap.appendChild(text); wrap.appendChild(btn); wrap.appendChild(real);
    real.classList.add('dob-real'); real.tabIndex = -1;
    var sync = function () {
      var v = text.value.trim();
      if (v === '') { real.value = ''; text.setCustomValidity(''); return; }
      var iso = parse(v);
      if (iso) { real.value = iso; text.setCustomValidity(''); }
      else { text.setCustomValidity('Enter the date like 08/05/2018'); }
    };
    text.addEventListener('input', sync);
    text.addEventListener('paste', function () { setTimeout(function () { sync(); if (real.value) text.value = uk(real.value); }, 0); });
    text.addEventListener('blur', function () { sync(); if (real.value && !text.validationMessage) text.value = uk(real.value); });
    btn.addEventListener('click', function () {
      sync();
      try { real.showPicker(); } catch (e) { real.focus(); real.click(); }
    });
    real.addEventListener('change', function () { text.value = uk(real.value); text.setCustomValidity(''); });
  });
})();
// Filters that apply as soon as they're changed: <select data-autosubmit>
document.querySelectorAll('select[data-autosubmit]').forEach(function (s) { s.addEventListener('change', function () { if (s.form) s.form.submit(); }); });
// Process sale: build the WhatsApp activation message from the form, show/hide payment fields, list what's still missing.
(function () {
  var f = document.getElementById('ps-form');
  if (!f) return;
  var out = document.getElementById('ps-activation'), miss = document.getElementById('ps-missing'), manual = false;
  var $ = function (n) { return f.querySelector('[name="' + n + '"]'); };
  var num = function (v) { v = parseFloat(String(v || '').replace(/[£,\s]/g, '')); return isNaN(v) ? 0 : v; };
  var money = function (n) { return '£' + n.toFixed(2); };
  var dmy = function (iso) { if (!iso) return ''; var p = iso.split('-'); return p[2] + '/' + p[1] + '/' + p[0]; };
  var act = function () { var r = f.querySelector('input[name=pay_action]:checked'); return r ? r.value : 'none'; };
  var val = function (n) { var el = $(n); return el ? el.value.trim() : ''; };
  function build() {
    var a = act();
    f.querySelectorAll('.ps-paid').forEach(function (el) { el.hidden = a !== 'paid'; });
    f.querySelectorAll('.ps-sched').forEach(function (el) { el.hidden = a !== 'scheduled'; });
    var noDd = $('no_dd') && $('no_dd').checked, ddOn = $('dd_on') && $('dd_on').checked && !noDd;
    // What's still to do
    var todo = [];
    if (!val('status')) todo.push('status');
    if (!val('tag')) todo.push('tag');
    if (!val('dd_proof') && !noDd) todo.push('Direct Debit proof');
    if (!val('pay_proof') && a !== 'none') todo.push('payment proof');
    f.querySelectorAll('.ps-tick input').forEach(function (c) { if (!c.checked) todo.push(c.parentElement.textContent.trim()); });
    if (miss) miss.textContent = todo.length ? 'Not done yet (each becomes a task for you, due in 48 hours): ' + todo.join(' · ') : 'Everything is done.';
    if (manual || !out) return;
    var L = ['💛❤️ *CONGRATULATIONS!* - You have activated your membership with Catalan Soccer! Here is all the details you need to know:', ''];
    f.querySelectorAll('input[name="places[]"]:checked').forEach(function (c) {
      var d = c.dataset;
      L.push('*CLASS INFORMATION - ' + d.when + '*', '*' + d.child + '*', 'Dates Included: ' + d.dates);
      if (d.cls) L.push('*Class: ' + d.cls + '*');
      L.push('');
    });
    var inv = $('invoice_id'), o = inv ? inv.options[inv.selectedIndex] : null;
    var total = o ? num(o.dataset.total) : 0, paid = o ? num(o.dataset.paid) : 0;
    if (a === 'paid') paid = Math.min(total || Infinity, paid + num(val('pay_amount')));
    var owed = Math.max(0, total - paid), due = 'n/a';
    if (owed > 0.004) due = a === 'scheduled' && val('sched_on') ? dmy(val('sched_on')) + ' (card payment)' : (val('owed_due') || 'tbc');
    L.push('*PAYMENT INFORMATION*', 'Payment Received: ' + money(paid), 'Outstanding Balance: ' + money(owed), 'Outstanding Balance Due: ' + due, '');
    L.push('*AUTO-RENEWAL INFORMATION*', 'Opt out Deadline *(via EMAIL ONLY):* ' + dmy(val('optout_on')), 'Opt out via inbox@catalansoccer.com',
      'Payment Amount: ' + val('renew_amount'), 'Payment Date: ' + dmy(val('renew_on')), 'Dates included: ' + val('renew_dates'));
    if (ddOn || ($('dd_on') && $('dd_on').disabled && !noDd)) {
      L.push('Your Direct Debit is now *ACTIVE*.',
        'Cancellation of your direct debit may result in charges and the loss of your child\'s place on renewal. For support with renewals, fees and more information on your direct debit please email inbox@catalansoccer.com.');
    }
    L.push('', '📆 Here is our Catalan Calendar! https://www.catalansoccer.com/documents/catalan-calendar-2026.pdf',
      '🗣️ Review our Billing & Compliance Process in the Document above!',
      '⚽ Review our Training Allowances Policy here: https://www.catalansoccer.com/documents/catalan-training-allowances.pdf',
      '📚Check out our Curriculum Below with everything your Catalan Baller will experience this term!');
    out.value = L.join('\n');
  }
  if (out) out.addEventListener('input', function () { manual = true; });
  f.addEventListener('input', function (e) { if (e.target !== out) build(); });
  f.addEventListener('change', function (e) { if (e.target !== out) build(); });
  var rb = document.getElementById('ps-rebuild');
  if (rb) rb.addEventListener('click', function () { manual = false; build(); });
  // Keep the opt-out deadline a week before the renewal payment date unless it's been changed by hand
  var ro = $('renew_on'), oo = $('optout_on');
  if (ro && oo) ro.addEventListener('change', function () {
    if (!ro.value || oo.dataset.touched) return;
    var d = new Date(ro.value + 'T12:00:00'); d.setDate(d.getDate() - 7);
    oo.value = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    build();
  });
  if (oo) oo.addEventListener('input', function () { oo.dataset.touched = '1'; });
  f.addEventListener('submit', function (ev) {
    var t = miss ? miss.textContent : '';
    if (/Not done yet/.test(t) && !window.confirm(t.replace('Not done yet (each becomes a task for you, due in 48 hours): ', 'Still to do:\n') + '\n\nFinalise anyway? A task will be made for each one.')) ev.preventDefault();
  });
  build();
})();
// Log a sale: a new member or trial must have its class; check a 'trial' that looks like a membership.
(function () {
  var f = document.querySelector('.sale-form');
  if (!f) return;
  f.addEventListener('submit', function (ev) {
    var o = f.querySelector('input[name=outcome]:checked'); o = o ? o.value : '';
    var cls = f.querySelector('select[name=programme_id]'), lbl = f.querySelector('input[name=class_label]');
    if ((o === 'converted' || o === 'trial') && cls && !cls.value && !(lbl && lbl.value.trim())) {
      ev.preventDefault(); ev.stopImmediatePropagation();
      window.alert('Pick the class first. A new member or trial can\'t be logged without the class they\'re joining.');
      cls.focus(); return;
    }
    if (o === 'trial') {
      var mem = f.querySelector('select[name=membership]'), tot = f.querySelector('input[name=invoice_total]');
      var ti = f.querySelector('input[name=trial_invoice]');
      if (ti && ti.checked && !(tot && parseFloat(tot.value) > 0)) { ev.preventDefault(); ev.stopImmediatePropagation(); window.alert('You ticked "raise an invoice" for this trial. Put the amount in Invoice total first.'); if (tot) tot.focus(); return; }
      if (!(ti && ti.checked) && ((mem && mem.value) || (tot && parseFloat(tot.value) > 0))) {
        if (!window.confirm('This is set as a TRIAL, but a membership or invoice total is filled in.\n\nOK = log it as a trial anyway.\nCancel = go back and change it to New member.')) { ev.preventDefault(); ev.stopImmediatePropagation(); }
      }
    }
  }, true);
})();
// Buttons that ask before submitting: <button data-confirm-click="Are you sure?">
document.addEventListener('click', function (ev) {
  var b = ev.target.closest && ev.target.closest('[data-confirm-click]');
  if (b && !window.confirm(b.getAttribute('data-confirm-click'))) { ev.preventDefault(); ev.stopPropagation(); }
}, true);
// Text screen (23 Oct 2026): the template list fills the message; character count; flag the preview as out of date.
(function () {
  var sel = document.getElementById('sms-template'), body = document.getElementById('sms-body');
  if (!sel || !body) return;
  var cnt = document.getElementById('sms-count'), prev = document.getElementById('sms-preview');
  var upd = function () { if (cnt) cnt.textContent = body.value.length; };
  var stale = function () { if (prev) prev.classList.add('stale'); };
  sel.addEventListener('change', function () {
    var o = sel.options[sel.selectedIndex];
    body.value = o.getAttribute('data-body') || '';
    if (!body.value) body.focus();
    upd(); stale();
  });
  body.addEventListener('input', function () { upd(); stale(); });
  upd();
})();
// Rota: fill the "who covers" list (people free at that time) when a name's menu is opened.
document.addEventListener('toggle', function (ev) {
  var d = ev.target;
  if (!d.classList || !d.classList.contains('shift') || !d.open) return;
  d.querySelectorAll('select[data-free]').forEach(function (sel) {
    var tpl = document.getElementById(sel.getAttribute('data-free'));
    if (tpl && sel.options.length <= 1) sel.appendChild(tpl.content.cloneNode(true));
  });
}, true);


// Rota: drag and drop names (26 Oct 2026). From the people list onto a class = add; onto a name = they cover that person;
// a name on the grid onto another class = move. Each drop saves and reloads (with an Undo button).
(function () {
  var bench = document.getElementById('rota-bench');
  if (!bench) return;
  var tokenEl = document.querySelector('input[name="_csrf"]');
  var drag = null;
  var filter = bench.querySelector('.bench-filter');
  if (filter) filter.addEventListener('input', function () {
    var q = filter.value.toLowerCase();
    bench.querySelectorAll('.bench-chip').forEach(function (c) { c.hidden = !!q && c.textContent.toLowerCase().indexOf(q) < 0; });
  });
  var clearOver = function () { document.querySelectorAll('.drop-over').forEach(function (x) { x.classList.remove('drop-over'); }); };
  var targetOf = function (ev) {
    if (!ev.target.closest) return null;
    return ev.target.closest('table.rota .who[data-shift]') || ev.target.closest('table.rota .slot-empty') || ev.target.closest('table.rota td[data-date]');
  };
  document.addEventListener('dragstart', function (ev) {
    var el = ev.target.closest && ev.target.closest('.bench-chip, table.rota .who[draggable]');
    if (!el) return;
    drag = el.classList.contains('bench-chip') ? { staff: el.getAttribute('data-staff') } : { shift: el.getAttribute('data-shift'), staff: el.getAttribute('data-staff') };
    ev.dataTransfer.effectAllowed = 'move';
    ev.dataTransfer.setData('text/plain', 'rota');
    el.classList.add('dragging');
  });
  document.addEventListener('dragend', function () {
    document.querySelectorAll('.dragging').forEach(function (x) { x.classList.remove('dragging'); });
    clearOver();
  });
  document.addEventListener('dragover', function (ev) {
    if (!drag) return;
    var t = targetOf(ev);
    if (!t) return;
    ev.preventDefault();
    clearOver();
    t.classList.add('drop-over');
  });
  document.addEventListener('drop', function (ev) {
    if (!drag) return;
    var t = targetOf(ev);
    if (!t) return;
    ev.preventDefault();
    clearOver();
    var d = drag;
    drag = null;
    var p = new URLSearchParams();
    p.append('_csrf', tokenEl ? tokenEl.value : '');
    if (t.classList.contains('who')) {
      if (d.shift && d.shift === t.getAttribute('data-shift')) return;
      if (d.shift && !t.classList.contains('struck')) { // someone already on the grid dropped onto someone else on the grid: swap them over
        p.append('act', 'swap');
        p.append('shift_id', d.shift);
        p.append('target_id', t.getAttribute('data-shift'));
        document.body.classList.add('busy');
        fetch('/rota/drop', { method: 'POST', body: p, credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function () { location.reload(); }, function () { location.reload(); });
        return;
      }
      var who = ((t.querySelector('summary') || t).textContent || '').trim().split(/\s{2,}|\n/)[0];
      var why = window.prompt('Why is ' + who + ' coming off this session?\n1 = Off sick\n2 = On holiday\n3 = Off (other)\n4 = Swap\n5 = On in error (just remove, no record)', '4');
      if (why === null) return;
      p.append('act', 'replace');
      p.append('target_id', t.getAttribute('data-shift'));
      p.append('reason', ({ '1': 'sickness', '2': 'holiday', '3': 'other', '5': 'error' })[why.trim()] || 'swap');
      if (d.shift) p.append('shift_id', d.shift); else p.append('staff_id', d.staff);
    } else {
      var cellEl = t.closest('td[data-date]') || t;
      p.append('act', d.shift ? 'move' : 'add');
      if (d.shift) p.append('shift_id', d.shift); else p.append('staff_id', d.staff);
      if (t.getAttribute('data-role')) p.append('role', t.getAttribute('data-role'));
      p.append('date', cellEl.getAttribute('data-date'));
      p.append('time', cellEl.getAttribute('data-time'));
      p.append('pitch', cellEl.getAttribute('data-pitch') || '');
      p.append('programme_id', cellEl.getAttribute('data-prog') || '');
    }
    document.body.classList.add('busy');
    var back = function () { location.reload(); };
    fetch('/rota/drop', { method: 'POST', body: p, credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(back, back);
  });
})();

// Log a sale: next term's class (10 Nov 2026). Picking this term's class picks its next-term version under "Also sold next term".
(function () {
  var f = document.querySelector('.sale-form');
  if (!f) return;
  function key(t) {
    return String(t || '').replace(/\(upcoming\)/i, ' ')
      .replace(/\(?\s*\b(Jan|Apr|Sept?)\s*[-–]\s*(Mar|Jul|Dec)\s*(\d{4}|\d{2})?\b\s*\)?/ig, ' ')
      .toLowerCase().replace(/\s+/g, ' ').trim();
  }
  function code(k) { var m = k.match(/^([a-z]{1,3}\d+)\s*\./); return m ? m[1] : ''; }
  // This term's class → next term's version (first class, and the second class since 12 Nov 2026)
  function link(clsSel, nxSel, invName) {
    var cls = f.querySelector(clsSel), nx = f.querySelector(nxSel);
    if (!cls || !nx) return;
    var inv = f.querySelector('input[name="' + invName + '"]');
    function fillPrice(o) { if (inv && !inv.value && o && o.dataset.price) inv.value = o.dataset.price; }
    cls.addEventListener('change', function () {
      var o = cls.options[cls.selectedIndex];
      if (!o || !o.value || /\(upcoming\)/i.test(o.textContent)) return;
      var k = key(o.textContent), c = code(k), hit = null, byCode = [];
      for (var i = 0; i < nx.options.length; i++) {
        var n = nx.options[i];
        if (!n.value) continue;
        var nk = key(n.textContent);
        if (nk === k) { hit = n; break; }
        if (c && code(nk) === c) byCode.push(n);
      }
      if (!hit && byCode.length === 1) hit = byCode[0];
      if (!hit) return;
      nx.value = hit.value;
      var d = nx.closest('details.sale-next') || nx.closest('details:not(.sale-second)');
      if (d) d.open = true;
      fillPrice(hit);
    });
    nx.addEventListener('change', function () { fillPrice(nx.options[nx.selectedIndex]); });
  }
  link('.sale-class', '.sale-next-class', 'next_invoice');
  link('.sale-class2', '.sale-next-class2', 'next_invoice2');
})();

// DD preview (10 Nov 2026): links to a folded group open it
(function () {
  function openHash() {
    if (!/^#nc-/.test(location.hash)) return;
    var el = document.getElementById(location.hash.slice(1));
    if (el && el.tagName === 'DETAILS') { el.open = true; el.scrollIntoView({ block: 'start' }); }
  }
  window.addEventListener('hashchange', openHash);
  openHash();
})();

// Family page (16 Nov 2026): links like "see the Emails tab" open that tab
document.addEventListener('click', function (e) {
  var a = e.target.closest && e.target.closest('[data-tab-link]');
  if (!a) return;
  var t = document.querySelector('.fam-tabs a[data-tab="' + a.getAttribute('data-tab-link') + '"]');
  if (t) { e.preventDefault(); t.click(); window.scrollTo(0, 0); }
});


// 18 Nov 2026: "tick all" boxes: <input type="checkbox" data-check-all="selector"> ticks the matching boxes in the same table
document.addEventListener('change', function (ev) {
  var t = ev.target;
  if (!t || !t.matches || !t.matches('[data-check-all]')) { return; }
  var scope = t.closest('table') || t.closest('form') || document;
  scope.querySelectorAll(t.getAttribute('data-check-all')).forEach(function (c) { if (!c.disabled && c !== t) { c.checked = t.checked; } });
});

/* Family status: changing the dropdown without pressing Save is easy to miss (11 Dec 2026). Highlight Save and warn before leaving. */
document.querySelectorAll('[data-status-save]').forEach(function (btn) {
  var form = btn.form, sel = form && form.querySelector('select[name="status"]');
  if (!sel) return;
  var start = sel.value, note = null, dirty = false;
  sel.addEventListener('change', function () {
    dirty = sel.value !== start;
    btn.classList.toggle('unsaved', dirty);
    btn.textContent = dirty ? 'Save change' : 'Save';
    if (dirty && !note) { note = document.createElement('span'); note.className = 'status-unsaved-note'; note.textContent = 'Not saved yet: press Save change'; form.appendChild(note); }
    if (!dirty && note) { note.remove(); note = null; }
  });
  form.addEventListener('submit', function () { dirty = false; });
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
});

// 21 Dec 2026 (Matt): pop-up boxes (Take payment, Change price, etc.) close when you click outside them, press Esc,
// or press the x in the corner, instead of needing a page refresh. A pop-up = an open <details> whose panel floats.
(function () {
  var isPop = function (d) {
    for (var i = 0; i < d.children.length; i++) {
      var c = d.children[i];
      if (c.tagName === 'SUMMARY') continue;
      var p = getComputedStyle(c).position;
      if (p === 'absolute' || p === 'fixed') return c;
    }
    return d.classList.contains('cc-change') ? (d.querySelector('.cc-pop') || d) : null;
  };
  var closeAll = function (except) {
    document.querySelectorAll('details[open]').forEach(function (d) { if (d !== except && !d.contains(except) && isPop(d)) d.open = false; });
  };
  document.addEventListener('toggle', function (e) {
    var d = e.target;
    if (!(d instanceof HTMLDetailsElement) || !d.open) return;
    var panel = isPop(d);
    if (!panel) return;
    closeAll(d); // only one pop-up open at a time
    if (panel !== d && !panel.querySelector(':scope > .pop-x')) {
      var x = document.createElement('button');
      x.type = 'button'; x.className = 'pop-x'; x.setAttribute('aria-label', 'Close'); x.title = 'Close'; x.textContent = '\u00D7';
      x.addEventListener('click', function (ev) { ev.preventDefault(); ev.stopPropagation(); d.open = false; });
      panel.insertBefore(x, panel.firstChild);
    }
  }, true);
  document.addEventListener('click', function (e) {
    document.querySelectorAll('details[open]').forEach(function (d) {
      if (!d.contains(e.target) && isPop(d)) d.open = false;
    });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') document.querySelectorAll('details[open]').forEach(function (d) { if (isPop(d)) d.open = false; });
  });
})();

// 21 Dec 2026: "All their other days" ticks every day in a camp price box
document.addEventListener('change', function (e) {
  var t = e.target;
  if (!t.matches || !t.matches('[data-also-all]')) return;
  var f = t.closest('form');
  if (f) f.querySelectorAll('input[name="also[]"]').forEach(function (c) { c.checked = t.checked; });
});

// 21 Dec 2026: keep pop-up boxes on the screen (the price box near the right edge was going off it)
document.addEventListener('toggle', function (e) {
  var d = e.target;
  if (!(d instanceof HTMLDetailsElement) || !d.open) return;
  var p = null;
  for (var i = 0; i < d.children.length; i++) { var c = d.children[i]; if (c.tagName !== 'SUMMARY' && /absolute|fixed/.test(getComputedStyle(c).position)) { p = c; break; } }
  if (!p) return;
  p.style.transform = '';
  var r = p.getBoundingClientRect(), vw = document.documentElement.clientWidth, dx = 0;
  if (r.right > vw - 8) dx = vw - 8 - r.right;
  if (r.left + dx < 8) dx = 8 - r.left;
  if (dx) p.style.transform = 'translateX(' + Math.round(dx) + 'px)';
}, true);
