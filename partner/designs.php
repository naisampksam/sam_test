<?php
// Partner: their products (tab “Products”). A product = T-shirt + colour + mock-up (made here on a T-shirt picture,
// or ready photos uploaded) + print file link. Saved once, then added to an order in one tap; can be edited.
// Lives in Looma's Saved designs, linked to them. Mock-ups are stored small (1200px WebP).
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partners.php';
require __DIR__ . '/../inc/partner_ui.php';
require __DIR__ . '/../inc/partner_studio.php';
require __DIR__ . '/../inc/shop_import.php';
require __DIR__ . '/../inc/partner_extras.php';

$pu = require_partner();
$p = $pu['partner'];
$errors = [];
$editId = (int)($_GET['edit'] ?? 0);
$ed = $editId ? partner_design($p, $editId) : null;
if ($editId && !$ed) {
    http_response_code(404);
    exit('Product not found.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'delete') {
        $err = partner_delete_product($pu, (int)($_POST['design_id'] ?? 0));
        flash($err ?? 'Product deleted.', $err ? 'err' : 'ok');
        redirect('partner/designs.php');
    }
    if (($_POST['action'] ?? '') === 'link') {
        $err = partner_design_link($pu, (int)($_POST['design_id'] ?? 0), (string)($_POST['print_link'] ?? ''));
        flash($err ?? 'Print file link saved.', $err ? 'err' : 'ok');
        redirect('partner/designs.php');
    }
    [$newId, $errors] = partner_save_product($pu, $_POST, $_FILES['photos'] ?? null, $ed ? $editId : null);
    if ($newId && !$errors) {
        flash('Product “' . trim((string)($_POST['name'] ?? ($ed['name'] ?? ''))) . '” saved.' . ($ed ? '' : ' Add it to a new order in one tap.'));
        redirect('partner/designs.php');
    }
}
$designs = partner_designs($p);
$showForm = $ed || !empty($_GET['new']) || $errors || !$designs;
// form values: what was typed, else the product being edited
$v = [
    'name' => $_POST['name'] ?? ($ed['name'] ?? ''),
    'tshirt' => $_POST['tshirt'] ?? ($ed && $ed['product'] !== '' ? $ed['gsm'] . '|' . $ed['product'] : ''),
    'color' => $_POST['color'] ?? ($ed['color'] ?? ''),
    'print_link' => $_POST['print_link'] ?? (string)($ed['extra']['print_link'] ?? ''),
    'note' => $_POST['note'] ?? (string)($ed['extra']['partner_note'] ?? ''),
];
$edImgs = $ed ? q('SELECT id, filename FROM design_images WHERE design_id = ? ORDER BY id', [$editId])->fetchAll() : [];
$removed = array_map('intval', (array)($_POST['remove_img'] ?? []));
$cat = catalog(true);
partner_head($ed ? 'Edit ' . $ed['name'] : ($showForm && empty($designs) || !empty($_GET['new']) ? 'Create your product' : 'Products'), 'designs', $pu);
?>
<?php if ($ed || ($showForm && $designs)): ?><a class="pt-back" href="<?= h(base_url('partner/designs.php')) ?>">‹ Products</a>
<?php elseif ($showForm): ?><a class="pt-back" href="<?= h(base_url('partner/index.php')) ?>">‹ Home</a><?php endif; ?>
<div class="pt-head">
  <div><h1 class="pt-title"><?= $ed ? 'Edit product' : ($showForm ? 'Create your product' : 'Products') ?></h1>
    <p class="pt-sub"><?= $ed ? h($ed['name']) : ($showForm ? 'Choose the T-shirt and colour, put your design on it, and save. Then add it to any order in one tap.' : 'Your T-shirts with your design — saved once, added to an order in one tap.') ?></p></div>
  <?php if (!$showForm): ?><div class="pt-head-acts"><a class="pt-btn filled" href="?new=1">＋ Create your product</a>
    <a class="pt-btn tinted" href="<?= h(base_url('partner/shop_import.php')) ?>">⬆ Import from Shopify</a>
    <?php if ($designs): ?><a class="pt-btn tinted" href="<?= h(base_url('partner/shop_export.php')) ?>">⬇ Export to Shopify</a><?php endif; ?></div><?php endif; ?>
