(function () {
  function el(n, a) { var e = document.createElementNS('http://www.w3.org/2000/svg', n); for (var k in a) { e.setAttribute(k, a[k]); } return e; }
  function nf(n) { return (n + '').replace(/\B(?=(\d{3})+(?!\d))/g, ' '); }
  function draw(box) {
    var L = JSON.parse(box.getAttribute('data-l') || '[]'), S = JSON.parse(box.getAttribute('data-s') || '[]'), bars = box.getAttribute('data-t') === 'bars';
    var W = 860, H = 240, pl = 44, pr = 10, pt = 10, pb = 28, mx = 1, i, j;
    S.forEach(function (s) { s.v.forEach(function (x) { if (x > mx) { mx = x; } }); });
    var p = Math.pow(10, Math.floor(Math.log10(mx))); mx = Math.ceil(mx / p) * p; if (mx / p < 2) { mx = 2 * p; }
    var svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, role: 'img' }), n = L.length, iw = W - pl - pr, ih = H - pt - pb;
    for (i = 0; i <= 4; i++) {
      var y = pt + ih - ih * i / 4;
      svg.appendChild(el('line', { x1: pl, x2: W - pr, y1: y, y2: y, stroke: 'currentColor', 'stroke-opacity': .14 }));
      var t = el('text', { x: pl - 6, y: y + 4, 'text-anchor': 'end', 'font-size': 11, fill: 'currentColor', 'fill-opacity': .7 }); t.textContent = nf(Math.round(mx * i / 4)); svg.appendChild(t);
    }
    var step = Math.max(1, Math.ceil(n / 9));
    for (i = 0; i < n; i += step) {
      var x = bars ? pl + iw * (i + .5) / n : pl + (n > 1 ? iw * i / (n - 1) : iw / 2);
      var tx = el('text', { x: x, y: H - 8, 'text-anchor': 'middle', 'font-size': 11, fill: 'currentColor', 'fill-opacity': .7 }); tx.textContent = L[i]; svg.appendChild(tx);
    }
    S.forEach(function (s, k) {
      var col = s.c || (k ? '#14b8a6' : 'var(--primary,#2457ff)');
      if (bars) {
        var bw = iw / n / (S.length + .6);
        s.v.forEach(function (v, i) {
          var h = ih * v / mx, r = el('rect', { x: pl + iw * i / n + bw * (.3 + k), y: pt + ih - h, width: bw * .9, height: Math.max(h, 0), rx: 3, fill: col });
          var tt = el('title', {}); tt.textContent = L[i] + ' : ' + nf(v) + ' ' + (s.n || ''); r.appendChild(tt); svg.appendChild(r);
        });
        return;
      }
      var pts = s.v.map(function (v, i) { return [n > 1 ? pl + iw * i / (n - 1) : pl + iw / 2, pt + ih - ih * v / mx]; });
      var d = pts.map(function (q, i) { return (i ? 'L' : 'M') + q[0].toFixed(1) + ' ' + q[1].toFixed(1); }).join(' ');
      if (n > 1) { svg.appendChild(el('path', { d: d + ' L' + pts[n - 1][0] + ' ' + (pt + ih) + ' L' + pts[0][0] + ' ' + (pt + ih) + ' Z', fill: col, 'fill-opacity': k ? .06 : .14 })); }
      svg.appendChild(el('path', { d: d, fill: 'none', stroke: col, 'stroke-width': 2.2, 'stroke-linejoin': 'round' }));
      pts.forEach(function (q, i) {
        var c = el('circle', { cx: q[0], cy: q[1], r: n > 60 ? 1.6 : 3.2, fill: col }); var tt = el('title', {}); tt.textContent = L[i] + ' : ' + nf(s.v[i]) + ' ' + (s.n || ''); c.appendChild(tt); svg.appendChild(c);
      });
    });
    box.innerHTML = ''; box.appendChild(svg);
  }
  function init() { [].forEach.call(document.querySelectorAll('.mst-chart'), draw); }
  if (document.readyState !== 'loading') { init(); } else { document.addEventListener('DOMContentLoaded', init); }
})();
