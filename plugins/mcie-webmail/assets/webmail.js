(function () {
  'use strict';
  var root = document.getElementById('mwm-app');
  if (!root || !window.MWM) return;
  var S = { me: null, box: 0, folders: [], quota: null, folder: 'INBOX', page: 1, q: '', filter: 'all', rows: [], total: 0, per: 30, sel: {}, cur: null, curFolder: '', timer: null };

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function h(tag, attrs, kids) {
    var e = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === 'class') e.className = attrs[k];
      else if (k === 'text') e.textContent = attrs[k];
      else if (k.slice(0, 2) === 'on') e.addEventListener(k.slice(2), attrs[k]);
      else if (attrs[k] !== false && attrs[k] != null) e.setAttribute(k, attrs[k]);
    });
    (kids || []).forEach(function (c) { if (c != null) e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return e;
  }
  function toast(m, bad) { var t = h('div', { class: 'mwm-toast mwm', text: m }); if (bad) t.style.background = '#b42318'; document.body.appendChild(t); setTimeout(function () { t.remove(); }, 3500); }
  function fmtDate(ts) {
    if (!ts) return ''; var d = new Date(ts * 1000), n = new Date();
    if (d.toDateString() === n.toDateString()) return d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
    if (d.getFullYear() === n.getFullYear()) return d.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' });
    return d.toLocaleDateString('fr-FR');
  }
  function fmtSize(b) { return b > 1048576 ? (b / 1048576).toFixed(1) + ' Mo' : Math.max(1, Math.round(b / 1024)) + ' Ko'; }

  function api(path, o) {
    o = o || {};
    var url = MWM.root + path, init = { method: o.method || 'GET', headers: { 'X-WP-Nonce': MWM.nonce }, credentials: 'same-origin' };
    if (o.form) { init.body = o.form; init.method = 'POST'; }
    else if (o.body) { init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(o.body); init.method = 'POST'; }
    if (o.params) url += (url.indexOf('?') < 0 ? '?' : '&') + Object.keys(o.params).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(o.params[k]); }).join('&');
    return fetch(url, init).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (!r.ok) { var e = new Error(j.message || 'Erreur ' + r.status); e.code = j.code; e.status = r.status; throw e; }
        return j;
      });
    }).catch(function (e) {
      /* 1.3.6 : un refus de /login s'affiche dans la fenêtre ouverte (avant : nouvelle fenêtre identique, erreur jamais visible) */
      if (e.code === 'need_password' && path !== '/login') return askPassword().then(function () { return api(path, o); });
      throw e;
    });
  }
  function box() { return S.me.boxes.filter(function (b) { return b.id === S.box; })[0]; }

  /* ----------------------------- modales ----------------------------- */
  function modal(title, body, buttons, cls) {
    var back = h('div', { class: 'mwm-modal mwm' });
    var dlg = h('div', { class: 'mwm-dlg ' + (cls || ''), role: 'dialog', 'aria-modal': 'true', 'aria-label': title });
    var close = function () { back.remove(); };
    dlg.appendChild(h('header', {}, [h('span', { text: title }), h('button', { class: 'mwm-btn sm', type: 'button', onclick: function () { if (dlg._onclose) dlg._onclose(close); else close(); }, 'aria-label': 'Fermer', text: '✕' })]));
    var inn = h('div', { class: 'in' }, [].concat(body)); dlg.appendChild(inn);
    var ft = h('footer'); (buttons || []).forEach(function (b) { ft.appendChild(h('button', { class: 'mwm-btn ' + (b.cls || ''), type: 'button', text: b.text, onclick: function () { b.fn(close, dlg); } })); });
    if (buttons && buttons.length) dlg.appendChild(ft);
    back.appendChild(dlg); document.body.appendChild(back);
    return { close: close, dlg: dlg, el: inn };
  }
  function askPassword() {
    return new Promise(function (res, rej) {
      var b = box() || S.me.boxes[0];
      var inp = h('input', { type: 'password', autocomplete: 'current-password', placeholder: 'Mot de passe' });
      var err = h('div', { class: 'mwm-err' });
      var go = function (close) {
        if (!inp.value) { err.textContent = 'Saisissez le mot de passe.'; return; }
        err.textContent = 'Vérification…';
        api('/login', { body: { box: b.id, password: inp.value } }).then(function () { b.need_password = 0; close(); res(); }).catch(function (e) { err.textContent = e.message; inp.select(); });
      };
      var m = modal('Mot de passe de ' + b.email, [h('p', { text: 'Saisissez le mot de passe de cette boîte (celui de votre compte Synology / LDAP). Il est conservé chiffré sur le serveur pour la durée de la session.' }), inp, err, h('p', { class: 'mwm-meta', style: 'margin-top:8px' }, [h('a', { href: MWM.lost || '/mot-de-passe-oublie/', target: '_blank', rel: 'noopener', text: 'Mot de passe oublié ? Réinitialiser le mot de passe' })])], [{ text: 'Annuler', fn: function (c) { c(); rej(new Error('annulé')); } }, { text: 'Ouvrir la boîte', cls: 'pri', fn: go }], 'sm');
      inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') go(m.close); });
      setTimeout(function () { inp.focus(); }, 30);
    });
  }

  /* ----------------------------- dossiers ----------------------------- */
  var ICON = {
    inbox: '<path d="M3 13l3-8h12l3 8v6H3z"/><path d="M3 13h5l1 3h6l1-3h5"/>', sent: '<path d="M21 3L10 14"/><path d="M21 3l-7 18-4-7-7-4z"/>', drafts: '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
    trash: '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>', junk: '<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/>', archive: '<rect x="3" y="4" width="18" height="4"/><path d="M5 8v12h14V8M10 12h4"/>', '': '<path d="M3 6h7l2 2h9v11H3z"/>'
  };
  var LBL = { inbox: 'Boîte de réception', sent: 'Envoyés', drafts: 'Brouillons', trash: 'Corbeille', junk: 'Indésirables', archive: 'Archives' };
  function loadFolders() {
    return api('/folders', { params: { box: S.box } }).then(function (r) { S.folders = r.folders; S.quota = r.quota; renderSide(); }).catch(function (e) {
      renderSide();
      if (e.code === 'need_password' && !S.askingPw) { S.askingPw = 1; var b = box(); if (b) b.need_password = 1; return askPassword().then(function () { S.askingPw = 0; return loadFolders().then(function () { loadList(); }); }).catch(function () { S.askingPw = 0; var rw = root.querySelector('.mwm-rows'); if (rw) rw.innerHTML = '<div class="mwm-empty">Mot de passe requis pour ouvrir la boîte.</div>'; }); }
      toast(e.message, 1);
    });
  }
  function folderBy(role) { var f = S.folders.filter(function (x) { return x.role === role; })[0]; return f ? f.name : ''; }
  function renderSide() {
    var side = root.querySelector('.mwm-side'); if (!side) return; side.innerHTML = '';
    side.appendChild(h('button', { class: 'mwm-btn pri', type: 'button', text: '✎ Nouveau message', onclick: function () { compose({}); } }));
    side.appendChild(h('p', { class: 'mwm-meta', text: 'Votre adresse @' + (S.me.domain || 'inframcie.fr') + ' a été créée avec votre compte : aucune boîte externe à configurer.' }));
    if (S.me.boxes.length > 1) {
      var sel = h('select', { class: 'mwm-box-sel', 'aria-label': 'Boîte', onchange: function () { S.box = +this.value; S.folder = 'INBOX'; S.page = 1; S.cur = null; boot2(); } });
      S.me.boxes.forEach(function (b) { sel.appendChild(h('option', { value: b.id, text: b.email, selected: b.id === S.box ? 'selected' : false })); });
      side.appendChild(sel);
    } else side.appendChild(h('div', { class: 'mwm-quota', text: box().email }));
    var wrap = h('div', { class: 'mwm-folders' });
    S.folders.forEach(function (f) {
      var label = LBL[f.role] || f.name;
      var b = h('button', { class: 'mwm-f' + (f.name === S.folder ? ' on' : ''), type: 'button', onclick: function () { S.folder = f.name; S.page = 1; S.cur = null; S.sel = {}; renderRead(); loadList(); renderSide(); root.querySelector('.mwm-shell').classList.remove('reading'); } });
      b.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true">' + (ICON[f.role] || ICON['']) + '</svg><span>' + esc(label) + '</span>' + (f.unseen && f.role !== 'trash' ? '<span class="n">' + f.unseen + '</span>' : '');
      wrap.appendChild(b);
    });
    side.appendChild(wrap);
    var row = h('div', { class: 'mwm-acts' }, [
      h('button', { class: 'mwm-btn sm', type: 'button', text: '＋ Dossier', onclick: newFolder }),
      h('button', { class: 'mwm-btn sm', type: 'button', text: 'Gérer', onclick: manageFolders }),
      h('button', { class: 'mwm-btn sm', type: 'button', text: 'Réglages', onclick: settings })
    ]);
    side.appendChild(row);
    if (S.me.is_admin) side.appendChild(h('a', { class: 'mwm-btn sm', href: S.me.admin_url, text: 'Administration' }));
    if (S.quota && S.quota.limit_kb) {
      var pc = Math.min(100, Math.round(S.quota.used_kb * 100 / S.quota.limit_kb));
      side.appendChild(h('div', { class: 'mwm-quota' }, ['Espace : ' + fmtSize(S.quota.used_kb * 1024) + ' / ' + fmtSize(S.quota.limit_kb * 1024), h('div', { class: 'mwm-bar' }, [h('i', { style: 'width:' + pc + '%' })])]));
    }
  }
  /* ---------------- adresses personnelles (hébergeurs externes) ---------------- */
  function extManage(after) {
    api('/ext').then(function (x) {
      if (!x.enabled) { toast('Les adresses personnelles sont désactivées par l\'administrateur.', 1); return; }
      var list = h('div'); var m;
      function draw() {
        list.innerHTML = '';
        if (!x.mine.length) list.appendChild(h('p', { class: 'mwm-meta', text: 'Aucune adresse personnelle ajoutée.' }));
        x.mine.forEach(function (r) {
          list.appendChild(h('div', { class: 'mwm-fld' }, [h('label', { text: r.label }), h('div', { class: 'mwm-acts' }, [h('b', { text: r.email }),
            h('button', { class: 'mwm-btn sm dng', type: 'button', text: 'Retirer', onclick: function () {
              if (!confirm('Retirer ' + r.email + ' de la messagerie ? Les messages restent chez votre hébergeur.')) return;
              api('/ext/delete', { body: { id: r.id } }).then(function () { x.mine = x.mine.filter(function (y) { return y.id !== r.id; }); S.me.boxes = S.me.boxes.filter(function (b) { return b.id !== r.id; }); if (S.box === r.id && S.me.boxes.length) { S.box = S.me.boxes[0].id; boot2(); } draw(); renderSide && S.me.boxes.length && renderSide(); toast('Adresse retirée'); }).catch(function (e) { toast(e.message, 1); });
            } })])]));
        });
      }
      draw();
      var sel = h('select', {}, [h('option', { value: '', text: '— Choisissez votre hébergeur —' })].concat(x.providers.map(function (p) { return h('option', { value: p.key, text: p.label }); })));
      var em = h('input', { type: 'email', placeholder: 'prenom.nom@exemple.fr', autocomplete: 'off' });
      var pw = h('input', { type: 'password', placeholder: 'Mot de passe ou mot de passe d\'application', autocomplete: 'new-password' });
      var nm = h('input', { type: 'text', placeholder: 'Nom affiché à l\'envoi (facultatif)' });
      var note = h('p', { class: 'mwm-meta' });
      var oaKind = function () { var p = x.providers.filter(function (y) { return y.key === sel.value; })[0]; return p && p.oauth ? p.oauth : ''; };
      var oaName = function (k) { return k === 'google' ? 'Google' : 'Microsoft'; };
      /* hébergeur déduit du domaine de l'adresse saisie (gmail.com -> Gmail, outlook.fr -> Outlook…) */
      var detect = function () {
        var d = (em.value.split('@')[1] || '').trim().toLowerCase();
        var k = x.domains && x.domains[d];
        if (k && sel.value !== k) { sel.value = k; sel.dispatchEvent(new Event('change')); }
      };
      var updFoot = function () { var fb = m && m.dlg.querySelector('footer .pri'); var k = oaKind(); if (fb) fb.textContent = k ? 'Continuer avec ' + oaName(k) : 'Ajouter et vérifier'; };
      var onMsg = function (ev) {
        if (ev.origin !== location.origin || !ev.data || !ev.data.mwm_oauth) return;
        window.removeEventListener('message', onMsg);
        if (ev.data.mwm_oauth !== 'ok') { fail(ev.data.msg || 'Connexion refusée'); return; }
        toast('Adresse ' + ev.data.msg + ' connectée');
        var id = ev.data.id;
        api('/me').then(function (me) { S.me = me; if (m) m.close(); if (after) after(id); else { S.box = id; S.folder = 'INBOX'; boot2(); } });
      };
      /* connexion chez l'hébergeur : fenêtre (pop-up) de connexion Google / Microsoft sur l'adresse validée ; si le navigateur bloque la fenêtre, la page entière y est redirigée */
      var oauthGo = function (btn) {
        var e = em.value.trim();
        if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(e)) { fail('Saisissez votre adresse mail.'); return; }
        var ret = location.href.split('#')[0].replace(/([?&])mwm_(oauth|msg)=[^&]*/g, '$1').replace(/[?&]$/, '');
        var w = null;
        try { w = window.open('', 'mwm_oauth', 'width=520,height=700,menubar=no,toolbar=no'); } catch (z) { w = null; }
        if (w) { try { w.document.write('<p style="font:15px system-ui,sans-serif;padding:24px">Ouverture de la page de connexion…</p>'); } catch (z) {} }
        err.textContent = ''; if (btn) btn.disabled = true;
        api('/oauth/start', { body: { provider: sel.value, ret: ret, name: nm.value, email: e, popup: w ? 1 : 0, fresh: freshCb.checked ? 1 : 0 } }).then(function (r) {
          if (w && !w.closed) {
            window.removeEventListener('message', onMsg); window.addEventListener('message', onMsg);
            try { w.focus(); } catch (z) {}
            if (r.logout) { // déconnexion des comptes déjà ouverts chez l'hébergeur, puis page de connexion
              w.location.href = r.logout;
              setTimeout(function () { if (!w.closed) w.location.href = r.url; }, 2500);
            } else w.location.href = r.url;
            note.textContent = 'Connectez-vous dans la fenêtre ' + oaName(oaKind()) + ' qui vient de s\'ouvrir avec ' + e + ', puis autorisez l\'accès à la messagerie.';
            if (btn) btn.disabled = false;
          } else location.href = r.url;
        }).catch(function (e2) { if (w) w.close(); if (btn) btn.disabled = false; fail(e2.message); });
      };
      var oaBtn = h('button', { class: 'mwm-btn pri', type: 'button', style: 'display:none', onclick: function () { oauthGo(this); } });
      var freshCb = h('input', { type: 'checkbox', checked: 'checked' });
      var freshLbl = h('label', { class: 'mwm-meta', style: 'display:none' }, [freshCb, ' Me déconnecter d\'abord des comptes Google / Microsoft ouverts dans ce navigateur (pour connecter une autre adresse)']);
      em.addEventListener('change', detect);
      em.addEventListener('keydown', function (ev) { if (ev.key !== 'Enter') return; ev.preventDefault(); detect(); if (oaKind()) oauthGo(null); else if (sel.value) pw.focus(); else sel.focus(); });
      var appBtn = h('button', { class: 'mwm-btn sm', type: 'button', style: 'display:none', text: '↗ Ouvrir la page de l\'hébergeur (mot de passe d\'application)', onclick: function () { if (this.dataset.url) window.open(this.dataset.url, '_blank', 'noopener'); } });
      var adv = h('div', { style: 'display:none' });
      var iH = h('input', { type: 'text', placeholder: 'Serveur IMAP (ex. imap.exemple.fr)' }), iP = h('input', { type: 'number', value: 993 }), iE = h('select', {}, ['ssl', 'tls', 'none'].map(function (v) { return h('option', { value: v, text: v === 'ssl' ? 'SSL/TLS' : (v === 'tls' ? 'STARTTLS' : 'Aucun') }); }));
      var sH = h('input', { type: 'text', placeholder: 'Serveur SMTP (ex. smtp.exemple.fr)' }), sP = h('input', { type: 'number', value: 465 }), sE = h('select', {}, ['ssl', 'tls', 'none'].map(function (v) { return h('option', { value: v, text: v === 'ssl' ? 'SSL/TLS' : (v === 'tls' ? 'STARTTLS' : 'Aucun') }); }));
      var us = h('input', { type: 'text', placeholder: 'Identifiant (laisser vide : l\'adresse complète)' });
      adv.appendChild(h('div', {}, [h('label', { text: 'IMAP (réception)' }), h('div', { class: 'mwm-acts' }, [iH, iP, iE]), h('label', { text: 'SMTP (envoi)' }), h('div', { class: 'mwm-acts' }, [sH, sP, sE])]));
      var err = h('div', { class: 'mwm-err' });
      sel.addEventListener('change', function () {
        var p = x.providers.filter(function (y) { return y.key === sel.value; })[0];
        var oa = p && p.oauth;
        oaBtn.style.display = oa ? '' : 'none'; oaBtn.textContent = oa ? 'Se connecter avec ' + oaName(oa) + ' (sans mot de passe)' : '';
        note.textContent = oa ? 'Validez l\'adresse : la page de connexion ' + oaName(oa) + ' s\'ouvre, aucun mot de passe n\'est saisi ici.' : (p ? p.note : '');
        appBtn.style.display = !oa && p && p.app ? '' : 'none'; appBtn.dataset.url = p ? p.app : ''; adv.style.display = sel.value === 'autre' ? '' : 'none';
        pw.style.display = oa ? 'none' : ''; us.style.display = oa ? 'none' : ''; freshLbl.style.display = oa ? '' : 'none'; updFoot();
        if (p && sel.value === 'autre') { iP.value = p.imap[1]; sP.value = p.smtp[1]; }
      });
      var sg = S.me.suggest;
      if (sg && !x.mine.some(function (y) { return y.email === sg.email; })) {
        em.value = sg.email; nm.value = sg.name || '';
        if (sg.provider) { sel.value = sg.provider; sel.dispatchEvent(new Event('change')); note.textContent = 'Adresse de votre compte détectée' + (oaKind() ? '. ' : ' : indiquez seulement son mot de passe. ') + note.textContent; }
      }
      var fail = function (msg) { err.textContent = msg; toast(msg, 1); try { err.scrollIntoView({ block: 'nearest' }); } catch (x) {} };
      var go = function (btn) {
        detect();
        if (!em.value.trim()) { fail('Saisissez votre adresse mail.'); return; }
        if (!sel.value) { fail('Choisissez votre hébergeur.'); return; }
        if (oaKind()) { oauthGo(btn); return; }
        if (!pw.value) { fail('Saisissez le mot de passe (ou le mot de passe d\'application) de cette adresse.'); return; }
        err.textContent = ''; btn.disabled = true; btn.textContent = 'Vérification…';
        api('/ext', { body: { provider: sel.value, email: em.value, password: pw.value, name: nm.value, username: us.value, imap: { host: iH.value, port: +iP.value, enc: iE.value }, smtp: { host: sH.value, port: +sP.value, enc: sE.value } } }).then(function (r) {
          toast('Adresse ' + r.email + ' ajoutée');
          return api('/me').then(function (me) { S.me = me; if (m) m.close(); if (after) after(r.id); else { S.box = r.id; S.folder = 'INBOX'; boot2(); } });
        }).catch(function (e) { fail(e.message); btn.disabled = false; btn.textContent = 'Ajouter et vérifier'; });
      };
      m = modal('Mes adresses mail personnelles', [h('p', { class: 'mwm-meta', text: 'Ajoutez votre adresse personnelle (Gmail, Orange, OVH…) pour la lire et y répondre depuis cette messagerie, liée à votre compte ' + (S.me && S.me.user ? S.me.user.name : '') + '. Le mot de passe est conservé chiffré sur le serveur et n\'est utilisé que pour vous connecter à votre hébergeur. Maximum ' + x.max + ' adresses.' }), list,
        h('h4', { text: 'Ajouter une adresse' }), em, sel, note, freshLbl, oaBtn, appBtn, pw, nm, us, adv, err], [{ text: 'Fermer', fn: function (c) { c(); } }, { text: 'Ajouter et vérifier', cls: 'pri', fn: function (c, dlg) { go(dlg.querySelector('footer .pri')); } }], 'sm');
      updFoot();
    }).catch(function (e) { toast(e.message, 1); });
  }
  function newFolder() {
    var inp = h('input', { type: 'text', placeholder: 'Nom du dossier' });
    modal('Nouveau dossier', [inp], [{ text: 'Annuler', fn: function (c) { c(); } }, { text: 'Créer', cls: 'pri', fn: function (c) { api('/folder', { body: { box: S.box, op: 'create', name: inp.value } }).then(function () { c(); loadFolders(); }).catch(function (e) { toast(e.message, 1); }); } }], 'sm');
    setTimeout(function () { inp.focus(); }, 30);
  }
  function manageFolders() {
    var list = h('div'); var m;
    S.folders.filter(function (f) { return f.role === '' ; }).forEach(function (f) {
      list.appendChild(h('div', { class: 'mwm-fld' }, [h('label', { text: f.total + ' msg' }), h('div', { class: 'mwm-acts' }, [h('b', { text: f.name }),
        h('button', { class: 'mwm-btn sm', type: 'button', text: 'Renommer', onclick: function () { var n = prompt('Nouveau nom', f.name); if (n && n !== f.name) api('/folder', { body: { box: S.box, op: 'rename', name: f.name, new: n } }).then(function () { m.close(); loadFolders(); }).catch(function (e) { toast(e.message, 1); }); } }),
        h('button', { class: 'mwm-btn sm dng', type: 'button', text: 'Supprimer', onclick: function () { if (confirm('Supprimer le dossier « ' + f.name + ' » et tous ses messages ?')) api('/folder', { body: { box: S.box, op: 'delete', name: f.name } }).then(function () { if (S.folder === f.name) { S.folder = 'INBOX'; loadList(); } m.close(); loadFolders(); }).catch(function (e) { toast(e.message, 1); }); } })])]));
    });
    if (!list.firstChild) list.appendChild(h('p', { class: 'mwm-empty', text: 'Aucun dossier personnel.' }));
    var tr = S.folders.filter(function (f) { return f.role === 'trash' || f.role === 'junk'; });
    tr.forEach(function (f) { list.appendChild(h('div', { class: 'mwm-fld' }, [h('label', { text: LBL[f.role] }), h('button', { class: 'mwm-btn sm dng', type: 'button', text: 'Vider (' + f.total + ')', onclick: function () { if (confirm('Vider définitivement « ' + LBL[f.role] + ' » ?')) api('/flags', { body: { box: S.box, folder: f.name, op: 'empty', uids: [1] } }).then(function () { m.close(); loadFolders(); if (S.folder === f.name) loadList(); }).catch(function (e) { toast(e.message, 1); }); } })])); });
    m = modal('Dossiers', [list], [{ text: 'Fermer', fn: function (c) { c(); } }], 'sm');
  }

  /* ------------------------------ liste ------------------------------ */
  function loadList() {
    var rows = root.querySelector('.mwm-rows'); if (!rows) return;
    rows.innerHTML = '<div class="mwm-empty">Chargement…</div>';
    api('/messages', { params: { box: S.box, folder: S.folder, page: S.page, q: S.q, filter: S.filter, per: S.me.prefs.per_page } }).then(function (r) {
      S.rows = r.rows; S.total = r.total; S.per = r.per; renderList();
    }).catch(function (e) { rows.innerHTML = ''; rows.appendChild(h('div', { class: 'mwm-empty mwm-err', text: e.message })); });
  }
  function selUids() { return Object.keys(S.sel).filter(function (k) { return S.sel[k]; }).map(Number); }
  function renderList() {
    var rows = root.querySelector('.mwm-rows'); rows.innerHTML = '';
    var isSent = /sent|envoy/i.test(S.folder) || (S.folders.filter(function (f) { return f.name === S.folder; })[0] || {}).role === 'sent';
    if (!S.rows.length) rows.appendChild(h('div', { class: 'mwm-empty', text: S.q ? 'Aucun résultat.' : 'Aucun message.' }));
    S.rows.forEach(function (m) {
      var star = h('button', { class: 'mwm-star' + (m.flagged ? ' on' : ''), type: 'button', title: 'Marquer', text: m.flagged ? '★' : '☆', onclick: function (e) { e.stopPropagation(); act(m.flagged ? 'unflag' : 'flag', [m.uid]); } });
      var cb = h('input', { type: 'checkbox', 'aria-label': 'Sélectionner', onclick: function (e) { e.stopPropagation(); S.sel[m.uid] = this.checked; updateBulk(); } });
      cb.checked = !!S.sel[m.uid];
      var r = h('div', { class: 'mwm-row' + (m.unread ? ' unread' : '') + (S.cur && S.cur.uid === m.uid ? ' on' : ''), onclick: function () { openMsg(m.uid); } }, [cb, star, h('span', { class: 'fr', text: (isSent ? 'À : ' + m.to : m.from) || '(inconnu)' }), h('span', { class: 'dt', text: (m.att ? '📎 ' : '') + fmtDate(m.date) }), h('span', { class: 'su', text: m.subject || '(sans objet)' })]);
      rows.appendChild(r);
    });
    var pages = Math.max(1, Math.ceil(S.total / S.per));
    var pg = root.querySelector('.mwm-pager'); pg.innerHTML = '';
    pg.appendChild(h('span', { text: S.total + ' message' + (S.total > 1 ? 's' : '') }));
    pg.appendChild(h('span', {}, [h('button', { class: 'mwm-btn sm', type: 'button', text: '‹', disabled: S.page <= 1 ? 'disabled' : false, onclick: function () { S.page--; loadList(); } }), ' ' + S.page + ' / ' + pages + ' ', h('button', { class: 'mwm-btn sm', type: 'button', text: '›', disabled: S.page >= pages ? 'disabled' : false, onclick: function () { S.page++; loadList(); } })]));
    updateBulk();
  }
  function updateBulk() { var n = selUids().length; var b = root.querySelector('.mwm-bulk'); if (b) b.style.display = n ? 'flex' : 'none'; var c = root.querySelector('.mwm-bulkn'); if (c) c.textContent = n + ' sélectionné' + (n > 1 ? 's' : ''); }
  function act(op, uids, target, done) {
    if (!uids.length) return;
    api('/flags', { body: { box: S.box, folder: S.folder, op: op, uids: uids, target: target || '' } }).then(function () {
      S.sel = {};
      if (['delete', 'move', 'spam', 'archive'].indexOf(op) >= 0 && S.cur && uids.indexOf(S.cur.uid) >= 0) { S.cur = null; renderRead(); root.querySelector('.mwm-shell').classList.remove('reading'); }
      if (done) done(); loadList(); loadFolders();
    }).catch(function (e) { toast(e.message, 1); });
  }
  function moveMenu(anchor, uids) {
    var old = document.querySelector('.mwm-menu'); if (old) { old.remove(); return; }
    var menu = h('div', { class: 'mwm-menu mwm' });
    S.folders.filter(function (f) { return f.name !== S.folder; }).forEach(function (f) { menu.appendChild(h('button', { type: 'button', text: LBL[f.role] || f.name, onclick: function () { menu.remove(); act('move', uids, f.name); } })); });
    var r = anchor.getBoundingClientRect(); menu.style.position = 'fixed'; menu.style.top = (r.bottom + 4) + 'px'; menu.style.left = Math.min(r.left, window.innerWidth - 200) + 'px';
    document.body.appendChild(menu);
    setTimeout(function () { document.addEventListener('click', function f() { menu.remove(); document.removeEventListener('click', f); }); }, 0);
  }

  /* ----------------------------- lecture ----------------------------- */
  function openMsg(uid, images) {
    root.querySelector('.mwm-shell').classList.add('reading');
    var body = root.querySelector('.mwm-read'); body.innerHTML = '<div class="mwm-empty">Chargement…</div>';
    api('/message', { params: { box: S.box, folder: S.folder, uid: uid, images: images ? 1 : 0 } }).then(function (m) {
      S.cur = m; var row = S.rows.filter(function (x) { return x.uid === uid; })[0]; if (row && row.unread) { row.unread = false; renderList(); loadFolders(); }
      renderRead();
    }).catch(function (e) { body.innerHTML = ''; body.appendChild(h('div', { class: 'mwm-empty mwm-err', text: e.message })); });
  }
  function addrs(l) { return (l || []).map(function (a) { return a.name ? a.name + ' <' + a.email + '>' : a.email; }).join(', '); }
  function renderRead() {
    var p = root.querySelector('.mwm-read'); p.innerHTML = '';
    var m = S.cur;
    if (!m) { p.appendChild(h('div', { class: 'mwm-empty', text: 'Sélectionnez un message pour le lire.' })); return; }
    var isDraft = (S.folders.filter(function (f) { return f.name === S.folder; })[0] || {}).role === 'drafts';
    var acts = h('div', { class: 'mwm-acts' }, [
      h('button', { class: 'mwm-btn mwm-back', type: 'button', text: '← Retour', onclick: function () { root.querySelector('.mwm-shell').classList.remove('reading'); } }),
      isDraft ? h('button', { class: 'mwm-btn pri', type: 'button', text: 'Modifier', onclick: function () { compose({ draft: m }); } }) : h('button', { class: 'mwm-btn pri', type: 'button', text: 'Répondre', onclick: function () { compose({ reply: m }); } }),
      isDraft ? null : h('button', { class: 'mwm-btn', type: 'button', text: 'Répondre à tous', onclick: function () { compose({ reply: m, all: true }); } }),
      h('button', { class: 'mwm-btn', type: 'button', text: 'Transférer', onclick: function () { compose({ forward: m }); } }),
      h('button', { class: 'mwm-btn', type: 'button', text: 'Non lu', onclick: function () { act('unseen', [m.uid]); } }),
      h('button', { class: 'mwm-btn', type: 'button', text: 'Déplacer', onclick: function (e) { e.stopPropagation(); moveMenu(this, [m.uid]); } }),
      h('button', { class: 'mwm-btn', type: 'button', text: 'Spam', onclick: function () { act('spam', [m.uid]); } }),
      h('button', { class: 'mwm-btn dng', type: 'button', text: 'Supprimer', onclick: function () { act('delete', [m.uid]); } })
    ]);
    p.appendChild(h('div', { class: 'mwm-readhead' }, [acts, h('h2', { text: m.subject || '(sans objet)' }),
      h('div', { class: 'mwm-meta' }, [h('b', { text: addrs(m.from) }), ' — ' + new Date(m.date * 1000).toLocaleString('fr-FR')]),
      h('div', { class: 'mwm-meta', text: 'À : ' + addrs(m.to) + (m.cc && m.cc.length ? ' · Cc : ' + addrs(m.cc) : '') })]));
    if (m.blocked > 0) p.appendChild(h('div', { class: 'mwm-note' }, [h('span', { text: 'Les images distantes sont bloquées pour protéger votre vie privée.' }), h('button', { class: 'mwm-btn sm', type: 'button', text: 'Afficher les images', onclick: function () { openMsg(m.uid, true); } })]));
    var fr = h('iframe', { sandbox: 'allow-popups allow-popups-to-escape-sandbox', referrerpolicy: 'no-referrer', title: 'Contenu du message' });
    fr.srcdoc = '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src data: https: http:; style-src \'unsafe-inline\'"><base target="_blank"><style>body{font:14px/1.5 system-ui,sans-serif;margin:14px;color:#111;word-wrap:break-word}img{max-width:100%;height:auto}blockquote{border-left:3px solid #ccc;margin:8px 0;padding-left:10px;color:#555}pre{white-space:pre-wrap}</style></head><body>' + m.html + '</body></html>';
    p.appendChild(h('div', { class: 'mwm-body' }, [fr]));
    if (m.attachments.length) {
      var at = h('div', { class: 'mwm-att' });
      m.attachments.forEach(function (a) {
        var u = MWM.root + '/attachment?box=' + S.box + '&folder=' + encodeURIComponent(S.folder) + '&uid=' + m.uid + '&part=' + encodeURIComponent(a.id) + '&_wpnonce=' + MWM.nonce;
        var prev = /^image\/(png|jpe?g|gif|webp)$|^application\/pdf$/.test(a.type);
        at.appendChild(h('a', { class: 'mwm-chip', href: u + (prev ? '&inline=1' : ''), target: prev ? '_blank' : false, rel: 'noopener', download: prev ? false : a.name, text: '📎 ' + a.name + ' (' + fmtSize(a.size) + ')' }));
      });
      p.appendChild(at);
    }
  }

  /* ---------------------------- rédaction ---------------------------- */
  function parseList(s) { return String(s || '').split(/[,;]+/).map(function (x) { return x.trim(); }).filter(Boolean); }
  function quote(m, forward) {
    var d = new Date(m.date * 1000).toLocaleString('fr-FR');
    var head = forward ? '<br><br>---------- Message transféré ----------<br>De : ' + esc(addrs(m.from)) + '<br>Date : ' + esc(d) + '<br>Objet : ' + esc(m.subject) + '<br>À : ' + esc(addrs(m.to)) + '<br><br>'
      : '<br><br>Le ' + esc(d) + ', ' + esc(addrs(m.from)) + ' a écrit :<br>';
    return head + (forward ? '<div>' + m.html + '</div>' : '<blockquote style="border-left:3px solid #ccc;margin:0;padding-left:10px">' + m.html + '</blockquote>');
  }
  function compose(o) {
    var b0 = box(), fresh = true, state = { draftUid: 0, draftFolder: '', files: [], fwd: [] };
    var to = '', cc = '', subj = '', html = '', inReply = '', refs = '', replyUid = 0, isFwd = false;
    var sig = S.me.prefs.signature ? '<br><br>-- <br>' + S.me.prefs.signature : '';
    if (o.reply) {
      var r = o.reply, repTo = (r.reply_to && r.reply_to.length ? r.reply_to : r.from);
      to = addrs(repTo); subj = /^(re|réf)\s*:/i.test(r.subject) ? r.subject : 'Re : ' + r.subject; inReply = r.message_id; refs = r.references; replyUid = r.uid;
      if (o.all) { var me = S.me.boxes.map(function (x) { return x.email.toLowerCase(); }); cc = addrs((r.to || []).concat(r.cc || []).filter(function (a) { return me.indexOf(a.email.toLowerCase()) < 0 && !repTo.some(function (t) { return t.email === a.email; }); })); }
      html = sig + quote(r, false);
    } else if (o.forward) {
      var f = o.forward; subj = /^(tr|fwd?)\s*:/i.test(f.subject) ? f.subject : 'Tr : ' + f.subject; html = sig + quote(f, true); isFwd = true; replyUid = f.uid;
      if (f.attachments.length) state.fwd = [{ folder: S.folder, uid: f.uid, parts: f.attachments.map(function (a) { return a.id; }), names: f.attachments.map(function (a) { return a.name; }) }];
    } else if (o.draft) {
      var d = o.draft; to = addrs(d.to); cc = addrs(d.cc); subj = d.subject; html = d.html; state.draftUid = d.uid; state.draftFolder = S.folder;
    } else { to = o.to || ''; html = sig; }
    var iTo = h('input', { type: 'text', value: to, autocomplete: 'off', 'aria-label': 'À' }), iCc = h('input', { type: 'text', value: cc, autocomplete: 'off', 'aria-label': 'Cc' }), iBcc = h('input', { type: 'text', autocomplete: 'off', 'aria-label': 'Cci' });
    var iSub = h('input', { type: 'text', value: subj, 'aria-label': 'Objet' });
    var ed = h('div', { class: 'mwm-ed', contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', 'aria-label': 'Message' }); ed.innerHTML = html;
    var fromSel = h('select', { 'aria-label': 'De' }); S.me.boxes.forEach(function (x) { fromSel.appendChild(h('option', { value: x.id, text: x.email, selected: x.id === S.box ? 'selected' : false })); });
    var fl = h('div', { class: 'mwm-acts' }), err = h('div', { class: 'mwm-err' });
    var fin = h('input', { type: 'file', multiple: 'multiple', style: 'display:none', onchange: function () { Array.prototype.forEach.call(this.files, function (x) { state.files.push(x); }); this.value = ''; drawFiles(); } });
    function drawFiles() {
      fl.innerHTML = '';
      state.fwd.forEach(function (x, i) { x.names.forEach(function (n) { fl.appendChild(h('span', { class: 'mwm-chip' }, ['📎 ' + n + ' (transmis)'])); }); fl.lastChild && 0; });
      state.files.forEach(function (x, i) { fl.appendChild(h('span', { class: 'mwm-chip' }, ['📎 ' + x.name + ' (' + fmtSize(x.size) + ') ', h('button', { class: 'mwm-star', type: 'button', text: '✕', 'aria-label': 'Retirer', onclick: function () { state.files.splice(i, 1); drawFiles(); } })])); });
    }
    drawFiles();
    function cmd(c, v) { ed.focus(); document.execCommand(c, false, v || null); }
    var bar = h('div', { class: 'mwm-edbar' }, [['B', 'bold'], ['I', 'italic'], ['U', 'underline'], ['• Liste', 'insertUnorderedList'], ['1. Liste', 'insertOrderedList'], ['Effacer le style', 'removeFormat']].map(function (x) { return h('button', { class: 'mwm-btn sm', type: 'button', text: x[0], onmousedown: function (e) { e.preventDefault(); cmd(x[1]); } }); }).concat([h('button', { class: 'mwm-btn sm', type: 'button', text: 'Lien', onmousedown: function (e) { e.preventDefault(); var u = prompt('Adresse du lien (https://…)'); if (u && /^(https?:|mailto:)/i.test(u)) cmd('createLink', u); } }), h('button', { class: 'mwm-btn sm', type: 'button', text: '📎 Joindre', onclick: function () { fin.click(); } })]));
    function acField(inp) {
      var wrap = h('div', { class: 'mwm-fld' }); var dd = null, t = null;
      inp.addEventListener('input', function () {
        clearTimeout(t); var last = inp.value.split(/[,;]/).pop().trim();
        if (last.length < 2) { if (dd) { dd.remove(); dd = null; } return; }
        t = setTimeout(function () {
          api('/contacts', { params: { q: last } }).then(function (r) {
            if (dd) dd.remove(); dd = null; if (!r.contacts.length) return;
            dd = h('div', { class: 'mwm-ac' }); r.contacts.forEach(function (c) { dd.appendChild(h('button', { type: 'button', onmousedown: function (e) { e.preventDefault(); var parts = inp.value.split(/[,;]/); parts.pop(); parts.push(c.name ? c.name.replace(/[,<>]/g, '') + ' <' + c.email + '>' : c.email); inp.value = parts.map(function (x) { return x.trim(); }).filter(Boolean).join(', ') + ', '; dd.remove(); dd = null; inp.focus(); } }, [(c.name || c.email) + ' ', h('small', { text: c.name ? c.email + ' · ' + c.src : c.src })])); });
            wrap.appendChild(dd);
          }).catch(function () {});
        }, 220);
      });
      inp.addEventListener('blur', function () { setTimeout(function () { if (dd) { dd.remove(); dd = null; } }, 150); });
      return wrap;
    }
    var rows = [['De', fromSel], ['À', iTo, 1], ['Cc', iCc, 1], ['Cci', iBcc, 1], ['Objet', iSub]].map(function (x) { var w = x[2] ? acField(x[1]) : h('div', { class: 'mwm-fld' }); w.insertBefore(h('label', { text: x[0] }), w.firstChild); w.insertBefore(x[1], w.children[1] || null); return w; });
    function payload() {
      return { box: +fromSel.value, to: parseList(iTo.value), cc: parseList(iCc.value), bcc: parseList(iBcc.value), subject: iSub.value, html: ed.innerHTML, in_reply_to: inReply, references: refs, reply_uid: replyUid, reply_folder: S.folder, forward: isFwd ? 1 : 0, draft_uid: state.draftUid, draft_folder: state.draftFolder, from_name: S.me.prefs.from_name || '', fwd: state.fwd.map(function (x) { return { folder: x.folder, uid: x.uid, parts: x.parts }; }) };
    }
    function send(kind, close, btn) {
      err.textContent = ''; var fd = new FormData(); fd.append('payload', JSON.stringify(payload())); state.files.forEach(function (f) { fd.append('files[]', f); });
      btn.disabled = true; btn.textContent = kind === 'send' ? 'Envoi…' : 'Enregistrement…';
      return api(kind === 'send' ? '/send' : '/draft', { form: fd }).then(function (r) {
        if (kind === 'send') { toast(r && r.note ? r.note : 'Message envoyé'); fresh = false; close(); loadFolders(); if (/sent|envoy|drafts|brouillon/i.test(S.folder)) loadList(); }
        else { state.draftUid = r.uid; state.draftFolder = r.folder; toast('Brouillon enregistré'); fresh = false; loadFolders(); btn.disabled = false; btn.textContent = 'Enregistrer le brouillon'; }
      }).catch(function (e) {
        /* 1.4.5 : erreur serveur après l'envoi (pas une erreur SMTP) : le message est très probablement parti — on ne bloque plus la fenêtre */
        if (kind === 'send' && e.status >= 500 && e.code !== 'smtp') { toast('Message envoyé (vérifiez le dossier Envoyés)'); fresh = false; close(); loadFolders(); return; }
        err.textContent = e.message; btn.disabled = false; btn.textContent = kind === 'send' ? 'Envoyer' : 'Enregistrer le brouillon'; });
    }
    var m;
    var changed = function () { return (iTo.value + iSub.value + ed.textContent).trim().length > (sig ? 4 : 0) && fresh; };
    m = modal(o.draft ? 'Modifier le brouillon' : 'Nouveau message', rows.concat([bar, ed, fl, fin, err]), [
      { text: 'Annuler', fn: function (c) { if (!changed() || confirm('Abandonner ce message ?')) c(); } },
      { text: 'Enregistrer le brouillon', fn: function (c, d) { send('draft', c, d.querySelectorAll('footer button')[1]); } },
      { text: 'Envoyer', cls: 'pri', fn: function (c, d) { send('send', c, d.querySelectorAll('footer button')[2]); } }
    ]);
    m.dlg._onclose = function (c) { if (!changed() || confirm('Abandonner ce message ?')) c(); };
    setTimeout(function () { (o.reply ? ed : iTo).focus(); }, 40);
  }

  /* ----------------------------- réglages ----------------------------- */
  function settings() {
    var p = S.me.prefs;
    var sig = h('div', { class: 'mwm-ed', contenteditable: 'true', style: 'min-height:70px' }); sig.innerHTML = p.signature || '';
    var fn = h('input', { type: 'text', value: p.from_name || '', placeholder: 'Nom affiché à l\'envoi' });
    var pp = h('input', { type: 'number', min: 10, max: 100, value: p.per_page });
    var im = h('input', { type: 'checkbox' }); im.checked = !!+p.images; var mr = h('input', { type: 'checkbox' }); mr.checked = !!+p.mark_read;
    var cl = h('div'), err = h('div', { class: 'mwm-err' });
    function drawContacts() {
      api('/contacts', { params: { q: '' } }).then(function (r) {
        cl.innerHTML = ''; var mine = r.contacts.filter(function (c) { return c.src === 'contact'; });
        if (!mine.length) cl.appendChild(h('p', { class: 'mwm-meta', text: 'Aucun contact enregistré. Les destinataires récents sont proposés automatiquement.' }));
        mine.forEach(function (c) { cl.appendChild(h('div', { class: 'mwm-acts' }, [h('span', { text: (c.name ? c.name + ' — ' : '') + c.email }), h('button', { class: 'mwm-btn sm dng', type: 'button', text: 'Supprimer', onclick: function () { api('/contacts', { body: { op: 'delete', email: c.email } }).then(drawContacts); } })])); });
      });
    }
    var cn = h('input', { type: 'text', placeholder: 'Nom' }), ce = h('input', { type: 'email', placeholder: 'adresse@exemple.fr' });
    var pw = [];
    if (box().auth === 'local') {
      var cur = h('input', { type: 'password', placeholder: 'Mot de passe actuel', autocomplete: 'current-password' }), nw = h('input', { type: 'password', placeholder: 'Nouveau mot de passe (10 caractères min.)', autocomplete: 'new-password' });
      pw = [h('h4', { text: 'Mot de passe de la boîte' }), cur, nw, h('button', { class: 'mwm-btn', type: 'button', text: 'Changer le mot de passe', onclick: function () { api('/password', { body: { box: S.box, current: cur.value, new: nw.value } }).then(function () { toast('Mot de passe modifié'); cur.value = nw.value = ''; }).catch(function (e) { err.textContent = e.message; }); } })];
    } else pw = [h('p', { class: 'mwm-meta', text: 'Cette boîte utilise le mot de passe de votre compte LDAP (modifiable depuis votre profil).' })];
    modal('Réglages de la messagerie', [h('h4', { text: 'Signature' }), sig, h('h4', { text: 'Envoi' }), fn, h('h4', { text: 'Affichage' }),
      h('label', {}, ['Messages par page ', pp]), h('label', {}, [im, ' Toujours afficher les images distantes']), h('label', {}, [mr, ' Marquer comme lu à l\'ouverture']),
      h('h4', { text: 'Contacts' }), cl, h('div', { class: 'mwm-acts' }, [cn, ce, h('button', { class: 'mwm-btn', type: 'button', text: 'Ajouter', onclick: function () { api('/contacts', { body: { op: 'add', name: cn.value, email: ce.value } }).then(function () { cn.value = ce.value = ''; drawContacts(); }).catch(function (e) { err.textContent = e.message; }); } })])
    ].concat(pw, [err]), [{ text: 'Fermer', fn: function (c) { c(); } }, { text: 'Enregistrer', cls: 'pri', fn: function (c) {
      api('/prefs', { body: { signature: sig.innerHTML, from_name: fn.value, per_page: pp.value, images: im.checked ? 1 : 0, mark_read: mr.checked ? 1 : 0 } }).then(function (r) { S.me.prefs = r.prefs; toast('Réglages enregistrés'); c(); loadList(); }).catch(function (e) { err.textContent = e.message; });
    } }]);
    drawContacts();
  }

  /* ------------------------------ démarrage ------------------------------ */
  function shell() {
    root.innerHTML = '';
    var tools = h('div', { class: 'mwm-tools' }, [
      h('input', { type: 'search', placeholder: 'Rechercher (objet, expéditeur, texte)…', 'aria-label': 'Rechercher', value: S.q, onkeydown: function (e) { if (e.key === 'Enter') { S.q = this.value.trim(); S.page = 1; loadList(); } } }),
      (function () { var s = h('select', { 'aria-label': 'Filtre', onchange: function () { S.filter = this.value; S.page = 1; loadList(); } }); [['all', 'Tous'], ['unseen', 'Non lus'], ['flagged', 'Suivis']].forEach(function (x) { s.appendChild(h('option', { value: x[0], text: x[1], selected: S.filter === x[0] ? 'selected' : false })); }); return s; })(),
      h('button', { class: 'mwm-btn sm', type: 'button', text: '↻', title: 'Actualiser', 'aria-label': 'Actualiser', onclick: function () { loadList(); loadFolders(); } })
    ]);
    var bulk = h('div', { class: 'mwm-tools mwm-bulk', style: 'display:none' }, [h('span', { class: 'mwm-bulkn' }),
      h('button', { class: 'mwm-btn sm', type: 'button', text: 'Lu', onclick: function () { act('seen', selUids()); } }), h('button', { class: 'mwm-btn sm', type: 'button', text: 'Non lu', onclick: function () { act('unseen', selUids()); } }),
      h('button', { class: 'mwm-btn sm', type: 'button', text: 'Déplacer', onclick: function (e) { e.stopPropagation(); moveMenu(this, selUids()); } }), h('button', { class: 'mwm-btn sm', type: 'button', text: 'Spam', onclick: function () { act('spam', selUids()); } }),
      h('button', { class: 'mwm-btn sm dng', type: 'button', text: 'Supprimer', onclick: function () { act('delete', selUids()); } }),
      h('button', { class: 'mwm-btn sm', type: 'button', text: 'Tout sélectionner', onclick: function () { S.rows.forEach(function (r) { S.sel[r.uid] = true; }); renderList(); } })]);
    root.appendChild(h('div', { class: 'mwm-shell' }, [h('aside', { class: 'mwm-side' }), h('section', { class: 'mwm-list' }, [tools, bulk, h('div', { class: 'mwm-rows' }), h('div', { class: 'mwm-pager' })]), h('section', { class: 'mwm-read' })]));
    renderRead();
  }
  function boot2() {
    shell(); var b = box(); S.folders = S.folders || []; renderSide();
    var go = function () { loadFolders().then(function () { loadList(); }); };
    if (b.need_password) askPassword().then(go).catch(function () { root.querySelector('.mwm-rows').innerHTML = '<div class="mwm-empty">Mot de passe requis pour ouvrir la boîte.</div>'; renderSide(); }); else go();
  }
  (function () { var q = new URLSearchParams(location.search), o = q.get('mwm_oauth'); if (!o) return; var m = q.get('mwm_msg') || ''; try { m = decodeURIComponent(m); } catch (x) {} setTimeout(function () { toast(o === 'ok' ? 'Adresse ' + m + ' connectée' : m || 'Connexion refusée', o !== 'ok'); }, 700); q.delete('mwm_oauth'); q.delete('mwm_msg'); history.replaceState(null, '', location.pathname + (q.toString() ? '?' + q.toString() : '') + location.hash); })();
  api('/me').then(function (me) {
    S.me = me;
    if (!me.configured) { root.innerHTML = '<div class="mwm-msg">La messagerie n\'est pas encore configurée. ' + (me.is_admin ? '<a class="mwm-btn pri" href="' + esc(me.admin_url) + '">Ouvrir l\'administration</a>' : 'Contactez l\'administrateur.') + '</div>'; return; }
    if (!me.boxes.length) { root.innerHTML = '<div class="mwm-msg">Aucune boîte externe n\'est à configurer : votre adresse @' + esc(me.domain || 'inframcie.fr') + ' est créée automatiquement en même temps que votre compte. Elle n\'est pas encore disponible ; si cela dure, contactez l\'administrateur.' + (me.is_admin ? ' <a class="mwm-btn pri" href="' + esc(me.admin_url) + '">Administration</a>' : '') + '</div>'; return; }
    S.box = me.boxes[0].id; boot2();
    var q = new URLSearchParams(location.search); if (q.get('compose')) setTimeout(function () { compose({ to: q.get('compose') }); }, 600);
    setInterval(function () { if (!document.hidden && !document.querySelector('.mwm-modal')) loadFolders(); }, 90000);
  }).catch(function (e) { root.innerHTML = '<div class="mwm-msg mwm-err">' + esc(e.message) + '</div>'; });
})();
