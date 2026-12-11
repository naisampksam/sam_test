// Partner product form (Designs): T-shirt + colour drive the Design Studio (assets/studio/studio.js), where the
// partner places their design / text on the real T-shirt photo. On saving, the studio's finished mock-ups go along
// as small pictures (made[]); the art itself never leaves the phone. Or ready photos are uploaded instead.
(function () {
  var form = document.getElementById('newDesign');
  if (!form) return;
  var CAT = JSON.parse(form.dataset.catalog || '[]'), byKey = {};
  CAT.forEach(function (g) { g.products.forEach(function (p) { byKey[g.gsm + '|' + p.name] = p; }); });
  var esc = function (s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var sel = document.getElementById('pdTshirt'), cols = document.getElementById('pdColors'), sizes = document.getElementById('pdSizes');
  var studio = document.querySelector('[data-studio]'), pick = document.getElementById('pdPick');
  var S = function () { return window.ptStudio; };

  function drawColors() {
    var p = byKey[sel.value], cur = cols.dataset.color;
    if (!p) { cols.innerHTML = '<p class="pt-hint">Choose the T-shirt to see its colours.</p>'; sizes.hidden = true; sync(); return; }
    // a colour is always chosen (the first one until they tap another), so the designer shows straight away
    if (!p.colors.some(function (c) { return c.name === cur; })) cur = p.colors.length ? p.colors[0].name : '';
    cols.innerHTML = p.colors.map(function (c) {
      return '<label class="pt-sw" title="' + esc(c.name) + '"><input type="radio" name="color" value="' + esc(c.name) + '"' + (cur === c.name ? ' checked' : '') + ' required>'
        + '<i style="--c:' + esc(c.hex || '#ccc') + '"></i><span>' + esc(c.name) + '</span></label>'; }).join('') || '<p class="pt-hint">No colours for this T-shirt.</p>';
    sizes.textContent = 'Sizes: ' + p.sizes.join(', ') + ' — you choose sizes in each order.'; sizes.hidden = !p.sizes.length;
    cols.dataset.color = cur;
    sync();
  }
  // The studio shows the chosen T-shirt in the chosen colour.
  function sync() {
    var ok = !!(S() && S().has(sel.value) && cols.dataset.color);
    if (studio) studio.hidden = !ok;
    pick.hidden = ok || !studio;
    if (ok) S().setProduct(sel.value, cols.dataset.color);
  }
  sel.addEventListener('change', drawColors);
  cols.addEventListener('change', function (e) { if (e.target.name === 'color') { cols.dataset.color = e.target.value; sync(); } });

  // The print size follows the design: the studio measures it, the Front / Back print boxes are set to match
  // (they can still be changed). A side with no design is left as chosen.
  var fromDesign = false; // true while the sizes are being set from the design (not picked by the partner)
  var hint = document.createElement('p'); hint.className = 'pt-hint pt-autosize'; hint.hidden = true;
  var prints = form.querySelector('[data-prints]'); if (prints) prints.after(hint);
  function autoSize() {
    if (!S() || !S().printSizes || !prints || upload()) return;
    var sz = S().printSizes(), parts = [], changed = false;
    [['front', '[data-pf]', 'Front'], ['back', '[data-pb]', 'Back']].forEach(function (x) {
      var m = sz[x[0]], s = prints.querySelector(x[1]);
      if (!m || !s) return;
      parts.push(x[2] + ' ' + m.w + ' × ' + m.h + ' in → ' + (m.size === 'Logo' ? 'Pocket' : m.size));
      if (s.value !== m.size) { s.value = m.size; changed = true; s.classList.remove('pt-flash'); void s.offsetWidth; s.classList.add('pt-flash'); }
    });
    if (sz.front && !sz.back) { var b = prints.querySelector('[data-pb]'); if (b && !b.value) { b.value = 'none'; changed = true; } }
    hint.textContent = parts.length ? 'Your design: ' + parts.join(' · ') + '. Print size set from it.' : '';
    hint.hidden = !parts.length;
    if (changed) { fromDesign = true; prints.querySelector('[data-pf]').dispatchEvent(new Event('change', { bubbles: true })); fromDesign = false; }
  }
  if (S()) S().onChange = autoSize; else window.addEventListener('load', function () { if (S()) S().onChange = autoSize; });
  // …and the other way: picking a size in Front / Back print resizes the design on the mock-up to that size.
  if (prints) prints.addEventListener('change', function (e) {
    if (fromDesign || !S() || !S().fitSize || upload()) return; // only the partner's own choice (not the one set from the design)
    var side = e.target.matches('[data-pf]') ? 'front' : e.target.matches('[data-pb]') ? 'back' : '';
    if (side && e.target.value && e.target.value !== 'none') S().fitSize(side, e.target.value);
  });

  // Make it here / Upload photos
  var make = document.getElementById('pdMake'), drop = document.getElementById('ptDrop');
  function upload() { return form.querySelector('[name=mk_mode]:checked').value === 'upload'; }
  var ups = document.getElementById('pdUps');
  function mode() { make.hidden = upload(); drop.hidden = !upload(); ups.hidden = !upload() || !ups.querySelector('.pt-up'); }
  form.addEventListener('change', function (e) { if (e.target.name === 'mk_mode') mode(); });
  // photos upload as soon as they are picked (assets/partner_upload.js) and show as tiles under the box
  ['dragenter', 'dragover'].forEach(function (t) { drop.addEventListener(t, function () { drop.classList.add('over'); }); });
  ['dragleave', 'drop'].forEach(function (t) { drop.addEventListener(t, function () { drop.classList.remove('over'); }); });

  // Saving: the studio's mock-ups go along when there is a design on it — or a plain T-shirt picture for a new
  // product that has no picture at all yet.
  var sending = false;
  form.addEventListener('submit', function (e) {
    if (sending || !S() || !studio || studio.hidden || upload()) return;
    var saved = form.querySelectorAll('[name="remove_img[]"]').length, files = ups.querySelectorAll('.pt-up').length;
    if (!S().layers() && (saved || files)) return; // nothing designed: keep what is there (a plain picture only for a new product)
    e.preventDefault();
    var btn = form.querySelector('.pt-actions .pt-btn.filled'), label = btn.textContent;
    btn.disabled = true; btn.textContent = 'Making the mock-up…';
    S().mockups().then(function (urls) {
      var out = document.getElementById('pdMade'); out.innerHTML = '';
      urls.forEach(function (u) { var i = document.createElement('input'); i.type = 'hidden'; i.name = 'made[]'; i.value = u; out.appendChild(i); });
      sending = true; btn.disabled = false; btn.textContent = label;
      form.submit();
    }, function () { btn.disabled = false; btn.textContent = label; sending = true; form.submit(); });
  });
  drawColors(); mode();
})();
