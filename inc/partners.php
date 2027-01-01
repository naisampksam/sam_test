<?php
// Print-on-demand partners: companies (e.g. Outfitcrew, Mangatholi) that sell T-shirts which Looma prints and ships
// to their customers. Partners log in at /partner/ (their own logins, apart from staff), save their designs and send
// orders; Looma's team accepts each order, which then becomes a normal Looma order.
declare(strict_types=1);

require_once __DIR__ . '/orders.php';

const PARTNER_STATUS = ['new' => 'Waiting for Looma', 'accepted' => 'Accepted', 'rejected' => 'Not accepted', 'cancelled' => 'Cancelled'];

// ---------------------------------------------------------------- partners

function partner_by_id(int $id): ?array
{
    $p = q('SELECT * FROM partners WHERE id = ?', [$id])->fetch();
    return $p ?: null;
}

function partners_all(bool $activeOnly = false): array
{
    return q('SELECT * FROM partners' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY active DESC, name')->fetchAll();
}

/** Order numbers prefix: typed one, else letters of the name (Outfit Crew → "OC"). */
function partner_prefix(array $p): string
{
    if ($p['prefix'] !== '') {
        return $p['prefix'];
    }
    $words = preg_split('/[^A-Za-z0-9]+/', $p['name'], -1, PREG_SPLIT_NO_EMPTY) ?: ['P'];
    return strtoupper(count($words) > 1 ? implode('', array_map(fn($w) => $w[0], array_slice($words, 0, 3))) : substr($words[0], 0, 3));
}

/** Add or change a partner (admin). Returns [id, errors]. */
function save_partner(?int $id, array $in): array
{
    $v = [];
    foreach (['name' => 150, 'code' => 80, 'prefix' => 10, 'phone' => 40, 'email' => 150, 'slip_brand' => 150, 'ret_phone' => 40,
                 'ret_pincode' => 12, 'courier' => 100] as $k => $len) {
        $v[$k] = mb_substr(trim((string)($in[$k] ?? '')), 0, $len);
    }
    $v['prefix'] = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $v['prefix']));
    $v['ret_address'] = trim((string)($in['ret_address'] ?? ''));
    $v['notes'] = trim((string)($in['notes'] ?? ''));
    $v['active'] = !empty($in['active']) ? 1 : 0;
    $errors = [];
    if ($v['name'] === '') {
        $errors[] = 'Partner name is required.';
    }
    if ($v['code'] === '') {
        $errors[] = 'Customer ID is required (their orders are made under it).';
    } elseif (q('SELECT 1 FROM partners WHERE code = ? AND id <> ?', [$v['code'], (int)$id])->fetchColumn()) {
        $errors[] = 'Another partner already uses customer ID ' . $v['code'] . '.';
    }
    if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email address looks wrong.';
    }
    if ($v['ret_pincode'] !== '' && !pincode_ok($v['ret_pincode'])) {
        $errors[] = 'Return pincode looks wrong.';
    }
    if ($errors) {
        return [$id, $errors];
    }
    // A saved customer typed in another letter case uses the saved ID.
    if ($c = q('SELECT code FROM customers WHERE code = ?', [$v['code']])->fetchColumn()) {
        $v['code'] = $c;
    }
    if ($id) {
        $old = partner_by_id($id);
        update_row('partners', $id, $v + ['updated_at' => now()]);
        // Customer ID changed: their saved designs follow.
        if ($old && $old['code'] !== $v['code']) {
            q('UPDATE design_customers SET customer_code = ? WHERE customer_code = ?', [$v['code'], $old['code']]);
        }
    } else {
        $cols = array_keys($v + ['created_at' => 1]);
        q('INSERT INTO partners (' . implode(',', $cols) . ') VALUES (' . rtrim(str_repeat('?,', count($cols)), ',') . ')', array_values($v + ['created_at' => now()]));
        $id = (int)db()->lastInsertId();
    }
    // The partner is also a customer in the customer book (their orders are made under that customer ID).
    q("INSERT INTO customers (code, name, phone, email, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE name = IF(name = '', VALUES(name), name)", [$v['code'], $v['name'], $v['phone'], $v['email'], now(), now()]);
    return [$id, []];
}

// ---------------------------------------------------------------- partner logins

function partner_users(int $partnerId): array
{
    return q('SELECT * FROM partner_users WHERE partner_id = ? ORDER BY active DESC, username', [$partnerId])->fetchAll();
}

/** Add a login, or change name / password / active of one (admin). Returns errors. */
function save_partner_user(int $partnerId, ?int $userId, array $in): array
{
    $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 120);
    $pass = (string)($in['password'] ?? '');
    $errors = [];
    if ($pass !== '' && (strlen($pass) < 8 || !preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass))) {
        $errors[] = 'Password: at least 8 characters with letters and numbers.';
    }
    if (!$userId) {
        $username = strtolower(trim((string)($in['username'] ?? '')));
        if (!preg_match('/^[a-z0-9._-]{3,60}$/', $username)) {
            $errors[] = 'Username: 3–60 letters, numbers, dot, dash or underscore.';
        } elseif (q('SELECT 1 FROM partner_users WHERE username = ?', [$username])->fetchColumn()
            || q('SELECT 1 FROM users WHERE username = ?', [$username])->fetchColumn()) {
            $errors[] = 'Username ' . $username . ' is already taken.';
        }
        if ($pass === '') {
            $errors[] = 'Give the new login a password.';
        }
        if ($errors) {
            return $errors;
        }
        q('INSERT INTO partner_users (partner_id, username, name, password_hash, created_at) VALUES (?, ?, ?, ?, ?)',
            [$partnerId, $username, $name, password_hash($pass, PASSWORD_DEFAULT), now()]);
        return [];
    }
    if ($errors) {
        return $errors;
    }
    $u = q('SELECT * FROM partner_users WHERE id = ? AND partner_id = ?', [$userId, $partnerId])->fetch();
    if (!$u) {
        return ['Login not found.'];
    }
    $active = !empty($in['active']) ? 1 : 0;
    $set = ['name' => $name, 'active' => $active];
    // A new password or switching it off logs that person out everywhere.
    if ($pass !== '' || ($u['active'] && !$active)) {
        $set['session_version'] = (int)$u['session_version'] + 1;
    }
    if ($pass !== '') {
        $set['password_hash'] = password_hash($pass, PASSWORD_DEFAULT);
        $set['fail_count'] = 0; // a new password unlocks a login locked by wrong passwords
        $set['locked_until'] = null;
    }
    update_row('partner_users', $userId, $set);
    return [];
}

/** The logged-in partner person (with 'partner' = their company), or null. Separate from staff sessions. */
function current_partner_user(): ?array
{
    static $pu = false;
    if ($pu !== false) {
        return $pu;
    }
    start_session();
    $pu = null;
    if (($pk = partner_peek()) && ($p = partner_by_id((int)$pk['pid']))) { // the admin looking at their portal, read only
        $u = q('SELECT * FROM partner_users WHERE partner_id = ? ORDER BY active DESC, id LIMIT 1', [$p['id']])->fetch()
            ?: ['id' => 0, 'partner_id' => $p['id'], 'username' => '', 'name' => '', 'active' => 1, 'session_version' => 0, 'last_login' => null];
        $u['partner'] = $p;
        $u['peek'] = true;
        return $pu = $u;
    }
    if (!empty($_SESSION['pu'])) {
        $u = q('SELECT * FROM partner_users WHERE id = ? AND active = 1', [$_SESSION['pu']])->fetch();
        $p = $u ? partner_by_id((int)$u['partner_id']) : null;
        if ($u && $p && $p['active'] && (int)$u['session_version'] === (int)($_SESSION['psv'] ?? -1)) {
            $u['partner'] = $p;
            $pu = $u;
        } else {
            unset($_SESSION['pu'], $_SESSION['psv']);
        }
    }
    return $pu;
}

function require_partner(): array
{
    $pu = current_partner_user();
    if (!$pu) {
        redirect('partner/index.php');
    }
    if (!empty($pu['peek']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !preg_match('~/partner/quote\.php$~', (string)($_SERVER['SCRIPT_NAME'] ?? ''))) {
        flash('Read only: you are looking at ' . $pu['partner']['name'] . '’s portal as Looma. Nothing was changed.', 'err');
        $back = (string)($_SERVER['HTTP_REFERER'] ?? '');
        redirect(preg_match('~/partner/([a-z_]+\.php(\?[^#]*)?)$~', parse_url($back, PHP_URL_PATH) . (parse_url($back, PHP_URL_QUERY) ? '?' . parse_url($back, PHP_URL_QUERY) : ''), $m) ? 'partner/' . $m[1] : 'partner/index.php');
    }
    ensure_schema();
    backup_kick(); // partner orders and payments are in the same daily backup as everything else
    return $pu;
}

/** Version (date) of the partner Terms & Conditions (partner/terms.php); saved with each sign-up's “I agree”. */
const PARTNER_TERMS_VER = '2026-12-16';

/**
 * A company signs up by itself: partner (switched off, waiting for approval) + their first login.
 * Returns errors (empty = done). Bots: a hidden field must stay empty; at most 5 sign-ups an hour from one address.
 */
function partner_register(array $in, ?int &$newId = null): array
{
    require_once __DIR__ . '/partner_money.php';
    if (trim((string)($in['website'] ?? '')) !== '') {
        return ['Please try again.']; // hidden field filled: a bot
    }
    $ip = client_ip();
    if ((int)q("SELECT COUNT(*) FROM partners WHERE approval = 'pending' AND created_at > ? AND signup_note LIKE ?", [date('Y-m-d H:i:s', time() - 3600), '%IP ' . $ip . '%'])->fetchColumn() >= 5) {
        return ['Too many sign-ups from this connection. Please try again later.'];
    }
    $name = mb_substr(trim((string)($in['company'] ?? '')), 0, 150);
    $person = mb_substr(trim((string)($in['name'] ?? '')), 0, 120);
    $phone = preg_replace('/\D/', '', (string)($in['phone'] ?? ''));
    if (strlen($phone) === 12 && str_starts_with($phone, '91')) {
        $phone = substr($phone, 2);
    }
    $email = trim((string)($in['email'] ?? ''));
    $gstin = strtoupper(preg_replace('/\s/', '', (string)($in['gstin'] ?? '')));
    $e = [];
    if ($name === '') {
        $e[] = 'Company / brand name is required.';
    }
    if ($person === '') {
        $e[] = 'Your name is required.';
    }
    if (!preg_match('/^[6-9]\d{9}$/', $phone)) {
        $e[] = 'Mobile: a 10-digit number.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $e[] = 'Email address looks wrong.';
    }
    if ($gstin !== '' && !preg_match('/^\d{2}[A-Z0-9]{13}$/', $gstin)) {
        $e[] = 'GSTIN should be 15 letters and numbers (or leave it empty).';
    }
    if ((string)($in['password'] ?? '') !== (string)($in['password2'] ?? '')) {
        $e[] = 'The two passwords are not the same.';
    }
    if (empty($in['terms'])) {
        $e[] = 'Please read and tick “I agree to the Terms & Conditions”.';
    }
    if ($e) {
        return $e;
    }
    // one account per business: the same mobile or email cannot sign up again (spam / fake accounts)
    if (q("SELECT 1 FROM partners WHERE approval <> 'rejected' AND (phone = ? OR LOWER(email) = ?)", [$phone, strtolower($email)])->fetchColumn()) {
        return ['This mobile number or email already has a partner account. Log in, or contact Looma.'];
    }
    // Customer ID from the name (OUTFITCREW, OUTFITCREW2 …); the admin can change it when approving.
    $base = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name), 0, 12)) ?: 'PARTNER';
    $code = $base;
    for ($i = 2; q('SELECT 1 FROM partners WHERE code = ? UNION SELECT 1 FROM customers WHERE code = ?', [$code, $code])->fetchColumn(); $i++) {
        $code = $base . $i;
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        q("INSERT INTO partners (name, code, active, approval, phone, email, gstin, slip_brand, ret_phone, ret_address, ret_pincode, signup_note, created_at, terms_at, terms_ver)
           VALUES (?, ?, 0, 'pending', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$name, $code, $phone, $email, $gstin, $name, $phone, trim((string)($in['address'] ?? '')), pincode_ok((string)($in['pincode'] ?? '')) ? trim((string)$in['pincode']) : '',
                mb_substr(trim((string)($in['about'] ?? '')), 0, 1000) . "\n— signed up " . now() . ' · IP ' . $ip, now(), now(), PARTNER_TERMS_VER]);
        $pid = (int)$pdo->lastInsertId();
        if (partner_join_fee() > 0) {
            q("UPDATE partners SET pay_mode = 'wallet' WHERE id = ?", [$pid]); // the joining amount goes to their wallet
        }
        $errs = save_partner_user($pid, null, ['username' => $in['username'] ?? '', 'name' => $person, 'password' => $in['password'] ?? '']);
        if ($errs) {
            $pdo->rollBack();
            return $errs;
        }
        $pdo->commit();
        $newId = $pid;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    if (partner_join_fee() <= 0) {
        partner_notify(['name' => $name], 'new partner sign-up — approve it in Partners (POD)', 'partners.php#signups');
    } // with a joining amount, the team hears when it is paid (partner_join_pay)
    return [];
}

