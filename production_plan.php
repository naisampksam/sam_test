<?php
// Plan a production: minimum stock to keep per size (and colour), what is below it, and how many pieces of each size
// to cut from the fabric kg per colour — so that stock now + new pieces is in the ratio of the minimum stock. Download the plan as a PDF.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/orders.php';
require __DIR__ . '/inc/plan.php';

require_login();
if (!cap('stock')) {
    http_response_code(403);
    exit('You are not allowed to plan production (needs the Stock permission).');
}
$pid = (int)($_GET['pid'] ?? 0);
$p = $pid ? plan_product($pid) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $p) {
    csrf_check();
    if (($_POST['action'] ?? '') === 'fabric') { // fabric details typed on the plan (kept per product, for both PDFs)
        $f = [];
        foreach (['fabric', 'gsm', 'width', 'vendor', 'note'] as $k) {
            $f[$k] = mb_substr(trim((string)($_POST[$k] ?? '')), 0, 200);
        }
        set_setting('plan_fabric_' . $pid, json_encode($f, JSON_UNESCAPED_UNICODE));
        header('Content-Type: application/json');
        exit('{"ok":true}');
    }
    $sizes = $p['size_list'];
    foreach (array_keys((array)($_POST['all'] ?? [])) as $sz) {
        if (!in_array(strtoupper($sz), $sizes, true)) {
            $sizes[] = strtoupper($sz);
        }
    }
    save_stock_mins($pid, (array)($_POST['all'] ?? []), (array)($_POST['col'] ?? []));
    flash('Minimum stock saved for ' . $p['gsm'] . ' · ' . $p['name'] . '.');
    redirect('production_plan.php?pid=' . $pid . '#plan');
}

$pageTitle = 'Plan production';
$active = 'stock';
require __DIR__ . '/inc/header.php';

if (!$p):
    // Every product, those below their minimum first.
    $rows = [];
    foreach (q('SELECT p.id FROM products p JOIN gsm_options g ON g.id = p.gsm_id WHERE p.active = 1 ORDER BY g.sort, g.id, p.sort, p.id')->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $pp = plan_product((int)$id);
        $mins = stock_mins((int)$id);
        $rows[] = [$pp, count(below_min($pp, $mins)), (bool)$mins];
    }
    usort($rows, fn($a, $b) => $b[1] <=> $a[1]);
?>
<div class="page-head"><div><a class="back" href="stock.php">← Products &amp; stock</a><h1>🧵 Plan production</h1>
  <p class="muted small">Set the minimum stock to keep for each product; plan a production when it goes below.</p></div></div>
<section class="panel">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Product</th><th>Minimum stock</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as [$pp, $below, $hasMin]): ?>
      <tr class="<?= $below ? 'plan-below' : '' ?>"><td><b><?= h($pp['name']) ?></b><br><small class="muted"><?= h($pp['gsm']) ?></small></td>
        <td><?= !$hasMin ? '<span class="muted">Not set</span>' : ($below ? '<b class="err-text">⚠ ' . $below . ' colour / size' . ($below === 1 ? '' : 's') . ' below minimum</b>' : '<span class="ok-text">✓ All above minimum</span>') ?></td>
        <td><a class="btn small <?= $below ? 'primary' : '' ?>" href="production_plan.php?pid=<?= (int)$pp['id'] ?><?= $below ? '&amp;suggest=1#plan' : '' ?>"><?= !$hasMin ? '📏 Set minimum stock' : ($below ? '✨ Suggested production' : '🧵 Plan production') ?></a></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php
else:
    $mins = stock_mins($pid);
    $sizes = $p['size_list'];
    foreach ($mins as $byS) {
        foreach (array_keys($byS) as $sz) {
            if (!in_array($sz, $sizes, true)) {
                $sizes[] = $sz;
            }
        }
    }
    $below = below_min(['colors' => $p['colors'], 'size_list' => $sizes, 'stock' => $p['stock']], $mins);
    $weights = array_change_key_case(piece_weights($p['gsm'], $p['name']), CASE_UPPER);
    $data = ['product' => $p['gsm'] . ' · ' . $p['name'], 'sizes' => $sizes, 'waste' => plan_waste_pct($p['gsm'], $p['name']), 'weights' => (object)$weights,
        'company' => setting('company_name', 'Looma Apparels'), 'date' => fmt_date(today()), 'colors' => array_map(fn($c) => [
            'name' => $c['name'], 'hex' => $c['hex'],
            'min' => (object)array_combine($sizes, array_map(fn($sz) => min_for($mins, $c['name'], $sz), $sizes)),
            'stock' => (object)array_combine($sizes, array_map(fn($sz) => (float)($p['stock'][strtolower($c['name'])][$sz] ?? 0), $sizes)),
        ], $p['colors'])];
    $fab = array_merge(['fabric' => '', 'gsm' => $p['gsm'], 'width' => '', 'vendor' => '', 'note' => ''],
        (array)(json_decode((string)setting('plan_fabric_' . $pid, ''), true) ?: []));
    $belowBy = [];
    foreach ($below as $b) {
        $belowBy[$b['color']][$b['size']] = true;
    }
