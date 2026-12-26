/* MCIE Assistance : confirmation avant de clore, désactivation du bouton après envoi */
(function () {
  'use strict';
  document.querySelectorAll('.mciea form').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      var quoi = f.querySelector('input[name="quoi"]');
      if (quoi && quoi.value === 'clore' && !window.confirm('Clore définitivement ce ticket ?')) { e.preventDefault(); return; }
      var b = f.querySelector('button[type="submit"]');
      if (b) { setTimeout(function () { b.disabled = true; }, 0); }
    });
  });
  /* Note interne : le bouton change de libellé */
  var chk = document.querySelector('.mciea-reply input[name="interne"]');
  if (chk) {
    var btn = chk.form.querySelector('button[type="submit"]'), txt = btn.textContent;
    chk.addEventListener('change', function () { btn.textContent = chk.checked ? 'Enregistrer la note interne' : txt; });
  }
})();

/* Base de connaissances : suggestions pendant la saisie de l'objet d'un nouveau ticket */
(function () {
  'use strict';
  var input = document.querySelector('input[data-kb-suggest]'), box = document.getElementById('mciea-kb-sugg');
  if (!input || !box || !window.fetch) { return; }
  var t = null, last = '';
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function run() {
    var q = input.value.trim();
    if (q.length < 3) { box.hidden = true; box.innerHTML = ''; last = ''; return; }
    if (q === last) { return; }
    last = q;
    fetch(input.getAttribute('data-kb-suggest') + '&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : []; })
      .then(function (list) {
        if (q !== input.value.trim()) { return; }
        if (!list || !list.length) { box.hidden = true; box.innerHTML = ''; return; }
        box.innerHTML = '<p><b>Ces solutions peuvent vous aider avant d\'envoyer votre demande :</b></p><ul>' +
          list.map(function (a) { return '<li><a href="' + esc(a.url) + '" target="_blank" rel="noopener">' + esc(a.titre) + '</a> <span class="mciea-prio">' + esc(a.cat) + '</span></li>'; }).join('') + '</ul>';
        box.hidden = false;
      }).catch(function () {});
  }
  input.addEventListener('input', function () { clearTimeout(t); t = setTimeout(run, 350); });
  if (input.value.trim().length >= 3) { run(); }
})();
