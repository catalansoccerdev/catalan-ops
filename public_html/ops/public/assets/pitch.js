// Pitch diagrams for the session catalogue (coach view and editor).
// Coordinates: 120 × 80 units. The marked playing area runs x 10–110, y 8–72.
(function () {
  'use strict';
  const NS = 'http://www.w3.org/2000/svg';
  const TEAM = { a: '#2f80ed', d: '#e8453f', n: '#f5c542' };
  const COLOUR = { red: '#e8453f', white: '#f4f6f8', yellow: '#f5c542', blue: '#2f80ed', orange: '#ff8a1f' };
  const ORDER = { box: 0, spot: 1, line: 1, gate: 1, cone: 1, goal: 1, mannequin: 3, text: 2, pass: 2, run: 2, dribble: 2, p: 4, ball: 5 };
  const FONT_D = "'Village Flex', 'Titillium Web', 'Segoe UI', system-ui, sans-serif";
  const FONT_B = "system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif";
  let uid = 0;

  function el(name, attrs, parent) {
    const n = document.createElementNS(NS, name);
    for (const k in attrs) if (attrs[k] !== null && attrs[k] !== undefined) n.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(n);
    return n;
  }
  const line = (pts) => 'M' + pts.map((p) => p[0] + ',' + p[1]).join(' L');
  function wavy(pts) {
    let d = 'M' + pts[0][0] + ',' + pts[0][1];
    for (let i = 1; i < pts.length; i++) {
      const [x0, y0] = pts[i - 1], [x1, y1] = pts[i];
      const len = Math.hypot(x1 - x0, y1 - y0) || 1, nx = -(y1 - y0) / len, ny = (x1 - x0) / len;
      const steps = Math.max(4, Math.round(len * 0.9)), last = i === pts.length - 1;
      for (let s = 1; s <= steps; s++) {
        const f = s / steps, amp = (s === steps || (last && s >= steps - 1)) ? 0 : (s % 2 ? 0.55 : -0.55);
        d += ' L' + (x0 + (x1 - x0) * f + nx * amp).toFixed(2) + ',' + (y0 + (y1 - y0) * f + ny * amp).toFixed(2);
      }
    }
    return d;
  }
  function text(parent, x, y, str, size, weight, opacity, spacing, font) {
    const t = el('text', { x, y, 'text-anchor': 'middle', fill: '#ffffff', 'fill-opacity': opacity, 'font-size': size, 'font-weight': weight, 'letter-spacing': spacing || 0, 'font-family': font || FONT_D }, parent);
    t.textContent = str;
    return t;
  }

  /** Draw one item into a group. Exposed so the editor can preview a line while drawing. */
  function drawItem(g, it, ids) {
    switch (it.t) {
      case 'box': {
        const c = COLOUR[it.c] || COLOUR.blue;
        // Zone shapes (21 Dec 2026): rect (default), circle (fills the box), semi (dome, flat edge at the bottom before rotation). r rotates about the centre.
        const st = { fill: c, 'fill-opacity': 0.2, stroke: c, 'stroke-width': 0.3, 'stroke-dasharray': '1 .7' };
        const zx = it.x + it.w / 2, zy = it.y + it.h / 2;
        const zg = it.r ? el('g', { transform: 'rotate(' + it.r + ' ' + zx + ' ' + zy + ')' }, g) : g;
        if (it.shape === 'circle') el('ellipse', Object.assign({ cx: zx, cy: zy, rx: it.w / 2, ry: it.h / 2 }, st), zg);
        else if (it.shape === 'semi') el('path', Object.assign({ d: 'M' + it.x + ',' + (it.y + it.h) + ' A' + (it.w / 2) + ',' + it.h + ' 0 0 1 ' + (it.x + it.w) + ',' + (it.y + it.h) + ' Z' }, st), zg);
        else el('rect', Object.assign({ x: it.x, y: it.y, width: it.w, height: it.h }, st), zg);
        if (it.label) text(g, it.x + it.w / 2, it.y + it.h + 2.4, String(it.label).toUpperCase(), 1.6, 900, 0.9, 0.2);
        break;
      }
      case 'spot': {
        // Spot marker: a small filled dot with no outline, for start positions
        el('circle', { cx: it.x, cy: it.y, r: 1.05, fill: COLOUR[it.c] || COLOUR.white, 'fill-opacity': 0.95 }, g);
        el('circle', { cx: it.x, cy: it.y, r: 2, fill: '#000', 'fill-opacity': 0 }, g); // easier to grab
        break;
      }
      case 'gate': {
        const c = COLOUR[it.c] || COLOUR.white;
        const gg = el('g', { transform: 'rotate(' + (it.r || 0) + ' ' + it.x + ' ' + it.y + ')' }, g);
        [-3, 3].forEach((dy) => {
          el('rect', { x: it.x - 0.45, y: it.y + dy - 1.5, width: 0.9, height: 3, rx: 0.45, fill: c }, gg);
          el('line', { x1: it.x, y1: it.y + dy + 1.5, x2: it.x + 1.1, y2: it.y + dy + 1.5, stroke: c, 'stroke-width': 0.3 }, gg);
        });
        el('rect', { x: it.x - 1.5, y: it.y - 5, width: 3, height: 10, fill: '#000', 'fill-opacity': 0 }, gg); // easier to grab
        break;
      }
      case 'cone': {
        const c = COLOUR[it.c] || COLOUR.orange;
        el('path', { d: 'M' + (it.x - 0.9) + ',' + (it.y + 0.7) + ' L' + it.x + ',' + (it.y - 1) + ' L' + (it.x + 0.9) + ',' + (it.y + 0.7) + ' Z', fill: c, stroke: '#000', 'stroke-opacity': 0.25, 'stroke-width': 0.1 }, g);
        break;
      }
      case 'goal': {
        const gg = el('g', { transform: 'translate(' + it.x + ' ' + it.y + ') rotate(' + (it.r || 0) + ')' }, g);
        el('rect', { x: -2.4, y: -0.3, width: 4.8, height: 1.4, fill: '#ffffff', 'fill-opacity': 0.25, stroke: '#ffffff', 'stroke-width': 0.28 }, gg);
        for (let i = -1.6; i <= 1.6; i += 0.8) el('line', { x1: i, y1: -0.3, x2: i, y2: 1.1, stroke: '#ffffff', 'stroke-opacity': 0.5, 'stroke-width': 0.08 }, gg);
        break;
      }
      case 'mannequin': {
        // Training mannequin: a standing figure on a base, drawn upright whatever the pitch orientation
        const c = COLOUR[it.c] || COLOUR.yellow, x = it.x, y = it.y;
        el('ellipse', { cx: x, cy: y + 1.75, rx: 1.5, ry: 0.45, fill: '#000', 'fill-opacity': 0.3 }, g);
        el('path', { d: 'M' + (x - 0.35) + ',' + (y + 1.6) + ' L' + (x - 0.35) + ',' + (y + 0.9) + ' L' + (x - 1.25) + ',' + (y + 0.9) + ' L' + (x - 1.05) + ',' + (y - 1.15) + ' Q' + x + ',' + (y - 1.55) + ' ' + (x + 1.05) + ',' + (y - 1.15) + ' L' + (x + 1.25) + ',' + (y + 0.9) + ' L' + (x + 0.35) + ',' + (y + 0.9) + ' L' + (x + 0.35) + ',' + (y + 1.6) + ' Z', fill: c, stroke: '#1a1a1a', 'stroke-width': 0.18, 'stroke-linejoin': 'round' }, g);
        el('circle', { cx: x, cy: y - 2.05, r: 0.72, fill: c, stroke: '#1a1a1a', 'stroke-width': 0.18 }, g);
        el('rect', { x: x - 1.4, y: y + 1.55, width: 2.8, height: 0.45, rx: 0.2, fill: '#1a1a1a' }, g);
        el('rect', { x: x - 2, y: y - 3, width: 4, height: 5.2, fill: '#000', 'fill-opacity': 0 }, g); // easier to grab
        break;
      }
      case 'pass':
        el('path', { d: line(it.pts), fill: 'none', stroke: '#ffffff', 'stroke-width': 0.32, 'stroke-dasharray': '1 .7', 'marker-end': 'url(#' + ids.w + ')' }, g);
        break;
      case 'run':
        el('path', { d: line(it.pts), fill: 'none', stroke: '#f5c542', 'stroke-width': 0.36, 'marker-end': 'url(#' + ids.g + ')' }, g);
        break;
      case 'dribble':
        el('path', { d: wavy(it.pts), fill: 'none', stroke: '#ffffff', 'stroke-width': 0.3, 'stroke-linejoin': 'round', 'marker-end': 'url(#' + ids.w + ')' }, g);
        break;
      case 'p': {
        el('circle', { cx: it.x, cy: it.y + 0.3, r: 2.15, fill: '#000', 'fill-opacity': 0.25 }, g);
        el('circle', { cx: it.x, cy: it.y, r: 2.1, fill: TEAM[it.team] || TEAM.a, stroke: '#ffffff', 'stroke-width': 0.3 }, g);
        if (it.label) {
          const t = text(g, it.x, it.y + 0.6, it.label, 1.7, 700, 1, 0, FONT_B);
          if (it.team === 'n') t.setAttribute('fill', '#1a1a1a');
        }
        break;
      }
      case 'text':
        text(g, it.x, it.y + 0.6, String(it.label || ''), 1.8, 700, 0.95, 0, FONT_B).setAttribute('fill', COLOUR[it.c] || '#ffffff');
        break;
      case 'line':
        el('path', { d: line(it.pts), fill: 'none', stroke: COLOUR[it.c] || '#ffffff', 'stroke-width': 0.3, 'stroke-dasharray': it.dash ? '1 .7' : null }, g);
        break;
      case 'ball':
        el('circle', { cx: it.x, cy: it.y, r: 0.75, fill: '#ffffff', stroke: '#111111', 'stroke-width': 0.18 }, g);
        el('circle', { cx: it.x, cy: it.y, r: 0.28, fill: '#111111' }, g);
        break;
    }
    // Wide invisible stroke so lines are easy to tap in the editor
    if (it.pts) el('path', { d: line(it.pts), fill: 'none', stroke: '#000', 'stroke-opacity': 0, 'stroke-width': 2.2 }, g);
  }

  /**
   * Draw a diagram. Returns an <svg>. opts.caption = text along the bottom.
   * Every item is in a <g data-i="index"> so the editor can find it.
   */
  function draw(diagram, opts) {
    opts = opts || {};
    const d = diagram || {};
    const items = Array.isArray(d.items) ? d.items : [];
    const svg = el('svg', { viewBox: '0 0 120 80', class: 'pitch-svg', role: 'img', 'aria-label': opts.label || 'Pitch diagram' });
    fill(svg, d, opts);
    return svg;
  }

  /** Draw into an existing <svg> (keeps its event listeners). */
  function fill(svg, d, opts) {
    opts = opts || {};
    d = d || {};
    const items = Array.isArray(d.items) ? d.items : [];
    while (svg.firstChild) svg.removeChild(svg.firstChild);
    const n = ++uid, ids = { w: 'pw' + n, g: 'pg' + n };
    const defs = el('defs', {}, svg);
    [[ids.w, '#ffffff'], [ids.g, '#f5c542']].forEach(([id, c]) => {
      const m = el('marker', { id, viewBox: '0 0 10 10', refX: 7, refY: 5, markerWidth: 3.6, markerHeight: 3.6, orient: 'auto' }, defs);
      el('path', { d: 'M0,0 L10,5 L0,10 z', fill: c }, m);
    });
    el('rect', { x: 0, y: 0, width: 120, height: 80, fill: '#3a8c50' }, svg);
    for (let x = 0; x < 120; x += 7.5) el('rect', { x, y: 0, width: 3.75, height: 80, fill: '#42975a' }, svg);
    const L = { fill: 'none', stroke: '#ffffff', 'stroke-opacity': 0.9, 'stroke-width': 0.35 };
    const R = Array.isArray(d.rect) && d.rect.length === 4 ? d.rect : [10, 8, 100, 64];
    const [rx, ry, rw, rh] = R, kx = rw / 100, ky = rh / 64, mx = rx + rw / 2, my = ry + rh / 2;
    if (d.pitch !== 'none') el('rect', Object.assign({ x: rx, y: ry, width: rw, height: rh }, L), svg);
    if (d.pitch !== 'area' && d.pitch !== 'none') {
      el('line', Object.assign({ x1: mx, y1: ry, x2: mx, y2: ry + rh }, L), svg);
      el('circle', Object.assign({}, L, { cx: mx, cy: my, r: 7 * Math.min(kx, ky), 'stroke-opacity': 0.55 }), svg);
      const t = ry + 16 * ky, b = ry + 48 * ky, dx = 6 * kx, ar = 16 * ky;
      el('path', Object.assign({}, L, { d: 'M' + rx + ',' + t + ' H' + (rx + dx) + ' A' + ar + ',' + ar + ' 0 0 1 ' + (rx + dx) + ',' + b + ' H' + rx, 'stroke-opacity': 0.7 }), svg);
      el('path', Object.assign({}, L, { d: 'M' + (rx + rw) + ',' + t + ' H' + (rx + rw - dx) + ' A' + ar + ',' + ar + ' 0 0 0 ' + (rx + rw - dx) + ',' + b + ' H' + (rx + rw), 'stroke-opacity': 0.7 }), svg);
    }
    if (d.label) text(svg, 60, 5, String(d.label).toUpperCase(), 1.7, 800, 0.85, 0.28, FONT_B);
    if (opts.caption) text(svg, 60, 77.2, String(opts.caption).toUpperCase(), 2.3, 900, 1, 0.1);
    items.map((it, i) => [it, i]).sort((a, b) => (ORDER[a[0].t] || 0) - (ORDER[b[0].t] || 0) || a[1] - b[1]).forEach(([it, i]) => {
      const g = el('g', { 'data-i': i, class: 'pitch-item' }, svg);
      drawItem(g, it, ids);
    });
    svg._ids = ids;
    return svg;
  }

  /**
   * Moving diagrams (10 Nov 2026). Plays the arrows of a drawn diagram in order:
   * a player near the start of a run runs it, the ball near the start of a pass or dribble travels it
   * (with the dribbler), otherwise a token does. Call after draw()/fill(); make a new one after every fill.
   */
  function animate(svg, diagram, opts) {
    opts = opts || {};
    const items = diagram && Array.isArray(diagram.items) ? diagram.items : [];
    const moves = [];
    items.forEach((it, i) => { if (['pass', 'run', 'dribble'].includes(it.t) && Array.isArray(it.pts) && it.pts.length > 1) moves.push([it, i]); });
    let raf = 0, timer = 0, alive = true, playing = false;
    const pos = new Map();
    items.forEach((it, i) => { if (it.t === 'p' || it.t === 'ball') pos.set(i, [it.x, it.y]); });
    const temps = [];
    const groupOf = (i) => svg.querySelector('g.pitch-item[data-i="' + i + '"]');
    function nearest(kind, x, y, max) {
      let best = -1, bd = max;
      pos.forEach((p, i) => { if (items[i].t !== kind) return; const d = Math.hypot(p[0] - x, p[1] - y); if (d < bd) { bd = d; best = i; } });
      return best;
    }
    function setPos(i, x, y) {
      pos.set(i, [x, y]);
      const g = groupOf(i);
      if (g) g.setAttribute('transform', 'translate(' + (x - items[i].x).toFixed(2) + ' ' + (y - items[i].y).toFixed(2) + ')');
    }
    const plen = (pts) => pts.reduce((a, p, k) => (k ? a + Math.hypot(p[0] - pts[k - 1][0], p[1] - pts[k - 1][1]) : 0), 0);
    function along(pts, f) {
      let d = f * plen(pts);
      for (let k = 1; k < pts.length; k++) {
        const l = Math.hypot(pts[k][0] - pts[k - 1][0], pts[k][1] - pts[k - 1][1]);
        if (d <= l || k === pts.length - 1) { const t = l ? Math.min(1, d / l) : 1; return [pts[k - 1][0] + (pts[k][0] - pts[k - 1][0]) * t, pts[k - 1][1] + (pts[k][1] - pts[k - 1][1]) * t]; }
        d -= l;
      }
      return pts[pts.length - 1];
    }
    function token(x, y, run) {
      const g = el('g', { class: 'pitch-token' }, svg);
      if (run) el('circle', { cx: 0, cy: 0, r: 1.2, fill: '#f5c542', stroke: '#ffffff', 'stroke-width': 0.3 }, g);
      else { el('circle', { cx: 0, cy: 0, r: 0.75, fill: '#ffffff', stroke: '#111111', 'stroke-width': 0.18 }, g); el('circle', { cx: 0, cy: 0, r: 0.28, fill: '#111111' }, g); }
      g.setAttribute('transform', 'translate(' + x + ' ' + y + ')');
      g._x = x; g._y = y; g._run = !!run;
      temps.push(g);
      return g;
    }
    function dim(on) { moves.forEach(([, i]) => { const g = groupOf(i); if (g) g.style.opacity = on ? '0.25' : ''; }); }
    function reset() {
      cancelAnimationFrame(raf); clearTimeout(timer);
      temps.splice(0).forEach((g) => g.remove());
      items.forEach((it, i) => { if (pos.has(i)) { pos.set(i, [it.x, it.y]); const g = groupOf(i); if (g) g.removeAttribute('transform'); } });
      dim(false);
    }
    const ease = (t) => (t < 0.5 ? 2 * t * t : 1 - Math.pow(-2 * t + 2, 2) / 2);
    // Arrows of the same kind that don't follow on from each other play together (e.g. four lanes at once)
    const groups = [];
    moves.forEach((m) => {
      const g = groups[groups.length - 1], it = m[0];
      const chains = g && g.some(([o]) => Math.hypot(o.pts[o.pts.length - 1][0] - it.pts[0][0], o.pts[o.pts.length - 1][1] - it.pts[0][1]) < 6 || Math.hypot(o.pts[0][0] - it.pts[0][0], o.pts[0][1] - it.pts[0][1]) < 3);
      if (g && g[0][0].t === it.t && !chains && g.length < 8) g.push(m); else groups.push([m]);
    });
    function step(k) {
      if (!alive || !playing) return;
      if (k >= groups.length) {
        timer = setTimeout(() => {
          if (!playing) return;
          if (opts.loop) { reset(); dim(true); timer = setTimeout(() => step(0), 700); }
          else { playing = false; reset(); if (opts.onEnd) opts.onEnd(); }
        }, 1500);
        return;
      }
      const used = new Set();
      const near = (kind, x, y) => { let best = -1, bd = 4.5; pos.forEach((p, i) => { if (items[i].t !== kind || used.has(i)) return; const d = Math.hypot(p[0] - x, p[1] - y); if (d < bd) { bd = d; best = i; } }); if (best >= 0) used.add(best); return best; };
      // A temporary ball left by an earlier arrow is picked up again instead of making a new one
      const nearTemp = (run, x, y) => { let best = null, bd = 4.5; temps.forEach((g) => { if (g._run !== run || used.has(g)) return; const d = Math.hypot(g._x - x, g._y - y); if (d < bd) { bd = d; best = g; } }); if (best) used.add(best); return best; };
      let dur = 650;
      const tracks = groups[k].map(([it, i]) => {
        const pts = it.pts, [x0, y0] = pts[0], g = groupOf(i);
        dur = Math.max(dur, Math.min(2600, (plen(pts) / ({ pass: 34, run: 20, dribble: 14 })[it.t]) * 1000));
        const movers = [];
        if (it.t === 'run') { const p = near('p', x0, y0); movers.push(p >= 0 ? { i: p } : { g: nearTemp(true, x0, y0) || token(x0, y0, true) }); }
        else {
          const b = near('ball', x0, y0);
          movers.push(b >= 0 ? { i: b } : { g: nearTemp(false, x0, y0) || token(x0, y0, false) });
          if (it.t === 'dribble') { const p = near('p', x0, y0); if (p >= 0) movers.push({ i: p, keep: true }); }
        }
        movers.forEach((m) => { const p = m.i !== undefined ? pos.get(m.i) : [m.g._x, m.g._y]; m.off = [p[0] - x0, p[1] - y0]; });
        if (g) g.style.opacity = '1';
        return { pts, movers };
      });
      const t0 = performance.now();
      const tick = (now) => {
        if (!alive || !playing) return;
        const t = Math.min(1, (now - t0) / dur), e = ease(t);
        tracks.forEach(({ pts, movers }) => {
          const [x, y] = along(pts, e);
          movers.forEach((m) => {
            const k2 = m.keep ? 1 : 1 - e, nx = x + m.off[0] * k2, ny = y + m.off[1] * k2;
            if (m.i !== undefined) setPos(m.i, nx, ny); else { m.g._x = nx; m.g._y = ny; m.g.setAttribute('transform', 'translate(' + nx.toFixed(2) + ' ' + ny.toFixed(2) + ')'); }
          });
        });
        if (t < 1) raf = requestAnimationFrame(tick); else timer = setTimeout(() => step(k + 1), 300);
      };
      raf = requestAnimationFrame(tick);
    }
    return {
      has: moves.length > 0,
      play() { if (!moves.length) return false; reset(); playing = true; dim(true); timer = setTimeout(() => step(0), 350); return true; },
      stop() { playing = false; reset(); },
      destroy() { alive = false; playing = false; reset(); },
      get playing() { return playing; },
    };
  }

  window.Pitch = { draw, fill, drawItem, animate, el, TEAM, COLOUR };
})();