?>
<div class="plan-page">
<div class="page-head"><div><a class="back" href="production_plan.php">← Plan production</a><h1>🧵 <?= h($p['name']) ?></h1>
  <p class="muted small"><?= h($p['gsm']) ?> · <?= $below ? '<b class="err-text">⚠ ' . count($below) . ' colour / size' . (count($below) === 1 ? '' : 's') . ' below minimum stock</b>' : ($mins ? '✓ All above minimum stock' : 'Set the minimum stock first (1)') ?></p></div></div>

<form method="post" class="panel" id="mins">
  <?= csrf_field() ?>
  <h2>1 · Minimum stock to keep <small class="muted">pieces per size — the plan follows this ratio</small></h2>
  <div class="table-wrap"><table class="table compact plan-grid">
    <thead><tr><th>Colour</th><?php foreach ($sizes as $sz): ?><th><?= h($sz) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
      <tr class="plan-all"><td><b>All colours</b></td><?php foreach ($sizes as $sz): ?><td><input type="number" min="0" step="1" inputmode="numeric" name="all[<?= h($sz) ?>]" value="<?= isset($mins[''][$sz]) ? (int)$mins[''][$sz] : '' ?>" placeholder="0" aria-label="Minimum <?= h($sz) ?>, all colours"></td><?php endforeach; ?></tr>
      <?php foreach ($p['colors'] as $c): ?>
        <tr><td><span class="dot" style="background: <?= h($c['hex'] ?: '#ccc') ?>"></span> <?= h($c['name']) ?></td>
          <?php foreach ($sizes as $sz): $own = $mins[$c['name']][$sz] ?? null; ?><td><input type="number" min="0" step="1" inputmode="numeric" name="col[<?= h($c['name']) ?>][<?= h($sz) ?>]" value="<?= $own !== null ? (int)$own : '' ?>" placeholder="same" aria-label="Minimum <?= h($sz) ?>, <?= h($c['name']) ?>"></td><?php endforeach; ?></tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="sg-add"><input type="text" id="minNewSize" maxlength="20" placeholder="Another size, e.g. 3XL" aria-label="Another size"><button type="button" class="btn small" id="minAddSize">+ Size</button></div>
  <p class="hint">Fill “All colours”. A colour that sells more or less? Type its own numbers; empty = same as all colours.</p>
  <button class="btn primary">💾 Save minimum stock</button>
</form>

<section class="panel">
  <h2>2 · Stock now <small class="muted">red = below the minimum</small></h2>
  <div class="table-wrap"><table class="table compact stock-grid">
    <thead><tr><th>Colour</th><?php foreach ($sizes as $sz): ?><th class="num"><?= h($sz) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach ($p['colors'] as $c): ?>
      <tr><td><span class="dot" style="background: <?= h($c['hex'] ?: '#ccc') ?>"></span> <?= h($c['name']) ?></td>
        <?php foreach ($sizes as $sz): $have = (float)($p['stock'][strtolower($c['name'])][$sz] ?? 0); $mn = min_for($mins, $c['name'], $sz); ?>
          <td class="num <?= isset($belowBy[$c['name']][$sz]) ? 'below-min' : '' ?>"><b><?= qty_fmt($have) ?></b><?php if ($mn): ?><small class="muted"> / <?= $mn ?></small><?php endif; ?></td>
        <?php endforeach; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="hint">Stock now / minimum.</p>
</section>

