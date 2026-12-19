// Looma Orders — progressive enhancements on top of plain forms (everything still posts as normal HTML).
(function () {
  'use strict';

  var OTHER = '__other';
  var BASE = window.BASE || '';

  function el(tag, attrs, text) {
    var e = document.createElement(tag);
    for (var k in attrs || {}) e.setAttribute(k, attrs[k]);
    if (text != null) e.textContent = text;
    return e;
  }
  function $all(root, sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); }
  function fire(node, type) { node.dispatchEvent(new Event(type, { bubbles: true })); }

  function addOtherOption(select) {
    if (select.querySelector('option[value="' + OTHER + '"]')) return;
    select.appendChild(el('option', { value: OTHER }, 'Other… (type)'));
  }
  function addOption(select, v) {
    if (Array.prototype.some.call(select.options, function (o) { return o.value === v; })) return;
    select.insertBefore(el('option', { value: v }, v), select.querySelector('option[value="' + OTHER + '"]'));
  }

  // "Other…" on any dropdown lets staff type a value that isn't in the list.
  document.addEventListener('change', function (e) {
    var s = e.target;
    if (s.tagName !== 'SELECT' || s.value !== OTHER) return;
    var v = (window.prompt('Type the value') || '').trim();
    if (!v) { s.value = s.dataset.prev || ''; fire(s, 'change'); return; }
    addOption(s, v);
    s.value = v;
    fire(s, 'change');
  });
  document.addEventListener('focusin', function (e) {
    if (e.target.tagName === 'SELECT') e.target.dataset.prev = e.target.value;
  });

  // ---------------------------------------------------------------- chip pickers
  // A catalog <select> stays in the form (it is what gets posted); chips are a tap-friendly face for it.
  function renderChips(select, values, emptyText) {
    var box = select.nextElementSibling && select.nextElementSibling.classList.contains('chips') ? select.nextElementSibling : null;
    if (!box) {
      box = el('div', { class: 'chips', role: 'listbox' });
      select.after(box);
      select.classList.add('has-chips');
    }
    box.innerHTML = '';
    var kind = select.dataset.cat;
    var hex = {};
    values.forEach(function (v) { if (typeof v !== 'string') hex[v.name] = v.hex; });
    var opts = Array.prototype.filter.call(select.options, function (o) { return o.value && o.value !== OTHER; });
    if (!opts.length && emptyText) box.appendChild(el('span', { class: 'chips-empty' }, emptyText));
    opts.forEach(function (o) {
      var b = el('button', { type: 'button', class: 'chip' + (kind === 'size' ? ' size' : '') + (o.value === select.value ? ' on' : ''), 'data-v': o.value, role: 'option' });
      if (kind === 'color') {
        var d = el('span', { class: 'dot' });
        d.style.background = hex[o.value] || (window.COLOR_HEX || {})[o.value] || '#ccc';
        b.appendChild(d);
      }
      b.appendChild(document.createTextNode(o.value));
      box.appendChild(b);
    });
    if (opts.length || !emptyText) box.appendChild(el('button', { type: 'button', class: 'chip other', 'data-v': OTHER }, '+ Other'));
  }
  document.addEventListener('click', function (e) {
    var chip = e.target.closest('.chips .chip');
    if (!chip) return;
    var select = chip.parentNode.previousElementSibling;
    var v = chip.dataset.v;
    if (v === OTHER) {
      var t = (window.prompt('Type the value') || '').trim();
      if (!t) return;
      addOption(select, t);
      v = t;
    }
    select.value = v;
    fire(select, 'change');
  });
  document.addEventListener('change', function (e) {
    var s = e.target;
    if (s.tagName === 'SELECT' && s.classList.contains('has-chips') && s.nextElementSibling) {
      $all(s.nextElementSibling, '.chip').forEach(function (c) { c.classList.toggle('on', c.dataset.v === s.value); });
    }
  });

  // ---------------------------------------------------------------- catalog: GSM -> product -> color / size
  var form = document.getElementById('orderForm');
  var catalog = form && form.dataset.catalog ? JSON.parse(form.dataset.catalog) : [];

  function fill(select, values, current) {
    if (!select) return;
    select.innerHTML = '';
    select.appendChild(el('option', { value: '' }, 'Select…'));
    var found = !current;
    values.forEach(function (v) {
      var val = typeof v === 'string' ? v : v.name;
      var o = el('option', { value: val }, val);
      if (val === current) { o.selected = true; found = true; }
      select.appendChild(o);
    });
    if (!found) {
      var o = el('option', { value: current }, current);
      o.selected = true;
      select.appendChild(o);
    }
    addOtherOption(select);
  }

  function initCard(card) {
    var fixed = JSON.parse(card.dataset.values || '{}');
    var sel = {};
    ['gsm', 'product', 'color', 'size'].forEach(function (k) { sel[k] = card.querySelector('select[data-cat="' + k + '"]'); });
    function value(k) { return sel[k] ? sel[k].value : (fixed[k] || ''); }
    function gsmEntry() { return catalog.find(function (g) { return g.gsm === value('gsm'); }); }
    function productEntry() {
      var g = gsmEntry();
      return g && g.products.find(function (p) { return p.name === value('product'); });
    }
    function refresh(level) {
      if (level <= 0 && sel.gsm) {
        var gs = catalog.map(function (g) { return g.gsm; });
        fill(sel.gsm, gs, sel.gsm.dataset.value);
        renderChips(sel.gsm, gs);
      }
      var g = gsmEntry();
      if (level <= 1 && sel.product) {
        var ps = g ? g.products : [];
        fill(sel.product, ps, level === 0 ? sel.product.dataset.value : value('product'));
        renderChips(sel.product, ps, 'Choose GSM first');
      }
      var p = productEntry();
      if (level <= 2) {
        if (sel.color) {
          var cs = p ? p.colors : [];
          fill(sel.color, cs, level === 0 ? sel.color.dataset.value : value('color'));
          renderChips(sel.color, cs, 'Choose product first');
        }
        if (sel.size) {
          var ss = p && p.sizes.length ? p.sizes : ['XS', 'S', 'M', 'L', 'XL', 'XXL'];
          fill(sel.size, ss, level === 0 ? sel.size.dataset.value : value('size'));
          renderChips(sel.size, ss);
        }
      }
    }
    if (sel.gsm) sel.gsm.addEventListener('change', function () { if (sel.product) sel.product.value = ''; refresh(1); });
    if (sel.product) sel.product.addEventListener('change', function () { refresh(2); });
    refresh(0);
    $all(card, 'select[data-other]').forEach(addOtherOption);
    // Used by "Copy item" and the design picker to set the blank in one go.
    card._setBlank = function (v) {
      ['gsm', 'product', 'color', 'size'].forEach(function (k) {
        if (sel[k]) sel[k].dataset.value = v[k] !== undefined ? v[k] : sel[k].value;
      });
      refresh(0);
    };
    card._blank = function () {
      var out = {};
      ['gsm', 'product', 'color', 'size'].forEach(function (k) { out[k] = value(k); });
      return out;
    };
    // Stock left for the chosen blank, under the size.
    if (card.classList.contains('item-card') && sel.size) {
      var stockTimer = null;
      var check = function () {
        clearTimeout(stockTimer);
        stockTimer = setTimeout(function () {
          var hint = card.querySelector('.stock-hint');
          if (!hint) {
            hint = el('p', { class: 'hint stock-hint' });
            var at = sel.size.closest('.field') || sel.size.parentNode;
            at.appendChild(hint);
          }
          var b = card._blank();
          if (!b.size && !b.product) { hint.textContent = ''; return; }
          fetch(BASE + 'stock_lookup.php?' + ['gsm', 'product', 'color', 'size'].map(function (k) { return k + '=' + encodeURIComponent(b[k]); }).join('&'), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (res) {
              var need = parseInt((card.querySelector('[name$="[quantity]"]') || {}).value || '1', 10) || 1;
              // The same T-shirt on other new items of this order counts too (saved items already took their stock).
              var isNewItem = !/^e\d/.test(card.dataset.key || '');
              var want = 0, same = JSON.stringify([b.gsm, b.product, b.color, b.size]);
              $all(document, '#items .item-card').forEach(function (c) {
                if (/^e\d/.test(c.dataset.key || '') || !c._blank || c.classList.contains('type-print_only') || c.classList.contains('type-dtf_roll')) return;
                var cb = c._blank();
                if (JSON.stringify([cb.gsm, cb.product, cb.color, cb.size]) === same) want += parseInt((c.querySelector('[name$="[quantity]"]') || {}).value || '0', 10) || 0;
              });
              want = Math.max(want, need);
              var have = res.found ? res.qty : 0, short = isNewItem && b.size && want > have;
              hint.classList.toggle('err-text', short);
              hint.classList.toggle('stock-short', short);
              var tiers = (res.tiers || []).map(function (t) { return '₹' + t[1] + ' from ' + t[0]; }).join(', ');
              hint.textContent = (short ? '⚠ Only ' + Math.max(0, have) + ' ' + [b.color, b.size].filter(Boolean).join(' ') + ' in stock — ' + (want - Math.max(0, have)) + ' short' + (want > need ? ' (' + want + ' on this order)' : '') + '. Stock will go below zero.'
                : (res.found ? '📦 ' + res.qty + ' ' + res.unit + ' in stock' : '📦 None in stock yet'))
                + (res.price ? ' · ₹' + res.price + '/pc' + (tiers ? ' (' + tiers + ')' : '') + ' + ' + res.gst + '% GST' : '');
              card._res = res;
              schedulePreview();
              var rate = card.querySelector('[data-rate]');
              if (rate) {
                var pq = res.price || 0;
                (res.tiers || []).forEach(function (t) { if (need >= t[0]) pq = t[1]; });
                var nextT = (res.tiers || []).find(function (t) { return need < t[0]; });
                rate.placeholder = pq ? '₹' + pq : 'Auto';
                var rn = card.querySelector('[data-rate-note]');
                if (rn) rn.textContent = pq ? 'Catalog ₹' + pq + ' for ' + need + ' pc' + (need === 1 ? '' : 's') + (nextT ? ' · ₹' + nextT[1] + ' from ' + nextT[0] : '') + ' — type to change' : 'No catalog price — type the price';
              }
            }).catch(function () {});
        }, 200);
      };
      ['gsm', 'product', 'color', 'size'].forEach(function (k) { if (sel[k]) sel[k].addEventListener('change', check); });
      card.addEventListener('input', function (e) { if (e.target.matches('[name$="[quantity]"]')) check(); });
      check();
    }
  }

  if (form) $all(form, '.item-card, .design-card').forEach(initCard);
  if (form) $all(form, '.item-card').forEach(function (c) { syncCardState(c); });
  if (form) $all(form, 'select[data-other]').forEach(addOtherOption);

  // ---------------------------------------------------------------- items: add / copy / remove / totals
  var itemsBox = document.getElementById('items');
  var tpl = document.getElementById('itemTemplate');
  var newCounter = 1000;

  function renumber() {
    if (!itemsBox) return;
    var cards = $all(itemsBox, '.item-card');
    var total = 0;
    var live = 0;
    cards.forEach(function (c, i) {
      c.querySelector('.item-num').textContent = i + 1;
      var del = c.querySelector('input[name$="[delete]"]');
      if (del && del.checked) return;
      live++;
      var q = c.querySelector('input[data-qty]');
      if (q) total += parseInt(q.value, 10) || 0;
    });
    var t = document.getElementById('totalPcs');
    if (t) t.textContent = live + ' item' + (live === 1 ? '' : 's') + (total ? ' · ' + total + (total === 1 ? ' pc' : ' pcs') : '');
  }

  function newCard() {
    var wrap = document.createElement('div');
    wrap.innerHTML = tpl.innerHTML.split('__KEY__').join('n' + (newCounter++));
    return wrap.firstElementChild;
  }

  function fieldBySuffix(card, suffix) {
    return card.querySelector('[name$="' + suffix + '"]:not([type=hidden]), [name$="' + suffix + '"][data-design-id]');
  }

  if (itemsBox) {
    renumber();
    var addBtn = document.getElementById('addItem');
    if (addBtn) addBtn.addEventListener('click', function () {
      var card = newCard();
      itemsBox.appendChild(card);
      initCard(card);
      $all(card, '.print-place').forEach(printHint);
      renumber();
      card.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    // A copy of an item right below it (same T-shirt, prints, mock-ups) — used by Duplicate and by "Many sizes".
    function dupCard(src) {
      var card = newCard();
      src.after(card);
      initCard(card);
      card._setBlank(src._blank());
      $all(src, 'input, textarea, select:not([data-cat])').forEach(function (inp) {
        if (!inp.name || inp.type === 'file' || /\[(keep|delete)\]$/.test(inp.name) || inp.name === 'delete_images[]' || /^(tmp_img|copy_img)\[/.test(inp.name)) return;
        var suffix = inp.name.replace(/^items\[[^\]]+\]/, '');
        if (inp.type === 'radio' || inp.type === 'checkbox') {
          var t = card.querySelector('[name$="' + suffix + '"][value="' + inp.value + '"]:not([type=hidden])');
          if (t) t.checked = inp.checked;
          return;
        }
        var target = inp.type === 'hidden' ? card.querySelector('[name$="' + suffix + '"][type=hidden]') : fieldBySuffix(card, suffix);
        if (!target) return;
        if (target.tagName === 'SELECT') addOption(target, inp.value);
        target.value = inp.value;
      });
      var chosen = src.querySelector('.design-chosen');
      var chosen2 = card.querySelector('.design-chosen');
      if (chosen && chosen2 && !chosen.hidden) { chosen2.innerHTML = chosen.innerHTML; chosen2.hidden = false; }
      syncCardState(card);
      syncPlaces(card);
      copyItemImages(src, card);
      return card;
    }
    window.loomaDupCard = dupCard;
    window.loomaSyncCard = function (card) { syncCardState(card); syncPlaces(card); $all(card, '.print-place').forEach(printHint); renumber(); };

    itemsBox.addEventListener('click', function (e) {
      var dup = e.target.closest('[data-dup-item]');
      var rem = e.target.closest('[data-remove-item]');
      if (dup) {
        var card = dupCard(dup.closest('.item-card'));
        renumber();
        card.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
      // Many sizes: one quantity box per size of the product; "Make items" turns this item into one item per size.
      var sg = e.target.closest('[data-size-grid]');
      if (sg) {
        var c0 = sg.closest('.item-card'), box = c0.querySelector('.size-grid');
        if (box) { box.remove(); return; }
        var sizeSel = c0.querySelector('select[data-cat="size"]');
        var sizes = sizeSel ? [].map.call(sizeSel.options, function (o) { return o.value; }).filter(function (v) { return v && v !== '__other'; }) : [];
        if (!sizes.length) { window.alert('Choose the T-shirt (GSM and product) first.'); return; }
        box = el('div', { class: 'size-grid' });
        box.appendChild(el('p', { class: 'small' }, '📏 Pieces of each size — the same T-shirt, colour, prints and mock-ups. Leave a size empty to skip it.'));
        var row = el('div', { class: 'size-qty' });
        var cur = c0._blank().size, curQty = (c0.querySelector('input[data-qty]') || {}).value;
        sizes.forEach(function (sz) {
          var lab = el('label', { class: 'sq' });
          lab.appendChild(el('b', {}, sz));
          var inp = el('input', { type: 'number', inputmode: 'numeric', min: '0', step: '1', placeholder: '0', 'data-sg-size': sz });
          if (sz === cur && curQty) inp.value = curQty;
          lab.appendChild(inp);
          row.appendChild(lab);
        });
        box.appendChild(row);
        // Another size (3XL, 4XL, kids 28 …) just for this order.
        var addRow = el('div', { class: 'sg-add' });
        addRow.appendChild(el('input', { type: 'text', placeholder: 'Another size, e.g. 3XL', 'data-sg-new': '', maxlength: '20', 'aria-label': 'Another size' }));
        addRow.appendChild(el('button', { type: 'button', class: 'btn small', 'data-sg-add': '' }, '+ Size'));
        box.appendChild(addRow);
        var go = el('button', { type: 'button', class: 'btn primary small', 'data-size-make': '' }, '✓ Make items');
        box.appendChild(go);
        box.appendChild(el('span', { class: 'muted small sg-total' }, ''));
        sg.closest('.item-head').after(box);
        (row.querySelector('input:not([value=""])') || row.querySelector('input')).focus();
        return;
      }
      var sa = e.target.closest('[data-sg-add]');
      if (sa) {
        var g0 = sa.closest('.size-grid'), ni = g0.querySelector('[data-sg-new]'), nv = ni.value.trim().toUpperCase();
        if (!nv) { ni.focus(); return; }
        var have = $all(g0, '[data-sg-size]').find(function (i) { return i.dataset.sgSize.toUpperCase() === nv; });
        if (!have) {
          var lab2 = el('label', { class: 'sq' });
          lab2.appendChild(el('b', {}, nv));
          have = el('input', { type: 'number', inputmode: 'numeric', min: '0', step: '1', placeholder: '0', 'data-sg-size': nv });
          lab2.appendChild(have);
          g0.querySelector('.size-qty').appendChild(lab2);
        }
        ni.value = '';
        have.focus();
        return;
      }
      var mk = e.target.closest('[data-size-make]');
      if (mk) {
        var c1 = mk.closest('.item-card'), grid = c1.querySelector('.size-grid');
        var want = $all(grid, '[data-sg-size]').map(function (i) { return [i.dataset.sgSize, parseInt(i.value, 10) || 0]; }).filter(function (x) { return x[1] > 0; });
        if (!want.length) { window.alert('Type how many pieces for at least one size.'); return; }
        grid.remove();
        var setSizeQty = function (card, sz, n) {
          var b = card._blank(); b.size = sz; card._setBlank(b);
          var q = card.querySelector('input[data-qty]');
          if (q) { q.value = n; q.dispatchEvent(new Event('input', { bubbles: true })); }
          var ss = card.querySelector('select[data-cat="size"]'); if (ss) ss.dispatchEvent(new Event('change', { bubbles: true }));
        };
        var last = c1;
        want.forEach(function (w, i) {
          if (i === 0) { setSizeQty(c1, w[0], w[1]); return; }
          var c = dupCard(last); setSizeQty(c, w[0], w[1]); last = c;
        });
        renumber();
        if (window.loomaToast) window.loomaToast(want.length + ' sizes added');
      }
      if (rem) {
        if ($all(itemsBox, '.item-card').length <= 1) { window.alert('An order needs at least one item.'); return; }
        rem.closest('.item-card').remove();
        renumber();
      }
    });
    itemsBox.addEventListener('change', function (e) {
      if (e.target.matches('input[name$="[delete]"]')) {
        e.target.closest('.item-card').classList.toggle('removing', e.target.checked);
        renumber();
      }
    });
    itemsBox.addEventListener('input', function (e) {
      if (e.target.matches('input[data-qty]')) renumber();
      if (e.target.matches('[data-sg-size]')) {
        var g = e.target.closest('.size-grid'), n = 0;
        $all(g, '[data-sg-size]').forEach(function (i) { n += parseInt(i.value, 10) || 0; });
        g.querySelector('.sg-total').textContent = n ? ' ' + n + ' pcs' : '';
      }
    });
    // Enter in a size box = Make items (not submitting the order).
    itemsBox.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && e.target.matches('[data-sg-size]')) { e.preventDefault(); e.target.closest('.size-grid').querySelector('[data-size-make]').click(); }
      if (e.key === 'Enter' && e.target.matches('[data-sg-new]')) { e.preventDefault(); e.target.closest('.size-grid').querySelector('[data-sg-add]').click(); }
    });
  }

  // Item type (T-shirt + print / plain / print only / DTF roll), neck label: show only what applies.
  function syncCardState(card) {
    var TYPES = ['print', 'plain', 'print_only', 'dtf_roll'];
    var t = card.querySelector('[data-type-toggle]:checked');
    if (t) {
      TYPES.forEach(function (x) { card.classList.toggle('type-' + x, x === t.value); });
      var len = card.querySelector('[data-roll-len]');
      if (len) len.required = t.value === 'dtf_roll';
    }
    $all(card, '[data-neck]').forEach(function (row) {
      var t = row.querySelector('[data-neck-toggle]'), txt = row.querySelector('.neck-text');
      if (t && txt) txt.hidden = !t.checked;
    });
  }
  document.addEventListener('change', function (e) {
    if (e.target.matches('[data-type-toggle]')) syncCardState(e.target.closest('.item-card'));
    if (e.target.matches('[data-neck-toggle]')) {
      var row = e.target.closest('[data-neck]');
      var txt = row.querySelector('.neck-text');
      txt.hidden = !e.target.checked;
      var inp = txt.tagName === 'INPUT' ? txt : txt.querySelector('input');
      // Switched on: the brand name starts as the order's customer name (still editable).
      if (e.target.checked && inp && (inp.value.trim() === '' || inp.dataset.auto === '1')) {
        var cn = form && form.querySelector('[name="customer_name"]');
        if (cn && cn.value.trim()) { inp.value = cn.value.trim(); inp.dataset.auto = '1'; }
      }
      if (e.target.checked && inp) inp.focus();
    }
  });

  // Quantity − / + buttons.
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-step]');
    if (!b) return;
    var inp = b.parentNode.querySelector('input');
    inp.value = Math.max(1, (parseInt(inp.value, 10) || 0) + parseInt(b.dataset.step, 10));
    fire(inp, 'input');
  });

  // Image previews before upload.
  document.addEventListener('change', function (e) {
    if (!e.target.matches('input[data-preview]') || isInstant(e.target)) return;
    var holder = e.target.closest('.upload-box') || e.target;
    var preview = holder.nextElementSibling;
    if (!preview || !preview.classList.contains('preview')) return;
    preview.innerHTML = '';
    Array.prototype.forEach.call(e.target.files, function (f) {
      var img = el('img', { alt: f.name });
      img.src = URL.createObjectURL(f);
      preview.appendChild(img);
    });
  });

  // ---------------------------------------------------------------- fast photo uploads
  // Photos are made smaller on the phone before they are sent (the server keeps 2000px anyway): a 6 MB camera
  // photo becomes a few hundred KB. Transparent PNG mock-ups stay PNG. Then the form is sent with a progress bar.
  var MAX_SIDE = 2000;
  var shrinking = 0;
  function hasAlpha(ctx, w, h) {
    var d = ctx.getImageData(0, 0, w, h).data, step = Math.max(4, Math.floor(d.length / 4 / 20000) * 4);
    for (var i = 3; i < d.length; i += step) { if (d[i] < 250) return true; }
    return false;
  }
  function shrinkImage(file) {
    return new Promise(function (resolve) {
      if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size < 350 * 1024) return resolve(file);
      var img = new Image(), url = URL.createObjectURL(file);
      img.onload = function () {
        var w = img.naturalWidth, h = img.naturalHeight, k = Math.min(1, MAX_SIDE / Math.max(w, h));
        var c = document.createElement('canvas');
        c.width = Math.round(w * k); c.height = Math.round(h * k);
        var ctx = c.getContext('2d');
        ctx.drawImage(img, 0, 0, c.width, c.height); // the browser already applies the photo's rotation
        URL.revokeObjectURL(url);
        var png = file.type !== 'image/jpeg' && hasAlpha(ctx, c.width, c.height);
        if (!png) { ctx.globalCompositeOperation = 'destination-over'; ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height); }
        c.toBlob(function (blob) {
          if (!blob || blob.size >= file.size) return resolve(file);
          resolve(new File([blob], file.name.replace(/\.\w+$/, '') + (png ? '.png' : '.jpg'), { type: png ? 'image/png' : 'image/jpeg', lastModified: Date.now() }));
        }, png ? 'image/png' : 'image/jpeg', 0.85);
      };
      img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
      img.src = url;
    });
  }
  document.addEventListener('change', function (e) {
    var inp = e.target;
    if (!inp.matches || !inp.matches('input[type=file]') || !/image/.test(inp.accept || '') || inp._shrunk === inp.files || isInstant(inp)) return;
    if (!inp.files.length || typeof DataTransfer === 'undefined') return;
    shrinking++;
    Promise.all(Array.prototype.map.call(inp.files, shrinkImage)).then(function (files) {
      try {
        var dt = new DataTransfer();
        files.forEach(function (f) { dt.items.add(f); });
        inp.files = dt.files;
        inp._shrunk = inp.files;
      } catch (err) { /* old browser: send the originals */ }
      shrinking--;
    }, function () { shrinking--; });
  }, true);

  // ---------------------------------------------------------------- order date → dispatch-by
  // Same rule as the server: N working days after the order date, Sundays skipped when set.
  // DTF orders keep that date (only the admin changes it). A production order, or one with embroidery / puff / HD /
  // screen print, needs more time: the date can then be set by hand (a date changed by hand is left alone).
  (function () {
    var due = document.querySelector('[data-due-date]');
    if (!due) return;
    var od = document.querySelector('[data-order-date]'), prod = document.querySelector('[data-production]');
    var hint = due.parentNode.querySelector('[data-due-hint]'), admin = due.dataset.dueAdmin === '1';
    var form = due.closest('form');
    function dueFrom(v) {
      if (!/^\d{4}-\d{2}-\d{2}$/.test(v || '')) return due.value;
      var p = v.split('-'), d = new Date(+p[0], +p[1] - 1, +p[2]), n = +due.dataset.dispatchDays;
      while (n > 0) { d.setDate(d.getDate() + 1); if (due.dataset.skipSundays === '1' && d.getDay() === 0) continue; n--; }
      return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
    }
    var orderDay = function () { return od ? od.value : (form && form.dataset.orderDate) || ''; };
    var fixed = due.value; // the DTF date: as saved, or the set working days for a new order
    var auto = due.value === '' || due.value === dueFrom(orderDay());
    // Print methods picked on the items still in the form (removed prints and items don't count).
    function others() {
      var out = [];
      [].forEach.call(document.querySelectorAll('.print-place:not([hidden]) [data-pm]'), function (s) {
        var card = s.closest('.item-card');
        if (card && (card.hidden || card.classList.contains('removed') || card.classList.contains('type-plain'))) return;
        if (s.value !== 'dtf' && out.indexOf(s.options[s.selectedIndex].text) === -1) out.push(s.options[s.selectedIndex].text);
      });
      return out;
    }
    function sync() {
      var o = others(), flexible = (prod && prod.checked) || o.length > 0;
      var locked = !flexible && !admin;
      if (locked && due.readOnly === false) due.value = fixed;
      due.readOnly = locked;
      due.classList.toggle('locked', locked);
      if (!hint) return;
      var days = due.dataset.dispatchDays;
      hint.textContent = flexible
        ? '✎ ' + (prod && prod.checked ? 'Production order' : o.join(', ')) + ' needs more time: set the dispatch date.'
        : (admin ? 'DTF: ' + days + ' working days. You are the admin, so you can change it.' : '🔒 DTF: dispatched in ' + days + ' working days. Only the admin can change it.');
    }
    due.addEventListener('input', function () { auto = due.value === '' || due.value === dueFrom(orderDay()); });
    if (od) od.addEventListener('change', function () {
      if (!/^\d{4}-\d{2}-\d{2}$/.test(od.value)) return;
      if (due.readOnly || auto) due.value = dueFrom(od.value);
      if (auto || due.readOnly) fixed = due.value;
    });
    document.addEventListener('change', function (e) { if (e.target.matches('[data-pm], [data-production], [name$="[item_type]"]')) sync(); });
    document.addEventListener('click', function (e) { if (e.target.closest('[data-pp-off], [data-pp-toggle], [data-remove-item], [data-dup-item], #addItem')) setTimeout(sync, 0); });
    sync();
  })();

  // ---------------------------------------------------------------- COD / prepaid
  // Amount in words, written like the shipping label: 1178 → "One thousand, one hundred seventy eight".
  function rupeesInWords(amount) {
    var n = Math.round(amount);
    var ones = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen',
      'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
    var tens = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
    function two(x) { return x < 20 ? ones[x] : (tens[Math.floor(x / 10)] + ' ' + ones[x % 10]).trim(); }
    function three(x) { return ((x >= 100 ? ones[Math.floor(x / 100)] + ' hundred ' : '') + two(x % 100)).trim(); }
    if (n <= 0) return 'Zero';
    var parts = [];
    [[10000000, 'crore'], [100000, 'lakh'], [1000, 'thousand']].forEach(function (d) {
      if (n >= d[0]) { parts.push(three(Math.floor(n / d[0])) + ' ' + d[1]); n %= d[0]; }
    });
    if (n > 0) parts.push(three(n));
    var w = parts.join(', ');
    return w.charAt(0).toUpperCase() + w.slice(1);
  }
  function syncPayType(box) {
    var cod = box.querySelector('input[value=cod]');
    var amt = box.querySelector('.cod-amount');
    var inp = box.querySelector('[data-cod-input]');
    amt.hidden = !(cod && cod.checked);
    inp.required = !amt.hidden;
    var v = parseFloat((inp.value || '').replace(/[,₹\s]/g, ''));
    box.querySelector('[data-cod-words]').textContent = v > 0 ? 'Label: COD - ' + (v === Math.floor(v) ? String(v) : v.toFixed(2)) + ' (' + rupeesInWords(v) + ' Rupees Only)' : 'Printed on the shipping label in numbers and words';
  }
  $all(document, '[data-pay-type]').forEach(syncPayType);
  document.addEventListener('change', function (e) { var b = e.target.closest && e.target.closest('[data-pay-type]'); if (b) syncPayType(b); });
  document.addEventListener('input', function (e) { var b = e.target.closest && e.target.closest('[data-pay-type]'); if (b) syncPayType(b); });

  // ---------------------------------------------------------------- mock-ups upload as soon as they are picked
  // On the order form each photo is sent right away (to upload_temp.php) while the rest of the order is filled in;
  // ✕ removes it from the server again. Saving the order then only links the already-uploaded photos.
  var pendingUploads = 0;
  function isInstant(inp) {
    return !!(inp.closest && inp.closest('#orderForm') && /^item_(mockups|neck|logo)\[/.test(inp.name || '') && window.FormData && window.XMLHttpRequest);
  }
  function csrfOf(f) { var c = f && f.querySelector('input[name=csrf]'); return c ? c.value : ''; }
  function tempPost(form, data, cb) {
    var xhr = new XMLHttpRequest();
    data.append('csrf', csrfOf(form));
    xhr.open('POST', BASE + 'upload_temp.php');
    xhr.onload = function () {
      var r = null;
      try { r = JSON.parse(xhr.responseText); } catch (err) { /* not JSON */ }
      cb(xhr.status === 200 && r && !r.error ? null : ((r && r.error) || 'Upload failed'), r);
    };
    xhr.onerror = function () { cb('No internet connection'); };
    return xhr;
  }
  function uploadTile(form, inp, file) {
    var m = /^item_(mockups|neck|logo)\[([^\]]+)\]/.exec(inp.name), kind = m[1], key = m[2];
    var holder = inp.closest('.upload-box') || inp, preview = holder.nextElementSibling;
    var tile = el('div', { class: 'up-tile uploading' });
    var img = el('img', { alt: file.name });
    img.src = URL.createObjectURL(file);
    var bar = el('div', { class: 'up-bar' }); bar.appendChild(el('span'));
    var x = el('button', { type: 'button', class: 'up-x', title: 'Remove this photo', 'aria-label': 'Remove this photo' }, '✕');
    var msg = el('small', { class: 'up-msg' }, '');
    tile.appendChild(img); tile.appendChild(bar); tile.appendChild(msg); tile.appendChild(x);
    preview.appendChild(tile);
    var xhr = null, gone = false;
    function send() {
      tile.className = 'up-tile uploading'; msg.textContent = ''; bar.firstChild.style.width = '3%';
      pendingUploads++;
      shrinkImage(file).then(function (small) {
        if (gone) { pendingUploads--; return; }
        var data = new FormData();
        data.append('image', small, small.name);
        xhr = tempPost(form, data, function (err, r) {
          pendingUploads--; xhr = null;
          if (gone) { if (!err) { var d = fd({ delete: r.id }); tempPost(form, d, function () {}).send(d); } return; }
          if (err) { tile.className = 'up-tile failed'; msg.textContent = err + ' — tap to retry'; return; }
          tile.className = 'up-tile done';
          tile.dataset.tmpId = r.id;
          tile.appendChild(el('input', { type: 'hidden', name: 'tmp_img[' + key + '][' + kind + '][]', value: r.id }));
        });
        xhr.upload.onprogress = function (ev) { if (ev.lengthComputable) bar.firstChild.style.width = Math.max(3, Math.round(ev.loaded / ev.total * 100)) + '%'; };
        xhr.send(data);
      });
    }
    tile._retry = send;
    x.addEventListener('click', function (e) {
      e.preventDefault(); e.stopPropagation();
      gone = true;
      if (xhr) { xhr.abort(); pendingUploads--; xhr = null; }
      if (tile.dataset.tmpId && form.querySelectorAll('.up-tile[data-tmp-id="' + tile.dataset.tmpId + '"]').length < 2) {
        var d = fd({ delete: tile.dataset.tmpId }); tempPost(form, d, function () {}).send(d);
      }
      tile.remove();
    });
    msg.addEventListener('click', function () { if (tile.classList.contains('failed')) send(); });
    send();
  }
  // Duplicated item: the same photos go with it (same files on the server — nothing is uploaded again).
  function copyItemImages(src, card) {
    var key = card.dataset.key, form = card.closest('form');
    function previewOf(kind) {
      var inp = card.querySelector(kind === 'mockups' ? 'input[name^="item_mockups"]' : '[data-neck="' + kind + '"] input[type=file]');
      var box = inp && (inp.closest('.upload-box') || inp);
      return box && box.nextElementSibling && box.nextElementSibling.classList.contains('preview') ? box.nextElementSibling : null;
    }
    function kindOf(node) { var n = node.closest('[data-neck]'); return n ? n.dataset.neck : 'mockups'; }
    function addTile(kind, imgSrc, name, value, tmpId) {
      var pv = previewOf(kind);
      if (!pv) return;
      var tile = el('div', { class: 'up-tile done copied' });
      var img = el('img', { alt: '' }); img.src = imgSrc;
      var x = el('button', { type: 'button', class: 'up-x', title: 'Remove this photo', 'aria-label': 'Remove this photo' }, '✕');
      x.addEventListener('click', function (e) {
        e.preventDefault(); e.stopPropagation();
        if (tmpId && form.querySelectorAll('.up-tile[data-tmp-id="' + tmpId + '"]').length < 2) { var d = fd({ delete: tmpId }); tempPost(form, d, function () {}).send(d); }
        tile.remove();
      });
      if (tmpId) tile.dataset.tmpId = tmpId;
      tile.appendChild(img); tile.appendChild(x);
      tile.appendChild(el('input', { type: 'hidden', name: name, value: value }));
      pv.appendChild(tile);
    }
    // photos already saved on this order (not ones ticked "Remove")
    $all(src, '.gal-item input[name="delete_images[]"]').forEach(function (cb) {
      if (cb.checked) return;
      var img = cb.closest('.gal-item').querySelector('img');
      addTile(kindOf(cb), img.src, 'copy_img[' + key + '][]', cb.value, '');
    });
    // photos uploaded just now
    $all(src, '.up-tile.done').forEach(function (t) {
      var h = t.querySelector('input[type=hidden]');
      if (!h) return;
      var m = /^(tmp_img|copy_img)\[[^\]]+\](\[(\w+)\])?\[\]$/.exec(h.name);
      if (!m) return;
      var kind = m[1] === 'tmp_img' ? m[3] : kindOf(t);
      addTile(kind, t.querySelector('img').src, m[1] === 'tmp_img' ? 'tmp_img[' + key + '][' + kind + '][]' : 'copy_img[' + key + '][]', h.value, t.dataset.tmpId || '');
    });
  }
  // ✕ on photos copied from another order (drawn by the server).
  document.addEventListener('click', function (e) {
    var x = e.target.closest && e.target.closest('.up-tile.copied .up-x');
    if (x && !x.closest('.up-tile').dataset.tmpId) { e.preventDefault(); x.closest('.up-tile').remove(); }
  });
  function fd(obj) { var d = new FormData(); Object.keys(obj).forEach(function (k) { d.append(k, obj[k]); }); return d; }
  document.addEventListener('change', function (e) {
    var inp = e.target;
    if (!inp.matches || !inp.matches('input[type=file]') || !isInstant(inp) || !inp.files.length) return;
    var form = inp.closest('form');
    Array.prototype.forEach.call(inp.files, function (f) { uploadTile(form, inp, f); });
    inp.value = ''; // already on its way — not sent again with the order
  }, true);
  // Saving waits for photos still on their way.
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (f.id !== 'orderForm' || (e.submitter && e.submitter.hasAttribute('data-quote'))) return;
    var failed = f.querySelectorAll('.up-tile.failed').length;
    if (pendingUploads > 0) {
      e.preventDefault(); e.stopImmediatePropagation();
      var ui = uploadOverlay(), sub = e.submitter;
      var wait = function () {
        var tiles = f.querySelectorAll('.up-tile'), done = f.querySelectorAll('.up-tile.done, .up-tile.failed').length;
        ui.set('Finishing photo uploads… (' + done + ' of ' + tiles.length + ')', tiles.length ? Math.round(done / tiles.length * 90) : 50);
        if (pendingUploads > 0) return setTimeout(wait, 200);
        ui.hide();
        if (f.requestSubmit) f.requestSubmit(sub && sub.form === f ? sub : undefined); else f.submit();
      };
      return wait();
    }
    if (failed && !window.confirm(failed + ' photo(s) could not upload. Save the order without them? (Cancel to retry them first.)')) {
      e.preventDefault(); e.stopImmediatePropagation();
    }
  }, true);

  // Send forms with photos in the background with a progress bar (and no double submits).
  function uploadOverlay() {
    var o = document.getElementById('uploadOverlay');
    if (!o) {
      o = el('div', { id: 'uploadOverlay', class: 'upload-overlay' });
      o.innerHTML = '<div class="uo-card"><b data-uo-text>Getting photos ready…</b><div class="uo-bar"><span data-uo-bar></span></div><small class="muted">Please keep this page open.</small></div>';
      document.body.appendChild(o);
    }
    return { set: function (text, pct) { o.querySelector('[data-uo-text]').textContent = text; if (pct !== undefined) o.querySelector('[data-uo-bar]').style.width = pct + '%'; },
      hide: function () { o.remove(); } };
  }
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f.matches('form[enctype="multipart/form-data"]') || e.defaultPrevented || f.hasAttribute('data-plain-submit')) return;
    if (e.submitter && e.submitter.hasAttribute('data-quote')) return; // quotation: opens in a new tab, the form stays as it is
    var hasFiles = Array.prototype.some.call(f.querySelectorAll('input[type=file]'), function (i) { return i.files && i.files.length; });
    setTimeout(function () { $all(f, 'button').forEach(function (b) { b.disabled = true; }); }, 0);
    if (!hasFiles || !window.FormData || !window.XMLHttpRequest) return; // normal submit
    e.preventDefault();
    var ui = uploadOverlay();
    var go = function () {
      if (shrinking > 0) { ui.set('Getting photos ready…', 5); return setTimeout(go, 150); }
      var data = new FormData(f), xhr = new XMLHttpRequest();
      if (e.submitter && e.submitter.name) data.append(e.submitter.name, e.submitter.value);
      xhr.open('POST', f.getAttribute('action') || location.href); // not f.action: a field named "action" hides it
      xhr.upload.onprogress = function (ev) {
        if (ev.lengthComputable) ui.set('Uploading mock-ups… ' + Math.round(ev.loaded / ev.total * 100) + '%', Math.round(ev.loaded / ev.total * 90));
      };
      xhr.upload.onload = function () { ui.set('Saving order & bill…', 95); };
      xhr.onload = function () {
        // Show the page the server answered with (keeps its message) at its own address.
        history.replaceState(null, '', xhr.responseURL || location.href);
        document.open(); document.write(xhr.responseText); document.close();
      };
      xhr.onerror = function () {
        ui.hide();
        $all(f, 'button').forEach(function (b) { b.disabled = false; });
        window.alert('Could not save — check the internet connection and tap save again. Nothing was lost on this page.');
      };
      xhr.send(data);
    };
    go();
  });

  // ---------------------------------------------------------------- saved design picker
  var modal = document.getElementById('designModal');
  if (modal && form) {
    var designs = JSON.parse(form.dataset.designs || '[]');
    var list = document.getElementById('designList');
    var search = document.getElementById('designSearch');
    var targetCard = null;

    function thumbUrl(f) { return BASE + 'image.php?f=' + encodeURIComponent(f); }
    function renderList() {
      var q = search.value.trim().toLowerCase();
      list.innerHTML = '';
      designs.filter(function (d) {
        return !q || (d.name + ' ' + d.code + ' ' + d.product + ' ' + d.gsm).toLowerCase().indexOf(q) !== -1;
      }).forEach(function (d) {
        var b = el('button', { type: 'button', class: 'design-tile', 'data-design': d.id });
        if (d.thumbs[0]) { var im = el('img', { alt: '', loading: 'lazy' }); im.src = thumbUrl(d.thumbs[0]); b.appendChild(im); }
        else b.appendChild(el('div', { class: 'design-noimg' }, '👕'));
        var info = el('div', { class: 'design-info' });
        info.appendChild(el('b', {}, d.name));
        info.appendChild(el('small', {}, [d.code, d.gsm, d.product, d.color].filter(Boolean).join(' · ') || 'Any T-shirt'));
        b.appendChild(info);
        list.appendChild(b);
      });
      if (!list.children.length) list.appendChild(el('p', { class: 'muted' }, 'No designs match.'));
    }
    function openModal(card) { targetCard = card; search.value = ''; renderList(); modal.hidden = false; setTimeout(function () { search.focus(); }, 50); }
    function closeModal() { modal.hidden = true; }

    function applyDesign(card, d) {
      // A saved design is a T-shirt + print, unless the item is already "print only".
      var cur = card.querySelector('[data-type-toggle]:checked');
      if (!cur || (cur.value !== 'print' && cur.value !== 'print_only')) {
        var tp = card.querySelector('[data-type-toggle][value="print"]');
        if (tp) tp.checked = true;
      }
      var blank = card._blank();
      card._setBlank({ gsm: d.gsm || blank.gsm, product: d.gsm ? d.product : (d.product || blank.product), color: d.color || blank.color, size: d.size || blank.size });
      [['front_print', 'front_size'], ['back_print', 'back_size'], ['sleeve_print', 'sleeve_size'], ['chest_print', 'chest_size'], ['custom_print', 'custom_size']].forEach(function (pair) {
        var f = fieldBySuffix(card, '[' + pair[0] + ']');
        if (f) f.value = d[pair[0]] || '';
        var sz = card.querySelector('select[name$="[' + pair[1] + ']"]');
        if (sz) { if (d[pair[1]]) addOption(sz, d[pair[1]]); sz.value = d[pair[1]] || ''; }
      });
      // the design's sleeve (which sleeve, DTF or embroidery)
      var sdSel = card.querySelector('[data-place="sleeve_print"] [data-psd]');
      if (sdSel) {
        sdSel.value = (d.extra && d.extra.sleeve_side) || '';
        var spm = card.querySelector('[data-place="sleeve_print"] [data-pm]'); if (spm) spm.value = (d.extra && d.extra.sleeve_method) || 'dtf';
        sleeveSide(sdSel);
      }
      syncPlaces(card);
      Object.keys(d.extra || {}).forEach(function (k) {
        var f = fieldBySuffix(card, '[' + k + ']');
        if (!f) return;
        if (f.type === 'checkbox') { f.checked = !!d.extra[k]; return; }
        if (f.tagName === 'SELECT' && d.extra[k]) addOption(f, d.extra[k]);
        f.value = d.extra[k] || '';
      });
      var neckRow = card.querySelector('[data-neck="neck"]');
      var neck = neckRow && neckRow.querySelector('[data-neck-toggle]');
      if (neck) {
        neck.checked = !!d.neck_label_on;
        neckRow.querySelector('.neck-text').hidden = !neck.checked;
        var nt = neckRow.querySelector('.neck-text input');
        if (nt) nt.value = d.neck_label || '';
      }
      card.querySelector('[data-design-id]').value = d.id;
      var chosen = card.querySelector('.design-chosen');
      chosen.innerHTML = '';
      var head = el('div', { class: 'design-chosen-head' });
      head.appendChild(el('span', {}, '⭐ ' + d.name));
      head.appendChild(el('button', { type: 'button', class: 'linkbtn', 'data-unpick-design': '' }, 'Remove'));
      chosen.appendChild(head);
      var strip = el('div', { class: 'preview' });
      d.thumbs.forEach(function (t) { var im = el('img', { alt: '' }); im.src = thumbUrl(t); strip.appendChild(im); });
      chosen.appendChild(strip);
      if (d.thumbs.length) chosen.appendChild(el('small', { class: 'muted' }, d.thumbs.length + ' mock-up' + (d.thumbs.length === 1 ? '' : 's') + ' will be attached when you save.'));
      chosen.hidden = false;
      card.querySelector('[data-pick-design] span').textContent = 'Change design';
      var det = card.querySelector('.print-details');
      if (det && ['front_print', 'back_print', 'sleeve_print', 'chest_print', 'custom_print', 'front_size', 'back_size', 'sleeve_size', 'chest_size', 'custom_size'].some(function (k) { return d[k]; })) det.open = true;
      syncCardState(card);
    }

    // The customer's own designs on the order form add a design in one tap (see "customer quick panel").
    window.loomaApplyDesign = function (card, id) {
      var d = designs.find(function (x) { return x.id === +id; });
      if (d && card) applyDesign(card, d);
      return !!d;
    };
    document.addEventListener('click', function (e) {
      var pick = e.target.closest('[data-pick-design]');
      if (pick) { openModal(pick.closest('.item-card')); return; }
      var un = e.target.closest('[data-unpick-design]');
      if (un) {
        var card = un.closest('.item-card');
        card.querySelector('[data-design-id]').value = '';
        var ch = card.querySelector('.design-chosen');
        ch.hidden = true; ch.innerHTML = '';
        card.querySelector('[data-pick-design] span').textContent = 'Pick a saved design';
        return;
      }
      var tile = e.target.closest('#designList .design-tile');
      if (tile) {
        var d = designs.find(function (x) { return String(x.id) === tile.dataset.design; });
        if (d && targetCard) applyDesign(targetCard, d);
        closeModal();
        return;
      }
      if (e.target === modal || e.target.closest('[data-close-modal]')) closeModal();
    });
    search.addEventListener('input', renderList);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeModal(); });
  }

  // ---------------------------------------------------------------- customer suggestions
  var suggestTimer = null;
  var suggestBox = null;
  function hideSuggest() { if (suggestBox) { suggestBox.remove(); suggestBox = null; } }
  function setField(name, v) {
    var f = form && form.querySelector('[name="' + name + '"]');
    if (f && v !== undefined && v !== '') f.value = v;
  }
  document.addEventListener('input', function (e) {
    var inp = e.target;
    if (!inp.matches || !inp.matches('[data-customer-suggest]')) return;
    clearTimeout(suggestTimer);
    var q = inp.value.trim();
    if (q.length < 2) { hideSuggest(); return; }
    suggestTimer = setTimeout(function () {
      fetch(BASE + 'customer_search.php?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (rows) {
          hideSuggest();
          if (!rows.length || document.activeElement !== inp) return;
          suggestBox = el('div', { class: 'suggest', role: 'listbox' });
          rows.forEach(function (c) {
            var b = el('button', { type: 'button', class: 'suggest-row', role: 'option' });
            b.appendChild(el('b', {}, c.code));
            b.appendChild(el('span', {}, [c.customer_name, c.name, c.phone, c.pincode].filter(Boolean).join(' · ')));
            b.addEventListener('mousedown', function (ev) { ev.preventDefault(); });
            b.addEventListener('click', function () {
              setField('customer_id', c.code);
              fillCustomerName(c.customer_name);
              setField('ship_name', c.name);
              setField('ship_phone', c.phone);
              setField('ship_address', c.address);
              setField('ship_pincode', c.pincode);
              if (c.email) setField('ship_email', c.email);
              hideSuggest();
              var note = document.getElementById('customerNote');
              if (!note) {
                note = el('p', { class: 'hint', id: 'customerNote' });
                var cid = form.querySelector('[name="customer_id"]');
                (cid ? cid.closest('.field') : inp.closest('.field')).appendChild(note);
              }
              note.textContent = '✓ Saved customer — details filled in. You can still change them.';
              lookupCustomer();
            });
            suggestBox.appendChild(b);
          });
          inp.closest('.field').appendChild(suggestBox);
        })
        .catch(function () {});
    }, 220);
  });
  document.addEventListener('focusout', function (e) {
    if (e.target.matches && e.target.matches('[data-customer-suggest]')) setTimeout(hideSuggest, 150);
  });

  // Customer name: filled in from the customer book; a name typed by hand is never overwritten.
  function fillCustomerName(v) {
    var n = form && form.querySelector('[name="customer_name"]');
    if (!n) return;
    if (n.value.trim() === '' || n.dataset.auto === '1') {
      n.value = v || '';
      n.dataset.auto = v ? '1' : '';
      syncNeckNames();
    }
  }
  // Neck labels that are on and still hold the customer name follow it when it changes.
  function syncNeckNames() {
    var n = form && form.querySelector('[name="customer_name"]');
    if (!n) return;
    $all(form, '[data-neck]').forEach(function (row) {
      var t = row.querySelector('[data-neck-toggle]');
      var inp = row.querySelector('.neck-text input');
      if (t && t.checked && inp && (inp.value.trim() === '' || inp.dataset.auto === '1')) {
        inp.value = n.value.trim();
        inp.dataset.auto = inp.value ? '1' : '';
      }
    });
  }
  document.addEventListener('input', function (e) {
    if (e.target.name === 'customer_name') { e.target.dataset.auto = ''; syncNeckNames(); }
    if (e.target.matches && e.target.matches('.neck-text input')) e.target.dataset.auto = '';
  });
  // Exact customer ID typed: fill the saved name and show the customer's order number for the day (C101-2).
  var lookupTimer = null;
  function lookupCustomer() {
    var cid = form && form.querySelector('[data-customer-lookup]');
    var box = document.getElementById('custOrderNo');
    if (!cid) return;
    clearTimeout(lookupTimer);
    lookupTimer = setTimeout(function () {
      var code = cid.value.trim();
      var note = document.getElementById('custNameNote');
      if (!code) { if (box) box.innerHTML = '<span class="muted">Fills in from the customer ID</span>'; return; }
      fetch(BASE + 'customer_search.php?code=' + encodeURIComponent(code) + '&order=' + (box ? box.dataset.order : 0), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (cid.value.trim() !== code) return;
          if (box) box.textContent = res.order_no || '';
          var n = form.querySelector('[name="customer_name"]');
          if (!n) return;
          if (res.found) {
            fillCustomerName(res.customer.customer_name);
            ['name', 'phone', 'address', 'pincode', 'email'].forEach(function (k) {
              var f = form.querySelector('[name="ship_' + k + '"]');
              if (f && !f.value.trim() && res.customer[k]) f.value = res.customer[k];
            });
          } else if (n.dataset.auto === '1') {
            n.value = ''; n.dataset.auto = '';
          }
          if (!note) {
            note = el('small', { class: 'hint', id: 'custNameNote' });
            n.closest('.field').appendChild(note);
          }
          note.textContent = res.found
            ? (n.value.trim() ? '' : 'Saved customer without a name — type it once and it is remembered.')
            : 'New customer — type the name; it is saved for next time.';
        })
        .catch(function () {});
    }, 350);
  }
  document.addEventListener('input', function (e) {
    if (e.target.matches && e.target.matches('[data-customer-lookup]')) lookupCustomer();
  });
  if (form && form.querySelector('[data-customer-lookup]') && form.querySelector('[data-customer-lookup]').value.trim()) lookupCustomer();

  // ---------------------------------------------------------------- one-tap ticks
  function post(data) {
    var body = new FormData();
    body.append('csrf', window.CSRF);
    for (var k in data) body.append(k, data[k]);
    return fetch(BASE + 'order_action.php', { method: 'POST', body: body, headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { throw new Error('server'); }); })
      .then(function (res) {
        if (res.blocked) { var be = new Error(res.error); be.blocked = true; throw be; }
        if (!res.ok) throw new Error(res.error || 'Failed');
        return res;
      });
  }
  // Why an order is not print processed yet (order cards and the order page)
  document.addEventListener('submit', function (e) {
    var f = e.target.closest && e.target.closest('form[data-pp]');
    if (!f) return;
    e.preventDefault();
    var b = f.querySelector('button'); b.disabled = true;
    post({ id: f.dataset.pp, stage: 'pp_reason', reason: f.reason.value })
      .then(function (res) {
        f.reason.value = res.reason; f.querySelector('.pp-by').textContent = res.by ? '✓ ' + res.by : '';
        f.classList.toggle('need', !res.reason && f.querySelector('.pp-since').textContent.indexOf('⚠') === 0);
      })
      .catch(fail).then(function () { b.disabled = false; });
  });
  function fail(e) {
    if (e && e.blocked) { window.alert(e.message); return; }
    var msg = e && e.message === 'server' ? 'Could not update — the server had a problem. Please refresh the page and try again.'
      : e && e.message && e.message !== 'Failed' && !/fetch|network/i.test(e.message) ? 'Could not update: ' + e.message
      : 'Could not update. Check your internet and try again.';
    window.alert(msg);
  }

  function updateSummary(res) {
    var badge = document.getElementById('statusBadge');
    if (badge) { badge.className = 'badge ' + res.status.key; badge.textContent = res.status.label; }
    var sum = document.getElementById('printSummary');
    if (sum) {
      sum.classList.toggle('done', res.order_printed);
      sum.querySelector('.box').textContent = res.order_printed ? '✓' : '';
      var c = sum.querySelector('[data-printed-count]');
      if (c) c.textContent = res.printed_count;
    }
  }

  document.addEventListener('click', function (e) {
    var all = e.target.closest('[data-print-all]');
    if (all) {
      var on = all.dataset.on === '1';
      if (!window.confirm(on ? 'Mark ALL items in this order as printed?' : 'Remove the printed tick from all items?')) return;
      post({ id: all.dataset.id, stage: 'printed', on: on ? '1' : '' }).then(function () { location.reload(); }).catch(fail);
      return;
    }
    var btn = e.target.closest('button.tick');
    if (!btn || btn.disabled) return;
    e.preventDefault();
    var holder = btn.closest('[data-id]');
    var turnOn = !btn.classList.contains('done');
    var stage = btn.dataset.stage;
    var label = ((btn.querySelector('b') || btn).textContent || stage).replace(/[✓–]/g, '').trim();
    if (!turnOn && !window.confirm('Remove the "' + label + '" tick?')) return;
    btn.classList.add('busy');
    var data = { id: holder.dataset.id, stage: stage, on: turnOn ? '1' : '' };
    if (btn.dataset.item) data.item = btn.dataset.item;
    post(data)
      .then(function (res) {
        // The same order can show the tick more than once (print list: one card per item).
        var same = btn.dataset.item ? [btn] : Array.prototype.slice.call(document.querySelectorAll('[data-id="' + holder.dataset.id + '"] button.tick[data-stage="' + stage + '"]'));
        same.forEach(function (b) {
          b.classList.toggle('done', res.on);
          b.querySelector('.box').textContent = res.on ? '✓' : '';
          b.title = res.by;
        });
        var by = btn.querySelector('.by');
        if (by) by.textContent = res.on ? res.by : 'Tap to mark';
        btn.title = res.by;
        var view = btn.closest('.item-view');
        if (view && stage === 'printed') view.classList.toggle('is-printed', res.on);
        updateSummary(res);
        // On the order page, show the "send shipping update on WhatsApp" banner right away.
        if (stage === 'shipped' && res.on && document.getElementById('statusBadge')) { location.reload(); return; }
        // Embroidery / HD … received: the dispatch date may have moved.
        if (/^recv_/.test(stage) && res.due) {
          if (document.getElementById('statusBadge')) { location.reload(); return; }
          var dt = btn.closest('.order-card') && btn.closest('.order-card').querySelector('[data-due-text]');
          if (dt) dt.textContent = res.due;
        }
        var card = btn.closest('.order-card');
        if (card) {
          var badge = card.querySelector('.badge:not(.delayed)');
          if (badge) { badge.className = 'badge ' + res.status.key; badge.textContent = res.status.label; }
        }
      })
      .catch(fail)
      .then(function () { btn.classList.remove('busy'); });
  });

  // Copy the shipping address (for courier booking sites / WhatsApp).
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy-address]');
    if (!b) return;
    var text = $all(b.closest('.address'), '.val').map(function (v) { return v.innerText.trim(); }).filter(Boolean).join('\n');
    var done = function () { b.textContent = 'Copied ✓'; setTimeout(function () { b.textContent = 'Copy'; }, 1500); };
    if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, function () { window.prompt('Copy the address:', text); });
    else window.prompt('Copy the address:', text);
  });

  // Copy a ready text, e.g. a bill's customer link.
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy-text]');
    if (!b) return;
    var text = b.dataset.copyText, label = b.textContent;
    var done = function () { b.textContent = 'Copied ✓'; setTimeout(function () { b.textContent = label; }, 1500); };
    if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, function () { window.prompt('Copy:', text); });
    else window.prompt('Copy:', text);
  });

  // ---------------------------------------------------------------- image lightbox
  var lb = document.getElementById('lightbox');
  if (lb) {
    document.addEventListener('click', function (e) {
      var a = e.target.closest('a.gal-item');
      if (!a) return;
      e.preventDefault();
      lb.querySelector('img').src = a.dataset.full || a.href;
      lb.hidden = false;
    });
    lb.addEventListener('click', function (e) {
      if (e.target.tagName === 'IMG' && !e.target.classList.contains('zoom')) { e.target.classList.add('zoom'); return; }
      lb.hidden = true;
      lb.querySelector('img').classList.remove('zoom');
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') lb.hidden = true; });
  }

  // Color dots next to color names.
  if (window.COLOR_HEX) {
    $all(document, '.dot[data-color]').forEach(function (d) {
      var hex = window.COLOR_HEX[d.dataset.color];
      if (hex) d.style.background = hex; else d.remove();
    });
  }

  // Orders page: filters apply as soon as a date or delivery partner is picked (no need to tap Search).
  $all(document, 'form.filters').forEach(function (f) {
    $all(f, 'select, input[type=date]').forEach(function (el) {
      el.addEventListener('change', function () {
        if (el.type === 'date' && el.value && !/^\d{4}-\d{2}-\d{2}$/.test(el.value)) return;
        var pg = f.querySelector('input[name=page]'); if (pg) pg.remove();
        f.classList.add('busy');
        if (f.requestSubmit) f.requestSubmit(); else f.submit();
      });
    });
  });

  // Print list: search the items to print (order no, customer ID, sub-order, colour, print text…).
  var piSearch = document.getElementById('piSearch');
  if (piSearch) {
    var piCards = $all(document, '.print-item');
    var piNone = document.getElementById('piNone');
    var norm = function (s) { return s.toLowerCase().replace(/\s+/g, ' '); };
    piCards.forEach(function (c) { c.dataset.text = norm(c.textContent); });
    var piFilter = function () {
      var words = norm(piSearch.value).trim().split(' ').filter(Boolean);
      var shown = 0;
      piCards.forEach(function (c) {
        var hit = words.every(function (w) { return c.dataset.text.indexOf(w) !== -1; });
        c.hidden = !hit;
        if (hit) shown++;
      });
      if (piNone) piNone.hidden = shown > 0 || !piCards.length;
      $all(document, '.pi-hold input[name=q]').forEach(function (i) { i.value = piSearch.value.trim(); });
    };
    piSearch.addEventListener('input', piFilter);
    if (piSearch.value) piFilter();
  }

  // Print method per place: show the right questions and the catalog price for it.
  var pricing = form && form.dataset.pricing ? JSON.parse(form.dataset.pricing) : null;
  function tierRate(tiers, q) { var r = 0; (tiers || []).forEach(function (t) { if (q >= t[0]) r = t[1]; }); return r; }
  function printHint(place) {
    if (!pricing) return;
    var pm = place.querySelector('[data-pm]');
    if (!pm) return;
    var m = pm.value, card = place.closest('.item-card');
    var itemQty = parseInt(((card && card.querySelector('[name$="[quantity]"]')) || {}).value || '1', 10) || 1;
    var qty = Math.max(itemQty, printedPieces()); // 10+ printed pieces in the order get the lower prices
    var times = Math.max(1, parseInt((place.querySelector('[data-pn]') || {}).value || '1', 10) || 1);
    var sizeSel = place.querySelector('[data-ps]'), size = sizeSel ? sizeSel.value : '';
    var key = (size.split(/[\s(]/)[0] || '').toUpperCase(), table = {};
    Object.keys(pricing.print).forEach(function (k) { table[k.toUpperCase()] = pricing.print[k]; });
    var pr = (place.querySelector('[data-ppr]') || {}).value, hint = place.querySelector('[data-pp-hint]'), warn = false, txt = '';
    place.dataset.method = m;
    place.classList.toggle('custom-size', m === 'dtf' && size !== '' && !table[key]);
    var price = null;
    if (pr && m !== 'emb') {
      price = parseFloat(pr);
      txt = 'Your price ₹' + pr + ' per print' + (times > 1 ? ' × ' + times : '');
    } else if (m === 'dtf') {
      txt = !size ? 'Pick the print size — DTF price comes from the catalog.'
        : table[key] ? 'DTF ' + key + ': ₹' + table[key][0] + ' per print (₹' + table[key][1] + ' for 10+ pieces)'
        : 'Custom size: type the price per print.';
      if (table[key]) { price = qty >= 10 ? table[key][1] : table[key][0]; if (times > 1) txt += ' × ' + times + ' prints = ₹' + price * times; }
    } else if (m === 'emb') {
      var st = parseInt((place.querySelector('[data-pst]') || {}).value || '0', 10) || 0;
      var per = function (q) { return Math.round(st / 1000 * tierRate(pricing.emb, q) * 100) / 100; };
      if (st) price = per(qty);
      txt = !st ? 'Type the stitch count — ₹' + tierRate(pricing.emb, 1) + ' per 1000 stitches (less for 10+ / 50+ pieces).'
        : st.toLocaleString('en-IN') + ' stitches = ₹' + per(qty) + ' per piece for ' + qty + (qty === 1 ? ' pc' : ' pcs') + ' (₹' + per(10) + ' for 10+, ₹' + per(50) + ' for 50+). Digitizing extra.';
    } else {
      txt = 'Type the price per print — the catalog price depends on size and colours.';
      warn = !pr;
    }
    if (price !== null) price = Math.round(price * times * 100) / 100;
    var min = pricing.min[m];
    if (min && itemQty < min) { txt += ' Minimum ' + min + ' pieces per design.'; warn = true; }
    hint.textContent = txt;
    hint.classList.toggle('warn', warn);
    var used = (place.querySelector('textarea') || {}).value || size || (m === 'emb' && place.querySelector('[data-pst]').value) || pr;
    place._price = used ? price : 0; // null = price still missing
    place._label = (place.querySelector('.lbl') || {}).textContent || '';
    if (card) printTotal(card);
  }

  /** Printed pieces in the whole order (T-shirt + print and print-only items). */
  function printedPieces() {
    var t = 0;
    $all(form, '#items .item-card').forEach(function (c) {
      if (c.classList.contains('type-plain') || c.classList.contains('type-dtf_roll') || c.classList.contains('removing')) return;
      t += parseInt((c.querySelector('[name$="[quantity]"]') || {}).value || '0', 10) || 0;
    });
    return t;
  }

  // Printing ₹/pc of an item: the print places + chest logo + neck label (free with an A2/A3/A4 print).
  function printTotal(card) {
    var note = card.querySelector('[data-print-note]'), box = card.querySelector('[data-print-rate]');
    if (!pricing) return;
    var qty = Math.max(printedPieces(), 1);
    var logo = (pricing.print.Logo || pricing.print.LOGO || [0, 0])[qty >= 10 ? 1 : 0];
    var total = 0, parts = [], missing = false, big = false;
    $all(card, '.print-place').forEach(function (pl) {
      if (pl._price === undefined || pl._price === 0) return;
      var size = ((pl.querySelector('[data-ps]') || {}).value || '').split(/[\s(]/)[0].toUpperCase();
      if (pl.dataset.place === 'sleeve_print') size = ''; // a sleeve print never makes the neck label free
      if (pl.dataset.method !== 'emb' && ['A2', 'A3', 'A4'].indexOf(size) !== -1) big = true;
      var name = pl._label.replace(' print', '');
      if (pl._price === null) { missing = true; parts.push(name + ' ?'); return; }
      total += pl._price; parts.push(name + ' ₹' + pl._price);
    });
    var on = function (n) { var c = card.querySelector('input[type=checkbox][name$="[' + n + ']"]'); return c && c.checked; };
    if (on('chest_logo_on')) { total += logo; parts.push('Chest logo ₹' + logo); }
    if (on('neck_label_on')) {
      var nl = pricing.print['Neck label'] || [10, 5];
      var nAuto = big ? 0 : nl[qty >= 10 ? 1 : 0];
      var nIn = card.querySelector('[data-neck-rate]'), nOwn = nIn && nIn.value.trim() !== '' ? parseFloat(nIn.value) || 0 : null;
      var nPrice = nOwn !== null ? nOwn : nAuto;
      total += nPrice;
      parts.push(nPrice ? 'Neck label ₹' + nPrice : 'Neck label free');
      var nNote = card.querySelector('[data-neck-note]');
      if (nNote) nNote.textContent = nOwn !== null ? 'Your price: ₹' + nOwn + ' per piece. Clear the box for the automatic price (₹' + nAuto + (big ? ', free with the A4 / A3 / A2 print' : '') + ').'
        : (big ? 'Free — this T-shirt has an A4 / A3 / A2 print. Type a price to charge it.' : 'Auto: ₹' + nAuto + ' per piece (₹' + nl[0] + ' for 1–9, ₹' + nl[1] + ' for 10+) · free with an A4 / A3 / A2 print. Type to change.');
    }
    total = Math.round(total * 100) / 100;
    card._printPer = total;
    card._printWhat = parts.join(' + ');
    card._printMissing = missing;
    var dg = 0;
    $all(card, '.print-place[data-method=emb] input[name$="[dg]"]').forEach(function (i) { dg += parseFloat(i.value) || 0; });
    card._digit = dg;
    schedulePreview();
    if (!note) return;
    note.classList.toggle('warn-text', missing);
    note.innerHTML = !parts.length ? 'Printing: tap where this item is printed — the price comes from the catalog.'
      : 'Printing: <b>₹' + total + ' / pc</b> <span>(' + parts.join(' + ').replace(/[<>&]/g, '') + (missing ? ' — some prices missing' : '') + ')</span>';
  }
  /** Sleeve: “Both sleeves” = 2 prints. */
  function sleeveSide(sel) {
    var pl = sel.closest('.print-place'), n = pl && pl.querySelector('[data-pn]');
    if (n) n.value = sel.value === 'B' ? 2 : 1;
  }
  if (form) {
    $all(form, '.print-place').forEach(printHint);
    form.addEventListener('change', function (e) {
      if (e.target.matches && e.target.matches('[data-psd]')) sleeveSide(e.target);
      var pl = e.target.closest('.print-place');
      if (pl) printHint(pl);
      if (/\[(chest_logo_on|neck_label_on)\]$/.test(e.target.name || '')) printTotal(e.target.closest('.item-card'));
    });
    form.addEventListener('input', function (e) {
      if (e.target.matches && e.target.matches('[data-neck-rate]')) printTotal(e.target.closest('.item-card'));
      var pl = e.target.closest('.print-place');
      if (pl) printHint(pl);
      if (e.target.matches('[name$="[quantity]"]')) $all(form, '#items .print-place').forEach(printHint);
      schedulePreview();
    });
  }

  // Prints: toggle the places this item is printed (front / back / chest / custom). Turning one off clears it.
  function setPlace(card, k, on) {
    var place = card.querySelector('.print-place[data-place="' + k + '"]');
    var btn = card.querySelector('[data-pp-toggle="' + k + '"]');
    if (!place || !btn) return;
    if (!on) {
      var txt = place.querySelector('textarea');
      if (txt && txt.value.trim() && !window.confirm('Remove this print and what is typed for it?')) return;
      $all(place, 'textarea, input').forEach(function (i) { i.value = i.matches('[data-pn]') ? 1 : ''; });
      var pm = place.querySelector('[data-pm]'); if (pm) pm.value = 'dtf';
      var ps = place.querySelector('[data-ps]'); if (ps) ps.value = '';
      var psd = place.querySelector('[data-psd]'); if (psd) psd.value = '';
    }
    place.hidden = !on;
    btn.classList.toggle('on', on);
    btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    var empty = card.querySelector('.pp-empty');
    if (empty) empty.hidden = !!card.querySelector('.pp-toggle.on');
    printHint(place);
    if (on) { var first = place.querySelector('[data-pm]'); if (first) first.focus(); }
  }
  /** Show the print places that have something in them (after copying an item or picking a design). */
  function syncPlaces(card) {
    $all(card, '.print-place[data-place]').forEach(function (pl) {
      var v = function (sel) { var i = pl.querySelector(sel); return i ? i.value.trim() : ''; };
      var used = v('textarea') || v('[data-ps]') || v('[data-pm]') !== 'dtf' || v('[data-pst]') || v('[data-ppr]') || +v('[data-pn]') > 1 || v('[data-psd]');
      if (used) { pl.hidden = false; var b = card.querySelector('[data-pp-toggle="' + pl.dataset.place + '"]'); if (b) { b.classList.add('on'); b.setAttribute('aria-pressed', 'true'); } }
      printHint(pl);
    });
    var empty = card.querySelector('.pp-empty');
    if (empty) empty.hidden = !!card.querySelector('.pp-toggle.on');
  }
  if (form) form.addEventListener('click', function (e) {
    var t = e.target.closest('[data-pp-toggle]'), off = e.target.closest('[data-pp-off]');
    if (t) setPlace(t.closest('.item-card'), t.dataset.ppToggle, !t.classList.contains('on'));
    if (off) { var pl = off.closest('.print-place'); setPlace(pl.closest('.item-card'), pl.dataset.place, false); }
  });

  // ---------------------------------------------------------------- live bill preview (same rules as the bill)
  var previewTimer = null;
  function schedulePreview() { clearTimeout(previewTimer); previewTimer = setTimeout(billPreview, 120); }
  function billPreview() {
    var table = document.getElementById('billPreview');
    if (!table || !form) return;
    var panel = form.querySelector('.bill-panel'), gstDef = parseFloat(panel.dataset.gst) || 5;
    var gstPrint = panel.dataset.gstPrint !== undefined && panel.dataset.gstPrint !== '' ? parseFloat(panel.dataset.gstPrint) : 18; // print-only jobs and DTF rolls
    // this order's own GST % for print-only / DTF (shown only when the order has such items)
    var pgIn = panel.querySelector('[data-bpgst]'), pgWrap = panel.querySelector('[data-pgst-wrap]');
    var hasPrintOnly = !!document.querySelector('#items .item-card.type-print_only, #items .item-card.type-dtf_roll');
    if (pgWrap) pgWrap.hidden = !hasPrintOnly;
    if (pgIn && pgIn.value.trim() !== '' && !isNaN(parseFloat(pgIn.value))) gstPrint = Math.max(0, Math.min(28, parseFloat(pgIn.value)));
    var rs = function (v) { return '₹' + v.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    var esc = function (v) { return String(v).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
    var cards = $all(form, '#items .item-card').filter(function (c) { return !c.classList.contains('removing'); });
    var perProduct = {};
    cards.forEach(function (c) {
      if (c.classList.contains('type-print_only') || c.classList.contains('type-dtf_roll') || !c._blank) return;
      var b = c._blank(), k = b.gsm + '|' + b.product;
      perProduct[k] = (perProduct[k] || 0) + (parseInt((c.querySelector('[name$="[quantity]"]') || {}).value || '0', 10) || 0);
    });
    var lines = [], missing = false;
    var typed = function (c, sel) { var i = c.querySelector(sel); return i && i.value.trim() !== '' ? parseFloat(i.value) : null; };
    cards.forEach(function (c) {
      var qty = parseInt((c.querySelector('[name$="[quantity]"]') || {}).value || '0', 10) || 0;
      var roll = c.classList.contains('type-dtf_roll'), only = c.classList.contains('type-print_only');
      if (roll) {
        var m = parseFloat((c.querySelector('[data-roll-len]') || {}).value) || 0, rr = typed(c, '[data-rate]');
        lines.push({ d: 'DTF print roll', q: m, u: 'm', r: rr !== null ? rr : ((pricing.print.Roll || [240])[0]), g: gstPrint });
        return;
      }
      if (!qty) return;
      if (only) {
        var po = typed(c, '[data-rate]');
        lines.push({ d: 'Printing' + (c._printWhat ? ' – ' + c._printWhat : ''), q: qty, u: 'pcs', r: po !== null ? po : (c._printPer || 0), g: gstPrint });
        if (po === null && c._printMissing) missing = true;
      } else {
        var b = c._blank ? c._blank() : {}, res = c._res || {}, own = typed(c, '[data-rate]'), price = res.price || 0;
        (res.tiers || []).forEach(function (t) { if ((perProduct[b.gsm + '|' + b.product] || qty) >= t[0]) price = t[1]; });
        if (own === null && !price) missing = true;
        lines.push({ d: 'T-shirt – ' + [b.gsm, b.product, b.color, b.size ? 'Size ' + b.size : ''].filter(Boolean).join(' · ') + (c.classList.contains('type-plain') ? ' (plain)' : ''),
          q: qty, u: 'pcs', r: own !== null ? own : price, g: res.gst || gstDef });
        if (c.classList.contains('type-print')) {
          if (c._printWhat) lines.push({ d: 'Printing – ' + c._printWhat, q: qty, u: 'pcs', r: c._printPer || 0, g: gstDef });
          if (c._printMissing) missing = true;
        }
      }
      if (c._digit) lines.push({ d: 'Embroidery digitizing (one time)', q: 1, u: 'pcs', r: c._digit, g: only ? gstPrint : gstDef });
    });
    var sub = 0;
    lines.forEach(function (l) { l.a = Math.round(l.q * l.r * 100) / 100; sub += l.a; });
    var disc = Math.min(parseFloat((panel.querySelector('[data-bdisc]') || {}).value) || 0, sub);
    var ship = parseFloat((panel.querySelector('[data-bship]') || {}).value) || 0, tax = 0, taxable = 0;
    lines.forEach(function (l) { var t = sub ? Math.round((l.a - disc * l.a / sub) * 100) / 100 : 0; taxable += t; tax += Math.round(t * l.g) / 100; });
    var shipGst = pricing && pricing.ship_gst ? +pricing.ship_gst : 0;
    tax += Math.round(ship * shipGst) / 100; // GST on shipping
    var state = ((panel.querySelector('[data-bstate]') || {}).value || '').trim().toLowerCase();
    var inter = state && state !== (panel.dataset.sellerState || '').toLowerCase();
    var total = Math.round(taxable + tax + ship);
    var html = lines.map(function (l) {
      return '<tr><td class="wrap-cell">' + esc(l.d) + '</td><td class="num">' + (+l.q.toFixed(2)) + ' × ' + rs(l.r) + '</td><td class="num">' + rs(l.a) + '</td></tr>';
    }).join('') || '<tr><td class="muted" colspan="3">Choose a T-shirt and quantity above.</td></tr>';
    if (lines.length) {
      if (disc) html += '<tr><td colspan="2">Discount</td><td class="num">−' + rs(disc) + '</td></tr>';
      if (ship) html += '<tr><td colspan="2">Shipping' + (shipGst ? ' (+' + shipGst + '% GST)' : '') + '</td><td class="num">' + rs(ship) + '</td></tr>';
      html += '<tr><td colspan="2">GST ' + (inter ? '(IGST)' : '(CGST + SGST)') + '</td><td class="num">' + rs(tax) + '</td></tr>';
      html += '<tr class="total"><td colspan="2"><b>Total</b></td><td class="num"><b>' + rs(total) + '</b></td></tr>';
      if (missing) html += '<tr><td colspan="3" class="warn-text">Some prices are missing — type them on the item (custom size, puff / HD / screen print).</td></tr>';
    }
    table.querySelector('tbody').innerHTML = html;
    form._billTotal = lines.length ? total : 0;
    var half = form.querySelector('[data-pay-half]'), full = form.querySelector('[data-pay-full]');
    if (half) half.textContent = '50% advance' + (total ? ' ' + rs(Math.round(total / 2)).replace('.00', '') : '');
    if (full) full.textContent = 'Full amount' + (total ? ' ' + rs(total).replace('.00', '') : '');
    var bar = document.getElementById('billTotalBar');
    var mkb = form.querySelector('[data-make-bill]'), none = mkb && !mkb.checked;
    if (bar) bar.textContent = lines.length && !none ? '· Bill ' + rs(total) : '';
  }
  if (form && document.getElementById('billPreview')) {
    form.addEventListener('input', schedulePreview);
    form.addEventListener('change', schedulePreview);
    form.addEventListener('click', function (e) { if (e.target.closest('.chip, .stepper button, [data-remove-item], [data-dup-item], #addItem')) schedulePreview(); });
    schedulePreview();
  }

  // New order: advance = 50% of the bill total (or the full amount).
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-pay-half], [data-pay-full]');
    if (!b || !form || !form._billTotal) return;
    var box = b.closest('.field').querySelector('[data-pay-amount]');
    box.value = b.matches('[data-pay-half]') ? Math.round(form._billTotal / 2) : form._billTotal;
  });
  // Payment quick buttons: fill the amount (full balance / 50% advance).
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-pay-fill]');
    if (!b) return;
    var box = b.closest('form').querySelector('[data-pay-amount]');
    if (box) { box.value = b.dataset.payFill; box.dispatchEvent(new Event('input', { bubbles: true })); }
  });

  // Order form bill: "No bill" hides the bill details.
  function syncBillType() {
    var mk = document.querySelector('[data-make-bill]'), none = mk && !mk.checked;
    $all(document, '.bill-fields, .bill-panel .bill-hint, .gst-switch').forEach(function (e) { e.hidden = !!none; });
  }
  $all(document, '[data-make-bill]').forEach(function (r) { r.addEventListener('change', syncBillType); });
  syncBillType();

  // Close the "More" sheet / account menu when tapping elsewhere.
  document.addEventListener('click', function (e) {
    $all(document, 'details.tab-more[open], details.nav-more[open], details.me[open], details.dropdown[open]').forEach(function (d) {
      if (!d.contains(e.target)) d.open = false;
    });
  });
})();

