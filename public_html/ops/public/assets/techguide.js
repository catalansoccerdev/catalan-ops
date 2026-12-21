// Technique guides: draw the practice diagrams (pitch.js).
(function () {
  'use strict';
  const dataEl = document.getElementById('guide-data');
  if (!dataEl || !window.Pitch) return;
  let stages = [];
  try { stages = JSON.parse(dataEl.textContent || '[]'); } catch (e) { return; }
  document.querySelectorAll('.tg-pitch[data-stage]').forEach(function (box) {
    const s = stages[parseInt(box.getAttribute('data-stage'), 10)];
    if (!s) return;
    const svg = window.Pitch.draw(s.diagram, { caption: (s.word ? s.word + ' / ' : '') + s.title, label: s.title + ' pitch diagram' });
    box.appendChild(svg);
    // Moving diagram: Play button on each practice pitch (10 Nov 2026)
    const anim = window.Pitch.animate ? window.Pitch.animate(svg, s.diagram, { onEnd: function () { btn.textContent = '\u25B6 Play'; } }) : null;
    if (!anim || !anim.has) return;
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'tg-play';
    btn.textContent = '\u25B6 Play';
    btn.addEventListener('click', function () { if (anim.playing) { anim.stop(); btn.textContent = '\u25B6 Play'; } else if (anim.play()) btn.textContent = '\u25A0 Stop'; });
    box.appendChild(btn);
  });
})();