</div>
<?php if ($showForm && !$ed): ?>
<a class="pt-imp-cta" href="<?= h(base_url('partner/shop_import.php')) ?>"><span aria-hidden="true">🛍</span><span><b>Have a Shopify store?</b><small>Import all your products in one go instead</small></span><span aria-hidden="true">›</span></a>
<?php endif; ?>
<?php if ($showForm && !($ed && partner_design_fixed($ed))): ?>
<a class="pt-imp-cta pt-help-cta" id="pdHelp" href="<?= h(partner_design_help_link($p)) ?>" target="_blank" rel="noopener" data-base="<?= h(partner_design_help_link($p)) ?>"><span aria-hidden="true">💬</span><span><b>Need help? WhatsApp Looma</b><small>One tap sends what you filled in — we make the design or product with you</small></span><span aria-hidden="true">›</span></a>
<?php endif; ?>
<?php if ($ed && partner_design_fixed($ed)): $fx = partner_item_price($p, (string)$ed['gsm'], (string)$ed['product'], (int)$ed['id']); ?>
<form method="post" class="pt-form-block pt-fixed" id="fixedProduct"><?= csrf_field() ?>
  <section class="pt-card pt-fixed-card">
    <?php if ($ed['images']): ?><img src="<?= h(partner_img($ed['images'][0])) ?>" alt="" class="pt-fixed-img"><?php endif; ?>
    <div><span class="pt-badge-looma">Made by Looma</span>
      <p class="pt-sub">The design and print stay as Looma made them. To change them, message Looma. You choose the T-shirts and colours it comes in.</p>
      <p><b>🖨 <?= h(design_print_text($ed)) ?></b></p>
      <div class="pt-price"><div class="pt-price-main"><small>Your price per T-shirt (fixed<?= $fx['gst'] ? ', before GST' : '' ?>)</small><b>₹<?= h(number_format($fx['piece'])) ?></b>
        <?php if ($fx['piece10'] < $fx['piece'] - 0.5): ?><small><?= PARTNER_WHOLESALE ?>+ pieces in one order: <b>₹<?= h(number_format($fx['piece10'])) ?></b> each</small><?php endif; ?></div>
        <div class="pt-price-rows"><span>1 T-shirt delivered in Kerala <b>₹<?= h(number_format($fx['total_kl'])) ?></b></span><span>Outside Kerala <b>₹<?= h(number_format($fx['total_out'])) ?></b></span><?php if ($fx['gst']): ?><span class="pt-hint">Before GST — GST is added on the order.</span><?php endif; ?></div></div>
    </div>
  </section>
  <h2 class="pt-h2">T-shirts &amp; colours</h2>
  <section class="pt-card pt-line">
    <p><b><?= h($ed['product'] . ' · ' . $ed['gsm']) ?></b></p>
    <div class="pt-optsed" data-optsed data-cat="<?= h(json_encode($cat, JSON_UNESCAPED_UNICODE)) ?>" data-main-key="<?= h($ed['gsm'] . '|' . $ed['product']) ?>" data-main-col="<?= h((string)$ed['color']) ?>"
      data-sel="<?= h(json_encode(['colours' => (array)(design_extra($ed)['colours'] ?? []), 'more' => (array)(design_extra($ed)['options_more'] ?? [])], JSON_UNESCAPED_UNICODE)) ?>"></div>
  </section>
  <div class="pt-actions"><button class="pt-btn filled">Save</button><a class="pt-btn plain" href="designs.php">Cancel</a></div>
