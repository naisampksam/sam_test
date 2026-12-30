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
    if (ok) { S().setProduct(sel.value, cols.dataset.color); limitSleeves(); }
  }
  sel.addEventListener('change', drawColors);
  cols.addEventListener('change', function (e) { if (e.target.name === 'color') { cols.dataset.color = e.target.value; sync(); } });
  // Step 1 picture cards: a tap picks the T-shirt (the hidden select), then the colours show; a colour tap goes on to
  // Step 2 (the designer) on a phone
  var tees = document.getElementById('pdTees');
  function markTee() { if (tees) [].forEach.call(tees.querySelectorAll('[data-tee]'), function (b) { var on = b.dataset.tee === sel.value; b.classList.toggle('on', on); b.setAttribute('aria-checked', on ? 'true' : 'false'); }); }
  if (tees) {
    tees.addEventListener('click', function (e) {
      var b = e.target.closest('[data-tee]'); if (!b) return;
      sel.value = b.dataset.tee; sel.dispatchEvent(new Event('change', { bubbles: true })); markTee();
      var head = document.getElementById('pdColHead'); if (head && window.innerWidth < 900) head.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
    sel.addEventListener('change', markTee);
    cols.addEventListener('click', function (e) {
      if (!e.target.closest('.pt-sw') || window.innerWidth >= 900) return;
      setTimeout(function () { var st = document.getElementById('pdStep2'); if (st) st.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 250);
    });
    markTee();
  }

  // Print size and design go together. The size of each side is picked (Pocket … A2) — in the studio or in the
  // Front / Back / Sleeve boxes — and the design on the mock-up takes that size. When the design itself changes (more
  // text, a second picture, copy to back), the boxes follow it. Sleeves: left / right sleeve designs set the Sleeve
  // print (Left, Right or Both) and one Sleeve size for both.
  var fromDesign = false; // true while the boxes are being set from the design (not picked by the partner)
  var prints = form.querySelector('[data-prints]');
  var box = function (k) { return prints ? prints.querySelector('[data-' + k + ']') : null; };
  var BOX = { front: 'pf', back: 'pb', left: 'ssz', right: 'ssz' };
  // both sleeves: the right sleeve has its own box (ssz2, empty = the same size as the left)
  var both = function () { return ((box('sd') || {}).value || '') === 'B'; };
  var boxKey = function (pos) { return pos === 'right' && both() && box('ssz2') ? 'ssz2' : BOX[pos]; };
  var sideSize = function (pos) { var k = boxKey(pos), v = (box(k) || {}).value || ''; return k === 'ssz2' && !v ? (box('ssz') || {}).value || '' : v; };
  var DEF = { front: 'A4', back: 'A4', left: 'Logo', right: 'Logo' };
  var real = function (v) { return !!v && v !== 'none'; };
  var picked = {}; // boxes whose size the partner chose (or that were saved): a new design takes that size
  ['pf', 'pb', 'ssz'].forEach(function (k) { var s0 = prints && prints.querySelector('[data-' + k + ']'); if (s0 && real(s0.value)) picked[k] = true; });
  var sizeOf = function (v) { var o = prints && prints.querySelector('[data-pf] option[value="' + v + '"]'); return o ? o.value : ''; };
  var keyFor = function (v) { var u = String(v || '').toUpperCase(); return u === 'LOGO' || u === 'POCKET' ? (sizeOf('Logo') || sizeOf('Pocket') || v) : (sizeOf(u) || v); };
  var note = document.createElement('p'); note.className = 'pt-hint pt-sizenote'; note.hidden = true;
  if (prints) prints.after(note);
  function sizeNote(t) { note.textContent = t; note.hidden = false; clearTimeout(sizeNote.t); sizeNote.t = setTimeout(function () { note.hidden = true; }, 6000); }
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
  var sizing = 0; // while a design is being resized to a picked size, the boxes are not read back from it
  var RANK = ['LOGO', 'POCKET', 'A6', 'A5', 'A4', 'A3', 'A2'];
  var rank = function (v) { var i = RANK.indexOf(String(v || '').toUpperCase()); return i < 0 ? 99 : Math.max(0, i - 1); };
  // A sleeve takes at most the biggest size that fits it on this T-shirt: bigger sizes can't be chosen
  function sleeveMax() { return S() && S().maxSize && S().has(sel.value) ? S().maxSize('left') : ''; }
  function limitSleeves() {
    var mx = sleeveMax(); if (!mx || !prints) return;
    ['ssz', 'ssz2'].forEach(function (k) {
      var s0 = box(k); if (!s0) return;
      [].forEach.call(s0.options, function (o) { if (real(o.value)) o.disabled = rank(o.value) > rank(mx); });
      if (real(s0.value) && rank(s0.value) > rank(mx)) { s0.value = keyFor(mx); flash(s0); quietChange(s0); }
    });
  }
  function autoSize() {
    if (!S() || !S().printSizes || !prints || upload() || sizing) return;
    var sz = S().printSizes(), changed = [];
    ['front', 'back'].forEach(function (pos) {
      var m = sz[pos], s = box(BOX[pos]); if (!m || !s) return;
      var k = keyFor(m.size); if (s.value !== k) { s.value = k; flash(s); changed.push(s); }
    });
    if (sz.front && !sz.back) { var b = box('pb'); if (b && !b.value) { b.value = 'none'; changed.push(b); } }
    var sl = ['left', 'right'].filter(function (x) { return sz[x]; });
    if (sl.length) {
      sl.forEach(addSleeve);
      // one sleeve: its size in the sleeve box; both: left in the sleeve box, right in its own (empty when the same)
      var first = keyFor(sz[sl[0]].size), ss = box('ssz');
      if (ss && ss.value !== first) { ss.value = first; flash(ss); changed.push(ss); }
      var s2 = box('ssz2');
      if (s2 && sl.length === 2) { var r = keyFor(sz.right.size), want = r === first ? '' : r; if (s2.value !== want) { s2.value = want; flash(s2); changed.push(s2); } }
    }
    changed.forEach(quietChange);
  }
  // studio ↔ form
  function hook() {
    if (!S()) return false;
    S().onChange = autoSize;
    limitSleeves();
    // the size buttons shown in the studio for a side: the choices of its box, and the one chosen
    S().sizeChoices = function (pos) {
      var s = box(boxKey(pos)); if (!s || upload()) return null;
      var mx = pos === 'left' || pos === 'right' ? sleeveMax() : '';
      var list = [].filter.call(s.options, function (o) { return real(o.value) && (!mx || rank(o.value) <= rank(mx)); }).map(function (o) { return [o.value, o.textContent.replace(/\s*\(.*$/, '').replace('Pocket / Logo', 'Pocket')]; });
      return { list: list, cur: sideSize(pos) };
    };
    // a size picked in the studio (or by a place like Left chest): set the box, then resize the design
    S().pickSize = function (pos, key, after) {
      if (pos === 'left' || pos === 'right') addSleeve(pos);
      var k = boxKey(pos), s = box(k); if (!s) { if (after) after(); return; }
      key = keyFor(key); picked[k] = true;
      var mx = (pos === 'left' || pos === 'right') && sleeveMax(); if (mx && rank(key) > rank(mx)) key = keyFor(mx);
      var val = k === 'ssz2' && key === (box('ssz') || {}).value ? '' : key; // the right sleeve the same as the left: “Same as left”
      if (s.value !== val) { s.value = val; flash(s); quietChange(s); }
      fit(pos, key, after);
    };
    // the first design on a side gets the size in its box, or the usual one (A4 front / back, Pocket on a sleeve)
    S().onAdd = function (pos) {
      if (pos === 'left' || pos === 'right') addSleeve(pos);
      var k = boxKey(pos), key = picked[k === 'ssz2' ? 'ssz' : k] && real(sideSize(pos)) ? sideSize(pos) : DEF[pos];
      // the second sleeve starts the same as the first (the box may already show what it measured while being added)
      if (k === 'ssz2' && real((box('ssz') || {}).value)) key = box('ssz').value;
      S().pickSize(pos, key);
    };
    return true;
  }
  // resize the design of a side; sleeves: each sleeve with a design takes its own size
  function fit(pos, key, after) {
    var list = sidesWith(pos); if (!list.length) { if (after) after(); return; }
    sizing++;
    var done = false, end = function () {
      if (!done) { done = true; sizing = Math.max(0, sizing - 1); }
      if (!sizing) { // the box follows what the design really is (a wide design may not reach A6 on a narrow sleeve)
        var want = pos === 'left' || pos === 'right' ? sideSize(pos) : key;
        autoSize();
        var got = pos === 'left' || pos === 'right' ? sideSize(pos) : (box(BOX[pos]) || {}).value;
        if (want && got && rank(got) < rank(want)) sizeNote('This design fits ' + (pos === 'left' || pos === 'right' ? 'the sleeve' : 'there') + ' only up to ' + (String(got).toUpperCase() === 'LOGO' ? 'Pocket' : got) + ' — the size is set to that.');
      }
      if (after) after();
    };
    setTimeout(function () { if (!done) { done = true; sizing = Math.max(0, sizing - 1); } }, 2500); // never stays stuck
    list.forEach(function (x, i) { if (!S().fitSize(x, x === 'left' || x === 'right' ? (sideSize(x) || key) : key, i === list.length - 1 ? end : null) && i === list.length - 1) end(); });
  }
  if (!hook()) window.addEventListener('load', hook);
  // A size picked in the Front / Back / Sleeve size boxes resizes that side's design on the mock-up.
  if (prints) prints.addEventListener('change', function (e) {
    if (fromDesign || !S() || !S().fitSize || upload()) return; // only the partner's own choice
    var t = e.target, pos = t.matches('[data-pf]') ? 'front' : t.matches('[data-pb]') ? 'back' : t.matches('[data-ssz], [data-ssz2]') ? 'left' : '';
    if (!pos) return;
    var k = t.matches('[data-ssz2]') ? 'ssz2' : BOX[pos];
    picked[k] = real(t.value) || k === 'ssz2';
    if (real(t.value) || k === 'ssz2') fit(pos, t.value);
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
    if (box('sd') && box('sd').value) pr.push(box('ssz2') && box('ssz2').value && both() ? 'Left sleeve ' + txt(box('ssz')) + ' · Right sleeve ' + txt(box('ssz2'))
      : txt(box('sd')) + (box('ssz') && box('ssz').value ? ' ' + txt(box('ssz')) : ''));
    if (pr.length) lines.push('Print: ' + pr.join(' · '));
    if (val('print_link')) lines.push('Print file: ' + val('print_link'));
    if (val('note')) lines.push('Note: ' + val('note'));
    lines.push('I will send my design / logo here.');
    help.href = help.dataset.base + encodeURIComponent('\n' + lines.join('\n'));
  });
  drawColors(); mode();
})();
