(function () {
  'use strict';
  var root = document.getElementById('mwm-admin');
  if (!root || !window.MWM) return;
  var tab = 'apercu', cache = {};
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function h(tag, attrs, kids) {
    var e = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === 'class') e.className = attrs[k]; else if (k === 'text') e.textContent = attrs[k];
      else if (k.slice(0, 2) === 'on') e.addEventListener(k.slice(2), attrs[k]);
      else if (attrs[k] !== false && attrs[k] != null) e.setAttribute(k, attrs[k]);
    });
    (kids || []).forEach(function (c) { if (c != null) e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return e;
  }
  function toast(m, bad) { var t = h('div', { class: 'mwm-toast mwm', text: m }); if (bad) t.style.background = '#b42318'; document.body.appendChild(t); setTimeout(function () { t.remove(); }, 4500); }
  function api(path, o) {
    o = o || {}; var url = MWM.root + '/admin/' + path;
    var init = { method: 'GET', headers: { 'X-WP-Nonce': MWM.nonce }, credentials: 'same-origin' };
    if (o.body) { init.method = 'POST'; init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(o.body); }
    if (o.params) url += '?' + Object.keys(o.params).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(o.params[k]); }).join('&');
    return fetch(url, init).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error(j.message || 'Erreur ' + r.status); return j; }); });
  }
  function post(res, body) { return api(res, { body: body }); }
  function modal(title, body, buttons, cls) {
    var back = h('div', { class: 'mwm-modal mwm' }), dlg = h('div', { class: 'mwm-dlg ' + (cls || ''), role: 'dialog', 'aria-modal': 'true' });
    var close = function () { back.remove(); };
    dlg.appendChild(h('header', {}, [h('span', { text: title }), h('button', { class: 'mwm-btn sm', type: 'button', text: '✕', 'aria-label': 'Fermer', onclick: close })]));
    dlg.appendChild(h('div', { class: 'in' }, [].concat(body)));
    if (buttons) { var ft = h('footer'); buttons.forEach(function (b) { ft.appendChild(h('button', { class: 'mwm-btn ' + (b.cls || ''), type: 'button', text: b.text, onclick: function () { b.fn(close, dlg); } })); }); dlg.appendChild(ft); }
    back.appendChild(dlg); document.body.appendChild(back); return close;
  }
  function pill(t, c) { return h('span', { class: 'mwm-pill ' + (c || ''), text: t }); }
  function table(heads, rows) {
    var t = h('table', { class: 'mwm-tbl' }); t.appendChild(h('thead', {}, [h('tr', {}, heads.map(function (x) { return h('th', { text: x }); }))]));
    var tb = h('tbody'); rows.forEach(function (r) { tb.appendChild(r); }); t.appendChild(tb);
    return h('div', { class: 'mwm-tbl-wrap' }, [t]);
  }
  function btn(text, fn, cls) { return h('button', { class: 'mwm-btn sm ' + (cls || ''), type: 'button', text: text, onclick: fn }); }
  function field(label, input, cls) { return h('label', { class: cls || '' }, [label, input]); }

  var TABS = [['apercu', 'Vue d\'ensemble'], ['boites', 'Boîtes mail'], ['alias', 'Alias et redirections'], ['domaines', 'Domaines'], ['reglages', 'Réglages du serveur'], ['guide', 'Assistant serveur'], ['journal', 'Journal']];
  function draw() {
    root.innerHTML = '';
    root.appendChild(h('div', { class: 'mwm-tabs', role: 'tablist' }, TABS.map(function (t) { return h('button', { class: 'mwm-tab' + (tab === t[0] ? ' on' : ''), type: 'button', role: 'tab', text: t[1], onclick: function () { tab = t[0]; draw(); } }); })));
    var pane = h('div'); root.appendChild(pane);
    ({ apercu: viewOverview, boites: viewBoxes, alias: viewAliases, domaines: viewDomains, reglages: viewSettings, guide: viewGuide, journal: viewLog })[tab](pane);
  }
  function fail(pane) { return function (e) { pane.innerHTML = ''; pane.appendChild(h('div', { class: 'mwm-warn', text: e.message })); }; }

  /* ------------------------- vue d'ensemble ------------------------- */
  function viewOverview(pane) {
    api('overview').then(function (o) {
      var stat = function (n, l) { return h('div', { class: 'mwm-stat' }, [h('b', { text: n }), h('span', { text: l })]); };
      if (!o.db) pane.appendChild(h('div', { class: 'mwm-warn' }, [h('b', { text: 'Base de messagerie injoignable. ' }), o.db_error + ' ', btn('Ouvrir les réglages', function () { tab = 'reglages'; draw(); }), ' ', btn('Voir l\'assistant serveur', function () { tab = 'guide'; draw(); })]));
      else if (!o.schema) pane.appendChild(h('div', { class: 'mwm-warn' }, [h('b', { text: 'Les tables de messagerie n\'existent pas encore. ' }), btn('Créer les tables', function () { post('schema', {}).then(function () { toast('Tables créées'); draw(); }).catch(function (e) { toast(e.message, 1); }); }, 'pri')]));
      pane.appendChild(h('div', { class: 'mwm-grid' }, [stat(o.users, 'boîtes mail (' + o.active + ' actives)'), stat(o.domains, 'domaines'), stat(o.aliases, 'alias'), stat(o.unlinked, 'boîtes sans compte WordPress')]));
      var tests = h('div', { class: 'mwm-card' }, [h('h3', { text: 'État des connexions' })]);
      [['db', 'Base de données'], ['imap', 'Serveur IMAP'], ['smtp', 'Serveur SMTP'], ['ldap', 'Annuaire LDAP (écriture de l\'adresse)']].forEach(function (t) {
        var res = h('span', { class: 'mwm-res' });
        tests.appendChild(h('div', { class: 'mwm-bar2' }, [btn('Tester : ' + t[1], function () { res.textContent = 'Test en cours…'; post('test', { what: t[0] }).then(function (r) { res.innerHTML = ''; res.appendChild(pill(r.ok ? 'OK' : 'Échec', r.ok ? 'ok' : 'off')); res.appendChild(document.createTextNode(' ' + r.msg)); }).catch(function (e) { res.textContent = e.message; }); }), res]));
      });
      pane.appendChild(tests);
      var info = h('div', { class: 'mwm-card' }, [h('h3', { text: 'Fonctionnement' })]);
      var li = function (t) { info.appendChild(h('p', { text: t })); };
      li('Webmail : ' + o.webmail_url + ' — chaque utilisateur ne voit que les boîtes liées à son compte WordPress.');
      li(o.master ? 'Connexion unique activée : le webmail ouvre la boîte sans demander de mot de passe.' : 'Connexion unique non configurée : le webmail demandera le mot de passe de la boîte à chaque session (voir Assistant serveur, étapes 7 et 8).');
      li(o.ldap_plugin ? (o.ldap_sync ? 'Liaison annuaire : l\'adresse est écrite dans l\'attribut « mail » du compte LDAP à la création de la boîte.' : 'Liaison annuaire : écriture dans l\'annuaire désactivée dans les réglages.') : 'Extension MCIE LDAP absente : seules les boîtes à mot de passe propre fonctionnent.');
      if (o.orphans) li('⚠ ' + o.orphans + ' boîte(s) liée(s) à un compte WordPress supprimé : ouvrez l\'onglet Boîtes pour les relier ou les supprimer.');
      pane.appendChild(info);
      pane.appendChild(h('p', {}, [h('a', { class: 'mwm-btn pri', href: o.webmail_url, text: 'Ouvrir le webmail' })]));
    }).catch(fail(pane));
  }

  /* ------------------------------ boîtes ------------------------------ */
  var bx = { q: '', domain: 0, page: 1 };
  function viewBoxes(pane) {
    Promise.all([api('domains'), api('users', { params: bx })]).then(function (rs) {
      var doms = rs[0].rows, u = rs[1];
      var q = h('input', { type: 'search', placeholder: 'Rechercher une adresse, un nom, un identifiant…', value: bx.q, onkeydown: function (e) { if (e.key === 'Enter') { bx.q = this.value.trim(); bx.page = 1; draw(); } } });
      var ds = h('select', { onchange: function () { bx.domain = +this.value; bx.page = 1; draw(); } }, [h('option', { value: 0, text: 'Tous les domaines' })].concat(doms.map(function (d) { return h('option', { value: d.id, text: d.name, selected: bx.domain === +d.id ? 'selected' : false }); })));
      pane.appendChild(h('div', { class: 'mwm-bar2' }, [q, ds, btn('＋ Nouvelle boîte', function () { boxForm(null, doms); }, 'pri'), btn('Créer les boîtes des comptes liés à l\'annuaire', function () { bulk(doms, false); }), btn('Créer une boîte pour tous les utilisateurs', function () { bulk(doms, true); }, 'pri')]));
      var rows = u.rows.map(function (r) {
        var tr = h('tr', { class: r.active ? '' : 'off' }, [h('td', {}, [h('b', { text: r.email })]), h('td', { text: r.name }), h('td', { text: r.wp_label || '—' }),
          h('td', {}, [pill(r.auth === 'ldap' ? 'LDAP' : 'Mot de passe propre', r.auth === 'ldap' ? '' : 'warn')]), h('td', { text: r.quota_mb ? r.quota_mb + ' Mo' : 'illimité' }), h('td', {}, [pill(r.active ? 'Active' : 'Désactivée', r.active ? 'ok' : 'off')]),
          h('td', {}, [h('div', { class: 'mwm-actions' }, [btn('Modifier', function () { boxForm(r, doms); }), btn(r.active ? 'Désactiver' : 'Activer', function () { post('users', { op: 'toggle', id: r.id, on: r.active ? 0 : 1 }).then(function () { toast(r.active ? 'Boîte désactivée' : 'Boîte activée'); draw(); }).catch(function (e) { toast(e.message, 1); }); }),
            btn('Utilisation', function () { post('users', { op: 'usage', id: r.id }).then(function (x) { alert(r.email + '\n' + (x.quota ? 'Espace utilisé : ' + Math.round(x.quota.used_kb / 1024) + ' Mo' + (x.quota.limit_kb ? ' sur ' + Math.round(x.quota.limit_kb / 1024) + ' Mo' : '') : 'Quota non disponible') + '\nBoîte de réception : ' + x.inbox.total + ' messages, ' + x.inbox.unseen + ' non lus'); }).catch(function (e) { toast(e.message, 1); }); }),
            btn('Test d\'envoi', function () { var to = prompt('Envoyer un message de test à quelle adresse ?'); if (to) post('users', { op: 'sendtest', id: r.id, to: to }).then(function () { toast('Message de test envoyé'); }).catch(function (e) { toast(e.message, 1); }); }),
            btn('Supprimer', function () { delBox(r); }, 'dng')])])]);
        return tr;
      });
      pane.appendChild(rows.length ? table(['Adresse', 'Nom', 'Compte WordPress', 'Authentification', 'Quota', 'État', 'Actions'], rows) : h('p', { class: 'mwm-empty', text: 'Aucune boîte.' }));
      var pages = Math.max(1, Math.ceil(u.total / u.per));
      pane.appendChild(h('div', { class: 'mwm-bar2' }, [h('span', { text: u.total + ' boîte(s)' }), btn('‹', function () { if (bx.page > 1) { bx.page--; draw(); } }), h('span', { text: bx.page + ' / ' + pages }), btn('›', function () { if (bx.page < pages) { bx.page++; draw(); } })]));
    }).catch(fail(pane));
  }
  function delBox(r) {
    var close = modal('Supprimer la boîte ' + r.email, [h('p', { text: 'La boîte et ses redirections sont supprimées de la base : plus aucun courrier ne sera accepté pour cette adresse et l\'attribut « mail » de l\'annuaire est retiré.' }), h('p', { class: 'mwm-warn', text: 'Les messages restent sur le disque du serveur tant que le dossier n\'est pas supprimé à la main (le chemin vous sera indiqué). Préférez « Désactiver » si vous voulez pouvoir réactiver la boîte.' })], [{ text: 'Annuler', fn: function (c) { c(); } }, { text: 'Supprimer définitivement', cls: 'dng', fn: function (c) { post('users', { op: 'delete', id: r.id }).then(function (x) { c(); draw(); if (x.maildir) alert('Boîte supprimée.\nPour libérer l\'espace, supprimez sur le serveur de messagerie le dossier :\n' + x.maildir); }).catch(function (e) { toast(e.message, 1); }); } }], 'sm');
  }
  /* Boîte externe configurée par l'administrateur pour un compte */
  function extForUser() {
    var wp = { id: 0 }, t0;
    var wpIn = h('input', { type: 'text', placeholder: 'Rechercher un compte WordPress…' }), sug = h('div', { class: 'mwm-sug', style: 'display:none' });
    var list = h('div'), prov = [];
    function drawList() {
      list.innerHTML = '';
      if (!wp.id) return;
      api('ext', { params: { user: wp.id } }).then(function (x) {
        prov = x.providers; fillProv();
        list.innerHTML = '';
        if (!x.mine.length) list.appendChild(h('p', { class: 'mwm-meta', text: 'Aucune adresse personnelle pour ce compte.' }));
        x.mine.forEach(function (r) { list.appendChild(h('div', { class: 'mwm-acts' }, [h('b', { text: r.email }), h('span', { class: 'mwm-meta', text: r.label }), btn('Retirer', function () { if (confirm('Retirer ' + r.email + ' de ce compte ?')) post('ext', { op: 'delete', user: wp.id, id: r.id }).then(drawList).catch(function (e) { toast(e.message, 1); }); }, 'dng')])); });
      }).catch(function (e) { toast(e.message, 1); });
    }
    wpIn.addEventListener('input', function () {
      clearTimeout(t0); wp.id = 0; t0 = setTimeout(function () {
        api('wpusers', { params: { q: wpIn.value } }).then(function (x) {
          sug.innerHTML = ''; sug.style.display = x.rows.length ? 'block' : 'none';
          x.rows.forEach(function (u) { sug.appendChild(h('button', { type: 'button', text: u.name + ' (' + u.login + ')', onclick: function () { wp.id = u.id; wpIn.value = u.name + ' (' + u.login + ')'; sug.style.display = 'none'; drawList(); } })); });
        });
      }, 250);
    });
    var sel = h('select', {}), em = h('input', { type: 'email', placeholder: 'adresse.personnelle@exemple.fr', autocomplete: 'off' }), pw = h('input', { type: 'password', placeholder: 'Mot de passe ou mot de passe d\'application', autocomplete: 'new-password' }), us = h('input', { type: 'text', placeholder: 'Identifiant (vide : l\'adresse complète)' });
    var note = h('p', { class: 'mwm-meta' }), adv = h('div', { style: 'display:none' }), err = h('div', { class: 'mwm-err' });
    var appBtn = btn('↗ Ouvrir la page de l\'hébergeur (mot de passe d\'application)', function () { if (appBtn.dataset.url) window.open(appBtn.dataset.url, '_blank', 'noopener'); }); appBtn.style.display = 'none';
    var encs = function () { return ['ssl', 'tls', 'none'].map(function (v) { return h('option', { value: v, text: v === 'ssl' ? 'SSL/TLS' : (v === 'tls' ? 'STARTTLS' : 'Aucun') }); }); };
    var iH = h('input', { type: 'text', placeholder: 'Serveur IMAP' }), iP = h('input', { type: 'number', value: 993 }), iE = h('select', {}, encs()), sH = h('input', { type: 'text', placeholder: 'Serveur SMTP' }), sP = h('input', { type: 'number', value: 465 }), sE = h('select', {}, encs());
    adv.appendChild(h('div', {}, [h('label', { text: 'IMAP (réception)' }), h('div', { class: 'mwm-acts' }, [iH, iP, iE]), h('label', { text: 'SMTP (envoi)' }), h('div', { class: 'mwm-acts' }, [sH, sP, sE])]));
    function fillProv() {
      if (sel.options.length) return;
      sel.appendChild(h('option', { value: '', text: '— Hébergeur —' }));
      prov.forEach(function (p) { sel.appendChild(h('option', { value: p.key, text: p.label })); });
    }
    sel.addEventListener('change', function () { var p = prov.filter(function (y) { return y.key === sel.value; })[0]; note.textContent = p ? p.note : ''; appBtn.style.display = p && p.app ? '' : 'none'; appBtn.dataset.url = p ? p.app : ''; adv.style.display = sel.value === 'autre' ? '' : 'none'; if (p && sel.value === 'autre') { iP.value = p.imap[1]; sP.value = p.smtp[1]; } });
    api('ext', { params: { user: 0 } }).then(function (x) { prov = x.providers; fillProv(); });
    modal('Configurer une boîte externe pour un compte', [h('p', { class: 'mwm-meta', text: 'La boîte est ajoutée au webmail du compte choisi après un test de connexion (réception et envoi). Le mot de passe est conservé chiffré.' }), field('Compte WordPress', h('div', {}, [wpIn, sug])), list, h('h4', { text: 'Ajouter une adresse' }), sel, note, appBtn, em, pw, us, adv, err],
      [{ text: 'Fermer', fn: function (c) { c(); } }, { text: 'Ajouter et vérifier', cls: 'pri', fn: function (c, dlg) {
        if (!wp.id) { err.textContent = 'Choisissez un compte dans la liste.'; toast(err.textContent, 1); return; }
        if (!sel.value) { err.textContent = 'Choisissez l\'hébergeur.'; toast(err.textContent, 1); return; }
        var b = dlg.querySelector('footer .pri'); b.disabled = true; b.textContent = 'Vérification…'; err.textContent = '';
        post('ext', { op: 'add', user: wp.id, provider: sel.value, email: em.value, password: pw.value, username: us.value, imap: { host: iH.value, port: +iP.value, enc: iE.value }, smtp: { host: sH.value, port: +sP.value, enc: sE.value } })
          .then(function (r) { toast('Boîte ' + r.email + ' ajoutée'); em.value = ''; pw.value = ''; us.value = ''; drawList(); }).catch(function (e) { err.textContent = e.message; toast(e.message, 1); }).then(function () { b.disabled = false; b.textContent = 'Ajouter et vérifier'; });
      } }], 'sm');
  }
  function bulk(doms, tous) {
    if (!doms.length) { toast('Créez d\'abord un domaine.', 1); return; }
    var sel = h('select', {}, doms.map(function (d) { return h('option', { value: d.name, text: d.name }); }));
    var txt = tous
      ? 'Une boîte « identifiant@domaine » est créée pour chaque compte WordPress qui n\'en a pas encore. Les comptes liés à l\'annuaire gardent le mot de passe LDAP (Synology) ; les autres reçoivent un mot de passe propre généré, affiché une seule fois à la fin : notez-le ou copiez-le.'
      : 'Une boîte « identifiant@domaine », à authentification LDAP, est créée pour chaque compte WordPress lié à l\'annuaire qui n\'en a pas encore. Les autres comptes sont ignorés.';
    modal(tous ? 'Créer une boîte pour tous les utilisateurs' : 'Créer les boîtes manquantes', [h('p', { text: txt }), sel], [{ text: 'Annuler', fn: function (c) { c(); } }, { text: 'Créer', cls: 'pri', fn: function (c) {
      post('users', { op: 'bulk', domain: sel.value, tous: tous ? 1 : 0 }).then(function (r) {
        c(); draw();
        var body = [h('p', { text: r.crees + ' boîte(s) créée(s), ' + r.ignores + ' ignorée(s).' })];
        if (r.mots_de_passe && r.mots_de_passe.length) {
          body.push(h('p', { class: 'mwm-warn', text: 'Mots de passe générés (adresse ; mot de passe) — affichés une seule fois :' }));
          body.push(h('textarea', { readonly: 'readonly', rows: 8, style: 'width:100%;font-family:monospace', text: r.mots_de_passe.join('\n') }));
        }
        if (r.erreurs && r.erreurs.length) { body.push(h('p', { text: 'Erreurs :' })); body.push(h('pre', { style: 'white-space:pre-wrap;max-height:160px;overflow:auto', text: r.erreurs.join('\n') })); }
        modal('Résultat', body, [{ text: 'Fermer', cls: 'pri', fn: function (c2) { c2(); } }], 'sm');
      }).catch(function (e) { toast(e.message, 1); });
    } }], 'sm');
  }
  function boxForm(r, doms) {
    var edit = !!r;
    if (!doms.length) { toast('Créez d\'abord un domaine.', 1); return; }
    var loc = h('input', { type: 'text', value: edit ? r.localpart : '', disabled: edit ? 'disabled' : false, placeholder: 'prenom.nom' });
    var dom = h('select', { disabled: edit ? 'disabled' : false }, doms.map(function (d) { return h('option', { value: d.name, text: '@' + d.name, selected: edit && r.email.split('@')[1] === d.name ? 'selected' : false }); }));
    var nm = h('input', { type: 'text', value: edit ? r.name : '' }), qt = h('input', { type: 'number', min: 0, value: edit ? r.quota_mb : 1024 });
    var wp = { id: edit && r.wp_user_id ? +r.wp_user_id : 0, label: edit ? r.wp_label : '' };
    var wpIn = h('input', { type: 'text', placeholder: 'Rechercher un compte WordPress…', value: wp.label }), sug = h('div', { class: 'mwm-sug', style: 'display:none' }), t0;
    wpIn.addEventListener('input', function () { clearTimeout(t0); wp.id = 0; t0 = setTimeout(function () { api('wpusers', { params: { q: wpIn.value } }).then(function (x) { sug.innerHTML = ''; sug.style.display = x.rows.length ? 'block' : 'none'; x.rows.forEach(function (u) { sug.appendChild(h('button', { type: 'button', onclick: function () { wp.id = u.id; wpIn.value = u.name + ' (' + u.login + ')'; sug.style.display = 'none'; if (!nm.value) nm.value = u.name; if (!loc.value && !edit) loc.value = u.login.toLowerCase().replace(/[^a-z0-9._+-]/g, ''); } , text: u.name + ' (' + u.login + ')' + (u.ldap ? ' — LDAP' : ' — hors annuaire') + (u.box ? ' — a déjà : ' + u.box : '') })); }); }); }, 250); });
    var auth = h('select', {}, [h('option', { value: 'ldap', text: 'Mot de passe du compte LDAP (Synology)', selected: !edit || r.auth === 'ldap' ? 'selected' : false }), h('option', { value: 'local', text: 'Mot de passe propre à la boîte', selected: edit && r.auth === 'local' ? 'selected' : false })]);
    var pw = h('input', { type: 'password', autocomplete: 'new-password', placeholder: edit ? 'Laisser vide pour ne pas changer' : '10 caractères minimum' }), pwl = field('Mot de passe', pw);
    var sync = function () { pwl.style.display = auth.value === 'local' ? '' : 'none'; }; auth.addEventListener('change', sync); sync();
    var err = h('div', { class: 'mwm-err' });
    modal(edit ? 'Modifier ' + r.email : 'Nouvelle boîte mail', [h('div', { class: 'mwm-set' }, [field('Adresse', h('div', { style: 'display:flex;gap:6px' }, [loc, dom])), field('Nom affiché', nm), field('Compte WordPress lié', h('div', {}, [wpIn, sug])), field('Authentification', auth), pwl, field('Quota (Mo, 0 = illimité)', qt)]), err], [{ text: 'Annuler', fn: function (c) { c(); } }, { text: edit ? 'Enregistrer' : 'Créer la boîte', cls: 'pri', fn: function (c) {
      var b = { op: edit ? 'update' : 'create', id: edit ? r.id : 0, local: loc.value, domain: dom.value, name: nm.value, wp_user_id: wp.id, auth: auth.value, password: pw.value, quota_mb: +qt.value };
      post('users', b).then(function (x) { c(); draw(); toast(edit ? 'Boîte modifiée' : 'Boîte ' + x.email + ' créée'); if (x.notes && x.notes.length) { var bad = x.notes.filter(function (n) { return n.indexOf('Annuaire :') === 0 || n.indexOf('non modifié') > 0; }); if (bad.length) alert(x.notes.join('\n')); else toast(x.notes.join(' ')); } }).catch(function (e) { err.textContent = e.message; });
    } }]);
  }

  /* ------------------------------- alias ------------------------------- */
  var aq = '';
  function viewAliases(pane) {
    Promise.all([api('domains'), api('aliases', { params: { q: aq } })]).then(function (rs) {
      var doms = rs[0].rows, rows = rs[1].rows;
      pane.appendChild(h('div', { class: 'mwm-bar2' }, [h('input', { type: 'search', placeholder: 'Rechercher…', value: aq, onkeydown: function (e) { if (e.key === 'Enter') { aq = this.value.trim(); draw(); } } }), btn('＋ Nouvel alias', function () { aliasForm(null); }, 'pri')]));
      pane.appendChild(h('p', { class: 'mwm-meta', text: 'Un alias redirige une adresse vers une ou plusieurs autres. Écrivez « @domaine.fr » comme source pour recevoir tout le courrier adressé à une boîte inexistante (adresse « fourre-tout »).' }));
      pane.appendChild(rows.length ? table(['Source', 'Destinations', 'État', 'Actions'], rows.map(function (a) {
        return h('tr', { class: a.active ? '' : 'off' }, [h('td', {}, [h('b', { text: a.source })]), h('td', { text: a.destination.split(',').join(', ') }), h('td', {}, [pill(a.active ? 'Actif' : 'Désactivé', a.active ? 'ok' : 'off')]),
          h('td', {}, [h('div', { class: 'mwm-actions' }, [btn('Modifier', function () { aliasForm(a); }), btn(a.active ? 'Désactiver' : 'Activer', function () { post('aliases', { op: 'toggle', id: a.id, on: a.active ? 0 : 1 }).then(draw); }), btn('Supprimer', function () { if (confirm('Supprimer l\'alias ' + a.source + ' ?')) post('aliases', { op: 'delete', id: a.id }).then(draw).catch(function (e) { toast(e.message, 1); }); }, 'dng')])])]);
      })) : h('p', { class: 'mwm-empty', text: 'Aucun alias.' }));
    }).catch(fail(pane));
  }
  function aliasForm(a) {
    var src = h('input', { type: 'text', value: a ? a.source : '', placeholder: 'contact@exemple.fr ou @exemple.fr' });
    var dst = h('textarea', { rows: 3, placeholder: 'une ou plusieurs adresses, séparées par des virgules' }); dst.value = a ? a.destination.split(',').join(', ') : '';
    var act = h('input', { type: 'checkbox' }); act.checked = !a || !!a.active; var err = h('div', { class: 'mwm-err' });
    modal(a ? 'Modifier l\'alias' : 'Nouvel alias', [field('Adresse source', src), field('Destinations', dst), h('label', {}, [act, ' Alias actif']), h('p', { class: 'mwm-meta', text: 'Pour garder une copie dans la boîte, ajoutez aussi l\'adresse de la boîte dans les destinations.' }), err], [{ text: 'Annuler', fn: function (c) { c(); } }, { text: 'Enregistrer', cls: 'pri', fn: function (c) { post('aliases', { op: 'save', id: a ? a.id : 0, source: src.value, destination: dst.value, active: act.checked ? 1 : 0 }).then(function () { c(); draw(); }).catch(function (e) { err.textContent = e.message; }); } }], 'sm');
  }

  /* ------------------------------ domaines ------------------------------ */
  function viewDomains(pane) {
    api('domains').then(function (d) {
      var nm = h('input', { type: 'text', placeholder: 'exemple.fr' });
      pane.appendChild(h('div', { class: 'mwm-bar2' }, [nm, btn('＋ Ajouter le domaine', function () { post('domains', { op: 'add', name: nm.value }).then(function () { toast('Domaine ajouté'); draw(); }).catch(function (e) { toast(e.message, 1); }); }, 'pri')]));
      pane.appendChild(d.rows.length ? table(['Domaine', 'Boîtes', 'Alias', 'État', 'Actions'], d.rows.map(function (x) {
        var on = +x.active;
        return h('tr', { class: on ? '' : 'off' }, [h('td', {}, [h('b', { text: x.name })]), h('td', { text: x.boites }), h('td', { text: x.alias }), h('td', {}, [pill(on ? 'Actif' : 'Désactivé', on ? 'ok' : 'off')]),
          h('td', {}, [h('div', { class: 'mwm-actions' }, [btn(on ? 'Désactiver' : 'Activer', function () { post('domains', { op: 'toggle', id: x.id, on: on ? 0 : 1 }).then(draw); }), btn('Supprimer', function () { if (confirm('Supprimer le domaine ' + x.name + ' ?')) post('domains', { op: 'delete', id: x.id }).then(draw).catch(function (e) { toast(e.message, 1); }); }, 'dng')])])]);
      })) : h('p', { class: 'mwm-empty', text: 'Aucun domaine : ajoutez celui de vos adresses (ex. inframcie.fr).' }));
      pane.appendChild(h('p', { class: 'mwm-meta', text: 'Désactiver un domaine arrête immédiatement la réception du courrier pour toutes ses adresses. Un domaine ne peut être supprimé que sans boîte.' }));
    }).catch(fail(pane));
  }

  /* ------------------------------ réglages ------------------------------ */
  function viewSettings(pane) {
    api('settings').then(function (o) {
      var inputs = {};
      function inp(k, label, type, opts) {
        var i;
        if (opts && opts.sel) { i = h('select', {}, opts.sel.map(function (x) { return h('option', { value: x[0], text: x[1], selected: String(o[k]) === String(x[0]) ? 'selected' : false }); })); }
        else { i = h('input', { type: type || 'text', value: type === 'password' ? '' : o[k], placeholder: type === 'password' && o[k] === '__set__' ? 'Enregistré — laisser vide pour conserver' : (opts && opts.ph) || '', autocomplete: type === 'password' ? 'new-password' : 'off' }); }
        inputs[k] = i; return field(label, i);
      }
      function chk(k, label) { var i = h('input', { type: 'checkbox' }); i.checked = !!+o[k]; inputs[k] = i; return h('label', { class: 'chk' }, [i, label]); }
      var enc = [['ssl', 'SSL/TLS direct'], ['tls', 'STARTTLS'], ['none', 'Aucun (déconseillé)']];
      var cards = [
        ['Base de données de messagerie', [inp('db_host', 'Hôte MariaDB'), inp('db_port', 'Port', 'number'), inp('db_name', 'Nom de la base'), inp('db_user', 'Utilisateur (écriture)'), inp('db_pass', 'Mot de passe', 'password'), inp('db_prefix', 'Préfixe des tables')], 'db'],
        ['Serveur IMAP (lecture)', [inp('imap_host', 'Hôte'), inp('imap_port', 'Port', 'number'), inp('imap_enc', 'Chiffrement', 'text', { sel: enc }), chk('imap_verify', 'Vérifier le certificat du serveur')], 'imap'],
        ['Serveur SMTP (envoi)', [inp('smtp_host', 'Hôte'), inp('smtp_port', 'Port', 'number'), inp('smtp_enc', 'Chiffrement', 'text', { sel: enc }), chk('smtp_auth', 'Authentification requise'), chk('smtp_verify', 'Vérifier le certificat du serveur')], 'smtp'],
        ['Connexion unique (utilisateur maître Dovecot)', [inp('master_user', 'Utilisateur maître'), inp('master_pass', 'Mot de passe maître', 'password'), inp('master_sep', 'Séparateur')], null],
        ['Connexion unique (annuaire LDAP du NAS Synology)', [chk('sso_auto', 'Au lancement du webmail : ouvrir automatiquement la boîte dont l\'adresse est dans l\'attribut LDAP ci-dessous, avec le mot de passe de la session (aucune saisie)'), inp('sso_attr', 'Attribut LDAP de l\'adresse de la boîte (par défaut mail2)')], 'sso'],
        ['Annuaire LDAP et valeurs par défaut', [chk('ldap_sync', 'Écrire l\'adresse dans l\'annuaire LDAP'), inp('ldap_mail_attr', 'Attribut LDAP de l\'adresse'), inp('default_domain', 'Domaine par défaut'), inp('default_quota', 'Quota par défaut (Mo)', 'number'), inp('hostname', 'Nom public du serveur (ex. mail.exemple.fr)'), inp('vmail_home', 'Dossier des messages sur le serveur'), inp('vmail_uid', 'Identifiant système vmail', 'number')], 'ldap'],
        ['Adresse de messagerie des comptes', [h('p', { class: 'mwm-meta', style: 'grid-column:1/-1', text: 'Il n\'y a aucune boîte externe à configurer. Chaque compte reçoit une seule adresse @' + (o.default_domain || 'inframcie.fr') + ', créée en même temps que le compte (attribut LDAP mail2). Gmail, Outlook et les autres hébergeurs ne sont pas pris en charge.' })], null],
        ['Webmail', [inp('per_page', 'Messages par page', 'number'), inp('max_attach', 'Pièces jointes : taille maximale (Mo)', 'number'), inp('session_hours', 'Durée de la session du mot de passe (heures)', 'number')], null]
      ];
      var out = h('div');
      cards.forEach(function (c) {
        var res = h('span', { class: 'mwm-res' });
        out.appendChild(h('div', { class: 'mwm-card' }, [h('h3', { text: c[0] }), h('div', { class: 'mwm-set' }, c[1]), c[2] ? h('div', { class: 'mwm-bar2', style: 'margin-top:10px' }, [btn('Enregistrer et tester', function () { res.textContent = 'Enregistrement…'; save().then(function () { return post('test', { what: c[2] }); }).then(function (r) { res.innerHTML = ''; res.appendChild(pill(r.ok ? 'OK' : 'Échec', r.ok ? 'ok' : 'off')); res.appendChild(document.createTextNode(' ' + r.msg)); }).catch(function (e) { res.textContent = e.message; }); }), res]) : null]));
      });
      function save() {
        var b = {}; Object.keys(inputs).forEach(function (k) { var i = inputs[k]; b[k] = i.type === 'checkbox' ? (i.checked ? 1 : 0) : i.value; });
        return post('settings', b);
      }
      out.appendChild(h('div', { class: 'mwm-bar2' }, [btn('Enregistrer les réglages', function () { save().then(function () { toast('Réglages enregistrés'); }).catch(function (e) { toast(e.message, 1); }); }, 'pri'), btn('Créer les tables de messagerie', function () { save().then(function () { return post('schema', {}); }).then(function () { toast('Tables créées'); }).catch(function (e) { toast(e.message, 1); }); })]));
      pane.appendChild(out);
    }).catch(fail(pane));
  }

  /* ----------------------------- assistant ----------------------------- */
  function viewGuide(pane) {
    api('guide').then(function (g) {
      pane.appendChild(h('div', { class: 'mwm-warn', text: g.avertissement }));
      pane.appendChild(h('p', { class: 'mwm-meta', text: 'Modèles de configuration générés avec vos réglages. Les valeurs « CHANGER… » et « REMPLACER… » sont à remplacer. Suivez-les dans l\'ordre.' }));
      g.sections.forEach(function (s) {
        var pre = h('pre', { class: 'mwm-pre', text: s.code });
        pane.appendChild(h('div', { class: 'mwm-card' }, [h('h3', { text: s.titre }), h('div', { class: 'mwm-meta', text: 'Fichier : ' + s.fichier }), h('p', { text: s.note }), pre, btn('Copier', function () { (navigator.clipboard ? navigator.clipboard.writeText(s.code) : Promise.reject()).then(function () { toast('Copié'); }).catch(function () { var r = document.createRange(); r.selectNodeContents(pre); var sel = getSelection(); sel.removeAllRanges(); sel.addRange(r); toast('Sélectionné : faites Ctrl+C'); }); })]));
      });
    }).catch(fail(pane));
  }
  function viewLog(pane) {
    api('log').then(function (l) { pane.appendChild(l.rows.length ? table(['Date', 'Utilisateur', 'Action', 'Détail'], l.rows.map(function (x) { return h('tr', {}, [h('td', { text: x.t }), h('td', { text: x.u }), h('td', { text: x.a }), h('td', { text: x.d })]); })) : h('p', { class: 'mwm-empty', text: 'Journal vide.' })); }).catch(fail(pane));
  }
  draw();
})();