<section class="panel" id="plan">
  <h2>3 · Plan production <small class="muted">fabric for each colour → pieces of each size</small></h2>
  <?php if (!$mins): ?><p class="muted">Set the minimum stock (1) first — the plan uses its ratio.</p><?php else: ?>
  <form id="planForm" data-plan="<?= h(json_encode($data, JSON_UNESCAPED_UNICODE)) ?>" onsubmit="return false">
    <div class="seg-toggle plan-method">
      <label><input type="radio" name="method" value="count" checked><span>Pieces per kg (simple)</span></label>
      <label><input type="radio" name="method" value="grams"><span>Grams per size (exact)</span></label>
    </div>
    <label class="field plan-count" style="max-width:260px"><span class="lbl">Pieces from 1 kg of fabric</span><input type="number" min="0.1" step="0.1" inputmode="decimal" id="planPerKg" value="<?= h(setting('plan_pcs_per_kg', '3')) ?>">
      <small class="hint">3 = 20 kg gives about 60 T-shirts.</small></label>
    <div class="plan-grams" hidden>
      <div class="field"><span class="lbl">Fabric per piece (grams) <small class="muted">finished weight of one piece — from your production batches</small></span>
        <div class="size-qty"><?php foreach ($sizes as $sz): ?><label class="sq"><b><?= h($sz) ?></b><input type="number" min="0" step="any" inputmode="decimal" data-g="<?= h($sz) ?>" value="<?= isset($weights[$sz]) ? h((string)$weights[$sz]) : '' ?>" placeholder="g"><small class="muted">g</small></label><?php endforeach; ?></div></div>
      <label class="field" style="max-width:220px"><span class="lbl">Fabric waste %</span><input type="number" min="0" max="80" step="0.1" id="planWaste" value="<?= h((string)$data['waste']) ?>"></label>
    </div>
    <div class="plan-suggest">
      <label class="field"><span class="lbl">One roll of fabric (kg)</span><input type="number" min="1" step="0.5" inputmode="decimal" id="planRoll" value="<?= h(setting('plan_roll_kg', '20')) ?>"></label>
      <button type="button" class="btn primary" id="planSuggest">✨ Suggested production</button>
      <button type="button" class="btn ghost" id="planClear">Clear</button>
      <p class="hint">Suggested production: for every colour below its minimum, the whole rolls to order from the vendor to bring every size up to the minimum (in the same ratio).</p>
    </div>
    <fieldset class="plan-fabric" data-csrf="<?= h(csrf_token()) ?>">
      <legend>Fabric details <small class="muted">printed on both PDFs · saved for this product</small></legend>
      <label class="field"><span class="lbl">Fabric</span><input data-fab="fabric" value="<?= h($fab['fabric']) ?>" placeholder="e.g. 100% cotton single jersey, bio-washed"></label>
      <label class="field"><span class="lbl">GSM</span><input data-fab="gsm" value="<?= h($fab['gsm']) ?>"></label>
      <label class="field"><span class="lbl">Width / dia</span><input data-fab="width" value="<?= h($fab['width']) ?>" placeholder="e.g. 36&quot; open width"></label>
      <label class="field"><span class="lbl">Vendor</span><input data-fab="vendor" value="<?= h($fab['vendor']) ?>" placeholder="Fabric vendor name"></label>
      <label class="field wide"><span class="lbl">Note</span><input data-fab="note" value="<?= h($fab['note']) ?>" placeholder="e.g. compacting, shrinkage, delivery date"></label>
    </fieldset>
    <div class="table-wrap"><table class="table compact plan-kg">
      <thead><tr><th>Colour</th><th>Rolls</th><th>Fabric (kg)</th><th>To reach minimum</th></tr></thead>
      <tbody>
      <?php foreach ($data['colors'] as $i => $c): ?>
        <tr><td><span class="dot" style="background: <?= h($c['hex'] ?: '#ccc') ?>"></span> <?= h($c['name']) ?></td>
          <td><input type="number" min="0" step="0.5" inputmode="decimal" data-rolls="<?= $i ?>" placeholder="0" aria-label="Rolls, <?= h($c['name']) ?>"></td>
          <td><input type="number" min="0" step="0.1" inputmode="decimal" data-kg="<?= $i ?>" placeholder="0" aria-label="Fabric kg, <?= h($c['name']) ?>"></td>
          <td><span class="muted small" data-need="<?= $i ?>"></span></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <div id="planOut"></div>
    <div class="status-btns plan-pdfs"><button type="button" class="btn primary" id="planPdf" disabled>⬇ Download both PDFs</button>
      <button type="button" class="btn" id="planPdfVendor" disabled>🧾 Fabric order (for vendor)</button>
      <button type="button" class="btn" id="planPdfCut" disabled>✂️ Cutting sheet</button></div>
    <p class="hint">Fabric order: rolls and kg of each colour — give it to the fabric vendor. Cutting sheet: the fabric and the pieces of each size (XS–XXL) to cut.</p>
  </form>
  <?php endif; ?>
