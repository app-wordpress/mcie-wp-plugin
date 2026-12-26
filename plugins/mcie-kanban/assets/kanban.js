/**
 * MCIE Kanban – interface (sans dépendance).
 * Routes : #/  #/projet/ID[/liste|/calendrier|/activite|/stats|/reglages]  #/tache/ID
 */
(function () {
	'use strict';
	var C = window.MCK || {};
	var app = document.getElementById('mck-app');
	if (!app || !C.root) { return; }

	var S = { me: null, board: null, pid: 0, view: 'board', filter: '', closed: false, cal: null, dragging: false, sig: '' };
	var VIEWS = { '': 'board', liste: 'list', calendrier: 'calendar', activite: 'activity', stats: 'stats', reglages: 'settings' };
	var VIEW_SLUG = { board: '', list: '/liste', calendar: '/calendrier', activity: '/activite', stats: '/stats', settings: '/reglages' };
	var PRIO = ['—', 'Basse', 'Moyenne', 'Haute'];
	var ROLES = { manager: 'Responsable', member: 'Membre', viewer: 'Lecteur' };
	var SUB = ['À faire', 'En cours', 'Terminée'];
	var FIELDS = { title: 'titre', description: 'description', color: 'couleur', owner_id: 'assignation', category_id: 'catégorie', priority: 'priorité', score: 'complexité', tags: 'étiquettes', reference: 'référence', date_due: 'échéance', date_started: 'début', time_estimated: 'temps estimé', time_spent: 'temps passé' };

	/* ================================================================ */
	/* Outils                                                           */
	/* ================================================================ */
	function el(tag, props) {
		var e = document.createElement(tag);
		if (props) {
			Object.keys(props).forEach(function (k) {
				var v = props[k];
				if (v === null || v === undefined || v === false) { return; }
				if (k === 'class') { e.className = v; }
				else if (k === 'html') { e.innerHTML = v; }
				else if (k === 'text') { e.textContent = v; }
				else if (k === 'style' && typeof v === 'object') { Object.keys(v).forEach(function (s) { e.style.setProperty(s, v[s]); }); }
				else if (k === 'dataset') { Object.keys(v).forEach(function (d) { e.dataset[d] = v[d]; }); }
				else if (k.slice(0, 2) === 'on' && typeof v === 'function') { e.addEventListener(k.slice(2), v); }
				else if (k === 'value' || k === 'checked' || k === 'selected' || k === 'disabled' || k === 'readOnly') { e[k] = v; }
				else { e.setAttribute(k, v === true ? '' : v); }
			});
		}
		for (var i = 2; i < arguments.length; i++) { add(e, arguments[i]); }
		return e;
	}
	function add(e, c) {
		if (c === null || c === undefined || c === false) { return; }
		if (Array.isArray(c)) { c.forEach(function (x) { add(e, x); }); return; }
		e.appendChild(c instanceof Node ? c : document.createTextNode(String(c)));
	}
	function clear(e) { while (e.firstChild) { e.removeChild(e.firstChild); } return e; }
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function store(k, v) { try { if (v === undefined) { return window.sessionStorage.getItem('mck_' + k); } window.sessionStorage.setItem('mck_' + k, v); } catch (e) { return null; } return null; }

	function url(path, q) {
		var u = C.root + path;
		if (q) {
			var qs = Object.keys(q).filter(function (k) { return q[k] !== undefined && q[k] !== null && q[k] !== ''; }).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(q[k]); }).join('&');
			if (qs) { u += (u.indexOf('?') === -1 ? '?' : '&') + qs; }
		}
		return u;
	}
	function api(method, path, data, q) {
		var opt = { method: method, credentials: 'same-origin', headers: { 'X-WP-Nonce': C.nonce } };
		if (data instanceof FormData) { opt.body = data; }
		else if (data) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(data); }
		return fetch(url(path, q), opt).then(function (r) {
			return r.text().then(function (t) {
				var j = null;
				try { j = t ? JSON.parse(t) : null; } catch (e) { j = null; }
				if (!r.ok) {
					var msg = j && j.message ? j.message : (r.status === 403 ? 'Accès refusé (session expirée ? rechargez la page).' : 'Erreur du serveur (' + r.status + ').');
					throw new Error(msg);
				}
				return j;
			});
		});
	}

	function toast(msg, type) {
		var box = document.querySelector('.mck-toasts') || document.body.appendChild(el('div', { class: 'mck-toasts', role: 'status' }));
		var t = el('div', { class: 'mck-toast' + (type ? ' is-' + type : '') }, msg);
		box.appendChild(t);
		setTimeout(function () { t.classList.add('is-out'); }, type === 'err' ? 5200 : 2400);
		setTimeout(function () { t.remove(); }, type === 'err' ? 5600 : 2800);
	}
	function fail(e) { toast(e && e.message ? e.message : String(e), 'err'); }

	function pad(n) { return (n < 10 ? '0' : '') + n; }
	function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
	function today() { return ymd(new Date()); }
	function addDays(s, n) { var d = new Date(s + 'T12:00:00'); d.setDate(d.getDate() + n); return ymd(d); }
	function frDate(s) { if (!s) { return ''; } var p = s.slice(0, 10).split('-'); return p[2] + '/' + p[1] + '/' + p[0]; }
	function shortDate(s) {
		if (!s) { return ''; }
		var d = new Date(s.slice(0, 10) + 'T12:00:00');
		return d.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' }).replace('.', '');
	}
	function ago(s) {
		if (!s) { return ''; }
		var d = new Date(s.replace(' ', 'T'));
		var m = Math.round((Date.now() - d.getTime()) / 60000);
		if (isNaN(m)) { return s; }
		if (m < 1) { return 'à l\'instant'; }
		if (m < 60) { return 'il y a ' + m + ' min'; }
		if (m < 1440) { return 'il y a ' + Math.round(m / 60) + ' h'; }
		if (m < 10080) { return 'il y a ' + Math.round(m / 1440) + ' j'; }
		return 'le ' + frDate(s);
	}
	function dueState(t) {
		if (!t.date_due || !t.is_active) { return ''; }
		var td = today();
		if (t.date_due < td) { return 'late'; }
		if (t.date_due <= addDays(td, 2)) { return 'soon'; }
		return '';
	}
	function hex(c) { var cs = (S.me && S.me.colors) || {}; return cs[c] ? cs[c][1] : '#f5d547'; }
	function hours(n) { n = Number(n) || 0; return (Math.round(n * 100) / 100).toString().replace('.', ',') + ' h'; }
	function avatar(u, big) {
		if (!u) { return el('span', { class: 'mck-av is-none' + (big ? ' is-big' : ''), title: 'Non assignée' }, '?'); }
		var h = 0; for (var i = 0; i < u.name.length; i++) { h = (h * 31 + u.name.charCodeAt(i)) % 360; }
		return el('span', { class: 'mck-av' + (big ? ' is-big' : ''), title: u.name, style: { '--h': h } }, u.initials);
	}
	function icon(name) {
		var p = {
			plus: '<path d="M12 5v14M5 12h14"/>',
			x: '<path d="M18 6 6 18M6 6l12 12"/>',
			clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			check: '<path d="m5 12 5 5L20 7"/>',
			chat: '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/>',
			clip: '<path d="m21 11-8.5 8.5a5 5 0 0 1-7-7L14 4a3.5 3.5 0 0 1 5 5l-8.6 8.6a2 2 0 0 1-2.8-2.8L15.5 7"/>',
			link: '<path d="M10 14a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1M14 10a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1"/>',
			list: '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
			board: '<rect x="3" y="4" width="5" height="16" rx="1"/><rect x="10" y="4" width="5" height="10" rx="1"/><rect x="17" y="4" width="4" height="13" rx="1"/>',
			cal: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
			act: '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
			stats: '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
			cog: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3h0a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8v0a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1Z"/>',
			filter: '<path d="M3 5h18l-7 8v6l-4 2v-8L3 5Z"/>',
			lock: '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
			globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
			down: '<path d="M12 4v12m-5-5 5 5 5-5M5 20h14"/>',
			up: '<path d="m18 15-6-6-6 6"/>',
			dn: '<path d="m6 9 6 6 6-6"/>',
			trash: '<path d="M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3"/>',
			copy: '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>',
			move: '<path d="M5 12h14M13 6l6 6-6 6"/>',
			user: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
			flag: '<path d="M5 21V4h11l-2 4 2 4H5"/>',
			refresh: '<path d="M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7"/>',
			edit: '<path d="M4 20h4L19 9l-4-4L4 16v4Z"/><path d="m13.5 6.5 4 4"/>',
			users: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14a6.5 6.5 0 0 1 3.5 6"/>',
			eye: '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>'
		};
		var s = el('span', { class: 'mck-ic', 'aria-hidden': 'true' });
		s.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + (p[name] || '') + '</svg>';
		return s;
	}

	/* Markdown minimal et sûr (texte échappé d'abord) */
	function md(src) {
		if (!src) { return ''; }
		var blocks = [];
		var s = esc(src).replace(/```([\s\S]*?)```/g, function (m, code) { blocks.push('<pre><code>' + code.replace(/^\n/, '') + '</code></pre>'); return '\u0000' + (blocks.length - 1) + '\u0000'; });
		var inline = function (t) {
			return t
				.replace(/`([^`]+)`/g, '<code>$1</code>')
				.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
				.replace(/(^|[^*])\*([^*\s][^*]*)\*/g, '$1<em>$2</em>')
				.replace(/~~([^~]+)~~/g, '<del>$1</del>')
				.replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>')
				.replace(/(^|[\s(])(https?:\/\/[^\s<)]+)/g, '$1<a href="$2" target="_blank" rel="noopener noreferrer">$2</a>')
				.replace(/(^|\s)#(\d+)\b/g, '$1<a href="#/tache/$2" class="mck-ref">#$2</a>');
		};
		var out = [], list = null;
		s.split(/\n/).forEach(function (line) {
			var m;
			if ((m = line.match(/^\s*[-*]\s+\[( |x|X)\]\s+(.*)$/))) {
				if (list !== 'ul') { if (list) { out.push('</' + list + '>'); } out.push('<ul class="mck-checklist">'); list = 'ul'; }
				out.push('<li>' + (m[1] === ' ' ? '☐ ' : '☑ ') + inline(m[2]) + '</li>');
			} else if ((m = line.match(/^\s*[-*]\s+(.*)$/))) {
				if (list !== 'ul') { if (list) { out.push('</' + list + '>'); } out.push('<ul>'); list = 'ul'; }
				out.push('<li>' + inline(m[1]) + '</li>');
			} else if ((m = line.match(/^\s*\d+[.)]\s+(.*)$/))) {
				if (list !== 'ol') { if (list) { out.push('</' + list + '>'); } out.push('<ol>'); list = 'ol'; }
				out.push('<li>' + inline(m[1]) + '</li>');
			} else {
				if (list) { out.push('</' + list + '>'); list = null; }
				if ((m = line.match(/^(#{1,4})\s+(.*)$/))) { out.push('<h' + (m[1].length + 2) + '>' + inline(m[2]) + '</h' + (m[1].length + 2) + '>'); }
				else if (/^&gt;\s?/.test(line)) { out.push('<blockquote>' + inline(line.replace(/^&gt;\s?/, '')) + '</blockquote>'); }
				else if (/^\u0000\d+\u0000$/.test(line.trim())) { out.push(line.trim()); }
				else if (line.trim() === '') { out.push(''); }
				else { out.push('<p>' + inline(line) + '</p>'); }
			}
		});
		if (list) { out.push('</' + list + '>'); }
		return out.join('\n').replace(/\u0000(\d+)\u0000/g, function (m, i) { return blocks[+i]; });
	}

	/* Droits sur le projet courant */
	function role() { return S.board ? S.board.project.role : ''; }
	function canEdit() { return role() === 'manager' || role() === 'member'; }
	function canManage() { return role() === 'manager'; }
	function assignable() { return S.board ? S.board.members.filter(function (m) { return m.role !== 'viewer'; }) : []; }
	function colById(id) { return S.board.columns.filter(function (c) { return c.id === id; })[0]; }
	function laneById(id) { return S.board.swimlanes.filter(function (c) { return c.id === id; })[0]; }
	function catById(id) { return S.board.categories.filter(function (c) { return c.id === id; })[0]; }
	function taskById(id) { return S.board ? S.board.tasks.filter(function (t) { return t.id === id; })[0] : null; }

	/* ================================================================ */
	/* Filtres (syntaxe proche de Kanboard)                             */
	/* ================================================================ */
	function parseFilter(q) {
		var f = { text: [], tokens: [] };
		var re = /(\w+):("[^"]*"|\S+)|"([^"]*)"|(\S+)/g, m;
		while ((m = re.exec(q || ''))) {
			if (m[1]) { f.tokens.push([m[1].toLowerCase(), m[2].replace(/^"|"$/g, '').toLowerCase()]); }
			else { f.text.push((m[3] || m[4]).toLowerCase()); }
		}
		return f;
	}
	function norm(s) { return String(s || '').toLowerCase().normalize ? String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '') : String(s || '').toLowerCase(); }
	function matchTask(t, f) {
		var me = S.me.user.id, td = today();
		for (var i = 0; i < f.tokens.length; i++) {
			var k = f.tokens[i][0], v = f.tokens[i][1], ok = true;
			switch (k) {
				case 'assignee': case 'assigne': case 'pour':
					ok = v === 'me' || v === 'moi' ? t.owner_id === me : (v === 'nobody' || v === 'personne' ? !t.owner_id : !!(t.owner && norm(t.owner.name).indexOf(norm(v)) !== -1)); break;
				case 'creator': case 'createur':
					ok = v === 'me' || v === 'moi' ? !!(t.creator && t.creator.id === me) : !!(t.creator && norm(t.creator.name).indexOf(norm(v)) !== -1); break;
				case 'color': case 'couleur':
					ok = t.color === v || norm((S.me.colors[t.color] || [''])[0]) === norm(v); break;
				case 'category': case 'categorie':
					var c = catById(t.category_id); ok = v === 'none' || v === 'aucune' ? !t.category_id : !!(c && norm(c.name).indexOf(norm(v)) !== -1); break;
				case 'tag': case 'etiquette':
					ok = t.tags.some(function (x) { return norm(x) === norm(v); }); break;
				case 'priority': case 'priorite':
					ok = String(t.priority) === v; break;
				case 'column': case 'colonne':
					var co = colById(t.column_id); ok = !!(co && norm(co.title).indexOf(norm(v)) !== -1); break;
				case 'swimlane': case 'couloir':
					var sl = laneById(t.swimlane_id); ok = !!(sl && norm(sl.name).indexOf(norm(v)) !== -1); break;
				case 'status': case 'statut':
					ok = (v === 'open' || v === 'ouverte') ? !!t.is_active : ((v === 'closed' || v === 'fermee') ? !t.is_active : true); break;
				case 'due': case 'echeance':
					if (v === 'overdue' || v === 'retard') { ok = !!t.date_due && t.date_due < td && !!t.is_active; }
					else if (v === 'today' || v === 'aujourdhui') { ok = t.date_due === td; }
					else if (v === 'week' || v === 'semaine') { ok = !!t.date_due && t.date_due >= td && t.date_due <= addDays(td, 7); }
					else if (v === 'none' || v === 'aucune') { ok = !t.date_due; }
					else if (/^[<>]=?\d{4}-\d{2}-\d{2}$/.test(v)) { var op = v.replace(/[\d-]/g, ''), dd = v.replace(/[<>=]/g, ''); ok = !!t.date_due && (op === '<' ? t.date_due < dd : op === '<=' ? t.date_due <= dd : op === '>' ? t.date_due > dd : t.date_due >= dd); }
					else { ok = t.date_due === v; }
					break;
				default: ok = true;
			}
			if (!ok) { return false; }
		}
		if (f.text.length) {
			var hay = norm('#' + t.id + ' ' + t.title + ' ' + t.description + ' ' + t.reference + ' ' + t.tags.join(' '));
			return f.text.every(function (w) { return w.charAt(0) === '#' ? ('#' + t.id) === w : hay.indexOf(norm(w)) !== -1; });
		}
		return true;
	}
	function filtered() {
		var f = parseFilter(S.filter);
		return S.board.tasks.filter(function (t) { return (S.closed || t.is_active) && matchTask(t, f); });
	}

	/* ================================================================ */
	/* Routage                                                          */
	/* ================================================================ */
	function go(h) { if (location.hash === h) { route(); } else { location.hash = h; } }

	function route() {
		var h = location.hash.replace(/^#\/?/, '');
		var m;
		closeModal(true);
		if ((m = h.match(/^tache\/(\d+)/))) { return openTaskRoute(+m[1]); }
		if ((m = h.match(/^projet\/(\d+)(?:\/(\w+))?/))) {
			var pid = +m[1], v = VIEWS[m[2] || ''] || 'board';
			S.view = v;
			if (v === 'list' || v === 'stats') { S.closed = v === 'stats' ? true : S.closed; }
			else { S.closed = false; }
			if (!S.board || S.board.project.id !== pid || S.pid !== pid || v === 'stats' || v === 'list') {
				return loadBoard(pid).then(render).catch(function (e) { renderError(e); });
			}
			return render();
		}
		S.board = null; S.pid = 0; S.view = 'dash';
		loadMe().then(renderDash).catch(renderError);
	}

	function loadMe() { return api('GET', 'me').then(function (r) { S.me = r; return r; }); }
	function loadBoard(pid, silent) {
		var p = S.me ? Promise.resolve() : loadMe();
		return p.then(function () { return api('GET', 'projects/' + pid, null, { closed: S.closed ? 1 : '' }); }).then(function (b) {
			if (S.pid !== pid) { S.filter = store('f_' + pid) || ''; }
			S.board = b; S.pid = pid; S.sig = sig(b);
			return b;
		});
	}
	function sig(b) { return b.tasks.map(function (t) { return t.id + ':' + t.updated_at + ':' + t.column_id + ':' + t.swimlane_id + ':' + t.position + ':' + t.nb_comments; }).join('|') + '#' + b.columns.length + b.swimlanes.length; }
	function reload() { return loadBoard(S.pid).then(render).catch(fail); }

	function renderError(e) {
		clear(app).appendChild(el('div', { class: 'mck-empty' }, el('p', null, el('b', null, e && e.message ? e.message : 'Erreur.')), el('p', null, el('a', { class: 'btn', href: '#/' }, 'Retour aux projets'))));
	}

	/* ================================================================ */
	/* Tableau de bord                                                  */
	/* ================================================================ */
	function renderDash() {
		var me = S.me;
		var act = me.projects.filter(function (p) { return p.is_active; });
		var arch = me.projects.filter(function (p) { return !p.is_active; });
		var root = clear(app);
		root.appendChild(el('div', { class: 'mck-top' },
			el('div', { class: 'mck-crumb' }, el('b', null, 'Kanban'), el('span', { class: 'mck-muted' }, ' · ' + me.user.name)),
			el('div', { class: 'mck-top-actions' },
				me.can_create ? el('button', { class: 'btn primary', type: 'button', onclick: newProject }, icon('plus'), 'Nouveau projet') : null)
		));
		var late = me.tasks.filter(function (t) { return dueState(t) === 'late'; }).length;
		root.appendChild(el('div', { class: 'mck-kpis' },
			kpi(act.length, 'Projets actifs'), kpi(me.tasks.length, 'Mes tâches ouvertes'), kpi(late, 'En retard', late ? 'is-late' : ''), kpi(me.subtasks.length, 'Mes sous-tâches à faire')));

		var grid = el('div', { class: 'mck-projects' });
		if (!act.length) {
			grid.appendChild(el('div', { class: 'mck-empty' }, el('p', null, el('b', null, 'Aucun projet pour l\'instant.')), me.can_create ? el('p', null, 'Créez votre premier tableau : colonnes Backlog, Prêt, En cours, Terminé par défaut.') : null));
		}
		act.forEach(function (p) { grid.appendChild(projectCard(p)); });
		root.appendChild(el('section', { class: 'mck-sec' }, el('h2', null, 'Mes projets'), grid));
		if (arch.length) {
			var ag = el('div', { class: 'mck-projects is-archived' });
			arch.forEach(function (p) { ag.appendChild(projectCard(p)); });
			root.appendChild(el('details', { class: 'mck-sec mck-archived' }, el('summary', null, 'Projets archivés (' + arch.length + ')'), ag));
		}

		var tb = el('tbody');
		me.tasks.forEach(function (t) {
			var p = me.projects.filter(function (x) { return x.id === t.project_id; })[0];
			var ds = dueState(t);
			tb.appendChild(el('tr', { class: 'is-click', onclick: function () { go('#/tache/' + t.id); } },
				el('td', { class: 'mck-num' }, '#' + t.id),
				el('td', null, el('span', { class: 'mck-dot', style: { background: hex(t.color) } }), el('a', { href: '#/tache/' + t.id }, t.title)),
				el('td', null, p ? p.name : ''),
				el('td', null, t.priority ? el('span', { class: 'mck-prio p' + t.priority }, PRIO[t.priority]) : ''),
				el('td', { class: ds ? 'is-' + ds : '' }, t.date_due ? frDate(t.date_due) : '—')));
		});
		root.appendChild(el('section', { class: 'mck-sec' }, el('h2', null, 'Mes tâches'),
			me.tasks.length ? el('div', { class: 'mck-table-wrap' }, el('table', { class: 'mck-table' }, el('thead', null, el('tr', null, el('th', null, 'N°'), el('th', null, 'Tâche'), el('th', null, 'Projet'), el('th', null, 'Priorité'), el('th', null, 'Échéance'))), tb))
				: el('p', { class: 'mck-muted' }, 'Aucune tâche ouverte ne vous est assignée.')));

		if (me.subtasks.length) {
			var ul = el('ul', { class: 'mck-mysubs' });
			me.subtasks.forEach(function (s) {
				ul.appendChild(el('li', null,
					el('button', { class: 'mck-substate s' + s.status, type: 'button', title: SUB[s.status] + ' : cliquer pour avancer', onclick: function () {
						api('PUT', 'subtasks/' + s.id, { status: (s.status + 1) % 3 }).then(function () { return loadMe(); }).then(renderDash).catch(fail);
					} }),
					el('span', null, s.title), el('a', { class: 'mck-muted', href: '#/tache/' + s.task_id }, ' · #' + s.task_id + ' ' + s.task_title)));
			});
			root.appendChild(el('section', { class: 'mck-sec' }, el('h2', null, 'Mes sous-tâches'), ul));
		}
		root.appendChild(el('section', { class: 'mck-sec mck-prefs' },
			el('label', { class: 'mck-check' }, el('input', { type: 'checkbox', checked: me.mail, onchange: function (e) {
				api('PUT', 'me', { mail: e.target.checked ? 1 : 0 }).then(function (r) { S.me.mail = r.mail; toast(r.mail ? 'Notifications par e-mail activées.' : 'Notifications par e-mail désactivées.'); }).catch(fail);
			} }), ' Recevoir un e-mail quand une tâche m\'est assignée ou commentée')));
	}
	function kpi(n, label, cls) { return el('div', { class: 'mck-kpi ' + (cls || '') }, el('b', null, n), el('span', null, label)); }
	function projectCard(p) {
		return el('a', { class: 'mck-pcard', href: '#/projet/' + p.id, style: { '--c': hex(p.color) } },
			el('div', { class: 'mck-pcard-top' },
				el('span', { class: 'mck-pcard-name' }, p.name),
				p.identifier ? el('span', { class: 'mck-tag' }, p.identifier) : null),
			p.description ? el('p', { class: 'mck-pcard-desc' }, p.description.length > 140 ? p.description.slice(0, 140) + '…' : p.description) : null,
			el('div', { class: 'mck-pcard-meta' },
				el('span', null, el('b', null, p.nb_open), ' ouvertes'),
				el('span', null, el('b', null, p.nb_closed), ' fermées'),
				p.nb_late ? el('span', { class: 'is-late' }, el('b', null, p.nb_late), ' en retard') : null,
				el('span', { class: 'mck-muted' }, icon(p.is_public ? 'globe' : 'lock'), ' ' + p.nb_members + ' membre' + (p.nb_members > 1 ? 's' : ''))),
			el('div', { class: 'mck-pcard-foot' }, el('span', { class: 'mck-role r-' + p.role }, ROLES[p.role] || ''), el('span', { class: 'mck-muted' }, 'Activité ' + ago(p.updated_at))));
	}

	/* ================================================================ */
	/* Gabarit d'un projet (barre + onglets)                            */
	/* ================================================================ */
	function render() {
		if (!S.board) { return; }
		var p = S.board.project;
		var root = clear(app);
		var tabs = [['board', 'Tableau', 'board'], ['list', 'Liste', 'list'], ['calendar', 'Calendrier', 'cal'], ['activity', 'Activité', 'act'], ['stats', 'Statistiques', 'stats']];
		if (canManage()) { tabs.push(['settings', 'Réglages', 'cog']); }
		var filter = el('input', { type: 'search', class: 'mck-filter-in', value: S.filter, placeholder: 'Filtrer : mots, #12, assignee:me, due:overdue, tag:réseau…', 'aria-label': 'Filtrer les tâches',
			oninput: debounce(function (e) { S.filter = e.target.value; store('f_' + S.pid, S.filter); renderView(); }, 200) });
		var quick = el('details', { class: 'mck-quick' }, el('summary', { class: 'btn', title: 'Filtres rapides' }, icon('filter')),
			el('div', { class: 'mck-menu' }, [['Mes tâches', 'assignee:me'], ['Non assignées', 'assignee:nobody'], ['En retard', 'due:overdue'], ['Échéance cette semaine', 'due:week'], ['Priorité haute', 'priority:3'], ['Sans échéance', 'due:none'], ['Créées par moi', 'creator:me'], ['Effacer le filtre', '']].map(function (q) {
				return el('button', { type: 'button', onclick: function (e) { S.filter = q[1]; store('f_' + S.pid, S.filter); filter.value = q[1]; e.target.closest('details').open = false; renderView(); } }, q[0]);
			}), el('p', { class: 'mck-menu-help' }, 'Syntaxe : assignee:me|nobody|nom · color:rouge · category:nom · tag:x · priority:0-3 · due:overdue|today|week|none|<2026-12-31 · column:nom · swimlane:nom · status:closed · creator:me')));
		root.appendChild(el('div', { class: 'mck-top' },
			el('div', { class: 'mck-crumb' },
				el('a', { href: '#/' }, 'Kanban'), el('span', { class: 'mck-sep' }, '/'),
				el('span', { class: 'mck-dot', style: { background: hex(p.color) } }),
				el('b', null, p.name), p.identifier ? el('span', { class: 'mck-tag' }, p.identifier) : null,
				!p.is_active ? el('span', { class: 'mck-badge' }, 'Archivé') : null,
				el('span', { class: 'mck-role r-' + p.role }, ROLES[p.role] || '')),
			el('div', { class: 'mck-top-actions' },
				el('div', { class: 'mck-filter' }, icon('filter'), filter), quick,
				el('button', { class: 'btn', type: 'button', title: 'Actualiser', onclick: reload }, icon('refresh')),
				canManage() ? el('button', { class: 'btn', type: 'button', onclick: addMember, title: 'Ajouter un membre présent dans WordPress et dans l\'annuaire LDAP' }, icon('user'), 'Membre') : null,
				canManage() ? el('button', { class: 'btn', type: 'button', onclick: newTeam, title: 'Créer une équipe (groupe et sous-groupe WordPress + LDAP)' }, icon('users'), 'Équipe') : null,
				canEdit() ? el('button', { class: 'btn primary', type: 'button', onclick: function () { newTask(); }, title: 'Nouvelle tâche (touche N)' }, icon('plus'), 'Tâche') : null)));
		root.appendChild(el('nav', { class: 'mck-tabs', 'aria-label': 'Vues du projet' }, tabs.map(function (t) {
			return el('a', { href: '#/projet/' + p.id + VIEW_SLUG[t[0]], class: S.view === t[0] ? 'is-current' : '', 'aria-current': S.view === t[0] ? 'page' : null }, icon(t[2]), t[1]);
		})));
		root.appendChild(el('div', { class: 'mck-view' }));
		renderView();
	}
	function debounce(fn, ms) { var t; return function () { var a = arguments, s = this; clearTimeout(t); t = setTimeout(function () { fn.apply(s, a); }, ms); }; }

	function renderView() {
		var v = app.querySelector('.mck-view');
		if (!v) { return; }
		clear(v);
		({ board: viewBoard, list: viewList, calendar: viewCalendar, activity: viewActivity, stats: viewStats, settings: viewSettings }[S.view] || viewBoard)(v);
	}

	/* ================================================================ */
	/* Vue Tableau                                                      */
	/* ================================================================ */
	function viewBoard(v) {
		var b = S.board, tasks = filtered();
		var lanes = b.swimlanes.filter(function (s) { return s.is_active; });
		if (!lanes.length) { lanes = b.swimlanes.slice(0, 1); }
		var counts = {};
		b.tasks.forEach(function (t) { if (t.is_active) { counts[t.column_id] = (counts[t.column_id] || 0) + 1; } });
		var board = el('div', { class: 'mck-board', style: { '--cols': b.columns.length } });
		var head = el('div', { class: 'mck-row mck-colheads' });
		b.columns.forEach(function (c) {
			var n = counts[c.id] || 0, over = c.task_limit && n > c.task_limit;
			head.appendChild(el('div', { class: 'mck-colhead' + (over ? ' is-over' : '') + (c.is_done ? ' is-done' : ''), title: c.description || null },
				el('span', { class: 'mck-coltitle' }, c.title),
				el('span', { class: 'mck-count', title: c.task_limit ? 'Limite de tâches (WIP) : ' + c.task_limit : 'Tâches ouvertes' }, n + (c.task_limit ? ' / ' + c.task_limit : '')),
				canEdit() ? el('button', { class: 'mck-iconbtn', type: 'button', title: 'Ajouter une tâche dans « ' + c.title + ' »', onclick: function () { newTask({ column_id: c.id, swimlane_id: lanes[0].id }); } }, icon('plus')) : null));
		});
		board.appendChild(head);
		var collapsed = JSON.parse(store('lanes_' + S.pid) || '{}');
		lanes.forEach(function (l) {
			var lt = tasks.filter(function (t) { return t.swimlane_id === l.id || (lanes.length === 1 && !laneById(t.swimlane_id)); });
			if (lanes.length > 1) {
				board.appendChild(el('button', { type: 'button', class: 'mck-lanehead' + (collapsed[l.id] ? ' is-collapsed' : ''), title: l.description || null, onclick: function () {
					collapsed[l.id] = !collapsed[l.id]; store('lanes_' + S.pid, JSON.stringify(collapsed)); renderView();
				} }, icon(collapsed[l.id] ? 'dn' : 'up'), el('b', null, l.name), el('span', { class: 'mck-count' }, lt.length)));
				if (collapsed[l.id]) { return; }
			}
			var row = el('div', { class: 'mck-row' });
			b.columns.forEach(function (c) {
				var cell = el('div', { class: 'mck-cell' + (c.is_done ? ' is-done' : ''), dataset: { col: c.id, lane: l.id } });
				lt.filter(function (t) { return t.column_id === c.id; }).sort(function (a, z) { return a.position - z.position || a.id - z.id; }).forEach(function (t) { cell.appendChild(card(t)); });
				if (canEdit() && !cell.children.length) { cell.appendChild(el('button', { class: 'mck-cell-add', type: 'button', onclick: function () { newTask({ column_id: c.id, swimlane_id: l.id }); } }, '+ Ajouter')); }
				row.appendChild(cell);
			});
			board.appendChild(row);
		});
		v.appendChild(el('div', { class: 'mck-board-scroll' }, board));
		if (S.filter) { v.insertBefore(el('p', { class: 'mck-filter-note' }, tasks.length + ' tâche(s) correspondent au filtre « ' + S.filter + ' ». ', el('button', { class: 'mck-linkbtn', type: 'button', onclick: function () { S.filter = ''; store('f_' + S.pid, ''); render(); } }, 'Effacer')), v.firstChild); }
	}

	function excerpt(md0, n) {
		var x = String(md0 || '').replace(/!?\[([^\]]*)\]\([^)]*\)/g, '$1').replace(/^\s*[-+*]\s+(\[[ xX]\]\s*)?/gm, '').replace(/[#*_`>~|]/g, '').replace(/\s+/g, ' ').trim();
		return x.length > n ? x.slice(0, n - 1).trim() + '…' : x;
	}
	function card(t) {
		var cat = catById(t.category_id), ds = dueState(t);
		var c = el('article', { class: 'mck-card' + (t.is_active ? '' : ' is-closed'), style: { '--c': hex(t.color) }, dataset: { id: t.id }, tabindex: '0',
			'aria-label': 'Tâche #' + t.id + ' : ' + t.title,
			onkeydown: function (e) { if (e.key === 'Enter') { go('#/tache/' + t.id); } } },
			el('div', { class: 'mck-card-top' },
				el('a', { class: 'mck-card-id', href: '#/tache/' + t.id }, '#' + t.id),
				t.priority ? el('span', { class: 'mck-prio p' + t.priority, title: 'Priorité ' + PRIO[t.priority] }, 'P' + t.priority) : null,
				cat ? el('span', { class: 'mck-cat', style: cat.color ? { '--cc': hex(cat.color) } : null }, cat.name) : null,
				el('span', { class: 'mck-grow' }),
				t.score ? el('span', { class: 'mck-score', title: 'Complexité' }, t.score) : null,
				t.owner ? avatar(t.owner) : null,
				(canEdit() && t.is_active) ? el('button', { class: 'mck-iconbtn mck-card-edit', type: 'button', title: 'Modifier la tâche', 'aria-label': 'Modifier la tâche #' + t.id, onclick: function (e) { e.stopPropagation(); newTask({ task: t }); } }, icon('edit')) : null),
			el('div', { class: 'mck-card-title' }, t.title),
			t.description ? el('div', { class: 'mck-card-desc' }, excerpt(t.description, 110)) : null,
			t.tags.length ? el('div', { class: 'mck-tags' }, t.tags.map(function (g) { return el('span', { class: 'mck-tag' }, g); })) : null,
			(t.date_due || t.nb_subtasks || t.nb_comments || t.nb_files || t.nb_links || t.reference) ? el('div', { class: 'mck-card-foot' },
				t.date_due ? el('span', { class: 'mck-due ' + (ds ? 'is-' + ds : ''), title: 'Échéance : ' + frDate(t.date_due) }, icon('clock'), shortDate(t.date_due)) : null,
				t.nb_subtasks ? el('span', { title: 'Sous-tâches terminées', class: t.nb_subtasks_done === t.nb_subtasks ? 'is-ok' : '' }, icon('check'), t.nb_subtasks_done + '/' + t.nb_subtasks) : null,
				t.nb_comments ? el('span', { title: 'Commentaires' }, icon('chat'), t.nb_comments) : null,
				t.nb_files ? el('span', { title: 'Fichiers' }, icon('clip'), t.nb_files) : null,
				t.nb_links ? el('span', { title: 'Tâches liées' }, icon('link'), t.nb_links) : null,
				t.reference ? el('span', { class: 'mck-muted', title: 'Référence' }, t.reference) : null) : null);
		if (canEdit() && t.is_active) { dragify(c, t); }
		else { c.addEventListener('click', function (e) { if (!e.target.closest('a')) { go('#/tache/' + t.id); } }); }
		return c;
	}

	/* ---------- Glisser-déposer (souris et tactile) ---------- */
	var D = null;
	document.addEventListener('touchmove', function (e) { if (D && D.active) { e.preventDefault(); } }, { passive: false });

	function dragify(c, t) {
		c.addEventListener('pointerdown', function (e) {
			if (e.button !== 0 || e.target.closest('a,button')) { return; }
			D = { t: t, card: c, x: e.clientX, y: e.clientY, active: false, touch: e.pointerType === 'touch', timer: null, id: e.pointerId };
			if (D.touch) {
				D.timer = setTimeout(function () { if (D && !D.active) { startDrag(D.x, D.y); } }, 320);
			}
			document.addEventListener('pointermove', onMove);
			document.addEventListener('pointerup', onUp);
			document.addEventListener('pointercancel', onCancel);
		});
	}
	function startDrag(x, y) {
		var r = D.card.getBoundingClientRect();
		D.active = true; S.dragging = true;
		D.dx = x - r.left; D.dy = y - r.top;
		D.ghost = D.card.cloneNode(true);
		D.ghost.classList.add('mck-ghost');
		D.ghost.style.width = r.width + 'px';
		document.body.appendChild(D.ghost);
		D.ph = el('div', { class: 'mck-ph', style: { height: r.height + 'px' } });
		D.card.parentNode.insertBefore(D.ph, D.card);
		D.card.classList.add('is-dragging');
		document.body.classList.add('mck-is-dragging');
		if (navigator.vibrate && D.touch) { try { navigator.vibrate(15); } catch (e) { /* rien */ } }
		moveGhost(x, y);
	}
	function moveGhost(x, y) {
		D.ghost.style.transform = 'translate(' + (x - D.dx) + 'px,' + (y - D.dy) + 'px) rotate(2deg)';
		D.ghost.style.display = 'none';
		var under = document.elementFromPoint(x, y);
		D.ghost.style.display = '';
		var cell = under && under.closest('.mck-cell');
		if (cell) {
			var cards = Array.prototype.slice.call(cell.querySelectorAll('.mck-card:not(.is-dragging)'));
			var before = null;
			for (var i = 0; i < cards.length; i++) { var cr = cards[i].getBoundingClientRect(); if (y < cr.top + cr.height / 2) { before = cards[i]; break; } }
			var addBtn = cell.querySelector('.mck-cell-add');
			if (addBtn) { addBtn.style.display = 'none'; }
			if (before) { cell.insertBefore(D.ph, before); } else { cell.appendChild(D.ph); }
			app.querySelectorAll('.mck-cell.is-over').forEach(function (x2) { if (x2 !== cell) { x2.classList.remove('is-over'); } });
			cell.classList.add('is-over');
		}
		/* défilement automatique */
		var sc = app.querySelector('.mck-board-scroll');
		if (sc) {
			var sr = sc.getBoundingClientRect();
			if (x > sr.right - 60) { sc.scrollLeft += 18; } else if (x < sr.left + 60) { sc.scrollLeft -= 18; }
		}
		if (y > window.innerHeight - 50) { window.scrollBy(0, 16); } else if (y < 60) { window.scrollBy(0, -16); }
	}
	function onMove(e) {
		if (!D || e.pointerId !== D.id) { return; }
		if (!D.active) {
			var dist = Math.abs(e.clientX - D.x) + Math.abs(e.clientY - D.y);
			if (D.touch) { if (dist > 10) { clearTimeout(D.timer); cleanupListeners(); D = null; } return; }
			if (dist > 6) { startDrag(e.clientX, e.clientY); } else { return; }
		}
		e.preventDefault();
		moveGhost(e.clientX, e.clientY);
	}
	function onCancel() { if (D && D.active) { endDrag(false); } else { if (D) { clearTimeout(D.timer); } cleanupListeners(); D = null; } }
	function onUp(e) {
		if (!D) { return; }
		clearTimeout(D.timer);
		if (!D.active) { var id = D.t.id; cleanupListeners(); D = null; if (!e.target.closest('a,button')) { go('#/tache/' + id); } return; }
		endDrag(true);
	}
	function cleanupListeners() {
		document.removeEventListener('pointermove', onMove);
		document.removeEventListener('pointerup', onUp);
		document.removeEventListener('pointercancel', onCancel);
	}
	function endDrag(drop) {
		var d = D; D = null; S.dragging = false;
		cleanupListeners();
		document.body.classList.remove('mck-is-dragging');
		if (d.ghost) { d.ghost.remove(); }
		app.querySelectorAll('.mck-cell.is-over').forEach(function (x) { x.classList.remove('is-over'); });
		var cell = d.ph && d.ph.parentNode && d.ph.parentNode.classList.contains('mck-cell') ? d.ph.parentNode : null;
		if (!drop || !cell) { renderView(); return; }
		var cid = +cell.dataset.col, sid = +cell.dataset.lane, t = d.t;
		/* rang réel dans la cellule complète (même si un filtre masque des tâches) */
		var next = d.ph.nextElementSibling;
		while (next && !next.classList.contains('mck-card')) { next = next.nextElementSibling; }
		if (next && +next.dataset.id === t.id) { next = next.nextElementSibling; while (next && !next.classList.contains('mck-card')) { next = next.nextElementSibling; } }
		var full = S.board.tasks.filter(function (x) { return x.is_active && x.column_id === cid && x.swimlane_id === sid && x.id !== t.id; }).sort(function (a, z) { return a.position - z.position || a.id - z.id; });
		var pos = next ? full.map(function (x) { return x.id; }).indexOf(+next.dataset.id) : full.length;
		if (pos < 0) { pos = full.length; }
		var col = colById(cid);
		var moved = t.column_id !== cid || t.swimlane_id !== sid;
		/* mise à jour locale immédiate */
		full.splice(pos, 0, t);
		full.forEach(function (x, i) { x.position = i + 1; });
		t.column_id = cid; t.swimlane_id = sid;
		renderView();
		if (moved && col && col.task_limit) {
			var n = S.board.tasks.filter(function (x) { return x.is_active && x.column_id === cid; }).length;
			if (n > col.task_limit) { toast('Limite de « ' + col.title + ' » dépassée : ' + n + ' / ' + col.task_limit + ' tâches.', 'warn'); }
		}
		api('POST', 'tasks/' + t.id + '/move', { column_id: cid, swimlane_id: sid, position: pos }).then(function (nt) {
			Object.assign(t, nt);
			if (moved && col) { toast('#' + t.id + ' déplacée vers « ' + col.title + ' ».'); }
		}).catch(function (e) { fail(e); reload(); });
	}

	/* ================================================================ */
	/* Vue Liste                                                        */
	/* ================================================================ */
	function viewList(v) {
		var sortKey = store('sort') || 'position', dir = store('sortdir') === 'desc' ? -1 : 1;
		var rows = filtered();
		var key = {
			id: function (t) { return t.id; }, title: function (t) { return norm(t.title); },
			column: function (t) { var c = colById(t.column_id); return c ? c.position : 0; },
			lane: function (t) { var l = laneById(t.swimlane_id); return l ? l.position : 0; },
			category: function (t) { var c = catById(t.category_id); return c ? norm(c.name) : '~'; },
			owner: function (t) { return t.owner ? norm(t.owner.name) : '~'; },
			priority: function (t) { return t.priority; },
			due: function (t) { return t.date_due || '9999'; },
			updated: function (t) { return t.updated_at; },
			position: function (t) { var c = colById(t.column_id); return (c ? c.position : 0) * 100000 + t.position; }
		};
		var kf = key[sortKey] || key.position;
		rows.sort(function (a, z) { var x = kf(a), y = kf(z); return (x < y ? -1 : x > y ? 1 : 0) * dir; });
		var th = function (k, label) {
			return el('th', null, el('button', { type: 'button', class: 'mck-sort' + (sortKey === k ? ' is-' + (dir > 0 ? 'asc' : 'desc') : ''), onclick: function () {
				if (sortKey === k) { store('sortdir', dir > 0 ? 'desc' : 'asc'); } else { store('sort', k); store('sortdir', 'asc'); }
				renderView();
			} }, label));
		};
		var tb = el('tbody');
		rows.forEach(function (t) {
			var c = colById(t.column_id), l = laneById(t.swimlane_id), cat = catById(t.category_id), ds = dueState(t);
			tb.appendChild(el('tr', { class: 'is-click' + (t.is_active ? '' : ' is-closed'), onclick: function () { go('#/tache/' + t.id); } },
				el('td', { class: 'mck-num' }, '#' + t.id),
				el('td', null, el('span', { class: 'mck-dot', style: { background: hex(t.color) } }), el('a', { href: '#/tache/' + t.id }, t.title), t.is_active ? null : el('span', { class: 'mck-badge' }, 'Fermée'),
					t.tags.length ? el('div', { class: 'mck-tags' }, t.tags.map(function (g) { return el('span', { class: 'mck-tag' }, g); })) : null),
				el('td', null, c ? c.title : ''),
				S.board.swimlanes.length > 1 ? el('td', null, l ? l.name : '') : null,
				el('td', null, cat ? cat.name : '—'),
				el('td', null, t.owner ? [avatar(t.owner), ' ', t.owner.name] : el('span', { class: 'mck-muted' }, 'Personne')),
				el('td', null, t.priority ? el('span', { class: 'mck-prio p' + t.priority }, PRIO[t.priority]) : '—'),
				el('td', { class: ds ? 'is-' + ds : '' }, t.date_due ? frDate(t.date_due) : '—'),
				el('td', { class: 'mck-muted' }, ago(t.updated_at))));
		});
		v.appendChild(el('div', { class: 'mck-listbar' },
			el('label', { class: 'mck-check' }, el('input', { type: 'checkbox', checked: S.closed, onchange: function (e) { S.closed = e.target.checked; loadBoard(S.pid).then(render).catch(fail); } }), ' Inclure les tâches fermées'),
			el('span', { class: 'mck-muted' }, rows.length + ' tâche(s)'),
			el('span', { class: 'mck-grow' }),
			el('button', { class: 'btn', type: 'button', onclick: exportCsv }, icon('down'), 'Exporter (CSV)')));
		v.appendChild(rows.length ? el('div', { class: 'mck-table-wrap' }, el('table', { class: 'mck-table' }, el('thead', null, el('tr', null,
			th('id', 'N°'), th('title', 'Titre'), th('column', 'Colonne'), S.board.swimlanes.length > 1 ? th('lane', 'Couloir') : null, th('category', 'Catégorie'), th('owner', 'Assignée à'), th('priority', 'Priorité'), th('due', 'Échéance'), th('updated', 'Activité'))), tb))
			: el('div', { class: 'mck-empty' }, 'Aucune tâche.'));
	}

	function exportCsv() {
		api('GET', 'projects/' + S.pid + '/export').then(function (r) {
			var a = el('a', { href: URL.createObjectURL(new Blob([r.csv], { type: 'text/csv;charset=utf-8' })), download: r.filename });
			document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
		}).catch(fail);
	}

	/* ================================================================ */
	/* Vue Calendrier (échéances)                                       */
	/* ================================================================ */
	function viewCalendar(v) {
		if (!S.cal) { var n = new Date(); S.cal = { y: n.getFullYear(), m: n.getMonth() }; }
		var y = S.cal.y, m = S.cal.m;
		var first = new Date(y, m, 1), start = new Date(y, m, 1 - ((first.getDay() + 6) % 7));
		var tasks = filtered(), byDay = {};
		tasks.forEach(function (t) { if (t.date_due) { (byDay[t.date_due] = byDay[t.date_due] || []).push(t); } });
		var label = first.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' });
		v.appendChild(el('div', { class: 'mck-calbar' },
			el('button', { class: 'btn', type: 'button', onclick: function () { S.cal.m--; if (S.cal.m < 0) { S.cal.m = 11; S.cal.y--; } renderView(); } }, '‹'),
			el('b', { class: 'mck-calmonth' }, label.charAt(0).toUpperCase() + label.slice(1)),
			el('button', { class: 'btn', type: 'button', onclick: function () { S.cal.m++; if (S.cal.m > 11) { S.cal.m = 0; S.cal.y++; } renderView(); } }, '›'),
			el('button', { class: 'btn', type: 'button', onclick: function () { S.cal = null; renderView(); } }, 'Aujourd\'hui'),
			canEdit() ? el('span', { class: 'mck-muted mck-small' }, 'Glissez une tâche sur un autre jour pour changer son échéance.') : null));
		var grid = el('div', { class: 'mck-cal' });
		['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'].forEach(function (d) { grid.appendChild(el('div', { class: 'mck-calhead' }, d)); });
		var td = today();
		for (var i = 0; i < 42; i++) {
			var d = new Date(start); d.setDate(start.getDate() + i);
			var key = ymd(d);
			var day = el('div', { class: 'mck-calday' + (d.getMonth() !== m ? ' is-out' : '') + (key === td ? ' is-today' : ''), dataset: { day: key } }, el('span', { class: 'mck-calnum' }, d.getDate()));
			(byDay[key] || []).forEach(function (t) {
				var it = el('a', { href: '#/tache/' + t.id, class: 'mck-calitem' + (t.is_active ? '' : ' is-closed') + (dueState(t) === 'late' ? ' is-late' : ''), style: { '--c': hex(t.color) }, draggable: canEdit() ? 'true' : null, title: '#' + t.id + ' ' + t.title,
					ondragstart: function (e) { e.dataTransfer.setData('text/plain', String(t.id)); e.dataTransfer.effectAllowed = 'move'; } }, '#' + t.id + ' ' + t.title);
				day.appendChild(it);
			});
			if (canEdit()) {
				day.addEventListener('dragover', function (e) { e.preventDefault(); this.classList.add('is-over'); });
				day.addEventListener('dragleave', function () { this.classList.remove('is-over'); });
				day.addEventListener('drop', function (e) {
					e.preventDefault(); this.classList.remove('is-over');
					var id = +e.dataTransfer.getData('text/plain'), t = taskById(id), nd = this.dataset.day;
					if (!t || t.date_due === nd) { return; }
					t.date_due = nd; renderView();
					api('PUT', 'tasks/' + id, { date_due: nd }).then(function (nt) { Object.assign(t, nt); toast('Échéance de #' + id + ' : ' + frDate(nd)); }).catch(function (er) { fail(er); reload(); });
				});
			}
			grid.appendChild(day);
		}
		v.appendChild(grid);
		var none = tasks.filter(function (t) { return !t.date_due && t.is_active; });
		if (none.length) {
			v.appendChild(el('details', { class: 'mck-sec' }, el('summary', null, 'Tâches sans échéance (' + none.length + ')'),
				el('ul', { class: 'mck-plain' }, none.map(function (t) { return el('li', null, el('span', { class: 'mck-dot', style: { background: hex(t.color) } }), el('a', { href: '#/tache/' + t.id }, '#' + t.id + ' ' + t.title)); }))));
		}
	}

	/* ================================================================ */
	/* Vue Activité                                                     */
	/* ================================================================ */
	function actText(a) {
		var d = a.data || {}, t = a.task_id ? '#' + a.task_id + ' « ' + (d.title || '') + ' »' : '« ' + (d.title || '') + ' »';
		switch (a.event) {
			case 'project.create': return 'a créé le projet';
			case 'project.update': return 'a modifié le projet';
			case 'task.create': return 'a créé la tâche ' + t;
			case 'task.update': return 'a modifié ' + t + (d.fields ? ' (' + d.fields.map(function (f) { return FIELDS[f] || f; }).join(', ') + ')' : '');
			case 'task.assign': return 'a assigné ' + t + ' à ' + d.user;
			case 'task.move': return 'a déplacé ' + t + ' de « ' + d.from + ' » vers « ' + d.to + ' »';
			case 'task.close': return 'a fermé ' + t;
			case 'task.open': return 'a rouvert ' + t;
			case 'task.delete': return 'a supprimé la tâche #' + d.id + ' « ' + d.title + ' »';
			case 'task.duplicate': return 'a dupliqué #' + d.from + ' en ' + t;
			case 'task.transfer': return 'a transféré ' + t + ' depuis le projet « ' + d.from + ' »';
			case 'task.transfer_out': return 'a transféré « ' + d.title + ' » vers le projet « ' + d.to + ' »';
			case 'subtask.create': return 'a ajouté la sous-tâche « ' + d.sub + ' » à ' + t;
			case 'subtask.status': return 'a passé la sous-tâche « ' + d.sub + ' » à « ' + SUB[d.status] + ' » (' + t + ')';
			case 'comment.create': return 'a commenté ' + t;
			case 'file.create': return 'a joint « ' + d.name + ' » à ' + t;
			case 'file.delete': return 'a retiré le fichier « ' + d.name + ' » de ' + t;
			case 'link.create': return 'a lié ' + t + ' : ' + d.label + ' ' + d.other;
			case 'team.create': return 'a créé l\'équipe « ' + d.name + ' »';
			case 'member.set': return 'a donné le rôle ' + (ROLES[d.role] || d.role) + ' à ' + d.user;
			case 'columns.create': return 'a ajouté la colonne « ' + d.name + ' »';
			case 'columns.update': return 'a modifié la colonne « ' + d.name + ' »';
			case 'columns.delete': return 'a supprimé la colonne « ' + d.name + ' »';
			case 'swimlanes.create': return 'a ajouté le couloir « ' + d.name + ' »';
			case 'swimlanes.update': return 'a modifié le couloir « ' + d.name + ' »';
			case 'swimlanes.delete': return 'a supprimé le couloir « ' + d.name + ' »';
			case 'categories.create': return 'a ajouté la catégorie « ' + d.name + ' »';
			case 'categories.update': return 'a modifié la catégorie « ' + d.name + ' »';
			case 'categories.delete': return 'a supprimé la catégorie « ' + d.name + ' »';
			default: return a.event;
		}
	}
	function activityList(list) {
		var ul = el('ul', { class: 'mck-activity' }), lastDay = '';
		list.forEach(function (a) {
			var day = a.created_at.slice(0, 10);
			if (day !== lastDay) { lastDay = day; ul.appendChild(el('li', { class: 'mck-actday' }, day === today() ? 'Aujourd\'hui' : frDate(day))); }
			var txt = el('span', { class: 'mck-acttext' }, el('b', null, a.user ? a.user.name : 'Quelqu\'un'), ' ' + actText(a));
			if (a.data && a.data.excerpt) { txt.appendChild(el('q', null, a.data.excerpt)); }
			ul.appendChild(el('li', { class: a.task_id ? 'is-click' : '', onclick: a.task_id ? function () { go('#/tache/' + a.task_id); } : null },
				avatar(a.user), txt, el('time', { class: 'mck-muted', datetime: a.created_at, title: frDate(a.created_at) + ' ' + a.created_at.slice(11, 16) }, a.created_at.slice(11, 16))));
		});
		return list.length ? ul : el('p', { class: 'mck-muted' }, 'Aucune activité.');
	}
	function viewActivity(v) {
		v.appendChild(el('div', { class: 'mck-loading' }, 'Chargement…'));
		api('GET', 'projects/' + S.pid + '/activity', null, { limit: 150 }).then(function (list) { clear(v).appendChild(el('div', { class: 'mck-box' }, activityList(list))); }).catch(fail);
	}

	/* ================================================================ */
	/* Vue Statistiques                                                 */
	/* ================================================================ */
	function bars(title, rows, total) {
		var max = Math.max.apply(null, rows.map(function (r) { return r[1]; }).concat([1]));
		return el('div', { class: 'mck-box mck-chart' }, el('h3', null, title),
			rows.length ? el('ul', { class: 'mck-bars' }, rows.map(function (r) {
				return el('li', null, el('span', { class: 'mck-bar-label', title: r[0] }, r[2] ? el('span', { class: 'mck-dot', style: { background: r[2] } }) : null, r[0]),
					el('span', { class: 'mck-bar' + (r[3] ? ' is-over' : '') }, el('i', { style: { width: Math.round(100 * r[1] / max) + '%', background: r[2] || null } })),
					el('b', null, r[1] + (total ? ' (' + Math.round(100 * r[1] / total) + ' %)' : '')));
			})) : el('p', { class: 'mck-muted' }, 'Pas de données.'));
	}
	function viewStats(v) {
		var all = S.board.tasks, open = all.filter(function (t) { return t.is_active; }), closed = all.filter(function (t) { return !t.is_active; });
		var late = open.filter(function (t) { return dueState(t) === 'late'; }).length;
		var est = all.reduce(function (s, t) { return s + t.time_estimated; }, 0), spent = all.reduce(function (s, t) { return s + t.time_spent; }, 0);
		var lead = [], cycle = [];
		closed.forEach(function (t) {
			if (!t.date_completed) { return; }
			var end = new Date(t.date_completed.replace(' ', 'T')).getTime();
			lead.push((end - new Date(t.created_at.replace(' ', 'T')).getTime()) / 86400000);
			if (t.date_started) { cycle.push((end - new Date(t.date_started + 'T00:00:00').getTime()) / 86400000); }
		});
		var avg = function (a) { return a.length ? (Math.round(10 * a.reduce(function (s, x) { return s + x; }, 0) / a.length) / 10).toString().replace('.', ',') + ' j' : '—'; };
		var done = all.length ? Math.round(100 * closed.length / all.length) : 0;
		v.appendChild(el('div', { class: 'mck-kpis' },
			kpi(open.length, 'Tâches ouvertes'), kpi(closed.length, 'Tâches fermées'), kpi(done + ' %', 'Avancement'), kpi(late, 'En retard', late ? 'is-late' : ''),
			kpi(hours(spent) + ' / ' + hours(est), 'Temps passé / estimé'), kpi(avg(lead), 'Délai moyen (création → fin)'), kpi(avg(cycle), 'Cycle moyen (début → fin)')));
		var g = el('div', { class: 'mck-charts' });
		g.appendChild(bars('Tâches ouvertes par colonne', S.board.columns.map(function (c) {
			var n = open.filter(function (t) { return t.column_id === c.id; }).length; return [c.title + (c.task_limit ? ' (limite ' + c.task_limit + ')' : ''), n, null, c.task_limit && n > c.task_limit];
		}), open.length));
		var byUser = {};
		open.forEach(function (t) { var k = t.owner ? t.owner.name : 'Non assignées'; byUser[k] = (byUser[k] || 0) + 1; });
		g.appendChild(bars('Répartition par personne (ouvertes)', Object.keys(byUser).sort(function (a, z) { return byUser[z] - byUser[a]; }).map(function (k) { return [k, byUser[k]]; }), open.length));
		var byCat = {};
		open.forEach(function (t) { var c = catById(t.category_id); var k = c ? c.name : 'Sans catégorie'; byCat[k] = byCat[k] || [0, c && c.color ? hex(c.color) : null]; byCat[k][0]++; });
		g.appendChild(bars('Répartition par catégorie (ouvertes)', Object.keys(byCat).map(function (k) { return [k, byCat[k][0], byCat[k][1]]; }), open.length));
		g.appendChild(bars('Priorités (ouvertes)', [3, 2, 1, 0].map(function (p) { return [p ? PRIO[p] : 'Sans priorité', open.filter(function (t) { return t.priority === p; }).length]; }), open.length));
		var byColor = {};
		open.forEach(function (t) { byColor[t.color] = (byColor[t.color] || 0) + 1; });
		g.appendChild(bars('Couleurs (ouvertes)', Object.keys(byColor).map(function (k) { return [(S.me.colors[k] || [k])[0], byColor[k], hex(k)]; }), open.length));
		var weeks = [];
		for (var i = 7; i >= 0; i--) {
			var ws = addDays(today(), -7 * i - ((new Date().getDay() + 6) % 7)), we = addDays(ws, 6);
			weeks.push(['Sem. du ' + shortDate(ws), closed.filter(function (t) { return t.date_completed && t.date_completed.slice(0, 10) >= ws && t.date_completed.slice(0, 10) <= we; }).length]);
		}
		g.appendChild(bars('Tâches terminées par semaine', weeks));
		v.appendChild(g);
	}

	/* ================================================================ */
	/* Fenêtre modale                                                   */
	/* ================================================================ */
	var M = null;
	function openModal(title, body, opts) {
		closeModal(true);
		opts = opts || {};
		var wrap = el('div', { class: 'mck-modal-wrap mck' + (opts.wide ? ' is-wide' : ''), role: 'dialog', 'aria-modal': 'true', 'aria-label': typeof title === 'string' ? title : 'Fenêtre',
			onmousedown: function (e) { if (e.target === wrap) { closeModal(); } } });
		var box = el('div', { class: 'mck-modal' });
		box.appendChild(el('header', { class: 'mck-modal-head', style: opts.color ? { '--c': opts.color } : null }, el('div', { class: 'mck-modal-title' }, title),
			el('button', { class: 'mck-iconbtn', type: 'button', 'aria-label': 'Fermer', onclick: function () { closeModal(); } }, icon('x'))));
		box.appendChild(el('div', { class: 'mck-modal-body' }, body));
		wrap.appendChild(box);
		document.body.appendChild(wrap);
		document.body.classList.add('mck-modal-open');
		M = { wrap: wrap, onclose: opts.onclose, back: opts.back };
		var f = opts.wide ? box.querySelector('.mck-modal-head .mck-iconbtn') : (box.querySelector('[autofocus]') || box.querySelector('input,textarea,select,button.mck-iconbtn'));
		if (f) { setTimeout(function () { f.focus(); }, 30); }
		return box;
	}
	function closeModal(silent) {
		if (!M) { return; }
		var m = M; M = null;
		m.wrap.remove();
		document.body.classList.remove('mck-modal-open');
		if (!silent) {
			if (m.onclose) { m.onclose(); }
			if (m.back && location.hash !== m.back) { history.replaceState(null, '', m.back); if (S.board) { render(); } }
		}
	}
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && M) { closeModal(); return; }
		var tag = (e.target.tagName || '').toLowerCase();
		if (tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable || e.ctrlKey || e.metaKey || e.altKey || M) { return; }
		if (e.key === 'n' && S.board && canEdit()) { e.preventDefault(); newTask(); }
		if ((e.key === '/' || e.key === 'f') && app.querySelector('.mck-filter-in')) { e.preventDefault(); app.querySelector('.mck-filter-in').focus(); }
		if (e.key === 'b' && S.board) { go('#/projet/' + S.pid); }
		if (e.key === 'l' && S.board) { go('#/projet/' + S.pid + '/liste'); }
		if (e.key === 'c' && S.board) { go('#/projet/' + S.pid + '/calendrier'); }
	});

	function field(label, input, help) {
		var ctl = input && /^(INPUT|SELECT|TEXTAREA)$/.test(input.tagName);
		return el(ctl ? 'label' : 'div', { class: 'mck-field' }, el('span', { class: 'mck-label' }, label), input, help ? el('small', { class: 'mck-help' }, help) : null);
	}
	function select(name, opts, cur) {
		return el('select', { name: name }, opts.map(function (o) { return el('option', { value: o[0], selected: String(o[0]) === String(cur) }, o[1]); }));
	}
	function colorPicker(name, cur, onpick) {
		var wrap = el('div', { class: 'mck-colors', role: 'radiogroup', 'aria-label': 'Couleur' });
		var hidden = el('input', { type: 'hidden', name: name, value: cur });
		Object.keys(S.me.colors).forEach(function (k) {
			wrap.appendChild(el('button', { type: 'button', class: 'mck-swatch' + (k === cur ? ' is-on' : ''), style: { background: S.me.colors[k][1] }, title: S.me.colors[k][0], role: 'radio', 'aria-checked': k === cur ? 'true' : 'false',
				onclick: function () { hidden.value = k; wrap.querySelectorAll('.mck-swatch').forEach(function (b) { b.classList.remove('is-on'); b.setAttribute('aria-checked', 'false'); }); this.classList.add('is-on'); this.setAttribute('aria-checked', 'true'); if (onpick) { onpick(k); } } }));
		});
		wrap.appendChild(hidden);
		return wrap;
	}
	function formData(form) {
		var d = {};
		Array.prototype.forEach.call(form.elements, function (e) {
			if (!e.name) { return; }
			if (e.type === 'checkbox') { d[e.name] = e.checked ? 1 : 0; } else { d[e.name] = e.value; }
		});
		return d;
	}
	function userOpts(withNone) {
		var o = withNone ? [[0, 'Personne']] : [];
		return o.concat(assignable().map(function (m) { return [m.id, m.name + (m.id === S.me.user.id ? ' (moi)' : '')]; }));
	}

	/* ---------- Catégorie : choix + création à la volée ---------- */
	function addDefaultCats(cb) {
		api('POST', 'projects/' + S.pid + '/categories/defaults').then(function (r) {
			return api('GET', 'projects/' + S.pid, null, { closed: S.closed ? 1 : '' }).then(function (nb) {
				S.board.categories = nb.categories;
				toast(r.added ? r.added + ' catégorie(s) ajoutée(s).' : 'Toutes les catégories prédéfinies existent déjà.');
				if (cb) { cb(); }
			});
		}).catch(fail);
	}
	function catSelect(cur, onchange) {
		var b = S.board;
		var sel = el('select', { name: 'category_id', 'aria-label': 'Catégorie' });
		var nin = el('input', { type: 'text', maxlength: 190, placeholder: 'Nom de la nouvelle catégorie', 'aria-label': 'Nouvelle catégorie' });
		var ncol = el('select', { 'aria-label': 'Couleur de la catégorie' }, Object.keys(S.me.colors).map(function (k) { return el('option', { value: k, selected: k === 'blue' }, S.me.colors[k][0]); }));
		var row = el('div', { class: 'mck-inline-form', hidden: true });
		var box = el('div', { class: 'mck-catsel' }, sel, row);
		function fill(val) {
			clear(sel);
			[[0, 'Aucune']].concat(b.categories.map(function (c) { return [c.id, c.name]; })).forEach(function (o) { sel.appendChild(el('option', { value: o[0], selected: String(o[0]) === String(val) }, o[1])); });
			sel.appendChild(el('option', { value: '__new' }, '+ Nouvelle catégorie…'));
		}
		function create() {
			var n = nin.value.trim();
			if (!n) { nin.focus(); return; }
			api('POST', 'projects/' + S.pid + '/categories', { name: n, color: ncol.value }).then(function (c) {
				if (!b.categories.some(function (x) { return x.id === c.id; })) { b.categories.push({ id: c.id, name: c.name, color: c.color }); b.categories.sort(function (x, y) { return x.name.localeCompare(y.name, 'fr'); }); }
				row.hidden = true; nin.value = ''; fill(c.id);
				toast(c.existing ? 'Cette catégorie existe déjà : elle est sélectionnée.' : 'Catégorie « ' + c.name + ' » créée.');
				if (onchange) { onchange(c.id); }
			}).catch(fail);
		}
		nin.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); create(); } });
		row.append(nin, ncol, el('button', { class: 'btn', type: 'button', onclick: create }, icon('plus'), 'Créer'),
			canManage() ? el('button', { class: 'mck-linkbtn', type: 'button', onclick: function () { addDefaultCats(function () { fill(sel.value === '__new' ? 0 : sel.value); row.hidden = true; }); } }, 'Ajouter la liste prédéfinie') : null);
		sel.addEventListener('change', function () {
			if (sel.value === '__new') { row.hidden = false; nin.focus(); } else { row.hidden = true; if (onchange) { onchange(+sel.value); } }
		});
		fill(cur);
		return box;
	}

	/* ---------- Nouvelle tâche / modification ---------- */
	function newTask(pre) {
		pre = pre || {};
		var task = pre.task || null, b = S.board;
		var V = function (k, d) { return task ? task[k] : d; };
		var lanes = b.swimlanes.filter(function (s) { return s.is_active; });
		var form = el('form', { class: 'mck-form' });
		form.appendChild(field('Titre', el('input', { type: 'text', name: 'title', required: true, maxlength: 255, autofocus: true, value: V('title', ''), placeholder: 'Ex. : Installer le serveur DHCP Kea' })));
		form.appendChild(field('Description', el('textarea', { name: 'description', rows: task ? 6 : 4, value: V('description', ''), placeholder: 'Markdown accepté : **gras**, listes, - [ ] cases à cocher, liens, #12 pour citer une tâche' })));
		form.appendChild(el('div', { class: 'mck-grid2' },
			task ? null : field('Colonne', select('column_id', b.columns.map(function (c) { return [c.id, c.title]; }), pre.column_id || (b.columns[0] || {}).id)),
			task ? null : (lanes.length > 1 ? field('Couloir', select('swimlane_id', lanes.map(function (l) { return [l.id, l.name]; }), pre.swimlane_id || lanes[0].id)) : el('input', { type: 'hidden', name: 'swimlane_id', value: pre.swimlane_id || (lanes[0] || {}).id })),
			field('Assignée à', select('owner_id', userOpts(true), task ? task.owner_id : (pre.owner_id !== undefined ? pre.owner_id : 0))),
			field('Catégorie', catSelect(V('category_id', 0))),
			field('Priorité', select('priority', PRIO.map(function (p, i) { return [i, i ? p : 'Aucune']; }), V('priority', 0))),
			field('Échéance', el('input', { type: 'date', name: 'date_due', value: task ? task.date_due : (pre.date_due || '') })),
			task ? field('Début', el('input', { type: 'date', name: 'date_started', value: task.date_started })) : null,
			field('Complexité', el('input', { type: 'number', name: 'score', min: 0, max: 999, value: V('score', 0) })),
			field('Temps estimé (h)', el('input', { type: 'number', name: 'time_estimated', min: 0, step: '0.25', value: V('time_estimated', 0) }))));
		form.appendChild(field('Étiquettes', el('input', { type: 'text', name: 'tags', value: task ? task.tags.join(', ') : '', placeholder: 'Séparées par des virgules : réseau, urgent' })));
		form.appendChild(field('Couleur', colorPicker('color', V('color', 'yellow'))));

		/* pièces jointes (envoyées après l'enregistrement) */
		var pending = [];
		var plist = el('ul', { class: 'mck-files mck-pending' });
		var fin = el('input', { type: 'file', multiple: true, hidden: true, onchange: function (e) { add(e.target.files); e.target.value = ''; } });
		function draw() {
			clear(plist);
			pending.forEach(function (f, i) {
				plist.appendChild(el('li', null, el('span', { class: 'mck-fileic' }, icon('clip')), el('div', { class: 'mck-fileinfo' }, f.name, el('small', { class: 'mck-muted' }, ' ' + Math.max(1, Math.round(f.size / 1024)) + ' Ko')),
					el('button', { class: 'mck-iconbtn', type: 'button', title: 'Retirer', onclick: function () { pending.splice(i, 1); draw(); } }, icon('x'))));
			});
		}
		function add(list) {
			Array.prototype.slice.call(list || []).forEach(function (f) {
				if (C.maxUpload && f.size > C.maxUpload) { toast('Trop volumineux : ' + f.name, 'err'); return; }
				pending.push(f);
			});
			draw();
		}
		var drop = el('div', { class: 'mck-drop', tabindex: '0', role: 'button', onclick: function () { fin.click(); }, onkeydown: function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fin.click(); } } },
			icon('clip'), ' Joindre des fichiers : déposez-les ici ou cliquez (' + Math.round((C.maxUpload || 0) / 1048576) + ' Mo max. par fichier)', fin);
		drop.addEventListener('dragover', function (e) { e.preventDefault(); drop.classList.add('is-over'); });
		drop.addEventListener('dragleave', function () { drop.classList.remove('is-over'); });
		drop.addEventListener('drop', function (e) { e.preventDefault(); drop.classList.remove('is-over'); add(e.dataTransfer.files); });
		form.appendChild(el('div', { class: 'mck-field' }, el('span', { class: 'mck-label' }, 'Pièces jointes' + (task && task.nb_files ? ' (' + task.nb_files + ' déjà jointe(s), à gérer dans la fiche)' : '')), plist, drop));

		var again = task ? null : el('input', { type: 'checkbox' });
		form.appendChild(el('div', { class: 'mck-actions' }, again ? el('label', { class: 'mck-check' }, again, ' Créer une autre tâche ensuite') : null, el('span', { class: 'mck-grow' }),
			el('button', { class: 'btn', type: 'button', onclick: function () { closeModal(); } }, 'Annuler'),
			el('button', { class: 'btn primary', type: 'submit' }, task ? 'Enregistrer' : 'Créer la tâche')));
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var d = formData(form);
			if (d.category_id === '__new') { d.category_id = 0; }
			var btn = form.querySelector('[type=submit]'); btn.disabled = true;
			var req;
			if (task) { req = api('PUT', 'tasks/' + task.id, d); } else { d.project_id = S.pid; req = api('POST', 'tasks', d); }
			req.then(function (t) {
				var up = pending.reduce(function (pr, f) { return pr.then(function () { var fd = new FormData(); fd.append('file', f); return api('POST', 'tasks/' + t.id + '/files', fd); }); }, Promise.resolve());
				return up.then(function () { return pending.length ? api('GET', 'tasks/' + t.id).then(function (r) { return r.task; }) : t; });
			}).then(function (t) {
				if (task) { Object.assign(task, t); var bt = taskById(t.id); if (bt && bt !== task) { Object.assign(bt, t); } toast('Tâche #' + t.id + ' modifiée.'); closeModal(true); }
				else { S.board.tasks.push(t); toast('Tâche #' + t.id + ' créée.'); if (again.checked) { newTask({ column_id: t.column_id, swimlane_id: t.swimlane_id }); } else { closeModal(); } }
				renderView();
			}).catch(function (er) { btn.disabled = false; fail(er); });
		});
		openModal((task ? 'Modifier la tâche #' + task.id : 'Nouvelle tâche') + ' · ' + b.project.name, form);
	}

	/* ---------- Ajouter un membre (présent dans WordPress ET dans l'annuaire LDAP) ---------- */
	function ldapSearchBox(onpick, exclude) {
		var sIn = el('input', { type: 'search', placeholder: 'Rechercher un utilisateur (nom, identifiant, e-mail)…', 'aria-label': 'Rechercher un utilisateur', autocomplete: 'off', autofocus: true });
		var sRes = el('ul', { class: 'mck-suggest' });
		sIn.addEventListener('input', debounce(function () {
			clear(sRes);
			if (sIn.value.trim().length < 2) { return; }
			api('GET', 'ldap/users', null, { search: sIn.value.trim() }).then(function (list) {
				clear(sRes);
				list.filter(function (u) { return !exclude(u); }).forEach(function (u) {
					sRes.appendChild(el('li', null, el('button', { type: 'button', onclick: function () { onpick(u); } }, avatar(u), ' ' + u.name + (u.email ? ' · ' + u.email : ''))));
				});
				if (!sRes.children.length) { sRes.appendChild(el('li', { class: 'mck-muted' }, 'Aucun utilisateur présent à la fois dans WordPress et dans l\'annuaire LDAP.')); }
			}).catch(function (er) { clear(sRes); sRes.appendChild(el('li', { class: 'mck-muted' }, er.message)); });
		}, 250));
		return [sIn, sRes];
	}
	function addMember() {
		var b = S.board, body = el('div', { class: 'mck-form' });
		var role = select('role', [['member', 'Membre'], ['manager', 'Responsable'], ['viewer', 'Lecteur']], 'member');
		var sb = ldapSearchBox(function (u) {
			api('POST', 'projects/' + S.pid + '/members', { user_id: u.id, role: role.value }).then(function (list) {
				b.members = list; toast(u.name + ' ajouté(e) au projet.'); closeModal(true); render();
			}).catch(fail);
		}, function (u) { return b.members.some(function (m) { return m.id === u.id; }); });
		body.append(el('p', { class: 'mck-muted mck-small' }, 'Seuls les comptes présents dans WordPress et reliés à l\'annuaire LDAP peuvent être ajoutés.'),
			el('div', { class: 'mck-inline-form' }, sb[0], role), sb[1],
			el('div', { class: 'mck-actions' }, el('span', { class: 'mck-grow' }), el('button', { class: 'btn', type: 'button', onclick: function () { closeModal(); } }, 'Fermer')));
		openModal('Ajouter un membre · ' + b.project.name, body);
	}

	/* ---------- Créer une équipe : groupe + sous-groupe WordPress et LDAP ---------- */
	function newTeam() {
		var b = S.board, chosen = [], body = el('form', { class: 'mck-form' });
		var name = el('input', { type: 'text', required: true, maxlength: 190, autofocus: true, placeholder: 'Ex. : Équipe réseau' });
		var note = el('p', { class: 'mck-muted mck-small' }, 'Vérification de l\'annuaire…');
		api('GET', 'ldap/status').then(function (st) {
			note.textContent = st.writable ? 'Le groupe « equipe-… » et son sous-groupe « equipe-…-responsables » seront créés dans l\'annuaire LDAP et dans WordPress (rôles « Groupe : … »).'
				: (st.available ? 'L\'extension MCIE LDAP ne peut pas écrire dans l\'annuaire : l\'équipe sera créée dans le Kanban seulement.' : 'L\'extension MCIE LDAP n\'est pas active : l\'équipe sera créée dans le Kanban seulement.');
		}).catch(function () { note.textContent = ''; });
		var list = el('ul', { class: 'mck-struct' });
		function draw() {
			clear(list);
			chosen.forEach(function (c, i) {
				list.appendChild(el('li', null, avatar(c.u), el('span', { class: 'mck-grow' }, c.u.name),
					el('label', { class: 'mck-check' }, el('input', { type: 'checkbox', checked: c.lead, onchange: function (e) { c.lead = e.target.checked; } }), ' Responsable'),
					el('button', { class: 'mck-iconbtn', type: 'button', title: 'Retirer', onclick: function () { chosen.splice(i, 1); draw(); } }, icon('x'))));
			});
		}
		var sb = ldapSearchBox(function (u) { chosen.push({ u: u, lead: false }); draw(); sb[0].value = ''; clear(sb[1]); sb[0].focus(); }, function (u) { return chosen.some(function (c) { return c.u.id === u.id; }); });
		body.append(field('Nom de l\'équipe', name), note, field('Membres (WordPress + LDAP)', sb[0]), sb[1], list,
			el('div', { class: 'mck-actions' }, el('span', { class: 'mck-grow' }), el('button', { class: 'btn', type: 'button', onclick: function () { closeModal(); } }, 'Annuler'), el('button', { class: 'btn primary', type: 'submit' }, 'Créer l\'équipe')));
		body.addEventListener('submit', function (e) {
			e.preventDefault();
			var btn = body.querySelector('[type=submit]'); btn.disabled = true;
			api('POST', 'projects/' + S.pid + '/teams', { name: name.value, members: chosen.map(function (c) { return c.u.id; }), leaders: chosen.filter(function (c) { return c.lead; }).map(function (c) { return c.u.id; }) }).then(function (r) {
				b.members = r.members; closeModal(true); render();
				toast('Équipe « ' + r.team.name + ' » créée' + (r.ldap ? ' (groupe et sous-groupe LDAP + WordPress).' : '.'));
				(r.messages || []).forEach(function (m) { toast(m, 'err'); });
			}).catch(function (er) { btn.disabled = false; fail(er); });
		});
		openModal('Créer une équipe · ' + b.project.name, body);
	}

	/* ---------- Nouveau projet ---------- */
	function newProject() {
		var form = el('form', { class: 'mck-form' });
		form.appendChild(field('Nom du projet', el('input', { type: 'text', name: 'name', required: true, maxlength: 190, autofocus: true, placeholder: 'Ex. : Infrastructure exemple.lan' })));
		form.appendChild(el('div', { class: 'mck-grid2' },
			field('Identifiant', el('input', { type: 'text', name: 'identifier', maxlength: 20, placeholder: 'INFRA' }), 'Court, en majuscules (facultatif)'),
			field('Reprendre la structure de', select('copy_from', [[0, 'Modèle par défaut (Backlog, Prêt, En cours, Terminé)']].concat(S.me.projects.map(function (p) { return [p.id, p.name]; })), 0))));
		form.appendChild(field('Description', el('textarea', { name: 'description', rows: 3 })));
		form.appendChild(el('div', { class: 'mck-grid2' }, field('Début', el('input', { type: 'date', name: 'start_date' })), field('Fin', el('input', { type: 'date', name: 'end_date' }))));
		form.appendChild(field('Couleur', colorPicker('color', 'blue')));
		form.appendChild(el('label', { class: 'mck-check' }, el('input', { type: 'checkbox', name: 'is_public' }), ' Projet public : tous les utilisateurs connectés peuvent le consulter (lecture seule)'));
		form.appendChild(el('div', { class: 'mck-actions' }, el('span', { class: 'mck-grow' }), el('button', { class: 'btn', type: 'button', onclick: function () { closeModal(); } }, 'Annuler'), el('button', { class: 'btn primary', type: 'submit' }, 'Créer le projet')));
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			api('POST', 'projects', formData(form)).then(function (p) { closeModal(true); toast('Projet « ' + p.name + ' » créé.'); S.me = null; go('#/projet/' + p.id); }).catch(fail);
		});
		openModal('Nouveau projet', form);
	}

	/* ================================================================ */
	/* Fiche d'une tâche                                                */
	/* ================================================================ */
	function openTaskRoute(tid) {
		var p = S.me ? Promise.resolve() : loadMe();
		p.then(function () { return api('GET', 'tasks/' + tid); }).then(function (d) {
			var pid = d.task.project_id;
			var ready = S.board && S.board.project.id === pid ? Promise.resolve() : loadBoard(pid).then(function () { S.view = 'board'; render(); });
			return ready.then(function () { if (!app.querySelector('.mck-view')) { render(); } taskModal(d); });
		}).catch(renderError);
	}

	function taskModal(d) {
		var t = d.task, edit = canEdit(), b = S.board, p = b.project;
		var back = '#/projet/' + p.id + (VIEW_SLUG[S.view] || '');
		history.replaceState(null, '', '#/tache/' + t.id);
		var save = function (data, msg) {
			return api('PUT', 'tasks/' + t.id, data).then(function (nt) {
				Object.assign(t, nt);
				var bt = taskById(t.id); if (bt) { Object.assign(bt, nt); } else { b.tasks.push(nt); }
				toast(msg || 'Enregistré.'); renderView(); return nt;
			}).catch(function (e) { fail(e); });
		};
		var refresh = function () { return api('GET', 'tasks/' + t.id).then(function (nd) { var bt = taskById(t.id); if (bt) { Object.assign(bt, nd.task); } renderView(); taskModal(nd); }).catch(fail); };

		/* --- en-tête : titre --- */
		var titleEl = edit
			? el('input', { type: 'text', class: 'mck-title-in', value: t.title, maxlength: 255, 'aria-label': 'Titre', onchange: function (e) { if (e.target.value.trim()) { save({ title: e.target.value }); } } })
			: el('span', null, t.title);
		var head = el('div', { class: 'mck-taskhead' }, el('span', { class: 'mck-num' }, '#' + t.id), t.is_active ? null : el('span', { class: 'mck-badge' }, 'Fermée'), titleEl);

		/* --- colonne principale --- */
		var main = el('div', { class: 'mck-task-main' });

		/* Description */
		var descView = el('div', { class: 'mck-md', html: md(t.description) || '<p class="mck-muted">Pas de description.</p>' });
		var descBox = el('section', { class: 'mck-tsec' }, el('div', { class: 'mck-tsec-head' }, el('h3', null, 'Description'),
			edit ? el('button', { class: 'mck-linkbtn', type: 'button', onclick: function () {
				var ta = el('textarea', { rows: 8, value: t.description, class: 'mck-desc-in' });
				var prev = el('div', { class: 'mck-md mck-preview', hidden: true });
				clear(descBox.querySelector('.mck-tsec-body')).append(ta, prev, el('div', { class: 'mck-actions' },
					el('button', { class: 'mck-linkbtn', type: 'button', onclick: function () { prev.hidden = !prev.hidden; ta.hidden = !prev.hidden; prev.innerHTML = md(ta.value); this.textContent = prev.hidden ? 'Aperçu' : 'Modifier'; } }, 'Aperçu'),
					el('span', { class: 'mck-grow' }),
					el('button', { class: 'btn', type: 'button', onclick: function () { clear(descBox.querySelector('.mck-tsec-body')).appendChild(descView); } }, 'Annuler'),
					el('button', { class: 'btn primary', type: 'button', onclick: function () { save({ description: ta.value }, 'Description enregistrée.').then(function () { descView.innerHTML = md(t.description) || '<p class="mck-muted">Pas de description.</p>'; clear(descBox.querySelector('.mck-tsec-body')).appendChild(descView); }); } }, 'Enregistrer')));
				ta.focus();
			} }, 'Modifier') : null), el('div', { class: 'mck-tsec-body' }, descView));
		main.appendChild(descBox);

		/* Sous-tâches */
		var subList = el('ul', { class: 'mck-subtasks' });
		d.subtasks.forEach(function (s, i) {
			subList.appendChild(el('li', { class: 's' + s.status },
				el('button', { class: 'mck-substate s' + s.status, type: 'button', disabled: !edit, title: SUB[s.status] + (edit ? ' : cliquer pour avancer' : ''), onclick: function () { api('PUT', 'subtasks/' + s.id, { status: (s.status + 1) % 3 }).then(refresh).catch(fail); } }),
				edit ? el('input', { class: 'mck-subtitle', type: 'text', value: s.title, 'aria-label': 'Sous-tâche', onchange: function (e) { api('PUT', 'subtasks/' + s.id, { title: e.target.value }).then(function () { toast('Sous-tâche renommée.'); }).catch(fail); } }) : el('span', { class: 'mck-subtitle' }, s.title),
				edit ? el('select', { class: 'mck-subuser', 'aria-label': 'Assignée à', onchange: function (e) { api('PUT', 'subtasks/' + s.id, { user_id: +e.target.value }).then(refresh).catch(fail); } }, userOpts(true).map(function (o) { return el('option', { value: o[0], selected: o[0] === s.user_id }, o[0] ? o[1] : '—'); })) : (s.user ? avatar(s.user) : null),
				edit ? el('input', { class: 'mck-subtime', type: 'number', min: 0, step: '0.25', value: s.time_spent, title: 'Temps passé (h)', 'aria-label': 'Temps passé en heures', onchange: function (e) { api('PUT', 'subtasks/' + s.id, { time_spent: e.target.value }).then(function () { toast('Temps enregistré.'); }).catch(fail); } }) : (s.time_spent ? el('span', { class: 'mck-muted' }, hours(s.time_spent)) : null),
				edit ? el('span', { class: 'mck-subtools' },
					i > 0 ? el('button', { class: 'mck-iconbtn', type: 'button', title: 'Monter', onclick: function () { api('PUT', 'subtasks/' + s.id, { position: i - 1 }).then(refresh).catch(fail); } }, icon('up')) : null,
					i < d.subtasks.length - 1 ? el('button', { class: 'mck-iconbtn', type: 'button', title: 'Descendre', onclick: function () { api('PUT', 'subtasks/' + s.id, { position: i + 1 }).then(refresh).catch(fail); } }, icon('dn')) : null,
					el('button', { class: 'mck-iconbtn', type: 'button', title: 'Supprimer', onclick: function () { if (confirm('Supprimer la sous-tâche « ' + s.title + ' » ?')) { api('DELETE', 'subtasks/' + s.id).then(refresh).catch(fail); } } }, icon('trash'))) : null));
		});
		var done = d.subtasks.filter(function (s) { return s.status === 2; }).length;
		var subForm = null;
		if (edit) {
			var subIn = el('textarea', { rows: 1, placeholder: 'Nouvelle sous-tâche (une par ligne pour en créer plusieurs)', 'aria-label': 'Nouvelle sous-tâche',
				onkeydown: function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); subForm.requestSubmit ? subForm.requestSubmit() : subForm.dispatchEvent(new Event('submit')); } } });
			var subUser = el('select', { 'aria-label': 'Assignée à' }, userOpts(true).map(function (o) { return el('option', { value: o[0] }, o[0] ? o[1] : 'Personne'); }));
			subForm = el('form', { class: 'mck-inline-form' }, subIn, subUser, el('button', { class: 'btn', type: 'submit' }, icon('plus'), 'Ajouter'));
			subForm.addEventListener('submit', function (e) { e.preventDefault(); if (!subIn.value.trim()) { return; } api('POST', 'tasks/' + t.id + '/subtasks', { title: subIn.value, user_id: +subUser.value }).then(refresh).catch(fail); });
		}
		main.appendChild(el('section', { class: 'mck-tsec' }, el('div', { class: 'mck-tsec-head' }, el('h3', null, 'Sous-tâches'), d.subtasks.length ? el('span', { class: 'mck-muted' }, done + ' / ' + d.subtasks.length) : null),
			d.subtasks.length ? el('div', { class: 'mck-progress' }, el('i', { style: { width: Math.round(100 * done / d.subtasks.length) + '%' } })) : null, subList, subForm));

		/* Liens */
		var linkLabels = [['relates', 'est lié à'], ['blocks', 'bloque'], ['is_blocked_by', 'est bloqué par'], ['duplicates', 'duplique'], ['is_duplicated_by', 'est dupliqué par'], ['is_parent_of', 'est parent de'], ['is_child_of', 'est enfant de']];
		var linkForm = null;
		if (edit) {
			var lsel = select('label', linkLabels, 'relates'), lin = el('input', { type: 'text', placeholder: 'N° de tâche (ex. 12)', inputmode: 'numeric', 'aria-label': 'Numéro de la tâche liée' });
			linkForm = el('form', { class: 'mck-inline-form' }, lsel, lin, el('button', { class: 'btn', type: 'submit' }, icon('link'), 'Lier'));
			linkForm.addEventListener('submit', function (e) { e.preventDefault(); api('POST', 'tasks/' + t.id + '/links', { label: lsel.value, opposite_id: lin.value }).then(refresh).catch(fail); });
		}
		main.appendChild(el('section', { class: 'mck-tsec' }, el('div', { class: 'mck-tsec-head' }, el('h3', null, 'Tâches liées')),
			d.links.length ? el('ul', { class: 'mck-plain mck-links' }, d.links.map(function (l) {
				return el('li', null, el('span', { class: 'mck-muted' }, l.label + ' '), l.task.visible ? el('a', { href: '#/tache/' + l.task.id, class: l.task.is_active ? '' : 'is-closed' }, '#' + l.task.id + ' ' + l.task.title) : el('span', null, '#' + l.task.id + ' (projet non accessible)'),
					edit ? el('button', { class: 'mck-iconbtn', type: 'button', title: 'Retirer le lien', onclick: function () { api('DELETE', 'links/' + l.id).then(refresh).catch(fail); } }, icon('x')) : null);
			})) : el('p', { class: 'mck-muted mck-small' }, 'Aucune tâche liée.'), linkForm));

		/* Fichiers */
		var files = el('ul', { class: 'mck-files' }, d.files.map(function (f) {
			return el('li', null,
				f.is_image ? el('a', { href: f.url, target: '_blank', rel: 'noopener', class: 'mck-thumb' }, el('img', { src: f.url, alt: f.name, loading: 'lazy' })) : el('span', { class: 'mck-fileic' }, icon('clip')),
				el('div', { class: 'mck-fileinfo' }, el('a', { href: f.url, target: '_blank', rel: 'noopener' }, f.name), el('small', { class: 'mck-muted' }, Math.max(1, Math.round(f.size / 1024)) + ' Ko · ' + (f.user ? f.user.name : '') + ' · ' + ago(f.created_at))),
				edit ? el('button', { class: 'mck-iconbtn', type: 'button', title: 'Supprimer', onclick: function () { if (confirm('Supprimer le fichier « ' + f.name + ' » ?')) { api('DELETE', 'files/' + f.id).then(refresh).catch(fail); } } }, icon('trash')) : null);
		}));
		var drop = null;
		if (edit) {
			var fin = el('input', { type: 'file', multiple: true, hidden: true, onchange: function (e) { upload(e.target.files); } });
			drop = el('div', { class: 'mck-drop', tabindex: '0', role: 'button', onclick: function () { fin.click(); }, onkeydown: function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fin.click(); } } },
				icon('clip'), ' Déposez des fichiers ici ou cliquez pour choisir (' + Math.round((C.maxUpload || 0) / 1048576) + ' Mo max. par fichier)', fin);
			drop.addEventListener('dragover', function (e) { e.preventDefault(); drop.classList.add('is-over'); });
			drop.addEventListener('dragleave', function () { drop.classList.remove('is-over'); });
			drop.addEventListener('drop', function (e) { e.preventDefault(); drop.classList.remove('is-over'); upload(e.dataTransfer.files); });
		}
		function upload(list) {
			var arr = Array.prototype.slice.call(list || []);
			if (!arr.length) { return; }
			var big = arr.filter(function (f) { return C.maxUpload && f.size > C.maxUpload; });
			if (big.length) { toast('Trop volumineux : ' + big.map(function (f) { return f.name; }).join(', '), 'err'); arr = arr.filter(function (f) { return big.indexOf(f) === -1; }); }
			drop.classList.add('is-busy');
			arr.reduce(function (p2, f) { return p2.then(function () { var fd = new FormData(); fd.append('file', f); return api('POST', 'tasks/' + t.id + '/files', fd).then(function () { toast('« ' + f.name + ' » ajouté.'); }); }); }, Promise.resolve())
				.then(refresh).catch(function (e) { drop.classList.remove('is-busy'); fail(e); });
		}
		main.appendChild(el('section', { class: 'mck-tsec' }, el('div', { class: 'mck-tsec-head' }, el('h3', null, 'Fichiers'), d.files.length ? el('span', { class: 'mck-muted' }, d.files.length) : null), files, drop));

		/* Commentaires */
		var coms = el('ul', { class: 'mck-comments' }, d.comments.map(function (c) {
			var body = el('div', { class: 'mck-md', html: md(c.comment) });
			return el('li', null, avatar(c.user), el('div', { class: 'mck-combody' },
				el('div', { class: 'mck-comhead' }, el('b', null, c.user ? c.user.name : '—'), el('span', { class: 'mck-muted' }, ago(c.created_at) + (c.updated_at !== c.created_at ? ' · modifié' : '')),
					(c.mine || canManage()) ? el('span', { class: 'mck-comtools' },
						el('button', { class: 'mck-linkbtn', type: 'button', onclick: function () {
							var ta = el('textarea', { rows: 4, value: c.comment });
							clear(body).append(ta, el('div', { class: 'mck-actions' }, el('button', { class: 'btn', type: 'button', onclick: refresh }, 'Annuler'), el('button', { class: 'btn primary', type: 'button', onclick: function () { api('PUT', 'comments/' + c.id, { comment: ta.value }).then(refresh).catch(fail); } }, 'Enregistrer')));
							ta.focus();
						} }, 'Modifier'),
						el('button', { class: 'mck-linkbtn is-danger', type: 'button', onclick: function () { if (confirm('Supprimer ce commentaire ?')) { api('DELETE', 'comments/' + c.id).then(refresh).catch(fail); } } }, 'Supprimer')) : null),
				body));
		}));
		var comForm = null;
		if (edit) {
			var cin = el('textarea', { rows: 3, placeholder: 'Ajouter un commentaire (Markdown, Ctrl+Entrée pour envoyer)', 'aria-label': 'Commentaire',
				onkeydown: function (e) { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); comForm.requestSubmit ? comForm.requestSubmit() : comForm.dispatchEvent(new Event('submit')); } } });
			comForm = el('form', { class: 'mck-comform' }, cin, el('div', { class: 'mck-actions' }, el('span', { class: 'mck-grow' }), el('button', { class: 'btn primary', type: 'submit' }, 'Commenter')));
			comForm.addEventListener('submit', function (e) { e.preventDefault(); if (!cin.value.trim()) { return; } api('POST', 'tasks/' + t.id + '/comments', { comment: cin.value }).then(refresh).catch(fail); });
		}
		main.appendChild(el('section', { class: 'mck-tsec' }, el('div', { class: 'mck-tsec-head' }, el('h3', null, 'Commentaires'), d.comments.length ? el('span', { class: 'mck-muted' }, d.comments.length) : null), coms, comForm));

		/* Historique */
		main.appendChild(el('details', { class: 'mck-tsec' }, el('summary', null, el('h3', null, 'Historique de la tâche')), activityList(d.activity)));

		/* --- panneau latéral : attributs --- */
		var side = el('aside', { class: 'mck-task-side' });
		var lanes = b.swimlanes;
		var dis = !edit || !t.is_active;
		var onMoveSel = function () {
			var cid = +side.querySelector('[name=column_id]').value, sid = lanes.length > 1 ? +side.querySelector('[name=swimlane_id]').value : t.swimlane_id;
			api('POST', 'tasks/' + t.id + '/move', { column_id: cid, swimlane_id: sid }).then(function (nt) { Object.assign(t, nt); var bt = taskById(t.id); if (bt) { Object.assign(bt, nt); } toast('Tâche déplacée.'); renderView(); }).catch(fail);
		};
		var s1 = select('column_id', b.columns.map(function (c) { return [c.id, c.title]; }), t.column_id); s1.disabled = dis; s1.onchange = onMoveSel;
		side.appendChild(field('Colonne', s1));
		if (lanes.length > 1) { var s2 = select('swimlane_id', lanes.map(function (l) { return [l.id, l.name]; }), t.swimlane_id); s2.disabled = dis; s2.onchange = onMoveSel; side.appendChild(field('Couloir', s2)); }
		var bind = function (input, key, fmt) { input.disabled = !edit; input.addEventListener('change', function () { var o = {}; o[key] = fmt ? fmt(input.value) : input.value; save(o); }); return input; };
		side.appendChild(field('Assignée à', bind(select('owner_id', userOpts(true), t.owner_id), 'owner_id', Number)));
		if (edit && t.owner_id !== S.me.user.id && assignable().some(function (m) { return m.id === S.me.user.id; })) {
			side.appendChild(el('button', { class: 'mck-linkbtn mck-assignme', type: 'button', onclick: function () { side.querySelector('[name=owner_id]').value = S.me.user.id; save({ owner_id: S.me.user.id }, 'Tâche assignée à vous.'); } }, 'M\'assigner cette tâche'));
		}
		side.appendChild(field('Catégorie', bind(select('category_id', [[0, 'Aucune']].concat(b.categories.map(function (c) { return [c.id, c.name]; })), t.category_id), 'category_id', Number)));
		side.appendChild(field('Priorité', bind(select('priority', PRIO.map(function (x, i) { return [i, i ? x : 'Aucune']; }), t.priority), 'priority', Number)));
		side.appendChild(el('div', { class: 'mck-grid2' },
			field('Échéance', bind(el('input', { type: 'date', value: t.date_due }), 'date_due')),
			field('Début', bind(el('input', { type: 'date', value: t.date_started }), 'date_started'))));
		side.appendChild(el('div', { class: 'mck-grid2' },
			field('Estimé (h)', bind(el('input', { type: 'number', min: 0, step: '0.25', value: t.time_estimated }), 'time_estimated')),
			field('Passé (h)', bind(el('input', { type: 'number', min: 0, step: '0.25', value: t.time_spent }), 'time_spent'))));
		side.appendChild(el('div', { class: 'mck-grid2' },
			field('Complexité', bind(el('input', { type: 'number', min: 0, max: 999, value: t.score }), 'score')),
			field('Référence', bind(el('input', { type: 'text', maxlength: 50, value: t.reference }), 'reference'))));
		side.appendChild(field('Étiquettes', bind(el('input', { type: 'text', value: t.tags.join(', '), placeholder: 'réseau, urgent' }), 'tags'), 'Séparées par des virgules'));
		if (edit) { side.appendChild(field('Couleur', colorPicker('color', t.color, function (k) { save({ color: k }); var hd = document.querySelector('.mck-modal-head'); if (hd) { hd.style.setProperty('--c', hex(k)); } }))); }
		side.appendChild(el('dl', { class: 'mck-meta' },
			el('dt', null, 'Créée'), el('dd', null, frDate(t.created_at) + (t.creator ? ' par ' + t.creator.name : '')),
			el('dt', null, 'Modifiée'), el('dd', null, ago(t.updated_at)),
			t.date_completed ? [el('dt', null, 'Terminée'), el('dd', null, frDate(t.date_completed))] : null));
		if (edit) {
			var others = S.me.projects.filter(function (x) { return x.id !== p.id && x.is_active && (x.role === 'manager' || x.role === 'member'); });
			var acts = el('div', { class: 'mck-taskactions' },
				el('button', { class: 'btn ' + (t.is_active ? 'primary' : ''), type: 'button', onclick: function () {
					api('POST', 'tasks/' + t.id + '/' + (t.is_active ? 'close' : 'open')).then(function (nt) {
						var bt = taskById(t.id); if (bt) { Object.assign(bt, nt); }
						toast(nt.is_active ? 'Tâche rouverte.' : 'Tâche fermée.');
						if (!nt.is_active && !S.closed) { closeModal(); renderView(); } else { refresh(); }
					}).catch(fail);
				} }, icon('check'), t.is_active ? 'Fermer la tâche' : 'Rouvrir la tâche'),
				el('button', { class: 'btn', type: 'button', onclick: function () {
					api('POST', 'tasks/' + t.id + '/duplicate').then(function (nt) { b.tasks.push(nt); renderView(); toast('Copie créée : #' + nt.id); go('#/tache/' + nt.id); }).catch(fail);
				} }, icon('copy'), 'Dupliquer'),
				others.length ? el('button', { class: 'btn', type: 'button', onclick: function () { pickProject(others, 'Dupliquer #' + t.id + ' vers…', function (pid) { api('POST', 'tasks/' + t.id + '/duplicate', { project_id: pid }).then(function (nt) { toast('Copie créée dans l\'autre projet : #' + nt.id); }).catch(fail); }); } }, icon('copy'), 'Copier vers un projet') : null,
				others.length ? el('button', { class: 'btn', type: 'button', onclick: function () { pickProject(others, 'Déplacer #' + t.id + ' vers…', function (pid) { api('POST', 'tasks/' + t.id + '/transfer', { project_id: pid }).then(function () { toast('Tâche déplacée.'); S.board = null; go('#/tache/' + t.id); }).catch(fail); }); } }, icon('move'), 'Déplacer vers un projet') : null,
				el('button', { class: 'btn is-danger', type: 'button', onclick: function () {
					if (!confirm('Supprimer définitivement la tâche #' + t.id + ' « ' + t.title + ' », ses sous-tâches, commentaires et fichiers ?')) { return; }
					api('DELETE', 'tasks/' + t.id).then(function () { b.tasks = b.tasks.filter(function (x) { return x.id !== t.id; }); closeModal(); renderView(); toast('Tâche supprimée.'); }).catch(fail);
				} }, icon('trash'), 'Supprimer'));
			side.appendChild(acts);
		} else {
			side.appendChild(el('p', { class: 'mck-muted mck-small' }, 'Lecture seule : vous êtes lecteur de ce projet.'));
		}
		var col = colById(t.column_id);
		openModal(head, el('div', { class: 'mck-task' }, el('p', { class: 'mck-task-path mck-muted' }, p.name + ' › ' + (col ? col.title : '') + (lanes.length > 1 && laneById(t.swimlane_id) ? ' › ' + laneById(t.swimlane_id).name : '')), el('div', { class: 'mck-task-cols' }, main, side)), { wide: true, color: hex(t.color), back: back });
	}

	function pickProject(list, title, cb) {
		var form = el('form', { class: 'mck-form' }, field('Projet', select('pid', list.map(function (x) { return [x.id, x.name]; }), list[0].id)),
			el('div', { class: 'mck-actions' }, el('span', { class: 'mck-grow' }), el('button', { class: 'btn primary', type: 'submit' }, 'Valider')));
		var prev = M;
		var box = el('div', { class: 'mck-pop' }, el('h4', null, title), form);
		form.addEventListener('submit', function (e) { e.preventDefault(); var v = +form.elements.pid.value; box.remove(); cb(v); });
		(prev ? prev.wrap.querySelector('.mck-task-side') : app).appendChild(box);
		box.scrollIntoView({ block: 'nearest' });
	}

	/* ================================================================ */
	/* Vue Réglages (responsables)                                      */
	/* ================================================================ */
	function viewSettings(v) {
		if (!canManage()) { v.appendChild(el('div', { class: 'mck-empty' }, 'Réservé aux responsables du projet.')); return; }
		var b = S.board, p = b.project;
		var after = function (msg) { toast(msg || 'Enregistré.'); return loadBoard(S.pid).then(render); };

		/* Projet */
		var pf = el('form', { class: 'mck-form' });
		pf.appendChild(el('div', { class: 'mck-grid2' }, field('Nom', el('input', { type: 'text', name: 'name', value: p.name, required: true })), field('Identifiant', el('input', { type: 'text', name: 'identifier', value: p.identifier, maxlength: 20 }))));
		pf.appendChild(field('Description', el('textarea', { name: 'description', rows: 3, value: p.description })));
		pf.appendChild(el('div', { class: 'mck-grid2' }, field('Début', el('input', { type: 'date', name: 'start_date', value: p.start_date || '' })), field('Fin', el('input', { type: 'date', name: 'end_date', value: p.end_date || '' }))));
		pf.appendChild(field('Couleur', colorPicker('color', p.color)));
		pf.appendChild(el('label', { class: 'mck-check' }, el('input', { type: 'checkbox', name: 'is_public', checked: !!p.is_public }), ' Projet public (lecture pour tous les utilisateurs connectés)'));
		pf.appendChild(el('div', { class: 'mck-actions' }, el('span', { class: 'mck-grow' }), el('button', { class: 'btn primary', type: 'submit' }, 'Enregistrer le projet')));
		pf.addEventListener('submit', function (e) { e.preventDefault(); api('PUT', 'projects/' + p.id, formData(pf)).then(function () { return after('Projet enregistré.'); }).catch(fail); });

		/* Colonnes / couloirs / catégories */
		var structList = function (kind, items, label) {
			var ul = el('ul', { class: 'mck-struct' });
			items.forEach(function (it, i) {
				var nameKey = kind === 'columns' ? 'title' : 'name';
				var nameIn = el('input', { type: 'text', value: it[nameKey], 'aria-label': 'Nom' });
				var extra = [];
				if (kind === 'columns') {
					extra.push(el('label', { class: 'mck-inl', title: 'Nombre maximum de tâches ouvertes (0 = illimité)' }, 'Limite ', el('input', { type: 'number', min: 0, value: it.task_limit, class: 'mck-xs', 'data-k': 'task_limit' })));
					extra.push(el('label', { class: 'mck-inl', title: 'Les tâches de cette colonne sont considérées comme terminées' }, el('input', { type: 'checkbox', checked: !!it.is_done, 'data-k': 'is_done' }), ' Terminé'));
				} else if (kind === 'swimlanes') {
					extra.push(el('label', { class: 'mck-inl' }, el('input', { type: 'checkbox', checked: !!it.is_active, 'data-k': 'is_active' }), ' Visible'));
				} else {
					extra.push(select('color', [['', 'Sans couleur']].concat(Object.keys(S.me.colors).map(function (k) { return [k, S.me.colors[k][0]]; })), it.color));
					extra[0].setAttribute('data-k', 'color');
				}
				var li = el('li', null,
					kind !== 'categories' ? el('span', { class: 'mck-order' },
						el('button', { class: 'mck-iconbtn', type: 'button', disabled: i === 0, title: 'Monter', onclick: function () { var ids = items.map(function (x) { return x.id; }); ids.splice(i - 1, 0, ids.splice(i, 1)[0]); api('POST', 'projects/' + p.id + '/' + kind + '/order', { ids: ids }).then(function () { return after('Ordre enregistré.'); }).catch(fail); } }, icon('up')),
						el('button', { class: 'mck-iconbtn', type: 'button', disabled: i === items.length - 1, title: 'Descendre', onclick: function () { var ids = items.map(function (x) { return x.id; }); ids.splice(i + 1, 0, ids.splice(i, 1)[0]); api('POST', 'projects/' + p.id + '/' + kind + '/order', { ids: ids }).then(function () { return after('Ordre enregistré.'); }).catch(fail); } }, icon('dn'))) : null,
					nameIn, extra,
					el('button', { class: 'btn', type: 'button', onclick: function () {
						var d = {}; d[nameKey] = nameIn.value;
						li.querySelectorAll('[data-k]').forEach(function (x) { d[x.getAttribute('data-k')] = x.type === 'checkbox' ? (x.checked ? 1 : 0) : x.value; });
						api('PUT', kind + '/' + it.id, d).then(function () { return after(); }).catch(fail);
					} }, 'Enregistrer'),
					el('button', { class: 'mck-iconbtn', type: 'button', title: 'Supprimer', onclick: function () { if (confirm('Supprimer « ' + it[nameKey] + ' » ?')) { api('DELETE', kind + '/' + it.id).then(function () { return after('Supprimé.'); }).catch(fail); } } }, icon('trash')));
				ul.appendChild(li);
			});
			var addIn = el('input', { type: 'text', placeholder: label, 'aria-label': label });
			var addF = el('form', { class: 'mck-inline-form' }, addIn, el('button', { class: 'btn', type: 'submit' }, icon('plus'), 'Ajouter'));
			addF.addEventListener('submit', function (e) { e.preventDefault(); if (!addIn.value.trim()) { return; } var d = {}; d[kind === 'columns' ? 'title' : 'name'] = addIn.value; api('POST', 'projects/' + p.id + '/' + kind, d).then(function () { return after('Ajouté.'); }).catch(fail); });
			return el('div', null, ul, addF);
		};

		/* Membres */
		var mem = el('ul', { class: 'mck-struct' });
		b.members.forEach(function (m) {
			mem.appendChild(el('li', null, avatar(m), el('span', { class: 'mck-grow' }, m.name, m.owner ? el('span', { class: 'mck-badge' }, 'Propriétaire') : null),
				m.owner ? el('span', { class: 'mck-role r-manager' }, 'Responsable') : el('select', { 'aria-label': 'Rôle', onchange: function (e) { api('POST', 'projects/' + p.id + '/members', { user_id: m.id, role: e.target.value }).then(function () { return after('Rôle modifié.'); }).catch(fail); } },
					Object.keys(ROLES).map(function (r) { return el('option', { value: r, selected: m.role === r }, ROLES[r]); })),
				m.owner ? null : el('button', { class: 'mck-iconbtn', type: 'button', title: 'Retirer du projet', onclick: function () { if (confirm('Retirer ' + m.name + ' du projet ?')) { api('DELETE', 'projects/' + p.id + '/members/' + m.id).then(function () { return after('Membre retiré.'); }).catch(fail); } } }, icon('x'))));
		});
		var sIn = el('input', { type: 'search', placeholder: 'Rechercher un utilisateur (nom, identifiant, e-mail)…', 'aria-label': 'Ajouter un membre', autocomplete: 'off' });
		var sRole = select('role', [['member', 'Membre'], ['manager', 'Responsable'], ['viewer', 'Lecteur']], 'member');
		var sRes = el('ul', { class: 'mck-suggest' });
		sIn.addEventListener('input', debounce(function () {
			clear(sRes);
			if (sIn.value.trim().length < 2) { return; }
			api('GET', 'users', null, { search: sIn.value.trim() }).then(function (list) {
				clear(sRes);
				list.filter(function (u) { return !b.members.some(function (m) { return m.id === u.id; }); }).forEach(function (u) {
					sRes.appendChild(el('li', null, el('button', { type: 'button', onclick: function () { api('POST', 'projects/' + p.id + '/members', { user_id: u.id, role: sRole.value }).then(function () { return after(u.name + ' ajouté(e) au projet.'); }).catch(fail); } }, avatar(u), ' ' + u.name)));
				});
				if (!sRes.children.length) { sRes.appendChild(el('li', { class: 'mck-muted' }, 'Aucun utilisateur trouvé.')); }
			}).catch(fail);
		}, 250));

		var grid = el('div', { class: 'mck-settings' });
		grid.appendChild(el('section', { class: 'mck-box' }, el('h3', null, 'Projet'), pf));
		grid.appendChild(el('section', { class: 'mck-box' }, el('h3', null, 'Membres'), el('p', { class: 'mck-muted mck-small' }, 'Responsable : tout gérer. Membre : créer et modifier les tâches. Lecteur : consulter.'), el('div', { class: 'mck-taskactions' }, el('button', { class: 'btn', type: 'button', onclick: addMember }, icon('user'), 'Ajouter un membre (WordPress + LDAP)'), el('button', { class: 'btn', type: 'button', onclick: newTeam }, icon('users'), 'Créer une équipe')), mem, el('div', { class: 'mck-inline-form' }, sIn, sRole), sRes));
		grid.appendChild(el('section', { class: 'mck-box' }, el('h3', null, 'Colonnes'), el('p', { class: 'mck-muted mck-small' }, 'La limite (WIP) signale une colonne surchargée. Une colonne ne peut être supprimée que si elle est vide.'), structList('columns', b.columns, 'Nouvelle colonne')));
		grid.appendChild(el('section', { class: 'mck-box' }, el('h3', null, 'Couloirs (swimlanes)'), el('p', { class: 'mck-muted mck-small' }, 'Lignes horizontales du tableau : par équipe, par client, par type de travail…'), structList('swimlanes', b.swimlanes, 'Nouveau couloir')));
		grid.appendChild(el('section', { class: 'mck-box' }, el('h3', null, 'Catégories'), el('p', { class: 'mck-muted mck-small' }, 'Une catégorie manquante peut aussi être créée directement dans le formulaire d\'une tâche.'),
			el('button', { class: 'btn', type: 'button', onclick: function () { addDefaultCats(function () { render(); }); } }, icon('plus'), 'Ajouter la liste prédéfinie (20 catégories)'), structList('categories', b.categories, 'Nouvelle catégorie')));
		grid.appendChild(el('section', { class: 'mck-box' }, el('h3', null, 'Actions'),
			el('div', { class: 'mck-taskactions' },
				el('button', { class: 'btn', type: 'button', onclick: exportCsv }, icon('down'), 'Exporter les tâches (CSV)'),
				el('button', { class: 'btn', type: 'button', onclick: function () { api('PUT', 'projects/' + p.id, { is_active: p.is_active ? 0 : 1 }).then(function () { return after(p.is_active ? 'Projet archivé.' : 'Projet réactivé.'); }).catch(fail); } }, p.is_active ? 'Archiver le projet' : 'Réactiver le projet'),
				el('button', { class: 'btn is-danger', type: 'button', onclick: function () {
					var n = prompt('Suppression DÉFINITIVE du projet, de ses tâches et fichiers.\nTapez le nom du projet pour confirmer :');
					if (n !== p.name) { if (n !== null) { toast('Nom incorrect : rien n\'a été supprimé.', 'err'); } return; }
					api('DELETE', 'projects/' + p.id).then(function () { toast('Projet supprimé.'); S.board = null; S.me = null; go('#/'); }).catch(fail);
				} }, icon('trash'), 'Supprimer le projet'))));
		v.appendChild(grid);
	}

	/* ================================================================ */
	/* Actualisation automatique (30 s, onglet visible)                 */
	/* ================================================================ */
	setInterval(function () {
		if (document.hidden || S.dragging || !S.board || M || S.view === 'settings') { return; }
		var a = document.activeElement;
		if (a && app.contains(a) && /input|textarea|select/i.test(a.tagName)) { return; }
		api('GET', 'projects/' + S.pid, null, { closed: S.closed ? 1 : '' }).then(function (b) {
			var s = sig(b);
			if (s !== S.sig && !S.dragging && !M) { S.board = b; S.sig = s; render(); }
		}).catch(function () { /* silencieux */ });
	}, 30000);

	window.addEventListener('hashchange', route);
	route();
})();