</form>
<script src="<?= h(asset('assets/partner_opts.js')) ?>"></script>
<?php elseif ($showForm): ?>
<form method="post" enctype="multipart/form-data" class="pt-newdesign pt-form-block" id="newDesign" data-catalog="<?= h(json_encode($cat, JSON_UNESCAPED_UNICODE)) ?>">
  <?= csrf_field() ?>
  <?php if ($errors): ?><div class="pt-note err" role="alert"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>

  <div class="pt-pform"><div class="pt-pf-ts">
  <?php
  // Step 1: the T-shirts as picture cards (photo, name, GSM, T-shirt price), then colour circles; the select below stays
  // for the form (and for no-JS) but is hidden behind the cards
  $ptab = partner_price_table($p, $ed ? (int)$ed['id'] : 0);
  $teeCards = [];
  foreach (studio_config()['products'] as $sp) {
      $own = array_values(array_filter($sp['colours'], fn($c) => !str_contains($c['front'], '#tint')));
      $teeCards[$sp['id']] = ['img' => ($own[0] ?? $sp['colours'][0])['front'], 'n' => count($sp['colours'])];
  }
  ?>
  <h2 class="pt-h2"><span class="pt-stepn2">1</span> Choose your T-shirt</h2>
  <section class="pt-card pt-line pt-prod-ts">
    <div class="pt-tees" id="pdTees" role="radiogroup" aria-label="T-shirt">
      <?php foreach ($cat as $g): foreach ($g['products'] as $pr): $k = $g['gsm'] . '|' . $pr['name']; $tc = $teeCards[$k] ?? null; $tp = $ptab['tshirt'][$k][0] ?? 0; ?>
        <button type="button" class="pt-tee<?= $v['tshirt'] === $k ? ' on' : '' ?>" data-tee="<?= h($k) ?>" role="radio" aria-checked="<?= $v['tshirt'] === $k ? 'true' : 'false' ?>">
          <span class="pt-tee-img"><?php if ($tc): ?><img src="<?= h(preg_replace('/#.*$/', '', $tc['img'])) ?>" alt="" loading="lazy"><?php else: ?>👕<?php endif; ?></span>
          <b><?= h($pr['name']) ?></b><small><?= h($g['gsm']) ?> · <?= count($pr['colors']) ?> colour<?= count($pr['colors']) === 1 ? '' : 's' ?></small>
          <?php if ($tp > 0): ?><em>T-shirt ₹<?= h(number_format($tp)) ?></em><?php endif; ?>
        </button>
      <?php endforeach; endforeach; ?>
    </div>
    <label class="pt-pick pt-vh"><span>T-shirt</span><select name="tshirt" id="pdTshirt" required tabindex="-1">
      <option value="">Choose…</option>
      <?php foreach ($cat as $g): foreach ($g['products'] as $pr): $k = $g['gsm'] . '|' . $pr['name']; ?>
        <option value="<?= h($k) ?>" <?= $v['tshirt'] === $k ? 'selected' : '' ?>><?= h($pr['name'] . ' · ' . $g['gsm']) ?></option>
      <?php endforeach; endforeach; ?>
    </select></label>
    <div class="pt-sub2" id="pdColHead">Colour <small>— tap one; your design goes on it next</small></div>
    <div class="pt-sws" role="radiogroup" id="pdColors" data-color="<?= h($v['color']) ?>"><p class="pt-hint">Choose the T-shirt to see its colours.</p></div>
    <p class="pt-hint pt-colnote">Colours may vary slightly between production batches — order one sample and confirm the colour before a bulk order.</p>
    <p class="pt-hint" id="pdSizes" hidden></p>
    <?php $edOpts = $ed ? design_extra($ed) : []; ?>
    <details class="pt-more pt-moreopts"><summary>More options <small>— other T-shirts &amp; colours this product comes in</small></summary>
    <div class="pt-optsed" data-optsed data-cat="<?= h(json_encode($cat, JSON_UNESCAPED_UNICODE)) ?>" data-main-select="#pdTshirt" data-main-colour="[name=color]"
      data-sel="<?= h(json_encode(['colours' => $_POST ? (array)($_POST['colours'] ?? []) : (array)($edOpts['colours'] ?? []), 'more' => $_POST ? array_values((array)($_POST['more'] ?? [])) : (array)($edOpts['options_more'] ?? [])], JSON_UNESCAPED_UNICODE)) ?>"></div>
    </details>
    <div class="pt-sub2">Print size <small>— your design on the mock-up takes this size; filled in on new orders</small></div>
    <?php $uNow = $_POST ? array_intersect_key($_POST, array_flip(['pf', 'pb', 'sd', 'sm', 'ssz', 'ssz2', 'pf2', 'pb2'])) : ($ed ? partner_design_usual($ed) : []); ?>
    <?= partner_print_pickers('', $uNow) ?>
    <label class="pt-switch pt-neckopt"><span>Neck label with my brand<small>Free with an A4 / A3 / A2 print</small></span><input type="checkbox" name="neck_on" value="1" role="switch" id="pdNeck" <?= ($_POST ? !empty($_POST['neck_on']) : !empty($ed['neck_label_on'])) ? 'checked' : '' ?>><i></i></label>
    <p class="pt-hint">Pocket, A6, A5, A4, A3 or A2 — the size goes by the design’s width. Two separate designs on one side (e.g. a chest logo and a big print)? Each gets its own size box. A design on a sleeve sets the sleeve print by itself.</p>
    <div class="pt-price" id="pdPrice" data-t="<?= h(json_encode($ptab)) ?>" hidden></div>
  </section>

  </div><div class="pt-pf-mock">
  <h2 class="pt-h2" id="pdStep2"><span class="pt-stepn2">2</span> Add your mock-up</h2>
  <div class="pt-seg pt-mk-mode pt-vh" role="radiogroup" aria-label="Mock-up">
    <label><input type="radio" name="mk_mode" value="make" checked><span>Make it here</span></label>
    <label><input type="radio" name="mk_mode" value="upload"><span>Upload photos</span></label>
  </div>
  <div class="pt-mkchoice" role="group" aria-label="How to add the mock-up">
    <button type="button" class="pt-mkc on" data-mk="make"><span class="pt-mkc-ico" aria-hidden="true">🎨</span><b>Make it here</b><small>Put your design or text on the T-shirt</small></button>
    <button type="button" class="pt-mkc" data-mk="upload"><span class="pt-mkc-ico" aria-hidden="true">📷</span><b>Upload mock-up photos</b><small>You already have them (front / back)</small></button>
  </div>
  <div id="pdMake">
    <div class="pt-mk-empty" id="pdPick"><span aria-hidden="true">👕</span><b>Pick a T-shirt and a colour in step 1</b><small>The designer opens here</small></div>
    <?php require __DIR__ . '/../inc/partner_studio_markup.php'; ?>
  </div>
  <label class="pt-drop" id="ptDrop" hidden>
    <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple data-up="<?= h(base_url('partner/upload_temp.php')) ?>" data-up-kind="photo" data-up-name="tmp_photo[]" data-up-list="#pdUps" data-up-max="8">
    <span class="pt-drop-empty"><span class="pt-empty-ico">🖼</span><b>Add mock-up photos</b><small>Front and back · JPG, PNG or WEBP · up to 8 · made small on your phone and sent at once</small></span>
  </label>
  <div class="pt-ups" id="pdUps" hidden></div>
  <?php if ($edImgs): ?>
    <div class="pt-sub2">Saved pictures <small>— tap ✕ to remove</small></div>
    <p class="pt-hint">Changed the colour? Make a new mock-up above and remove the old picture.</p>
    <div class="pt-mk-saved">
      <?php foreach ($edImgs as $im): ?>
        <label class="pt-mk-old"><img src="<?= h(partner_img($im['filename'])) ?>" alt="" loading="lazy">
          <input type="checkbox" name="remove_img[]" value="<?= (int)$im['id'] ?>" <?= in_array((int)$im['id'], $removed, true) ? 'checked' : '' ?>><i aria-label="Remove">✕</i></label>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <div id="pdMade"></div>
  </div><div class="pt-pf-det">
  <h2 class="pt-h2"><span class="pt-stepn2">3</span> Name &amp; save</h2>
  <section class="pt-card pt-fields">
    <label><span>Product name</span><input name="name" required maxlength="150" value="<?= h($v['name']) ?>" placeholder="As you call it, e.g. Kanye Black Oversized"></label>
    <label class="tall"><span>Note</span><textarea name="note" rows="2" maxlength="2000" placeholder="Optional: where it prints, size, anything special"><?= h($v['note']) ?></textarea></label>
  </section>
  <?php $pfNow = $ed ? (design_extra($ed)['print_file'] ?? null) : null; $pfId = (string)($_POST['print_file_id'] ?? ''); ?>
  <section class="pt-card pt-printfile" id="pdPrintFile" data-up="<?= h(base_url('partner/print_upload.php')) ?>">
    <div class="pt-pf-head"><b>Original design file</b><span class="pt-req">Required</span></div>
    <p class="pt-pf-sub">Your full-size design, for printing. Upload it here — please don’t send it on WhatsApp.</p>
    <label class="pt-pf-drop" data-pf-pick><input type="file" data-pf-file accept=".png,.pdf,.jpg,.jpeg,.svg,.ai,.psd,.tif,.tiff,.eps,.zip,.webp" hidden>
      <span class="pt-pf-ico" aria-hidden="true">⬆</span><b>Upload original design file</b><small>PNG, PDF, AI, PSD … · up to 500 MB · saved in Looma’s Google Drive</small></label>
    <div class="pt-pf-prog" data-pf-prog hidden><div class="pt-pf-bar"><span data-pf-bar></span></div><small data-pf-msg></small></div>
    <p class="pt-pf-done" data-pf-done<?= $pfNow || $pfId !== '' ? '' : ' hidden' ?>>✓ <b data-pf-name><?= h($pfId !== '' ? (string)($_POST['print_file_name'] ?? 'Print file') : (string)($pfNow['name'] ?? '')) ?></b> is in Looma’s Drive <button type="button" class="pt-linkbtn" data-pf-change>Change</button></p>
    <p class="pt-hint err" data-pf-err hidden></p>
    <input type="hidden" name="print_file_id" value="<?= h($pfId) ?>" data-pf-id><input type="hidden" name="print_file_name" value="<?= h((string)($_POST['print_file_name'] ?? '')) ?>" data-pf-nm>
    <details class="pt-more"<?= !$pfNow && $pfId === '' && $v['print_link'] !== '' ? ' open' : '' ?>><summary>Or paste a Google Drive link</summary>
      <input name="print_link" type="url" inputmode="url" value="<?= h($v['print_link']) ?>" placeholder="https://drive.google.com/…" data-pf-link aria-label="Google Drive link">
      <p class="pt-hint">Set sharing to “Anyone with the link”.</p></details>
    <p class="pt-pf-note">✍️ Texts you add in the designer are sent automatically.</p>
  </section>
  <div class="pt-actions"><button class="pt-btn filled"><?= $ed ? 'Save changes' : 'Save product' ?></button><?php if ($designs): ?><a class="pt-btn plain" href="designs.php">Cancel</a><?php endif; ?></div>
  </div></div>