/** Admin: approve (switch on, optional new customer ID) or reject a sign-up. */
function partner_approve(int $id, bool $ok, string $code = ''): ?string
{
    require_once __DIR__ . '/partner_money.php';
    $p = partner_by_id($id);
    if (!$p || $p['approval'] !== 'pending') {
        return 'Already decided.';
    }
    if (!$ok) {
        update_row('partners', $id, ['approval' => 'rejected', 'active' => 0, 'updated_at' => now()]);
        q('UPDATE partner_users SET active = 0 WHERE partner_id = ?', [$id]);
        return null;
    }
    $code = trim($code);
    if ($code !== '' && $code !== $p['code']) {
        if (q('SELECT 1 FROM partners WHERE code = ? AND id <> ?', [$code, $id])->fetchColumn()) {
            return 'Another partner already uses customer ID ' . $code . '.';
        }
        update_row('partners', $id, ['code' => mb_substr($code, 0, 80)]);
    }
    update_row('partners', $id, ['approval' => 'approved', 'active' => 1, 'updated_at' => now()]);
    // the joining amount they sent is confirmed with the approval: it is in their wallet now
    $jp = partner_join_payment($id);
    if ($jp && $jp['status'] === 'pending') {
        q("UPDATE partner_ledger SET status = 'ok', done_by = ?, done_at = ? WHERE id = ?", [current_user()['id'] ?? null, now(), (int)$jp['id']]);
        partner_settle($id);
    }
    $p = partner_by_id($id);
    q("INSERT INTO customers (code, name, phone, email, gstin, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE name = IF(name = '', VALUES(name), name)",
        [$p['code'], $p['name'], $p['phone'], $p['email'], $p['gstin'], now(), now()]);
    return null;
}

/** Partner login with the same "10 wrong tries in 15 minutes" lock as staff. Returns an error or null. */
function partner_login(string $username, string $password): ?string
{
    $ip = client_ip();
    q('DELETE FROM login_attempts WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 900)]);
    if ((int)q('SELECT COUNT(*) FROM login_attempts WHERE ip = ?', [$ip])->fetchColumn() >= 10) {
        return 'Too many wrong attempts. Please wait 15 minutes.';
    }
    // one login: 5 wrong passwords in a row lock it for 15 minutes (guessing from many addresses)
    $acc = q('SELECT id, fail_count, locked_until FROM partner_users WHERE username = ?', [strtolower(trim($username))])->fetch();
    if ($acc && $acc['locked_until'] !== null && $acc['locked_until'] > now()) {
        return 'This login is locked for 15 minutes after wrong passwords. Wait, or ask Looma to reset the password.';
    }
    $u = q('SELECT u.* FROM partner_users u JOIN partners p ON p.id = u.partner_id WHERE u.username = ? AND u.active = 1 AND p.active = 1',
        [strtolower(trim($username))])->fetch();
    if (!$u || !password_verify($password, $u['password_hash'])) {
        // Signed up but not approved yet (right password): say so instead of "wrong password".
        $w = q('SELECT u.password_hash, p.approval, p.id FROM partner_users u JOIN partners p ON p.id = u.partner_id WHERE u.username = ?', [strtolower(trim($username))])->fetch();
        if ($w && $w['approval'] !== 'approved' && password_verify($password, $w['password_hash'])) {
            if ($w['approval'] === 'pending') {
                $_SESSION['partner_join'] = (int)$w['id']; // the sign-up page can take the joining amount now
                require_once __DIR__ . '/partner_money.php';
                if (partner_join_due(partner_by_id((int)$w['id']) ?? [])) {
                    return 'JOIN';
                }
            }
            return $w['approval'] === 'pending' ? 'Thanks for signing up — your account is waiting for Looma’s approval. We will contact you soon.' : 'This account was not approved. Please contact Looma Apparels.';
        }
        q('INSERT INTO login_attempts (ip, created_at) VALUES (?, ?)', [$ip, now()]);
        if ($acc && (!$w || !password_verify($password, $w['password_hash']))) {
            $n = (int)$acc['fail_count'] + 1;
            q('UPDATE partner_users SET fail_count = ?, locked_until = ? WHERE id = ?', [$n >= 5 ? 0 : $n, $n >= 5 ? date('Y-m-d H:i:s', time() + 900) : null, $acc['id']]);
            if ($n >= 5) {
                return 'This login is locked for 15 minutes after wrong passwords. Wait, or ask Looma to reset the password.';
            }
        }
        return 'Wrong username or password.';
    }
    session_regenerate_id(true);
    $_SESSION['pu'] = (int)$u['id'];
    $_SESSION['psv'] = (int)$u['session_version'];
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE partner_users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    q('UPDATE partner_users SET last_login = ?, fail_count = 0, locked_until = NULL WHERE id = ?', [now(), $u['id']]);
    q('DELETE FROM login_attempts WHERE ip = ?', [$ip]);
    return null;
}

// ---------------------------------------------------------------- designs

/** A partner's saved designs (linked to their customer ID), newest first, with photo thumbnails. */
function partner_designs(array $p): array
{
    $rows = q('SELECT d.* FROM design_customers dc JOIN designs d ON d.id = dc.design_id WHERE dc.customer_code = ? AND d.active = 1 ORDER BY d.name',
        [$p['code']])->fetchAll();
    $imgs = [];
    if ($rows) {
        foreach (q('SELECT design_id, filename FROM design_images WHERE design_id IN (' . implode(',', array_map('intval', array_column($rows, 'id'))) . ') ORDER BY id')->fetchAll() as $r) {
            $imgs[$r['design_id']][] = $r['filename'];
        }
    }
    foreach ($rows as &$d) {
        $d['images'] = $imgs[$d['id']] ?? [];
        $d['extra'] = json_decode($d['extra'] ?: '{}', true) ?: [];
    }
    return $rows;
}

function partner_design(array $p, int $designId): ?array
{
    foreach (partner_designs($p) as $d) {
        if ((int)$d['id'] === $designId) {
            return $d;
        }
    }
    return null;
}

/** Mock-ups of partner products are kept small: 1200px WebP (thumbnail 480px) — looks the same on a phone, a fraction of the space. */
const PARTNER_MOCK_PX = 1200;

/** A product photo from the partner: JPG, PNG or WEBP only, stored small (WebP, 1200px). [path, error]. */
function partner_store_photo(array $f): array
{
    $mime = $f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name']) ? (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) : '';
    if ($f['error'] === UPLOAD_ERR_OK && !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return [null, $f['name'] . ' is not a JPG, PNG or WEBP photo.'];
    }
    return store_upload($f, PARTNER_MOCK_PX, true);
}

/**
 * The courier label a partner booked themselves: a PDF (kept as it is, up to 10 MB) or a photo / screenshot
 * (stored as WebP up to 2000px — sharp enough for the barcode, a fraction of the size). [path, error].
 */
function partner_store_label(array $f): array
{
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        return [null, 'The label could not be uploaded (file may be too large).'];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if ($mime === 'application/pdf') {
        if ($f['size'] > 10 * 1024 * 1024) {
            return [null, 'The label PDF is larger than 10 MB.'];
        }
        $sub = date('Y/m');
        $dir = upload_dir() . '/' . $sub;
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            return [null, 'Could not create the uploads folder.'];
        }
        $name = bin2hex(random_bytes(12)) . '.pdf';
        return move_uploaded_file($f['tmp_name'], $dir . '/' . $name) ? [$sub . '/' . $name, null] : [null, 'Could not save the label.'];
    }
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return [null, 'The label must be a PDF or a photo (JPG, PNG, WEBP).'];
    }
    return store_upload($f, 2000, true);
}

/** A partner order's courier label for this order (staff): the partner order row, or null. */
function partner_label_for_order(int $orderId): ?array
{
    $r = q("SELECT id, ref, label_file FROM partner_orders WHERE order_id = ? AND label_file <> '' LIMIT 1", [$orderId])->fetch();
    return $r ?: null;
}

/** Files this partner login uploaded while filling a form (partner/upload_temp.php): [id => path] for the given ids. */
function partner_temp_files(array $pu, array $ids): array
{
    $out = [];
    foreach (array_unique(array_filter(array_map('intval', $ids))) as $tid) {
        $fn = q('SELECT filename FROM temp_uploads WHERE id = ? AND user_id = ?', [$tid, -(int)$pu['id']])->fetchColumn();
        if ($fn) {
            $out[$tid] = (string)$fn;
        }
    }
    return $out;
}

/** The uploads are now part of a product / order: no longer temporary (the files stay). */
function partner_temp_done(array $ids): void
{
    foreach ($ids as $tid) {
        q('DELETE FROM temp_uploads WHERE id = ?', [(int)$tid]);
    }
}

