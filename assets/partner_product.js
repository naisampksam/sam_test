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

  // Print size and design go together. The size of each side is picked (Pocket … A2) — in the studio or in the
  // Front / Back / Sleeve boxes — and the design on the mock-up takes that size. When the design itself changes (more
  // text, a second picture, copy to back), the boxes follow it. Sleeves: left / right sleeve designs set the Sleeve
  // print (Left, Right or Both) and one Sleeve size for both.
  var fromDesign = false; // true while the boxes are being set from the design (not picked by the partner)
  var prints = form.querySelector('[data-prints]');
  var box = function (k) { return prints ? prints.querySelector('[data-' + k + ']') : null; };
  var BOX = { front: 'pf', back: 'pb', left: 'ssz', right: 'ssz' };
  var DEF = { front: 'A4', back: 'A4', left: 'Logo', right: 'Logo' };
  var real = function (v) { return !!v && v !== 'none'; };
  var picked = {}; // boxes whose size the partner chose (or that were saved): a new design takes that size
  ['pf', 'pb', 'ssz'].forEach(function (k) { var s0 = prints && prints.querySelector('[data-' + k + ']'); if (s0 && real(s0.value)) picked[k] = true; });
  var sizeOf = function (v) { var o = prints && prints.querySelector('[data-pf] option[value="' + v + '"]'); return o ? o.value : ''; };
  var keyFor = function (v) { var u = String(v || '').toUpperCase(); return u === 'LOGO' || u === 'POCKET' ? (sizeOf('Logo') || sizeOf('Pocket') || v) : (sizeOf(u) || v); };
  function flash(s) { s.classList.remove('pt-flash'); void s.offsetWidth; s.classList.add('pt-flash'); }
  function quietChange(s) { fromDesign = true; s.dispatchEvent(new Event('change', { bubbles: true })); fromDesign = false; }
  // which sleeves the Sleeve print box covers
  function sleeveHas(side) { var v = (box('sd') || {}).value || ''; return v === 'B' || v === (side === 'left' ? 'L' : 'R'); }
  function addSleeve(side) {
    var sd = box('sd'); if (!sd || sleeveHas(side)) return;
    sd.value = sd.value ? 'B' : (side === 'left' ? 'L' : 'R'); flash(sd); quietChange(sd);
  }
  function sidesWith(pos) {
    var lay = (S() && S().state) ? S().state.layers : [];
    var on = function (p) { return lay.some(function (l) { return l.pos === p; }); };
    return pos === 'left' || pos === 'right' ? ['left', 'right'].filter(on) : (on(pos) ? [pos] : []);
  }
  function autoSize() {
    if (!S() || !S().printSizes || !prints || upload()) return;
    var sz = S().printSizes(), changed = [];
    ['front', 'back'].forEach(function (pos) {
      var m = sz[pos], s = box(BOX[pos]); if (!m || !s) return;
      var k = keyFor(m.size); if (s.value !== k) { s.value = k; flash(s); changed.push(s); }
    });
    if (sz.front && !sz.back) { var b = box('pb'); if (b && !b.value) { b.value = 'none'; changed.push(b); } }
    var sl = ['left', 'right'].filter(function (x) { return sz[x]; });
    if (sl.length) {
      sl.forEach(addSleeve);
      var rank = ['LOGO', 'POCKET', 'A6', 'A5', 'A4', 'A3', 'A2'], big = sl.map(function (x) { return keyFor(sz[x].size); }).sort(function (a, b) { return rank.indexOf(String(b).toUpperCase()) - rank.indexOf(String(a).toUpperCase()); })[0];
      var ss = box('ssz'); if (ss && ss.value !== big) { ss.value = big; flash(ss); changed.push(ss); }
    }
    changed.forEach(quietChange);
  }
  // studio ↔ form
  function hook() {
    if (!S()) return false;
    S().onChange = autoSize;
    // the size buttons shown in the studio for a side: the choices of its box, and the one chosen
    S().sizeChoices = function (pos) {
      var s = box(BOX[pos]); if (!s || upload()) return null;
      var list = [].filter.call(s.options, function (o) { return real(o.value); }).map(function (o) { return [o.value, o.textContent.replace(/\s*\(.*$/, '').replace('Pocket / Logo', 'Pocket')]; });
      return { list: list, cur: s.value };
    };
    // a size picked in the studio (or by a place like Left chest): set the box, then resize the design
    S().pickSize = function (pos, key, after) {
      var s = box(BOX[pos]); if (!s) { if (after) after(); return; }
      if (pos === 'left' || pos === 'right') addSleeve(pos);
      key = keyFor(key); picked[BOX[pos]] = true; if (s.value !== key) { s.value = key; flash(s); quietChange(s); }
      fit(pos, key, after);
    };
    // the first design on a side gets the size in its box, or the usual one (A4 front / back, Pocket on a sleeve)
    S().onAdd = function (pos) {
      var s = box(BOX[pos]), key = s && picked[BOX[pos]] && real(s.value) ? s.value : DEF[pos];
      S().pickSize(pos, key);
    };
    return true;
  }
  function fit(pos, key, after) {
    var list = sidesWith(pos); if (!list.length) { if (after) after(); return; }
    list.forEach(function (x, i) { S().fitSize(x, key, i === list.length - 1 ? after : null); });
  }
  if (!hook()) window.addEventListener('load', hook);
  // A size picked in the Front / Back / Sleeve size boxes resizes that side's design on the mock-up.
  if (prints) prints.addEventListener('change', function (e) {
    if (fromDesign || !S() || !S().fitSize || upload()) return; // only the partner's own choice
    var t = e.target, pos = t.matches('[data-pf]') ? 'front' : t.matches('[data-pb]') ? 'back' : t.matches('[data-ssz]') ? 'left' : '';
    if (pos) picked[BOX[pos]] = real(t.value);
    if (pos && real(t.value)) fit(pos, t.value);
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
  // "Need help? WhatsApp Looma": the chat opens with what is filled in so far, so Looma can make the product with them.
  var help = document.getElementById('pdHelp');
  if (help) help.addEventListener('click', function () {
    var txt = function (el) { return el && el.selectedIndex >= 0 && el.value ? el.options[el.selectedIndex].textContent.trim() : ''; };
    var val = function (n) { var el = form.querySelector('[name="' + n + '"]'); return el ? String(el.value || '').trim() : ''; };
    var col = form.querySelector('[name=color]:checked'), lines = [];
    if (val('name')) lines.push('Product name: ' + val('name'));
    if (txt(sel)) lines.push('T-shirt: ' + txt(sel) + (col ? ' · ' + col.value : ''));
    var pr = [];
    if (box('pf') && real(box('pf').value)) pr.push('Front ' + txt(box('pf')));
    if (box('pb') && real(box('pb').value)) pr.push('Back ' + txt(box('pb')));
    if (box('sd') && box('sd').value) pr.push(txt(box('sd')) + (box('ssz') && box('ssz').value ? ' ' + txt(box('ssz')) : ''));
    if (pr.length) lines.push('Print: ' + pr.join(' · '));
    if (val('print_link')) lines.push('Print file: ' + val('print_link'));
    if (val('note')) lines.push('Note: ' + val('note'));
    lines.push('I will send my design / logo here.');
    help.href = help.dataset.base + encodeURIComponent('\n' + lines.join('\n'));
  });
  drawColors(); mode();
})();