</form>
<script>
(function () {
  var box = document.getElementById('pdPrice'), sel = document.getElementById('pdTshirt'); if (!box || !sel) return;
  var T = JSON.parse(box.dataset.t || '{}'), f = document.getElementById('newDesign');
  var g = function (k) { var e = f.querySelector('[data-' + k + ']'); return e ? e.value : ''; };
  var r = function (n) { return '₹' + Math.round(n).toLocaleString('en-IN'); };
  function show() {
    var ts = T.tshirt[sel.value]; box.hidden = !ts; if (!ts) return;
    var pf = g('pf'), pb = g('pb'), sd = g('sd'), sm = g('sm'), ssz = g('ssz'), ssz2 = g('ssz2'), neck = document.getElementById('pdNeck').checked;
    var s1 = 0, s10 = 0, big = false, emb = false, unset = !pf || !pb;
    // a second design on the front / back is priced by its own size
    [pf && pf !== 'none' ? g('pf2') : '', pb && pb !== 'none' ? g('pb2') : '', pf, pb].forEach(function (z) { if (z && z !== 'none' && T.print[z]) { s1 += T.print[z][0]; s10 += T.print[z][1]; if (['A4', 'A3', 'A2'].indexOf(z.toUpperCase()) >= 0) big = true; } });
    if (sd) { var n = sd === 'B' ? 2 : 1; if (sm === 'emb') emb = true; else if (ssz && T.print[ssz]) {
      var r2 = sd === 'B' && ssz2 && T.print[ssz2] ? T.print[ssz2] : null; // both sleeves, right one its own size
      s1 += r2 ? T.print[ssz][0] + r2[0] : T.print[ssz][0] * n; s10 += r2 ? T.print[ssz][1] + r2[1] : T.print[ssz][1] * n; } else unset = true; }
    if (neck && !big) { s1 += T.neck[0]; s10 += T.neck[1]; }
    var p1 = T.design !== null ? T.design : s1, p10 = T.design !== null ? Math.min(T.design, s10 || T.design) : s10;
    // every part on its own line, before GST; GST and the total after
    var plain = pf === 'none' && pb === 'none' && !sd, base = ts[0] + p1, base10 = ts[1] + p10;
    var shipKl = T.packing + T.ship_kl, shipOut = T.packing + T.ship_out, rr = function (n) { return '₹' + (Math.round(n * 100) / 100).toLocaleString('en-IN', { maximumFractionDigits: 2 }); };
    var ship = function (first, extra, n) { return first * Math.ceil(n / 3) + extra * ((n - 1) % 3); }; // boxes of 3 (as the order)
    var row = function (l, v, cls) { return '<div class="pt-prow' + (cls ? ' ' + cls : '') + '"><span>' + l + '</span><b>' + v + '</b></div>'; };
    box.innerHTML = '<div class="pt-ptable">'
      + row('T-shirt', rr(ts[0])) + (plain ? '' : row('Printing', rr(p1)))
      + row('Price per T-shirt <small>(before GST)</small>', rr(base), 'sub')
      + (base10 < base - 0.5 ? row(T.wholesale + '+ pieces in one order <small>(wholesale)</small>', rr(base10) + ' each') : '')
      + '<div class="pt-psec">Shipping &amp; packing (1 T-shirt)</div>'
      + row('In Kerala', rr(shipKl)) + row('Outside Kerala', rr(shipOut))
      + '<p class="pt-hint">More T-shirts in one order, boxes of 3: Kerala ' + [2, 3, 4, 7].map(function (n) { return n + ' pcs ' + rr(T.packing + ship(T.ship_kl, T.extra_kl, n)); }).join(' · ')
      + ' — outside ' + [2, 3, 4, 7].map(function (n) { return n + ' pcs ' + rr(T.packing + ship(T.ship_out, T.extra_out, n)); }).join(' · ') + '</p>'
      + '<div class="pt-psec">Total for 1 T-shirt delivered' + (T.gst > 1 ? ' <small>(before GST)</small>' : '') + '</div>'
      + row('In Kerala', r(base + shipKl), 'tot') + row('Outside Kerala', r(base + shipOut), 'tot')
      + (T.cod > 0 ? row('COD orders add', rr(T.cod)) : '')
      + (T.gst > 1 ? '<p class="pt-hint">GST is added on the order.</p>' : '')
      + '</div><div class="pt-price-rows">'
      + (emb ? '<span class="pt-hint">Sleeve embroidery: Looma adds its price (by stitches).</span>' : '')
      + (unset ? '<span class="pt-hint">Pick the print sizes for the exact price.</span>' : '') + '</div>';
  }
  f.addEventListener('change', function (e) { if (e.target.matches('#pdTshirt, [data-pf], [data-pb], [data-pf2], [data-pb2], [data-sd], [data-sm], [data-ssz], [data-ssz2], #pdNeck')) show(); }); show();
})();
</script>
<?php if ($ed): ?>
<form method="post" class="pt-del" onsubmit="return confirm('Delete “' + <?= h(json_encode($ed['name'])) ?> + '”? It goes from your products. Orders already sent are not changed.')">
  <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="design_id" value="<?= (int)$ed['id'] ?>">
  <button class="pt-btn plain pt-danger">Delete this product</button>
