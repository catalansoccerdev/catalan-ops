// Ops Mail (13 Nov 2026): templates in the compose box, "Show pictures" in emails.
(() => {
  // Insert a template at the top of the message (above the signature / quoted email)
  const sel = document.getElementById('mx-template');
  const data = document.getElementById('mx-templates');
  const form = document.getElementById('mx-compose');
  if (sel && data && form) {
    let list = [];
    try { list = JSON.parse(data.textContent || '[]'); } catch (e) { list = []; }
    sel.addEventListener('change', () => {
      const t = list.find((x) => String(x.id) === sel.value);
      sel.value = '';
      if (!t) return;
      const fill = (s) => String(s || '')
        .replaceAll('{parent}', form.dataset.parent || 'there')
        .replaceAll('{child}', form.dataset.child || 'your child')
        .replaceAll('{cs}', form.dataset.cs || 'your CS reference number');
      const body = document.getElementById('mx-body');
      const subj = document.getElementById('mx-subject');
      // Use the template's subject on a new email (or replace one an earlier template put there); keep "Re:" subjects
      if (subj && t.subject && (!subj.value.trim() || subj.dataset.mxTpl === subj.value)) {
        subj.value = fill(t.subject);
        subj.dataset.mxTpl = subj.value;
      }
      if (body) {
        const text = fill(t.body).replace(/\s+$/, '');
        const cur = body.value.replace(/^\s+/, '');
        body.value = text + '\n\n' + cur;
        body.focus();
        body.setSelectionRange(text.length, text.length);
      }
    });
  }

  // Show pictures: reload that email's frame with internet images allowed
  document.addEventListener('click', (ev) => {
    const a = ev.target.closest('[data-mx-images]');
    if (!a) return;
    const frame = document.querySelector('[data-mx-frame="' + a.dataset.mxImages + '"]');
    if (!frame) return;
    ev.preventDefault();
    frame.src = '/mail/m/' + a.dataset.mxImages + '/body?img=1';
    a.parentElement.remove();
  });
})();

// Quick actions (13 Nov 2026): tick-all, ticked count, and the folder picker behind the "Move" buttons
(() => {
  document.documentElement.classList.add('mx-hasjs');
  const all = document.querySelector('[data-mx-all]');
  const count = document.querySelector('[data-mx-count]');
  const boxes = () => [...document.querySelectorAll('#mx-bulk input[name="ids[]"]')];
  const recount = () => {
    const n = boxes().filter((b) => b.checked).length;
    if (count) count.textContent = n ? n + ' ticked' : '';
    document.querySelectorAll('#mx-bulk .mx-row').forEach((li) => {
      const b = li.querySelector('input[name="ids[]"]');
      li.classList.toggle('picked', !!(b && b.checked));
    });
  };
  if (all) all.addEventListener('change', () => { boxes().forEach((b) => { b.checked = all.checked; }); recount(); });
  document.addEventListener('change', (ev) => { if (ev.target.matches('#mx-bulk input[name="ids[]"]')) recount(); });

  const pick = document.getElementById('mx-pick');
  if (!pick) return;
  const filter = pick.querySelector('[data-mx-pick-filter]');
  let target = null;
  const close = () => { pick.hidden = true; target = null; };
  document.addEventListener('click', (ev) => {
    const opener = ev.target.closest('[data-mx-open-pick]');
    if (opener) {
      ev.preventDefault();
      if (target === opener && !pick.hidden) { close(); return; }
      target = opener;
      const r = opener.getBoundingClientRect();
      pick.hidden = false;
      const w = pick.offsetWidth;
      pick.style.top = (window.scrollY + r.bottom + 4) + 'px';
      pick.style.left = Math.max(8, Math.min(window.scrollX + r.right - w, window.scrollX + document.documentElement.clientWidth - w - 8)) + 'px';
      filter.value = '';
      pick.querySelectorAll('[data-fid]').forEach((b) => { b.hidden = false; });
      filter.focus();
      return;
    }
    const choice = ev.target.closest('#mx-pick [data-fid]');
    if (choice && target) {
      const form = document.getElementById(target.dataset.form);
      const input = form && form.querySelector('[name="' + target.dataset.input + '"]');
      if (input) {
        input.value = (target.dataset.prefix || '') + choice.dataset.fid;
        close();
        form.submit();
      }
      return;
    }
    if (!ev.target.closest('#mx-pick')) close();
  });
  document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') close(); });
  filter.addEventListener('input', () => {
    const q = filter.value.trim().toLowerCase();
    pick.querySelectorAll('[data-fid]').forEach((b) => { b.hidden = q !== '' && !b.textContent.toLowerCase().includes(q); });
  });
  filter.addEventListener('keydown', (ev) => {
    if (ev.key === 'Enter') {
      ev.preventDefault();
      const first = [...pick.querySelectorAll('[data-fid]')].find((b) => !b.hidden);
      if (first) first.click();
    }
  });
})();

