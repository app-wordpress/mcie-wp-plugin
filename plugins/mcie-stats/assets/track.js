(function () {
  var C = window.MST; if (!C || C.skip) { return; }
  if (C.dnt && (navigator.doNotTrack === '1' || window.doNotTrack === '1')) { return; }
  function send(o) {
    o.w = window.screen ? screen.width : 0; o.l = (navigator.language || '').slice(0, 5);
    var d = JSON.stringify(o);
    try { if (navigator.sendBeacon && navigator.sendBeacon(C.u, new Blob([d], { type: 'text/plain;charset=UTF-8' }))) { return; } } catch (e) {}
    try { fetch(C.u, { method: 'POST', body: d, headers: { 'Content-Type': 'text/plain' }, keepalive: true, credentials: 'omit' }); } catch (e) {}
  }
  var us = '';
  try { us = new URLSearchParams(location.search).get('utm_source') || ''; } catch (e) {}
  /* 1.1.2 : la visite est comptée une fois la page affichée et le navigateur au repos, pour ne pas ralentir le chargement */
  function vue() { send({ k: C.k, pth: location.pathname + location.search, r: document.referrer || '', p: C.p, q: C.q, us: us }); }
  function plusTard() { if (window.requestIdleCallback) { requestIdleCallback(vue, { timeout: 4000 }); } else { setTimeout(vue, 1500); } }
  if (document.readyState === 'complete') { plusTard(); } else { window.addEventListener('load', plusTard, { once: true }); }
  var FILE = /\.(pdf|zip|7z|rar|gz|tar|docx?|xlsx?|pptx?|odt|ods|odp|csv|txt|iso|exe|msi|pkg|deb|mp3|mp4|png|jpe?g|gif|svg)(\?|#|$)/i;
  document.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('a[href]') : null; if (!a) { return; }
    var u; try { u = new URL(a.href, location.href); } catch (x) { return; }
    if (u.protocol !== 'http:' && u.protocol !== 'https:') { return; }
    if (u.host === location.host) {
      if (a.hasAttribute('download') || FILE.test(u.pathname)) { send({ k: 'download', pth: location.pathname, x: u.origin + u.pathname, p: C.p }); }
    } else { send({ k: 'outbound', pth: location.pathname, x: u.origin + u.pathname, p: C.p }); }
  }, true);
})();
