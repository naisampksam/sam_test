<?php
// Partner: live order total for the New order form (same price as the order: T-shirts, printing, packing, shipping,
// COD charge, GST). Reads the form as it is; lines not finished yet are left out. Returns JSON.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partner_money.php';

$pu = require_partner();
$p = $pu['partner'];
header('Content-Type: application/json');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo '{}';
    exit;
}
csrf_check();
$in = $_POST;
// the customer part may still be empty: only the T-shirts matter for the price (the pincode for Kerala shipping)
foreach (['ship_name' => 'x', 'ship_phone' => '9999999999', 'ship_address' => 'x'] as $k => $v) {
    if (trim((string)($in[$k] ?? '')) === '') {
        $in[$k] = $v;
    }
}
$pin = preg_replace('/\D/', '', (string)($in['ship_pincode'] ?? ''));
if (!preg_match('/^[1-9]\d{5}$/', $pin)) {
    $in['ship_pincode'] = '560001';
}
if (($in['payment_type'] ?? '') === 'cod' && trim((string)($in['cod_amount'] ?? '')) === '') {
    $in['cod_amount'] = '1';
}
[$d] = partner_order_clean($p, $in);
$items = array_values(array_filter($d['items'] ?? [], fn($it) => (int)$it['design_id'] && $it['gsm'] !== '' && $it['product'] !== '' && $it['color'] !== '' && $it['size'] !== ''));
if (!$items) {
    echo json_encode(['total' => 0, 'pcs' => 0]);
    exit;
}
[$lines, $t] = partner_quote($p, $items, (string)$d['payment_type'], partner_dest($d));
// the full bill, shown when they tap the order total: each line, GST, round off, total (and the wallet after it)
$bill = array_map(fn($l) => ['d' => (string)$l['description'], 'q' => (float)$l['qty'], 'r' => round((float)$l['rate'], 2), 'a' => round((float)$l['amount'], 2)], $lines);
$tax = round((float)$t['tax_total'] + (float)($t['ship_tax'] ?? 0), 2);
$acct = partner_account($p);
echo json_encode(['total' => round((float)$t['total'], 2), 'pcs' => array_sum(array_column($items, 'qty')), 'pincode' => (bool)preg_match('/^[1-9]\d{5}$/', $pin),
    'lines' => $bill, 'subtotal' => round((float)$t['subtotal'], 2), 'gst' => $tax, 'gst_on' => (bool)$p['gst_add'], 'round' => round((float)$t['round_off'], 2),
    'wallet' => $p['pay_mode'] === 'wallet' ? round((float)$acct['free'], 2) : null, 'held' => $p['pay_mode'] === 'wallet' ? round((float)$acct['held'], 2) : 0], JSON_UNESCAPED_UNICODE);