</form>
<?php endif; ?>
<link rel="stylesheet" href="<?= h(asset('assets/studio/fonts.css')) ?>">
<link rel="stylesheet" href="<?= h(asset('assets/studio/studio.css')) ?>">
<script src="<?= h(asset('assets/studio/studio.js')) ?>"></script>
<script src="<?= h(asset('assets/partner_upload.js')) ?>"></script>
<script src="<?= h(asset('assets/partner_product.js')) ?>"></script>
<script src="<?= h(asset('assets/print_upload.js')) ?>"></script>
<script src="<?= h(asset('assets/partner_opts.js')) ?>"></script>
<?php endif; ?>
<?php if ($designs && !$ed): ?>
<?php if ($showForm): ?><h2 class="pt-h2">Your products</h2><?php endif; ?>
<?php $dPrice = [];
foreach ($designs as $d) {
    if ($d['product'] !== '' && catalog_product((string)$d['gsm'], (string)$d['product'])) {
        $dPrice[(int)$d['id']] = partner_item_price($p, (string)$d['gsm'], (string)$d['product'], (int)$d['id']) + ['name' => $d['name']];
    }
}
if ($dPrice): ?>
<details class="pt-card pt-calc" id="calc"><summary>💰 Price &amp; profit calculator</summary>
  <div class="pt-calc-f" data-prices="<?= h(json_encode($dPrice, JSON_UNESCAPED_UNICODE)) ?>">
    <label><span>Product</span><select data-c="d"><?php foreach ($dPrice as $id => $x): ?><option value="<?= $id ?>"><?= h($x['name']) ?></option><?php endforeach; ?></select></label>
    <label><span>You sell it for ₹</span><input data-c="sell" inputmode="decimal" placeholder="e.g. 799"></label>
    <label><span>Delivered to</span><select data-c="to"><option value="kl">Kerala</option><option value="out">Outside Kerala</option></select></label>
    <label><span>Payment</span><select data-c="pay"><option value="prepaid">Prepaid</option><option value="cod">COD</option></select></label>
  </div>
  <div class="pt-calc-out" aria-live="polite"></div>