// Customer search in the To / Cc / Bcc boxes (13 Nov 2026): type a name, email, child's name or CS number
(() => {
  const form = document.getElementById('mx-compose');
  if (!form) return;
  const famInput = form.querySelector('input[name="family_id"]');
  const box = document.createElement('div');
  box.className = 'mx-ac';
  box.hidden = true;
  document.body.appendChild(box);
  let field = null;
  let items = [];
  let active = -1;
  let timer = null;
  let seq = 0;
  const token = (v) => { const i = v.lastIndexOf(','); return [i < 0 ? '' : v.slice(0, i + 1), v.slice(i + 1).trim()]; };
  const hide = () => { box.hidden = true; items = []; active = -1; };
  const place = () => {
    const r = field.getBoundingClientRect();
    box.style.top = (window.scrollY + r.bottom + 2) + 'px';
    box.style.left = (window.scrollX + r.left) + 'px';
    box.style.width = Math.max(280, r.width) + 'px';
  };
  const draw = () => {
    box.textContent = '';
    items.forEach((it, i) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'mx-ac-item' + (i === active ? ' on' : '');
      const top = document.createElement('span');
      top.className = 'mx-ac-name';
      top.textContent = it.name + (it.cs ? '  ·  ' + it.cs : '');
      const sub = document.createElement('span');
      sub.className = 'mx-ac-sub';
      sub.textContent = it.email + (it.kids ? '  ·  ' + it.kids : '');
      b.append(top, sub);
      b.addEventListener('mousedown', (ev) => { ev.preventDefault(); choose(i); });
      box.appendChild(b);
    });
    if (!items.length) {
      const p = document.createElement('div');
      p.className = 'mx-ac-none';
      p.textContent = 'No customer found with an email address';
      box.appendChild(p);
    }
    place();
    box.hidden = false;
  };
  const choose = (i) => {
    const it = items[i];
    if (!it || !field) return;
    const [before] = token(field.value);
    const name = it.name.replace(/[",<>]/g, '');
    field.value = (before ? before + ' ' : '') + (name ? name + ' <' + it.email + '>' : it.email) + ', ';
    // Link the email to this customer (notes, templates) if it isn't linked yet
    if (famInput && (!famInput.value || famInput.value === '0')) {
      famInput.value = String(it.family_id);
      form.dataset.parent = it.parent || 'there';
      form.dataset.child = it.child || 'your child';
      form.dataset.cs = it.cs || '';
    }
    hide();
    field.focus();
  };
  const search = async () => {
    const [, q] = token(field.value);
    if (q.length < 2 || q.includes('<')) { hide(); return; }
    const mine = ++seq;
    try {
      const res = await fetch('/mail/lookup?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
      const data = await res.json();
      if (mine !== seq) return;
      items = Array.isArray(data) ? data : [];
      active = items.length ? 0 : -1;
      draw();
    } catch (e) { hide(); }
  };
  form.querySelectorAll('input[name="to"], input[name="cc"], input[name="bcc"]').forEach((inp) => {
    inp.setAttribute('autocomplete', 'off');
    inp.addEventListener('input', () => { field = inp; clearTimeout(timer); timer = setTimeout(search, 200); });
    inp.addEventListener('keydown', (ev) => {
      if (box.hidden || field !== inp) return;
      if (ev.key === 'ArrowDown' && items.length) { ev.preventDefault(); active = (active + 1) % items.length; draw(); }
      else if (ev.key === 'ArrowUp' && items.length) { ev.preventDefault(); active = (active - 1 + items.length) % items.length; draw(); }
      else if ((ev.key === 'Enter' || ev.key === 'Tab') && active >= 0 && items.length) { ev.preventDefault(); choose(active); }
      else if (ev.key === 'Escape') { hide(); }
    });
    inp.addEventListener('blur', () => setTimeout(hide, 150));
  });
  window.addEventListener('resize', () => { if (!box.hidden && field) place(); });
})();