</section>
</div>
<script>
// + Size: a new column in the minimum stock table (saved with the minimums; the plan then has it too).
(function () {
  var btn = document.getElementById('minAddSize'), inp = document.getElementById('minNewSize');
  if (!btn) return;
  function add() {
    var sz = inp.value.trim().toUpperCase().replace(/[^A-Z0-9 -]/g, '');
    if (!sz) { inp.focus(); return; }
    var table = document.querySelector('#mins .plan-grid');
    if ([].some.call(table.tHead.rows[0].cells, function (c) { return c.textContent.trim() === sz; })) { inp.value = ''; return; }
    var th = document.createElement('th'); th.textContent = sz; table.tHead.rows[0].appendChild(th);
    [].forEach.call(table.tBodies[0].rows, function (tr, i) {
      var td = document.createElement('td'), x = document.createElement('input');
      x.type = 'number'; x.min = '0'; x.step = '1'; x.inputMode = 'numeric';
      var first = tr.querySelector('input'); x.name = i === 0 ? 'all[' + sz + ']' : first.name.replace(/\[[^\]]*\]$/, '[' + sz + ']');
      x.placeholder = i === 0 ? '0' : 'same';
      td.appendChild(x); tr.appendChild(td);
    });
    inp.value = '';
    table.tBodies[0].rows[0].lastChild.firstChild.focus();
  }
  btn.addEventListener('click', add);
  inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); add(); } });
})();
</script>
<script src="<?= h(asset('assets/vendor/jspdf.umd.min.js')) ?>"></script>
<script>
// Pieces per size from the fabric kg of each colour: stock now + new pieces in the ratio of the minimum stock (same as plan_pieces() in inc/plan.php).
(function () {
  var form = document.getElementById('planForm');
  if (!form) return;
  var D = JSON.parse(form.dataset.plan), out = document.getElementById('planOut'), pdfBtn = document.getElementById('planPdf');
  var esc = function (v) { return String(v).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  function fabricG() { // grams of fabric for one finished piece, waste included
    var w = Math.min(80, Math.max(0, parseFloat(document.getElementById('planWaste').value) || 0)), g = {};
    form.querySelectorAll('[data-g]').forEach(function (i) { var v = parseFloat(i.value); if (v > 0) g[i.dataset.g] = v / (1 - w / 100); });
    return g;
  }
  // Stock now + new pieces in the ratio of the minimum stock: the level k where the pieces (or fabric) needed to lift
  // every size that is behind to k × its ratio uses the whole budget (same as plan_level_fill() in inc/plan.php).
  function levelFill(budget, ratio, stock, cost) {
    var sizes = D.sizes.filter(function (s) { return ratio[s] > 0; });
    var use = function (k) { return sizes.reduce(function (t, s) { return t + Math.max(0, k * ratio[s] - (stock[s] || 0)) * cost(s); }, 0); };
    var lo = 0, hi = 1;
    while (use(hi) < budget && hi < 1e9) hi *= 2;
    for (var i = 0; i < 80; i++) { var mid = (lo + hi) / 2; if (use(mid) <= budget) lo = mid; else hi = mid; }
    var exact = {}; sizes.forEach(function (s) { exact[s] = Math.max(0, lo * ratio[s] - (stock[s] || 0)); });
    return { exact: exact, k: lo, sizes: sizes };
  }
  function pieces(kg, ratio, f, stock) {
    stock = stock || {};
    var sizes = D.sizes.filter(function (s) { return ratio[s] > 0; }), out = {};
    for (var i = 0; i < sizes.length; i++) { if (!f[sizes[i]]) return null; }
    if (!sizes.length || kg <= 0) return {};
    var L = levelFill(kg * 1000, ratio, stock, function (s) { return f[s]; }), left = kg * 1000;
    sizes.forEach(function (s) { out[s] = Math.floor(L.exact[s] + 1e-9); left -= out[s] * f[s]; });
    var behind = function (s) { return L.k * ratio[s] - (stock[s] || 0) - out[s]; };
    for (;;) {
      var best = null;
      sizes.forEach(function (s) { if (f[s] <= left + 1e-9 && (best === null || behind(s) > behind(best))) best = s; });
      if (best === null) break;
      out[best]++; left -= f[best];
    }
    return out;
  }
  // Simple way: kg × pieces per kg, shared so stock now + new pieces is in the ratio — same as plan_pieces_count() in inc/plan.php.
  function piecesCount(total, ratio, stock) {
    stock = stock || {};
    var sizes = D.sizes.filter(function (s) { return ratio[s] > 0; }), out = {}, rest = [];
    if (!sizes.length || total <= 0) return {};
    var L = levelFill(total, ratio, stock, function () { return 1; });
    sizes.forEach(function (s, i) { out[s] = Math.floor(L.exact[s] + 1e-9); rest.push([L.exact[s] - out[s], i, s]); });
    rest.sort(function (a, b) { return b[0] - a[0] || a[1] - b[1]; });
    var left = total - sizes.reduce(function (a, s) { return a + out[s]; }, 0);
    for (var i = 0; i < left; i++) out[rest[i % rest.length][2]]++;
    return out;
  }
  function method() { return form.querySelector('[name=method]:checked').value; }
  function perKg() { return Math.max(0, parseFloat(document.getElementById('planPerKg').value) || 0); }
  var plan = [], edits = {}, suggest = [];
  function rollKg() { return Math.max(0.5, parseFloat(document.getElementById('planRoll').value) || 20); }
  var r1 = function (v) { return Math.round(v * 10) / 10; };
  function run() {
    var byCount = method() === 'count';
    form.querySelector('.plan-count').hidden = !byCount; form.querySelector('.plan-grams').hidden = byCount;
    var f = byCount ? {} : fabricG(), html = '', any = false, missing = [];
    plan = [];
    D.colors.forEach(function (c, i) {
      var ratio = c.min, need = 0, per = 0, ok = true;
      // fabric to bring every size up to its minimum, keeping the ratio
      var rsum = 0;
      D.sizes.forEach(function (s) {
        if (!(ratio[s] > 0)) return;
        rsum += ratio[s];
        need = Math.max(need, Math.max(0, ratio[s] - (c.stock[s] || 0)) / ratio[s]);
        if (byCount) return;
        if (!f[s]) { ok = false; if (missing.indexOf(s) < 0) missing.push(s); return; }
        per += ratio[s] * f[s];
      });
      // fabric to bring every size up to its minimum, keeping the ratio
      var needKg = !ok || need <= 0 ? 0 : byCount ? (perKg() ? Math.ceil(need * rsum / perKg() * 10) / 10 : 0) : Math.ceil(need * per / 100) / 10;
      var needEl = form.querySelector('[data-need="' + i + '"]');
      suggest[i] = !ok || (byCount && !perKg()) ? 0 : needKg;
      var nh = !ok || (byCount && !perKg()) ? '' : need > 0 ? '<button type="button" class="linkbtn" data-use="' + i + '" data-suggest="' + needKg + '">' + needKg + ' kg · ' + Math.ceil(needKg / rollKg() - 1e-9) + ' roll' + (Math.ceil(needKg / rollKg() - 1e-9) === 1 ? '' : 's') + '</button>' : '✓ at minimum';
      if (needEl.dataset.h !== nh) { needEl.innerHTML = nh; needEl.dataset.h = nh; } // redrawn only when it changes, so a tap is not lost
      var kg = parseFloat(form.querySelector('[data-kg="' + i + '"]').value) || 0;
      if (kg <= 0) return;
      var pcs = byCount ? piecesCount(Math.round(kg * perKg()), ratio, c.stock) : pieces(kg, ratio, f, c.stock); // stock + these = in the ratio
      if (!pcs) return;
      var total = 0, used = 0;
      D.sizes.forEach(function (s) { total += pcs[s] || 0; used += (pcs[s] || 0) * (f[s] || 0); });
      if (!total) return;
      any = true;
      // numbers changed by hand win over the calculated ones
      var edited = {};
      Object.keys(edits).forEach(function (k) { var p2 = k.split('|'); if (+p2[0] === i) { pcs[p2[1]] = edits[k]; edited[p2[1]] = true; } });
      total = 0; D.sizes.forEach(function (s) { total += pcs[s] || 0; });
      plan.push({ ci: i, color: c.name, kg: kg, rolls: r1(kg / rollKg()), pcs: pcs, total: total, used: used / 1000, stock: c.stock, min: c.min, edited: edited });
    });
    if (missing.length) html += '<p class="err-text small">Type the grams per piece for ' + missing.join(', ') + ' to plan those sizes.</p>';
    if (any) {
      var sz = D.sizes.filter(function (s) { return plan.some(function (p) { return p.pcs[s]; }); }), grand = 0, kgAll = 0;
      html += '<div class="table-wrap"><table class="table compact plan-result"><thead><tr><th>Colour</th><th class="num">Rolls</th><th class="num">Fabric</th>' + sz.map(function (s) { return '<th class="num">' + esc(s) + '</th>'; }).join('') + '<th class="num">Pieces</th></tr></thead><tbody>';
      plan.forEach(function (p) {
        grand += p.total; kgAll += p.kg;
        html += '<tr><td><b>' + esc(p.color) + '</b></td><td class="num">' + p.rolls + '</td><td class="num">' + p.kg + ' kg</td>' + sz.map(function (s) {
          var after = (p.stock[s] || 0) + (p.pcs[s] || 0);
          return '<td class="num"><input type="number" min="0" step="1" inputmode="numeric" class="plan-edit' + (p.edited[s] ? ' edited' : '') + '" data-edit="' + p.ci + '|' + esc(s) + '" value="' + (p.pcs[s] || 0) + '" aria-label="' + esc(p.color + ' ' + s) + '">'
            + (p.min[s] ? '<small class="muted" title="Stock after this production"> → <span data-after="' + p.ci + '|' + esc(s) + '">' + after + '</span></small>' : '') + '</td>';
        }).join('') + '<td class="num"><b data-rowtotal="' + p.ci + '">' + p.total + '</b></td></tr>';
      });
      html += '</tbody><tfoot><tr><td><b>Total</b></td><td class="num"><b>' + r1(kgAll / rollKg()) + '</b></td><td class="num"><b>' + Math.round(kgAll * 10) / 10 + ' kg</b></td>' + sz.map(function (s) {
        return '<td class="num"><b data-coltotal="' + esc(s) + '">' + plan.reduce(function (a, p) { return a + (p.pcs[s] || 0); }, 0) + '</b></td>';
      }).join('') + '<td class="num"><b data-grand>' + grand + '</b></td></tr></tfoot></table></div>'
        + '<p class="hint">Pieces to cut — change any number by hand (shown yellow); → stock after this production.'
        + ' <button type="button" class="linkbtn" data-reset-edits' + (Object.keys(edits).length ? '' : ' hidden') + '>↺ Back to the calculated numbers</button></p>';
    }
    out.innerHTML = html;
    [pdfBtn, document.getElementById('planPdfVendor'), document.getElementById('planPdfCut')].forEach(function (b) { b.disabled = !any; });
  }
  // A number typed in the result table: kept, totals follow (the table is not redrawn while typing).
  function onEdit(inp) {
    var k = inp.dataset.edit, ci = +k.split('|')[0], s = k.split('|')[1], v = Math.max(0, parseInt(inp.value, 10) || 0);
    edits[k] = v; inp.classList.add('edited');
    var p = plan.find(function (x) { return x.ci === ci; }); if (!p) return;
    p.pcs[s] = v; p.edited[s] = true; p.total = D.sizes.reduce(function (a, z) { return a + (p.pcs[z] || 0); }, 0);
    var a = out.querySelector('[data-after="' + k + '"]'); if (a) a.textContent = (p.stock[s] || 0) + v;
    out.querySelector('[data-rowtotal="' + ci + '"]').textContent = p.total;
    var ct = out.querySelector('[data-coltotal="' + s + '"]'); if (ct) ct.textContent = plan.reduce(function (t, x) { return t + (x.pcs[s] || 0); }, 0);
    out.querySelector('[data-grand]').textContent = plan.reduce(function (t, x) { return t + x.total; }, 0);
    out.querySelector('[data-reset-edits]').hidden = false;
  }
  var CALC = '[data-kg], [data-rolls], [data-g], #planWaste, #planPerKg, #planRoll, [name=method]';
  function setRolls(i) { var kg = parseFloat(form.querySelector('[data-kg="' + i + '"]').value) || 0; form.querySelector('[data-rolls="' + i + '"]').value = kg ? r1(kg / rollKg()) : ''; }
  form.addEventListener('input', function (e) {
    if (e.target.matches('[data-edit]')) return onEdit(e.target);
    // rolls ↔ kg
    if (e.target.matches('[data-rolls]')) { var rv = parseFloat(e.target.value) || 0; form.querySelector('[data-kg="' + e.target.dataset.rolls + '"]').value = rv ? r1(rv * rollKg()) : ''; }
    if (e.target.matches('[data-kg]')) setRolls(e.target.dataset.kg);
    if (e.target.id === 'planRoll') D.colors.forEach(function (c, i) { setRolls(i); });
    if (e.target.matches(CALC)) edits = {}; // new fabric or method: calculate again
    run();
  });
  form.addEventListener('change', function (e) { if (e.target.matches('[name=method]')) { edits = {}; run(); } });
  out.addEventListener('click', function (e) { if (e.target.closest('[data-reset-edits]')) { edits = {}; run(); } });
  // ✨ Suggested production: whole rolls for every colour below its minimum (everything stays editable)
  function suggestAll() {
    run();
    D.colors.forEach(function (c, i) {
      var rolls = suggest[i] > 0 ? Math.ceil(suggest[i] / rollKg() - 1e-9) : 0;
      form.querySelector('[data-rolls="' + i + '"]').value = rolls || '';
      form.querySelector('[data-kg="' + i + '"]').value = rolls ? r1(rolls * rollKg()) : '';
    });
    edits = {}; run();
    if (!plan.length) out.insertAdjacentHTML('afterbegin', '<p class="ok-text">✓ Every colour and size is at its minimum — nothing to produce.</p>');
    else out.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  document.getElementById('planSuggest').addEventListener('click', suggestAll);
  document.getElementById('planClear').addEventListener('click', function () { form.querySelectorAll('[data-kg], [data-rolls]').forEach(function (x) { x.value = ''; }); edits = {}; run(); });
  form.addEventListener('click', function (e) {
    var b = e.target.closest('[data-use]'); if (!b) return;
    form.querySelector('[data-kg="' + b.dataset.use + '"]').value = b.dataset.suggest; setRolls(b.dataset.use); edits = {}; run();
  });
  // Fabric details (editable, saved for this product)
  var fabBox = form.querySelector('.plan-fabric'), fabTimer;
  function fab() { var o = {}; fabBox.querySelectorAll('[data-fab]').forEach(function (x) { o[x.dataset.fab] = x.value.trim(); }); return o; }
  fabBox.addEventListener('input', function () {
    clearTimeout(fabTimer);
    fabTimer = setTimeout(function () {
      var fd = new FormData(); fd.append('action', 'fabric'); fd.append('csrf', fabBox.dataset.csrf);
      var o = fab(); Object.keys(o).forEach(function (k) { fd.append(k, o[k]); });
      fetch(location.href.split('#')[0], { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true });
    }, 500);
  });
  var slug = function () { return D.product.replace(/[^\w]+/g, '-').replace(/^-|-$/g, '').toLowerCase(); };
  // header + fabric details box, shared by both PDFs
  function pdfTop(doc, title) {
    var y = 18, f = fab();
    doc.setFont('helvetica', 'bold'); doc.setFontSize(16); doc.text(title, 14, y);
    doc.setFont('helvetica', 'normal'); doc.setFontSize(10); doc.text(D.company + ' · ' + D.date, 196, y, { align: 'right' });
    y += 7; doc.setFontSize(12); doc.text(D.product, 14, y); y += 5;
    var rows = [['Fabric', f.fabric], ['GSM', f.gsm], ['Width / dia', f.width], ['Vendor', f.vendor], ['One roll', rollKg() + ' kg'], ['Note', f.note]].filter(function (r) { return r[1]; });
    doc.setFillColor(246, 247, 250); doc.rect(14, y, 182, rows.length * 5.5 + 3, 'F'); y += 5.5; doc.setFontSize(10);
    rows.forEach(function (r) { doc.setFont('helvetica', 'bold'); doc.text(r[0], 17, y); doc.setFont('helvetica', 'normal'); doc.text(String(r[1]), 45, y, { maxWidth: 148 }); y += 5.5; });
    return y + 7;
  }
  function totals() { var t = { rolls: 0, kg: 0 }; plan.forEach(function (p) { t.rolls += p.rolls; t.kg += p.kg; }); t.rolls = r1(t.rolls); t.kg = r1(t.kg); return t; }
  // 1. Fabric order — for the vendor: rolls and kg of each colour
  function pdfVendor() {
    var doc = new window.jspdf.jsPDF({ unit: 'mm', format: 'a4' }), y = pdfTop(doc, 'Fabric order'), t = totals();
    var head = function () {
      doc.setFont('helvetica', 'bold'); doc.setFillColor(238, 241, 246); doc.rect(14, y - 5, 182, 7, 'F');
      doc.text('#', 17, y); doc.text('Colour', 26, y); doc.text('GSM', 110, y); doc.text('Rolls', 160, y, { align: 'right' }); doc.text('Kg', 194, y, { align: 'right' });
      doc.setFont('helvetica', 'normal'); y += 8;
    };
    doc.setFontSize(11); head();
    plan.forEach(function (p, n) {
      if (y > 270) { doc.addPage(); y = 18; head(); }
      doc.text(String(n + 1), 17, y); doc.setFont('helvetica', 'bold'); doc.text(p.color, 26, y); doc.setFont('helvetica', 'normal');
      doc.text(fab().gsm || '', 110, y); doc.text(String(p.rolls), 160, y, { align: 'right' }); doc.text(p.kg + ' kg', 194, y, { align: 'right' });
      doc.setDrawColor(225); doc.line(14, y + 3, 196, y + 3); y += 9;
    });
    doc.setFont('helvetica', 'bold'); doc.text('Total', 26, y); doc.text(String(t.rolls), 160, y, { align: 'right' }); doc.text(t.kg + ' kg', 194, y, { align: 'right' });
    y += 24; doc.setFont('helvetica', 'normal'); doc.setFontSize(10); doc.setDrawColor(150);
    doc.line(14, y, 80, y); doc.line(130, y, 196, y); y += 5; doc.text('Ordered by', 14, y); doc.text('Received by (vendor)', 130, y);
    return doc;
  }
  // 2. Cutting sheet — the fabric and the pieces of each size to cut
  function pdfCut() {
    var doc = new window.jspdf.jsPDF({ unit: 'mm', format: 'a4' }), y = pdfTop(doc, 'Cutting sheet'), t = totals();
    var sz = D.sizes.filter(function (s) { return plan.some(function (p) { return p.pcs[s]; }); });
    var x0 = 96, colW = Math.min(16, 84 / Math.max(1, sz.length));
    doc.setFontSize(9); doc.setTextColor(100);
    doc.text('Pieces per size follow the minimum stock ratio. ' + (method() === 'count' ? perKg() + ' pieces per kg of fabric.'
      : 'Fabric waste ' + (parseFloat(document.getElementById('planWaste').value) || 0) + '%. Grams per piece: '
      + D.sizes.filter(function (s) { return form.querySelector('[data-g="' + s + '"]').value; }).map(function (s) { return s + ' ' + form.querySelector('[data-g="' + s + '"]').value; }).join(', ')), 14, y - 2, { maxWidth: 182 });
    doc.setTextColor(0); y += 7; doc.setFontSize(10);
    var head = function () {
      doc.setFont('helvetica', 'bold'); doc.setFillColor(238, 241, 246); doc.rect(14, y - 5, 182, 7, 'F');
      doc.text('Colour', 16, y); doc.text('Rolls', 66, y, { align: 'right' }); doc.text('Fabric', 90, y, { align: 'right' });
      sz.forEach(function (s, i) { doc.text(s, x0 + i * colW + colW - 2, y, { align: 'right' }); });
      doc.text('Pieces', 194, y, { align: 'right' }); doc.setFont('helvetica', 'normal'); y += 7;
    };
    head();
    var tot = {}, grand = 0;
    plan.forEach(function (p) {
      if (y > 275) { doc.addPage(); y = 18; head(); }
      doc.setFont('helvetica', 'bold'); doc.text(p.color, 16, y); doc.setFont('helvetica', 'normal');
      doc.text(String(p.rolls), 66, y, { align: 'right' }); doc.text(p.kg + ' kg', 90, y, { align: 'right' });
      sz.forEach(function (s, i) { doc.text(String(p.pcs[s] || 0), x0 + i * colW + colW - 2, y, { align: 'right' }); tot[s] = (tot[s] || 0) + (p.pcs[s] || 0); });
      doc.setFont('helvetica', 'bold'); doc.text(String(p.total), 194, y, { align: 'right' }); doc.setFont('helvetica', 'normal');
      grand += p.total;
      doc.setDrawColor(225); doc.line(14, y + 2.5, 196, y + 2.5); y += 8;
    });
    doc.setFont('helvetica', 'bold'); doc.text('Total', 16, y); doc.text(String(t.rolls), 66, y, { align: 'right' }); doc.text(t.kg + ' kg', 90, y, { align: 'right' });
    sz.forEach(function (s, i) { doc.text(String(tot[s] || 0), x0 + i * colW + colW - 2, y, { align: 'right' }); });
    doc.text(String(grand), 194, y, { align: 'right' });
    y += 12; doc.setFont('helvetica', 'normal'); doc.setFontSize(9); doc.setTextColor(100);
    doc.text('Minimum stock per size: ' + D.sizes.map(function (s) { return s + ' ' + (D.colors[0] ? (D.colors[0].min[s] || 0) : 0); }).join(', ') + ' (all colours unless set per colour).', 14, y, { maxWidth: 182 });
    return doc;
  }
  document.getElementById('planPdfVendor').addEventListener('click', function () { pdfVendor().save('fabric-order-' + slug() + '.pdf'); });
  document.getElementById('planPdfCut').addEventListener('click', function () { pdfCut().save('cutting-sheet-' + slug() + '.pdf'); });
  pdfBtn.addEventListener('click', function () {
    pdfVendor().save('fabric-order-' + slug() + '.pdf');
    setTimeout(function () { pdfCut().save('cutting-sheet-' + slug() + '.pdf'); }, 400);
  });
  run();
  if (/[?&]suggest=1/.test(location.search)) suggestAll();
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/inc/footer.php'; ?>