// ---------------------------------------------------------------- Appearance & fluid feel
(function () {
  'use strict';
  var root = document.documentElement;

  // Light / Dark / Automatic: remembered for a year (the server reads the cookie, so pages open in the right theme).
  function setTheme(mode) {
    root.classList.add('theme-anim');
    if (mode === 'light' || mode === 'dark') root.setAttribute('data-theme', mode); else root.removeAttribute('data-theme');
    document.cookie = 'looma_theme=' + (mode || 'auto') + '; path=/; max-age=31536000; SameSite=Lax';
    document.querySelectorAll('[data-theme-set]').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.themeSet === (mode || 'auto') ? 'true' : 'false'); });
    var dark = mode === 'dark' || (mode !== 'light' && (document.body.classList.contains('tm') || matchMedia('(prefers-color-scheme: dark)').matches));
    var meta = document.querySelector('meta[name=theme-color]'); if (meta) meta.content = dark ? '#0b0c0f' : '#ffffff';
    setTimeout(function () { root.classList.remove('theme-anim'); }, 380);
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-theme-set]'); if (!b) return;
    e.preventDefault(); setTheme(b.dataset.themeSet);
  });

  // A hairline under the top bar only once content scrolls beneath it.
  var bar = document.querySelector('.topbar, .tm-bar');
  if (bar) {
    var onScroll = function () { bar.classList.toggle('scrolled', window.scrollY > 4); };
    window.addEventListener('scroll', onScroll, { passive: true }); onScroll();
  }

  // Critically damped spring (no overshoot) that starts from the current value and velocity, so it can be grabbed again any time.
  function spring(from, to, v0, response, onFrame, onDone) {
    var k = Math.pow(2 * Math.PI / response, 2), c = 4 * Math.PI / response, x = from - to, v = v0, last = performance.now(), id;
    function step(now) {
      var dt = Math.min(0.032, (now - last) / 1000); last = now;
      v += (-k * x - c * v) * dt; x += v * dt;
      if (Math.abs(x) < 0.4 && Math.abs(v) < 8) { onFrame(to); if (onDone) onDone(); return; }
      onFrame(to + x); id = requestAnimationFrame(step);
    }
    id = requestAnimationFrame(step);
    return { stop: function () { cancelAnimationFrame(id); return { value: to + x, velocity: v }; } };
  }
  // Where a flick would come to rest (Apple's projection, as in scroll deceleration).
  function project(v) { var d = 0.998; return (v / 1000) * d / (1 - d); }
  function rubberband(over, dim) { var c = 0.55; return (over * dim * c) / (dim + c * Math.abs(over)); }

  // Phone "More" sheet: dims the page, follows the finger 1:1 when dragged down, and is thrown closed by a flick.
  var more = document.querySelector('.tab-more');
  if (more) {
    var sheet = more.querySelector('.sheet'), anim = null, y = 0;
    var set = function (v) { y = v; sheet.style.transform = v ? 'translateY(' + v + 'px)' : ''; };
    var close = function (v0) {
      if (anim) anim.stop();
      var h = sheet.offsetHeight + 40;
      anim = spring(y, h, v0 || 0, 0.3, set, function () { more.open = false; set(0); anim = null; });
    };
    more.addEventListener('toggle', function () { document.body.classList.toggle('sheet-open', more.open); if (!more.open) set(0); });
    document.addEventListener('click', function (e) {
      if (more.open && !sheet.contains(e.target) && !e.target.closest('.tab-more > summary')) { e.preventDefault(); e.stopPropagation(); close(0); }
    }, true);
    var start = null, hist = [], dragging = false;
    sheet.addEventListener('pointerdown', function (e) {
      if (anim) { var st = anim.stop(); anim = null; set(st.value); }
      start = { y: e.clientY - y, id: e.pointerId }; hist = [{ y: e.clientY, t: e.timeStamp }]; dragging = false;
    });
    sheet.addEventListener('pointermove', function (e) {
      if (!start || e.pointerId !== start.id) return;
      var dy = e.clientY - start.y;
      if (!dragging && Math.abs(dy) < 8) return; // a tap, not a drag (hysteresis)
      if (!dragging) { dragging = true; sheet.setPointerCapture(e.pointerId); }
      set(dy >= 0 ? dy : rubberband(dy, sheet.offsetHeight)); // dragging up resists
      hist.push({ y: e.clientY, t: e.timeStamp }); if (hist.length > 6) hist.shift();
    });
    var end = function (e) {
      if (!start) return; var wasDrag = dragging; start = null; dragging = false;
      if (!wasDrag) return;
      e.preventDefault();
      var a = hist[0], b = hist[hist.length - 1], v = b.t > a.t ? (b.y - a.y) / (b.t - a.t) * 1000 : 0;
      if (y + project(v) > sheet.offsetHeight * 0.45) close(v); // thrown or pulled far enough: close, carrying the finger's speed
      else { if (anim) anim.stop(); anim = spring(y, 0, v, 0.3, set, function () { anim = null; }); }
    };
    sheet.addEventListener('pointerup', end); sheet.addEventListener('pointercancel', end);
    sheet.addEventListener('click', function (e) { if (Math.abs(y) > 2) e.preventDefault(); }, true); // a drag is not a tap on a link
  }

  // Menus close with Escape (clicking elsewhere closes them above).
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') document.querySelectorAll('details.me[open], details.nav-more[open], details.tab-more[open], details.np-more[open]').forEach(function (d) { d.open = false; });
  });
})();

