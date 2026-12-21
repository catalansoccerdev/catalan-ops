// Session list: tick boxes and the "with ticked…" bar (publish, unpublish, move, ages, delete).
(function () {
  'use strict';
  var form = document.getElementById('sess-pick');
  if (!form) return;
  var bar = form.querySelector('.pick-bar'), count = document.getElementById('sess-pick-count');
  var action = document.getElementById('sess-pick-action'), pageBox = document.getElementById('sess-pick-page');
  var rows = form.querySelectorAll('.sess-row');
  var ticked = function () { return form.querySelectorAll('.sess-row:checked'); };
  var plural = function (n) { return n + ' session' + (n === 1 ? '' : 's'); };

  var sync = function () {
    var n = ticked().length;
    rows.forEach(function (r) { r.closest('tr').classList.toggle('picked', r.checked); });
    bar.classList.toggle('on', n > 0);
    count.textContent = n ? plural(n) + ' ticked' : 'Tick sessions to change several at once';
    if (pageBox) pageBox.checked = n > 0 && n === rows.length;
    form.querySelectorAll('.pick-field').forEach(function (el) {
      el.hidden = (el.dataset.for || '').split(' ').indexOf(action.value) < 0;
    });
  };
  if (pageBox) pageBox.addEventListener('change', function () {
    rows.forEach(function (r) { r.checked = pageBox.checked; });
    sync();
  });
  form.addEventListener('change', sync);

  var closeModal = null;
  var askDelete = function (names) {
    var back = document.createElement('div'); back.className = 'modal-back';
    var box = document.createElement('div'); box.className = 'modal-box';
    box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'true');
    var h = document.createElement('h2'); h.textContent = 'Permanently delete ' + plural(names.length) + '?';
    var p = document.createElement('p'); p.textContent = 'This removes the sessions and all their stages and diagrams. It can\'t be undone. Unpublish instead if you might want them back.';
    var ul = document.createElement('ul');
    names.slice(0, 12).forEach(function (t) { var li = document.createElement('li'); li.textContent = t; ul.appendChild(li); });
    if (names.length > 12) { var li = document.createElement('li'); li.textContent = '…and ' + (names.length - 12) + ' more'; ul.appendChild(li); }
    var lab = document.createElement('label'); lab.textContent = 'Type DELETE to confirm ';
    var inp = document.createElement('input'); inp.autocomplete = 'off'; lab.appendChild(inp);
    var row = document.createElement('div'); row.className = 'actions row';
    var go = document.createElement('button'); go.type = 'button'; go.className = 'danger'; go.textContent = 'Delete ' + plural(names.length); go.disabled = true;
    var no = document.createElement('button'); no.type = 'button'; no.textContent = 'Cancel';
    row.appendChild(go); row.appendChild(no);
    [h, p, ul, lab, row].forEach(function (x) { box.appendChild(x); });
    back.appendChild(box); document.body.appendChild(back);
    closeModal = function () { back.remove(); closeModal = null; };
    inp.addEventListener('input', function () { go.disabled = inp.value.trim() !== 'DELETE'; });
    no.addEventListener('click', function () { closeModal(); });
    back.addEventListener('click', function (e) { if (e.target === back) closeModal(); });
    document.addEventListener('keydown', function esc(e) { if (e.key === 'Escape' && closeModal) { closeModal(); document.removeEventListener('keydown', esc); } });
    go.addEventListener('click', function () {
      form.querySelector('[name=confirm_delete]').value = 'DELETE';
      form.dataset.deleteOk = '1';
      form.submit();
    });
    inp.focus();
  };

  form.addEventListener('submit', function (ev) {
    var list = ticked(), a = action.value;
    if (!list.length) { ev.preventDefault(); window.alert('Tick at least one session first.'); return; }
    if (!a) { ev.preventDefault(); action.focus(); return; }
    if (a === 'topic' && !form.topic_id.value && !form.new_topic.value.trim()) { ev.preventDefault(); form.topic_id.focus(); return; }
    if ((a === 'age_add' || a === 'age_remove') && !form.age_group.value) { ev.preventDefault(); form.age_group.focus(); return; }
    if (a === 'delete' && form.dataset.deleteOk !== '1') {
      ev.preventDefault();
      askDelete(Array.prototype.map.call(list, function (r) { return r.dataset.title || ''; }));
    }
  });
  sync();
})();
