/* MCIE Mail Block – administration */
(function () {
	var ex = {
		ip: '203.0.113.7 · 198.51.100.0/24 · 10.0.0.1 - 10.0.0.50 · 185.220.*.*',
		email: 'spam@exemple.com · @exemple.com · *@*.ru · /^[a-z]{12,}@gmail\\.com$/',
		nom: 'crypto · *bonus* · /^[A-Z ]{12,}$/',
		mot: 'casino · /viagra|cialis/i'
	};
	/* Type de règle : choix de correspondance et exemples */
	var radios = document.querySelectorAll('[data-type]');
	function majType() {
		var t = (document.querySelector('[data-type]:checked') || {}).value || 'ip';
		document.querySelectorAll('[data-mode]').forEach(function (p) { p.hidden = p.getAttribute('data-mode') !== t; });
		var e = document.querySelector('[data-exemple]'); if (e) { e.textContent = 'ex. ' + ex[t]; }
	}
	radios.forEach(function (r) { r.addEventListener('change', majType); });
	if (radios.length) { majType(); }
	/* Durée : date visible seulement pour « Jusqu'à une date » */
	document.querySelectorAll('[data-duree]').forEach(function (s) {
		var d = s.form.querySelector('[data-expire]');
		function maj() { if (d) { d.hidden = s.value !== 'date'; } }
		s.addEventListener('change', maj); maj();
	});
	/* Tout cocher */
	document.querySelectorAll('[data-tout]').forEach(function (c) {
		c.addEventListener('change', function () { c.closest('table').querySelectorAll('tbody input[type=checkbox]').forEach(function (b) { b.checked = c.checked; }); });
	});
	/* Confirmations */
	document.querySelectorAll('[data-confirmer]').forEach(function (a) {
		a.addEventListener('click', function (e) { if (!confirm(a.getAttribute('data-confirmer'))) { e.preventDefault(); } });
	});
	document.querySelectorAll('[data-confirmer-lot]').forEach(function (b) {
		b.addEventListener('click', function (e) {
			var s = b.form.querySelector('select[name=quoi]');
			if (s && s.value === 'supprimer' && !confirm('Supprimer les règles cochées ?')) { e.preventDefault(); }
		});
	});
	/* Tester la valeur saisie dans le formulaire de règle */
	document.querySelectorAll('[data-tester]').forEach(function (b) {
		b.addEventListener('click', function () {
			var f = b.form, t = (f.querySelector('[data-type]:checked') || {}).value, v = f.querySelector('[name=valeur]').value.trim();
			if (!v || v.charAt(0) === '/' || v.indexOf('*') > -1) { alert('Saisissez une valeur précise (pas un motif) pour la tester.'); return; }
			var u = new URL(location.href); u.search = '';
			u.searchParams.set('page', 'mciemb'); u.searchParams.set('onglet', 'tester'); u.searchParams.set('t_go', '1');
			u.searchParams.set({ ip: 't_ip', email: 't_email', nom: 't_nom', mot: 't_texte' }[t] || 't_texte', v);
			location.href = u.toString();
		});
	});
})();
