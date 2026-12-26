/**
 * MCIE Visio – application : tableau de bord, planification, pré-connexion, historique, mode invité.
 */
(function () {
	'use strict';
	var K = window.MCVKit;
	var root = document.getElementById('mcv-app');
	if (!K || !root || !K.startCall) { return; }
	var el = K.el, icon = K.icon, C = K.C;
	var cfg = null, me = null, current = null, call = null;

	/* ---------------- Utilitaires ---------------- */
	function uidFrom(text) {
		var m = String(text || '').trim().toLowerCase().match(/([a-z0-9]{3,}-[a-z0-9]{3,}-[a-z0-9]{3,})/);
		return m ? m[1] : '';
	}
	function go(h) { if (location.hash === h) { route(); } else { location.hash = h; } }
	function roomUrl(uid) { return (C.roomBase || '').replace('XXXXXXXX', uid); }
	function whenText(r) {
		var s = r.next ? r.next.start : r.start, e = r.next ? r.next.end : r.end;
		if (!s) { return r.kind === 'personal' ? 'Toujours ouverte' : 'Réunion immédiate'; }
		return K.dayShort(s) + ' · ' + K.time(s) + (e ? '–' + K.time(e) : '') + (r.recur && r.recur !== 'none' ? ' · ' + ({ daily: 'chaque jour', weekly: 'chaque semaine', monthly: 'chaque mois' }[r.recur] || '') : '');
	}
	function setTitle(t) { try { document.title = t + ' – ' + (document.title.split(' – ').slice(-1)[0] || ''); } catch (e) { /* */ } }
	function view(node) { if (call) { return; } K.clear(root).appendChild(node); window.scrollTo(0, 0); }
	function head(title, sub, actions) { return el('div', { class: 'mcv-head' }, el('div', null, el('h1', null, title), sub ? el('p', { class: 'mcv-muted' }, sub) : null), el('div', { class: 'mcv-head-a' }, actions)); }
	function put(parent, n) { if (n) { parent.appendChild(n); } }
	function loading() { view(el('div', { class: 'mcv-loading' }, 'Chargement…')); }
	function errView(e) { view(el('div', { class: 'mcv-card mcv-center' }, el('h2', null, 'Oups'), el('p', null, e.message || String(e)), el('p', null, el('button', { class: 'btn primary', type: 'button', onclick: function () { go('#/'); } }, 'Retour')))); }
	function tabs(active) {
		var t = [['#/', 'Réunions'], ['#/history', 'Historique'], ['#/join', 'Rejoindre avec un code']];
		return el('nav', { class: 'mcv-tabs' }, t.map(function (x) { return el('a', { href: x[0], class: x[0] === active ? 'is-on' : '' }, x[1]); }));
	}

	/* ---------------- Tableau de bord ---------------- */
	function card(r, kind) {
		var live = r.in > 0;
		var actions = el('div', { class: 'mcv-card-a' });
		actions.appendChild(el('button', { class: 'btn' + (live || kind === 'live' ? ' primary' : ''), type: 'button', onclick: function () { go('#/r/' + r.uid); } }, icon('video'), live ? 'Rejoindre' : (r.host ? 'Démarrer' : 'Ouvrir')));
		actions.appendChild(el('button', { class: 'mcv-iconbtn', type: 'button', title: 'Copier le lien', 'aria-label': 'Copier le lien', onclick: function () { K.copy(r.title + '\n' + r.url + (r.passcode ? '\nCode d\'accès : ' + r.passcode : ''), 'Invitation copiée'); } }, icon('link')));
		if (r.start) { actions.appendChild(el('a', { class: 'mcv-iconbtn', title: 'Ajouter à mon agenda (.ics)', 'aria-label': 'Ajouter à mon agenda', href: C.page + (C.page.indexOf('?') < 0 ? '?' : '&') + 'mcv_ics=' + encodeURIComponent(r.uid) }, icon('calendar'))); }
		if (r.can_edit && r.kind !== 'personal') { actions.appendChild(el('button', { class: 'mcv-iconbtn', type: 'button', title: 'Modifier', 'aria-label': 'Modifier', onclick: function () { go('#/edit/' + r.uid); } }, icon('edit'))); }
		if (r.host) { actions.appendChild(el('button', { class: 'mcv-iconbtn', type: 'button', title: 'Présence', 'aria-label': 'Présence', onclick: function () { go('#/att/' + r.uid); } }, icon('users'))); }
		if (r.can_edit && r.kind === 'scheduled') { actions.appendChild(el('button', { class: 'mcv-iconbtn', type: 'button', title: 'Annuler la réunion', 'aria-label': 'Annuler la réunion', onclick: function () { cancelRoom(r); } }, icon('trash'))); }
		if (kind === 'past' && r.kind !== 'personal') {
			if (r.can_edit) { actions.appendChild(el('button', { class: 'mcv-iconbtn', type: 'button', title: 'Supprimer la réunion', 'aria-label': 'Supprimer la réunion', onclick: function () { deleteRoom(r.uid, r.title); } }, icon('trash'))); }
			else { actions.appendChild(el('button', { class: 'mcv-iconbtn', type: 'button', title: 'Retirer de ma liste', 'aria-label': 'Retirer de ma liste', onclick: function () { hideRoom(r.uid, r.title); } }, icon('trash'))); }
		}
		var rs = null;
		if (r.rsvp && !r.host) {
			rs = el('div', { class: 'mcv-rsvp' }, [['yes', 'Oui'], ['maybe', 'Peut-être'], ['no', 'Non']].map(function (x) {
				return el('button', { class: 'mcv-chip' + (r.rsvp === x[0] ? ' is-on' : ''), type: 'button', onclick: function () { K.api('POST', 'rooms/' + r.uid + '/rsvp', { answer: x[0] }).then(function () { K.toast('Réponse enregistrée'); r.rsvp = x[0]; dashboard(true); }).catch(K.fail); } }, x[1]);
			}));
		}
		return el('article', { class: 'mcv-room' + (live ? ' is-live' : '') },
			el('div', { class: 'mcv-room-main' },
				el('h3', null, r.title, live ? el('span', { class: 'mcv-tag is-live' }, '● ' + r.in + ' en ligne') : null, r.access !== 'all' ? el('span', { class: 'mcv-tag', title: r.access === 'groups' ? 'Réservée à des groupes' : 'Sur invitation' }, icon('lock')) : null),
				el('p', { class: 'mcv-muted' }, whenText(r) + (r.owner && !r.owner_me ? ' · ' + r.owner.name : '')),
				r.description ? el('p', { class: 'mcv-desc' }, r.description) : null, rs),
			actions);
	}
	function deleteRoom(uid, title, after) {
		K.confirm('Supprimer « ' + title + ' » ?', 'La réunion, sa liste de présence et ses messages sont supprimés définitivement pour tout le monde.', 'Supprimer', true).then(function (ok) {
			if (ok) { K.api('DELETE', 'rooms/' + uid, null, { mode: 'delete' }).then(function () { K.toast('Réunion supprimée'); (after || function () { dashboard(true); })(); }).catch(K.fail); }
		});
	}
	function hideRoom(uid, title, after) {
		K.confirm('Retirer « ' + title + ' » de votre liste ?', 'La réunion reste visible pour les autres participants.', 'Retirer', true).then(function (ok) {
			if (ok) { K.api('POST', 'rooms/' + uid + '/hide', {}).then(function () { K.toast('Réunion retirée de votre liste'); (after || function () { dashboard(true); })(); }).catch(K.fail); }
		});
	}
	function cancelRoom(r) {
		K.confirm('Annuler « ' + r.title + ' » ?', 'Les invités seront prévenus par courriel.' + (r.recur && r.recur !== 'none' ? ' Toutes les occurrences seront annulées.' : ''), 'Annuler la réunion', true).then(function (ok) {
			if (ok) { K.api('DELETE', 'rooms/' + r.uid).then(function () { K.toast('Réunion annulée'); dashboard(true); }).catch(K.fail); }
		});
	}
	function section(title, list, kind, empty) {
		if (!list.length && !empty) { return null; }
		return el('section', { class: 'mcv-sec' }, el('h2', null, title), list.length ? list.map(function (r) { return card(r, kind); }) : el('p', { class: 'mcv-muted' }, empty));
	}

	function dashboard(quiet, scope) {
		current = 'dash';
		if (!quiet) { loading(); }
		setTitle('Visio');
		K.api('GET', 'dashboard', null, { scope: scope || '' }).then(function (d) {
			if (current !== 'dash') { return; }
			var p = d.personal;
			var actions = [];
			if (me.can_create) {
				actions.push(el('button', { class: 'btn primary', type: 'button', onclick: instant }, icon('video'), 'Réunion immédiate'));
				actions.push(el('button', { class: 'btn', type: 'button', onclick: function () { go('#/new'); } }, icon('calendar'), 'Planifier'));
			}
			var box = el('div', { class: 'mcv-wrap' }, head('Visioconférence', me.name, actions), tabs('#/'));
			if (!cfg.https) { box.appendChild(el('div', { class: 'mcv-alert' }, icon('shield'), ' Cette page n\'est pas en HTTPS : le navigateur bloquera la caméra et le micro.')); }
			var quick = el('div', { class: 'mcv-quick' });
			var code = el('input', { type: 'text', placeholder: 'Code ou lien de réunion', 'aria-label': 'Code ou lien de réunion' });
			function joinCode() { var u = uidFrom(code.value); if (!u) { K.toast('Code de réunion invalide (exemple : abc-defg-hij).', 'err'); return; } go('#/r/' + u); }
			code.addEventListener('keydown', function (e) { if (e.key === 'Enter') { joinCode(); } });
			quick.appendChild(el('div', { class: 'mcv-quick-j' }, code, el('button', { class: 'btn', type: 'button', onclick: joinCode }, 'Rejoindre')));
			if (p) { quick.appendChild(el('div', { class: 'mcv-quick-p' }, el('div', null, el('b', null, 'Ma salle personnelle'), el('small', { class: 'mcv-muted' }, p.url.replace(/^https?:\/\//, ''))),
				el('div', { class: 'mcv-card-a' }, el('button', { class: 'btn', type: 'button', onclick: function () { go('#/r/' + p.uid); } }, 'Ouvrir'), el('button', { class: 'mcv-iconbtn', type: 'button', 'aria-label': 'Copier le lien', title: 'Copier le lien', onclick: function () { K.copy(p.url, 'Lien copié'); } }, icon('link')), el('button', { class: 'mcv-iconbtn', type: 'button', 'aria-label': 'Réglages', title: 'Réglages de ma salle', onclick: function () { go('#/edit/' + p.uid); } }, icon('settings'))))); }
			box.appendChild(quick);
			put(box, section('En cours', d.live, 'live'));
			put(box, section(scope === 'all' ? 'Toutes les réunions à venir' : 'À venir', d.upcoming, 'up', 'Aucune réunion planifiée.' + (me.can_create ? '' : ' Vous pouvez rejoindre une réunion avec son lien.')));
			if (d.past.length) { put(box, section('Réunions récentes', d.past, 'past')); }
			if (me.admin) { box.appendChild(el('p', { class: 'mcv-foot' }, el('button', { class: 'mcv-linkbtn', type: 'button', onclick: function () { dashboard(false, scope === 'all' ? '' : 'all'); } }, scope === 'all' ? 'Voir mes réunions' : 'Voir toutes les réunions (administrateur)'))); }
			view(box);
		}).catch(errView);
	}

	function instant() {
		K.api('POST', 'rooms', { mode: 'instant' }).then(function (r) { go('#/r/' + r.room.uid); }).catch(K.fail);
	}

	/* ---------------- Planification / modification ---------------- */
	function form(uid) {
		current = 'form';
		loading();
		var p = uid ? K.api('GET', 'rooms/' + uid).then(function (r) { return r.room; }) : Promise.resolve(null);
		Promise.all([p, K.api('GET', 'groups').catch(function () { return { groups: {} }; })]).then(function (res) {
			if (current !== 'form') { return; }
			var r = res[0], groups = res[1].groups || {}, edit = !!r, personal = r && r.kind === 'personal';
			if (!edit && !me.can_create) { return errView(new Error('La création de réunions est réservée aux organisateurs.')); }
			setTitle(edit ? 'Modifier la réunion' : 'Planifier une réunion');
			var st;
			if (r && r.start) { st = K.parts(r.start); } else { var d = new Date(Date.now() + 3600000); d.setMinutes(d.getMinutes() < 30 ? 30 : 60, 0, 0); st = K.parts(d.toISOString()); }
			var dur = r && r.start && r.end ? K.minutes(r.start, r.end) : (cfg.duration || 60);
			var f = {};
			function field(label, input, hint) { return el('label', { class: 'mcv-field' }, el('span', { class: 'mcv-label' }, label), input, hint ? el('small', { class: 'mcv-muted' }, hint) : null); }
			function chk(key, label, val) { var i = el('input', { type: 'checkbox', checked: !!val }); f[key] = i; return el('label', { class: 'mcv-check' }, i, label); }
			function sel(key, opts, val) { var s = el('select', null, opts.map(function (o) { return el('option', { value: o[0], selected: String(o[0]) === String(val) }, o[1]); })); f[key] = s; return s; }
			f.title = el('input', { type: 'text', value: personal ? r.title : (r ? r.title : ''), maxlength: 190, placeholder: 'Ex. : Point d\'équipe' });
			f.description = el('textarea', { rows: 3, placeholder: 'Ordre du jour, documents…', maxlength: 3000 }); f.description.value = r ? r.description : '';
			f.date = el('input', { type: 'date', value: st.date }); f.time = el('input', { type: 'time', value: st.time, step: 300 });
			f.duration = sel('duration', [[15, '15 min'], [30, '30 min'], [45, '45 min'], [60, '1 h'], [90, '1 h 30'], [120, '2 h'], [180, '3 h'], [240, '4 h'], [480, '8 h']].concat([15, 30, 45, 60, 90, 120, 180, 240, 480].indexOf(dur) < 0 ? [[dur, K.durText(dur)]] : []), dur);
			f.recur = sel('recur', [['none', 'Aucune'], ['daily', 'Tous les jours'], ['weekly', 'Toutes les semaines'], ['monthly', 'Tous les mois']], r ? r.recur : 'none');
			f.until = el('input', { type: 'date', value: r && r.until || '' });
			f.access = sel('access', [['all', 'Tous les comptes de l\'intranet'], ['groups', 'Groupes choisis'], ['invited', 'Invités seulement']], r ? r.access : 'all');
			f.lobby = sel('lobby', [[0, 'Entrée directe'], [1, 'Salle d\'attente pour les invités externes'], [2, 'Salle d\'attente pour tout le monde']], r ? r.lobby : cfg.lobby_default);
			f.passcode = el('input', { type: 'text', value: r && r.passcode || '', maxlength: 32, placeholder: 'Facultatif', autocomplete: 'off' });
			f.share = sel('share', [['all', 'Tous les participants'], ['host', 'Organisateurs seulement']], r ? r.share : 'all');
			f.max_p = el('input', { type: 'number', min: 0, max: 500, value: r ? r.max_p : 0 });

			/* invités : groupes, personnes, courriels externes */
			var sel_groups = (r && r.groups ? r.groups : []).slice(), invitees = (r && r.invitees ? r.invitees : []).slice();
			var gBox = el('div', { class: 'mcv-chips' }), iBox = el('div', { class: 'mcv-chips' });
			function drawG() {
				K.clear(gBox);
				sel_groups.forEach(function (cn) { gBox.appendChild(el('span', { class: 'mcv-chip is-on' }, cn, el('button', { type: 'button', 'aria-label': 'Retirer ' + cn, onclick: function () { sel_groups.splice(sel_groups.indexOf(cn), 1); drawG(); } }, icon('x')), groups[cn] ? el('small', null, ' ' + groups[cn].n) : null)); });
				if (!sel_groups.length) { gBox.appendChild(el('small', { class: 'mcv-muted' }, 'Aucun groupe sélectionné.')); }
			}
			function drawI() {
				K.clear(iBox);
				invitees.forEach(function (i, n) { iBox.appendChild(el('span', { class: 'mcv-chip' }, K.avatar(i, 'xs'), i.name || i.email, i.role === 'cohost' ? el('small', null, ' co-org.') : null,
					el('button', { type: 'button', 'aria-label': 'Retirer', onclick: function () { invitees.splice(n, 1); drawI(); } }, icon('x')))); });
				if (!invitees.length) { iBox.appendChild(el('small', { class: 'mcv-muted' }, 'Personne d\'invité pour l\'instant.')); }
			}
			function addInv(i) {
				if (invitees.some(function (x) { return (i.user_id && x.user_id === i.user_id) || (!i.user_id && x.email && x.email === i.email); })) { return; }
				invitees.push(i); drawI();
			}
			var gSel = el('select', { 'aria-label': 'Ajouter un groupe' }, el('option', { value: '' }, '+ Ajouter un groupe…'), Object.keys(groups).sort().map(function (cn) { return el('option', { value: cn }, cn + (groups[cn].desc ? ' – ' + groups[cn].desc : '') + ' (' + groups[cn].n + ')'); }));
			gSel.addEventListener('change', function () { if (gSel.value && sel_groups.indexOf(gSel.value) < 0) { sel_groups.push(gSel.value); drawG(); } gSel.value = ''; });
			var impSel = el('select', { 'aria-label': 'Inviter tous les membres d\'un groupe' }, el('option', { value: '' }, 'Inviter les membres d\'un groupe…'), Object.keys(groups).sort().map(function (cn) { return el('option', { value: cn }, cn + ' (' + groups[cn].n + ')'); }));
			impSel.addEventListener('change', function () {
				var cn = impSel.value; impSel.value = ''; if (!cn) { return; }
				K.api('GET', 'groups/' + cn + '/members').then(function (r2) { r2.members.forEach(function (m) { if (m.id !== me.id) { addInv({ user_id: m.id, name: m.name, ini: m.ini, av: m.av, role: 'participant' }); } }); K.toast(r2.members.length + ' membre(s) du groupe « ' + cn + ' » ajouté(s).'); }).catch(K.fail);
			});
			/* carnet de contacts : groupes (LDAP du Synology, rôles WordPress) → personnes à cocher */
			function openBook() {
				K.api('GET', 'directory').then(function (d) {
					var cur = 'all', picked = {}, q = '';
					var list = el('div', { class: 'mcv-book-list' }), side = el('div', { class: 'mcv-book-groups', role: 'listbox', 'aria-label': 'Groupes' });
					var info = el('div', { class: 'mcv-book-info' }), cnt = el('span', { class: 'mcv-muted' });
					var qi = el('input', { type: 'search', placeholder: 'Filtrer par nom, identifiant ou courriel', 'aria-label': 'Filtrer les contacts' });
					var role = el('select', { 'aria-label': 'Rôle des invités' }, el('option', { value: 'participant' }, 'Participants'), el('option', { value: 'cohost' }, 'Co-organisateurs'));
					var gAll = [{ k: 'all', name: 'Tous les contacts', desc: '', type: 'all', n: d.users.length }].concat(d.groups);
					function members() {
						var ql = q.toLowerCase();
						return d.users.filter(function (u) { return u.id !== me.id && (cur === 'all' || u.g.indexOf(cur) >= 0) && (!ql || (u.name + ' ' + u.email).toLowerCase().indexOf(ql) >= 0); });
					}
					function drawSide() {
						K.clear(side);
						gAll.forEach(function (g) {
							side.appendChild(el('button', { type: 'button', role: 'option', 'aria-selected': g.k === cur ? 'true' : 'false', class: 'mcv-book-g' + (g.k === cur ? ' is-on' : ''), onclick: function () { cur = g.k; drawSide(); drawList(); } },
								el('span', null, g.name, g.type === 'role' ? el('small', null, ' WordPress') : null), el('small', null, String(g.n))));
						});
					}
					function updCnt() { var n = Object.keys(picked).length; cnt.textContent = n ? n + ' sélectionné(s)' : 'Aucune sélection'; }
					function drawList() {
						K.clear(list); K.clear(info);
						var g = gAll.filter(function (x) { return x.k === cur; })[0], m = members();
						if (g && g.desc) { info.appendChild(el('small', { class: 'mcv-muted' }, g.desc)); }
						if (g && g.total > g.n) { info.appendChild(el('small', { class: 'mcv-muted' }, (g.total - g.n) + ' membre(s) du groupe LDAP n\'ont pas encore de compte sur le site (ils apparaissent après leur première connexion ou la synchronisation).')); }
						if (g && g.type === 'ldap') { info.appendChild(el('button', { type: 'button', class: 'mcv-linkbtn', onclick: function () { if (sel_groups.indexOf(g.cn) < 0) { sel_groups.push(g.cn); drawG(); } f.access.value = 'groups'; sync(); K.toast('Réunion ouverte au groupe « ' + g.cn + ' » (sans liste d\'invités).'); } }, 'Ouvrir la réunion à tout le groupe')); }
						var all = el('label', { class: 'mcv-book-row is-all' }, el('input', { type: 'checkbox', 'aria-label': 'Tout cocher' }), el('strong', null, 'Tout cocher (' + m.length + ')'));
						all.firstChild.checked = m.length > 0 && m.every(function (u) { return picked[u.id]; });
						all.firstChild.addEventListener('change', function () { m.forEach(function (u) { if (all.firstChild.checked) { picked[u.id] = u; } else { delete picked[u.id]; } }); drawList(); updCnt(); });
						list.appendChild(all);
						m.forEach(function (u) {
							var c = el('input', { type: 'checkbox' }); c.checked = !!picked[u.id];
							c.addEventListener('change', function () { if (c.checked) { picked[u.id] = u; } else { delete picked[u.id]; } updCnt(); });
							list.appendChild(el('label', { class: 'mcv-book-row' }, c, K.avatar(u, 'xs'), el('span', null, u.name, el('small', null, u.email ? ' ' + u.email : ''))));
						});
						if (!m.length) { list.appendChild(el('p', { class: 'mcv-muted' }, 'Aucun contact.')); }
					}
					qi.addEventListener('input', function () { q = qi.value.trim(); drawList(); });
					drawSide(); drawList(); updCnt();
					K.modal('Carnet de contacts', el('div', { class: 'mcv-book' }, side, el('div', { class: 'mcv-book-main' }, qi, info, list, el('div', { class: 'mcv-book-bar' }, cnt, role))),
						[{ label: 'Fermer' }, { label: 'Inviter la sélection', primary: true, onclick: function () {
							var ids = Object.keys(picked); if (!ids.length) { K.toast('Cochez au moins une personne.'); return false; }
							ids.forEach(function (id) { var u = picked[id]; addInv({ user_id: u.id, name: u.name, ini: u.ini, av: u.av, role: role.value }); });
							K.toast(ids.length + ' personne(s) ajoutée(s) aux invités.');
						} }], 'is-wide');
				}).catch(K.fail);
			}
			var bookBtn = el('button', { type: 'button', class: 'btn' }, icon('users'), 'Carnet de contacts…');
			bookBtn.addEventListener('click', openBook);
			var search = el('input', { type: 'search', placeholder: 'Rechercher une personne ou saisir un courriel externe', 'aria-label': 'Rechercher un invité', autocomplete: 'off' });
			var results = el('div', { class: 'mcv-results', hidden: true }), tmr = 0;
			search.addEventListener('input', function () {
				clearTimeout(tmr); var q = search.value.trim();
				if (q.length < 2) { results.hidden = true; return; }
				tmr = setTimeout(function () {
					K.api('GET', 'users', null, { q: q }).then(function (r2) {
						K.clear(results);
						r2.users.forEach(function (u) { results.appendChild(el('button', { type: 'button', class: 'mcv-result', onclick: function () { addInv({ user_id: u.id, name: u.name, ini: u.ini, av: u.av, role: 'participant' }); search.value = ''; results.hidden = true; } }, K.avatar(u, 'xs'), el('span', null, u.name, u.login ? el('small', null, ' ' + u.login) : null))); });
						if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(q)) { results.appendChild(el('button', { type: 'button', class: 'mcv-result', onclick: function () { addInv({ user_id: 0, email: q, name: q, role: 'participant' }); search.value = ''; results.hidden = true; } }, icon('mail'), el('span', null, 'Inviter ' + q + ' (externe)'))); }
						results.hidden = !results.children.length;
					}).catch(function () { /* */ });
				}, 220);
			});
			search.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); var q = search.value.trim(); if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(q)) { addInv({ user_id: 0, email: q, name: q, role: 'participant' }); search.value = ''; results.hidden = true; } else if (results.firstChild) { results.firstChild.click(); } } });
			drawG(); drawI();

			var opts = el('div', { class: 'mcv-checks' },
				chk('guests', 'Autoriser les invités externes (sans compte)', r ? r.guests : cfg.guests),
				chk('mute_entry', 'Micro coupé à l\'arrivée', r ? r.mute_entry : 0), chk('video_off_entry', 'Caméra coupée à l\'arrivée', r ? r.video_off_entry : 0),
				chk('chat', 'Chat activé', r ? r.chat : 1), chk('allow_record', 'Autoriser l\'enregistrement par les organisateurs', r ? r.allow_record : 1),
				chk('notify', 'Prévenir les invités par courriel (avec fichier agenda)', 1));
			if (!cfg.guests) { f.guests.disabled = true; f.guests.checked = false; }

			var when = el('div', { class: 'mcv-grid3' }, field('Date', f.date), field('Heure', f.time), field('Durée', f.duration));
			var rec = el('div', { class: 'mcv-grid2' }, field('Répétition', f.recur), field('Jusqu\'au', f.until, 'Facultatif'));
			var scheduled = !personal && (!r || r.kind === 'scheduled');
			var acc = el('div', null,
				field('Qui peut rejoindre ?', f.access), el('div', { class: 'mcv-field', id: 'mcv-grp' }, el('span', { class: 'mcv-label' }, 'Groupes autorisés (annuaire LDAP)'), gSel, gBox));
			function sync() { acc.lastChild.hidden = f.access.value !== 'groups'; f.until.disabled = f.recur.value === 'none'; }
			f.access.addEventListener('change', sync); f.recur.addEventListener('change', sync); sync();

			var fm = el('form', { class: 'mcv-card mcv-formcard', novalidate: true },
				field(personal ? 'Nom de la salle' : 'Titre', f.title),
				scheduled ? when : null, scheduled ? rec : null,
				field('Description', f.description),
				el('h3', null, 'Participants'), acc,
				field('Inviter des personnes', el('div', null, search, results)), iBox, el('div', { class: 'mcv-grid2' }, impSel, bookBtn),
				el('h3', null, 'Sécurité et règles'),
				el('div', { class: 'mcv-grid2' }, field('Salle d\'attente', f.lobby), field('Code d\'accès', f.passcode, 'Demandé à l\'entrée, sauf aux organisateurs.')),
				el('div', { class: 'mcv-grid2' }, field('Partage d\'écran', f.share), field('Participants maximum', f.max_p, '0 = limite du moteur (' + cfg.max + ').')),
				opts,
				el('div', { class: 'mcv-form-a' }, el('button', { class: 'btn', type: 'button', onclick: function () { go('#/'); } }, 'Annuler'), el('button', { class: 'btn primary', type: 'submit' }, r ? 'Enregistrer' : (scheduled ? 'Planifier la réunion' : 'Créer'))));
			fm.addEventListener('submit', function (e) {
				e.preventDefault();
				var data = { title: f.title.value.trim(), description: f.description.value, access: f.access.value, groups: sel_groups, lobby: +f.lobby.value, passcode: f.passcode.value, share: f.share.value, max_p: +f.max_p.value || 0,
					guests: f.guests.checked, mute_entry: f.mute_entry.checked, video_off_entry: f.video_off_entry.checked, chat: f.chat.checked, allow_record: f.allow_record.checked, notify: f.notify.checked,
					invitees: invitees.map(function (i) { return { user_id: i.user_id || 0, email: i.email || '', name: i.name || '', role: i.role || 'participant' }; }) };
				if (!data.title) { K.toast('Donnez un titre à la réunion.', 'err'); f.title.focus(); return; }
				if (scheduled) {
					if (!f.date.value || !f.time.value) { K.toast('Indiquez la date et l\'heure.', 'err'); return; }
					data.date = f.date.value; data.time = f.time.value; data.duration = +f.duration.value; data.recur = f.recur.value; data.until = f.until.value;
					if (data.recur !== 'none' && data.until && data.until < data.date) { K.toast('La date de fin de répétition précède la réunion.', 'err'); return; }
				}
				if (!r) { data.mode = 'scheduled'; }
				var btn = fm.querySelector('button[type=submit]'); btn.disabled = true;
				K.api(r ? 'PUT' : 'POST', r ? 'rooms/' + r.uid : 'rooms', data).then(function (res) {
					K.toast(r ? 'Réunion enregistrée' : 'Réunion planifiée' + (res.mails ? ' · ' + res.mails + ' invitation(s) envoyée(s)' : ''));
					if (!r) { return showCreated(res.room); }
					go('#/');
				}).catch(function (er) { btn.disabled = false; K.fail(er); });
			});
			view(el('div', { class: 'mcv-wrap is-narrow' }, head(edit ? (personal ? 'Ma salle personnelle' : 'Modifier la réunion') : 'Planifier une réunion'), fm));
		}).catch(errView);
	}
	function showCreated(r) {
		var invite = r.title + '\n' + K.dateTime(r.start) + '\n' + r.url + (r.passcode ? '\nCode d\'accès : ' + r.passcode : '');
		view(el('div', { class: 'mcv-wrap is-narrow' }, el('div', { class: 'mcv-card mcv-center' }, el('h2', null, 'Réunion planifiée ✓'), el('p', null, el('b', null, r.title), el('br'), whenText(r)),
			el('pre', { class: 'mcv-invite' }, invite),
			el('div', { class: 'mcv-form-a is-center' }, el('button', { class: 'btn', type: 'button', onclick: function () { K.copy(invite, 'Invitation copiée'); } }, icon('copy'), 'Copier l\'invitation'),
				el('a', { class: 'btn', href: C.page + (C.page.indexOf('?') < 0 ? '?' : '&') + 'mcv_ics=' + encodeURIComponent(r.uid) }, icon('calendar'), 'Fichier agenda'),
				el('button', { class: 'btn primary', type: 'button', onclick: function () { go('#/'); } }, 'Terminer')))));
	}

	/* ---------------- Historique et présence ---------------- */
	function history() {
		current = 'hist'; loading(); setTitle('Historique');
		K.api('GET', 'history').then(function (h) {
			if (current !== 'hist') { return; }
			function row(x, host) {
				var min = K.minutes(x.from, x.to);
				return el('div', { class: 'mcv-hrow' }, el('div', null, el('b', null, x.title), el('small', { class: 'mcv-muted' }, K.dateTime(x.from) + ' · ' + K.durText(min) + (host ? ' · ' + x.people + ' participant' + (x.people > 1 ? 's' : '') : ''))),
					el('div', { class: 'mcv-head-a' },
						host ? el('button', { class: 'btn', type: 'button', onclick: function () { go('#/att/' + x.uid); } }, icon('users'), 'Présence') : null,
						x.kind === 'personal' ? null : (host
							? el('button', { class: 'btn', type: 'button', title: 'Supprimer la réunion', onclick: function () { deleteRoom(x.uid, x.title, history); } }, icon('trash'), 'Supprimer')
							: el('button', { class: 'btn', type: 'button', title: 'Retirer de ma liste', onclick: function () { hideRoom(x.uid, x.title, history); } }, icon('trash'), 'Retirer'))));
			}
			view(el('div', { class: 'mcv-wrap' }, head('Historique'), tabs('#/history'),
				el('section', { class: 'mcv-sec' }, el('h2', null, 'Réunions que j\'ai organisées'), h.hosted.length ? h.hosted.map(function (x) { return row(x, true); }) : el('p', { class: 'mcv-muted' }, 'Aucune réunion tenue.')),
				el('section', { class: 'mcv-sec' }, el('h2', null, 'Réunions auxquelles j\'ai participé'), h.attended.length ? h.attended.map(function (x) { return row(x, false); }) : el('p', { class: 'mcv-muted' }, 'Aucune participation.'))));
		}).catch(errView);
	}
	function attendance(uid) {
		current = 'att'; loading();
		K.api('GET', 'rooms/' + uid + '/attendance').then(function (a) {
			if (current !== 'att') { return; }
			setTitle('Présence – ' + a.title);
			var rows = a.rows;
			var role = { host: 'Organisateur', cohost: 'Co-organisateur', participant: 'Participant' };
			var tbl = el('table', { class: 'mcv-table' }, el('thead', null, el('tr', null, ['Nom', 'Courriel', 'Groupes', 'Arrivée', 'Départ', 'Durée', 'Salle'].map(function (h) { return el('th', null, h); }))),
				el('tbody', null, rows.map(function (p) {
					return el('tr', null, el('td', null, p.name, p.guest ? el('span', { class: 'mcv-tag' }, 'Invité') : null, p.role !== 'participant' ? el('span', { class: 'mcv-tag is-host' }, role[p.role]) : null), el('td', null, p.email || '—'),
						el('td', null, p.groups || '—'), el('td', null, K.dateTime(p.from)), el('td', null, p.live ? 'en ligne' : K.time(p.to)), el('td', null, K.durText(p.minutes)), el('td', null, p.room || 'Principale'));
				})));
			view(el('div', { class: 'mcv-wrap' }, head('Présence', a.title, [el('button', { class: 'btn', type: 'button', onclick: function () { go('#/history'); } }, 'Retour'),
				el('button', { class: 'btn primary', type: 'button', disabled: !rows.length, onclick: function () {
					K.csv([['Nom', 'Identifiant', 'Courriel', 'Groupes', 'Invité externe', 'Rôle', 'Salle', 'Arrivée', 'Départ', 'Minutes']].concat(rows.map(function (p) { return [p.name, p.login, p.email, p.groups, p.guest ? 'oui' : 'non', p.role, p.room || 'Principale', K.dateTime(p.from), p.live ? '' : K.dateTime(p.to), p.minutes]; })), 'presence-' + uid + '.csv');
				} }, icon('download'), 'Exporter en CSV')]),
				rows.length ? el('div', { class: 'mcv-tablewrap' }, tbl) : el('p', { class: 'mcv-muted' }, 'Personne ne s\'est encore connecté.')));
		}).catch(errView);
	}

	/* ---------------- Rejoindre avec un code ---------------- */
	function joinPage() {
		current = 'joinp'; setTitle('Rejoindre');
		var code = el('input', { type: 'text', placeholder: 'abc-defg-hij ou lien complet', 'aria-label': 'Code de réunion' });
		function ok() { var u = uidFrom(code.value); if (!u) { K.toast('Code invalide.', 'err'); return; } go('#/r/' + u); }
		code.addEventListener('keydown', function (e) { if (e.key === 'Enter') { ok(); } });
		view(el('div', { class: 'mcv-wrap is-narrow' }, head('Rejoindre une réunion'), tabs('#/join'), el('div', { class: 'mcv-card' }, el('label', { class: 'mcv-field' }, el('span', { class: 'mcv-label' }, 'Code ou lien de la réunion'), code), el('div', { class: 'mcv-form-a' }, el('button', { class: 'btn primary', type: 'button', onclick: ok }, 'Continuer')))));
		code.focus();
	}

	/* ---------------- Pré-connexion ---------------- */
	function prejoin(uid) {
		current = 'pre'; loading();
		var info, joined = false, stream = null, mic = null, cam = null, devs = { mic: true, cam: true };
		K.api('GET', 'rooms/' + uid + '/info').then(function (i) {
			if (current !== 'pre') { return; }
			info = i;
			setTitle(i.title);
			if (!i.ok) { return deny(i); }
			screen();
		}).catch(errView);

		function deny(i) {
			var login = i.why === 'login';
			view(el('div', { class: 'mcv-wrap is-narrow' }, el('div', { class: 'mcv-card mcv-center' }, icon('lock'), el('h2', null, i.title || 'Réunion'), el('p', null, i.message || 'Accès refusé.'),
				login ? el('p', null, el('a', { class: 'btn primary', href: C.page ? (C.page + '#/r/' + uid) : '#' }, 'Se connecter')) : null,
				me ? el('p', null, el('button', { class: 'btn', type: 'button', onclick: function () { go('#/'); } }, 'Retour')) : null)));
		}
		function stopPreview() { if (joined) { return; } if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); } stream = mic = cam = null; }

		function screen() {
			var guest = !me;
			var vid = el('video', { autoplay: true, muted: true, playsinline: true });
			var ph = el('div', { class: 'mcv-pre-ph' }, K.avatar({ name: me ? me.name : 'Invité', ini: me ? me.ini : '', av: me ? me.av : '' }, 'xl'));
			var prev = el('div', { class: 'mcv-pre-video no-video' }, vid, ph);
			var micB = el('button', { class: 'mcv-cb', type: 'button' }), camB = el('button', { class: 'mcv-cb', type: 'button' });
			var name = el('input', { type: 'text', maxlength: 60, placeholder: 'Votre nom', value: K.pref('guestname') || '', 'aria-label': 'Votre nom' });
			var code = el('input', { type: 'text', maxlength: 32, placeholder: 'Code d\'accès', autocomplete: 'off', 'aria-label': 'Code d\'accès' });
			var msg = el('p', { class: 'mcv-muted mcv-pre-msg' });
			var want = { a: !info.mute_entry && K.pref('premic') !== false, v: !info.video_off_entry && K.pref('precam') !== false };
			function draw() {
				K.clear(micB).appendChild(icon(want.a && mic ? 'mic' : 'micoff')); micB.appendChild(el('span', { class: 'mcv-cb-l' }, want.a && mic ? 'Micro actif' : 'Micro coupé'));
				K.clear(camB).appendChild(icon(want.v && cam ? 'cam' : 'camoff')); camB.appendChild(el('span', { class: 'mcv-cb-l' }, want.v && cam ? 'Caméra active' : 'Caméra coupée'));
				micB.classList.toggle('is-off', !(want.a && mic)); camB.classList.toggle('is-off', !(want.v && cam));
				prev.classList.toggle('no-video', !(want.v && cam));
			}
			function acquire(kind) {
				var p = K.pref('prefs') || {};
				return K.getMedia(kind === 'a' ? 'audio' : 'video', kind === 'a' ? p.mic : p.cam, p).then(function (t) {
					if (kind === 'a') { mic = t; } else { cam = t; vid.srcObject = new MediaStream([t]); }
					stream = new MediaStream([mic, cam].filter(Boolean)); msg.textContent = '';
				}).catch(function (e) { msg.textContent = (e && e.message && /HTTPS/.test(e.message)) ? e.message : 'Autorisez l\'accès à ' + (kind === 'a' ? 'votre micro' : 'votre caméra') + ' dans le navigateur pour être vu(e) ou entendu(e), ou choisissez un autre périphérique. Vous pouvez aussi entrer sans.'; });
			}
			/* choix du micro, de la caméra et du haut-parleur */
			var selM = el('select', { 'aria-label': 'Micro' }), selC = el('select', { 'aria-label': 'Caméra' }), selS = el('select', { 'aria-label': 'Haut-parleur' });
			var devBox = el('div', { class: 'mcv-pre-dev' }, el('label', null, icon('mic'), selM), el('label', null, icon('cam'), selC), el('label', null, icon('volume'), selS));
			function fillDevs() {
				K.devices().then(function (ds) {
					var p = K.pref('prefs') || {};
					[[selM, 'audioinput', p.mic, 'Micro'], [selC, 'videoinput', p.cam, 'Caméra'], [selS, 'audiooutput', p.spk, 'Haut-parleur']].forEach(function (x) {
						K.clear(x[0]); x[0].appendChild(el('option', { value: '' }, x[3] + ' : par défaut'));
						ds.filter(function (d) { return d.kind === x[1] && d.deviceId; }).forEach(function (d, i) { x[0].appendChild(el('option', { value: d.deviceId, selected: d.deviceId === x[2] }, d.label || (x[3] + ' ' + (i + 1)))); });
					});
					selS.disabled = !('setSinkId' in HTMLMediaElement.prototype) || selS.children.length < 2;
				});
			}
			function changeDev(key, kind, track) {
				return function () {
					var p = K.pref('prefs') || {}; p[key] = this.value; K.pref('prefs', p);
					if (kind) {
						var old = kind === 'a' ? mic : cam; if (old) { old.stop(); }
						if (kind === 'a') { mic = null; } else { cam = null; vid.srcObject = null; }
						want[kind] = true; acquire(kind).then(function () { draw(); fillDevs(); });
					}
				};
			}
			selM.addEventListener('change', changeDev('mic', 'a')); selC.addEventListener('change', changeDev('cam', 'v')); selS.addEventListener('change', changeDev('spk', null));
			if (navigator.mediaDevices && navigator.mediaDevices.addEventListener) { navigator.mediaDevices.addEventListener('devicechange', fillDevs); }
			micB.addEventListener('click', function () { want.a = !want.a; K.pref('premic', want.a); if (want.a && !mic) { acquire('a').then(draw); } else { draw(); } });
			camB.addEventListener('click', function () { want.v = !want.v; K.pref('precam', want.v); if (want.v && !cam) { acquire('v').then(draw); } else { draw(); } });
			draw();
			var pending = (want.a ? acquire('a') : Promise.resolve()).then(function () { return want.v ? acquire('v') : null; }).then(function () { draw(); fillDevs(); });

			var btn = el('button', { class: 'btn primary is-big', type: 'submit' }, icon('video'), 'Participer maintenant');
			function submit(e) {
				e.preventDefault();
				var nm = name.value.trim();
				if (guest && nm.length < 2) { K.toast('Indiquez votre nom.', 'err'); name.focus(); return; }
				if (info.needs_code && !code.value.trim() && !(me && info.owner === me.name)) { /* le serveur dispense les organisateurs */ }
				btn.disabled = true;
				if (guest) { K.pref('guestname', nm); }
				pending.then(function () { return K.api('POST', 'rooms/' + uid + '/join', { name: nm, passcode: code.value.trim() }, null, K.pref('tok_' + uid) || ''); }).then(function (j) {
					if (j.token) { K.pref('tok_' + uid, j.token); }
					joined = true; /* les pistes passent à l'appel : plus jamais coupées par l'aperçu */
					enter(uid, j, { mic: want.a ? mic : (mic && (mic.stop(), null)), cam: want.v ? cam : (cam && (cam.stop(), null)) }, want);
				}).catch(function (er) {
					btn.disabled = false;
					if (er.data && er.data.why === 'code') { code.focus(); }
					msg.textContent = er.message; msg.classList.add('is-err');
				});
			}
			var note = [];
			if (info.lobby === 2 || (info.lobby === 1 && guest)) { note.push('Un organisateur devra vous laisser entrer.'); }
			if (info.mute_entry) { note.push('Votre micro sera coupé à l\'arrivée.'); }
			if (info.engine === 'jitsi') { note.push('Cette réunion utilise un serveur Jitsi.'); }
			var fm = el('form', { class: 'mcv-pre-form', onsubmit: submit },
				el('h2', null, info.title), el('p', { class: 'mcv-muted' }, 'Organisée par ' + info.owner + (info.next && info.next.start ? ' · ' + K.dayShort(info.next.start) + ' ' + K.time(info.next.start) : '') + (info.in ? ' · ' + info.in + ' en ligne' : '')),
				guest ? el('label', { class: 'mcv-field' }, el('span', { class: 'mcv-label' }, 'Votre nom'), name) : null,
				info.needs_code ? el('label', { class: 'mcv-field' }, el('span', { class: 'mcv-label' }, 'Code d\'accès'), code) : null,
				note.length ? el('p', { class: 'mcv-note' }, icon('clock'), ' ' + note.join(' ')) : null, msg, btn,
				me ? el('button', { class: 'mcv-linkbtn', type: 'button', onclick: function () { stopPreview(); go('#/'); } }, 'Retour aux réunions') : null);
			view(el('div', { class: 'mcv-wrap mcv-pre' }, el('div', { class: 'mcv-pre-l' }, prev, el('div', { class: 'mcv-pre-c' }, micB, camB), devBox), fm));
			if (guest) { name.focus(); } else if (info.needs_code) { code.focus(); } else { btn.focus(); }
			window.addEventListener('hashchange', stopPreview, { once: true });
		}
	}

	function enter(uid, j, media, want) {
		current = 'call';
		var home = '';
		call = K.startCall({
			uid: uid, join: j, root: root, media: media, st0: { a: want.a && !!media.mic, v: want.v && !!media.cam }, home: home,
			onExit: function (reason, msg) { call = null; ended(uid, reason, msg); }
		});
	}

	function ended(uid, reason, msg) {
		current = 'end';
		var texts = { left: ['Vous avez quitté la réunion', ''], ended: ['La réunion est terminée', msg || 'L\'organisateur a mis fin à la réunion.'], removed: ['Vous avez été retiré(e) de la réunion', 'Un organisateur vous a retiré(e). Vous ne pourrez pas revenir avant 12 heures.'],
			denied: ['Entrée refusée', 'L\'organisateur n\'a pas accepté votre demande.'], error: ['Connexion interrompue', msg || 'La connexion a été perdue.'] };
		var t = texts[reason] || texts.left;
		view(el('div', { class: 'mcv-wrap is-narrow' }, el('div', { class: 'mcv-card mcv-center' }, icon(reason === 'left' ? 'phone' : 'shield'), el('h2', null, t[0]), t[1] ? el('p', null, t[1]) : null,
			el('div', { class: 'mcv-form-a is-center' },
				reason === 'left' || reason === 'error' ? el('button', { class: 'btn', type: 'button', onclick: function () { go('#/r/' + uid); } }, 'Revenir dans la réunion') : null,
				me ? el('button', { class: 'btn primary', type: 'button', onclick: function () { go('#/'); } }, 'Mes réunions') : null))));
	}

	/* ---------------- Routeur ---------------- */
	function route() {
		if (call) { return; }
		var h = (location.hash || '').replace(/^#/, '') || '/';
		var m;
		if (C.guest) { return prejoin(C.room); }
		if ((m = h.match(/^\/r\/([a-z0-9-]+)/))) { return prejoin(m[1]); }
		if ((m = h.match(/^\/edit\/([a-z0-9-]+)/))) { return form(m[1]); }
		if ((m = h.match(/^\/att\/([a-z0-9-]+)/))) { return attendance(m[1]); }
		if (h === '/new') { return form(''); }
		if (h === '/history') { return history(); }
		if (h === '/join') { return joinPage(); }
		return dashboard();
	}
	window.addEventListener('hashchange', route);

	/* ---------------- Démarrage ---------------- */
	if (C.guest) {
		me = null; cfg = {};
		prejoin(C.room);
	} else {
		K.api('GET', 'config').then(function (r) {
			me = r.me; cfg = r.cfg;
			if (C.room && !/^#\/r\//.test(location.hash)) { location.hash = '#/r/' + C.room; }
			route();
		}).catch(errView);
	}
})();
