<?php
// Partner: start a print file upload to Looma's Google Drive (the browser then sends the file straight to Google).
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partners.php';
require __DIR__ . '/../inc/print_files.php';

$pu = require_partner();
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('{"error":"POST only"}');
}
csrf_check();
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$origin = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
[$url, $err] = print_upload_start($pu['partner'], (string)($_POST['name'] ?? ''), (int)($_POST['size'] ?? 0), mb_substr((string)($_POST['type'] ?? ''), 0, 100), $origin);
echo json_encode($err ? ['error' => $err] : ['url' => $url], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
