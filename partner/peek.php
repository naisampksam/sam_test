<?php
// “See their portal”: the admin opens a partner's portal as they see it, read only (code made on the partner's
// page in Partners, used once). ?end=1 goes back to that partner's page in Looma.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partners.php';

header('Cache-Control: no-store');
ensure_schema();
if (!empty($_GET['end'])) {
    $pk = partner_peek();
    partner_peek_end();
    redirect($pk ? 'admin/partners.php?id=' . (int)$pk['pid'] : 'partner/index.php');
}
if (!current_user() || !partner_peek_use((string)($_GET['k'] ?? ''))) {
    http_response_code(403);
    exit('This link has expired. Open the partner in Looma → Partners and press “See their portal” again.');
}
redirect('partner/index.php');
