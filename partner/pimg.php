<?php
// A partner product picture by a signed link, for Shopify to download when the partner imports the products CSV
// made in “Export to Shopify”. Only product pictures with a valid signature are served — nothing else in uploads/.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/shop_export.php';

$f = (string)($_GET['f'] ?? '');
$s = (string)($_GET['s'] ?? '');
if (!preg_match('~^\d{4}/\d{2}/[a-f0-9]{24}\.(jpg|png|webp)$~', $f) || !hash_equals(shop_img_sig($f), $s)
    || !q('SELECT 1 FROM design_images di JOIN design_customers dc ON dc.design_id = di.design_id JOIN partners p ON p.code = dc.customer_code WHERE di.filename = ? LIMIT 1', [$f])->fetchColumn()) {
    http_response_code(404);
    exit;
}
$path = APP_ROOT . '/uploads/' . $f;
if (!is_file($path)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($path, PATHINFO_EXTENSION)]);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=2592000');
readfile($path);