/** A mock-up made in the browser (data:image/…;base64), saved like an upload. [path, error]. */
function partner_store_made_mockup(string $data): array
{
    if (!preg_match('~^data:image/(png|jpeg|webp);base64,([A-Za-z0-9+/=\s]+)$~', $data, $m)) {
        return [null, 'The mock-up could not be read. Try again.'];
    }
    $bin = base64_decode(preg_replace('/\s+/', '', $m[2]), true);
    if ($bin === false || strlen($bin) > 8 * 1024 * 1024) {
        return [null, 'The mock-up is too large.'];
    }
    $tmp = tempnam(sys_get_temp_dir(), 'mk');
    file_put_contents($tmp, $bin);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || @getimagesize($tmp) === false) {
        @unlink($tmp);
        return [null, 'The mock-up is not a picture.'];
    }
    $sub = date('Y/m');
    $dir = upload_dir() . '/' . $sub;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        @unlink($tmp);
        return [null, 'Could not create the uploads folder.'];
    }
    $name = store_image($tmp, $mime, $dir . '/' . bin2hex(random_bytes(12)), $ext, PARTNER_MOCK_PX, true);
    @unlink($tmp);
    return $name ? [$sub . '/' . $name, null] : [null, 'Could not save the mock-up.'];
}

/** T-shirt ("GSM|product") and colour of a partner product, checked against the catalogue: [tshirt, colour, error]. */
function partner_product_tshirt(string $tshirt, string $color): array
{
    if ($tshirt === '') {
        return ['', '', 'Choose the T-shirt.'];
    }
    foreach (catalog(true) as $g) {
        foreach ($g['products'] as $pr) {
            if ($g['gsm'] . '|' . $pr['name'] === $tshirt) {
                if ($color === '' || !in_array($color, array_column($pr['colors'], 'name'), true)) {
                    return [$tshirt, '', 'Choose the colour.'];
                }
                return [$tshirt, $color, null];
            }
        }
    }
    return ['', '', 'That T-shirt is no longer available. Choose another.'];
}

/**
 * A partner creates or edits a product (Designs): name, T-shirt + colour, mock-ups (made in the app and/or uploaded
 * photos, all stored small), print file link and note. It lives in Looma's Saved designs, linked to them. [id, errors].
 */
function partner_save_product(array $pu, array $in, ?array $files, ?int $editId = null): array
{
    $p = $pu['partner'];
    $old = $editId ? partner_design($p, $editId) : null;
    if ($editId && !$old) {
        return [null, ['Product not found.']];
    }
    if ($old && partner_design_fixed($old)) {
        // made by Looma: the design and print stay; the partner only chooses the T-shirts and colours it is sold in
        [$cols, $more] = partner_options_in($in, $old['gsm'] . '|' . $old['product'], (string)$old['color']);
        $x = array_merge(design_extra($old), ['colours' => $cols, 'options_more' => $more]);
        q('UPDATE designs SET extra = ?, updated_at = ? WHERE id = ?', [json_encode($x, JSON_UNESCAPED_UNICODE), now(), $editId]);
        return [$editId, []];
    }
    $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 150);
    $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 2000);
    $errors = [];
    if ($name === '') {
        $errors[] = 'Give the product a name.';
    } elseif (q('SELECT 1 FROM design_customers dc JOIN designs d ON d.id = dc.design_id WHERE dc.customer_code = ? AND d.active = 1 AND d.name = ? AND d.id <> ?',
        [$p['code'], $name, (int)$editId])->fetchColumn()) {
        $errors[] = 'You already have a product called “' . $name . '”.';
    }
    [$tshirt, $color, $terr] = partner_product_tshirt(trim((string)($in['tshirt'] ?? '')), trim((string)($in['color'] ?? '')));
    if ($terr) {
        $errors[] = $terr;
    }
    [$usual] = partner_print_clean(['pf' => $in['pf'] ?? '', 'pb' => $in['pb'] ?? '', 'sd' => $in['sd'] ?? '', 'sm' => $in['sm'] ?? '', 'ssz' => $in['ssz'] ?? '', 'ssz2' => $in['ssz2'] ?? '',
        'pf2' => $in['pf2'] ?? '', 'pb2' => $in['pb2'] ?? ''], '');
    $neckOn = !empty($in['neck_on']) ? 1 : 0;
    $link = partner_print_link((string)($in['print_link'] ?? ''));
    if ($link === null) {
        $errors[] = 'The print file link should start with https:// (e.g. a Google Drive share link).';
    }
    // a print file uploaded to Looma's Google Drive (assets/print_upload.js): it must be in this partner's folder there
    $printFile = null;
    $fileId = trim((string)($in['print_file_id'] ?? ''));
    if ($fileId !== '') {
        require_once __DIR__ . '/print_files.php';
        $printFile = print_file_check($p, $fileId);
        if (!$printFile) {
            $errors[] = 'The uploaded print file was not found in Looma’s Drive — upload it again.';
        } else {
            $link = $printFile['link'];
        }
    }
    // texts made in the designer: their print-ready PNGs were uploaded to Looma's Drive on Save
    $textFiles = [];
    foreach (array_slice(array_unique(array_map('strval', (array)($in['text_file_ids'] ?? []))), 0, 12) as $tid) {
        require_once __DIR__ . '/print_files.php';
        if ($tf = print_file_check($p, $tid)) {
            $textFiles[] = ['id' => $tf['id'], 'name' => $tf['name'], 'link' => $tf['link']];
        }
    }
    if ($link === '' && $textFiles) {
        $link = $textFiles[0]['link']; // a text-only product: its text is the print file
    }
    // partners must give the original design file here — uploaded to Looma's Drive or a Google Drive link (or a text made
    // in the designer), never on WhatsApp; Looma staff can add it later
    if (!empty($pu['id']) && $link === '') {
        $errors[] = 'Add your original design file: tap “⬆ Upload original design file”, or paste a Google Drive link.';
    }
    // photos: uploaded ready mock-ups + mock-ups made here
    $list = [];
    foreach ((array)($files['name'] ?? []) as $i => $n) {
        $f = ['name' => (string)$n, 'tmp_name' => (string)($files['tmp_name'][$i] ?? ''), 'error' => (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int)($files['size'][$i] ?? 0)];
        if ($f['error'] !== UPLOAD_ERR_NO_FILE) {
            $list[] = $f;
        }
    }
    $made = array_values(array_filter(array_map('strval', (array)($in['made'] ?? [])), fn($x) => $x !== ''));
    $tmp = partner_temp_files($pu, (array)($in['tmp_photo'] ?? [])); // photos already uploaded while the form was filled
    $keepIds = [];
    $removeIds = array_map('intval', (array)($in['remove_img'] ?? []));
    if ($old) {
        foreach (q('SELECT id FROM design_images WHERE design_id = ?', [$editId])->fetchAll(PDO::FETCH_COLUMN) as $iid) {
            if (!in_array((int)$iid, $removeIds, true)) {
                $keepIds[] = (int)$iid;
            }
        }
    }
    $total = count($keepIds) + count($list) + count($made) + count($tmp);
    if (!$total) { // a mock-up is needed: made here, or uploaded photos
        $errors[] = 'Add a mock-up: make it here, or upload your mock-up photos.';
    } elseif ($total > 8) {
        $errors[] = 'At most 8 pictures per product.';
    }
    foreach ($list as $f) {
        // Only photos the server re-saves (anything hidden in the file is dropped); no GIF.
        $mime = $f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name']) ? (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) : '';
        if ($f['error'] === UPLOAD_ERR_OK && !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $errors[] = $f['name'] . ' is not a JPG, PNG or WEBP photo.';
        }
    }
    if ($errors) {
        return [null, $errors];
    }
    $paths = [];
    foreach ($made as $i => $data) {
        [$path, $err] = partner_store_made_mockup($data);
        if ($err) {
            $errors[] = $err;
        } elseif ($path) {
            $paths[] = [$path, 'mockup-' . ($i + 1) . '.webp'];
        }
    }
    foreach ($list as $f) {
        [$path, $err] = store_upload($f, PARTNER_MOCK_PX, true);
        if ($err) {
            $errors[] = $err;
        } elseif ($path) {
            $paths[] = [$path, mb_substr($f['name'], 0, 250)];
        }
    }
    $fresh = $paths; // stored just now (removed again if saving fails); the early uploads stay for another try
    foreach ($tmp as $path) {
        $paths[] = [$path, 'photo.webp'];
    }
    if ($errors || (!$paths && !$keepIds)) {
        foreach ($fresh as [$path]) {
            unlink_if_unused($path);
        }
        return [null, $errors ?: ['The pictures could not be saved.']];
    }
    $by = $pu['name'] ?: $pu['username'];
    [$gsm, $prod] = explode('|', $tshirt, 2);
    if ($old) {
        $x = $old['extra'];
        $x = array_merge($x, ['partner_note' => $note, 'print_link' => $link, 'partner_edited' => now(), 'partner_by' => $by]);
        if ($textFiles) {
            $x['text_files'] = $textFiles;
        }
        if ($printFile) {
            $x['print_file'] = ['id' => $printFile['id'], 'name' => $printFile['name'], 'size' => $printFile['size']];
        } elseif (($x['print_file']['id'] ?? '') !== '' && !str_contains($link, $x['print_file']['id'])) {
            unset($x['print_file']); // the link now points elsewhere
        }
        unset($x['print_sizes']);
        $x = partner_usual_extra($x, $usual);
        [$x['colours'], $x['options_more']] = partner_options_in($in, $tshirt, $color);
        q('UPDATE designs SET name = ?, gsm = ?, product = ?, color = ?, extra = ?, updated_at = ? WHERE id = ?',
            [$name, $gsm, $prod, $color, json_encode($x, JSON_UNESCAPED_UNICODE), now(), $editId]);
        partner_usual_save($editId, $usual, $neckOn, partner_brand_name($p));
        $id = $editId;
        foreach (q('SELECT * FROM design_images WHERE design_id = ?', [$id])->fetchAll() as $img) {
            if (in_array((int)$img['id'], $removeIds, true)) {
                q('DELETE FROM design_images WHERE id = ?', [$img['id']]);
                unlink_if_unused($img['filename']);
            }
        }
    } else {
        $extra = partner_usual_extra(['partner' => $p['code'], 'partner_new' => 1, 'partner_note' => $note, 'partner_by' => $by, 'print_link' => $link]
            + ($printFile ? ['print_file' => ['id' => $printFile['id'], 'name' => $printFile['name'], 'size' => $printFile['size']]] : [])
            + ($textFiles ? ['text_files' => $textFiles] : []), $usual);
        [$extra['colours'], $extra['options_more']] = partner_options_in($in, $tshirt, $color);
        q('INSERT INTO designs (name, code, gsm, product, color, extra, active, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?)',
            [$name, '', $gsm, $prod, $color, json_encode($extra, JSON_UNESCAPED_UNICODE), now()]);
        $id = (int)db()->lastInsertId();
        partner_usual_save($id, $usual, $neckOn, partner_brand_name($p));
        q('INSERT IGNORE INTO design_customers (design_id, customer_code, created_at) VALUES (?, ?, ?)', [$id, $p['code'], now()]);
    }
    foreach ($paths as [$path, $orig]) {
        q('INSERT INTO design_images (design_id, filename, original_name, created_at) VALUES (?, ?, ?, ?)', [$id, $path, $orig, now()]);
    }
    require_once __DIR__ . '/shopify.php';
    shop_fill_waiting($p); // Shopify orders waiting for this product's print sizes go ahead now
    return [$id, []];
}

