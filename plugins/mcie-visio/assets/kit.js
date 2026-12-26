/**
 * MCIE Visio – boîte à outils partagée (DOM, API REST, icônes, dates). Sans dépendance.
 */
(function () {
	'use strict';
	var C = window.MCV || {};
	var K = window.MCVKit = { C: C };

	/* ---------------- DOM ---------------- */
	function add(e, c) {
		if (c === null || c === undefined || c === false) { return; }
		if (Array.isArray(c)) { c.forEach(function (x) { add(e, x); }); return; }
		e.appendChild(c instanceof Node ? c : document.createTextNode(String(c)));
	}
	K.el = function (tag, props) {
		var e = document.createElement(tag);
		if (props) {
			Object.keys(props).forEach(function (k) {
				var v = props[k];
				if (v === null || v === undefined || v === false) { return; }
				if (k === 'class') { e.className = v; }
				else if (k === 'html') { e.innerHTML = v; }
				else if (k === 'text') { e.textContent = v; }
				else if (k === 'style' && typeof v === 'object') { Object.keys(v).forEach(function (s) { e.style.setProperty(s, v[s]); }); }
				else if (k.slice(0, 2) === 'on' && typeof v === 'function') { e.addEventListener(k.slice(2), v); }
				else if (k === 'value' || k === 'checked' || k === 'selected' || k === 'disabled' || k === 'muted' || k === 'srcObject') { e[k] = v; }
				else { e.setAttribute(k, v === true ? '' : v); }
			});
		}
		for (var i = 2; i < arguments.length; i++) { add(e, arguments[i]); }
		return e;
	};
	K.clear = function (e) { while (e.firstChild) { e.removeChild(e.firstChild); } return e; };
	K.esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
	K.pad = function (n) { return (n < 10 ? '0' : '') + n; };

	/* ---------------- Préférences (navigateur, facultatif) ---------------- */
	K.pref = function (k, v) {
		try {
			if (v === undefined) { var x = window.localStorage.getItem('mcv_' + k); return x === null ? null : JSON.parse(x); }
			window.localStorage.setItem('mcv_' + k, JSON.stringify(v));
		} catch (e) { /* stockage indisponible */ }
		return null;
	};

	/* ---------------- API ---------------- */
	K.url = function (path, q) {
		var u = C.root + path;
		if (q) {
			var qs = Object.keys(q).filter(function (k) { return q[k] !== undefined && q[k] !== null && q[k] !== ''; }).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(q[k]); }).join('&');
			if (qs) { u += (u.indexOf('?') === -1 ? '?' : '&') + qs; }
		}
		return u;
	};
	K.api = function (method, path, data, q, token) {
		var h = {};
		if (C.nonce) { h['X-WP-Nonce'] = C.nonce; }
		if (token) { h['X-MCV-Token'] = token; }
		var opt = { method: method, credentials: 'same-origin', headers: h };
		if (data) { h['Content-Type'] = 'application/json'; opt.body = JSON.stringify(data); }
		return fetch(K.url(path, q), opt).then(function (r) {
			return r.text().then(function (t) {
				var j = null;
				try { j = t ? JSON.parse(t) : null; } catch (e) { j = null; }
				if (!r.ok) {
					var err = new Error(j && j.message ? j.message : (r.status === 403 ? 'Accès refusé (session expirée ? rechargez la page).' : 'Erreur du serveur (' + r.status + ').'));
					err.status = r.status; err.data = j && j.data ? j.data : {};
					throw err;
				}
				return j;
			});
		});
	};
	/* Envoi à la fermeture de la page (sendBeacon ne peut pas ajouter d'en-têtes : jeton et nonce dans le corps) */
	K.beacon = function (path, data, token) {
		try {
			var f = new FormData();
			Object.keys(data).forEach(function (k) { f.append(k, data[k]); });
			if (C.nonce) { f.append('_wpnonce', C.nonce); }
			if (token) { f.append('token', token); }
			navigator.sendBeacon(K.url(path), f);
		} catch (e) { /* sans effet */ }
	};

	/* ---------------- Messages ---------------- */
	K.toast = function (msg, type, ms) {
		var box = document.querySelector('.mcv-toasts') || document.body.appendChild(K.el('div', { class: 'mcv-toasts', role: 'status' }));
		var t = K.el('div', { class: 'mcv-toast' + (type ? ' is-' + type : '') }, msg);
		box.appendChild(t);
		ms = ms || (type === 'err' ? 5200 : 2600);
		setTimeout(function () { t.classList.add('is-out'); }, ms);
		setTimeout(function () { t.remove(); }, ms + 400);
	};
	K.fail = function (e) { K.toast(e && e.message ? e.message : String(e), 'err'); };

	K.copy = function (text, msg) {
		function ok() { K.toast(msg || 'Copié dans le presse-papiers'); }
		if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(ok, function () { fallback(); }); } else { fallback(); }
		function fallback() {
			var t = K.el('textarea', { style: { position: 'fixed', opacity: '0' } }); t.value = text; document.body.appendChild(t); t.select();
			try { document.execCommand('copy'); ok(); } catch (e) { K.toast('Copie impossible : ' + text, 'err'); }
			t.remove();
		}
	};

	/* ---------------- Dates (heure du site) ---------------- */
	function tz() { return (C.tz || (K.cfg && K.cfg.tz)) || undefined; }
	function fmt(iso, o) { try { return new Date(iso).toLocaleString('fr-FR', Object.assign({ timeZone: tz() }, o)); } catch (e) { return new Date(iso).toLocaleString('fr-FR', o); } }
	K.time = function (iso) { return iso ? fmt(iso, { hour: '2-digit', minute: '2-digit' }) : ''; };
	K.day = function (iso) { return iso ? fmt(iso, { weekday: 'long', day: 'numeric', month: 'long' }) : ''; };
	K.dayShort = function (iso) { return iso ? fmt(iso, { weekday: 'short', day: 'numeric', month: 'short' }).replace(/\./g, '') : ''; };
	K.dateTime = function (iso) { return iso ? fmt(iso, { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : ''; };
	K.minutes = function (a, b) { return Math.max(0, Math.round((new Date(b) - new Date(a)) / 60000)); };
	K.durText = function (m) { return m >= 60 ? Math.floor(m / 60) + ' h' + (m % 60 ? ' ' + K.pad(m % 60) : '') : m + ' min'; };
	/* Date et heure locales du site → champs de formulaire */
	K.parts = function (iso) {
		var d = new Date(iso), f = new Intl.DateTimeFormat('en-CA', { timeZone: tz(), year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(d), o = {};
		f.forEach(function (p) { o[p.type] = p.value; });
		return { date: o.year + '-' + o.month + '-' + o.day, time: o.hour + ':' + o.minute };
	};
	K.nowParts = function (plusMin) { return K.parts(new Date(Date.now() + (plusMin || 0) * 60000).toISOString()); };

	/* ---------------- Icônes ---------------- */
	var P = {
		mic: '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>',
		micoff: '<path d="M9 9v2a3 3 0 0 0 5 2.2M15 9.3V6a3 3 0 0 0-5.9-.8"/><path d="M5 11a7 7 0 0 0 11 5.7M19 11a7 7 0 0 1-.6 2.8M12 18v3M3 3l18 18"/>',
		cam: '<rect x="2.5" y="6" width="13" height="12" rx="3"/><path d="m15.5 10.5 6-3.5v10l-6-3.5"/>',
		camoff: '<path d="M10 6h2.5a3 3 0 0 1 3 3v1.5l6-3.5v10l-3-1.7M15.5 15.5V16a3 3 0 0 1-3 3h-7a3 3 0 0 1-3-3V9a3 3 0 0 1 1.3-2.5M3 3l18 18"/>',
		screen: '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4M9 10l3-3 3 3M12 7v6"/>',
		hand: '<path d="M8 12V5.5a1.5 1.5 0 0 1 3 0V11M11 10V4.5a1.5 1.5 0 0 1 3 0V11M14 10V6a1.5 1.5 0 0 1 3 0v8a7 7 0 0 1-7 7h-.5a6 6 0 0 1-5-2.7L3 15a1.5 1.5 0 0 1 2.5-1.6L8 16"/>',
		smile: '<circle cx="12" cy="12" r="9"/><path d="M8.5 14a4 4 0 0 0 7 0M9 9.5h.01M15 9.5h.01"/>',
		chat: '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
		users: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14a6.5 6.5 0 0 1 3.5 6"/>',
		phone: '<path d="M3 14.5c4.5-4 13.5-4 18 0l-2 3-3.5-1.5v-2.5a10 10 0 0 0-7 0v2.5L5 17.5z"/>',
		more: '<circle cx="5" cy="12" r="1.3"/><circle cx="12" cy="12" r="1.3"/><circle cx="19" cy="12" r="1.3"/>',
		pin: '<path d="M12 17v5M8 3h8l-1 6 3 3H6l3-3z"/>',
		lock: '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
		unlock: '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 7.5-2"/>',
		rec: '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3.5" fill="currentColor"/>',
		poll: '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
		copy: '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
		link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
		calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
		clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		plus: '<path d="M12 5v14M5 12h14"/>',
		x: '<path d="M6 6l12 12M18 6 6 18"/>',
		check: '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
		settings: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
		grid: '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
		speaker: '<rect x="3" y="4" width="18" height="11" rx="2"/><rect x="4" y="18" width="4" height="3" rx="1"/><rect x="10" y="18" width="4" height="3" rx="1"/><rect x="16" y="18" width="4" height="3" rx="1"/>',
		full: '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
		cc: '<rect x="3" y="5" width="18" height="14" rx="3"/><path d="M10 10.5a2 2 0 1 0 0 3M16 10.5a2 2 0 1 0 0 3"/>',
		send: '<path d="m4 12 16-8-6 16-2.5-6.5z"/>',
		shield: '<path d="M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6z"/><path d="m9 12 2 2 4-4"/>',
		trash: '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
		edit: '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
		download: '<path d="M12 4v11M7.5 11 12 15.5 16.5 11M4 19h16"/>',
		ban: '<circle cx="12" cy="12" r="9"/><path d="m5.6 5.6 12.8 12.8"/>',
		layers: '<path d="m12 3 9 5-9 5-9-5zM3 13l9 5 9-5"/>',
		volume: '<path d="M4 9v6h4l5 4V5L8 9zM16.5 8.5a5 5 0 0 1 0 7"/>',
		user: '<circle cx="12" cy="8" r="3.5"/><path d="M5 20a7 7 0 0 1 14 0"/>',
		star: '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
		video: '<rect x="2.5" y="5" width="19" height="14" rx="4"/><path d="m10 9.5 5 2.5-5 2.5z" fill="currentColor"/>',
		signal: '<path d="M5 20v-3M10 20v-7M15 20V9M20 20V4"/>',
		bell: '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/>',
		mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
		repeat: '<path d="M17 2l4 4-4 4M3 11V9a3 3 0 0 1 3-3h15M7 22l-4-4 4-4M21 13v2a3 3 0 0 1-3 3H3"/>'
	};
	K.icon = function (n) {
		return K.el('span', { class: 'mcv-ic', 'aria-hidden': 'true', html: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + (P[n] || '') + '</svg>' });
	};

	/* ---------------- Avatars ---------------- */
	K.avatar = function (u, size) {
		var name = (u && (u.name || u.n)) || '?', ini = (u && (u.ini)) || name.slice(0, 2).toUpperCase(), h = 0, i;
		for (i = 0; i < name.length; i++) { h = (h * 31 + name.charCodeAt(i)) % 360; }
		var av = u && u.av;
		var e = K.el('span', { class: 'mcv-av' + (size ? ' is-' + size : ''), title: name, style: { '--h': h } }, av ? K.el('img', { src: av, alt: '', loading: 'lazy' }) : ini);
		return e;
	};

	/* ---------------- Fenêtre modale ---------------- */
	K.modal = function (title, body, buttons, cls) {
		var prev = document.activeElement;
		var wrap = K.el('div', { class: 'mcv-modal-wrap', role: 'dialog', 'aria-modal': 'true', 'aria-label': title });
		var box = K.el('div', { class: 'mcv-modal' + (cls ? ' ' + cls : '') });
		function close() { wrap.remove(); document.removeEventListener('keydown', esc); if (prev && prev.focus) { try { prev.focus(); } catch (e) { /* */ } } }
		function esc(e) { if (e.key === 'Escape') { close(); } }
		document.addEventListener('keydown', esc);
		box.appendChild(K.el('div', { class: 'mcv-modal-head' }, K.el('h3', null, title), K.el('button', { class: 'mcv-iconbtn', type: 'button', 'aria-label': 'Fermer', onclick: close }, K.icon('x'))));
		box.appendChild(K.el('div', { class: 'mcv-modal-body' }, body));
		if (buttons && buttons.length) {
			var foot = K.el('div', { class: 'mcv-modal-foot' });
			buttons.forEach(function (b) {
				foot.appendChild(K.el('button', { class: 'btn' + (b.primary ? ' primary' : '') + (b.danger ? ' is-danger' : ''), type: 'button', onclick: function () { if (!b.onclick || b.onclick(close) !== false) { if (!b.keep) { close(); } } } }, b.label));
			});
			box.appendChild(foot);
		}
		wrap.appendChild(box);
		wrap.addEventListener('mousedown', function (e) { if (e.target === wrap) { close(); } });
		document.body.appendChild(wrap);
		var f = box.querySelector('input,select,textarea,button.primary'); if (f) { try { f.focus(); } catch (e) { /* */ } }
		return { close: close, box: box };
	};
	K.confirm = function (title, text, label, danger) {
		return new Promise(function (res) {
			var done = false;
			var m = K.modal(title, K.el('p', null, text), [
				{ label: 'Annuler', onclick: function () { if (!done) { done = true; res(false); } } },
				{ label: label || 'Confirmer', primary: !danger, danger: !!danger, onclick: function () { done = true; res(true); } }
			]);
			m.box.parentNode.addEventListener('remove', function () { /* */ });
		});
	};

	/* ---------------- Micro et caméra : périphérique choisi (exact), repli sur le périphérique par défaut ---------------- */
	K.getMedia = function (kind, deviceId, opt) {
		opt = opt || {};
		var md = navigator.mediaDevices;
		if (!md || !md.getUserMedia) { return Promise.reject(new Error('Caméra et micro indisponibles (le site doit être en HTTPS).')); }
		function c(exact) {
			var d = deviceId ? (exact ? { exact: deviceId } : { ideal: deviceId }) : undefined;
			if (kind === 'audio') { return { audio: { deviceId: d, echoCancellation: opt.echo !== false, noiseSuppression: opt.noise !== false, autoGainControl: true } }; }
			return { video: { deviceId: d, width: { ideal: 1280 }, height: { ideal: 720 }, frameRate: { ideal: 24, max: 30 } } };
		}
		return md.getUserMedia(c(true)).catch(function (e) {
			if (deviceId && (e.name === 'OverconstrainedError' || e.name === 'NotFoundError')) { return md.getUserMedia(c(false)); }
			throw e;
		}).then(function (s) { return kind === 'audio' ? s.getAudioTracks()[0] : s.getVideoTracks()[0]; });
	};
	K.devices = function () {
		if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) { return Promise.resolve([]); }
		return navigator.mediaDevices.enumerateDevices().catch(function () { return []; });
	};

	/* ---------------- Sons ---------------- */
	var actx;
	K.beep = function (f, d) {
		try {
			actx = actx || new (window.AudioContext || window.webkitAudioContext)();
			var o = actx.createOscillator(), g = actx.createGain();
			o.frequency.value = f || 660; g.gain.value = 0.04; o.connect(g); g.connect(actx.destination);
			o.start(); g.gain.exponentialRampToValueAtTime(0.0001, actx.currentTime + (d || 0.18)); o.stop(actx.currentTime + (d || 0.18) + 0.02);
		} catch (e) { /* silence */ }
	};

	/* ---------------- CSV (Excel : point-virgule, BOM) ---------------- */
	K.csv = function (rows, name) {
		var txt = '﻿' + rows.map(function (r) { return r.map(function (c) { c = String(c == null ? '' : c); return /[;"\n]/.test(c) ? '"' + c.replace(/"/g, '""') + '"' : c; }).join(';'); }).join('\r\n');
		var a = K.el('a', { href: URL.createObjectURL(new Blob([txt], { type: 'text/csv;charset=utf-8' })), download: name });
		document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
	};
})();
