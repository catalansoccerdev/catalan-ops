// Coach view: step through a session's stages (Coaching Lab layout).
(function () {
  'use strict';
  const dataEl = document.getElementById('session-data');
  if (!dataEl || !window.Pitch) return;
  const S = JSON.parse(dataEl.textContent || '{}');
  const stages = S.stages || [];
  const $ = (id) => document.getElementById(id);
  const pad = (n) => String(n).padStart(2, '0');
  const key = 'cl-stage-' + S.id;
  let cur = 0;
  try { const s = parseInt(sessionStorage.getItem(key), 10); if (s >= 0 && s < stages.length) cur = s; } catch (e) { /* storage off */ }
  if (/^#stage-\d+$/.test(location.hash)) cur = Math.min(stages.length - 1, Math.max(0, parseInt(location.hash.slice(7), 10) - 1));

  const starts = [];
  stages.reduce((t, s) => { starts.push(t); return t + (s.minutes || 0); }, 0);
  const svg = window.Pitch.draw({}, {});
  $('pitch').appendChild(svg);
  let anim = null;
  function setPlay(on) { const b = $('play'); if (!b) return; b.textContent = on ? '■ Stop' : '▶ Play'; b.setAttribute('aria-pressed', on ? 'true' : 'false'); }

  // Progression list and track
  const list = $('list'), track = $('track');
  stages.forEach((s, i) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'cl-item';
    b.innerHTML = '<span class="n"></span><span><span class="t"></span><span class="s"></span></span><span class="m"></span>';
    b.querySelector('.n').textContent = pad(i + 1);
    b.querySelector('.t').textContent = s.title;
    b.querySelector('.s').textContent = s.word || '';
    b.querySelector('.m').textContent = s.minutes ? s.minutes + ' min' : '';
    b.addEventListener('click', () => { go(i); if (window.innerWidth < 960) $('viewer').scrollIntoView({ behavior: 'smooth' }); });
    list.appendChild(b);
    const t = document.createElement('button');
    t.type = 'button';
    t.setAttribute('aria-label', 'Stage ' + (i + 1) + ': ' + s.title);
    t.addEventListener('click', () => go(i));
    track.appendChild(t);
  });
  track.style.gridTemplateColumns = 'repeat(' + Math.max(1, stages.length) + ', minmax(0, 1fr))';

  function go(i) {
    if (!stages.length) return;
    cur = Math.max(0, Math.min(stages.length - 1, i));
    try { sessionStorage.setItem(key, cur); } catch (e) { /* storage off */ }
    history.replaceState(null, '', '#stage-' + (cur + 1));
    render();
  }

  // Stage text: plain text stays a paragraph; multi-line text gets section labels, numbered steps and bullets (8 Nov 2026).
  const DESC_LABELS = /^(Set-up|Setup|How it works|Rules and scoring|Scoring|Make it easier|Make it harder|Coaching points|Watch for|Progression|Progressions|Rotation|Safety)\s*:\s*(.*)$/i;
  function renderDesc(el, text) {
    el.replaceChildren();
    el.scrollTop = 0;
    const lines = String(text).split(/\r?\n/).map((l) => l.trim()).filter(Boolean);
    if (lines.length < 2) { el.textContent = text; el.classList.remove('cl-desc-rich'); return; }
    el.classList.add('cl-desc-rich');
    let list = null, kind = '';
    const add = (node) => { el.appendChild(node); list = null; kind = ''; };
    for (const line of lines) {
      let m;
      if ((m = line.match(DESC_LABELS))) {
        const h = document.createElement('h4'); h.className = 'cl-desc-h'; h.textContent = m[1]; add(h);
        if (m[2]) { const p = document.createElement('p'); p.textContent = m[2]; add(p); }
      } else if ((m = line.match(/^(\d+)[.)]\s+(.*)$/)) || (m = line.match(/^[-•]\s+(.*)$/))) {
        const want = m.length === 3 ? 'ol' : 'ul';
        if (!list || kind !== want) { list = document.createElement(want); kind = want; el.appendChild(list); }
        const li = document.createElement('li'); li.textContent = m[m.length - 1]; list.appendChild(li);
      } else {
        const p = document.createElement('p'); p.textContent = line; add(p);
      }
    }
  }

  function render() {
    if (!stages.length) {
      $('s-title').textContent = 'No stages yet';
      return;
    }
    const s = stages[cur], last = cur === stages.length - 1;
    $('stage-of').textContent = 'Stage ' + (cur + 1) + ' of ' + stages.length;
    window.Pitch.fill(svg, s.diagram, { caption: (s.word ? s.word + ' / ' : '') + s.title });
    svg.setAttribute('aria-label', s.title + ' pitch diagram');
    if (anim) anim.destroy();
    anim = window.Pitch.animate ? window.Pitch.animate(svg, s.diagram, { onEnd: () => setPlay(false) }) : null;
    setPlay(false);
    if ($('play')) $('play').hidden = !(anim && anim.has);
    $('kicker').textContent = 'Stage ' + pad(cur + 1) + (s.word ? ' · ' + s.word : '');
    $('s-title').textContent = s.title;
    renderDesc($('s-desc'), s.description || '');
    $('s-desc').hidden = !s.description;
    $('s-cue').textContent = s.cue || '';
    $('cue-wrap').hidden = !s.cue;
    const qs = $('s-qs');
    qs.replaceChildren(...(s.questions || []).map((q) => {
      const li = document.createElement('li');
      const m = String(q).match(/^(.*?)\s*\(Look for:\s*(.*)\)\s*$/);
      const ask = document.createElement('span');
      ask.className = 'cl-ask';
      ask.textContent = '“' + (m ? m[1] : q) + '”';
      li.appendChild(ask);
      if (m) {
        const look = document.createElement('span');
        look.className = 'cl-look';
        const lb = document.createElement('b');
        lb.textContent = 'Look for: ';
        look.append(lb, m[2]);
        li.appendChild(look);
      }
      return li;
    }));
    $('qs-wrap').hidden = !(s.questions || []).length;
    $('org').textContent = s.minutes ? (starts[cur] + '–' + (starts[cur] + s.minutes) + ' min · ' + s.minutes + ' min block') : '';
    $('prev').disabled = $('dock-prev').disabled = cur === 0;
    $('next').disabled = $('dock-next').disabled = last;
    $('next').textContent = last ? 'Session complete' : 'Next →';
    $('dock-next').textContent = last ? 'Done' : 'Next →';
    $('dock-label').textContent = pad(cur + 1) + ' / ' + pad(stages.length) + ' · ' + s.title;
    list.querySelectorAll('.cl-item').forEach((b, i) => b.setAttribute('aria-current', i === cur ? 'true' : 'false'));
    track.querySelectorAll('button').forEach((b, i) => { b.classList.toggle('on', i === cur); b.classList.toggle('done', i < cur); });
  }

  $('prev').addEventListener('click', () => go(cur - 1));
  $('next').addEventListener('click', () => go(cur + 1));
  $('dock-prev').addEventListener('click', () => go(cur - 1));
  $('dock-next').addEventListener('click', () => go(cur + 1));
  document.addEventListener('keydown', (e) => {
    if (e.target.closest('input, textarea, select')) return;
    if (e.key === 'ArrowRight') go(cur + 1);
    if (e.key === 'ArrowLeft') go(cur - 1);
  });

  // Swipe the pitch left / right to change stage
  let sx = null, sy = 0;
  const pitch = $('pitch');
  pitch.addEventListener('touchstart', (e) => { sx = e.touches[0].clientX; sy = e.touches[0].clientY; }, { passive: true });
  pitch.addEventListener('touchend', (e) => {
    if (sx === null) return;
    const dx = e.changedTouches[0].clientX - sx, dy = e.changedTouches[0].clientY - sy;
    sx = null;
    if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.5) go(cur + (dx < 0 ? 1 : -1));
  });

  // Full-screen pitch (turns sideways on a phone held upright). Tap anywhere to close.
  const enlarge = $('enlarge');
  function closeFull() { pitch.classList.remove('full'); document.body.classList.remove('cl-noscroll'); }
  enlarge.addEventListener('click', () => {
    pitch.classList.add('full'); document.body.classList.add('cl-noscroll');
    try { if (pitch.requestFullscreen) pitch.requestFullscreen().catch(() => {}); } catch (e) { /* not supported */ }
  });
  pitch.addEventListener('click', (e) => { if (pitch.classList.contains('full') && e.target !== enlarge) { closeFull(); if (document.fullscreenElement) document.exitFullscreen().catch(() => {}); } });
  document.addEventListener('fullscreenchange', () => { if (!document.fullscreenElement) closeFull(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeFull(); });

  // Keep the screen awake while a coach has a session open on the pitch
  let lock = null;
  async function wake() {
    try { if ('wakeLock' in navigator && document.visibilityState === 'visible') lock = await navigator.wakeLock.request('screen'); } catch (e) { lock = null; }
  }
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') wake(); });
  wake();

  // Moving diagram on the main view: play once
  if ($('play')) $('play').addEventListener('click', () => { if (!anim) return; if (anim.playing) { anim.stop(); setPlay(false); } else if (anim.play()) setPlay(true); });

  // ---------- Pitchside mode (10 Nov 2026): big stage cards, stage timer with buzzer, moving diagrams ----------
  let ps = null, psCur = 0, psAnim = null, psSvg = null, audio = null;
  const T = { left: 0, total: 0, running: false, endAt: 0, iv: 0, buzzed: false };
  const q = (sel) => ps.querySelector(sel);
  const fmt = (sec) => { const a = Math.abs(sec); return (sec < 0 ? '+' : '') + pad(Math.floor(a / 60)) + ':' + pad(a % 60); };
  function sound() { try { audio = audio || new (window.AudioContext || window.webkitAudioContext)(); if (audio.state === 'suspended') audio.resume(); } catch (e) { audio = null; } }
  function buzz() {
    try {
      sound();
      const now = audio.currentTime;
      [0, 0.35, 0.7].forEach((d) => {
        const o = audio.createOscillator(), g = audio.createGain();
        o.type = 'square'; o.frequency.value = 880;
        g.gain.setValueAtTime(0.0001, now + d); g.gain.exponentialRampToValueAtTime(0.35, now + d + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, now + d + 0.28);
        o.connect(g); g.connect(audio.destination); o.start(now + d); o.stop(now + d + 0.3);
      });
    } catch (e) { /* no sound available */ }
    try { if (navigator.vibrate) navigator.vibrate([300, 150, 300, 150, 300]); } catch (e) { /* no vibration */ }
  }
  function tShow() {
    const left = T.running ? (T.endAt - Date.now()) / 1000 : T.left;
    if (T.running && left <= 0 && !T.buzzed) { T.buzzed = true; buzz(); ps.classList.add('ps-flash'); setTimeout(() => { if (ps) ps.classList.remove('ps-flash'); }, 1700); }
    q('.ps-time').textContent = fmt(Math.ceil(left) || 0);
    q('.ps-timer').classList.toggle('over', left < 0);
    q('.ps-timer').classList.toggle('run', T.running);
    q('.ps-bar i').style.width = (T.total ? Math.min(100, (1 - Math.max(0, left) / T.total) * 100) : 0) + '%';
    q('.ps-go').textContent = T.running ? 'Pause' : (T.left === T.total ? 'Start' : 'Resume');
  }
  function tSet(min) { clearInterval(T.iv); T.total = Math.max(0, Math.round((min || 0) * 60)); T.left = T.total; T.running = false; T.buzzed = false; q('.ps-timer').hidden = !T.total; tShow(); }
  function tToggle() {
    if (!T.total) return;
    if (T.running) { T.left = (T.endAt - Date.now()) / 1000; T.running = false; clearInterval(T.iv); }
    else { sound(); T.endAt = Date.now() + T.left * 1000; T.running = true; clearInterval(T.iv); T.iv = setInterval(tShow, 250); }
    tShow();
  }
  function psPlayLabel() { const b = q('.ps-play'); b.textContent = psAnim && psAnim.playing ? '❚❚ Pause' : '▶ Play'; }
  function psRender() {
    const s = stages[psCur], last = psCur === stages.length - 1;
    q('.ps-of').textContent = 'Stage ' + (psCur + 1) + ' of ' + stages.length + (s.minutes ? ' · ' + s.minutes + ' min' : '');
    q('.ps-name').textContent = S.title || '';
    q('.ps-word').textContent = s.word || '';
    q('.ps-word').hidden = !s.word;
    q('.ps-title').textContent = s.title;
    q('.ps-cue').textContent = s.cue || '';
    q('.ps-cue').hidden = !s.cue;
    const ol = q('.ps-qs');
    ol.replaceChildren(...(s.questions || []).map((x) => {
      const li = document.createElement('li');
      const m = String(x).match(/^(.*?)\s*\(Look for:\s*(.*)\)\s*$/);
      const a = document.createElement('span'); a.className = 'ps-ask'; a.textContent = m ? m[1] : x; li.appendChild(a);
      if (m) { const l = document.createElement('span'); l.className = 'ps-look'; l.textContent = 'Look for: ' + m[2]; li.appendChild(l); }
      return li;
    }));
    ol.hidden = true;
    q('.ps-qbtn').hidden = !(s.questions || []).length;
    q('.ps-qbtn').setAttribute('aria-expanded', 'false');
    q('.ps-qbtn').textContent = 'Ask the players';
    window.Pitch.fill(psSvg, s.diagram, { caption: (s.word ? s.word + ' / ' : '') + s.title });
    psSvg.setAttribute('aria-label', s.title + ' pitch diagram');
    if (psAnim) psAnim.destroy();
    psAnim = window.Pitch.animate ? window.Pitch.animate(psSvg, s.diagram, { loop: true }) : null;
    q('.ps-play').hidden = !(psAnim && psAnim.has);
    if (psAnim && psAnim.has) psAnim.play();
    psPlayLabel();
    q('.ps-prev').disabled = psCur === 0;
    q('.ps-next').textContent = last ? 'Finish' : 'Next →';
    q('.ps-dots').replaceChildren(...stages.map((x, i) => { const d = document.createElement('i'); d.className = i === psCur ? 'on' : (i < psCur ? 'done' : ''); return d; }));
    q('.ps-body').scrollTop = 0;
    tSet(s.minutes);
  }
  function psGo(i) { const n = Math.max(0, Math.min(stages.length - 1, i)); if (n === psCur) return; psCur = n; psRender(); }
  function psBuild() {
    ps = document.createElement('div');
    ps.className = 'ps';
    ps.hidden = true;
    ps.setAttribute('role', 'dialog');
    ps.setAttribute('aria-modal', 'true');
    ps.setAttribute('aria-label', 'Pitchside mode');
    ps.innerHTML =
      '<div class="ps-top"><div class="ps-where"><span class="ps-of"></span><span class="ps-name"></span></div><button type="button" class="ps-x" aria-label="Close pitchside mode">✕</button></div>' +
      '<div class="ps-body">' +
        '<div class="ps-pitchwrap"><div class="ps-pitch"></div><button type="button" class="ps-play">❚❚ Pause</button></div>' +
        '<div class="ps-info">' +
          '<div class="ps-word"></div><h2 class="ps-title"></h2>' +
          '<div class="ps-timer"><div class="ps-time" aria-live="off">00:00</div><div class="ps-tbtns"><button type="button" class="ps-go">Start</button><button type="button" class="ps-reset" aria-label="Reset the timer">↺</button></div><div class="ps-bar"><i></i></div></div>' +
          '<div class="ps-cue"></div>' +
          '<button type="button" class="ps-qbtn" aria-expanded="false">Ask the players</button><ol class="ps-qs" hidden></ol>' +
        '</div>' +
      '</div>' +
      '<div class="ps-nav"><button type="button" class="ps-prev">← Back</button><div class="ps-dots" aria-hidden="true"></div><button type="button" class="ps-next">Next →</button></div>';
    document.body.appendChild(ps);
    psSvg = window.Pitch.draw({}, {});
    q('.ps-pitch').appendChild(psSvg);
    q('.ps-x').addEventListener('click', psClose);
    q('.ps-prev').addEventListener('click', () => psGo(psCur - 1));
    q('.ps-next').addEventListener('click', () => (psCur === stages.length - 1 ? psClose() : psGo(psCur + 1)));
    q('.ps-go').addEventListener('click', tToggle);
    q('.ps-reset').addEventListener('click', () => tSet(stages[psCur].minutes));
    q('.ps-play').addEventListener('click', () => { if (!psAnim) return; if (psAnim.playing) psAnim.stop(); else psAnim.play(); psPlayLabel(); });
    q('.ps-qbtn').addEventListener('click', () => {
      const ol = q('.ps-qs'), open = ol.hidden;
      ol.hidden = !open;
      q('.ps-qbtn').setAttribute('aria-expanded', open ? 'true' : 'false');
      q('.ps-qbtn').textContent = open ? 'Hide questions' : 'Ask the players';
    });
    let x0 = null, y0 = 0;
    ps.addEventListener('touchstart', (e) => { if (e.target.closest('button')) { x0 = null; return; } x0 = e.touches[0].clientX; y0 = e.touches[0].clientY; }, { passive: true });
    ps.addEventListener('touchend', (e) => {
      if (x0 === null) return;
      const dx = e.changedTouches[0].clientX - x0, dy = e.changedTouches[0].clientY - y0;
      x0 = null;
      if (Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(dy) * 1.5) psGo(psCur + (dx < 0 ? 1 : -1));
    });
  }
  function psOpen() {
    if (!stages.length) return;
    if (!ps) psBuild();
    if (anim) { anim.stop(); setPlay(false); }
    psCur = cur;
    ps.hidden = false;
    document.body.classList.add('cl-noscroll');
    psRender();
    try { if (ps.requestFullscreen) ps.requestFullscreen().catch(() => {}); } catch (e) { /* not supported */ }
    wake();
  }
  function psClose() {
    if (!ps || ps.hidden) return;
    clearInterval(T.iv); T.running = false;
    if (psAnim) psAnim.stop();
    ps.hidden = true;
    document.body.classList.remove('cl-noscroll');
    if (document.fullscreenElement === ps) document.exitFullscreen().catch(() => {});
    go(psCur);
  }
  if ($('pitchside')) $('pitchside').addEventListener('click', psOpen);
  document.addEventListener('keydown', (e) => {
    if (!ps || ps.hidden) return;
    if (e.key === 'Escape') { e.stopImmediatePropagation(); psClose(); }
    else if (e.key === 'ArrowRight') { e.stopImmediatePropagation(); psGo(psCur + 1); }
    else if (e.key === 'ArrowLeft') { e.stopImmediatePropagation(); psGo(psCur - 1); }
    else if (e.key === ' ' && !e.target.closest('button')) { e.preventDefault(); e.stopImmediatePropagation(); tToggle(); }
  }, true);

  render();
})();

