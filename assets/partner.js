// Partner order form: each line = tap a design picture, pick the T-shirt, tap a colour, then + on the sizes.
// Also: a returning customer's address from their mobile, live T-shirt count.
(function () {
  var form = document.getElementById('ptForm');
  if (!form) return;
  var CAT = JSON.parse(form.dataset.catalog || '[]'), DES = JSON.parse(form.dataset.designs || '[]');
  var LINES = JSON.parse(form.dataset.lines || '[]');
  var STOCK = JSON.parse(form.dataset.stock || '{"return":{},"blank":{}}');
  var hasReturn = Object.keys(STOCK['return'] || {}).length > 0, hasBlank = Object.keys(STOCK.blank || {}).length > 0;
  // How many are left of a T-shirt in their returns (same design) / own blanks, or null for a new T-shirt.
  function left(src, design, pr, color, size) {
    if (src === 'return') return (STOCK['return'] || {})[[design || 0, pr.gsm, pr.p.name, color, size].join('|')] || 0;
    if (src === 'blank') return (STOCK.blank || {})[[0, pr.gsm, pr.p.name, color, size].join('|')] || 0;
    return null;
  }
  var box = document.getElementById('ptLines');
  var products = [], byKey = {};
  CAT.forEach(function (g) { g.products.forEach(function (p) { var k = g.gsm + '|' + p.name; byKey[k] = { key: k, gsm: g.gsm, p: p }; products.push(byKey[k]); }); });
  var esc = function (s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var seq = 0;
  var PICK = form.dataset.pick || '';
  /** Print choices of a line (front / back / sleeve): set them, or read them. Nothing is chosen for them unless given. */
  function setPrints(line, v, onlyEmpty) {
    if (!v) return;
    var b = line.querySelector('[data-prints]'); if (!b) return;
    ['pf', 'pb', 'sd', 'sm', 'ssz', 'ssz2', 'pf2', 'pb2'].forEach(function (k) { var s = b.querySelector('[data-' + k + ']'); if (s && v[k] !== undefined && v[k] !== '' && (!onlyEmpty || !s.value || (k === 'sm' && !b.querySelector('[data-sd]').value))) s.value = v[k]; });
    var sd = b.querySelector('[data-sd]').value, sm = b.querySelector('[data-sm]').value;
    b.querySelector('[data-sleeve]').hidden = !sd; b.querySelector('[data-sleeve-size]').hidden = !sd || sm === 'emb';
    if (window.ptSleeveUI) window.ptSleeveUI(b);
    ['pf2', 'pb2'].forEach(function (k) { var w = b.querySelector('[data-' + k + '-wrap]'), s = b.querySelector('[data-' + k + ']'); if (w && s) { if (!onlyEmpty) s.value = v[k] || ''; w.hidden = !s.value; } });
  }
  function getPrints(line) {
    var o = {}, b = line.querySelector('[data-prints]'); if (!b) return o;
    ['pf', 'pb', 'sd', 'sm', 'ssz', 'ssz2', 'pf2', 'pb2'].forEach(function (k) { var s = b.querySelector('[data-' + k + ']'); if (s) o[k] = s.value; });
    return o;
  }

  function lineHtml(n, ln) {
    var pr = byKey[ln.tshirt] || (products.length === 1 ? products[0] : null);
    var designs = DES.map(function (d) {
      return '<label class="pt-tile" data-n="' + esc(String(d.name).toLowerCase()) + '"><input type="radio" name="lines[' + n + '][design_id]" value="' + d.id + '"' + (String(ln.design_id) === String(d.id) ? ' checked' : '') + '>'
        + (d.thumb ? '<img src="' + esc(d.thumb) + '" alt="" loading="lazy">' : '<span class="pt-tile-ph">👕</span>') + '<span>' + esc(d.name) + '</span></label>';
    }).join('');
    var tsh = '<option value="">Choose…</option>' + products.map(function (x) {
      return '<option value="' + esc(x.key) + '"' + (pr && pr.key === x.key ? ' selected' : '') + '>' + esc(x.p.name + ' · ' + x.gsm) + '</option>'; }).join('');
    var src = ln.src || 'new';
    var srcs = (hasReturn || hasBlank || src !== 'new') ? '<div class="pt-seg pt-src" role="radiogroup" aria-label="Which T-shirt">'
      + [['new', 'New T-shirt'], ['return', 'From my returns'], ['blank', 'My own T-shirt']].filter(function (x) { return x[0] === 'new' || x[0] === src || (x[0] === 'return' ? hasReturn : hasBlank); })
        .map(function (x) { return '<label><input type="radio" name="lines[' + n + '][src]" value="' + x[0] + '"' + (src === x[0] ? ' checked' : '') + '><span>' + x[1] + '</span></label>'; }).join('') + '</div>' : '';
    return '<section class="pt-card pt-line" data-line="' + n + '">'
      + srcs
      + '<div class="pt-line-top"><b>Product</b><button type="button" class="pt-x" data-rm aria-label="Remove">Remove</button></div>'
      + '<div class="pt-psearch"><input type="search" class="pt-psq" placeholder="Search product name" aria-label="Search your products" autocomplete="off" enterkeyhint="search">'
      + (DES.length > 1 ? '<button type="button" class="pt-btn tinted pt-small" data-allp>▦ All</button>' : '')
      + '<a class="pt-btn tinted pt-small" href="' + esc(form.dataset.newdesign) + '">＋ New</a></div>'
      + '<p class="pt-hint pt-psq-hint"></p>'
      + '<div class="pt-tiles" role="radiogroup">' + designs + '</div>'
      + '<div class="pt-psum" hidden><i></i><span></span><button type="button" class="pt-btn plain pt-small" data-pedit>Edit</button></div>'
      + '<label class="pt-pick"><span>T-shirt</span><select name="lines[' + n + '][tshirt]" data-tshirt>' + tsh + '</select></label>'
      + '<div data-opts>' + optsHtml(n, pr, ln) + '</div>'
      + (src === 'return' ? '' : '<div class="pt-sub2">Print</div>' + PICK.replace(/__N__/g, n)) + '</section>';
  }
  /** Colours of a T-shirt the chosen product is made in (null = any). */
  function allowedCols(designId, key) {
    var d = desOf(designId); if (!d || !d.opts || !Object.keys(d.opts).length) return null;
    return d.opts[key] && d.opts[key].length ? d.opts[key] : (d.opts[key] ? null : []);
  }
  /** The product limits the T-shirts (others greyed out) and, made by Looma, shows its fixed print instead of size pickers. */
  function applyDesign(line) {
    var did = (line.querySelector('.pt-tile input:checked') || {}).value, d = desOf(did), sel = line.querySelector('[data-tshirt]');
    var keys = d && d.opts ? Object.keys(d.opts) : [];
    [].forEach.call(sel.options, function (o) { if (o.value) { o.disabled = keys.length > 0 && keys.indexOf(o.value) < 0; o.hidden = o.disabled; } });
    var pb = line.querySelector('[data-prints]'), fx = line.querySelector('.pt-fixedprint');
    if (pb) {
      var fixed = !!(d && d.fixed);
      pb.hidden = fixed; [].forEach.call(pb.querySelectorAll('select, input'), function (i) { i.disabled = fixed; });
      if (fixed && !fx) { fx = document.createElement('p'); fx.className = 'pt-fixedprint'; pb.before(fx); }
      if (fx) { fx.hidden = !fixed; fx.innerHTML = fixed ? '<span class="pt-badge-looma">Made by Looma</span> 🖨 ' + esc(d.fixed) : ''; }
    }
  }
  function optsHtml(n, pr, ln) {
    if (!pr) return '<p class="pt-hint">Choose the T-shirt to see its colours and sizes.</p>';
    var only = allowedCols(ln.design_id, pr.key);
    var cols = pr.p.colors.filter(function (c) { return !only || only.indexOf(c.name) >= 0; }).map(function (c) {
      return '<label class="pt-sw" title="' + esc(c.name) + '"><input type="radio" name="lines[' + n + '][color]" value="' + esc(c.name) + '"' + (ln.color === c.name ? ' checked' : '') + '>'
        + '<i style="--c:' + esc(c.hex || '#ccc') + '"></i><span>' + esc(c.name) + '</span></label>'; }).join('');
    var q = ln.qty || {};
    var src = ln.src || 'new';
    var sizes = pr.p.sizes.map(function (s) {
      var v = parseInt(q[s], 10) || 0;
      var l = ln.color ? left(src, ln.design_id, pr, ln.color, s) : (src === 'new' ? null : 0);
      if (l !== null && !l && !v) return '';
      return '<div class="pt-step' + (v ? ' on' : '') + '"' + (l !== null ? ' data-max="' + l + '"' : '') + '><b>' + esc(s) + (l !== null ? '<small>' + l + ' left</small>' : '') + '</b><div><button type="button" data-d="-1" aria-label="One less ' + esc(s) + '">−</button>'
        + '<input name="lines[' + n + '][qty][' + esc(s) + ']" value="' + v + '" inputmode="numeric" aria-label="' + esc(s) + ' quantity">'
        + '<button type="button" data-d="1" aria-label="One more ' + esc(s) + '">+</button></div></div>'; }).join('');
    var none = src !== 'new' && !sizes.replace(/\s/g, '');
    return '<div class="pt-colpart"><div class="pt-sub2">Colour</div><div class="pt-sws" role="radiogroup">' + cols + '</div></div><div class="pt-sub2">Sizes</div>'
      + (src !== 'new' && !ln.color ? '<p class="pt-hint">Tap the colour to see what is left.</p>' : none ? '<p class="pt-hint">None of this left in ' + (src === 'return' ? 'your returns' : 'your own T-shirts') + '.</p>' : '<div class="pt-steps-grid">' + sizes + '</div>');
  }
  // Product search: nothing is listed until the partner types part of the name; the chosen product stays shown.
  var MAX_HITS = 24;
  function findProducts(line) {
    var q = line.querySelector('.pt-psq').value.trim().toLowerCase(), words = q.split(/\s+/).filter(Boolean), hits = 0, chosen = null;
    [].forEach.call(line.querySelectorAll('.pt-tiles .pt-tile'), function (t) {
      var on = t.querySelector('input').checked, hit = words.length && words.every(function (w) { return t.dataset.n.indexOf(w) >= 0; });
      if (hit && !on) { hits++; if (hits > MAX_HITS) hit = false; }
      t.hidden = !(on || hit); t.classList.toggle('pt-chosen', on); if (on) chosen = t;
    });
    var hint = line.querySelector('.pt-psq-hint');
    hint.textContent = !words.length ? (chosen ? '' : 'Type the product name — matching products show here.')
      : !hits ? 'No product with “' + q + '”. Check the spelling, or tap ＋ New.' : hits > MAX_HITS ? 'Showing ' + MAX_HITS + ' — type more of the name.' : '';
    hint.hidden = !hint.textContent;
  }
  // A saved product brings its T-shirt and colour: the line shows them in one row, "Edit" opens the choices.
  function desOf(id) { return DES.filter(function (d) { return String(d.id) === String(id); })[0]; }
  function hexOf(pr, name) { var c = pr && pr.p.colors.filter(function (x) { return x.name === name; })[0]; return c && c.hex ? c.hex : '#ccc'; }
  function fix(line, on) {
    var sum = line.querySelector('.pt-psum'), pr = byKey[line.querySelector('[data-tshirt]').value], col = line.querySelector('.pt-sw input:checked');
    on = on && pr && col;
    line.classList.toggle('fixed', !!on); sum.hidden = !on;
    if (on) {
      sum.querySelector('span').innerHTML = esc(pr.p.name + ' · ' + pr.gsm) + '<small>' + esc(col.value) + '</small>';
      sum.querySelector('i').style.setProperty('--c', hexOf(pr, col.value));
    }
  }
  function useProduct(line, d) {
    var n = line.dataset.line, sel = line.querySelector('[data-tshirt]');
    if (!d || !d.tshirt || !byKey[d.tshirt]) { fix(line, false); return; }
    var keep = {}; [].forEach.call(line.querySelectorAll('.pt-step input'), function (i) { keep[i.name.replace(/.*\[(.+)\]$/, '$1')] = i.value; });
    var src = (line.querySelector('.pt-src input:checked') || { value: 'new' }).value;
    sel.value = d.tshirt;
    line.querySelector('[data-opts]').innerHTML = optsHtml(n, byKey[d.tshirt], { color: d.color, qty: keep, src: src, design_id: d.id });
    setPrints(line, d.usual, true); // the product's usual print, where nothing is chosen yet
    applyDesign(line);
    fix(line, true);
  }
  function add(ln) {
    var n = seq++;
    ln = ln || {};
    box.insertAdjacentHTML('beforeend', lineHtml(n, ln));
    var line = box.lastElementChild;
    setPrints(line, ln, false);
    // a single design is chosen for you
    if (DES.length === 1 && !ln.design_id) { var r = line.querySelector('.pt-tile input'); if (r) { r.checked = true; ln.design_id = r.value; } }
    findProducts(line);
    applyDesign(line);
    var d = desOf(ln.design_id);
    if (d && d.tshirt && (!ln.tshirt || (ln.tshirt === d.tshirt && (!ln.color || ln.color === d.color)))) useProduct(line, d);
    tidy();
    return line;
  }
  function tidy() {
    var all = box.querySelectorAll('[data-line]');
    [].forEach.call(all, function (l) { l.querySelector('[data-rm]').hidden = all.length < 2; });
    var n = 0;
    [].forEach.call(box.querySelectorAll('.pt-step input'), function (i) { n += Math.max(0, parseInt(i.value, 10) || 0); });
    document.getElementById('ptCount').textContent = n + ' T-shirt' + (n === 1 ? '' : 's');
  }
  // ---------------------------------------------------------------- live order total (the same price the order is charged, with GST)
  var qTimer = null, qSeq = 0, totalEl = document.getElementById('ptTotal');
  function quote() {
    clearTimeout(qTimer);
    qTimer = setTimeout(function () {
      if (!totalEl || !form.dataset.quote) return;
      var fd = new FormData(), my = ++qSeq;
      new FormData(form).forEach(function (v, k) { if (typeof v === 'string') fd.append(k, v); }); // the courier label file is not sent
      fetch(form.dataset.quote, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (q) {
        if (my !== qSeq) return;
        lastQ = q;
        totalEl.textContent = q.total > 0 ? 'Order total ' + inr(q.total) : '';
        totalEl.classList.toggle('has', q.total > 0);
        if (billDlg && billDlg.open) fillBill();
      }).catch(function () {});
    }, 350);
  }
  // tap the order total → the full bill, line by line (same as the bill Looma makes when the order is accepted)
  var lastQ = null, billDlg = null;
  function inr(n) { return '₹' + Number(n).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function fillBill() {
    var q = lastQ; if (!q || !billDlg) return;
    var rows = (q.lines || []).map(function (l) {
      return '<tr><td>' + esc(l.d) + (l.q !== 1 ? '<small>' + l.q + ' × ' + inr(l.r) + '</small>' : '') + '</td><td>' + inr(l.a) + '</td></tr>'; }).join('');
    var after = q.wallet !== null && q.wallet !== undefined ? q.wallet - q.total : null;
    billDlg.querySelector('.pt-bill-body').innerHTML = '<table class="pt-bill"><tbody>' + rows + '</tbody><tfoot>'
      + (q.gst_on ? '<tr><td>Before GST</td><td>' + inr(q.subtotal) + '</td></tr><tr><td>GST</td><td>' + inr(q.gst) + '</td></tr>' : '')
      + (Math.abs(q.round) >= 0.01 ? '<tr><td>Round off</td><td>' + (q.round > 0 ? '+' : '−') + inr(Math.abs(q.round)) + '</td></tr>' : '')
      + '<tr class="pt-bill-total"><td>Order total</td><td>' + inr(q.total) + '</td></tr></tfoot></table>'
      + (!q.pincode ? '<p class="pt-hint">Shipping is counted as outside Kerala until the customer’s pincode is typed.</p>' : '')
      + (after !== null ? '<p class="pt-bill-wallet">Wallet ' + inr(q.wallet) + (q.held > 0 ? ' <small>(after ' + inr(q.held) + ' held for your waiting orders)</small>' : '') + ' → after this order <b class="' + (after < 0 ? 'neg' : '') + '">' + (after < 0 ? '−' : '') + inr(Math.abs(after)) + '</b>' + (after < 0 ? '<br><small>Recharge ' + inr(-after) + ' so Looma can accept it.</small>' : '') + '</p>' : '');
  }
  if (totalEl) totalEl.addEventListener('click', function () {
    if (!lastQ || !(lastQ.total > 0)) return;
    if (!billDlg) {
      billDlg = document.createElement('dialog'); billDlg.className = 'pt-allp pt-billdlg'; billDlg.setAttribute('aria-label', 'Bill');
      billDlg.innerHTML = '<div class="pt-allp-h"><b>Bill for this order</b><button type="button" class="pt-btn plain pt-small" data-bill-x aria-label="Close">✕</button></div><div class="pt-bill-body"></div>';
      document.body.appendChild(billDlg);
      billDlg.addEventListener('click', function (e) { if (e.target === billDlg || e.target.closest('[data-bill-x]')) billDlg.close(); });
    }
    fillBill(); billDlg.showModal();
  });
  form.addEventListener('change', quote); form.addEventListener('input', function (e) { if (e.target.matches('[name=ship_pincode], [name=cod_amount], .pt-step input')) quote(); });
  box.addEventListener('click', function (e) { if (e.target.closest('[data-d], [data-rm]')) quote(); });
  document.getElementById('ptAddLine').addEventListener('click', quote);
  setTimeout(quote, 0);

  // ---------------------------------------------------------------- all products in a pop-up: tap one for this line
  // (one product per line — its sizes come next; another print = “Another product or colour”)
  var dlg = null, dlgLine = null;
  function openAll(line) {
    dlgLine = line;
    if (!dlg) {
      dlg = document.createElement('dialog'); dlg.className = 'pt-allp'; dlg.setAttribute('aria-label', 'Your products');
      dlg.innerHTML = '<div class="pt-allp-h"><b>Your products</b><button type="button" class="pt-btn plain pt-small" data-allp-x aria-label="Close">✕</button></div>'
        + '<input type="search" class="pt-allp-q" placeholder="Search" aria-label="Search your products" autocomplete="off">'
        + '<div class="pt-allp-grid">' + DES.map(function (d) {
          return '<button type="button" class="pt-allp-item" data-pick-des="' + d.id + '" data-n="' + esc(String(d.name).toLowerCase()) + '">'
            + (d.thumb ? '<img src="' + esc(d.thumb) + '" alt="" loading="lazy">' : '<span class="pt-tile-ph">👕</span>') + '<span>' + esc(d.name) + '</span>'
            + (d.fixed ? '<small class="pt-badge-looma">Made by Looma</small>' : '') + '</button>'; }).join('') + '</div>'
        + '<p class="pt-hint pt-allp-none" hidden>No product with that name.</p>';
      document.body.appendChild(dlg);
      dlg.addEventListener('click', function (e) {
        if (e.target === dlg || e.target.closest('[data-allp-x]')) { dlg.close(); return; }
        var b = e.target.closest('[data-pick-des]'); if (!b || !dlgLine) return;
        var r = dlgLine.querySelector('.pt-tile input[value="' + b.dataset.pickDes + '"]');
        if (r) { r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); }
        dlg.close();
        dlgLine.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
      });
      dlg.querySelector('.pt-allp-q').addEventListener('input', function () {
        var w = this.value.toLowerCase().trim().split(/\s+/).filter(Boolean), n = 0;
        [].forEach.call(dlg.querySelectorAll('[data-pick-des]'), function (b) { var ok = w.every(function (x) { return b.dataset.n.indexOf(x) >= 0; }); b.hidden = !ok; if (ok) n++; });
        dlg.querySelector('.pt-allp-none').hidden = n > 0;
      });
    }
    var cur = (line.querySelector('.pt-tile input:checked') || {}).value;
    [].forEach.call(dlg.querySelectorAll('[data-pick-des]'), function (b) { b.classList.toggle('on', b.dataset.pickDes === cur); });
    var q = dlg.querySelector('.pt-allp-q'); q.value = ''; q.dispatchEvent(new Event('input'));
    if (dlg.showModal) dlg.showModal(); else dlg.setAttribute('open', '');
  }

  // ---------------------------------------------------------------- unsent order kept on this phone (draft)
  var DKEY = form.dataset.draftKey, draft = null;
  function store(fn) { try { return fn(window.localStorage); } catch (e) { return null; } }
  if (form.dataset.draft === '1') draft = store(function (ls) { return JSON.parse(ls.getItem(DKEY) || 'null'); });
  if (draft && (!draft.t || Date.now() - draft.t > 7 * 864e5)) draft = null; // a week old: forget it
  (draft && draft.lines && draft.lines.length ? draft.lines : (LINES.length ? LINES : [{}])).forEach(function (ln) { add(ln); });
  document.getElementById('ptAddLine').addEventListener('click', function () {
    // a fresh line: the partner picks the product for it (search, or ▦ All)
    var el = add({});
    var q = el.querySelector('.pt-psq'); if (q) setTimeout(function () { q.focus({ preventScroll: true }); }, 300);
    el.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center' });
  });
  box.addEventListener('click', function (e) {
    var b = e.target.closest('[data-d]');
    if (b) {
      var st = b.closest('.pt-step'), mx = st.dataset.max !== undefined ? +st.dataset.max : (bulkOn() ? 5000 : 500);
      var inp = b.parentNode.querySelector('input'), v = Math.max(0, Math.min(mx, (parseInt(inp.value, 10) || 0) + +b.dataset.d));
      inp.value = v; b.closest('.pt-step').classList.toggle('on', v > 0); tidy();
      if (navigator.vibrate) navigator.vibrate(8);
      return;
    }
    if (e.target.closest('[data-pedit]')) { fix(e.target.closest('[data-line]'), false); return; }
    if (e.target.closest('[data-allp]')) { openAll(e.target.closest('[data-line]')); return; }
    if (e.target.closest('[data-rm]') && box.children.length > 1) { e.target.closest('[data-line]').remove(); tidy(); }
  });
  // T-shirt, colour, design or "which T-shirt" changed: redraw colours / sizes (with what is left), keeping the numbers.
  box.addEventListener('change', function (e) {
    if (!e.target.matches('[data-tshirt], .pt-sw input, .pt-tile input, .pt-src input')) return;
    var line = e.target.closest('[data-line]'), n = line.dataset.line;
    if (e.target.matches('.pt-tile input')) { line.querySelector('.pt-psq').value = ''; findProducts(line); applyDesign(line); var dd = desOf(e.target.value); if (dd && dd.tshirt && byKey[dd.tshirt]) { useProduct(line, dd); tidy(); return; } fix(line, false); }
    var src = (line.querySelector('.pt-src input:checked') || { value: 'new' }).value;
    if (e.target.matches('.pt-sw input') && src === 'new') return; // nothing depends on the colour
    var keep = {}; [].forEach.call(line.querySelectorAll('.pt-step input'), function (i) { keep[i.name.replace(/.*\[(.+)\]$/, '$1')] = i.value; });
    var col = line.querySelector('.pt-sw input:checked'), des = line.querySelector('.pt-tile input:checked');
    line.querySelector('[data-opts]').innerHTML = optsHtml(n, byKey[line.querySelector('[data-tshirt]').value], { color: col ? col.value : '', qty: keep, src: src, design_id: des ? des.value : 0 });
    tidy();
  });
  box.addEventListener('input', function (e) { if (e.target.matches('.pt-psq')) { findProducts(e.target.closest('[data-line]')); return; } if (e.target.matches('.pt-step input')) { e.target.closest('.pt-step').classList.toggle('on', (parseInt(e.target.value, 10) || 0) > 0); tidy(); } });
  box.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.matches('.pt-psq')) { e.preventDefault(); var f = e.target.closest('[data-line]').querySelector('.pt-tile:not([hidden]):not(.pt-chosen) input'); if (f) { f.checked = true; f.dispatchEvent(new Event('change', { bubbles: true })); } } });
  box.addEventListener('change', function (e) { if (e.target.classList && e.target.classList.contains('pt-miss') && e.target.value) e.target.classList.remove('pt-miss'); });
  box.addEventListener('focusin', function (e) { if (e.target.matches('.pt-step input')) e.target.select(); });

  // Deliver to: my customer / me (bulk order) — bulk fills the partner's own address, is prepaid, allows big quantities
  var ME = JSON.parse(form.dataset.me || '{}');
  function bulkOn() { var r = form.querySelector('[name=bulk]:checked'); return !!(r && r.value === '1'); }
  function dest(fill) {
    var on = bulkOn();
    [].forEach.call(form.querySelectorAll('.pt-cust-only'), function (x) { x.hidden = on; });
    [].forEach.call(form.querySelectorAll('.pt-bulk-only'), function (x) { x.hidden = !on; });
    if (on) {
      var pre = form.querySelector('[name=payment_type][value=prepaid]'); if (pre) pre.checked = true;
      form.querySelector('.pt-cod').hidden = true;
      if (fill) Object.keys(ME).forEach(function (k) { var f = form.elements[k]; if (f && ME[k]) { f.value = ME[k]; flash(f); } });
    } else if (fill) {
      Object.keys(ME).forEach(function (k) { var f = form.elements[k]; if (f && f.value === ME[k]) f.value = ''; });
    }
  }
  form.addEventListener('change', function (e) { if (e.target.name === 'bulk') dest(true); });
  dest(false);
  // Payment
  form.addEventListener('change', function (e) {
    if (e.target.name === 'payment_type') { var c = form.querySelector('.pt-cod'); c.hidden = e.target.value !== 'cod'; if (!c.hidden) c.querySelector('input').focus(); }
  });

  function flash(el) { el.classList.remove('pt-filled'); void el.offsetWidth; el.classList.add('pt-filled'); }
  function showKnown(t) { var k = document.getElementById('ptKnown'); k.textContent = t; k.hidden = !t; }

  // Returning customer: their last address, from this partner's own orders
  var phone = form.elements.ship_phone, lastLooked = '';
  phone.addEventListener('input', function () {
    var d = phone.value.replace(/\D/g, ''); if (d.length === 12 && d.indexOf('91') === 0) d = d.slice(2);
    if (d.length !== 10 || d === lastLooked || form.elements.ship_address.value.trim()) return;
    lastLooked = d;
    fetch(form.dataset.lookup + '?phone=' + d, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (c) {
      if (!c || !c.ship_address || form.elements.ship_address.value.trim()) return;
      ['ship_name', 'ship_address', 'landmark', 'ship_pincode', 'ship_phone2', 'ship_email'].forEach(function (k) { if (c[k] && !form.elements[k].value.trim()) { form.elements[k].value = c[k]; flash(form.elements[k]); } });
      showKnown('↺ Returning customer — address from their last order. Check it is still right.');
    }).catch(function () {});
  });

  // the draft: fields back, a note with “Clear”; saved again on every change
  var FIELDS = ['ship_phone', 'ship_name', 'ship_address', 'landmark', 'ship_pincode', 'ship_phone2', 'ship_email', 'cod_amount', 'courier', 'notes'];
  function snapshot() {
    var lines = [].map.call(box.querySelectorAll('[data-line]'), function (l) {
      var q = {}; [].forEach.call(l.querySelectorAll('.pt-step input'), function (i) { var v = parseInt(i.value, 10) || 0; if (v) q[i.name.replace(/.*\[(.+)\]$/, '$1')] = v; });
      var d = l.querySelector('.pt-tile input:checked'), c = l.querySelector('.pt-sw input:checked'), s = l.querySelector('.pt-src input:checked');
      var pv = getPrints(l);
      return { design_id: d ? d.value : '', tshirt: l.querySelector('[data-tshirt]').value, color: c ? c.value : '', qty: q, src: s ? s.value : 'new', pf: pv.pf, pb: pv.pb, sd: pv.sd, sm: pv.sm, ssz: pv.ssz, ssz2: pv.ssz2, pf2: pv.pf2, pb2: pv.pb2 };
    });
    var f = {}; FIELDS.forEach(function (k) { if (form.elements[k]) f[k] = form.elements[k].value; });
    ['bulk', 'payment_type'].forEach(function (k) { var r = form.querySelector('[name=' + k + ']:checked'); if (r) f[k] = r.value; });
    f.urgent = form.elements.urgent && form.elements.urgent.checked ? 1 : 0;
    return { t: Date.now(), lines: lines, f: f };
  }
  function hasContent(s) { return s.lines.some(function (l) { return l.design_id || Object.keys(l.qty).length; }) || ['ship_phone', 'ship_name', 'ship_address'].some(function (k) { return (s.f[k] || '').trim(); }); }
  var dirty = false, sending = false;
  if (form.dataset.draft === '1' || form.dataset.draft === 'save') {
    if (draft && draft.f) {
      Object.keys(draft.f).forEach(function (k) {
        if (k === 'bulk' || k === 'payment_type') { var r = form.querySelector('[name=' + k + '][value="' + draft.f[k] + '"]'); if (r) { r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); } }
        else if (k === 'urgent') { if (form.elements.urgent) form.elements.urgent.checked = !!draft.f.urgent; }
        else if (form.elements[k]) form.elements[k].value = draft.f[k];
      });
      if (hasContent(draft)) {
        var n = document.createElement('p'); n.className = 'pt-note pt-draft'; n.setAttribute('role', 'status');
        n.innerHTML = '↺ <b>Your unsent order is back.</b> Check it and tap “Send order”. <button type="button" class="pt-btn plain pt-small">Clear</button>';
        n.querySelector('button').addEventListener('click', function () { store(function (ls) { ls.removeItem(DKEY); }); dirty = false; location.href = location.pathname + '?new=1'; });
        form.prepend(n); dirty = true;
      }
      tidy();
    }
    var save = function () { var s = snapshot(); dirty = hasContent(s); store(function (ls) { if (dirty) ls.setItem(DKEY, JSON.stringify(s)); else ls.removeItem(DKEY); }); };
    form.addEventListener('input', save); form.addEventListener('change', save); box.addEventListener('click', function () { setTimeout(save, 0); });
    window.addEventListener('beforeunload', function (e) { if (dirty && !sending) { e.preventDefault(); e.returnValue = ''; } });
  }

  // Before sending: friendly checks where the problem is
  form.addEventListener('submit', function (e) {
    var bad = null;
    [].forEach.call(box.querySelectorAll('[data-line]'), function (l) {
      l.classList.remove('pt-bad', 'pt-bad-print');
      var sum = 0; [].forEach.call(l.querySelectorAll('.pt-step input'), function (i) { sum += parseInt(i.value, 10) || 0; });
      if (!l.querySelector('.pt-tile input:checked') || !l.querySelector('[data-tshirt]').value || !l.querySelector('.pt-sw input:checked') || !sum) { l.classList.add('pt-bad'); bad = bad || l; return; }
      var pv = getPrints(l);
      var pb = l.querySelector('[data-prints]');
      if (pb && !pb.hidden) { // a product made by Looma prints as it is: nothing to choose
        [['pf', !pv.pf], ['pb', !pv.pb], ['ssz', pv.sd && pv.sm !== 'emb' && !pv.ssz]].forEach(function (x) { pb.querySelector('[data-' + x[0] + ']').classList.toggle('pt-miss', !!x[1]); });
        if (pb.querySelector('.pt-miss')) { l.classList.add('pt-bad', 'pt-bad-print'); bad = bad || l; }
      }
    });
    ['ship_phone', 'ship_name', 'ship_address', 'ship_pincode'].forEach(function (k) {
      var f = form.elements[k]; var miss = !f.value.trim() || (k === 'ship_pincode' && !/^[A-Za-z0-9][A-Za-z0-9 -]{1,10}[A-Za-z0-9]$/.test(f.value.trim()));
      f.closest('label').classList.toggle('pt-bad', miss); if (miss) bad = bad || f.closest('label');
    });
    if (bad) {
      e.preventDefault();
      bad.scrollIntoView({ behavior: 'smooth', block: 'center' });
      var msg = bad.matches('.pt-bad-print') ? 'Choose the print: front, back (or “No print”) and the sleeve size.' : bad.matches('[data-line]') ? 'Pick the design, T-shirt, colour and at least one size.' : 'Fill in the marked box.';
      var n = document.getElementById('ptCheck'); if (!n) { n = document.createElement('p'); n.id = 'ptCheck'; n.className = 'pt-note err'; form.prepend(n); }
      n.textContent = msg;
      return;
    }
    sending = true; store(function (ls) { ls.removeItem(DKEY); }); // sent: the draft goes
    document.getElementById('ptSend').disabled = true; document.getElementById('ptSend').textContent = 'Sending…';
  });
})();