/** Print sizes a partner can pick per side (from the printing prices: A2 / A3 / A4 / Logo …, not the roll or neck label). */
function partner_print_size_options(): array
{
    $list = array_values(array_filter(array_map('strval', array_keys(print_prices())), fn($k) => !preg_match('/^(roll|neck)/i', $k)));
    // smallest first: Pocket / Logo, A6, A5, A4, A3, A2, then anything else
    $rank = fn($k) => ['LOGO' => 1, 'POCKET' => 1, 'A6' => 2, 'A5' => 3, 'A4' => 4, 'A3' => 5, 'A2' => 6][strtoupper($k)] ?? 9;
    usort($list, fn($a, $b) => $rank($a) <=> $rank($b));
    return $list;
}

/**
 * Print choices of one partner order line: front / back size ('none' = no print), sleeve (which, DTF or embroidery,
 * DTF size). No size is ever assumed. Returns [clean values + 'pset' => 1, errors].
 */
function partner_print_clean(array $x, string $what): array
{
    $ok = partner_print_size_options();
    $e = [];
    $v = ['pset' => 1];
    foreach (['pf' => 'front', 'pb' => 'back'] as $k => $side) {
        $val = trim((string)($x[$k] ?? ''));
        if ($val === 'none' || in_array($val, $ok, true)) {
            $v[$k] = $val;
        } else {
            $v[$k] = '';
            $e[] = $what . ': choose the ' . $side . ' print size (or “No print”).';
        }
    }
    $sd = (string)($x['sd'] ?? '');
    $v['sd'] = isset(SLEEVE_SIDES[$sd]) ? $sd : '';
    $v['sm'] = $v['sd'] !== '' ? 'dtf' : ''; // partners: sleeve prints are DTF (embroidery products are made by Looma)
    $ssz = trim((string)($x['ssz'] ?? ''));
    $v['ssz'] = $v['sm'] === 'dtf' && in_array($ssz, $ok, true) ? $ssz : '';
    if ($v['sm'] === 'dtf' && $v['ssz'] === '') {
        $e[] = $what . ': choose the sleeve print size.';
    }
    // both sleeves can have their own size: ssz = left sleeve, ssz2 = right sleeve ('' = the same as the left)
    $s2 = trim((string)($x['ssz2'] ?? ''));
    $v['ssz2'] = $v['sd'] === 'B' && in_array($s2, $ok, true) && $s2 !== $v['ssz'] ? $s2 : '';
    // a second, separate design on the front / back (e.g. a chest logo and a big print): priced as its own size
    foreach (['pf2' => 'pf', 'pb2' => 'pb'] as $k2 => $k) {
        $s = trim((string)($x[$k2] ?? ''));
        $v[$k2] = in_array($v[$k], $ok, true) && in_array($s, $ok, true) ? $s : '';
    }
    return [$v, $e];
}

/** The size as it appears in Looma's print size list (“A4” → “A4 (8×11)”). */
function partner_size_full(string $key): string
{
    if ($key === '' || $key === 'none') {
        return '';
    }
    foreach (print_sizes() as $s) {
        if (strtoupper(trim(strtok($s . ' ', ' ('))) === strtoupper($key)) {
            return $s;
        }
    }
    return $key;
}

/**
 * A partner order line as a Looma order item's print fields (front / back / sleeve size, print method, neck label),
 * so it is priced and made exactly like a Looma order. $design = the saved design row (neck label, print texts).
 */
function partner_item_print_fields(array $it, ?array $design = null): array
{
    if (!empty($it['fixed']) && $design) {
        return design_print_item($design); // made by Looma: its print as saved (DTF sizes, embroidery stitches)
    }
    $row = ['front_size' => partner_size_full((string)($it['pf'] ?? '')), 'back_size' => partner_size_full((string)($it['pb'] ?? '')),
        'sleeve_size' => partner_size_full((string)($it['ssz'] ?? '')), 'front_print' => '', 'back_print' => '', 'sleeve_print' => ''];
    foreach (['front_print' => 'pf', 'back_print' => 'pb'] as $k => $f) {
        if (($it[$f] ?? 'none') !== 'none') {
            $row[$k] = trim((string)($design[$k] ?? '')) !== '' ? (string)$design[$k] : (string)($it['design'] ?? '');
        }
    }
    $spec = [];
    foreach (['front_print' => ['pf', 'pf2'], 'back_print' => ['pb', 'pb2']] as $k => [$f, $f2]) { // a second design on that side
        if (($it[$f2] ?? '') !== '' && ($it[$f] ?? 'none') !== 'none') {
            $spec[$k] = ['m' => 'dtf', 'n' => 1, 'st' => 0, 'pr' => null, 'dg' => null, 'sd' => '', 'sz2' => partner_size_full((string)$it[$f2])];
        }
    }
    if (($it['sd'] ?? '') !== '') {
        $row['sleeve_print'] = trim((string)($design['sleeve_print'] ?? '')) !== '' ? (string)$design['sleeve_print'] : (string)($it['design'] ?? '');
        $spec['sleeve_print'] = ['m' => $it['sm'] ?: 'dtf', 'n' => $it['sd'] === 'B' ? 2 : 1, 'st' => 0, 'pr' => null, 'dg' => null, 'sd' => $it['sd'],
            'sz2' => $it['sd'] === 'B' && ($it['ssz2'] ?? '') !== '' ? partner_size_full((string)$it['ssz2']) : ''];
    }
    $row['print_spec'] = json_encode($spec);
    $row['neck_label_on'] = (int)($design['neck_label_on'] ?? 0);
    $row['neck_label'] = (string)($design['neck_label'] ?? '');
    $row['plain'] = ($it['pf'] ?? '') === 'none' && ($it['pb'] ?? '') === 'none' && ($it['sd'] ?? '') === '' ? 1 : 0;
    return $row;
}

/** “Front A4 · Back — · Left sleeve Pocket” for a partner order line ('' for old orders without print choices). */
function partner_print_text(array $it): string
{
    if (empty($it['pset'])) {
        return '';
    }
    if (!empty($it['fixed'])) {
        $d = partner_design_row((int)($it['design_id'] ?? 0));
        return $d ? design_print_text($d) : '';
    }
    $lab = fn($k) => $k === 'none' || $k === '' ? '—' : (strtoupper($k) === 'LOGO' ? 'Pocket' : $k);
    if (($it['pf'] ?? '') === 'none' && ($it['pb'] ?? '') === 'none' && ($it['sd'] ?? '') === '') {
        return 'Plain T-shirt (no print)';
    }
    $t = 'Front ' . $lab((string)$it['pf']) . (($it['pf2'] ?? '') !== '' ? ' + ' . $lab((string)$it['pf2']) : '')
        . ' · Back ' . $lab((string)$it['pb']) . (($it['pb2'] ?? '') !== '' ? ' + ' . $lab((string)$it['pb2']) : '');
    if (($it['sd'] ?? '') !== '') {
        $t .= ' · ' . (($it['ssz2'] ?? '') !== '' && $it['sd'] === 'B' ? 'Left sleeve ' . $lab((string)$it['ssz']) . ' · Right sleeve ' . $lab((string)$it['ssz2'])
            : SLEEVE_SIDES[$it['sd']] . ' ' . ($it['sm'] === 'emb' ? 'embroidery' : $lab((string)$it['ssz'])));
    }
    return $t;
}

/** A saved design row (cached for one request), or null. */
function partner_design_row(int $id): ?array
{
    static $c = [];
    if (!$id) {
        return null;
    }
    if (!array_key_exists($id, $c)) {
        $c[$id] = q('SELECT * FROM designs WHERE id = ?', [$id])->fetch() ?: null;
    }
    return $c[$id];
}

/** Extra data of a design row as an array. */
function design_extra(array $d): array
{
    return is_array($d['extra'] ?? null) ? $d['extra'] : (json_decode((string)($d['extra'] ?? '') ?: '{}', true) ?: []);
}

/**
 * The T-shirts and colours a product can be ordered in: ['gsm|product' => [colours]] (an empty colour list = any colour
 * of that T-shirt). The product's own T-shirt first. [] = not set (old products): anything.
 */
function partner_design_options(array $d): array
{
    if (($d['product'] ?? '') === '') {
        return [];
    }
    $x = design_extra($d);
    $cols = array_values(array_unique(array_filter(array_map('strval', (array)($x['colours'] ?? [])), 'strlen')));
    if (!$cols && ($d['color'] ?? '') !== '') {
        $cols = [(string)$d['color']];
    }
    $out = [$d['gsm'] . '|' . $d['product'] => $cols];
    foreach ((array)($x['options_more'] ?? []) as $o) {
        if (is_array($o) && ($o['tshirt'] ?? '') !== '') {
            $out[(string)$o['tshirt']] = array_values(array_unique(array_merge($out[(string)$o['tshirt']] ?? [], array_map('strval', (array)($o['colours'] ?? [])))));
        }
    }
    return $out;
}

/** Clean T-shirt + colour options from a form: main colours ('colours[]') and more T-shirts ('more[i][tshirt]', 'more[i][colours][]'). */
function partner_options_in(array $in, string $mainKey, string $mainColour): array
{
    $cat = [];
    foreach (catalog(true) as $g) {
        foreach ($g['products'] as $pr) {
            $cat[$g['gsm'] . '|' . $pr['name']] = array_column($pr['colors'], 'name');
        }
    }
    $pick = fn(string $key, array $cols) => array_values(array_intersect($cat[$key] ?? [], array_map('strval', $cols)));
    $main = $pick($mainKey, array_merge([$mainColour], (array)($in['colours'] ?? [])));
    $more = [];
    foreach ((array)($in['more'] ?? []) as $o) {
        $k = (string)($o['tshirt'] ?? '');
        if ($k !== '' && $k !== $mainKey && isset($cat[$k])) {
            $c = $pick($k, (array)($o['colours'] ?? []));
            if ($c) {
                $more[$k] = ['tshirt' => $k, 'colours' => $c];
            }
        }
    }
    return [$main, array_values($more)];
}

/** A product Looma made for the partner (in Saved designs): its print is fixed — the partner orders it as it is. */
function partner_design_fixed(array $d): bool
{
    $x = design_extra($d);
    return !empty($x['staff_made']) || (!isset($x['partner']) && !isset($x['partner_by']));
}

