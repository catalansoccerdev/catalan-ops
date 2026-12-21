// Session editor: stages (progressions) with a tap-to-place pitch diagram editor.
(function () {
  'use strict';
  const root = document.getElementById('stage-editor');
  const form = document.getElementById('session-form');
  const dataEl = document.getElementById('stages-data');
  if (!root || !form || !dataEl || !window.Pitch) return;

  const P = window.Pitch;
  const clone = (o) => JSON.parse(JSON.stringify(o));
  const blankDiagram = () => ({ pitch: 'full', label: '', items: [] });
  const blankStage = () => ({ title: '', word: '', minutes: null, description: '', cue: '', questions: [], diagram: blankDiagram() });
  let stages = [];
  try { stages = JSON.parse(dataEl.textContent || '[]'); } catch (e) { stages = []; }
  if (!Array.isArray(stages) || !stages.length) stages = [blankStage()];
  stages.forEach((s) => { s.diagram = s.diagram && Array.isArray(s.diagram.items) ? s.diagram : blankDiagram(); s.questions = s.questions || []; });

  let cur = 0, tool = 'select', colour = 'red', sel = null, pending = null, drag = null, dirty = false;
  const history = [];

  const TOOLS = [
    ['select', 'Move', 'Select and drag items'],
    ['a', 'Attacker', 'Blue player'],
    ['d', 'Defender', 'Red player'],
    ['n', 'Neutral', 'Yellow player'],
    ['ball', 'Ball', ''],
    ['cone', 'Cone', ''],
    ['spot', 'Spot', 'Small dot for start positions'],
    ['gate', 'Gate', 'Pair of poles'],
    ['goal', 'Goal', 'Small goal'],
    ['mannequin', 'Mannequin', 'Training mannequin'],
    ['box', 'Zone', 'Drag to draw an area'],
    ['pass', 'Pass', 'Dashed arrow: tap points, then Finish'],
    ['run', 'Run', 'Gold arrow: tap points, then Finish'],
    ['dribble', 'Dribble', 'Wavy arrow: tap points, then Finish'],
    ['erase', 'Erase', 'Tap an item to remove it'],
  ];
  const NAMES = { p: 'Player', ball: 'Ball', cone: 'Cone', gate: 'Gate', goal: 'Goal', spot: 'Spot', mannequin: 'Mannequin', box: 'Zone', pass: 'Pass', run: 'Run', dribble: 'Dribble', text: 'Text', line: 'Line' };

  // ---------- Build the UI ----------
  root.innerHTML =
    '<div class="se">' +
    '<div class="se-tabs" id="se-tabs"></div>' +
    '<div class="se-body">' +
    '<div class="se-left">' +
    '<div class="se-tools" id="se-tools" role="toolbar" aria-label="Diagram tools"></div>' +
    '<div class="se-toolopts">' +
    '<label>Colour <select id="se-colour"><option value="red">Red</option><option value="white">White</option><option value="yellow">Yellow</option><option value="blue">Blue</option><option value="orange">Orange</option></select></label>' +
    '<label>Zone shape <select id="se-shape"><option value="rect">Rectangle</option><option value="circle">Circle</option><option value="semi">Semi-circle</option></select></label>' +
    '<button type="button" class="small" id="se-undo">Undo</button>' +
    '<span class="se-hint" id="se-hint"></span>' +
    '</div>' +
    '<div class="se-pitch" id="se-pitch"></div>' +
    '<div class="se-linebar" id="se-linebar" hidden><span>Tap the pitch to add points.</span><button type="button" class="primary small" id="se-finish">Finish line</button><button type="button" class="small" id="se-cancel">Cancel</button></div>' +
    '<div class="se-selected" id="se-selected" hidden></div>' +
    '<div class="se-diagram-opts">' +
    '<label>Pitch <select id="se-pitchtype"><option value="full">Pitch markings</option><option value="area">Plain area</option></select></label>' +
    '<label>Label at the top <input id="se-label" maxlength="60" placeholder="20 × 25m TRAINING AREA"></label>' +
    '<button type="button" class="small" id="se-copyprev">Copy diagram from previous stage</button>' +
    '<button type="button" class="small danger" id="se-clear">Clear diagram</button>' +
    '</div>' +
    '</div>' +
    '<div class="se-right">' +
    '<label>Stage title <input id="f-title" maxlength="120" placeholder="Passing in Pairs"></label>' +
    '<div class="row"><label>Theme word <input id="f-word" maxlength="40" placeholder="probing"></label>' +
    '<label>Minutes <input id="f-minutes" type="number" min="0" max="240" class="short"></label></div>' +
    '<label>What happens (description) <textarea id="f-description" rows="5" maxlength="3000"></textarea></label>' +
    '<label>Coaching cue <textarea id="f-cue" rows="3" maxlength="1500"></textarea></label>' +
    '<label>Questions to ask the players (one per line) <textarea id="f-questions" rows="3"></textarea></label>' +
    '<div class="se-stage-actions">' +
    '<button type="button" class="small" id="se-left">← Move earlier</button>' +
    '<button type="button" class="small" id="se-right">Move later →</button>' +
    '<button type="button" class="small" id="se-dup">Duplicate stage</button>' +
    '<button type="button" class="small danger" id="se-del">Delete stage</button>' +
    '</div>' +
    '</div>' +
    '</div></div>';

  const $ = (id) => document.getElementById(id);
  const svg = P.draw(blankDiagram(), {});
  svg.classList.add('se-svg');
  $('se-pitch').appendChild(svg);

  const toolsEl = $('se-tools');
  TOOLS.forEach(([k, label, title]) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.dataset.tool = k;
    b.className = 'se-tool se-tool-' + k;
    b.textContent = label;
    if (title) b.title = title;
    b.addEventListener('click', () => setTool(k));
    toolsEl.appendChild(b);
  });

  // ---------- Helpers ----------
  const stage = () => stages[cur];
  const diag = () => stage().diagram;
  const touch = () => { dirty = true; };
  function snapshot() {
    history.push({ cur, d: JSON.stringify(diag()) });
    if (history.length > 60) history.shift();
  }
  function undo() {
    const h = history.pop();
    if (!h) return;
    cur = Math.min(h.cur, stages.length - 1);
    stages[cur].diagram = JSON.parse(h.d);
    sel = null; pending = null;
    renderAll();
  }
  function toPt(ev) {
    const pt = svg.createSVGPoint();
    pt.x = ev.clientX; pt.y = ev.clientY;
    const p = pt.matrixTransform(svg.getScreenCTM().inverse());
    return [Math.round(p.x * 2) / 2, Math.round(p.y * 2) / 2];
  }
  function itemAt(ev) {
    const g = ev.target.closest && ev.target.closest('g.pitch-item');
    return g ? parseInt(g.getAttribute('data-i'), 10) : null;
  }
  function nextLabel(team) {
    const pre = { a: 'A', d: 'D', n: 'N' }[team];
    const used = new Set(diag().items.filter((it) => it.t === 'p').map((it) => it.label));
    let n = 1;
    while (used.has(pre + n)) n++;
    return pre + n;
  }
  function setTool(k) {
    if (pending) finishLine();
    tool = k;
    toolsEl.querySelectorAll('button').forEach((b) => b.classList.toggle('on', b.dataset.tool === k));
    const t = TOOLS.find((x) => x[0] === k);
    $('se-hint').textContent = k === 'select' ? 'Tap an item to edit it, drag to move it.' : (t[2] || 'Tap the pitch to place.');
    svg.classList.toggle('se-placing', k !== 'select' && k !== 'erase');
  }

  // ---------- Drawing ----------
  function drawPitch() {
    const s = stage();
    P.fill(svg, s.diagram, { caption: (s.word ? s.word + ' / ' : '') + (s.title || '') });
    if (sel !== null && diag().items[sel]) {
      const g = svg.querySelector('g.pitch-item[data-i="' + sel + '"]');
      if (g) {
        const b = g.getBBox();
        P.el('rect', { x: b.x - 0.8, y: b.y - 0.8, width: b.width + 1.6, height: b.height + 1.6, rx: 0.8, fill: 'none', stroke: '#f5c542', 'stroke-width': 0.35, 'stroke-dasharray': '1 .6', 'pointer-events': 'none' }, svg);
      }
    }
    if (pending && pending.pts.length) {
      const g = P.el('g', { opacity: 0.85, 'pointer-events': 'none' }, svg);
      const pts = pending.hover ? pending.pts.concat([pending.hover]) : pending.pts;
      if (pts.length >= 2) P.drawItem(g, { t: pending.t, pts }, svg._ids);
      pending.pts.forEach((p) => P.el('circle', { cx: p[0], cy: p[1], r: 0.6, fill: '#f5c542' }, g));
    }
  }

  function renderTabs() {
    const tabs = $('se-tabs');
    tabs.replaceChildren();
    stages.forEach((s, i) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'se-tab' + (i === cur ? ' on' : '');
      b.innerHTML = '<span class="n"></span><span class="t"></span>';
      b.querySelector('.n').textContent = String(i + 1).padStart(2, '0');
      b.querySelector('.t').textContent = s.title || 'Untitled';
      b.addEventListener('click', () => { if (pending) finishLine(); cur = i; sel = null; renderAll(); });
      tabs.appendChild(b);
    });
    const add = document.createElement('button');
    add.type = 'button';
    add.className = 'se-tab se-add';
    add.textContent = '+ Add stage';
    add.title = 'Adds a stage after this one, starting from this stage\'s diagram';
    add.addEventListener('click', () => {
      const s = blankStage();
      s.diagram = clone(stage().diagram);
      stages.splice(cur + 1, 0, s);
      cur++; sel = null; touch(); renderAll();
      $('f-title').focus();
    });
    tabs.appendChild(add);
  }

  function renderFields() {
    const s = stage();
    $('f-title').value = s.title || '';
    $('f-word').value = s.word || '';
    $('f-minutes').value = s.minutes === null || s.minutes === undefined ? '' : s.minutes;
    $('f-description').value = s.description || '';
    $('f-cue').value = s.cue || '';
    $('f-questions').value = (s.questions || []).join('\n');
    $('se-pitchtype').value = s.diagram.pitch === 'area' ? 'area' : 'full';
    $('se-label').value = s.diagram.label || '';
    $('se-copyprev').disabled = cur === 0;
    $('se-left').disabled = cur === 0;
    $('se-right').disabled = cur === stages.length - 1;
    $('se-del').disabled = stages.length === 1;
  }

  function renderSelected() {
    const box = $('se-selected');
    const it = sel !== null ? diag().items[sel] : null;
    if (!it) { box.hidden = true; box.replaceChildren(); return; }
    box.hidden = false;
    let h = '<b>' + (it.t === 'p' ? { a: 'Attacker', d: 'Defender', n: 'Neutral' }[it.team] : NAMES[it.t]) + '</b>';
    if (it.t === 'p') {
      h += '<label>Label <input id="sel-label" maxlength="4" class="short"></label>';
      h += '<label>Team <select id="sel-team"><option value="a">Attacker (blue)</option><option value="d">Defender (red)</option><option value="n">Neutral (yellow)</option></select></label>';
    }
    if (it.t === 'box' || it.t === 'text') h += '<label>Label <input id="sel-label" maxlength="40"></label>';
    if (it.t === 'box') h += '<label>Shape <select id="sel-shape"><option value="rect">Rectangle</option><option value="circle">Circle</option><option value="semi">Semi-circle</option></select></label>';
    if (['gate', 'cone', 'box', 'text', 'line', 'mannequin', 'spot'].includes(it.t)) {
      h += '<label>Colour <select id="sel-colour"><option value="red">Red</option><option value="white">White</option><option value="yellow">Yellow</option><option value="blue">Blue</option><option value="orange">Orange</option></select></label>';
    }
    if (['gate', 'goal', 'box'].includes(it.t)) h += '<button type="button" class="small" id="sel-rotate">Rotate 45°</button><button type="button" class="small" id="sel-rotate-back">↺ 45°</button>';
    if (it.pts) h += '<button type="button" class="small" id="sel-reverse">Reverse direction</button>';
    h += '<button type="button" class="small" id="sel-dup">Duplicate</button><button type="button" class="small danger" id="sel-del">Delete</button>';
    box.innerHTML = h;
    const lab = $('sel-label');
    if (lab) {
      lab.value = it.label || '';
      lab.addEventListener('focus', snapshot, { once: true });
      lab.addEventListener('input', () => { it.label = lab.value; touch(); drawPitch(); });
    }
    const team = $('sel-team');
    if (team) { team.value = it.team; team.addEventListener('change', () => { snapshot(); it.team = team.value; touch(); renderAll(); }); }
    const col = $('sel-colour');
    if (col) { col.value = it.c || 'white'; col.addEventListener('change', () => { snapshot(); it.c = col.value; touch(); drawPitch(); }); }
    const rot = $('sel-rotate');
    if (rot) rot.addEventListener('click', () => { snapshot(); it.r = (((it.r || 0) + 45) % 360 + 360) % 360; touch(); drawPitch(); });
    const rotb = $('sel-rotate-back');
    if (rotb) rotb.addEventListener('click', () => { snapshot(); it.r = (((it.r || 0) - 45) % 360 + 360) % 360; touch(); drawPitch(); });
    const shp = $('sel-shape');
    if (shp) { shp.value = it.shape || 'rect'; shp.addEventListener('change', () => { snapshot(); if (shp.value === 'rect') delete it.shape; else it.shape = shp.value; touch(); drawPitch(); }); }
    const rev = $('sel-reverse');
    if (rev) rev.addEventListener('click', () => { snapshot(); it.pts.reverse(); touch(); drawPitch(); });
    $('sel-dup').addEventListener('click', () => {
      snapshot();
      const c = clone(it);
      if (c.pts) c.pts = c.pts.map((p) => [p[0] + 3, p[1] + 3]); else { c.x += 3; c.y += 3; }
      if (c.t === 'p') c.label = nextLabel(c.team);
      diag().items.push(c); sel = diag().items.length - 1; touch(); renderAll();
    });
    $('sel-del').addEventListener('click', removeSelected);
  }

  function renderAll() {
    renderTabs();
    renderFields();
    renderSelected();
    drawPitch();
    $('se-linebar').hidden = !pending;
    $('se-undo').disabled = !history.length;
  }

  function removeSelected() {
    if (sel === null) return;
    snapshot();
    diag().items.splice(sel, 1);
    sel = null; touch(); renderAll();
  }

  // ---------- Lines ----------
  function finishLine() {
    if (pending && pending.pts.length >= 2) {
      snapshot();
      diag().items.push({ t: pending.t, pts: pending.pts });
      sel = diag().items.length - 1;
      touch();
    }
    pending = null;
    renderAll();
  }

  // ---------- Pointer events on the pitch ----------
  svg.addEventListener('pointerdown', (ev) => {
    if (ev.button !== undefined && ev.button !== 0) return;
    const pt = toPt(ev);
    const hit = itemAt(ev);
    if (tool === 'select') {
      sel = hit;
      if (hit !== null) {
        const it = diag().items[hit];
        const balls = it.t === 'p' ? diag().items.map((b, i) => [b, i]).filter(([b]) => b.t === 'ball' && Math.hypot(b.x - it.x, b.y - it.y) < 3.2).map(([, i]) => i) : [];
        drag = { i: hit, start: pt, orig: clone(it), balls: balls.map((i) => [i, clone(diag().items[i])]), moved: false };
        svg.setPointerCapture(ev.pointerId);
      }
      renderSelected(); drawPitch();
      return;
    }
    if (tool === 'erase') {
      if (hit !== null) { sel = hit; removeSelected(); }
      return;
    }
    if (['pass', 'run', 'dribble'].includes(tool)) {
      if (!pending || pending.t !== tool) pending = { t: tool, pts: [] };
      const last = pending.pts[pending.pts.length - 1];
      if (!last || last[0] !== pt[0] || last[1] !== pt[1]) pending.pts.push(pt);
      $('se-linebar').hidden = false;
      drawPitch();
      return;
    }
    if (tool === 'box') {
      snapshot();
      const zshape = $('se-shape').value;
      diag().items.push(Object.assign({ t: 'box', x: pt[0], y: pt[1], w: 1, h: 1, c: colour === 'red' ? 'blue' : colour, label: '' }, zshape !== 'rect' ? { shape: zshape } : {}));
      sel = diag().items.length - 1;
      drag = { box: true, i: sel, start: pt };
      svg.setPointerCapture(ev.pointerId);
      return;
    }
    snapshot();
    let it;
    if (['a', 'd', 'n'].includes(tool)) it = { t: 'p', team: tool, label: nextLabel(tool), x: pt[0], y: pt[1] };
    else if (tool === 'ball') it = { t: 'ball', x: pt[0], y: pt[1] };
    else if (tool === 'cone') it = { t: 'cone', c: colour === 'red' ? 'orange' : colour, x: pt[0], y: pt[1] };
    else if (tool === 'gate') it = { t: 'gate', c: colour, r: 0, x: pt[0], y: pt[1] };
    else if (tool === 'goal') it = { t: 'goal', r: pt[0] < 60 ? 90 : -90, x: pt[0], y: pt[1] };
    else if (tool === 'spot') it = { t: 'spot', c: colour, x: pt[0], y: pt[1] };
    else if (tool === 'mannequin') it = { t: 'mannequin', c: 'yellow', x: pt[0], y: pt[1] };
    if (!it) return;
    diag().items.push(it);
    sel = diag().items.length - 1;
    touch(); renderSelected(); drawPitch();
    $('se-undo').disabled = false;
  });

  svg.addEventListener('pointermove', (ev) => {
    if (pending) { pending.hover = toPt(ev); drawPitch(); return; }
    if (!drag) return;
    const pt = toPt(ev);
    const dx = pt[0] - drag.start[0], dy = pt[1] - drag.start[1];
    const it = diag().items[drag.i];
    if (drag.box) {
      it.x = Math.min(drag.start[0], pt[0]); it.y = Math.min(drag.start[1], pt[1]);
      it.w = Math.max(1, Math.abs(dx)); it.h = Math.max(1, Math.abs(dy));
    } else {
      if (!drag.moved && Math.hypot(dx, dy) < 0.5) return;
      if (!drag.moved) { history.push({ cur, d: JSON.stringify(Object.assign({}, diag(), { items: diag().items.map((x, i) => (i === drag.i ? drag.orig : x)) })) }); drag.moved = true; }
      if (it.pts) it.pts = drag.orig.pts.map((p) => [p[0] + dx, p[1] + dy]);
      else { it.x = drag.orig.x + dx; it.y = drag.orig.y + dy; }
      drag.balls.forEach(([i, b]) => { diag().items[i].x = b.x + dx; diag().items[i].y = b.y + dy; });
    }
    touch();
    drawPitch();
  });

  function endDrag() {
    if (drag && drag.box) {
      const it = diag().items[drag.i];
      if (it.w < 3 || it.h < 3) { it.x -= 10; it.y -= 10; it.w = 20; it.h = 20; }
      renderSelected();
    }
    if (drag) { drag = null; renderAll(); }
  }
  svg.addEventListener('pointerup', endDrag);
  svg.addEventListener('pointercancel', endDrag);
  svg.addEventListener('dblclick', () => { if (pending) { pending.pts.pop(); finishLine(); } });
  svg.addEventListener('pointerleave', () => { if (pending) { pending.hover = null; drawPitch(); } });

  $('se-finish').addEventListener('click', finishLine);
  $('se-cancel').addEventListener('click', () => { pending = null; renderAll(); });
  $('se-undo').addEventListener('click', undo);
  $('se-colour').addEventListener('change', (e) => { colour = e.target.value; });

  document.addEventListener('keydown', (ev) => {
    if (ev.target.closest('input, textarea, select')) return;
    if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'z') { ev.preventDefault(); undo(); return; }
    if (pending && ev.key === 'Enter') { ev.preventDefault(); finishLine(); return; }
    if (ev.key === 'Escape') { pending = null; sel = null; renderAll(); return; }
    if ((ev.key === 'Delete' || ev.key === 'Backspace') && sel !== null) { ev.preventDefault(); removeSelected(); }
  });

  // ---------- Stage fields ----------
  const bind = (id, fn) => $(id).addEventListener('input', (e) => { fn(e.target.value); touch(); });
  bind('f-title', (v) => { stage().title = v; drawPitch(); const t = document.querySelector('.se-tab.on .t'); if (t) t.textContent = v || 'Untitled'; });
  bind('f-word', (v) => { stage().word = v; drawPitch(); });
  bind('f-minutes', (v) => { stage().minutes = v === '' ? null : parseInt(v, 10); });
  bind('f-description', (v) => { stage().description = v; });
  bind('f-cue', (v) => { stage().cue = v; });
  bind('f-questions', (v) => { stage().questions = v.split('\n').map((q) => q.trim()).filter(Boolean); });
  $('se-pitchtype').addEventListener('change', (e) => { snapshot(); diag().pitch = e.target.value; touch(); drawPitch(); });
  $('se-label').addEventListener('input', (e) => { diag().label = e.target.value; touch(); drawPitch(); });
  $('se-copyprev').addEventListener('click', () => {
    if (cur === 0) return;
    snapshot(); stage().diagram = clone(stages[cur - 1].diagram); sel = null; touch(); renderAll();
  });
  $('se-clear').addEventListener('click', () => {
    if (!diag().items.length) return;
    snapshot(); diag().items = []; sel = null; touch(); renderAll();
  });
  $('se-left').addEventListener('click', () => { if (cur > 0) { [stages[cur - 1], stages[cur]] = [stages[cur], stages[cur - 1]]; cur--; touch(); renderAll(); } });
  $('se-right').addEventListener('click', () => { if (cur < stages.length - 1) { [stages[cur + 1], stages[cur]] = [stages[cur], stages[cur + 1]]; cur++; touch(); renderAll(); } });
  $('se-dup').addEventListener('click', () => {
    const c = clone(stage()); c.title = (c.title || 'Stage') + ' (copy)';
    stages.splice(cur + 1, 0, c); cur++; sel = null; touch(); renderAll();
  });
  $('se-del').addEventListener('click', () => {
    if (stages.length === 1) return;
    const s = stage();
    const has = s.title || s.description || s.diagram.items.length;
    if (has && !window.confirm('Delete stage ' + (cur + 1) + (s.title ? ' (' + s.title + ')' : '') + '?')) return;
    stages.splice(cur, 1); cur = Math.max(0, cur - 1); sel = null; touch(); renderAll();
  });

  // ---------- Save ----------
  form.addEventListener('input', touch);
  form.addEventListener('submit', (ev) => {
    if (pending) finishLine();
    $('stages-json').value = JSON.stringify(stages);
    const then = ev.submitter && ev.submitter.dataset.then;
    $('then').value = then || '';
    dirty = false;
  });
  window.addEventListener('beforeunload', (ev) => { if (dirty) { ev.preventDefault(); ev.returnValue = ''; } });

  setTool('select');
  renderAll();
})();