// 28 Nov 2026: coach invoice PDF on My shifts. In a home-screen app (iPhone especially) a PDF opened straight from the form
// fills the screen with no share, save or back button. So the PDF is fetched here and handed to the phone's share sheet
// (Save to Files, email, WhatsApp), or downloaded on a computer. Without JavaScript the form still downloads as before.
(function () {
  'use strict';
  const form = document.querySelector('form[data-invoice-save]');
  if (!form || !window.fetch || !window.Blob || !window.URL) return;
  const go = form.querySelector('[data-invoice-go]');
  const msg = form.querySelector('[data-invoice-msg]');
  const ready = form.querySelector('[data-invoice-ready]');
  const shareBtn = form.querySelector('[data-invoice-share]');
  const dl = form.querySelector('[data-invoice-dl]');
  if (!go || !msg || !ready || !shareBtn || !dl) return;
  const phone = !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
  let file = null;
  let url = null;
  const say = (t) => { msg.textContent = t; msg.hidden = !t; };
  const canShare = (f) => {
    try { return phone && !!(navigator.share && navigator.canShare && navigator.canShare({ files: [f] })); } catch (e) { return false; }
  };
  const share = () => navigator.share({ files: [file], title: file.name.replace(/\.pdf$/i, '').replace(/-+/g, ' ') });
  const download = () => {
    const a = document.createElement('a');
    a.href = url;
    a.download = file.name;
    document.body.appendChild(a);
    a.click();
    a.remove();
  };
  const plainSubmit = () => HTMLFormElement.prototype.submit.call(form);

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (go.disabled) return;
    const label = go.textContent;
    go.disabled = true;
    go.textContent = 'Making your invoice…';
    say('');
    ready.hidden = true;
    try {
      let r;
      try {
        r = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin' });
      } catch (netErr) {
        say('The invoice could not be made. Check your signal and try again.');
        return;
      }
      // Not a PDF (e.g. "no sessions this month"): send the form the normal way so the page shows the message.
      if (!r.ok || !/application\/pdf/i.test(r.headers.get('Content-Type') || '')) { plainSubmit(); return; }
      const blob = await r.blob();
      const m = /filename="?([^";]+)"?/i.exec(r.headers.get('Content-Disposition') || '');
      file = new File([blob], m ? m[1] : 'Catalan-Soccer-Invoice.pdf', { type: 'application/pdf' });
      if (url) URL.revokeObjectURL(url);
      url = URL.createObjectURL(file);
      dl.href = url;
      dl.setAttribute('download', file.name);
      const sharable = canShare(file);
      shareBtn.hidden = !sharable;
      // In an iPhone home-screen app a downloaded PDF opens full screen with no way back, so only offer the share sheet there.
      dl.hidden = sharable && navigator.standalone === true;
      ready.hidden = false;
      if (sharable) {
        say('Your invoice is ready. Tap "Save or send the PDF", then choose Save to Files, or send it by email or WhatsApp.');
        try { await share(); } catch (err) { /* some phones need a fresh tap, or they closed the share sheet: the button does it */ }
      } else {
        say('Your invoice is ready. If it didn\'t download, tap "Download" below.');
        download();
      }
    } catch (err) {
      plainSubmit(); // anything unexpected (an old phone without File support, say): fall back to the normal download
    } finally {
      go.disabled = false;
      go.textContent = label;
    }
  });

  shareBtn.addEventListener('click', () => { if (file) share().catch(() => {}); });
})();
