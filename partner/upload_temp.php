<?php
// Partner portal: pictures sent as soon as they are picked (product photos, courier label), so pressing
// Save / Send order is quick — the form then only names the uploads already here. Photos arrive already made
// smaller by the phone and are stored small again here. POST file=<file>&kind=photo|label → {id};
// POST delete=<id> → removes it. Unused uploads are cleared after 2 days (same table as the staff app's;
// partner uploads are kept under the partner login's id as a negative number, so the two never mix).
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/orders.php';
require __DIR__ . '/../inc/partners.php';

header('Content-Type: application/json');
$pu = current_partner_user();
if (!$pu || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(403);
    exit(json_encode(['error' => 'Please log in again.']));
}
csrf_check();
ensure_schema();
$owner = -(int)$pu['id'];

foreach (q('SELECT * FROM temp_uploads WHERE created_at < ?', [date('Y-m-d H:i:s', strtotime('-2 days'))])->fetchAll() as $old) {
    q('DELETE FROM temp_uploads WHERE id = ?', [$old['id']]);
    unlink_if_unused($old['filename']);
}

if (isset($_POST['delete'])) {
    $t = q('SELECT * FROM temp_uploads WHERE id = ? AND user_id = ?', [(int)$_POST['delete'], $owner])->fetch();
    if ($t) {
        q('DELETE FROM temp_uploads WHERE id = ?', [$t['id']]);
        unlink_if_unused($t['filename']);
    }
    exit(json_encode(['ok' => true]));
}

$f = $_FILES['file'] ?? null;
$kind = ($_POST['kind'] ?? '') === 'label' ? 'label' : 'photo';
if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
    http_response_code(400);
    exit(json_encode(['error' => 'No file.']));
}
[$path, $err] = $kind === 'label' ? partner_store_label($f) : partner_store_photo($f);
if (!$path) {
    http_response_code(400);
    exit(json_encode(['error' => $err ?: 'Could not save the file.']));
}
q('INSERT INTO temp_uploads (user_id, filename, original_name, created_at) VALUES (?, ?, ?, ?)', [$owner, $path, mb_substr((string)$f['name'], 0, 250), now()]);
echo json_encode(['id' => (int)db()->lastInsertId(), 'pdf' => str_ends_with($path, '.pdf')]);