/** A saved design's print as order item fields (places, sizes, print method / stitches, sleeve, neck label). */
function design_print_item(array $d): array
{
    $x = design_extra($d);
    $row = [];
    foreach (PRINT_PLACES as $k => [, $sc]) {
        $row[$k] = (string)($d[$k] ?? '');
        $row[$sc] = (string)($d[$sc] ?? '');
    }
    $spec = is_array($x['print_spec'] ?? null) ? $x['print_spec'] : [];
    if (!isset($spec['sleeve_print']) && isset(SLEEVE_SIDES[$x['sleeve_side'] ?? ''])) {
        $spec['sleeve_print'] = ['m' => in_array($x['sleeve_method'] ?? '', SLEEVE_METHODS, true) ? $x['sleeve_method'] : 'dtf', 'sd' => $x['sleeve_side'],
            'sz2' => $x['sleeve_side'] === 'B' ? partner_size_full((string)($x['sleeve_size2'] ?? '')) : ''];
    }
    $row['print_spec'] = json_encode($spec);
    $row['neck_label_on'] = (int)($d['neck_label_on'] ?? 0);
    $row['neck_label'] = (string)($d['neck_label'] ?? '');
    $used = false;
    foreach (print_spec($row) as $k => $sp) {
        $used = $used || trim($row[$k]) !== '' || trim($row[PRINT_PLACES[$k][1]]) !== '' || $sp['m'] !== 'dtf' || $sp['st'] || $sp['sd'] !== '';
    }
    $row['plain'] = $used ? 0 : 1;
    return $row;
}

/** “Front A4 · Back embroidery 8,000 stitches · Both sleeves Pocket” for a saved design's print. */
function design_print_text(array $d): string
{
    $row = design_print_item($d);
    $out = [];
    foreach (print_spec($row) as $k => $sp) {
        $size = trim((string)strtok($row[PRINT_PLACES[$k][1]] . ' ', '('));
        $size = strtoupper($size) === 'LOGO' ? 'Pocket' : $size;
        if (trim($row[$k]) === '' && $size === '' && $sp['m'] === 'dtf' && !$sp['st'] && $sp['sd'] === '') {
            continue;
        }
        $place = $sp['sd'] !== '' ? SLEEVE_SIDES[$sp['sd']] : str_replace(' print', '', PRINT_PLACES[$k][0]);
        $out[] = $place . ' ' . ($sp['m'] === 'emb' ? 'embroidery' . ($sp['st'] ? ' ' . number_format($sp['st']) . ' stitches' : '') : trim(($sp['m'] !== 'dtf' ? PRINT_METHODS[$sp['m']] . ' ' : '') . $size));
    }
    if ($row['neck_label_on']) {
        $out[] = 'Neck label';
    }
    return $out ? implode(' · ', $out) : 'Plain T-shirt (no print)';
}

/** How a print size reads for partners: “Logo” is their pocket print. */
function partner_print_size_label(string $size): string
{
    $name = strtoupper($size) === 'LOGO' ? 'Pocket / Logo' : $size;
    $d = function_exists('print_size_label') ? print_size_label($size) : '';
    return $name . ($d !== '' ? ' ' . $d : '');
}

/** Sleeve of a product's usual print (which sleeve, DTF / embroidery) kept in its extra. */
function partner_usual_extra(array $x, array $usual): array
{
    $x['sleeve_side'] = $usual['sd'] ?? '';
    $x['sleeve_method'] = $usual['sm'] !== '' ? $usual['sm'] : 'dtf';
    $x['sleeve_size2'] = ($usual['sd'] ?? '') === 'B' ? (string)($usual['ssz2'] ?? '') : ''; // the right sleeve's own size
    $x['front_size2'] = (string)($usual['pf2'] ?? ''); // a second design on the front / back, its own size
    $x['back_size2'] = (string)($usual['pb2'] ?? '');
    $x['print_none'] = array_keys(array_filter(['front' => ($usual['pf'] ?? '') === 'none', 'back' => ($usual['pb'] ?? '') === 'none']));
    return $x;
}

/** A product's usual print sizes go in the same design columns staff use (front / back / sleeve size), plus its neck label. */
function partner_usual_save(int $designId, array $usual, int $neckOn, string $brand): void
{
    q('UPDATE designs SET front_size = ?, back_size = ?, sleeve_size = ?, neck_label_on = ?, neck_label = IF(? = 1 AND neck_label = \'\', ?, neck_label) WHERE id = ?',
        [partner_size_full((string)$usual['pf']), partner_size_full((string)$usual['pb']), partner_size_full((string)$usual['ssz']), $neckOn, $neckOn, $brand, $designId]);
}

/** The partner's brand for their neck labels (label brand, else their name). */
function partner_brand_name(array $p): string
{
    return trim((string)($p['slip_brand'] ?? '')) !== '' ? trim((string)$p['slip_brand']) : (string)$p['name'];
}

/** Size key (“A4”) from a size in the list (“A4 (8×11)”). */
function partner_size_key(string $full): string
{
    $k = trim((string)strtok(trim($full) . ' ', ' ('));
    foreach (partner_print_size_options() as $o) {
        if (strtoupper($o) === strtoupper($k)) {
            return $o;
        }
    }
    return '';
}

/** Is a product's usual print fully known (front, back, and the sleeve size when it has a sleeve print)? */
function partner_usual_complete(array $u): bool
{
    return ($u['pf'] ?? '') !== '' && ($u['pb'] ?? '') !== '' && (($u['sd'] ?? '') === '' || ($u['ssz'] ?? '') !== '');
}

/** A product's usual print (to fill a new order line): ['pf', 'pb', 'sd', 'sm', 'ssz', 'ssz2'] — '' where not set. */
function partner_design_usual(array $d): array
{
    $x = is_array($d['extra'] ?? null) ? $d['extra'] : (json_decode((string)($d['extra'] ?? '') ?: '{}', true) ?: []);
    $none = (array)($x['print_none'] ?? []);
    $pf = partner_size_key((string)($d['front_size'] ?? ''));
    $pb = partner_size_key((string)($d['back_size'] ?? ''));
    $sd = isset(SLEEVE_SIDES[$x['sleeve_side'] ?? '']) ? (string)$x['sleeve_side'] : '';
    return ['pf' => $pf !== '' ? $pf : (in_array('front', $none, true) ? 'none' : ''), 'pb' => $pb !== '' ? $pb : (in_array('back', $none, true) ? 'none' : ''),
        'sd' => $sd, 'sm' => $sd !== '' ? (in_array($x['sleeve_method'] ?? '', SLEEVE_METHODS, true) ? $x['sleeve_method'] : 'dtf') : '',
        'ssz' => $sd !== '' ? partner_size_key((string)($d['sleeve_size'] ?? '')) : '', 'ssz2' => $sd === 'B' ? (string)($x['sleeve_size2'] ?? '') : '',
        'pf2' => $pf !== '' ? (string)($x['front_size2'] ?? '') : '', 'pb2' => $pb !== '' ? (string)($x['back_size2'] ?? '') : ''];
}

/**
 * A partner deletes one of their products. Not while an order waiting for Looma uses it. It leaves their list
 * (Saved designs keeps it, inactive, for past orders); its pictures are deleted unless an order still shows them.
 */
function partner_delete_product(array $pu, int $designId): ?string
{
    $p = $pu['partner'];
    $d = partner_design($p, $designId);
    if (!$d) {
        return 'Product not found.';
    }
    if (partner_design_fixed($d)) {
        return '“' . $d['name'] . '” was made for you by Looma — ask Looma to remove or change it.';
    }
    foreach (q("SELECT ref, items FROM partner_orders WHERE partner_id = ? AND status = 'new'", [$p['id']])->fetchAll() as $po) {
        foreach (json_decode($po['items'] ?: '[]', true) ?: [] as $it) {
            if ((int)($it['design_id'] ?? 0) === $designId) {
                return '“' . $d['name'] . '” is in order ' . $po['ref'] . ', waiting for Looma. Delete it after that order is accepted or cancelled.';
            }
        }
    }
    if ($t = q('SELECT title FROM shop_links WHERE partner_id = ? AND design_id = ? LIMIT 1', [$p['id'], $designId])->fetchColumn()) {
        return 'Your Shopify product “' . $t . '” is linked to “' . $d['name'] . '”. Ask Looma to change that link first.';
    }
    $x = $d['extra'];
    $x['partner_deleted'] = now();
    $x['partner_by'] = $pu['name'] ?: $pu['username'];
    unset($x['partner_new']);
    q('UPDATE designs SET active = 0, extra = ?, updated_at = ? WHERE id = ?', [json_encode($x, JSON_UNESCAPED_UNICODE), now(), $designId]);
    // pictures: free the space when no order uses this product (an order's own copy of a picture is kept anyway)
    if (!q('SELECT 1 FROM order_items WHERE design_id = ? LIMIT 1', [$designId])->fetchColumn()) {
        foreach (q('SELECT * FROM design_images WHERE design_id = ?', [$designId])->fetchAll() as $img) {
            q('DELETE FROM design_images WHERE id = ?', [$img['id']]);
            unlink_if_unused($img['filename']);
        }
    }
    return null;
}

/** What waits for the team in partner management (for the Partners home and its tabs). */
function partner_admin_counts(): array
{
    $one = function (string $sql): int {
        try {
            return (int)q($sql)->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    };
    return [
        'signups' => $one("SELECT COUNT(*) FROM partners WHERE approval = 'pending'"),
        'resets' => $one("SELECT COUNT(*) FROM partner_resets WHERE status = 'pending' AND created_at > '" . date('Y-m-d H:i:s', time() - 48 * 3600) . "'"),
        'orders' => $one("SELECT COUNT(*) FROM partner_orders WHERE status = 'new'"),
        'changes' => $one("SELECT COUNT(*) FROM partner_orders WHERE change_state = 'open'"),
        'payments' => $one("SELECT COUNT(*) FROM partner_ledger l JOIN partners p ON p.id = l.partner_id WHERE l.status = 'pending' AND l.kind = 'payment'"),
        'payouts' => $one("SELECT COUNT(*) FROM partner_ledger l JOIN partners p ON p.id = l.partner_id WHERE l.status = 'pending' AND l.kind = 'payout'"),
        'cod' => $one("SELECT COUNT(*) FROM partner_orders po JOIN orders o ON o.id = po.order_id WHERE po.status = 'accepted' AND po.rto_at IS NULL AND o.payment_type = 'cod'
                       AND o.shipped = 1 AND o.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM partner_ledger l WHERE l.order_id = o.id AND l.kind = 'cod' AND l.status = 'ok')"),
        'partners' => $one("SELECT COUNT(*) FROM partners WHERE approval <> 'pending'"),
    ];
}

/** Tabs on every partner-management page (only the pages this person may open). */
function partner_admin_tabs(string $on): void
{
    $c = partner_admin_counts();
    $tabs = [];
    if (cap('partners')) {
        $tabs['home'] = ['Partners', 'partners.php', $c['signups']];
    }
    if (cap('create') || cap('partners')) {
        $tabs['orders'] = ['Orders', 'partner_orders.php', $c['orders'] + $c['changes']];
    }
    if (cap('billing') || cap('partners')) {
        $tabs['money'] = ['Money', 'partner_money.php', $c['payments'] + $c['payouts']];
    }
    if (cap('create') || cap('stock') || cap('partners')) {
        $tabs['stock'] = ['Stock', 'partner_stock.php', 0];
    }
    if (cap('partners')) {
        $tabs['payments'] = ['QR & WhatsApp', 'admin/partners.php', 0];
    }
    if (count($tabs) < 2) {
        return;
    }
    echo '<nav class="tabs pm-tabs" aria-label="Partner management">';
    foreach ($tabs as $k => [$l, $u, $n]) {
        echo '<a href="' . h(base_url($u)) . '" class="' . ($k === $on ? 'on' : '') . ($n ? ' warn' : '') . '"' . ($k === $on ? ' aria-current="page"' : '') . '>'
            . h($l) . ($n ? ' <span class="count">' . $n . '</span>' : '') . '</a>';
    }
    echo '</nav>';
}

/** Staff working on a partner's products (admin → Partners): acts as that partner, noted with the staff member's name. */
function staff_as_partner(array $p): array
{
    $u = current_user();
    return ['partner' => $p, 'name' => 'Looma · ' . (($u['name'] ?? '') !== '' ? $u['name'] : ($u['username'] ?? 'staff')), 'username' => (string)($u['username'] ?? 'staff')];
}

/** A print file link (Google Drive, Dropbox …): '' when empty, null when it is not a web link. */
function partner_print_link(string $url): ?string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    return preg_match('~^https://[^\s<>"]{4,}$~i', $url) && strlen($url) <= 500 ? $url : null;
}

