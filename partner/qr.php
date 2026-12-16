<?php
// The payment QR code this partner pays to (GST / non-GST / their own, chosen by Looma). Only for the logged-in partner,
// or a sign-up on this phone paying its joining amount.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partners.php';
require __DIR__ . '/../inc/partner_money.php';

start_session();
$pu = current_partner_user();
$p = $pu ? $pu['partner'] : null;
if (!$p && !empty($_SESSION['partner_join'])) { // a sign-up paying the joining amount (not approved yet)
    $j = partner_by_id((int)$_SESSION['partner_join']);
    $p = $j && $j['approval'] === 'pending' ? $j : null;
}
$f = $p ? partner_qr_file($p) : '';
$path = $f !== '' ? upload_dir() . '/' . $f : '';
if ($path === '' || !is_file($path)) {
    http_response_code(404);
    exit;
}
session_write_close();
header('Content-Type: image/png');
header('Content-Length: ' . filesize($path));
header_remove('Pragma');
header('X-LiteSpeed-Cache-Control: no-cache');
header('Cache-Control: private, no-cache');
readfile($path);