// ---------------------------------------------------------------- notifications on this device (sw.js + push.php)
// "🔔 Notifications" in the account menu (and the banner on My tasks) turns them on for this phone / computer.
// iPhone / iPad: only for the app added to the Home Screen (iOS 16.4+), so it explains that first.
(function () {
  if (!window.CSRF || !window.BASE) return;
  var toggles = document.querySelectorAll('[data-push-toggle]'), banner = document.querySelector('[data-push-banner]');
  var ios = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  var supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  if (!supported && !ios) return;
  function send(data) {
    var body = new FormData();
    body.append('csrf', window.CSRF);
    for (var k in data) body.append(k, data[k]);
    return fetch(BASE + 'push.php', { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  function keyBytes(b64) {
    var s = atob((b64 + '==='.slice((b64.length + 3) % 4)).replace(/-/g, '+').replace(/_/g, '/')), out = new Uint8Array(s.length);
    for (var i = 0; i < s.length; i++) out[i] = s.charCodeAt(i);
    return out;
  }
  var reg = supported ? navigator.serviceWorker.register(BASE + 'sw.js').catch(function () { return null; }) : Promise.resolve(null);
  function current() { return reg.then(function (r) { return r ? r.pushManager.getSubscription() : null; }); }
  function show(on) {
    [].forEach.call(toggles, function (t) {
      t.hidden = false;
      t.classList.toggle('on', on);
      if (!t.dataset.label) t.dataset.label = t.textContent.trim();
      t.textContent = t.closest('[data-push-banner]') ? (on ? '✓ On' : 'Turn on') : (on ? '🔔 Notifications: on' : '🔕 Notifications: off');
    });
    if (banner) banner.hidden = on || localStorage.getItem('pushBannerClosed') === '1';
  }
  function turnOn() {
    if (ios && !standalone) {
      alert('On iPhone / iPad, notifications work in the installed app:\n\n1. Tap the Share button (□↑) in Safari\n2. Tap “Add to Home Screen”\n3. Open Looma from the new icon and log in\n4. Turn notifications on there.');
      return Promise.resolve(false);
    }
    if (!supported) { alert('This browser can’t show notifications. Use Chrome, Edge, Firefox or Safari.'); return Promise.resolve(false); }
    return Notification.requestPermission().then(function (p) {
      if (p !== 'granted') { alert('Notifications are blocked for this site. Allow them in the browser / phone settings, then try again.'); return false; }
      return Promise.all([reg, fetch(BASE + 'push.php', { credentials: 'same-origin' }).then(function (r) { return r.json(); })]).then(function (x) {
        if (!x[0]) throw new Error('no service worker');
        return x[0].pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(x[1].key) });
      }).then(function (sub) {
        return send({ do: 'subscribe', sub: JSON.stringify(sub) });
      }).then(function (res) {
        if (!res.ok) throw new Error(res.error || 'not saved');
        localStorage.setItem('pushSaved', String(Date.now())); localStorage.setItem('pushUser', String(window.UID));
        return send({ do: 'test' }).then(function () { return true; });
      });
    }).catch(function (e) { alert('Could not turn notifications on: ' + e.message); return false; });
  }
  function turnOff() {
    return current().then(function (sub) {
      if (!sub) return;
      return send({ do: 'unsubscribe', sub: JSON.stringify(sub) }).then(function () { return sub.unsubscribe(); });
    });
  }
  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-push-toggle]');
    if (t) {
      e.preventDefault();
      (t.classList.contains('on') ? turnOff().then(function () { return false; }) : turnOn()).then(function (on) { show(!!on); });
    }
    var x = e.target.closest('[data-push-close]');
    if (x && banner) { banner.hidden = true; localStorage.setItem('pushBannerClosed', '1'); }
  });
  // Logging out: this device stops getting this person's notifications.
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!/logout\.php/.test(form.getAttribute('action') || '') || !supported) return;
    e.preventDefault();
    var go = function () { form.submit(); };
    current().then(function (sub) {
      if (!sub) return go();
      send({ do: 'unsubscribe', sub: JSON.stringify(sub) }).then(function () { localStorage.removeItem('pushUser'); }, function () {}).then(go);
    }, go);
    setTimeout(go, 2500); // never keep someone from logging out
  }, true);
  current().then(function (sub) {
    show(!!sub && Notification.permission === 'granted');
    // Keep this device known to the server (e.g. after logging in as someone else), once a day.
    if (sub && Notification.permission === 'granted' && (localStorage.getItem('pushUser') !== String(window.UID) || Date.now() - (+localStorage.getItem('pushSaved') || 0) > 864e5)) {
      send({ do: 'subscribe', sub: JSON.stringify(sub) }).then(function () { localStorage.setItem('pushSaved', String(Date.now())); localStorage.setItem('pushUser', String(window.UID)); });
    }
  }).catch(function () { show(false); });
})();

