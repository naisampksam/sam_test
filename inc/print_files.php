<?php
// Partners' print files go straight from their phone / computer into Looma's Google Drive (the one connected for
// backups, More → Backup): the server only starts the upload and checks the file afterwards, so a 300 MB PNG never
// lands on the web server. Folder: “Looma print files” → one folder per partner (customer ID — name).
require_once __DIR__ . '/backup.php';

const PRINT_FILE_EXT = ['png', 'pdf', 'jpg', 'jpeg', 'svg', 'ai', 'psd', 'tif', 'tiff', 'eps', 'zip', 'webp'];
const PRINT_FILE_MAX_MB = 500;

/** The partner's folder in Looma's Drive (made once, kept in settings). */
function print_drive_folder(array $p): string
{
    $key = 'gdrive_print_folder_' . (int)$p['id'];
    $id = setting($key, '');
    if ($id !== '') {
        return $id;
    }
    $root = setting('gdrive_print_root', '');
    if ($root === '') {
        [, $j] = gdrive_api('POST', '/files?fields=id', ['name' => 'Looma print files', 'mimeType' => 'application/vnd.google-apps.folder']);
        $root = (string)$j['id'];
        set_setting('gdrive_print_root', $root);
    }
    [, $j] = gdrive_api('POST', '/files?fields=id', ['name' => $p['code'] . ' — ' . $p['name'], 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => [$root]]);
    set_setting($key, (string)$j['id']);
    return (string)$j['id'];
}

/**
 * Start an upload for the browser: a one-time Google upload address the browser sends the file to (from $origin, the
 * page's own address, so the browser may send it). Returns [url, error].
 */
function print_upload_start(array $p, string $name, int $size, string $mime, string $origin): array
{
    if (!gdrive_connected()) {
        return ['', 'Upload is not switched on yet — paste a Google Drive link instead, or WhatsApp the file to Looma.'];
    }
    $name = trim(preg_replace('/[\x00-\x1f\/\\\\]+/', ' ', $name));
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if ($name === '' || !in_array($ext, PRINT_FILE_EXT, true)) {
        return ['', 'Use a print file: PNG, PDF, JPG, SVG, AI, PSD, TIFF, EPS or ZIP.'];
    }
    if ($size <= 0 || $size > PRINT_FILE_MAX_MB * 1024 * 1024) {
        return ['', 'The file is bigger than ' . PRINT_FILE_MAX_MB . ' MB — send it on WhatsApp or as a Google Drive link.'];
    }
    try {
        [$st, , $hd] = gdrive_http('POST', gdrive_urls()['upload'] . '/files?uploadType=resumable&fields=id,name,size', [
            'Authorization: Bearer ' . gdrive_token(), 'Content-Type: application/json; charset=UTF-8',
            'X-Upload-Content-Type: ' . ($mime !== '' ? $mime : 'application/octet-stream'), 'X-Upload-Content-Length: ' . $size, 'Origin: ' . $origin],
            json_encode(['name' => date('Y-m-d') . ' ' . mb_substr($name, 0, 150), 'parents' => [print_drive_folder($p)]]));
    } catch (Throwable $e) {
        return ['', 'Could not start the upload (' . $e->getMessage() . '). Paste a Google Drive link instead.'];
    }
    $url = $hd['location'] ?? '';
    return $st === 200 && $url !== '' ? [$url, null] : ['', 'Google Drive did not start the upload — try again, or paste a Google Drive link.'];
}

/** After the upload: the file must be in this partner's folder. Returns ['id', 'name', 'size', 'link'] or null. */
function print_file_check(array $p, string $id): ?array
{
    if (!preg_match('/^[A-Za-z0-9_-]{1,200}$/', $id) || !gdrive_connected()) {
        return null;
    }
    try {
        [, $f] = gdrive_api('GET', '/files/' . $id . '?fields=id,name,size,parents,webViewLink');
    } catch (Throwable $e) {
        return null;
    }
    if (!in_array(print_drive_folder($p), (array)($f['parents'] ?? []), true)) {
        return null;
    }
    return ['id' => (string)$f['id'], 'name' => (string)($f['name'] ?? ''), 'size' => (int)($f['size'] ?? 0),
        'link' => (string)($f['webViewLink'] ?? ('https://drive.google.com/file/d/' . $f['id'] . '/view'))];
}
