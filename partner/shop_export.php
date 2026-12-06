<?php
// Partner: put the products made here into their Shopify store. Tick the products, type the selling price (one for
// all, or each), download the CSV, then Shopify → Products → Import. See inc/shop_export.php.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/shop_export.php';
require __DIR__ . '/../inc/partner_ui.php';

$pu = require_partner();
$p = $pu['partner'];
$designs = array_values(array_filter(partner_designs($p), fn($d) => $d['product'] !== ''));
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $num = fn($v) => ($t = trim(str_replace([',', '₹', ' '], '', (string)$v))) !== '' && is_numeric($t) ? round((float)$t, 2) : null;
    $all = $num($_POST['price_all'] ?? '');
    $pick = array_map('intval', (array)($_POST['pick'] ?? []));
    $prices = [];
    $chosen = [];
    foreach ($designs as $d) {
        if (!in_array((int)$d['id'], $pick, true)) {
            continue;
        }
        $chosen[] = $d;
        $prices[(int)$d['id']] = $num($_POST['price'][(int)$d['id']] ?? '') ?? $all;
    }
    if (!$chosen) {
        $errors[] = 'Tick at least one product.';
    } else {
        [$rows, $skipped] = shop_export_rows($p, $chosen, $prices);
        if (!$rows) {
            $errors[] = 'Type the selling price (₹) — for all products or for each one.' . ($skipped ? ' Not ready: ' . implode(', ', $skipped) . '.' : '');
        } else {
            $_SESSION['shop_export_note'] = $skipped;
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="shopify-products-' . preg_replace('/[^A-Za-z0-9]+/', '', (string)$p['code']) . '-' . date('Y-m-d') . '.csv"');
            header('Cache-Control: no-store');
            echo shop_export_csv($rows);
            exit;
        }
    }
}
partner_head('Export to Shopify', 'designs', $pu);
?>
<a class="pt-back" href="<?= h(base_url('partner/designs.php')) ?>">‹ Products</a>
<h1 class="pt-title">Export to Shopify</h1>
<p class="pt-sub">Put the products you made here into your Shopify store — with their pictures, colours and sizes.</p>
<ol class="pt-howto">
  <li><b>Tick</b> the products and type your <b>selling price</b>.</li>
  <li>Tap <b>Download for Shopify</b> (a CSV file).</li>
  <li>In Shopify: <b>Products → Import</b> → choose the file → <b>Import products</b>.</li>
</ol>
<p class="pt-hint">Keep the names as they are — Shopify orders then come to Looma with the right product by themselves.</p>
<?php if ($errors): ?><div class="pt-note err" role="alert"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>
<?php if (!$designs): ?>
  <div class="pt-empty"><div class="pt-empty-ico">👕</div><b>No products yet</b><p>Create a product first (T-shirt, colour, mock-up), then export it here.</p>
    <a class="pt-btn filled" href="<?= h(base_url('partner/designs.php?new=1')) ?>">＋ Create your product</a></div>
<?php else: ?>
<form method="post" class="pt-form" id="ptExp">
  <?= csrf_field() ?>
  <section class="pt-card pt-fields">
    <label><span>Price for all ₹</span><input name="price_all" inputmode="decimal" value="<?= h((string)($_POST['price_all'] ?? '')) ?>" placeholder="e.g. 799" id="ptExpAll"></label>
  </section>
  <p class="pt-hint">A price typed for one product below wins over “Price for all”.</p>
  <div class="pt-exp-head"><label class="pt-exp-all"><input type="checkbox" id="ptExpTick" checked> All products (<?= count($designs) ?>)</label></div>
  <section class="pt-card pt-list pt-exp">
    <?php foreach ($designs as $d): [$cols, $sizes] = shop_export_variants($d); $picked = !$_POST || in_array((int)$d['id'], array_map('intval', (array)($_POST['pick'] ?? [])), true); ?>
      <div class="pt-row pt-exp-row">
        <label class="pt-exp-pick"><input type="checkbox" name="pick[]" value="<?= (int)$d['id'] ?>" <?= $picked ? 'checked' : '' ?>>
          <?php if ($d['images']): ?><img class="pt-thumb" src="<?= h(partner_img($d['images'][0])) ?>" alt="" loading="lazy"><?php else: ?><span class="pt-thumb">👕</span><?php endif; ?>
          <span class="pt-row-main"><b><?= h($d['name']) ?></b><small><?= h($d['product'] . ' · ' . $d['gsm']) ?> · <?= h(implode(', ', $cols)) ?> · <?= count($sizes) ?> sizes<?= $d['images'] ? ' · ' . count($d['images']) . ' picture' . (count($d['images']) === 1 ? '' : 's') : ' · no picture' ?></small></span></label>
        <label class="pt-exp-price"><span class="pt-vh">Price for <?= h($d['name']) ?> ₹</span><input name="price[<?= (int)$d['id'] ?>]" inputmode="decimal" placeholder="₹" value="<?= h((string)($_POST['price'][(int)$d['id']] ?? '')) ?>"></label>
      </div>
    <?php endforeach; ?>
  </section>
  <div class="pt-dock"><span id="ptExpN"></span><button class="pt-btn filled" id="ptExpGo">⬇ Download for Shopify</button></div>
</form>
<script>(function () {
  var f = document.getElementById('ptExp'), boxes = f.querySelectorAll('[name="pick[]"]'), all = document.getElementById('ptExpTick');
  function count() { var n = [].filter.call(boxes, function (b) { return b.checked; }).length; document.getElementById('ptExpN').textContent = n + ' product' + (n === 1 ? '' : 's'); all.checked = n === boxes.length; }
  all.addEventListener('change', function () { [].forEach.call(boxes, function (b) { b.checked = all.checked; }); count(); });
  f.addEventListener('change', function (e) { if (e.target.name === 'pick[]') count(); });
  // the price for all shows in each empty price box as a hint
  document.getElementById('ptExpAll').addEventListener('input', function (e) { [].forEach.call(f.querySelectorAll('.pt-exp-price input'), function (i) { i.placeholder = e.target.value ? '₹' + e.target.value : '₹'; }); });
  count();
})();</script>
<?php endif; ?>
<?php partner_foot(); ?>
