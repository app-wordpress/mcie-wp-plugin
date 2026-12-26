/**
 * MCIE Visio – appel : moteur WebRTC maillé + interface de réunion (grille, intervenant, partage d'écran, chat, sondages,
 * salle d'attente, actions d'organisateur, sous-commissions, sous-titres, enregistrement local) ; moteur Jitsi en option.
 *
 * Moteur intégré : chaque paire de participants a une connexion RTCPeerConnection avec quatre canaux fixes
 * (micro, caméra, écran, son de l'écran) : activer ou couper un flux ne renégocie rien (replaceTrack).
 * La personne arrivée en dernier (identifiant de participant le plus grand) envoie l'offre : jamais de collision.
 */
(function () {
	'use strict';
	var K = window.MCVKit;
	if (!K) { return; }
	var el = K.el, icon = K.icon;
	var EMOJIS = ['👍', '👏', '❤️', '😂', '😮', '🎉', '🙏'];

	K.startCall = function (o) {
		var U = o.uid, J = o.join, token = J.token || '', me = J.me || {};
		var root = o.root;
		var S = {
			session: J.session, pid: J.pid, role: J.role, status: J.status, ice: J.ice || [], room: J.room || {}, live: J.live || {}, roster: [], polls: [], chat: [],
			peers: {}, ls: J.since || 0, lc: 0, rv: '', pv: '', layout: K.pref('layout') || 'grid', panel: '', pin: '', speaking: {}, active: '', unread: 0, unreadPoll: 0,
			st: { a: false, v: false, sh: false, h: false }, closed: false, t0: Date.now(), fails: 0, admitted: false, quality: J.quality || 'auto', cc: false, home: o.home || '',
			engine: J.engine, max: J.max, polling: false
		};
		var L = { mic: o.media && o.media.mic || null, cam: o.media && o.media.cam || null, scr: null, scrAudio: null, scrS: null };
		var timers = [], B = {}, tiles = {}, rec = null, recog = null, jitsi = null, renderQ = 0, pollT = 0, prevLive = {}, prevRoster = null, dcOk = {};
		var P = function () { return K.pref('prefs') || {}; };
		var isHost = function () { return S.role === 'host' || S.role === 'cohost'; };

		/* ======================= API ======================= */
		function post(path, data) { return K.api('POST', 'rooms/' + U + path, Object.assign({ session: S.session }, data || {}), null, token); }

		var sq = [], sqBusy = false, sqT = 0;
		function sendSig(to, type, payload) { sq.push({ to: to, type: type, payload: payload }); if (!sqT) { sqT = setTimeout(flushSig, 80); } }
		function flushSig() {
			sqT = 0;
			if (sqBusy || !sq.length || S.closed) { return; }
			sqBusy = true;
			var b = sq.splice(0, 50);
			post('/signal', { batch: b }).catch(function () { /* la reprise ICE s'en chargera */ }).then(function () { sqBusy = false; if (sq.length) { sqT = setTimeout(flushSig, 40); } });
		}

		/* ======================= Interface ======================= */
		K.clear(root);
		root.classList.add('is-call');
		function placeBelowMenu() { var h = document.querySelector('.top'), b = h ? Math.max(0, Math.round(h.getBoundingClientRect().bottom)) : 0; root.style.setProperty('--mcv-top', b + 'px'); }
		window.scrollTo(0, 0); placeBelowMenu(); window.addEventListener('resize', placeBelowMenu); document.addEventListener('scroll', placeBelowMenu, { passive: true });
		document.body.classList.add('mcv-incall');
		var ui = {};
		ui.title = el('div', { class: 'mcv-tb-title' }, S.room.title || 'Réunion');
		ui.lock = el('span', { class: 'mcv-tb-chip', hidden: true, title: 'Réunion verrouillée' }, icon('lock'), 'Verrouillée');
		ui.rec = el('span', { class: 'mcv-tb-chip is-rec', hidden: true }, icon('rec'), el('span', { text: 'REC' }));
		ui.timer = el('span', { class: 'mcv-tb-timer', text: '00:00' });
		ui.q = el('span', { class: 'mcv-tb-q q3', title: 'Qualité de la connexion', 'aria-label': 'Qualité de la connexion' }, icon('signal'));
		ui.stage = el('div', { class: 'mcv-stage' });
		ui.caps = el('div', { class: 'mcv-caps', 'aria-live': 'polite' });
		ui.fx = el('div', { class: 'mcv-fx', 'aria-hidden': 'true' });
		ui.banner = el('div', { class: 'mcv-banner', hidden: true });
		ui.panel = el('aside', { class: 'mcv-panel', hidden: true });
		ui.wait = el('div', { class: 'mcv-waiting', hidden: true });
		ui.gesture = el('button', { class: 'mcv-gesture btn primary', type: 'button', hidden: true, onclick: function () { ui.gesture.hidden = true; Object.keys(tiles).forEach(function (k) { var v = tiles[k].v; if (v && v.paused) { v.play().catch(function () { /* */ }); } }); } }, icon('volume'), ' Cliquez pour activer le son');

		function cbtn(key, ic, label, fn, cls) {
			var b = el('button', { class: 'mcv-cb' + (cls ? ' ' + cls : ''), type: 'button', 'aria-label': label, title: label, onclick: fn }, icon(ic), el('span', { class: 'mcv-cb-l' }, label));
			b._ic = ic; B[key] = b; return b;
		}
		function setBtn(b, ic, label, on) {
			if (!b) { return; }
			if (b._ic !== ic) { b.replaceChild(icon(ic), b.firstChild); b._ic = ic; }
			b.lastChild.textContent = label; b.title = label; b.setAttribute('aria-label', label);
			b.classList.toggle('is-on', !!on);
		}
		var bar = el('footer', { class: 'mcv-controls' });
		var grpL = el('div', { class: 'mcv-cg' }), grpC = el('div', { class: 'mcv-cg' }), grpR = el('div', { class: 'mcv-cg' });
		grpL.appendChild(cbtn('mic', 'micoff', 'Micro', toggleMic));
		grpL.appendChild(cbtn('cam', 'camoff', 'Caméra', toggleCam));
		if (navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia) { grpL.appendChild(cbtn('share', 'screen', 'Partager', toggleShare)); }
		grpL.appendChild(cbtn('hand', 'hand', 'Main', function () { setSt({ h: !S.st.h }); }));
		grpL.appendChild(cbtn('react', 'smile', 'Réagir', function (e) { e.stopPropagation(); reactMenu(); }));
		grpC.appendChild(cbtn('cc', 'cc', 'Sous-titres', toggleCC));
		grpC.appendChild(cbtn('rec', 'rec', 'Enregistrer', toggleRec, 'is-host-only'));
		grpC.appendChild(cbtn('layout', 'grid', 'Disposition', toggleLayout));
		grpC.appendChild(cbtn('more', 'more', 'Plus', function (e) { e.stopPropagation(); moreMenu(e.currentTarget); }));
		grpR.appendChild(cbtn('people', 'users', 'Participants', function () { openPanel('people'); }));
		grpR.appendChild(cbtn('chatb', 'chat', 'Chat', function () { openPanel('chat'); }));
		grpR.appendChild(cbtn('pollb', 'poll', 'Sondages', function () { openPanel('polls'); }));
		grpR.appendChild(cbtn('leave', 'phone', 'Quitter', leaveMenu, 'is-leave'));
		bar.appendChild(grpL); bar.appendChild(grpC); bar.appendChild(grpR);
		B.rec.hidden = true;
		if (!(window.SpeechRecognition || window.webkitSpeechRecognition)) { B.cc.hidden = true; }

		var top = el('header', { class: 'mcv-topbar' },
			el('div', { class: 'mcv-tb-l' }, icon('video'), ui.title, ui.lock, ui.rec),
			el('div', { class: 'mcv-tb-r' }, ui.q, ui.timer,
				el('button', { class: 'mcv-iconbtn', type: 'button', title: 'Copier le lien de la réunion', 'aria-label': 'Copier le lien', onclick: function () { K.copy(inviteText(), 'Invitation copiée'); } }, icon('link')),
				el('button', { class: 'mcv-iconbtn', type: 'button', title: 'Plein écran', 'aria-label': 'Plein écran', onclick: fullscreen }, icon('full'))));
		root.appendChild(top);
		root.appendChild(el('div', { class: 'mcv-body' }, el('div', { class: 'mcv-stage-wrap' }, ui.banner, ui.stage, ui.caps, ui.fx, ui.gesture), ui.panel));
		root.appendChild(bar);
		root.appendChild(ui.wait);

		function inviteText() {
			var t = (S.room.title || 'Réunion') + '\n' + (K.C.roomBase || '').replace('XXXXXXXX', U);
			if (S.room.passcode) { t += '\nCode d\'accès : ' + S.room.passcode; }
			return t;
		}
		function fullscreen() {
			var d = document;
			if (d.fullscreenElement) { d.exitFullscreen(); } else if (root.requestFullscreen) { root.requestFullscreen().catch(function () { /* refusé */ }); }
		}

		/* ======================= Médias locaux ======================= */
		function audioC() { var p = P(); return { deviceId: p.mic ? { ideal: p.mic } : undefined, echoCancellation: p.echo !== false, noiseSuppression: p.noise !== false, autoGainControl: true }; }
		function videoC() { var p = P(); return { deviceId: p.cam ? { ideal: p.cam } : undefined, width: { ideal: 1280 }, height: { ideal: 720 }, frameRate: { ideal: 24, max: 30 } }; }

		function attachAll() { Object.keys(S.peers).forEach(function (k) { attachLocal(S.peers[k]); }); }
		function attachLocal(p) {
			if (!p.pc) { return; }
			var tr = p.pc.getTransceivers().filter(function (t) { return t.sender; });
			var tracks = [L.mic, L.cam, L.scr, L.scrAudio];
			tr.slice(0, 4).forEach(function (t, i) { var tk = tracks[i] || null; if (t.sender.track !== tk) { t.sender.replaceTrack(tk).catch(function () { /* */ }); } });
		}

		function toggleMic() {
			var on = !S.st.a;
			if (on && S.live.nounmute && !isHost()) { K.toast('Le micro est géré par l\'organisateur.', 'err'); return; }
			if (on && !L.mic) {
				K.getMedia('audio', P().mic, P()).then(function (t) { L.mic = t; L.mic.enabled = true; attachAll(); watchLocal(); setSt({ a: true }); }).catch(function () { K.toast('Micro indisponible : vérifiez l\'autorisation du navigateur.', 'err'); });
				return;
			}
			if (L.mic) { L.mic.enabled = on; }
			setSt({ a: on });
		}
		function toggleCam() {
			if (S.st.v) {
				if (L.cam) { L.cam.stop(); L.cam = null; }
				attachAll(); setSt({ v: false }); return;
			}
			K.getMedia('video', P().cam).then(function (t) { L.cam = t; attachAll(); setSt({ v: true }); }).catch(function () { K.toast('Caméra indisponible : vérifiez l\'autorisation du navigateur.', 'err'); });
		}
		function toggleShare() { if (L.scrS) { stopShare(); } else { startShare(); } }
		function startShare() {
			if (S.live.share === 'host' && !isHost()) { K.toast('Le partage d\'écran est réservé aux organisateurs.', 'err'); return; }
			navigator.mediaDevices.getDisplayMedia({ video: { frameRate: { ideal: 15, max: 30 } }, audio: true }).then(function (s) {
				L.scrS = s; L.scr = s.getVideoTracks()[0]; L.scrAudio = s.getAudioTracks()[0] || null;
				L.scr.onended = stopShare;
				attachAll(); applyBitrates(); setSt({ sh: true });
			}).catch(function () { /* annulé par la personne */ });
		}
		function stopShare() {
			if (!L.scrS) { return; }
			L.scrS.getTracks().forEach(function (t) { t.onended = null; t.stop(); });
			L.scrS = null; L.scr = null; L.scrAudio = null;
			attachAll(); setSt({ sh: false });
		}

		function setSt(patch) {
			Object.keys(patch).forEach(function (k) { S.st[k] = patch[k]; });
			refreshButtons(); queueRender();
			post('/state', { st: S.st }).then(function (r) {
				if (r && r.st) {
					if (S.st.a && !r.st.a) { if (L.mic) { L.mic.enabled = false; } }
					if (S.st.sh && !r.st.sh) { stopShare(); }
					Object.keys(r.st).forEach(function (k) { S.st[k] = r.st[k]; });
					refreshButtons(); queueRender();
				}
			}).catch(function () { /* au prochain changement */ });
		}
		function refreshButtons() {
			setBtn(B.mic, S.st.a ? 'mic' : 'micoff', S.st.a ? 'Couper' : 'Micro', !S.st.a);
			B.mic.classList.toggle('is-off', !S.st.a);
			setBtn(B.cam, S.st.v ? 'cam' : 'camoff', S.st.v ? 'Arrêter' : 'Caméra', !S.st.v);
			B.cam.classList.toggle('is-off', !S.st.v);
			if (B.share) { setBtn(B.share, 'screen', S.st.sh ? 'Arrêter' : 'Partager', S.st.sh); B.share.classList.toggle('is-active', S.st.sh); }
			B.hand.classList.toggle('is-active', S.st.h);
			B.cc.classList.toggle('is-active', S.cc);
			B.rec.hidden = !(isHost() && S.room.allow_record);
			B.rec.classList.toggle('is-active', !!rec);
			setBtn(B.rec, 'rec', rec ? 'Arrêter l\'enreg.' : 'Enregistrer', !!rec);
			setBtn(B.layout, S.layout === 'grid' ? 'grid' : 'speaker', S.layout === 'grid' ? 'Grille' : 'Intervenant', false);
			var w = S.roster.filter(function (r) { return r.w; }).length;
			B.people.dataset.badge = w ? String(w) : (S.roster.length > 1 ? String(S.roster.length) : '');
			B.chatb.dataset.badge = S.unread ? String(S.unread) : '';
			B.pollb.dataset.badge = S.unreadPoll ? String(S.unreadPoll) : '';
			B.people.classList.toggle('has-alert', w > 0);
			if (S.live) { ui.lock.hidden = !S.live.locked; }
		}

		/* ======================= Pairs WebRTC ======================= */
		function entryOf(s) { for (var i = 0; i < S.roster.length; i++) { if (S.roster[i].s === s) { return S.roster[i]; } } return null; }

		function addPeer(e) {
			if (S.peers[e.s] || e.s === S.session || S.engine === 'jitsi') { return S.peers[e.s]; }
			var p = { s: e.s, pid: e.pid, init: S.pid > e.pid, pc: null, cam: new MediaStream(), scr: new MediaStream(), pend: [], remote: false, dc: null, cs: 'new', tries: 0, born: Date.now() };
			S.peers[e.s] = p;
			var pc = p.pc = new RTCPeerConnection({ iceServers: S.ice, bundlePolicy: 'max-bundle' });
			pc.onicecandidate = function (ev) { if (ev.candidate) { sendSig(p.s, 'ice', { c: ev.candidate.toJSON ? ev.candidate.toJSON() : ev.candidate }); } };
			pc.ontrack = function (ev) {
				var i = pc.getTransceivers().indexOf(ev.transceiver);
				var st = i > 1 ? p.scr : p.cam;
				if (st.getTracks().indexOf(ev.track) < 0) { st.addTrack(ev.track); }
				ev.track.onunmute = queueRender; ev.track.onmute = queueRender; ev.track.onended = queueRender;
				if (i === 0) { watchStream('c:' + p.s, p.cam); }
				queueRender();
			};
			pc.onconnectionstatechange = function () {
				p.cs = pc.connectionState;
				if (p.cs === 'connected') { clearTimeout(p.rt); p.tries = 0; applyBitrates(); }
				else if (p.cs === 'failed') { retry(p); }
				else if (p.cs === 'disconnected') { clearTimeout(p.rt); p.rt = setTimeout(function () { if (p.pc && p.pc.connectionState !== 'connected') { retry(p); } }, 4000); }
				queueRender();
			};
			if (p.init) {
				['audio', 'video', 'video', 'audio'].forEach(function (k) { pc.addTransceiver(k, { direction: 'sendrecv' }); });
				p.dc = pc.createDataChannel('mcv'); bindDC(p, p.dc);
				attachLocal(p);
				makeOffer(p, false);
				p.watch = setTimeout(function () { if (p.pc && p.pc.connectionState !== 'connected') { retry(p); } }, 15000);
			} else {
				pc.ondatachannel = function (ev) { p.dc = ev.channel; bindDC(p, ev.channel); };
			}
			queueRender();
			return p;
		}
		function makeOffer(p, restart) {
			if (!p.pc || p.pc.signalingState === 'closed') { return; }
			p.pc.createOffer(restart ? { iceRestart: true } : undefined).then(function (off) { return p.pc.setLocalDescription(off); }).then(function () {
				sendSig(p.s, 'offer', { sdp: p.pc.localDescription.sdp });
			}).catch(function () { /* nouvelle tentative par retry() */ });
		}
		function retry(p) {
			if (!p.pc || S.closed || p.tries++ > 6) { return; }
			if (p.init) { makeOffer(p, true); } else { sendSig(p.s, 'reneg', {}); }
		}
		function flushIce(p) {
			var q = p.pend.splice(0);
			q.forEach(function (c) { p.pc.addIceCandidate(c).catch(function () { /* candidat périmé */ }); });
		}
		function bindDC(p, dc) {
			dc.onopen = function () { dcOk[p.s] = true; };
			dc.onclose = function () { delete dcOk[p.s]; };
			dc.onmessage = function (ev) {
				var m; try { m = JSON.parse(ev.data); } catch (e) { return; }
				if (m && m.t === 'cap') { showCaption(p.s, m.x); }
			};
		}
		function dropPeer(s) {
			var p = S.peers[s];
			if (!p) { return; }
			clearTimeout(p.rt); clearTimeout(p.watch);
			try { if (p.dc) { p.dc.close(); } p.pc.close(); } catch (e) { /* */ }
			delete S.peers[s]; delete dcOk[s]; unwatch('c:' + s);
			if (tiles['c:' + s]) { tiles['c:' + s].node.remove(); delete tiles['c:' + s]; }
			if (tiles['s:' + s]) { tiles['s:' + s].node.remove(); delete tiles['s:' + s]; }
		}

		function onSignal(f, k, pl) {
			if (k === 'ctl') { return onCtl(f, pl || {}); }
			if (k === 'evt') { if (pl && pl.k === 'react') { showReaction(f, pl.v); } return; }
			var p = S.peers[f];
			if (!p) { var e = entryOf(f); if (!e) { return; } p = addPeer(e); }
			if (!p || !p.pc) { return; }
			var pc = p.pc;
			if (k === 'offer') {
				var chain = pc.signalingState !== 'stable' ? pc.setLocalDescription({ type: 'rollback' }).catch(function () { /* */ }) : Promise.resolve();
				return chain.then(function () { return pc.setRemoteDescription({ type: 'offer', sdp: pl.sdp }); }).then(function () {
					p.remote = true; flushIce(p);
					pc.getTransceivers().slice(0, 4).forEach(function (t) { try { t.direction = 'sendrecv'; } catch (e) { /* */ } });
					attachLocal(p);
					return pc.createAnswer();
				}).then(function (a) { return pc.setLocalDescription(a); }).then(function () { sendSig(f, 'answer', { sdp: pc.localDescription.sdp }); }).catch(function () { retry(p); });
			}
			if (k === 'answer') { return pc.setRemoteDescription({ type: 'answer', sdp: pl.sdp }).then(function () { p.remote = true; flushIce(p); }).catch(function () { /* */ }); }
			if (k === 'ice' && pl && pl.c) {
				if (p.remote) { pc.addIceCandidate(pl.c).catch(function () { /* */ }); } else { p.pend.push(pl.c); }
				return;
			}
			if (k === 'reneg' && p.init) { makeOffer(p, true); }
		}

		function applyBitrates() {
			var n = Object.keys(S.peers).length + 1, q = S.quality;
			var cam = q === 'haute' ? 1500 : q === 'basse' ? 250 : n <= 2 ? 1200 : n <= 4 ? 700 : n <= 6 ? 450 : 280;
			var scr = n <= 2 ? 2500 : 1500;
			Object.keys(S.peers).forEach(function (k) {
				var p = S.peers[k]; if (!p.pc) { return; }
				var tr = p.pc.getTransceivers();
				[[1, cam], [2, scr]].forEach(function (x) {
					var t = tr[x[0]]; if (!t || !t.sender || !t.sender.getParameters) { return; }
					try {
						var pr = t.sender.getParameters();
						if (!pr.encodings || !pr.encodings.length) { pr.encodings = [{}]; }
						pr.encodings[0].maxBitrate = x[1] * 1000;
						t.sender.setParameters(pr).catch(function () { /* */ });
					} catch (e) { /* */ }
				});
			});
		}

		function syncPeers() {
			var ids = {};
			S.roster.forEach(function (e) { if (!e.w && e.s !== S.session) { ids[e.s] = 1; addPeer(e); } });
			Object.keys(S.peers).forEach(function (s) { if (!ids[s]) { dropPeer(s); } });
			applyBitrates();
		}

		/* ======================= Interrogation du serveur ======================= */
		function schedulePoll(ms) { clearTimeout(pollT); if (!S.closed) { pollT = setTimeout(poll, ms); } }
		function poll() {
			if (S.closed) { return; }
			var t0 = Date.now();
			post('/poll', { ls: S.ls, lc: S.lc, rv: S.rv, pv: S.pv }).then(function (r) {
				S.fails = 0;
				onPoll(r);
			}).catch(function (e) {
				if (e.status === 404 && e.data && e.data.code === 'no_session') { return rejoin(); }
				if (e.status === 403 || e.status === 401) { return exit('error', e.message); }
				S.fails++;
				if (S.fails === 5) { K.toast('Connexion au serveur instable…', 'err'); }
				if (S.fails > 60) { return exit('error', 'Connexion perdue.'); }
			}).then(function () { schedulePoll(Math.max(300, (S.status === 'waiting' ? 1500 : 1000) - (Date.now() - t0))); });
		}
		function rejoin() {
			return K.api('POST', 'rooms/' + U + '/join', { name: me.guest ? me.name : undefined, session: S.session }, null, token).then(function (r) {
				S.session = r.session; S.pid = r.pid; S.ls = r.since; token = r.token || token;
				if (r.status === 'waiting') { S.status = 'waiting'; }
			}).catch(function (e) { exit('error', e.message); });
		}

		function onPoll(r) {
			if (!r) { return; }
			if (['removed', 'denied', 'ended', 'left'].indexOf(r.st) >= 0) { return exit(r.st); }
			if (r.role && r.role !== S.role) { S.role = r.role; }
			if (r.st === 'waiting') {
				S.status = 'waiting'; if (r.since) { S.ls = r.since; }
				showWaiting(true); return;
			}
			if (r.st === 'in') {
				if (S.status !== 'in' || !S.admitted) {
					S.status = 'in'; S.admitted = true; showWaiting(false);
					if (S.engine === 'jitsi') { return openJitsi(); }
					K.beep(520, 0.12);
				}
			}
			if (r.live) { onLive(r.live); }
			if (r.roster) { S.roster = r.roster; S.rv = r.rv; onRoster(); } else if (r.rv) { S.rv = r.rv; }
			if (r.polls) { var before = S.polls.length; S.polls = r.polls; S.pv = r.pv; if (r.polls.length > before && S.panel !== 'polls') { S.unreadPoll++; } if (S.panel === 'polls') { renderPanel(); } } else if (r.pv !== undefined) { S.pv = r.pv; }
			if (r.chat && r.chat.length) {
				r.chat.forEach(function (c) { S.chat.push(c); S.lc = Math.max(S.lc, c.id); if (c.s !== S.session && S.panel !== 'chat') { S.unread++; } });
				if (S.panel === 'chat') { renderPanel(); }
			}
			(r.sig || []).forEach(function (s) { onSignal(s.f, s.k, s.p); });
			if (r.ls !== undefined) { S.ls = Math.max(S.ls, r.ls); }
			refreshButtons();
		}

		function onLive(l) {
			var pl = prevLive;
			S.live = l;
			ui.rec.hidden = !l.rec;
			if (l.rec) { ui.rec.lastChild.textContent = 'REC · ' + l.rec.n; }
			if (l.rec && !pl.rec && l.rec.s !== S.session) { K.toast('📹 ' + l.rec.n + ' enregistre cette réunion.', 'warn', 5000); }
			if (!l.rec && pl.rec && !(rec)) { K.toast('L\'enregistrement est terminé.'); }
			if (l.locked !== pl.locked && pl.locked !== undefined) { K.toast(l.locked ? 'Réunion verrouillée : personne ne peut plus entrer.' : 'Réunion déverrouillée.'); }
			if (l.nounmute !== pl.nounmute && pl.nounmute !== undefined && !isHost()) { K.toast(l.nounmute ? 'Vous ne pouvez plus activer votre micro seul.' : 'Vous pouvez de nouveau activer votre micro.'); }
			if (l.share !== pl.share && pl.share !== undefined && !isHost()) { K.toast(l.share === 'host' ? 'Le partage d\'écran est réservé aux organisateurs.' : 'Chacun peut partager son écran.'); if (l.share === 'host') { stopShare(); } }
			if (l.spot !== pl.spot) { queueRender(); }
			if (JSON.stringify(l.bo) !== JSON.stringify(pl.bo) && S.panel === 'people') { renderPanel(); }
			prevLive = JSON.parse(JSON.stringify(l));
			if (B.share) { B.share.hidden = l.share === 'host' && !isHost(); }
		}

		function onRoster() {
			syncPeers();
			var now = {};
			S.roster.forEach(function (e) { now[e.s] = e; });
			if (prevRoster) {
				S.roster.forEach(function (e) {
					if (!prevRoster[e.s] && e.s !== S.session && !e.w) { K.toast(e.n + ' a rejoint la réunion.'); K.beep(700, 0.1); }
					if (e.w && (!prevRoster[e.s] || !prevRoster[e.s].w) && isHost()) { K.toast('⏳ ' + e.n + ' attend dans la salle d\'attente.', 'warn', 5000); K.beep(440, 0.25); }
					var o = prevRoster[e.s];
					if (o && !o.st.h && e.st.h && e.s !== S.session && isHost()) { K.toast('✋ ' + e.n + ' lève la main.'); K.beep(880, 0.1); }
				});
				Object.keys(prevRoster).forEach(function (s) { if (!now[s] && !prevRoster[s].w) { K.toast(prevRoster[s].n + ' a quitté la réunion.'); } });
			}
			prevRoster = now;
			var mine = now[S.session];
			if (mine && mine.r !== S.role) { S.role = mine.r; }
			refreshButtons(); queueRender();
			if (S.panel === 'people') { renderPanel(); }
			ui.banner.hidden = true;
			var w = S.roster.filter(function (e) { return e.w; });
			if (isHost() && w.length) {
				K.clear(ui.banner).appendChild(el('span', null, icon('users'), ' ' + w.length + ' personne' + (w.length > 1 ? 's' : '') + ' en salle d\'attente'));
				ui.banner.appendChild(el('button', { class: 'btn', type: 'button', onclick: function () { openPanel('people'); } }, 'Voir'));
				ui.banner.appendChild(el('button', { class: 'btn primary', type: 'button', onclick: function () { hostAct('admit_all'); } }, 'Tout admettre'));
				ui.banner.hidden = false;
			}
		}

		function showWaiting(on) {
			ui.wait.hidden = !on;
			if (!on) { return; }
			var hostIn = S.roster.some(function (e) { return e.r === 'host' || e.r === 'cohost'; });
			K.clear(ui.wait).appendChild(el('div', { class: 'mcv-wait-box' }, icon('clock'), el('h2', null, 'Vous êtes en salle d\'attente'),
				el('p', null, 'L\'organisateur de « ' + (S.room.title || 'la réunion') + ' » va vous laisser entrer. Gardez cette page ouverte.'),
				el('button', { class: 'btn', type: 'button', onclick: function () { leave(); } }, 'Annuler')));
		}

		/* ======================= Actions d'organisateur ======================= */
		function hostAct(action, target, extra) {
			return post('/host', Object.assign({ action: action, target: target || '' }, extra || {})).then(function (r) { if (r && r.live) { onLive(r.live); } poll(); return r; }).catch(K.fail);
		}

		function onCtl(f, pl) {
			var a = pl.a;
			if (a === 'mute') { if (pl.all && isHost()) { return; } if (S.st.a) { if (L.mic) { L.mic.enabled = false; } setSt({ a: false }); K.toast('🔇 ' + (pl.by || 'L\'organisateur') + ' a coupé votre micro.'); } }
			else if (a === 'stop_video') { if (S.st.v) { toggleCam(); K.toast('📷 L\'organisateur a arrêté votre caméra.'); } }
			else if (a === 'ask_unmute') { K.modal('Activer votre micro ?', el('p', null, (pl.by || 'L\'organisateur') + ' vous demande de prendre la parole.'), [{ label: 'Plus tard' }, { label: 'Activer le micro', primary: true, onclick: function () { if (!S.st.a) { toggleMic(); } } }]); K.beep(600, 0.2); }
			else if (a === 'lower_hand') { if (S.st.h) { setSt({ h: false }); } }
			else if (a === 'stop_share') { if (!isHost()) { stopShare(); } }
			else if (a === 'role') { S.role = pl.role; K.toast(pl.role === 'cohost' ? 'Vous êtes co-organisateur.' : 'Vous n\'êtes plus co-organisateur.'); refreshButtons(); queueRender(); if (S.panel) { renderPanel(); } }
			else if (a === 'end') { exit('ended', pl.msg); }
			else if (a === 'poll') { K.toast('📊 Nouveau sondage : ' + pl.q, null, 4500); K.beep(560, 0.12); }
			else if (a === 'bo') { breakoutInvite(pl); }
			else if (a === 'bo_end') { K.toast('Les sous-commissions sont terminées : retour à la salle principale.'); switchTo(pl.back); }
		}

		function breakoutInvite(pl) {
			var left = 10, done = false, btn;
			var t = el('p', null);
			function go(close) { if (done) { return; } done = true; clearInterval(iv); if (close) { close(); } switchTo(pl.uid, S.room && S.room.uid ? U : U); }
			var m = K.modal('Salle de sous-commission', el('div', null, el('p', null, 'Vous êtes envoyé(e) dans « ' + pl.title + ' »' + (pl.ends ? ' (jusqu\'à ' + new Date(pl.ends * 1000).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }) + ')' : '') + '.'), t), [
				{ label: 'Rester ici', onclick: function () { done = true; clearInterval(iv); } },
				{ label: 'Rejoindre maintenant', primary: true, onclick: function (c) { go(); } }
			]);
			var iv = setInterval(function () { left--; t.textContent = 'Entrée automatique dans ' + left + ' s…'; if (left <= 0) { m.close(); go(); } }, 1000);
			t.textContent = 'Entrée automatique dans ' + left + ' s…';
		}

		function switchTo(newUid) {
			if (!newUid || newUid === U) { return; }
			var prev = U, oldSession = S.session;
			Object.keys(S.peers).forEach(dropPeer);
			clearTimeout(pollT);
			var wasLeaving = post('/leave').catch(function () { /* */ });
			return wasLeaving.then(function () {
				return K.api('POST', 'rooms/' + newUid + '/join', { from: oldSession, name: me.guest ? me.name : undefined }, null, token);
			}).then(function (r) {
				U = newUid; token = r.token || token;
				S.session = r.session; S.pid = r.pid; S.role = r.role; S.status = r.status; S.room = r.room || {}; S.live = r.live || {}; S.ls = r.since; S.lc = 0; S.rv = ''; S.pv = '';
				S.chat = []; S.polls = []; S.roster = []; prevRoster = null; prevLive = {}; S.admitted = r.status === 'in'; S.ice = r.ice || S.ice;
				S.home = prev;
				ui.title.textContent = S.room.title || 'Réunion';
				S.st = { a: S.st.a, v: S.st.v, sh: false, h: false };
				if (L.scrS) { stopShare(); }
				K.toast('Vous êtes dans « ' + (S.room.title || 'la salle') + ' ».');
				if (S.panel) { renderPanel(); }
				showWaiting(r.status === 'waiting');
				post('/state', { st: S.st }).catch(function () { /* */ });
				schedulePoll(200);
			}).catch(function (e) { K.fail(e); exit('error', e.message); });
		}

		/* ======================= Détection de la voix ======================= */
		var ac, an = {}, anT = 0;
		function ctx() { try { ac = ac || new (window.AudioContext || window.webkitAudioContext)(); if (ac.state === 'suspended') { ac.resume(); } } catch (e) { ac = null; } return ac; }
		function watchStream(key, stream) {
			if (an[key] || !stream || !stream.getAudioTracks().length || !ctx()) { return; }
			try { var src = ac.createMediaStreamSource(stream), a = ac.createAnalyser(); a.fftSize = 512; src.connect(a); an[key] = { a: a, buf: new Uint8Array(a.fftSize), src: src }; } catch (e) { return; }
			if (!anT) { anT = setInterval(measure, 220); }
		}
		function watchLocal() { if (L.mic) { unwatch('c:' + S.session); watchStream('c:' + S.session, new MediaStream([L.mic])); } }
		function unwatch(key) { if (an[key]) { try { an[key].src.disconnect(); } catch (e) { /* */ } delete an[key]; } }
		function measure() {
			var best = '', bv = 0, chg = false;
			Object.keys(an).forEach(function (k) {
				var x = an[k]; x.a.getByteTimeDomainData(x.buf);
				var s = 0; for (var i = 0; i < x.buf.length; i++) { var v = (x.buf[i] - 128) / 128; s += v * v; }
				var rms = Math.sqrt(s / x.buf.length), was = !!S.speaking[k];
				var on = rms > (was ? 0.012 : 0.03);
				if (k === 'c:' + S.session && !S.st.a) { on = false; }
				if (on !== was) { S.speaking[k] = on; chg = true; }
				if (on && rms > bv) { bv = rms; best = k; }
			});
			if (best && best !== S.active) { S.activeT = (S.activeT || 0) + 1; if (S.activeT > 3) { S.active = best; S.activeT = 0; chg = true; } } else { S.activeT = 0; }
			if (chg) { Object.keys(tiles).forEach(function (k) { tiles[k].node.classList.toggle('is-speaking', !!S.speaking[k]); }); if (S.layout === 'speaker' && !S.pin) { queueRender(); } }
		}

		/* ======================= Affichage de la scène ======================= */
		function queueRender() { if (renderQ) { return; } renderQ = requestAnimationFrame(function () { renderQ = 0; render(); }); }

		function items() {
			var list = [];
			var meE = { s: S.session, n: (me.name || 'Moi') + ' (vous)', st: S.st, r: S.role, g: me.guest ? 1 : 0, l: 0, av: '', ini: '' };
			var mine = entryOf(S.session); if (mine) { meE.l = mine.l; meE.av = mine.av; meE.ini = mine.ini; meE.n = mine.n + ' (vous)'; }
			if (L.scrS) { list.push({ key: 's:' + S.session, kind: 'scr', e: meE, stream: L.scrS, local: true }); }
			S.roster.forEach(function (e) {
				if (e.w || e.s === S.session) { return; }
				var p = S.peers[e.s];
				if (e.st.sh && p && p.scr.getVideoTracks().length) { list.push({ key: 's:' + e.s, kind: 'scr', e: e, stream: p.scr }); }
			});
			list.push({ key: 'c:' + S.session, kind: 'cam', e: meE, stream: null, local: true });
			S.roster.forEach(function (e) {
				if (e.w || e.s === S.session) { return; }
				var p = S.peers[e.s];
				list.push({ key: 'c:' + e.s, kind: 'cam', e: e, stream: p ? p.cam : null, peer: p });
			});
			return list;
		}

		function tile(it) {
			var t = tiles[it.key];
			if (!t) {
				var v = el('video', { autoplay: true, playsinline: true });
				v.addEventListener('loadedmetadata', function () { if (v.paused) { v.play().catch(function () { /* */ }); } });
				var cls = 'mcv-tile' + (it.kind === 'scr' ? ' is-screen' : '') + (it.local && it.kind === 'cam' ? ' is-self' : '');
				var node = el('div', { class: cls, 'data-key': it.key });
				var av = el('div', { class: 'mcv-tile-av' });
				var lab = el('div', { class: 'mcv-tile-label' });
				var tools = el('div', { class: 'mcv-tile-tools' });
				var st = el('div', { class: 'mcv-tile-conn', hidden: true }, 'Connexion…');
				node.appendChild(v); node.appendChild(av); node.appendChild(st); node.appendChild(lab); node.appendChild(tools);
				node.addEventListener('dblclick', function () { S.pin = S.pin === it.key ? '' : it.key; queueRender(); });
				t = tiles[it.key] = { node: node, v: v, av: av, lab: lab, tools: tools, conn: st, key: it.key };
			}
			var e = it.e, isCam = it.kind === 'cam';
			var stream = it.local && isCam ? (L.cam ? new MediaStream([L.cam]) : null) : it.stream;
			if (it.local && isCam) { if (L.cam && t.camTrack !== L.cam) { t.camTrack = L.cam; t.v.srcObject = new MediaStream([L.cam]); } else if (!L.cam) { t.camTrack = null; t.v.srcObject = null; } }
			else if (t.v.srcObject !== stream) { t.v.srcObject = stream; }
			t.v.muted = !!it.local || false;
			var showVideo = isCam ? (it.local ? !!(S.st.v && L.cam) : !!(e.st.v && stream && stream.getVideoTracks().length)) : true;
			t.node.classList.toggle('no-video', !showVideo);
			if (t.v.paused && t.v.srcObject) { t.v.play().catch(function () { ui.gesture.hidden = false; }); }
			var spk = P().spk; if (spk && t.v.setSinkId && t.spk !== spk && !it.local) { t.spk = spk; t.v.setSinkId(spk).catch(function () { /* */ }); }
			/* avatar */
			if (t.avFor !== e.n + (e.av || '')) { t.avFor = e.n + (e.av || ''); K.clear(t.av).appendChild(K.avatar({ name: e.n, ini: e.ini, av: e.av }, 'xl')); }
			/* libellé */
			K.clear(t.lab);
			if (isCam && !e.st.a) { t.lab.appendChild(icon('micoff')); }
			if (isCam && e.st.h) { t.lab.appendChild(el('span', { class: 'mcv-hand', title: 'Main levée' }, '✋')); }
			if (it.kind === 'scr') { t.lab.appendChild(icon('screen')); }
			t.lab.appendChild(el('span', { class: 'mcv-tile-name' }, (it.kind === 'scr' ? 'Écran de ' : '') + e.n));
			if (isCam && (e.r === 'host' || e.r === 'cohost')) { t.lab.appendChild(el('span', { class: 'mcv-tag is-host' }, e.r === 'host' ? 'Organisateur' : 'Co-org.')); }
			if (isCam && e.g) { t.lab.appendChild(el('span', { class: 'mcv-tag' }, 'Invité')); }
			if (isCam && e.l && !it.local) { t.lab.appendChild(el('span', { class: 'mcv-tag is-ldap', title: 'Compte de l\'annuaire' }, icon('shield'))); }
			/* actions */
			t.node.classList.toggle('is-pinned', S.pin === it.key);
			t.node.classList.toggle('is-spot', isCam && S.live.spot === e.s);
			K.clear(t.tools);
			t.tools.appendChild(el('button', { class: 'mcv-iconbtn is-dark', type: 'button', title: S.pin === it.key ? 'Détacher' : 'Épingler (double-clic)', 'aria-label': 'Épingler', onclick: function (ev) { ev.stopPropagation(); S.pin = S.pin === it.key ? '' : it.key; queueRender(); } }, icon('pin')));
			if (isHost() && isCam && !it.local) { t.tools.appendChild(el('button', { class: 'mcv-iconbtn is-dark', type: 'button', 'aria-label': 'Actions', title: 'Actions', onclick: function (ev) { ev.stopPropagation(); personMenu(e, ev.currentTarget); } }, icon('more'))); }
			var p = it.peer;
			t.conn.hidden = !(p && p.cs !== 'connected' && p.cs !== 'completed' && Date.now() - p.born > 600);
			t.node.classList.toggle('is-speaking', !!S.speaking[it.key]);
			return t;
		}

		function render() {
			if (S.closed) { return; }
			var list = items(), n = list.length;
			var keys = {}; list.forEach(function (i) { keys[i.key] = 1; });
			Object.keys(tiles).forEach(function (k) { if (!keys[k] && k.slice(2) !== S.session) { /* retiré par dropPeer */ } if (!keys[k]) { tiles[k].node.remove(); delete tiles[k]; } });
			var focus = null;
			var scr = list.filter(function (i) { return i.kind === 'scr'; });
			if (S.pin) { focus = list.filter(function (i) { return i.key === S.pin; })[0] || null; if (!focus) { S.pin = ''; } }
			if (!focus && scr.length) { focus = scr[0]; }
			if (!focus && S.layout === 'speaker' && n > 1) {
				var sp = S.live.spot ? list.filter(function (i) { return i.key === 'c:' + S.live.spot; })[0] : null;
				var act = S.active ? list.filter(function (i) { return i.key === S.active && i.kind === 'cam'; })[0] : null;
				focus = sp || act || list.filter(function (i) { return !i.local && i.kind === 'cam'; })[0] || list[0];
			}
			var st = ui.stage;
			st.className = 'mcv-stage' + (focus ? ' has-focus' : ' is-grid');
			var nodes = list.map(function (i) { return tile(i).node; });
			if (focus) {
				var main = st.querySelector('.mcv-main') || el('div', { class: 'mcv-main' });
				var strip = st.querySelector('.mcv-strip') || el('div', { class: 'mcv-strip' });
				if (main.parentNode !== st) { K.clear(st); st.appendChild(main); st.appendChild(strip); }
				place(main, [tiles[focus.key].node]);
				place(strip, list.filter(function (i) { return i.key !== focus.key; }).map(function (i) { return tiles[i.key].node; }));
				strip.hidden = n < 2;
			} else {
				st.querySelectorAll('.mcv-main,.mcv-strip').forEach(function (x) { x.remove(); });
				var cols = n <= 1 ? 1 : n <= 2 ? 2 : n <= 4 ? 2 : n <= 6 ? 3 : n <= 9 ? 3 : 4;
				var rows = Math.ceil(n / cols);
				st.style.setProperty('--cols', cols); st.style.setProperty('--rows', rows);
				place(st, nodes);
			}
			if (S.status === 'in' && n === 1 && S.admitted) { ensureAlone(); } else if (ui.alone) { ui.alone.remove(); ui.alone = null; }
		}
		function place(parent, nodes) {
			nodes.forEach(function (nd, i) {
				if (parent.children[i] !== nd) { parent.insertBefore(nd, parent.children[i] || null); var v = nd.querySelector('video'); if (v && v.srcObject && v.paused) { v.play().catch(function () { /* */ }); } }
			});
			while (parent.children.length > nodes.length) { parent.removeChild(parent.lastChild); }
		}
		function ensureAlone() {
			if (ui.alone) { return; }
			ui.alone = el('div', { class: 'mcv-alone' }, el('b', null, 'Vous êtes seul(e) dans la réunion'), el('span', null, 'Partagez le lien pour inviter des participants.'),
				el('button', { class: 'btn primary', type: 'button', onclick: function () { K.copy(inviteText(), 'Invitation copiée'); } }, icon('copy'), ' Copier l\'invitation'));
			ui.stage.parentNode.appendChild(ui.alone);
		}

		function toggleLayout() { S.layout = S.layout === 'grid' ? 'speaker' : 'grid'; S.pin = ''; K.pref('layout', S.layout); refreshButtons(); queueRender(); }

		/* ======================= Menus ======================= */
		function popup(anchor, rows, cls) {
			closePopups();
			var m = el('div', { class: 'mcv-pop ' + (cls || ''), role: 'menu' });
			rows.forEach(function (r) {
				if (!r) { return; }
				if (r.sep) { m.appendChild(el('hr')); return; }
				if (r.title) { m.appendChild(el('div', { class: 'mcv-pop-t' }, r.title)); return; }
				m.appendChild(el('button', { class: 'mcv-pop-i' + (r.danger ? ' is-danger' : ''), type: 'button', role: 'menuitem', onclick: function (e) { e.stopPropagation(); closePopups(); r.fn(); } }, r.ic ? icon(r.ic) : null, el('span', null, r.label)));
			});
			document.body.appendChild(m);
			var b = anchor.getBoundingClientRect(), w = m.offsetWidth, h = m.offsetHeight;
			var x = Math.min(window.innerWidth - w - 8, Math.max(8, b.left + b.width / 2 - w / 2)), y = b.top - h - 8;
			if (y < 8) { y = Math.min(window.innerHeight - h - 8, b.bottom + 8); }
			m.style.left = x + 'px'; m.style.top = y + 'px';
			setTimeout(function () { document.addEventListener('click', closePopups, { once: true }); }, 0);
			return m;
		}
		function closePopups() { document.querySelectorAll('.mcv-pop').forEach(function (p) { p.remove(); }); }

		function reactMenu() {
			closePopups();
			var m = el('div', { class: 'mcv-pop mcv-react' });
			EMOJIS.forEach(function (x) { m.appendChild(el('button', { class: 'mcv-emoji', type: 'button', onclick: function () { closePopups(); sendSig('', 'evt', { k: 'react', v: x }); showReaction(S.session, x); } }, x)); });
			document.body.appendChild(m);
			var b = B.react.getBoundingClientRect();
			m.style.left = Math.max(8, Math.min(window.innerWidth - m.offsetWidth - 8, b.left + b.width / 2 - m.offsetWidth / 2)) + 'px'; m.style.top = (b.top - m.offsetHeight - 8) + 'px';
			setTimeout(function () { document.addEventListener('click', closePopups, { once: true }); }, 0);
		}
		function showReaction(who, emoji) {
			var e = who === S.session ? { n: 'Vous' } : entryOf(who);
			var d = el('div', { class: 'mcv-react-fx', style: { left: (8 + Math.random() * 80) + '%' } }, el('span', { class: 'mcv-react-e' }, emoji), el('span', { class: 'mcv-react-n' }, e ? e.n : ''));
			ui.fx.appendChild(d); setTimeout(function () { d.remove(); }, 3200);
		}

		function personMenu(e, anchor) {
			var full = S.role === 'host';
			popup(anchor, [
				{ title: e.n + (e.grp ? ' · ' + e.grp.split(',').slice(0, 3).join(', ') : '') },
				{ ic: 'star', label: S.live.spot === e.s ? 'Retirer la mise en vedette' : 'Mettre en vedette pour tous', fn: function () { hostAct('spotlight', S.live.spot === e.s ? '' : e.s); } },
				{ ic: 'pin', label: 'Épingler pour moi', fn: function () { S.pin = 'c:' + e.s; queueRender(); } },
				{ sep: 1 },
				e.st.a ? { ic: 'micoff', label: 'Couper le micro', fn: function () { hostAct('mute', e.s); } } : { ic: 'mic', label: 'Demander d\'activer le micro', fn: function () { hostAct('ask_unmute', e.s); } },
				e.st.v ? { ic: 'camoff', label: 'Arrêter la caméra', fn: function () { hostAct('stop_video', e.s); } } : null,
				e.st.h ? { ic: 'hand', label: 'Baisser la main', fn: function () { hostAct('lower_hand', e.s); } } : null,
				{ ic: 'chat', label: 'Message privé', fn: function () { S.chatTo = e.s; openPanel('chat'); } },
				full && e.r !== 'host' ? { sep: 1 } : null,
				full && e.r === 'participant' ? { ic: 'shield', label: 'Nommer co-organisateur', fn: function () { hostAct('cohost', e.s); } } : null,
				full && e.r === 'cohost' ? { ic: 'user', label: 'Retirer le rôle de co-organisateur', fn: function () { hostAct('uncohost', e.s); } } : null,
				e.r !== 'host' ? { ic: 'ban', label: 'Retirer de la réunion', danger: 1, fn: function () { K.confirm('Retirer ' + e.n + ' ?', 'Cette personne sera exclue et ne pourra pas revenir avant 12 heures.', 'Retirer', true).then(function (ok) { if (ok) { hostAct('remove', e.s); } }); } } : null
			]);
		}

		function moreMenu(anchor) {
			var host = isHost(), full = S.role === 'host', L2 = S.live;
			popup(anchor, [
				{ ic: 'copy', label: 'Copier l\'invitation', fn: function () { K.copy(inviteText(), 'Invitation copiée'); } },
				{ ic: 'settings', label: 'Micro, caméra et haut-parleur…', fn: settingsModal },
				{ ic: 'full', label: 'Plein écran', fn: fullscreen },
				S.home ? { ic: 'layers', label: 'Retour à la salle principale', fn: function () { switchTo(S.home); } } : null,
				host ? { sep: 1 } : null,
				host ? { title: 'Organisateur' } : null,
				host ? { ic: L2.locked ? 'unlock' : 'lock', label: L2.locked ? 'Déverrouiller la réunion' : 'Verrouiller la réunion', fn: function () { hostAct('lock', '', { value: !L2.locked }); } } : null,
				host ? { ic: 'micoff', label: 'Couper le micro de tous', fn: function () { hostAct('mute_all'); } } : null,
				host ? { ic: 'mic', label: L2.nounmute ? 'Autoriser chacun à activer son micro' : 'Empêcher d\'activer son micro seul', fn: function () { hostAct('nounmute', '', { value: !L2.nounmute }); } } : null,
				host ? { ic: 'screen', label: L2.share === 'host' ? 'Autoriser le partage d\'écran à tous' : 'Réserver le partage d\'écran aux organisateurs', fn: function () { hostAct('share_mode', '', { value: L2.share === 'host' ? 'all' : 'host' }); } } : null,
				host ? { ic: 'hand', label: 'Baisser toutes les mains', fn: function () { hostAct('lower_all'); } } : null,
				host && !S.room.parent ? { ic: 'layers', label: L2.bo ? 'Sous-commissions en cours…' : 'Salles de sous-commission…', fn: breakoutModal } : null,
				host && S.live.spot ? { ic: 'star', label: 'Retirer la mise en vedette', fn: function () { hostAct('spotlight', ''); } } : null
			], 'is-wide');
		}

		function leaveMenu(e) {
			if (!isHost() || S.role !== 'host') { return leave(); }
			e.stopPropagation();
			popup(B.leave, [
				{ ic: 'phone', label: 'Quitter la réunion', fn: leave },
				{ ic: 'ban', label: 'Terminer pour tous', danger: 1, fn: function () { K.confirm('Terminer la réunion ?', 'Tous les participants seront déconnectés.', 'Terminer pour tous', true).then(function (ok) { if (ok) { hostAct('end').then(function () { exit('left'); }); } }); } }
			]);
		}

		function settingsModal() {
			var p = P();
			var selMic = el('select', null, el('option', { value: '' }, 'Par défaut du système')), selCam = el('select', null, el('option', { value: '' }, 'Par défaut du système')), selSpk = el('select', null, el('option', { value: '' }, 'Par défaut du système'));
			var echo = el('input', { type: 'checkbox', checked: p.echo !== false }), noise = el('input', { type: 'checkbox', checked: p.noise !== false });
			var qual = el('select', null, [['auto', 'Automatique'], ['basse', 'Économique'], ['haute', 'Haute']].map(function (x) { return el('option', { value: x[0], selected: x[0] === S.quality }, x[1]); }));
			K.devices().then(function (ds) {
				ds.forEach(function (d) {
					var s = d.kind === 'audioinput' ? selMic : d.kind === 'videoinput' ? selCam : d.kind === 'audiooutput' ? selSpk : null;
					if (s) { s.appendChild(el('option', { value: d.deviceId, selected: (d.kind === 'audioinput' ? p.mic : d.kind === 'videoinput' ? p.cam : p.spk) === d.deviceId }, d.label || (d.kind + ' ' + (s.children.length + 1)))); }
				});
				if (selSpk.children.length < 2 || !('setSinkId' in HTMLMediaElement.prototype)) { selSpk.disabled = true; }
			});
			var body = el('div', { class: 'mcv-form' },
				el('label', { class: 'mcv-field' }, el('span', { class: 'mcv-label' }, 'Micro'), selMic),
				el('label', { class: 'mcv-field' }, el('span', { class: 'mcv-label' }, 'Caméra'), selCam),
				el('label', { class: 'mcv-field' }, el('span', { class: 'mcv-label' }, 'Haut-parleur'), selSpk),
				el('label', { class: 'mcv-check' }, echo, 'Suppression de l\'écho'), el('label', { class: 'mcv-check' }, noise, 'Réduction du bruit'),
				el('label', { class: 'mcv-field' }, el('span', { class: 'mcv-label' }, 'Qualité vidéo'), qual));
			K.modal('Réglages audio et vidéo', body, [{ label: 'Fermer' }, { label: 'Appliquer', primary: true, onclick: function () {
				var np = { mic: selMic.value, cam: selCam.value, spk: selSpk.disabled ? '' : selSpk.value, echo: echo.checked, noise: noise.checked };
				K.pref('prefs', np); S.quality = qual.value; applyBitrates();
				if (L.mic) {
					var on = L.mic.enabled; L.mic.stop(); L.mic = null;
					K.getMedia('audio', np.mic, np).then(function (t) { L.mic = t; L.mic.enabled = on; unwatch('c:' + S.session); watchLocal(); attachAll(); K.toast('Micro changé.'); })
						.catch(function (e) { S.st.a = false; setSt({ a: false }); attachAll(); K.toast('Ce micro ne peut pas être utilisé : ' + (e && e.message ? e.message : 'accès refusé') + '. Votre micro est coupé.', 'err'); });
				}
				if (L.cam) {
					L.cam.stop(); L.cam = null; attachAll(); queueRender();
					K.getMedia('video', np.cam).then(function (t) { L.cam = t; attachAll(); queueRender(); K.toast('Caméra changée.'); })
						.catch(function (e) { setSt({ v: false }); K.toast('Cette caméra ne peut pas être utilisée : ' + (e && e.message ? e.message : 'accès refusé') + '. Votre caméra est coupée.', 'err'); });
				}
				Object.keys(tiles).forEach(function (k) { tiles[k].spk = ''; }); queueRender();
			} }]);
		}

		function breakoutModal() {
			if (S.live.bo) {
				var rows = S.live.bo.rooms.map(function (r) { return el('div', { class: 'mcv-row' }, el('b', null, r.title), el('button', { class: 'btn', type: 'button', onclick: function () { switchTo(r.uid); } }, 'Rejoindre')); });
				K.modal('Sous-commissions en cours', el('div', null, el('p', { class: 'mcv-muted' }, 'Les participants ont été répartis. Vous pouvez rejoindre une salle puis revenir via « Plus › Retour à la salle principale ».'), rows), [{ label: 'Fermer' }, { label: 'Terminer les sous-commissions', danger: true, onclick: function () { hostAct('bo_close'); } }]);
				return;
			}
			var n = el('input', { type: 'number', min: 2, max: 12, value: 3 }), mn = el('input', { type: 'number', min: 0, max: 240, value: 15 });
			K.modal('Salles de sous-commission', el('div', { class: 'mcv-form' },
				el('p', { class: 'mcv-muted' }, 'Les participants (hors organisateurs) sont répartis au hasard dans des salles privées. Ils reviennent ici à la fermeture.'),
				el('label', { class: 'mcv-field' }, el('span', { class: 'mcv-label' }, 'Nombre de salles'), n),
				el('label', { class: 'mcv-field' }, el('span', { class: 'mcv-label' }, 'Durée indicative (minutes, 0 = sans limite)'), mn)),
				[{ label: 'Annuler' }, { label: 'Ouvrir les salles', primary: true, onclick: function () { hostAct('bo_open', '', { count: +n.value, minutes: +mn.value, mode: 'auto' }); } }]);
		}

		/* ======================= Panneaux ======================= */
		function openPanel(name) {
			if (S.panel === name) { S.panel = ''; ui.panel.hidden = true; root.classList.remove('has-panel'); return; }
			S.panel = name; ui.panel.hidden = false; root.classList.add('has-panel');
			if (name === 'chat') { S.unread = 0; }
			if (name === 'polls') { S.unreadPoll = 0; }
			renderPanel(); refreshButtons();
		}
		function panelHead(t) { return el('div', { class: 'mcv-panel-head' }, el('h3', null, t), el('button', { class: 'mcv-iconbtn', type: 'button', 'aria-label': 'Fermer', onclick: function () { openPanel(S.panel); } }, icon('x'))); }

		function renderPanel() {
			K.clear(ui.panel);
			if (S.panel === 'people') { return panelPeople(); }
			if (S.panel === 'chat') { return panelChat(); }
			if (S.panel === 'polls') { return panelPolls(); }
		}

		function panelPeople() {
			var wait = S.roster.filter(function (e) { return e.w; }), inn = S.roster.filter(function (e) { return !e.w; });
			ui.panel.appendChild(panelHead('Participants (' + inn.length + ')'));
			var body = el('div', { class: 'mcv-panel-body' });
			if (isHost() && wait.length) {
				body.appendChild(el('div', { class: 'mcv-sec-t' }, 'En salle d\'attente (' + wait.length + ')', el('button', { class: 'mcv-linkbtn', type: 'button', onclick: function () { hostAct('admit_all'); } }, 'Tout admettre')));
				wait.forEach(function (e) {
					body.appendChild(el('div', { class: 'mcv-person' }, K.avatar(e), el('div', { class: 'mcv-person-n' }, el('b', null, e.n), el('small', null, e.g ? 'Invité externe' : (e.grp || 'Compte de l\'annuaire'))),
						el('button', { class: 'btn primary', type: 'button', onclick: function () { hostAct('admit', e.s); } }, 'Admettre'), el('button', { class: 'btn', type: 'button', onclick: function () { hostAct('deny', e.s); } }, 'Refuser')));
				});
			}
			inn.sort(function (a, b) { var r = { host: 0, cohost: 1, participant: 2 }; return (r[a.r] - r[b.r]) || a.n.localeCompare(b.n, 'fr'); });
			inn.forEach(function (e) {
				var self = e.s === S.session;
				var sub = e.r === 'host' ? 'Organisateur' : e.r === 'cohost' ? 'Co-organisateur' : (e.g ? 'Invité externe' : (isHost() && e.grp ? e.grp.split(',').slice(0, 3).join(' · ') : ''));
				body.appendChild(el('div', { class: 'mcv-person' + (e.st.h ? ' has-hand' : '') }, K.avatar(e), el('div', { class: 'mcv-person-n' }, el('b', null, e.n + (self ? ' (vous)' : '')), sub ? el('small', null, (e.l ? '🛡 ' : '') + sub) : null),
					e.st.h ? el('span', { class: 'mcv-hand' }, '✋') : null, e.st.sh ? icon('screen') : null, icon(e.st.a ? 'mic' : 'micoff'), icon(e.st.v ? 'cam' : 'camoff'),
					isHost() && !self ? el('button', { class: 'mcv-iconbtn', type: 'button', 'aria-label': 'Actions', onclick: function (ev) { ev.stopPropagation(); personMenu(e, ev.currentTarget); } }, icon('more')) : null));
			});
			ui.panel.appendChild(body);
			if (isHost()) {
				ui.panel.appendChild(el('div', { class: 'mcv-panel-foot' },
					el('button', { class: 'btn', type: 'button', onclick: function () { hostAct('mute_all'); } }, icon('micoff'), ' Couper tous les micros'),
					el('button', { class: 'btn', type: 'button', onclick: function () { K.copy(inviteText(), 'Invitation copiée'); } }, icon('copy'), ' Inviter')));
			}
		}

		function linkify(text) {
			var out = [], re = /(https?:\/\/[^\s<]+[^\s<.,;:!?)\]])/g, last = 0, m;
			while ((m = re.exec(text))) { if (m.index > last) { out.push(text.slice(last, m.index)); } out.push(el('a', { href: m[1], target: '_blank', rel: 'noopener noreferrer' }, m[1])); last = m.index + m[0].length; }
			if (last < text.length) { out.push(text.slice(last)); }
			return out;
		}
		function panelChat() {
			ui.panel.appendChild(panelHead('Chat'));
			var list = el('div', { class: 'mcv-chat' });
			if (!S.chat.length) { list.appendChild(el('p', { class: 'mcv-muted mcv-center' }, 'Aucun message. Les messages sont conservés avec le rapport de la réunion.')); }
			S.chat.forEach(function (c) {
				var mine = c.s === S.session;
				list.appendChild(el('div', { class: 'mcv-msg' + (mine ? ' is-mine' : '') + (c.to ? ' is-private' : '') },
					el('div', { class: 'mcv-msg-h' }, el('b', null, mine ? 'Vous' : c.n), c.to ? el('span', { class: 'mcv-tag' }, 'privé' + (mine && entryOf(c.to) ? ' → ' + entryOf(c.to).n : '')) : null, el('time', null, new Date(c.ts * 1000).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }))),
					el('div', { class: 'mcv-msg-b' }, linkify(c.b))));
			});
			ui.panel.appendChild(list);
			setTimeout(function () { list.scrollTop = list.scrollHeight; }, 0);
			var to = el('select', { 'aria-label': 'Destinataire' }, el('option', { value: '' }, 'Tout le monde'));
			S.roster.forEach(function (e) { if (!e.w && e.s !== S.session) { to.appendChild(el('option', { value: e.s, selected: S.chatTo === e.s }, e.n)); } });
			var inp = el('textarea', { rows: 1, placeholder: S.room.chat === 0 && !isHost() ? 'Le chat est désactivé' : 'Écrire un message…', maxlength: 2000, disabled: S.room.chat === 0 && !isHost() });
			function send() {
				var v = inp.value.trim(); if (!v) { return; }
				inp.value = ''; S.chatTo = to.value;
				post('/chat', { body: v, to: to.value }).then(poll).catch(K.fail);
			}
			inp.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); } });
			ui.panel.appendChild(el('div', { class: 'mcv-panel-foot is-col' }, el('label', { class: 'mcv-to' }, 'À : ', to), el('div', { class: 'mcv-compose' }, inp, el('button', { class: 'btn primary', type: 'button', 'aria-label': 'Envoyer', onclick: send }, icon('send')))));
			if (!inp.disabled) { inp.focus(); }
		}

		function panelPolls() {
			ui.panel.appendChild(panelHead('Sondages'));
			var body = el('div', { class: 'mcv-panel-body' });
			if (isHost()) {
				var q = el('input', { type: 'text', placeholder: 'Votre question', maxlength: 255 }), opts = el('textarea', { rows: 4, placeholder: 'Une réponse par ligne (2 minimum)' });
				var multi = el('input', { type: 'checkbox' }), anon = el('input', { type: 'checkbox' });
				body.appendChild(el('details', { class: 'mcv-poll-new' }, el('summary', { class: 'btn primary' }, icon('plus'), ' Nouveau sondage'),
					el('div', { class: 'mcv-form' }, q, opts, el('label', { class: 'mcv-check' }, multi, 'Plusieurs réponses possibles'), el('label', { class: 'mcv-check' }, anon, 'Votes anonymes'),
						el('button', { class: 'btn primary', type: 'button', onclick: function () {
							post('/polls', { question: q.value, options: opts.value.split('\n'), multi: multi.checked, anon: anon.checked }).then(function () { q.value = ''; opts.value = ''; poll(); }).catch(K.fail);
						} }, 'Lancer le sondage'))));
			}
			if (!S.polls.length) { body.appendChild(el('p', { class: 'mcv-muted mcv-center' }, 'Aucun sondage pour le moment.')); }
			S.polls.forEach(function (p) {
				var tot = 0; p.opts.forEach(function (o) { tot += o.n; });
				var card = el('div', { class: 'mcv-poll' + (p.status === 'closed' ? ' is-closed' : '') }, el('h4', null, p.q), el('small', { class: 'mcv-muted' }, p.total + ' participant' + (p.total > 1 ? 's' : '') + ' · ' + (p.multi ? 'plusieurs choix' : 'un choix') + (p.anon ? ' · anonyme' : '') + (p.status === 'closed' ? ' · clos' : '')));
				var sel = p.mine.slice();
				p.opts.forEach(function (o, i) {
					var pct = tot ? Math.round(o.n * 100 / tot) : 0, on = sel.indexOf(i) >= 0;
					var row = el('button', { class: 'mcv-opt' + (on ? ' is-mine' : ''), type: 'button', disabled: p.status === 'closed', title: o.who && o.who.length ? o.who.join(', ') : '', onclick: function () {
						if (p.multi) { var k = sel.indexOf(i); if (k >= 0) { sel.splice(k, 1); } else { sel.push(i); } } else { sel = [i]; }
						post('/polls/' + p.id + '/vote', { choices: sel }).then(poll).catch(K.fail);
					} }, el('span', { class: 'mcv-opt-bar', style: { width: pct + '%' } }), el('span', { class: 'mcv-opt-t' }, o.t), el('span', { class: 'mcv-opt-n' }, o.n + ' · ' + pct + ' %'));
					card.appendChild(row);
				});
				if (isHost() && p.status === 'open') { card.appendChild(el('button', { class: 'mcv-linkbtn', type: 'button', onclick: function () { post('/polls/' + p.id + '/close').then(poll).catch(K.fail); } }, 'Clore le sondage')); }
				body.appendChild(card);
			});
			ui.panel.appendChild(body);
		}

		/* ======================= Sous-titres ======================= */
		function toggleCC() {
			var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
			if (!SR) { return; }
			if (S.cc) { S.cc = false; try { recog.stop(); } catch (e) { /* */ } recog = null; refreshButtons(); return; }
			S.cc = true; refreshButtons();
			K.toast('Sous-titres : votre voix est transcrite par le service de reconnaissance de votre navigateur.', null, 4500);
			recog = new SR(); recog.lang = 'fr-FR'; recog.continuous = true; recog.interimResults = true;
			recog.onresult = function (ev) {
				var r = ev.results[ev.results.length - 1], txt = r[0].transcript.trim();
				if (!txt || !S.st.a) { return; }
				showCaption(S.session, txt);
				var msg = JSON.stringify({ t: 'cap', x: txt });
				Object.keys(S.peers).forEach(function (k) { var d = S.peers[k].dc; if (d && d.readyState === 'open') { try { d.send(msg); } catch (e) { /* */ } } });
			};
			recog.onend = function () { if (S.cc && !S.closed) { try { recog.start(); } catch (e) { /* */ } } };
			recog.onerror = function (e) { if (e.error === 'not-allowed' || e.error === 'service-not-allowed') { S.cc = false; refreshButtons(); K.toast('Sous-titres indisponibles dans ce navigateur.', 'err'); } };
			try { recog.start(); } catch (e) { /* */ }
		}
		var capT = {};
		function showCaption(who, txt) {
			var e = who === S.session ? { n: 'Vous' } : entryOf(who); if (!e) { return; }
			var line = ui.caps.querySelector('[data-w="' + who + '"]');
			if (!line) { line = el('div', { class: 'mcv-cap', 'data-w': who }); ui.caps.appendChild(line); }
			line.textContent = e.n + ' : ' + txt;
			clearTimeout(capT[who]); capT[who] = setTimeout(function () { line.remove(); }, 4500);
			while (ui.caps.children.length > 3) { ui.caps.removeChild(ui.caps.firstChild); }
		}

		/* ======================= Enregistrement local ======================= */
		function toggleRec() {
			if (rec) { return stopRec(); }
			K.confirm('Enregistrer la réunion ?', 'Tous les participants seront prévenus. Le fichier (.webm) est enregistré sur votre ordinateur, pas sur le serveur. Respectez le droit à l\'image et le RGPD.', 'Démarrer l\'enregistrement').then(function (ok) {
				if (!ok) { return; }
				hostAct('rec_start').then(function (r) { if (r) { startRec(); } });
			});
		}
		function startRec() {
			var cv = el('canvas', { width: 1280, height: 720 }), g = cv.getContext('2d');
			var c2 = ctx(); if (!c2) { K.toast('Enregistrement impossible : audio indisponible.', 'err'); return; }
			var dest = c2.createMediaStreamDestination(), srcs = [];
			function feed(stream) { if (stream && stream.getAudioTracks().length) { try { var s = c2.createMediaStreamSource(new MediaStream(stream.getAudioTracks())); s.connect(dest); srcs.push(s); } catch (e) { /* */ } } }
			if (L.mic) { feed(new MediaStream([L.mic])); }
			Object.keys(S.peers).forEach(function (k) { feed(S.peers[k].cam); feed(S.peers[k].scr); });
			if (L.scrAudio) { feed(new MediaStream([L.scrAudio])); }
			var draw = setInterval(function () {
				g.fillStyle = '#0a111b'; g.fillRect(0, 0, 1280, 720);
				var vids = Array.prototype.slice.call(ui.stage.querySelectorAll('.mcv-tile:not(.no-video) video')).filter(function (v) { return v.videoWidth; });
				var scr = vids.filter(function (v) { return v.parentNode.classList.contains('is-screen'); })[0];
				var list = scr ? [scr] : vids, n = list.length, cols = n <= 1 ? 1 : n <= 4 ? 2 : 3, rows = Math.max(1, Math.ceil(n / cols)), w = 1280 / cols, h = 720 / rows;
				list.forEach(function (v, i) {
					var cx = (i % cols) * w, cy = Math.floor(i / cols) * h, r = Math.min(w / v.videoWidth, h / v.videoHeight), dw = v.videoWidth * r, dh = v.videoHeight * r;
					g.drawImage(v, cx + (w - dw) / 2, cy + (h - dh) / 2, dw, dh);
				});
			}, 66);
			var stream = new MediaStream(cv.captureStream(15).getVideoTracks().concat(dest.stream.getAudioTracks()));
			var mime = ['video/webm;codecs=vp9,opus', 'video/webm;codecs=vp8,opus', 'video/webm'].filter(function (m) { return window.MediaRecorder && MediaRecorder.isTypeSupported(m); })[0];
			if (!mime) { clearInterval(draw); K.toast('Enregistrement non pris en charge par ce navigateur.', 'err'); hostAct('rec_stop'); return; }
			var mr = new MediaRecorder(stream, { mimeType: mime, videoBitsPerSecond: 2500000 }), chunks = [];
			mr.ondataavailable = function (e) { if (e.data && e.data.size) { chunks.push(e.data); } };
			mr.onstop = function () {
				clearInterval(draw); srcs.forEach(function (s) { try { s.disconnect(); } catch (e) { /* */ } });
				var d = new Date(), name = 'reunion-' + (S.room.title || 'visio').replace(/[^\w\- ]+/g, '').trim().replace(/\s+/g, '-').slice(0, 40) + '-' + d.getFullYear() + K.pad(d.getMonth() + 1) + K.pad(d.getDate()) + '-' + K.pad(d.getHours()) + K.pad(d.getMinutes()) + '.webm';
				var a = el('a', { href: URL.createObjectURL(new Blob(chunks, { type: 'video/webm' })), download: name }); document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
				K.toast('Enregistrement téléchargé : ' + name);
			};
			mr.start(2000); rec = { mr: mr }; refreshButtons();
		}
		function stopRec() { if (!rec) { return; } try { rec.mr.stop(); } catch (e) { /* */ } rec = null; hostAct('rec_stop'); refreshButtons(); }

		/* ======================= Jitsi Meet ======================= */
		function openJitsi() {
			var j = J.jitsi;
			if (!j) { return post('/poll', {}).then(function () { return K.api('POST', 'rooms/' + U + '/join', { session: S.session }, null, token); }).then(function (r) { J.jitsi = r.jitsi; if (J.jitsi) { openJitsi(); } else { exit('error', 'Jitsi n\'est pas disponible.'); } }); }
			if (jitsi) { return; }
			ui.stage.parentNode.classList.add('is-jitsi'); bar.hidden = true; top.hidden = true;
			var box = el('div', { class: 'mcv-jitsi' }); K.clear(ui.stage).appendChild(box);
			var sc = el('script', { src: 'https://' + j.domain + '/external_api.js' });
			sc.onload = function () {
				try {
					jitsi = new window.JitsiMeetExternalAPI(j.domain, { roomName: j.room, jwt: j.jwt, parentNode: box, width: '100%', height: '100%', userInfo: { displayName: j.name, email: j.email },
						configOverwrite: { subject: j.subject, startWithAudioMuted: !!j.mute, startWithVideoMuted: !!j.video_off, prejoinConfig: { enabled: false }, disableDeepLinking: true, defaultLanguage: 'fr' },
						interfaceConfigOverwrite: { MOBILE_APP_PROMO: false } });
					jitsi.addListener('readyToClose', function () { leave(); });
					jitsi.addListener('videoConferenceLeft', function () { leave(); });
				} catch (e) { exit('error', 'Impossible d\'ouvrir Jitsi : ' + e.message); }
			};
			sc.onerror = function () { exit('error', 'Le serveur Jitsi ' + j.domain + ' est injoignable.'); };
			document.head.appendChild(sc);
		}

		/* ======================= Départ ======================= */
		function leave() { if (S.closed) { return; } post('/leave').catch(function () { /* */ }).then(function () { exit('left'); }); }

		function exit(reason, msg) {
			if (S.closed) { return; }
			S.closed = true;
			clearTimeout(pollT); clearInterval(anT); anT = 0; timers.forEach(clearInterval);
			if (rec) { try { rec.mr.stop(); } catch (e) { /* */ } }
			if (recog) { S.cc = false; try { recog.stop(); } catch (e) { /* */ } }
			if (jitsi) { try { jitsi.dispose(); } catch (e) { /* */ } }
			Object.keys(S.peers).forEach(dropPeer);
			Object.keys(an).forEach(unwatch);
			[L.mic, L.cam, L.scr, L.scrAudio].forEach(function (t) { if (t) { try { t.stop(); } catch (e) { /* */ } } });
			if (L.scrS) { L.scrS.getTracks().forEach(function (t) { t.stop(); }); }
			document.removeEventListener('keydown', onKey); window.removeEventListener('pagehide', onHide); window.removeEventListener('resize', placeBelowMenu); document.removeEventListener('scroll', placeBelowMenu);
			document.body.classList.remove('mcv-incall'); root.classList.remove('is-call', 'has-panel');
			closePopups();
			try { if (document.fullscreenElement) { document.exitFullscreen(); } } catch (e) { /* */ }
			K.clear(root);
			if (ac) { try { ac.close(); } catch (e) { /* */ } }
			if (o.onExit) { o.onExit(reason, msg); }
		}
		function onHide() { if (!S.closed) { K.beacon('rooms/' + U + '/leave', { session: S.session }, token); } }
		window.addEventListener('pagehide', onHide);

		function onKey(e) {
			var t = e.target, tag = t && t.tagName;
			if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || e.ctrlKey || e.metaKey || e.altKey) { return; }
			var k = e.key.toLowerCase();
			if (k === 'm') { toggleMic(); } else if (k === 'v') { toggleCam(); } else if (k === 's' && B.share) { toggleShare(); } else if (k === 'h') { setSt({ h: !S.st.h }); }
			else if (k === 'c') { openPanel('chat'); } else if (k === 'p') { openPanel('people'); } else if (k === 'f') { fullscreen(); } else if (k === 'escape') { closePopups(); }
		}
		document.addEventListener('keydown', onKey);

		/* ======================= Démarrage ======================= */
		timers.push(setInterval(function () {
			var s = Math.floor((Date.now() - S.t0) / 1000), h = Math.floor(s / 3600), m = Math.floor(s / 60) % 60;
			ui.timer.textContent = (h ? h + ':' : '') + K.pad(m) + ':' + K.pad(s % 60);
		}, 1000));
		timers.push(setInterval(function () {
			var p = null; Object.keys(S.peers).forEach(function (k) { if (!p && S.peers[k].cs === 'connected') { p = S.peers[k]; } });
			if (!p) { return; }
			p.pc.getStats().then(function (rep) {
				var rtt = 0, lost = 0, recv = 0;
				rep.forEach(function (r) {
					if (r.type === 'candidate-pair' && (r.nominated || r.selected) && r.currentRoundTripTime) { rtt = r.currentRoundTripTime * 1000; }
					if (r.type === 'inbound-rtp' && r.kind === 'video') { lost += r.packetsLost || 0; recv += r.packetsReceived || 0; }
				});
				var loss = recv ? lost * 100 / (lost + recv) : 0, q = rtt > 400 || loss > 6 ? 1 : rtt > 150 || loss > 2 ? 2 : 3;
				ui.q.className = 'mcv-tb-q q' + q; ui.q.title = 'Connexion ' + (q === 3 ? 'bonne' : q === 2 ? 'moyenne' : 'faible') + (rtt ? ' · ' + Math.round(rtt) + ' ms' : '');
			}).catch(function () { /* */ });
		}, 4000));

		/* piste caméra déjà arrêtée (aperçu fermé, périphérique repris) : on la redemande avant d'afficher */
		if (L.cam && L.cam.readyState === 'ended' && o.st0 && o.st0.v) {
			K.getMedia('video', P().cam).then(function (t) { L.cam = t; S.st.v = true; attachAll(); queueRender(); setSt({ v: true }); }).catch(function () { L.cam = null; S.st.v = false; queueRender(); });
		}
		if (L.mic) { L.mic.enabled = !!(o.st0 && o.st0.a); watchLocal(); }
		S.st.a = !!(L.mic && o.st0 && o.st0.a); S.st.v = !!(L.cam && o.st0 && o.st0.v);
		if (!S.st.v && L.cam && L.cam.readyState !== 'ended') { L.cam.stop(); L.cam = null; }
		else if (!S.st.v && L.cam) { L.cam = null; }
		refreshButtons(); render();
		if (S.status === 'waiting') { showWaiting(true); } else { S.admitted = true; if (S.engine === 'jitsi') { openJitsi(); } else { K.beep(520, 0.12); } }
		post('/state', { st: S.st }).catch(function () { /* */ });
		poll();

		return { leave: leave, exit: exit, state: S };
	};
})();
