// Printable session plan: draw the pitch diagrams, then open the print dialog (Save as PDF).
(function () {
  'use strict';
  var el = document.getElementById('print-data');
  var stages = [];
  try { stages = JSON.parse(el ? el.textContent : '[]'); } catch (e) { stages = []; }
  if (window.Pitch) {
    document.querySelectorAll('.pp-pitch[data-stage]').forEach(function (box) {
      var s = stages[parseInt(box.getAttribute('data-stage'), 10)];
      if (!s) return;
      var svg = window.Pitch.draw(s.diagram, { caption: (s.word ? s.word + ' / ' : '') + (s.title || ''), label: (s.title || '') + ' pitch diagram' });
      box.appendChild(svg);
    });
  }
  var btn = document.getElementById('pp-print');
  if (btn) btn.addEventListener('click', function () { window.print(); });
  if (!/[?&]noprint/.test(location.search)) {
    var go = function () { setTimeout(function () { window.print(); }, 400); };
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(go); else window.addEventListener('load', go);
  }
})();
