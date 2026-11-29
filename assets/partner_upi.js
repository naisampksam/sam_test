// Partner portal: UPI QR with the amount in it. Each [data-upi] block follows its amount box (data-upi-for):
// as the partner types, the QR, “Pay ₹…” and the “Pay in UPI app” link change, so scanning fills in that amount.
(function () {
  function link(b, amt) {
    var q = 'pa=' + encodeURIComponent(b.dataset.upi).replace(/%40/g, '@') + '&pn=' + encodeURIComponent(b.dataset.upiName);
    if (amt > 0) q += '&am=' + amt.toFixed(2);
    q += '&cu=INR';
    if (b.dataset.upiNote) q += '&tn=' + encodeURIComponent(b.dataset.upiNote);
    return 'upi://pay?' + q;
  }
  // The QR as SVG: rounded dots, rounded corner “eyes”, a ₹ badge in the middle (level Q error correction keeps it
  // scannable with the badge on top).
  var INK = '#1b2a4a';
  function svg(text) {
    var qr = qrcode(0, 'Q'); qr.addData(text); qr.make();
    var n = qr.getModuleCount(), m = 3, W = n + 2 * m, L = Math.round(n * 0.22) | 1, l0 = (n - L) / 2, d = '';
    function eye(r, c) { return r < 7 && c < 7 || r < 7 && c >= n - 7 || r >= n - 7 && c < 7; }
    for (var r = 0; r < n; r++) for (var c = 0; c < n; c++) {
      if (!qr.isDark(r, c) || eye(r, c)) continue;
      if (r >= l0 - 0.5 && r < l0 + L + 0.5 && c >= l0 - 0.5 && c < l0 + L + 0.5) continue;
      d += 'M' + (c + m + 0.27) + ' ' + (r + m + 0.02) + 'h.46a.25 .25 0 0 1 .25 .25v.46a.25 .25 0 0 1 -.25 .25h-.46a.25 .25 0 0 1 -.25 -.25v-.46a.25 .25 0 0 1 .25 -.25z';
    }
    var eyes = '';
    [[0, 0], [0, n - 7], [n - 7, 0]].forEach(function (p) {
      var x = p[1] + m, y = p[0] + m;
      eyes += '<rect x="' + (x + 0.5) + '" y="' + (y + 0.5) + '" width="6" height="6" rx="1.9" fill="none" stroke="' + INK + '" stroke-width="1"/>'
        + '<rect x="' + (x + 2) + '" y="' + (y + 2) + '" width="3" height="3" rx="0.9" fill="' + INK + '"/>';
    });
    var cx = W / 2, bs = L - 0.4;
    var badge = '<rect x="' + (cx - bs / 2) + '" y="' + (cx - bs / 2) + '" width="' + bs + '" height="' + bs + '" rx="' + bs * 0.28 + '" fill="#fff"/>'
      + '<circle cx="' + cx + '" cy="' + cx + '" r="' + bs * 0.38 + '" fill="' + INK + '"/>'
      + '<text x="' + cx + '" y="' + (cx + bs * 0.17) + '" text-anchor="middle" font-family="system-ui,-apple-system,Segoe UI,Roboto,sans-serif" font-weight="700" font-size="' + bs * 0.48 + '" fill="#fff">₹</text>';
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + W + ' ' + W + '">'
      + '<rect width="100%" height="100%" fill="#fff"/><path d="' + d + '" fill="' + INK + '"/>' + eyes + badge + '</svg>';
  }
  // Each app's own link: Android opens the app by its package (Play Store if it isn't installed), iPhone by its scheme.
  var APPS = {
    gpay: ['com.google.android.apps.nbu.paisa.user', 'gpay://upi/pay?'],
    phonepe: ['com.phonepe.app', 'phonepe://pay?'],
    paytm: ['net.one97.paytm', 'paytmmp://pay?'],
    cred: ['com.dreamplug.androidapp', 'credpay://upi/pay?'],
  };
  var ua = navigator.userAgent, android = /Android/i.test(ua), ios = /iPhone|iPad|iPod/i.test(ua) || /Macintosh/.test(ua) && navigator.maxTouchPoints > 1;
  if (android || ios) document.documentElement.classList.add('pt-phone');
  function appLink(app, url) {
    var q = url.slice(url.indexOf('?') + 1), a = APPS[app];
    if (!a) return url;
    if (android) return 'intent://pay?' + q + '#Intent;scheme=upi;package=' + a[0] + ';end';
    if (ios) return a[1] + q;
    return url;
  }
  function fmt(v) { return '₹' + v.toLocaleString('en-IN', { maximumFractionDigits: 2 }); }
  [].forEach.call(document.querySelectorAll('[data-upi]'), function (b) {
    var input = document.querySelector(b.dataset.upiFor), box = b.querySelector('.pt-upi-qr'), last = null;
    function draw() {
      var v = Math.round((parseFloat(input && input.value) || 0) * 100) / 100,
          min = parseFloat(input && input.min) || 0, ok = v > 0 && v >= min - 0.004;
      b.classList.toggle('off', !ok);
      var url = link(b, ok ? v : 0);
      b.dataset.link = url;
      if (url !== last) { box.innerHTML = svg(url); last = url; }
      [].forEach.call(b.querySelectorAll('[data-upi-amt]'), function (x) { x.textContent = ok ? fmt(v) : (min > 0 ? 'at least ' + fmt(min) : 'the amount'); });
      [].forEach.call(b.querySelectorAll('[data-app]'), function (x) { x.href = appLink(x.dataset.app, url); });
    }
    if (input) { input.addEventListener('input', draw); input.addEventListener('change', draw); }
    draw();
  });
})();
