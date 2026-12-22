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
// Ops Mail (22 Dec 2026): "✨ Draft a reply". Ops writes a suggested reply; it goes above the signature and the
// quoted email, staff check it and press Send themselves. Nothing is sent from here.
(() => {
  const box = document.getElementById('mx-ai');
  const form = document.getElementById('mx-compose');
  const body = document.getElementById('mx-body');
  if (!box || !form || !body) return;
  const go = document.getElementById('mx-ai-go');
  const steer = document.getElementById('mx-ai-steer');
  const status = document.getElementById('mx-ai-status');
  const notesBox = document.getElementById('mx-ai-notes');
  const idInput = document.getElementById('mx-ai-id');
  const csrf = form.querySelector('input[name="_csrf"]');
  // What the box starts with (the signature and the quoted email): the draft goes above it
  const tail = body.value.replace(/^\s+/, '');
  let lastDraft = '';
  let busy = false;
  const say = (text, bad) => {
    status.hidden = !text;
    status.textContent = text || '';
    status.classList.toggle('bad', !!bad);
  };
  const typedAbove = () => {
    const v = body.value;
    const head = v.endsWith(tail) ? v.slice(0, v.length - tail.length) : v;
    return head.trim();
  };
  const run = async () => {
    if (busy) return;
    const mine = typedAbove();
    if (mine && mine !== lastDraft.trim() && !window.confirm('Replace what you\'ve written with the draft?')) return;
    busy = true;
    go.disabled = true;
    const started = Date.now();
    say('Writing a draft… this usually takes 10 to 30 seconds.');
    const tick = setInterval(() => say('Writing a draft… ' + Math.round((Date.now() - started) / 1000) + 's'), 1000);
    try {
      const fd = new FormData();
      fd.append('_csrf', csrf ? csrf.value : '');
      fd.append('steer', steer ? steer.value : '');
      const res = await fetch('/mail/m/' + box.dataset.msg + '/draft', { method: 'POST', body: fd, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      let data = null;
      try { data = await res.json(); } catch (e) { data = null; }
      clearInterval(tick);
      if (!data || !data.ok) {
        say((data && data.error) || (res.status === 419 ? 'Your session expired: refresh the page and try again.' : 'The draft didn\'t work. Try again, or write the reply yourself.'), true);
        return;
      }
      lastDraft = data.draft;
      const rest = body.value.endsWith(tail) ? tail : body.value.replace(/^\s+/, '');
      body.value = data.draft + '\n\n' + rest;
      idInput.value = String(data.id || '');
      body.focus();
      body.setSelectionRange(0, 0);
      body.scrollTop = 0;
      say(data.gaps ? 'Draft added. It has ' + data.gaps + ' [gap' + (data.gaps === 1 ? '' : 's') + '] for you to fill in. Check it all before you press Send.'
        : 'Draft added. Check it before you press Send.');
      notesBox.replaceChildren();
      if (data.notes && data.notes.length) {
        const h = document.createElement('b');
        h.textContent = data.practice ? 'Practice draft (test copy):' : 'Things to check:';
        const ul = document.createElement('ul');
        data.notes.forEach((n) => { const li = document.createElement('li'); li.textContent = n; ul.appendChild(li); });
        notesBox.append(h, ul);
        notesBox.hidden = false;
      } else {
        notesBox.hidden = true;
      }
      go.textContent = '↻ Draft again';
    } catch (e) {
      clearInterval(tick);
      say('Couldn\'t reach Ops. Check your connection and try again.', true);
    } finally {
      busy = false;
      go.disabled = false;
    }
  };
  go.addEventListener('click', run);
  if (steer) steer.addEventListener('keydown', (ev) => { if (ev.key === 'Enter') { ev.preventDefault(); run(); } });
  // A draft with [gaps] still in it gets one check before it goes
  form.addEventListener('submit', (ev) => {
    if (!idInput.value) return;
    const head = typedAbove();
    const gaps = head.match(/\[[^\]\n]{2,200}\]/g);
    if (gaps && !window.confirm('The email still has ' + gaps.length + ' bit' + (gaps.length === 1 ? '' : 's') + ' in [square brackets] to fill in, e.g. ' + gaps[0] + '. Send it anyway?')) {
      ev.preventDefault();
      ev.stopImmediatePropagation();
    }
  }, true);
  if (box.dataset.auto === '1') run();
})();