</details>
<script>
(function () {
  var f = document.querySelector('.pt-calc-f'); if (!f) return;
  var P = JSON.parse(f.dataset.prices), out = document.querySelector('.pt-calc-out'), g = function (k) { return f.querySelector('[data-c="' + k + '"]'); };
  var r = function (n) { return '₹' + Math.round(n).toLocaleString('en-IN'); };
  function calc() {
    var x = P[g('d').value]; if (!x) return;
    var cost = x['total_' + g('to').value] + (g('pay').value === 'cod' ? x.cod : 0), sell = parseFloat((g('sell').value || '').replace(/[^\d.]/g, ''));
    out.innerHTML = '<span>T-shirt + printing <b>' + r(x.piece) + '</b></span><span>Packing + shipping' + (g('pay').value === 'cod' ? ' + COD' : '') + ' <b>' + r(cost - x.piece) + '</b></span>'
      + '<span class="tot">You pay Looma <b>' + r(cost) + '</b>' + (x.gst ? ' <small>+ GST</small>' : '') + '</span>'
      + (x.piece10 < x.piece - 0.5 ? '<span>10+ pieces in one order: T-shirt + printing <b>' + r(x.piece10) + '</b> each (wholesale)</span>' : '')
      + (sell > 0 ? '<span class="tot ' + (sell - cost >= 0 ? 'ok' : 'bad') + '">Your profit <b>' + r(sell - cost) + '</b> <small>(' + Math.round((sell - cost) / sell * 100) + '%)</small></span>' : '<span class="hint">Type your selling price to see the profit.</span>');
  }
  f.addEventListener('input', calc); f.addEventListener('change', calc); calc();
})();
</script>
<?php endif; ?>
<?php if (count($designs) > 3): ?>
<div class="pt-psearch"><input type="search" id="ptPSearch" placeholder="Search your products…" aria-label="Search your products" autocomplete="off"><small id="ptPNone" hidden>No product matches.</small></div>
<?php endif; ?>
<div class="pt-grid" id="ptPGrid">
  <?php foreach ($designs as $d): ?>
    <div class="pt-dwrap" data-q="<?= h(mb_strtolower($d['name'] . ' ' . $d['product'] . ' ' . $d['color'] . ' ' . implode(' ', (array)($d['extra']['colours'] ?? [])))) ?>"><a class="pt-dcard" href="<?= h(base_url('partner/order.php?new=1&design=' . (int)$d['id'])) ?>" title="Order this product">
      <?php if ($d['images']): ?><img src="<?= h(partner_img($d['images'][0])) ?>" alt="" loading="lazy"><?php else: ?><span class="pt-tile-ph">👕</span><?php endif; ?>
      <span><b><?= h($d['name']) ?></b><small><?= $d['product'] !== '' ? h($d['product'] . ' · ' . $d['gsm'] . (count((array)($d['extra']['colours'] ?? [])) > 1 ? ' · ' . implode(', ', $d['extra']['colours']) : ($d['color'] !== '' ? ' · ' . $d['color'] : ''))) : (!empty($d['extra']['partner_new']) ? 'New · Looma checks it' : count($d['images']) . ' photo' . (count($d['images']) === 1 ? '' : 's')) ?></small></span>
      <?php if (isset($dPrice[(int)$d['id']])): $dp = $dPrice[(int)$d['id']]; ?><span class="pt-dprice">₹<?= h(number_format($dp['piece'])) ?> / T-shirt<?= !empty($dp['example']) ? ' (front A4)' : '' ?><?= $dp['piece10'] < $dp['piece'] - 0.5 ? ' · ₹' . h(number_format($dp['piece10'])) . ' at ' . PARTNER_WHOLESALE . '+' : '' ?></span><?php endif; ?>
      <span class="pt-dcard-go">Order ›</span>
    </a>
    <?php $dFixed = partner_design_fixed($d); ?>
    <div class="pt-dacts"><a class="pt-btn tinted pt-small" href="?edit=<?= (int)$d['id'] ?>"><?= $dFixed ? 'Colours' : 'Edit' ?></a>
    <?php if ($dFixed): ?><span class="pt-badge-looma">Made by Looma</span><?php else: ?>
    <form method="post" class="pt-del-mini" onsubmit="return confirm('Delete “' + <?= h(json_encode($d['name'])) ?> + '”? It goes from your products. Orders already sent are not changed.')">
      <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="design_id" value="<?= (int)$d['id'] ?>">
      <button class="pt-btn plain pt-small pt-danger" aria-label="Delete <?= h($d['name']) ?>">Delete</button></form><?php endif; ?>
    <details class="pt-dlink"><summary><?= !empty($d['extra']['print_link']) ? '✓ Print file link' : '＋ Print file link' ?></summary>
      <form method="post" class="pt-dlink-f"><?= csrf_field() ?><input type="hidden" name="action" value="link"><input type="hidden" name="design_id" value="<?= (int)$d['id'] ?>">
        <input name="print_link" type="url" value="<?= h((string)($d['extra']['print_link'] ?? '')) ?>" placeholder="https://drive.google.com/…"><button class="pt-btn tinted pt-small">Save</button></form></details></div></div>
  <?php endforeach; ?>
