// Product T-shirts & colours: which colours of its T-shirt a product comes in, and other T-shirts it is made on.
// Markup: <div data-optsed data-cat='[catalog]' data-sel='{"colours":[],"more":[{"tshirt":"","colours":[]}]}'
//              data-main-select="#pdTshirt" data-main-colour="[name=color]"  (or data-main-key / data-main-col fixed)>
// Sends colours[] (main T-shirt) and more[i][tshirt], more[i][colours][].
(function () {
  var box = document.querySelector('[data-optsed]');
  if (!box) return;
  var CAT = JSON.parse(box.dataset.cat || '[]'), SEL = JSON.parse(box.dataset.sel || '{}'), byKey = {}, keys = [];
  CAT.forEach(function (g) { g.products.forEach(function (p) { var k = g.gsm + '|' + p.name; byKey[k] = { name: p.name + ' · ' + g.gsm, colors: p.colors }; keys.push(k); }); });
  var esc = function (s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var form = box.closest('form'), seq = 0;
  function mainKey() {
    if (box.dataset.mainGsm) { var g = form.querySelector(box.dataset.mainGsm), p = form.querySelector(box.dataset.mainProduct); return g && p && g.value && p.value ? g.value + '|' + p.value : ''; }
    var s = box.dataset.mainSelect && form.querySelector(box.dataset.mainSelect); return s ? s.value : (box.dataset.mainKey || '');
  }
  function mainCol() {
    if (!box.dataset.mainColour) return box.dataset.mainCol || '';
    var e = form.querySelector(box.dataset.mainColour + ':checked') || form.querySelector('select' + box.dataset.mainColour);
    return e ? e.value : '';
  }
  function chips(name, key, chosen, lock) {
    var p = byKey[key]; if (!p) return '';
    return '<div class="pt-optcols">' + p.colors.map(function (c) {
      var on = chosen.indexOf(c.name) >= 0 || c.name === lock;
      return '<label class="pt-optcol' + (c.name === lock ? ' lock' : '') + '"><input type="checkbox" name="' + name + '" value="' + esc(c.name) + '"' + (on ? ' checked' : '') + (c.name === lock ? ' disabled' : '') + '>'
        + '<i style="--c:' + esc(c.hex || '#ccc') + '"></i><span>' + esc(c.name) + '</span></label>'; }).join('') + '</div>';
  }
  var mainBox = document.createElement('div'), moreBox = document.createElement('div'), add = document.createElement('button');
  add.type = 'button'; add.className = 'pt-btn tinted pt-small'; add.textContent = '＋ Also on another T-shirt';
  box.innerHTML = '<div class="pt-sub2">Colours it comes in <small>— partners order only these</small></div>';
  box.appendChild(mainBox); box.appendChild(moreBox); box.appendChild(add);
  function drawMain() {
    var k = mainKey(), keep = [].map.call(mainBox.querySelectorAll('input:checked'), function (i) { return i.value; });
    var chosen = mainBox.dataset.drawn ? keep : (SEL.colours || []);
    mainBox.dataset.drawn = '1';
    mainBox.innerHTML = k && byKey[k] ? chips('colours[]', k, chosen, mainCol()) : '<p class="pt-hint">Choose the T-shirt first.</p>';
  }
  function addRow(o) {
    var n = seq++, row = document.createElement('div'); row.className = 'pt-optrow';
    row.innerHTML = '<div class="pt-optrow-h"><select name="more[' + n + '][tshirt]" aria-label="Another T-shirt"><option value="">Choose T-shirt…</option>'
      + keys.map(function (k) { return '<option value="' + esc(k) + '"' + (o.tshirt === k ? ' selected' : '') + '>' + esc(byKey[k].name) + '</option>'; }).join('')
      + '</select><button type="button" class="pt-btn plain pt-small" data-optrm aria-label="Remove this T-shirt">Remove</button></div><div data-optc></div>';
    moreBox.appendChild(row);
    var sel = row.querySelector('select'), draw = function (cols) { row.querySelector('[data-optc]').innerHTML = sel.value ? chips('more[' + n + '][colours][]', sel.value, cols, '') : ''; };
    sel.addEventListener('change', function () { draw([]); });
    draw(o.colours || []);
  }
  (SEL.more || []).forEach(addRow);
  add.addEventListener('click', function () { addRow({}); });
  moreBox.addEventListener('click', function (e) { if (e.target.matches('[data-optrm]')) e.target.closest('.pt-optrow').remove(); });
  form.addEventListener('change', function (e) {
    var w = [box.dataset.mainSelect, box.dataset.mainColour, box.dataset.mainGsm, box.dataset.mainProduct].filter(Boolean);
    if (w.some(function (s) { return e.target.matches(s); })) setTimeout(drawMain, 0);
  });
  // the main colour radios are drawn by the product form script: redraw once they are there
  if (box.dataset.mainColour) new MutationObserver(function () { drawMain(); }).observe(form.querySelector('#pdColors') || form, { childList: true });
  drawMain();
})();