/** Partner adds or changes the print file link of one of their designs. */
function partner_design_link(array $pu, int $designId, string $url): ?string
{
    $d = partner_design($pu['partner'], $designId);
    $link = partner_print_link($url);
    if (!$d) {
        return 'Design not found.';
    }
    if ($link === null) {
        return 'The link should start with https:// (e.g. a Google Drive share link).';
    }
    $x = $d['extra'];
    $x['print_link'] = $link;
    q('UPDATE designs SET extra = ?, updated_at = ? WHERE id = ?', [json_encode($x, JSON_UNESCAPED_UNICODE), now(), $designId]);
    return null;
}

/** Image file belongs to this partner (their design photos or their orders' photos)? */
function partner_owns_image(array $p, string $file): bool
{
    $file = preg_replace('/_t(\.\w+)$/', '$1', $file);
    if (q('SELECT 1 FROM partner_ledger WHERE proof = ? AND partner_id = ? LIMIT 1', [$file, $p['id']])->fetchColumn()) {
        return true; // their payment screenshot
    }
    if (q('SELECT 1 FROM partner_orders WHERE label_file = ? AND partner_id = ? LIMIT 1', [$file, $p['id']])->fetchColumn()) {
        return true; // their courier label
    }
    return (bool)q('SELECT 1 FROM design_images di JOIN design_customers dc ON dc.design_id = di.design_id WHERE di.filename = ? AND dc.customer_code = ? LIMIT 1',
        [$file, $p['code']])->fetchColumn();
}

// ---------------------------------------------------------------- orders from partners

/** Check a partner order form. Returns [clean data, errors]. Products must be in the catalog, designs theirs. */
function partner_order_clean(array $p, array $in): array
{
    $e = [];
    $d = [];
    foreach (['ship_name' => 150, 'ship_phone' => 40, 'ship_phone2' => 40, 'landmark' => 200, 'ship_pincode' => 12, 'ship_email' => 150, 'courier' => 100] as $k => $len) {
        $d[$k] = mb_substr(trim(preg_replace('/\s+/', ' ', (string)($in[$k] ?? ''))), 0, $len);
    }
    $d['ship_address'] = mb_substr(trim((string)($in['ship_address'] ?? '')), 0, 1000);
    $d['notes'] = mb_substr(trim((string)($in['notes'] ?? '')), 0, 1000);
    $d['urgent'] = !empty($in['urgent']) ? 1 : 0;
    // Bulk order: delivered to the partner themselves (their saved address fills in what is empty), paid by them.
    $d['bulk'] = !empty($in['bulk']) ? 1 : 0;
    if ($d['bulk']) {
        foreach (['ship_name' => $p['name'], 'ship_phone' => $p['phone'], 'ship_address' => (string)$p['ret_address'], 'ship_pincode' => $p['ret_pincode'], 'ship_email' => $p['email']] as $k => $mine) {
            if ($d[$k] === '') {
                $d[$k] = (string)$mine;
            }
        }
    }
    if ($d['ship_name'] === '') {
        $e[] = 'Customer name is required.';
    }
    foreach (['ship_phone' => 'Phone', 'ship_phone2' => 'Second phone'] as $k => $l) {
        $digits = preg_replace('/\D/', '', $d[$k]);
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }
        if ($d[$k] !== '' || $k === 'ship_phone') {
            if (!preg_match('/^[6-9]\d{9}$/', $digits)) {
                $e[] = $l . ': a 10-digit mobile number.';
            }
            $d[$k] = $digits;
        }
    }
    if ($d['ship_address'] === '') {
        $e[] = 'Address is required.';
    }
    if (!pincode_ok($d['ship_pincode'])) {
        $e[] = 'Pincode is required.';
    }
    if ($d['ship_email'] !== '' && !filter_var($d['ship_email'], FILTER_VALIDATE_EMAIL)) {
        $e[] = 'Email address looks wrong.';
    }
    $d['payment_type'] = ($in['payment_type'] ?? '') === 'cod' && !$d['bulk'] ? 'cod' : 'prepaid';
    $d['cod_amount'] = null;
    if ($d['payment_type'] === 'cod') {
        $amt = str_replace([',', '₹', ' '], '', (string)($in['cod_amount'] ?? ''));
        if (!is_numeric($amt) || (float)$amt <= 0 || (float)$amt > 100000) {
            $e[] = 'COD: type the amount the courier collects from your customer.';
        } else {
            $d['cod_amount'] = number_format((float)$amt, 2, '.', '');
        }
    }
    // Items: design + product + colour + size + quantity, all from lists.
    $cat = [];
    foreach (catalog(true) as $g) {
        foreach ($g['products'] as $pr) {
            $cat[$g['gsm'] . '|' . $pr['name']] = $pr;
        }
    }
    $designs = [];
    foreach (partner_designs($p) as $ds) {
        $designs[(int)$ds['id']] = $ds;
    }
    // The form sends lines (design + T-shirt + colour, with a quantity for each size): one item per size.
    $rawItems = (array)($in['items'] ?? []);
    if (isset($in['lines'])) {
        $rawItems = [];
        foreach (array_values((array)$in['lines']) as $li => $ln) {
            if (!is_array($ln)) {
                continue;
            }
            [$lg, $lp] = array_pad(explode('|', (string)($ln['tshirt'] ?? ''), 2), 2, '');
            $any = false;
            foreach ((array)($ln['qty'] ?? []) as $sz => $n) {
                if ((int)$n > 0) {
                    $rawItems[] = ['design_id' => $ln['design_id'] ?? 0, 'gsm' => $lg, 'product' => $lp, 'color' => $ln['color'] ?? '', 'size' => (string)$sz, 'qty' => (int)$n,
                        'src' => (string)($ln['src'] ?? 'new'), 'line' => $li + 1] + array_intersect_key($ln, array_flip(['pf', 'pb', 'sd', 'sm', 'ssz', 'ssz2', 'pf2', 'pb2']));
                    $any = true;
                }
            }
            if (!$any && ((int)($ln['design_id'] ?? 0) || $lg !== '')) {
                $e[] = 'T-shirt ' . ($li + 1) . ': tap + on at least one size.';
            }
        }
    }
    $items = [];
    foreach (array_values($rawItems) as $i => $it) {
        if (!is_array($it)) {
            continue;
        }
        $n = $i + 1;
        $did = (int)($it['design_id'] ?? 0);
        $gsm = trim((string)($it['gsm'] ?? ''));
        $prod = trim((string)($it['product'] ?? ''));
        $color = trim((string)($it['color'] ?? ''));
        $size = trim((string)($it['size'] ?? ''));
        $qty = (int)($it['qty'] ?? 0);
        if (!$did && $gsm === '' && $prod === '' && $qty === 0) {
            continue; // empty row
        }
        if (!isset($designs[$did])) {
            $e[] = "T-shirt $n: pick one of your designs.";
        }
        $pr = $cat[$gsm . '|' . $prod] ?? null;
        if (!$pr) {
            $e[] = "T-shirt $n: pick the T-shirt (GSM and fit).";
        } else {
            if (!in_array($color, array_column($pr['colors'], 'name'), true)) {
                $e[] = "T-shirt $n: pick a colour.";
            }
            if (!in_array($size, $pr['sizes'], true)) {
                $e[] = "T-shirt $n: pick a size.";
            }
        }
        $maxQ = !empty($in['bulk']) ? 5000 : 500;
        if ($qty < 1 || $qty > $maxQ) {
            $e[] = "T-shirt $n: quantity 1–$maxQ.";
        }
        $src = in_array($it['src'] ?? 'new', ['new', 'return', 'blank'], true) ? (string)($it['src'] ?? 'new') : 'new';
        // Print sizes are chosen on every order (front / back / sleeve) — never assumed. From returns: already printed.
        $pv = [];
        $lineName = (string)($it['line_label'] ?? 'T-shirt ' . (int)($it['line'] ?? $n));
        if (isset($designs[$did])) {
            // only the T-shirts and colours the product is made in
            $opts = partner_design_options($designs[$did]);
            if ($opts && $src !== 'return') {
                if (!array_key_exists($gsm . '|' . $prod, $opts)) {
                    $e[] = $lineName . ': “' . $designs[$did]['name'] . '” is not made on this T-shirt.';
                } elseif ($opts[$gsm . '|' . $prod] && !in_array($color, $opts[$gsm . '|' . $prod], true)) {
                    $e[] = $lineName . ': “' . $designs[$did]['name'] . '” comes in ' . implode(', ', $opts[$gsm . '|' . $prod]) . ' — not ' . ($color !== '' ? $color : 'this colour') . '.';
                }
            }
        }
        if ($src !== 'return' && isset($designs[$did]) && partner_design_fixed($designs[$did])) {
            $pv = ['pset' => 1, 'fixed' => 1]; // made by Looma: printed as it is
        } elseif ($src !== 'return') {
            [$pv, $pe] = partner_print_clean($it, $lineName);
            foreach ($pe as $x) {
                $e[] = $x;
            }
        }
        $items[] = ['design_id' => $did, 'design' => $designs[$did]['name'] ?? '', 'gsm' => $gsm, 'product' => $prod, 'color' => $color, 'size' => $size, 'qty' => max(1, $qty), 'src' => $src] + $pv;
    }
    if (!$items) {
        $e[] = 'Add at least one T-shirt.';
    }
    if (count($items) > 200) {
        $e[] = 'At most 200 lines in one order.';
    }
    // From their returns / their own blanks: enough there?
    require_once __DIR__ . '/partner_stock.php';
    if (!$e) {
        $e = partner_stock_check((int)$p['id'], $items);
    }
    $d['items'] = $items;
    return [$d, array_values(array_unique($e))];
}