</div>
<script>
(function () {
  var box = document.getElementById('ptPSearch'); if (!box) return;
  var cards = document.querySelectorAll('#ptPGrid .pt-dwrap'), none = document.getElementById('ptPNone');
  box.addEventListener('input', function () {
    var words = box.value.toLowerCase().trim().split(/\s+/).filter(Boolean), shown = 0;
    cards.forEach(function (c) { var ok = words.every(function (w) { return c.dataset.q.indexOf(w) >= 0; }); c.hidden = !ok; if (ok) shown++; });
    none.hidden = shown > 0;
  });
})();
</script>
<?php endif; ?>
<?php $pending = !$showForm ? shop_import_pending($p) : []; if ($pending): ?>
<div class="pt-note" id="ptFetch" role="status">⏳ Getting your Shopify pictures… <b><?= count($pending) ?></b> left. Keep this page open.</div>
<script>window.addEventListener('load', function () { var ids = <?= json_encode($pending) ?>, left = ids.length, note = document.getElementById('ptFetch'), failed = 0;
  (function next() {
    if (!ids.length) { note.textContent = failed ? '✓ Done. ' + failed + ' picture(s) could not be downloaded — add them with Edit.' : '✓ Pictures added.'; setTimeout(function () { location.reload(); }, 900); return; }
    var fd = new FormData(); fd.append('action', 'fetch'); fd.append('id', ids.shift()); fd.append('csrf', window.CSRF);
    fetch(<?= json_encode(base_url('partner/shop_import.php')) ?>, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); })
      .then(function (j) { if (!j.ok) failed++; }, function () { failed++; })
      .then(function () { left--; note.querySelector('b') && (note.querySelector('b').textContent = left); next(); });
  })(); });</script>
<?php endif; ?>
<?php partner_foot(); ?>
