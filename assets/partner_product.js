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
    // a second, separate design on the front / back: its own size box shows (and goes when there is one design)
    [['front', 'pf2'], ['back', 'pb2']].forEach(function (x) {
      var m = sz[x[0]], s2 = box(x[1]), w = prints.querySelector('[data-' + x[1] + '-wrap]'); if (!s2 || !w) return;
      var want = m && m.size2 ? keyFor(m.size2) : '';
      if (s2.value !== want) { s2.value = want; if (want) flash(s2); changed.push(s2); }
      w.hidden = !want;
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
    // print sizes are picked in one place: the Front / Back / Sleeve boxes in step 1 (not in the designer)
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
  function fit(pos, key, after, piece) {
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
    list.forEach(function (x, i) { if (!S().fitSize(x, x === 'left' || x === 'right' ? (sideSize(x) || key) : key, i === list.length - 1 ? end : null, piece) && i === list.length - 1) end(); });
  }
  if (!hook()) window.addEventListener('load', hook);
  // Custom size (next to the size boxes): pick the design, type its width — the height follows its shape, with the size
  // it is priced as; “Set width” resizes it on the mock-up and the size box follows
  if (prints) {
    var cz = document.createElement('div'); cz.className = 'pt-custom';
    cz.innerHTML = '<button type="button" class="pt-linkbtn" data-cz-open>Custom size? Tap here</button>'
      + '<div class="pt-custom-row" data-cz hidden><select data-cz-side aria-label="Which design"></select>'
      + '<label>Width <input type="number" step="0.1" min="0.5" inputmode="decimal" data-cz-w aria-label="Width in inches"> in</label>'
      + '<span class="pt-hint" data-cz-h></span><button type="button" class="pt-btn tinted pt-small" data-cz-set>Set width</button><span class="pt-hint" data-cz-note></span></div>';
    prints.after(cz);
    var NAMES = { front: 'Front', back: 'Back', left: 'Left sleeve', right: 'Right sleeve' };
    var czOpts = function () {
      var o = [];
      ['front', 'back', 'left', 'right'].forEach(function (pos) {
        var ps = S() && S().pieceSizes ? S().pieceSizes(pos) : [];
        ps.forEach(function (pc, i) { o.push([pos + '|' + i, NAMES[pos] + (ps.length > 1 ? (i ? ' — 2nd design' : ' — main design') : ''), pc]); });
      });
      return o;
    };
    var czCur = function () { var v = cz.querySelector('[data-cz-side]').value.split('|'); return { pos: v[0], i: +v[1] }; };
    var czHint = function () {
      var c = czCur(), ps = S() && S().pieceSizes ? S().pieceSizes(c.pos) : [], pc = ps[c.i], w = parseFloat(String(cz.querySelector('[data-cz-w]').value).replace(',', '.'));
      cz.querySelector('[data-cz-h]').textContent = pc && w > 0 ? '× ' + (Math.round(pc.h * w / pc.w * 10) / 10).toFixed(1) + ' in high · priced as ' + S().sizeName(w, pc.h * w / pc.w) : '';
    };
    var czFill = function () {
      var o = czOpts(), sideSel = cz.querySelector('[data-cz-side]'), note = cz.querySelector('[data-cz-note]');
      sideSel.innerHTML = o.map(function (x) { return '<option value="' + x[0] + '">' + esc(x[1]) + '</option>'; }).join('');
      note.textContent = o.length ? '' : 'Add your design in step 2 first.';
      var c = o[0]; cz.querySelector('[data-cz-w]').value = c ? (Math.round(c[2].w * 10) / 10).toFixed(1) : ''; czHint();
    };
    cz.addEventListener('click', function (e) {
      if (e.target.closest('[data-cz-open]')) { var r = cz.querySelector('[data-cz]'); r.hidden = !r.hidden; if (!r.hidden) czFill(); return; }
      if (!e.target.closest('[data-cz-set]')) return;
      var c = czCur(), w = parseFloat(String(cz.querySelector('[data-cz-w]').value).replace(',', '.')), note = cz.querySelector('[data-cz-note]');
      if (!(w >= 0.5) || !c.pos) { note.textContent = 'Type the width in inches, e.g. 7.5'; return; }
      var ps = S().pieceSizes(c.pos), piece = (c.pos === 'front' || c.pos === 'back') && ps.length > 1 ? c.i : undefined;
      S().setWidth(c.pos, w, function (got, capped) { note.textContent = capped ? 'Wider than the print area — set to ' + got.toFixed(1) + ' in, the most that fits.' : '✓ Set'; czHint(); }, piece);
    });
    cz.addEventListener('input', function (e) { if (e.target.matches('[data-cz-w]')) czHint(); });
    cz.addEventListener('change', function (e) {
      if (!e.target.matches('[data-cz-side]')) return;
      var c = czCur(), pc = (S().pieceSizes(c.pos) || [])[c.i]; cz.querySelector('[data-cz-w]').value = pc ? (Math.round(pc.w * 10) / 10).toFixed(1) : ''; czHint();
    });
  }
  // A size picked in the Front / Back / Sleeve size boxes resizes that side's design on the mock-up.
  if (prints) prints.addEventListener('change', function (e) {
    if (fromDesign || !S() || !S().fitSize || upload()) return; // only the partner's own choice
    var t = e.target, pos = t.matches('[data-pf], [data-pf2]') ? 'front' : t.matches('[data-pb], [data-pb2]') ? 'back' : t.matches('[data-ssz], [data-ssz2]') ? 'left' : '';
    if (!pos) return;
    if (t.matches('[data-pf2], [data-pb2]')) { if (real(t.value)) fit(pos, t.value, null, 1); return; } // the second design on that side
    if (pos === 'front' || pos === 'back') { picked[BOX[pos]] = real(t.value); if (real(t.value)) fit(pos, t.value, null, 0); return; }
    var k = t.matches('[data-ssz2]') ? 'ssz2' : BOX[pos];
    picked[k] = real(t.value) || k === 'ssz2';
    if (real(t.value) || k === 'ssz2') fit(pos, t.value);
  });

  // Make it here / Upload photos
  var make = document.getElementById('pdMake'), drop = document.getElementById('ptDrop');
  function upload() { return form.querySelector('[name=mk_mode]:checked').value === 'upload'; }
  var ups = document.getElementById('pdUps');
  function mode() { make.hidden = upload(); drop.hidden = !upload(); ups.hidden = !upload() || !ups.querySelector('.pt-up');
    form.querySelectorAll('.pt-mkc').forEach(function (c) { var on = (c.dataset.mk === 'upload') === upload(); c.classList.toggle('on', on); c.setAttribute('aria-pressed', on ? 'true' : 'false'); }); }
  // step 2: two choices — make it here (the designer) or upload ready mock-up photos
  form.addEventListener('click', function (e) {
    var b = e.target.closest('[data-mk]'); if (!b) return;
    var r = form.querySelector('[name=mk_mode][value="' + b.dataset.mk + '"]'); if (r) { r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); }
  });
  form.addEventListener('change', function (e) { if (e.target.name === 'mk_mode') mode(); });
  // photos upload as soon as they are picked (assets/partner_upload.js) and show as tiles under the box
  ['dragenter', 'dragover'].forEach(function (t) { drop.addEventListener(t, function () { drop.classList.add('over'); }); });
  ['dragleave', 'drop'].forEach(function (t) { drop.addEventListener(t, function () { drop.classList.remove('over'); }); });

  // Saving: the studio's mock-ups go along when there is a design on it. A mock-up is needed: made here (a design on
  // the T-shirt), or uploaded photos, or the pictures the product already has.
  var sending = false;
  function mockErr(show) {
    var m = document.getElementById('pdMockErr');
    if (!m) { m = document.createElement('p'); m.id = 'pdMockErr'; m.className = 'pt-hint err'; m.textContent = 'Add a mock-up: make it here (put your design on the T-shirt), or upload your mock-up photos.'; var h = document.getElementById('pdStep2'); h.parentNode.insertBefore(m, h.nextSibling); }
    m.hidden = !show; if (show) m.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
  form.addEventListener('submit', function (e) {
    if (sending || !S() || !studio) return;
    var saved = form.querySelectorAll('[name="remove_img[]"]').length, removed = form.querySelectorAll('[name="remove_img[]"]:checked').length, files = ups.querySelectorAll('.pt-up').length;
    var have = saved - removed + files;
    if (studio.hidden || upload()) { // “I already have mock-up photos”
      if (!have) { e.preventDefault(); e.stopImmediatePropagation(); mockErr(true); }
      return;
    }
    if (!S().layers()) {
      if (have) return; // nothing designed here: keep the pictures it has
      e.preventDefault(); e.stopImmediatePropagation(); mockErr(true); return;
    }
    mockErr(false);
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