// ---------------------------------------------------------------- faster orders: paste details, repeat / designs, draft
(function () {
  var form = document.getElementById('orderForm');
  if (!form || !form.querySelector('#items')) return;
  var $ = function (sel, root) { return (root || form).querySelector(sel); };
  var all = function (sel, root) { return Array.prototype.slice.call((root || form).querySelectorAll(sel)); };
  var mk = function (tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };
  var setVal = function (name, v) { var f = $('[name="' + name + '"]'); if (f && v) { f.value = v; f.dispatchEvent(new Event('input', { bubbles: true })); return true; } return false; };

  // 1. Paste the customer's WhatsApp message: name, phone, pincode, email and address fill in.
  // Labels customers fill in ("*Name*: …", "Mobile Number: …"); size and colour are not used here.
  var LABELS = [['name', /^(full\s*name|customer\s*name|name)$/], ['address', /^(address|addr|delivery address|shipping address|house|street)$/],
    ['landmark', /^(land\s*mark|landmark|near)$/], ['pincode', /^(pin\s*code|pincode|pin|postal\s*code|zip)$/],
    ['phone', /^(mobile|mob|phone|ph|contact|whatsapp|mobile\s*(no\.?|number)|phone\s*(no\.?|number)|contact\s*(no\.?|number)|whatsapp\s*(no\.?|number)|number)$/],
    ['email', /^(e-?mail|mail|email\s*id)$/], ['city', /^(city|town|place|post|district|dist)$/], ['state', /^state$/],
    ['courier', /^(courier|courier\s*partner|delivery\s*partner|shipping)$/], ['skip', /^(size|sizes|colou?r|colou?rs|qty|quantity)$/]];
  function labelOf(s) {
    var k = s.trim().toLowerCase().replace(/\s+/g, ' ');
    for (var i = 0; i < LABELS.length; i++) if (LABELS[i][1].test(k)) return LABELS[i][0];
    return null;
  }
  function parseDetails(text) {
    var out = {}, f = {}, free = [], key = null;
    text.replace(/\r/g, '').replace(/[*_~]/g, '').split('\n').forEach(function (line) {
      var m = line.match(/^\s*([A-Za-z][A-Za-z .]{0,24}?)\s*[:\-–]\s*(.*)$/), k = m && labelOf(m[1]);
      if (k) { key = k; f[k] = (f[k] ? f[k] + ', ' : '') + m[2].trim(); return; }
      var v = line.trim();
      if (!v || /please fill|fill the details|details below/i.test(v)) return;
      if (['address', 'landmark', 'city', 'state', 'courier'].indexOf(key) >= 0) f[key] = (f[key] ? f[key] + ', ' : '') + v; // address over several lines
      else if (key !== 'skip') free.push(v); // a line with no label after the name / phone: part of the address
    });
    var tidy = function (v) { return (v || '').replace(/^[\s,.;:-]+|[\s,.;:-]+$/g, '').replace(/\s*,\s*(,\s*)+/g, ', ').replace(/\s{2,}/g, ' '); };
    var all = text.replace(/[*_~]/g, '');
    var ph = (f.phone || '').match(/(?:\+?91[\s-]*)?0?([6-9](?:[\s-]?\d){9})(?!\d)/) || (!f.phone && all.match(/(?:\+?91[\s-]*)?0?([6-9](?:[\s-]?\d){9})(?!\d)/));
    if (ph) out.phone = ph[1].replace(/\D/g, '');
    var em = (f.email || all).match(/[\w.+-]+@[\w-]+\.[\w.-]+/); if (em) out.email = em[0];
    var pinSrc = f.pincode || [f.address, f.city, free.join(' ')].join(' ').replace(ph ? ph[0] : '\u0000', ' ');
    var pin = pinSrc.match(/(?:^|\D)([1-9]\d{2}\s?\d{3})(?!\d)/); if (pin) out.pincode = pin[1].replace(/\s/g, '');
    if (tidy(f.name)) out.name = tidy(f.name);
    var strip = function (v) { // the phone, pincode and email are in their own boxes
      if (ph) v = v.replace(ph[0], ' '); if (em) v = v.replace(em[0], ' '); if (pin && !f.pincode) v = v.replace(pin[1], ' ');
      return tidy(v.replace(/\s*[,-]\s*$/, ''));
    };
    if (!out.name && !Object.keys(f).length) { // no labels: the old way — a short line without numbers is the name
      var lines = free.map(strip).filter(Boolean);
      var nl = lines.find(function (l) { return !/\d/.test(l) && l.split(' ').length <= 4 && l.length <= 40; });
      if (nl) { out.name = nl; lines.splice(lines.indexOf(nl), 1); }
      if (lines.length) out.address = lines.join(', ');
    } else {
      var addr = [f.address, f.city, f.state].map(function (v) { return v ? strip(v) : ''; }).filter(Boolean);
      if (!f.address && free.length) addr.unshift(strip(free.join(', ')));
      if (tidy(f.landmark)) addr.push('Landmark: ' + tidy(f.landmark));
      if (addr.filter(Boolean).length) out.address = addr.filter(Boolean).join(', ');
    }
    if (tidy(f.courier)) out.courier = tidy(f.courier);
    return out;
  }
  var paste = $('[data-paste-addr]');
  if (paste) {
    var fillFrom = function () {
      var d = parseDetails(paste.value), got = [];
      if (setVal('ship_name', d.name)) got.push('name');
      var cn = $('[name="customer_name"]'); if (cn && !cn.value.trim() && d.name) { cn.value = d.name; got.indexOf('name') < 0 && got.push('name'); }
      if (setVal('ship_phone', d.phone)) got.push('phone');
      if (setVal('ship_pincode', d.pincode)) got.push('pincode');
      if (setVal('ship_address', d.address)) got.push('address');
      if (setVal('ship_email', d.email)) got.push('email');
      var cs = $('select[name="courier"]');
      if (cs && d.courier) {
        var opt = [].find.call(cs.options, function (o) { return o.value && o.value !== '__other' && (o.value.toLowerCase().indexOf(d.courier.toLowerCase()) >= 0 || d.courier.toLowerCase().indexOf(o.value.toLowerCase()) >= 0); });
        if (opt) { cs.value = opt.value; cs.dispatchEvent(new Event('change', { bubbles: true })); got.push('courier'); }
      }
      var note = $('[data-paste-note]');
      if (note) note.textContent = got.length ? '✓ Filled in: ' + got.join(', ') + ' — check them below.' : 'Nothing recognised — type the details below.';
    };
    paste.addEventListener('paste', function () { setTimeout(fillFrom, 0); });
    paste.addEventListener('change', fillFrom);
    window.loomaParseDetails = parseDetails;
  }

  // 2. Known customer: their last orders (↻ Repeat) and their saved designs (＋ add to this order).
  var cid = $('[data-customer-lookup]'), timer = null;
  function quickPanel(res) {
    var old = document.getElementById('custQuick'); if (old) old.remove();
    if (!res || (!(res.recent || []).length && !(res.designs || []).length)) return;
    var box = mk('div', 'cust-quick'); box.id = 'custQuick';
    if ((res.designs || []).length && window.loomaApplyDesign) {
      box.appendChild(mk('div', 'cq-title', '⭐ Their designs — tap to add'));
      var row = mk('div', 'cq-row');
      res.designs.forEach(function (d) {
        var b = mk('button', 'cq-design'); b.type = 'button'; b.dataset.addDesign = d.id;
        if (d.thumb) { var im = mk('img'); im.alt = ''; im.src = BASE + 'image.php?f=' + encodeURIComponent(d.thumb); b.appendChild(im); }
        b.appendChild(mk('span', '', d.name + (d.code ? ' · ' + d.code : '')));
        row.appendChild(b);
      });
      box.appendChild(row);
    }
    if ((res.recent || []).length) {
      box.appendChild(mk('div', 'cq-title', '↻ Last orders — repeat with one tap'));
      res.recent.forEach(function (o) {
        var r = mk('div', 'cq-order');
        r.appendChild(mk('span', '', o.no + ' · ' + o.date + ' · ' + o.pcs + ' pcs · ' + o.items));
        var a = mk('a', 'btn small', '↻ Repeat'); a.href = BASE + 'order.php?new=1&copy=' + o.id; a.dataset.repeat = o.id;
        r.appendChild(a); box.appendChild(r);
      });
    }
    cid.closest('.field').after(box);
  }
  if (cid) {
    var look = function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        var code = cid.value.trim();
        if (!code) return quickPanel(null);
        fetch(BASE + 'customer_search.php?code=' + encodeURIComponent(code), { credentials: 'same-origin' }).then(function (r) { return r.json(); })
          .then(function (res) { if (cid.value.trim() === code) quickPanel(res); }).catch(function () {});
      }, 400);
    };
    cid.addEventListener('input', look);
    cid.addEventListener('change', look);
    document.addEventListener('click', function (e) { if (e.target.closest('.suggest-row')) setTimeout(look, 50); });
    if (cid.value.trim()) look();
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-add-design]');
    if (!b) return;
    // The first empty item gets it; otherwise a new item is added.
    var cards = all('#items .item-card'), card = cards.find(function (c) {
      var id = c.querySelector('[data-design-id]'), txt = all('.print-place textarea', c).some(function (t) { return t.value.trim(); });
      return id && !id.value && !txt;
    });
    if (!card) { var add = document.getElementById('addItem'); if (add) add.click(); var cs = all('#items .item-card'); card = cs[cs.length - 1]; }
    if (window.loomaApplyDesign(card, b.dataset.addDesign)) {
      b.classList.add('added');
      card.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  });

  // 3. Draft: a new order being typed is kept on this device until it is saved (phone locked, page reloaded, no internet…).
  if (form.dataset.newOrder !== '1') return;
  var KEY = 'orderDraft:' + (window.UID || 0);
  var skip = function (f) { return !f.name || f.type === 'file' || f.name === 'csrf' || /^(tmp_img|copy_img|delete_images)/.test(f.name) || f.disabled; };
  function snapshot() {
    var top = {}, items = [];
    all('input, select, textarea').forEach(function (f) {
      if (skip(f) || f.closest('#items')) return;
      if (f.type === 'radio' || f.type === 'checkbox') { if (f.checked) top[f.name + '=' + f.value] = 1; return; }
      if (f.value !== '') top[f.name] = f.value;
    });
    all('#items .item-card').forEach(function (c) {
      var vals = {};
      all('input, select:not([data-cat]), textarea', c).forEach(function (f) {
        if (skip(f)) return;
        var suf = f.name.replace(/^items\[[^\]]+\]/, '');
        if (f.type === 'radio' || f.type === 'checkbox') { vals[suf + '=' + f.value] = f.checked ? 1 : 0; return; }
        if (f.value !== '' || f.type === 'hidden') vals[suf] = f.value;
      });
      items.push({ blank: c._blank ? c._blank() : {}, vals: vals });
    });
    return { at: Date.now(), top: top, items: items };
  }
  function hasContent(d) {
    return d && (d.top.customer_id || d.top.customer_name || d.top.ship_name || d.top.ship_phone ||
      d.items.some(function (i) { return i.blank.product || Object.keys(i.vals).some(function (k) { return /print\]$|_print\]$/.test(k) && i.vals[k]; }); }));
  }
  var saveTimer = null;
  function save() { clearTimeout(saveTimer); saveTimer = setTimeout(function () { try { var d = snapshot(); if (hasContent(d)) localStorage.setItem(KEY, JSON.stringify(d)); } catch (e) {} }, 800); }
  form.addEventListener('input', save);
  form.addEventListener('change', save);
  form.addEventListener('click', function (e) { if (e.target.closest('button, .chip')) save(); });
  form.addEventListener('submit', function () { try { var d = snapshot(); d.sent = 1; localStorage.setItem(KEY, JSON.stringify(d)); } catch (e) {} });

  function restore(d) {
    Object.keys(d.top).forEach(function (k) {
      if (k.indexOf('=') > 0) { var p = k.split('='), r = $('[name="' + p[0] + '"][value="' + p[1] + '"]'); if (r) { r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); } return; }
      var f = $('[name="' + k + '"]:not([type=hidden])') || $('[name="' + k + '"]');
      if (f && f.type !== 'hidden') { f.value = d.top[k]; f.dispatchEvent(new Event('input', { bubbles: true })); }
    });
    d.items.forEach(function (it, i) {
      if (i > 0) { var add = document.getElementById('addItem'); if (!add) return; add.click(); }
      var cs = all('#items .item-card'), c = cs[cs.length - 1];
      if (c._setBlank) c._setBlank(it.blank);
      Object.keys(it.vals).forEach(function (k) {
        if (k.indexOf('=') > 0) {
          var p = k.split('='), r = c.querySelector('[name$="' + p[0] + '"][value="' + p[1] + '"]:not([type=hidden])');
          if (r) r.checked = !!it.vals[k];
          return;
        }
        var f = c.querySelector('[name$="' + k + '"]:not([type=hidden])') || c.querySelector('[name$="' + k + '"]');
        if (!f) return;
        if (f.tagName === 'SELECT' && it.vals[k] && !f.querySelector('option[value="' + CSS.escape(it.vals[k]) + '"]')) { var o = document.createElement('option'); o.value = o.textContent = it.vals[k]; f.appendChild(o); }
        f.value = it.vals[k];
      });
      if (window.loomaSyncCard) window.loomaSyncCard(c);
    });
    save();
  }
  var draft = null;
  try { draft = JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (e) {}
  if (draft && draft.sent) { localStorage.removeItem(KEY); draft = null; } // saved (or came back with an error — the form is filled again)
  if (!draft || form.dataset.prefilled === '1' || !hasContent(draft) || Date.now() - draft.at > 7 * 864e5) return;
  var when = new Date(draft.at), bar = mk('div', 'draft-bar');
  bar.appendChild(mk('span', '', '📝 Unsaved order from ' + when.toLocaleDateString('en-IN', { day: 'numeric', month: 'short' }) + ' ' + when.toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit' })
    + (draft.top.customer_id ? ' · ' + draft.top.customer_id : '') + ' · ' + draft.items.length + ' item' + (draft.items.length === 1 ? '' : 's') + '. Photos need adding again.'));
  var yes = mk('button', 'btn small primary', '↩ Continue it'); yes.type = 'button';
  var no = mk('button', 'btn small ghost', 'Start fresh'); no.type = 'button';
  bar.appendChild(yes); bar.appendChild(no);
  form.insertBefore(bar, form.firstChild.nextSibling);
  yes.addEventListener('click', function () { bar.remove(); restore(draft); });
  no.addEventListener('click', function () { bar.remove(); localStorage.removeItem(KEY); });
})();

// Orders waiting to ship (made over 24 hours ago, not shipped): the number on the app icon, like unread chats.
(function () {
  if (typeof window.SHIP_WAITING !== 'number' || !('setAppBadge' in navigator)) return;
  (window.SHIP_WAITING > 0 ? navigator.setAppBadge(window.SHIP_WAITING) : navigator.clearAppBadge()).catch(function () {});
})();