/** Save a partner order (new, or a change while Looma has not accepted it yet). Returns [id, errors]. */
function partner_order_save(array $pu, ?int $id, array $in): array
{
    $p = $pu['partner'];
    [$d, $errors] = partner_order_clean($p, $in);
    if ($id) {
        $po = partner_order($id, (int)$p['id']);
        if (!$po) {
            return [null, ['Order not found.']];
        }
        if ($po['status'] !== 'new') {
            $errors[] = 'Looma has already ' . ($po['status'] === 'accepted' ? 'accepted' : 'closed') . ' this order; it can’t be changed here.';
        }
    }
    // Same day, same customer, same T-shirts sent twice by mistake.
    if (!$id && !$errors && !empty($in['dup_ok']) === false) {
        $twin = q("SELECT ref FROM partner_orders WHERE partner_id = ? AND ship_phone = ? AND items = ? AND status IN ('new', 'accepted') AND created_at >= ? LIMIT 1",
            [$p['id'], $d['ship_phone'], json_encode($d['items'], JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s', time() - 86400)])->fetchColumn();
        if ($twin) {
            $errors[] = 'The same order for this customer was already sent today (' . $twin . '). Tick “Yes, send it again” if it is really a second order.';
        }
    }
    if ($errors) {
        return [$id, $errors];
    }
    $cols = ['ship_name', 'ship_phone', 'ship_phone2', 'ship_address', 'landmark', 'ship_pincode', 'ship_email', 'payment_type', 'cod_amount', 'courier', 'urgent', 'bulk', 'notes'];
    $row = array_intersect_key($d, array_flip($cols));
    $row['items'] = json_encode($d['items'], JSON_UNESCAPED_UNICODE);
    // Their own courier label (uploaded while the form was filled), or taken off again
    $label = partner_temp_files($pu, [(int)($in['tmp_label'] ?? 0)]);
    $oldLabel = $id ? (string)(q('SELECT label_file FROM partner_orders WHERE id = ?', [$id])->fetchColumn() ?: '') : '';
    if ($label) {
        $row['label_file'] = reset($label);
    } elseif (!empty($in['label_remove'])) {
        $row['label_file'] = '';
    }
    if ($id) {
        update_row('partner_orders', $id, $row + ['updated_at' => now()]);
        partner_temp_done(array_keys($label));
        if ($oldLabel !== '' && array_key_exists('label_file', $row) && $row['label_file'] !== $oldLabel) {
            unlink_if_unused($oldLabel);
        }
        return [$id, []];
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $seq = (int)q('SELECT next_seq FROM partners WHERE id = ? FOR UPDATE', [$p['id']])->fetchColumn();
        q('UPDATE partners SET next_seq = ? WHERE id = ?', [$seq + 1, $p['id']]);
        $row += ['partner_id' => $p['id'], 'ref' => partner_prefix($p) . '-' . str_pad((string)$seq, 4, '0', STR_PAD_LEFT),
            'source' => 'portal', 'status' => 'new', 'created_by' => $pu['id'], 'created_at' => now()];
        $c = array_keys($row);
        q('INSERT INTO partner_orders (' . implode(',', $c) . ') VALUES (' . rtrim(str_repeat('?,', count($c)), ',') . ')', array_values($row));
        $id = (int)$pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    partner_temp_done(array_keys($label));
    partner_notify_new($p, $row['ref'] . (!empty($row['label_file']) ? ' (with their courier label)' : ''));
    return [$id, []];
}

/** A partner order (optionally only if it is that partner's). Items decoded. */
function partner_order(int $id, ?int $partnerId = null): ?array
{
    $po = q('SELECT * FROM partner_orders WHERE id = ?' . ($partnerId ? ' AND partner_id = ' . $partnerId : ''), [$id])->fetch();
    if (!$po) {
        return null;
    }
    $po['items'] = json_decode($po['items'] ?: '[]', true) ?: [];
    return $po;
}

/** Items grouped back into form lines: design + T-shirt + colour with a quantity per size. */
function partner_lines(array $items): array
{
    $lines = [];
    foreach ($items as $it) {
        $pk = implode('/', [$it['pf'] ?? '', $it['pb'] ?? '', $it['sd'] ?? '', $it['sm'] ?? '', $it['ssz'] ?? '', $it['ssz2'] ?? '', $it['pf2'] ?? '', $it['pb2'] ?? '']);
        $k = (int)$it['design_id'] . '|' . $it['gsm'] . '|' . $it['product'] . '|' . $it['color'] . '|' . ($it['src'] ?? 'new') . '|' . $pk;
        $lines[$k] ??= ['design_id' => (int)$it['design_id'], 'tshirt' => $it['gsm'] . '|' . $it['product'], 'color' => $it['color'], 'qty' => [], 'src' => $it['src'] ?? 'new',
            'pf' => $it['pf'] ?? '', 'pb' => $it['pb'] ?? '', 'sd' => $it['sd'] ?? '', 'sm' => $it['sm'] ?? '', 'ssz' => $it['ssz'] ?? '', 'ssz2' => $it['ssz2'] ?? '',
            'pf2' => $it['pf2'] ?? '', 'pb2' => $it['pb2'] ?? ''];
        $lines[$k]['qty'][$it['size']] = ($lines[$k]['qty'][$it['size']] ?? 0) + (int)$it['qty'];
    }
    return array_values($lines);
}

/** A returning customer of this partner (by mobile): their last name and address, or null. Only this partner's orders. */
function partner_customer_lookup(array $p, string $phone): ?array
{
    $digits = preg_replace('/\D/', '', $phone);
    if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
        $digits = substr($digits, 2);
    }
    if (!preg_match('/^\d{10}$/', $digits)) {
        return null;
    }
    $r = q('SELECT ship_name, ship_phone2, ship_address, landmark, ship_pincode, ship_email FROM partner_orders WHERE partner_id = ? AND ship_phone = ? ORDER BY id DESC LIMIT 1',
        [$p['id'], $digits])->fetch();
    return $r ?: null;
}

/** Partner cancels an order Looma has not accepted yet. */
function partner_order_cancel(array $pu, int $id): bool
{
    $po = partner_order($id, (int)$pu['partner']['id']);
    if (!$po || $po['status'] !== 'new') {
        return false;
    }
    q("UPDATE partner_orders SET status = 'cancelled', updated_at = ?, reason = 'Cancelled by partner' WHERE id = ? AND status = 'new'", [now(), $id]);
    return true;
}

/** Where the order is, in the partner's words, with courier and tracking once shipped: [label, css class, detail]. */
function partner_order_stage(array $po, ?array $o): array
{
    if ($po['status'] !== 'accepted') {
        return [PARTNER_STATUS[$po['status']] ?? $po['status'], $po['status'], $po['reason']];
    }
    if (!$o) {
        return ['Accepted', 'accepted', ''];
    }
    if (!empty($po['rto_at'])) {
        return ['Returned', 'rejected', 'Came back (RTO) ' . fmt_date((string)$po['rto_at']) . ' — in your return stock'];
    }
    if ($o['shipped']) {
        return ['Shipped', 'shipped', trim($o['courier'] . ' ' . $o['tracking_no'])];
    }
    if ($o['packed']) {
        return ['Packed', 'packed', ''];
    }
    if ($o['printed']) {
        return ['Printed', 'printed', ''];
    }
    if ($o['print_processed']) {
        return ['Printing', 'printing', ''];
    }
    return ['Accepted', 'accepted', $o['due_date'] ? 'Dispatch by ' . fmt_date($o['due_date']) : ''];
}

/** Tell the team (admin + production phones) that a partner sent an order. */
function partner_notify_new(array $p, string $ref): void
{
    partner_notify($p, $ref . ' — waiting to be accepted');
}

/** A message on the team's phones (after the page is sent, so nobody waits for it). */
function partner_notify(array $p, string $text, string $page = 'partner_orders.php'): void
{
    after_response(function () use ($p, $text, $page) {
        try {
            require_once __DIR__ . '/push.php';
            foreach (ship_alert_users() as $uid) {
                push_to_user($uid, ['title' => 'Partner · ' . $p['name'], 'body' => $text, 'url' => base_url($page), 'tag' => 'partner-order']);
            }
        } catch (Throwable $e) {
            error_log('Looma partner push: ' . $e->getMessage());
        }
    });
}

// ---------------------------------------------------------------- change requests (after Looma accepted)

/** Partner asks for a change on an accepted order that is not shipped yet. */
function partner_change_request(array $pu, int $id, string $text): ?string
{
    $po = partner_order($id, (int)$pu['partner']['id']);
    $text = mb_substr(trim($text), 0, 1000);
    if (!$po || $po['status'] !== 'accepted') {
        return 'Only accepted orders take change requests (a waiting order can be changed directly).';
    }
    $o = $po['order_id'] ? get_order((int)$po['order_id']) : null;
    if ($o && $o['shipped']) {
        return 'This order has already been shipped.';
    }
    if ($text === '') {
        return 'Write what should change.';
    }
    q("UPDATE partner_orders SET change_req = ?, change_state = 'open', change_at = ?, change_reply = '' WHERE id = ?", [$text, now(), $id]);
    if ($o) {
        log_change((int)$o['id'], 'partner_order', null, 'change asked by ' . $pu['partner']['name'] . ': ' . $text);
    }
    partner_notify($pu['partner'], $po['ref'] . ' — change asked: ' . mb_substr($text, 0, 80), 'partner_orders.php?tab=changes');
    return null;
}

/** The team answers a change request: 'done' or 'declined' (with a reply the partner sees). */
function partner_change_answer(int $id, string $state, string $reply): bool
{
    if (!cap('create') || !in_array($state, ['done', 'declined'], true)) {
        return false;
    }
    $ok = q("UPDATE partner_orders SET change_state = ?, change_reply = ? WHERE id = ? AND change_state = 'open'", [$state, mb_substr(trim($reply), 0, 255), $id])->rowCount() > 0;
    $po = $ok ? partner_order($id) : null;
    if ($po && $po['order_id']) {
        log_change((int)$po['order_id'], 'partner_order', null, 'change request ' . ($state === 'done' ? 'done' : 'not possible') . ($reply !== '' ? ': ' . $reply : ''));
    }
    return $ok;
}

/** Open change request on a Looma order (for the banner on the order page), or null. */
function partner_change_for_order(int $orderId): ?array
{
    try {
        $r = q("SELECT po.id, po.ref, po.change_req, po.change_at, p.name FROM partner_orders po JOIN partners p ON p.id = po.partner_id
                WHERE po.order_id = ? AND po.change_state = 'open' LIMIT 1", [$orderId])->fetch();
        return $r ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

// ---------------------------------------------------------------- the team: accept / not accept

function partner_new_count(): int
{
    try {
        return (int)q("SELECT COUNT(*) FROM partner_orders WHERE status = 'new'")->fetchColumn();
    } catch (Throwable $e) {
        return 0; // table not there yet (first load after an update)
    }
}

/**
 * Accept: make a normal Looma order (customer = the partner, address = their customer, items with the saved design and
 * its mock-ups, label with the partner's brand). Needs "Create orders". Returns [order id, errors].
 */
function partner_order_accept(int $id, bool $override = false): array
{
    if (!cap('create')) {
        return [null, ['You are not allowed to create orders.']];
    }
    $po = partner_order($id);
    if (!$po || $po['status'] !== 'new') {
        return [null, ['This order was already accepted, not accepted or cancelled.']];
    }
    require_once __DIR__ . '/shopify.php';
    if (!partner_order_ready($po)) {
        return [null, ['Link its Shopify product(s) to a design and fill colour / size first.']];
    }
    $p = partner_by_id((int)$po['partner_id']);
    // Money first: wallet / per order needs the money with Looma; credit within limit and not overdue.
    require_once __DIR__ . '/partner_money.php';
    require_once __DIR__ . '/partner_stock.php';
    if ($se = partner_stock_check((int)$p['id'], $po['items'])) {
        return [null, $se];
    }
    [, $qt] = partner_quote($p, $po['items'], (string)$po['payment_type'], partner_dest($po));
    if (!($override && cap('partners')) && ($why = partner_money_block($p, (float)$qt['total'], (int)$po['id']))) {
        return [null, [$why . (cap('partners') ? ' Tick “Accept anyway” to go ahead.' : ' Ask the admin or someone who manages partners.')]];
    }
    $address = trim((string)$po['ship_address']) . ($po['landmark'] !== '' ? "\nLandmark: " . $po['landmark'] : '');
    $srcs = array_unique(array_map(fn($x) => $x['src'] ?? 'new', $po['items']));
    $srcNote = (in_array('return', $srcs, true) ? ' · ↩ some T-shirts FROM THEIR RETURN STOCK (already printed)' : '') . (in_array('blank', $srcs, true) ? ' · 👕 print on THEIR OWN BLANK T-shirts' : '');
    $links = [];
    foreach ($po['items'] as $it) {
        $dx = json_decode((string)q('SELECT extra FROM designs WHERE id = ?', [(int)$it['design_id']])->fetchColumn() ?: '{}', true) ?: [];
        if (!empty($dx['print_link']) && ($it['src'] ?? 'new') !== 'return') {
            $links[$it['design']] = $it['design'] . ': ' . $dx['print_link'];
            foreach ((array)($dx['text_files'] ?? []) as $tf) { // texts made in the designer (high-resolution PNGs in Looma's Drive)
                if (($tf['link'] ?? '') !== '' && $tf['link'] !== $dx['print_link']) {
                    $links[$it['design']] .= ' · text: ' . $tf['link'];
                }
            }
        }
    }
    $srcNote .= $links ? "\nPrint file " . implode("\nPrint file ", $links) : '';
    $notes = trim(($po['urgent'] ? '⚡ URGENT · ' : '') . (!empty($po['bulk']) ? '📦 BULK ORDER to the partner · ' : '') . (($po['label_file'] ?? '') !== '' ? '🏷 USE THE PARTNER\'S COURIER LABEL · ' : '') . 'Partner order ' . $po['ref'] . $srcNote . ($po['ship_phone2'] !== '' ? ' · 2nd phone ' . $po['ship_phone2'] : '')
        . ($po['notes'] !== '' ? "\n" . $po['notes'] : ''));
    $post = ['customer_id' => $p['code'], 'customer_name' => $p['name'], 'order_ref' => $po['ref'], 'ship_name' => $po['ship_name'],
        'ship_phone' => $po['ship_phone'], 'ship_address' => $address, 'ship_pincode' => $po['ship_pincode'], 'ship_email' => $po['ship_email'],
        'payment_type' => $po['payment_type'], 'cod_amount' => (string)$po['cod_amount'], 'courier' => $po['courier'] !== '' ? $po['courier'] : $p['courier'],
        'notes' => $notes, 'items' => []];
    foreach ($po['items'] as $i => $it) {
        $d = q('SELECT * FROM designs WHERE id = ?', [(int)$it['design_id']])->fetch();
        $fromReturns = ($it['src'] ?? 'new') === 'return';
        $row = ['item_type' => $fromReturns ? 'plain' : 'print', 'gsm' => $it['gsm'], 'product' => $it['product'], 'color' => $it['color'], 'size' => $it['size'],
            'quantity' => (int)$it['qty'], 'design_id' => (int)$it['design_id']];
        if (!$fromReturns && !empty($it['pset'])) {
            // The partner chose the print sizes on this order (front / back / sleeve; none = plain T-shirt).
            $f = partner_item_print_fields($it, $d ?: null);
            if ($f['plain']) {
                $row['item_type'] = 'plain';
            }
            unset($f['plain']);
            $spec = json_decode($f['print_spec'], true) ?: [];
            unset($f['print_spec']);
            $row += $f;
            if ($spec) {
                $row['spec'] = $spec;
            }
        } elseif ($d && !$fromReturns) {
            // Where and how big it prints comes from the saved design.
            foreach (PRINT_PLACES as $k => [, $sizeCol]) {
                $row[$k] = (string)($d[$k] ?? '');
                $row[$sizeCol] = (string)($d[$sizeCol] ?? '');
            }
            $row['neck_label_on'] = (int)$d['neck_label_on'];
            $row['neck_label'] = (string)$d['neck_label'];
        }
        $post['items']['n' . $i] = $row;
    }
    // The team member accepts on the partner's behalf: every field of the partner order is filled in.
    $GLOBALS['perm_all'] = true;
    try {
        [$orderId, $errors] = save_order(null, $post, []);
    } finally {
        $GLOBALS['perm_all'] = false;
    }
    if (!$orderId || $errors && !get_order((int)$orderId)) {
        return [null, $errors ?: ['The order could not be made.']];
    }
    // Shipping label: the partner's brand and return address.
    $label = array_filter(['slip_brand' => $p['slip_brand'], 'ret_phone' => $p['ret_phone'], 'ret_address' => (string)$p['ret_address'], 'ret_pincode' => $p['ret_pincode']], 'strlen');
    if ($label) {
        update_row('orders', (int)$orderId, $label);
    }
    q("UPDATE partner_orders SET status = 'accepted', order_id = ?, decided_by = ?, decided_at = ? WHERE id = ? AND status = 'new'",
        [$orderId, current_user()['id'], now(), $id]);
    log_change((int)$orderId, 'partner_order', null, 'from ' . $p['name'] . ' ' . $po['ref']);
    // Which T-shirts come from their returns / own blanks (the bill and Looma's stock leave those alone).
    $oits = order_items((int)$orderId);
    foreach (array_values($po['items']) as $i => $it) {
        if (($it['src'] ?? 'new') !== 'new' && isset($oits[$i])) {
            $x = $oits[$i]['extra'];
            $x['pod_src'] = $it['src'];
            q('UPDATE order_items SET extra = ? WHERE id = ?', [json_encode($x, JSON_UNESCAPED_UNICODE), $oits[$i]['id']]);
        }
    }
    partner_stock_take($po, (int)$orderId);
    partner_bill_sync((int)$orderId); // their bill (GST invoice with a GSTIN) and the charge on their account
    // Its designs have been checked now.
    foreach ($po['items'] as $it) {
        $d = q('SELECT extra FROM designs WHERE id = ?', [(int)$it['design_id']])->fetch();
        if ($d && ($x = json_decode($d['extra'] ?: '{}', true) ?: []) && !empty($x['partner_new'])) {
            unset($x['partner_new']);
            q('UPDATE designs SET extra = ? WHERE id = ?', [json_encode($x, JSON_UNESCAPED_UNICODE), (int)$it['design_id']]);
        }
    }
    return [(int)$orderId, $errors];
}

/** Not accepted, with the reason the partner sees. */
function partner_order_reject(int $id, string $reason): bool
{
    $reason = mb_substr(trim($reason), 0, 255);
    if (!cap('create') || $reason === '') {
        return false;
    }
    return q("UPDATE partner_orders SET status = 'rejected', reason = ?, decided_by = ?, decided_at = ? WHERE id = ? AND status = 'new'",
        [$reason, current_user()['id'], now(), $id])->rowCount() > 0;
}

// ---------------------------------------------------------------- See their portal (read only)

/**
 * The admin opens a partner's portal exactly as they see it, read only. A one-time code (2 minutes) is made here and
 * used by partner/peek.php — that works even when the portal is on another address (partners.…) with its own login.
 */
function partner_peek_start(int $partnerId): ?string
{
    $u = current_user();
    if (!$u || !is_admin($u) || !partner_by_id($partnerId)) {
        return null;
    }
    $code = bin2hex(random_bytes(16));
    set_setting('peek_' . $code, json_encode(['pid' => $partnerId, 'by' => (int)$u['id'], 'until' => time() + 120]));
    return $code;
}

/** Use a code from partner_peek_start(): true = this browser now sees that partner's portal, read only. */
function partner_peek_use(string $code): bool
{
    if (!preg_match('/^[a-f0-9]{32}$/', $code)) {
        return false;
    }
    $j = json_decode((string)q('SELECT v FROM settings WHERE k = ?', ['peek_' . $code])->fetchColumn(), true);
    q('DELETE FROM settings WHERE k = ?', ['peek_' . $code]); // one use only
    q("DELETE FROM settings WHERE k LIKE 'peek\\_%' AND v LIKE '%\"until\":%' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(v, '$.until')) AS UNSIGNED) < ?", [time()]); // old unused codes
    if (!is_array($j) || (int)($j['until'] ?? 0) < time() || !partner_by_id((int)$j['pid'])) {
        return false;
    }
    start_session();
    session_regenerate_id(true);
    $_SESSION['peek'] = ['pid' => (int)$j['pid'], 'by' => (int)$j['by'], 'until' => time() + 3600];
    return true;
}

/** Partner shown while the admin looks at their portal (or null). Ends when the staff login ends. */
function partner_peek(): ?array
{
    start_session();
    $pk = $_SESSION['peek'] ?? null;
    if (is_array($pk) && (int)($_SESSION['uid'] ?? 0) !== (int)$pk['by']) {
        unset($_SESSION['peek']);
        return null;
    }
    $pk = $_SESSION['peek'] ?? null;
    if (!is_array($pk) || (int)($pk['until'] ?? 0) < time()) {
        unset($_SESSION['peek']);
        return null;
    }
    return $pk;
}

function partner_peek_end(): void
{
    start_session();
    unset($_SESSION['peek']);
}
