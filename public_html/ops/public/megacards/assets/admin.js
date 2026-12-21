/* Ops > Mega Cards admin helpers. No dialogs: delete asks again with a second button. */
(function () {
  'use strict';

  // "Select all" on the orders table
  var all = document.querySelector('[data-check-all]');
  if (all) {
    all.addEventListener('change', function () {
      document.querySelectorAll('[data-check]').forEach(function (c) { c.checked = all.checked; });
    });
  }

  // Delete: the ✕ reveals a "Yes, delete" button instead of a popup
  document.querySelectorAll('[data-confirm]').forEach(function (b) {
    b.addEventListener('click', function () {
      var yes = document.getElementById(b.getAttribute('data-confirm'));
      if (!yes) return;
      yes.hidden = !yes.hidden;
      if (!yes.hidden) yes.focus();
    });
  });

  // Photo picked: preview it in the slot straight away and jump to the name box
  document.querySelectorAll('[data-photo]').forEach(function (input) {
    input.addEventListener('change', function () {
      var id = input.getAttribute('data-photo');
      var file = input.files && input.files[0];
      if (!file) return;
      var img = document.querySelector('[data-preview="' + id + '"]');
      var empty = document.querySelector('[data-empty="' + id + '"]');
      if (img) {
        img.src = URL.createObjectURL(file);
        img.hidden = false;
      }
      if (empty) empty.hidden = true;
      var name = document.querySelector('[data-name="' + id + '"]');
      if (name) { name.focus(); if (!name.value) name.placeholder = 'Now type the card name'; }
    });
  });

  // Print buttons
  document.querySelectorAll('[data-print]').forEach(function (b) {
    b.addEventListener('click', function () { window.print(); });
  });
})();
