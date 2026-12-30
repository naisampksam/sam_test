<?php
// Shared setup: config, database, session, auth, permissions and helpers.
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_NAME', 'Looma Orders');

if (!is_file(APP_ROOT . '/config.php')) {
    header('Location: ' . base_url('install.php'));
    exit;
}
$CONFIG = require APP_ROOT . '/config.php';

// Logged-in pages must never be cached (browser, LiteSpeed/LSCache from a WordPress site on the same domain, proxies).
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, private');
    header('Pragma: no-cache');
    header('X-LiteSpeed-Cache-Control: no-cache');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    // no other website may show the app inside a frame (click-jacking: tricking someone into tapping Approve / Pay)
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: frame-ancestors 'self'");
    header('Permissions-Policy: geolocation=(self), camera=(self), microphone=()');
}
date_default_timezone_set($CONFIG['timezone'] ?? 'Asia/Kolkata');

// partners.loomaapparels.com (the same app on a second address): only the partner portal opens there — plus bill links
// already sent to customers (bill_print.php?t=…) and the cron jobs (they check their own key).
$pageFile = (string)($_SERVER['SCRIPT_NAME'] ?? '');
if (PHP_SAPI !== 'cli' && is_partner_site() && !preg_match('~/partner/[a-z_]+\.php$~', $pageFile)
    && !preg_match('~/(alerts_cron|backup_cron)\.php$~', $pageFile) && !(preg_match('~/bill_print\.php$~', $pageFile) && !empty($_GET['t']))) {
    header('Cache-Control: no-store');
    header('Location: ' . absolute_url(base_url('partner/index.php')));
    exit;
}

require_once __DIR__ . '/fields.php';

// ---------------------------------------------------------------- database

function db(): PDO
{
    static $pdo = null;
    global $CONFIG;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . $CONFIG['db_host'] . ';dbname=' . $CONFIG['db_name'] . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $CONFIG['db_user'], $CONFIG['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

// ---------------------------------------------------------------- settings

/** Indian digit grouping: 264061 → "2,64,061". */
function inr_number(float $v, int $d = 0): string
{
    [$int, $frac] = array_pad(explode('.', number_format(abs($v), $d, '.', '')), 2, '');
    if (strlen($int) > 3) {
        $int = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($int, 0, -3)) . ',' . substr($int, -3);
    }
    $neg = $v < 0 && (float)($int . ($frac !== '' ? '.' . $frac : '')) != 0; // the minus outside the grouping: −504 is "-504", not "-,504"
    return ($neg ? '-' : '') . $int . ($frac !== '' ? '.' . $frac : '');
}

/** All settings, read once per page (kept up to date by set_setting). */
function &settings_cache(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (q('SELECT k, v FROM settings')->fetchAll() as $r) {
            $cache[$r['k']] = $r['v'];
        }
    }
    return $cache;
}

function setting(string $key, ?string $default = null): ?string
{
    return settings_cache()[$key] ?? $default;
}

function set_setting(string $key, string $value): void
{
    q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$key, $value]);
    $cache = &settings_cache();
    $cache[$key] = $value;
}

/** Dispatch deadline: order date + N days, optionally skipping Sundays. */
function compute_due_date(string $orderDate, ?int $days = null): string
{
    $days = max(0, $days ?? (int)setting('dispatch_days', '2'));
    $skipSundays = setting('skip_sundays', '1') === '1';
    $d = new DateTime(substr($orderDate, 0, 10));
    while ($days > 0) {
        $d->modify('+1 day');
        if ($skipSundays && $d->format('w') === '0') {
            continue;
        }
        $days--;
    }
    return $d->format('Y-m-d');
}

// ---------------------------------------------------------------- session & auth

/** A postal code: Indian 6-digit PIN or an international one (letters, numbers, space, dash; 3–12 characters). */
function pincode_ok(string $pin): bool
{
    return (bool)preg_match('/^[A-Za-z0-9][A-Za-z0-9 -]{1,10}[A-Za-z0-9]$/', trim($pin));
}

/**
 * The visitor's address for wrong-password and sign-up limits. Behind Cloudflare every visitor comes from a Cloudflare
 * address, so its CF-Connecting-IP header is used — but only when the request really comes from Cloudflare (else
 * anyone could send that header to dodge the limits).
 */
function client_ip(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $cf = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
    if ($cf === '' || !filter_var($cf, FILTER_VALIDATE_IP) || ($bin = @inet_pton($ip)) === false) {
        return $ip;
    }
    foreach (['173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
        '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32',
        '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32'] as $range) {
        [$net, $bits] = explode('/', $range);
        $n = inet_pton($net);
        if (strlen($n) !== strlen($bin)) {
            continue;
        }
        $bytes = intdiv((int)$bits, 8);
        $rest = (int)$bits % 8;
        if (substr($n, 0, $bytes) === substr($bin, 0, $bytes)
            && ($rest === 0 || ((ord($n[$bytes]) ^ ord($bin[$bytes])) & (0xFF << (8 - $rest)) & 0xFF) === 0)) {
            return $cf;
        }
    }
    return $ip;
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    // Keep sessions in a private folder so shared-host cleanup doesn't log staff out every 24 min.
    $dir = APP_ROOT . '/sessions';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    if (is_dir($dir) && is_writable($dir)) {
        session_save_path($dir);
    }
    $lifetime = 60 * 60 * 24 * 14;
    ini_set('session.gc_maxlifetime', (string)$lifetime);
    ini_set('session.use_strict_mode', '1');
    session_name('LOOMASESS');
    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    start_session();
    $user = null;
    if (!empty($_SESSION['uid'])) {
        $u = q('SELECT * FROM users WHERE id = ? AND active = 1', [$_SESSION['uid']])->fetch();
        if ($u && ($u['session_version'] ?? 0) == ($_SESSION['sv'] ?? -1)) {
            $u['perms'] = json_decode($u['perms'] ?: '{}', true) ?: [];
            $u['caps'] = json_decode($u['caps'] ?: '{}', true) ?: [];
            $user = $u;
        } else {
            $_SESSION = [];
        }
    }
    return $user;
}

/** Opened as partners.loomaapparels.com (also partner., pod., orders.): only the partner portal (/partner/) works there. */
function is_partner_site(): bool
{
    foreach (['HTTP_X_FORWARDED_HOST', 'HTTP_HOST', 'SERVER_NAME'] as $k) {
        $host = strtolower(trim(explode(',', (string)($_SERVER[$k] ?? ''))[0]));
        if (preg_match('/^(partners|partner|pod|orders)\./', $host)) {
            return true;
        }
    }
    return false;
}

function require_login(): array
{
    if (is_partner_site()) {
        redirect('partner/index.php'); // staff pages never open on the partner address
    }
    $u = current_user();
    if (!$u) {
        redirect('login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? ''));
    }
    ensure_schema();
    housekeeping();
    return $u;
}

/**
 * Run $fn after the page has gone to the browser, so nobody waits for it (phone notifications, backups…).
 * The session is saved first, so the next page (e.g. after a redirect) does not wait for it either.
 */
function after_response(callable $fn): void
{
    register_shutdown_function(function () use ($fn) {
        static $finished = false;
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (!$finished) {
            $finished = true;
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            }
        }
        @ignore_user_abort(true);
        try {
            $fn();
        } catch (Throwable $e) {
            error_log('Looma after response: ' . $e->getMessage());
        }
    });
}

/**
 * Sign-ups that never paid the joining amount are closed after 7 days (spam / fake sign-ups): marked “not approved”,
 * their login switched off. Nothing is deleted — the row stays in Partners. Runs once a day (housekeeping).
 */
function partner_signup_expire(int $days = 7): int
{
    if ((float)setting('partner_join_fee', '1000') <= 0) {
        return 0;
    }
    $ids = q("SELECT p.id FROM partners p WHERE p.approval = 'pending' AND p.created_at < ?
              AND NOT EXISTS (SELECT 1 FROM partner_ledger l WHERE l.partner_id = p.id AND l.kind = 'payment' AND l.status <> 'rejected')",
        [date('Y-m-d H:i:s', strtotime('-' . $days . ' days'))])->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        q("UPDATE partners SET approval = 'rejected', active = 0, signup_note = CONCAT(IFNULL(signup_note, ''), ?), updated_at = ? WHERE id = ?",
            ["\n— closed " . date('Y-m-d') . ': joining amount not paid in ' . $days . ' days', now(), $id]);
        q('UPDATE partner_users SET active = 0 WHERE partner_id = ?', [$id]);
    }
    return count($ids);
}

/**
 * Partner payment screenshots are deleted from the server 30 days after they were sent, to keep space free. A payment
 * still waiting to be checked keeps its screenshot; the 30 days then count from the check. The payment itself stays,
 * with a note. Runs once a day (housekeeping). Returns how many screenshots were removed.
 */
function partner_proof_cleanup(int $days = 30): int
{
    $before = date('Y-m-d H:i:s', strtotime('-' . $days . ' days'));
    $rows = q("SELECT id, proof, note FROM partner_ledger WHERE proof <> '' AND status <> 'pending' AND created_at < ? AND IFNULL(done_at, created_at) < ?",
        [$before, $before])->fetchAll();
    foreach ($rows as $r) {
        q('UPDATE partner_ledger SET proof = ?, note = ? WHERE id = ?',
            ['', mb_substr(trim($r['note'] . ($r['note'] !== '' ? ' · ' : '') . 'screenshot removed after ' . $days . ' days'), 0, 255), $r['id']]);
        if (!q('SELECT 1 FROM partner_ledger WHERE proof = ? LIMIT 1', [$r['proof']])->fetchColumn()) {
            $thumb = preg_replace('/(\.\w+)$/', '_t$1', $r['proof']); // the picture and its small copy
            foreach ([$r['proof'], $thumb] as $f) {
                $path = upload_dir() . '/' . $f;
                if (preg_match('~^\d{4}/\d{2}/[a-f0-9]{24}(_t)?\.\w+$~', $f) && is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }
    return count($rows);
}

/** Once a day: clear photos picked but never saved on an order (2 days+) and old login attempts. */
/**
 * Daily backup (the whole database — staff and partner data — plus all photos, copied to Google Drive when connected):
 * started by any staff or partner page, after the page is sent so nobody waits (a cron job can run it at a fixed time
 * instead). A failed try is repeated at most every 3 hours.
 */
function backup_kick(): void
{
    if (setting('backup_auto', '1') === '1' && setting('backup_last_day', '') !== today() && setting('backup_tried_at', '') < date('Y-m-d H:i:s', strtotime('-3 hours'))) {
        set_setting('backup_tried_at', now());
        after_response(function () {
            try {
                require_once __DIR__ . '/backup.php';
                backup_daily();
            } catch (Throwable $e) {
                error_log('Looma backup: ' . $e->getMessage());
            }
        });
    }
}

function housekeeping(): void
{
    // Orders waiting to ship: tell the production team's phones when the number goes up (after this page is sent).
    $due = fn(string $k, string $h) => setting($k . '_sent', '') !== today() && (int)date('G') >= (int)setting($k . '_hour', $h) && date('w') !== '0';
    if (setting('ship_alert_at', '') <= date('Y-m-d H:i:s', time() - 600) || $due('morning', '9') || $due('evening', '18')) {
        after_response(function () {
            try {
                require_once __DIR__ . '/push.php';
                ship_alert_check();
                morning_summary_check();
                evening_summary_check();
            } catch (Throwable $e) {
                error_log('Looma ship alert: ' . $e->getMessage());
            }
        });
    }
    backup_kick();
    if (setting('housekeeping_day', '') === today()) {
        return;
    }
    set_setting('housekeeping_day', today());
    try {
        require_once __DIR__ . '/orders.php';
        foreach (q('SELECT * FROM temp_uploads WHERE created_at < ?', [date('Y-m-d H:i:s', strtotime('-2 days'))])->fetchAll() as $old) {
            q('DELETE FROM temp_uploads WHERE id = ?', [$old['id']]);
            unlink_if_unused($old['filename']);
        }
        q('DELETE FROM login_attempts WHERE created_at < ?', [date('Y-m-d H:i:s', strtotime('-1 day'))]);
        partner_proof_cleanup(); // partner payment screenshots older than 30 days (space on the server)
        partner_signup_expire(); // sign-ups that did not pay the joining amount in 7 days
    } catch (Throwable $e) {
        error_log('Looma housekeeping: ' . $e->getMessage());
    }
}

/**
 * Apply database updates by itself after new files are uploaded (no need to open install.php):
 * runs once whenever inc/schema.php changes. Adds missing tables and columns only; data is never removed.
 */
function ensure_schema(): void
{
    $file = __DIR__ . '/schema.php';
    $stamp = (string)@filemtime($file) . '-' . (string)@filesize($file);
    if (setting('schema_stamp', '') === $stamp) {
        return;
    }
    try {
        require_once $file;
        $pdo = db();
        foreach (schema_sql() as $sql) {
            $pdo->exec($sql);
        }
        migrate($pdo);
        set_setting('schema_stamp', $stamp);
    } catch (Throwable $e) {
        error_log('Looma schema update failed: ' . $e->getMessage());
    }
}

function is_admin(?array $u = null): bool
{
    $u = $u ?? current_user();
    return $u && $u['role'] === 'admin';
}

function require_admin(): array
{
    $u = require_login();
    if (!is_admin($u)) {
        http_response_code(403);
        exit('Only admins can open this page.');
    }
    return $u;
}

/** Field permission for the current user: 'none', 'view' or 'edit'. */
function perm(string $field, ?array $u = null): string
{
    $u = $u ?? current_user();
    if (!$u) {
        return 'none';
    }
    if (is_admin($u) || !empty($GLOBALS['perm_all'])) { // perm_all: accepting a partner order fills every field
        return 'edit';
    }
    // Fields added later follow the permission of the field they belong with until the admin sets them.
    $inherit = ['customer_name' => 'customer_id', 'print_processed' => 'printed', 'chest_logo' => 'neck_label', 'sleeve_print' => 'front_print',
        'ship_email' => 'ship_phone', 'payment_type' => 'ship_address', 'proof_needed' => 'notes', 'order_date' => 'due_date'];
    if (!isset($u['perms'][$field]) && in_array($field, ['item_price', 'bill'], true)) {
        return cap('billing', $u) ? 'edit' : 'none'; // until the admin sets it: people who make bills
    }
    return $u['perms'][$field] ?? (isset($inherit[$field]) ? ($u['perms'][$inherit[$field]] ?? 'none') : 'none');
}

function can_view(string $field): bool
{
    return perm($field) !== 'none';
}

function can_edit(string $field): bool
{
    return perm($field) === 'edit';
}

/** Action permission: create, delete, dashboard, export. */
function cap(string $name, ?array $u = null): bool
{
    $u = $u ?? current_user();
    if (!$u) {
        return false;
    }
    return is_admin($u) || !empty($u['caps'][$name]);
}

// ---------------------------------------------------------------- csrf

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    start_session();
    $sent = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)$sent)) {
        http_response_code(400);
        exit('Your session expired. Please go back, refresh the page and try again.');
    }
}

// ---------------------------------------------------------------- misc helpers

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function base_url(string $path = ''): string
{
    // Works whether the app sits at the subdomain root or in a sub-folder.
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/');
    $dir = rtrim(dirname($script), '/');
    if (in_array(basename($dir), ['admin', 'partner'], true)) {
        $dir = rtrim(dirname($dir), '/');
    }
    return $dir . '/' . ltrim($path, '/');
}

/** Opened as erp.loomaapparels.com (the home screen with Orders, Tasks and Attendance). */
function is_erp_site(): bool
{
    // Behind a CDN the site name can arrive in another header; the app folder being public_html/erp counts too.
    foreach (['HTTP_X_FORWARDED_HOST', 'HTTP_HOST', 'SERVER_NAME'] as $k) {
        if (str_starts_with(strtolower(trim(explode(',', (string)($_SERVER[$k] ?? ''))[0])), 'erp.')) {
            return true;
        }
    }
    return strtolower(basename(APP_ROOT)) === 'erp' || setting('portal_home', '') === '1';
}

/** The theme picked in the account menu: 'light', 'dark' or 'auto' (follows the device). */
function theme_choice(): string
{
    $t = (string)($_COOKIE['looma_theme'] ?? 'auto');
    return in_array($t, ['light', 'dark'], true) ? $t : 'auto';
}

/** data-theme attribute for <html> (none in Automatic mode). */
function theme_attr(): string
{
    $t = theme_choice();
    return $t === 'auto' ? '' : ' data-theme="' . $t . '"';
}

/** Light / Dark / Automatic buttons (handled in assets/app.js). */
function theme_picker(): string
{
    $out = '';
    foreach (['light' => '☀️ Light', 'dark' => '🌙 Dark', 'auto' => '◐ Auto'] as $k => $l) {
        $out .= '<button type="button" data-theme-set="' . $k . '" aria-pressed="' . (theme_choice() === $k ? 'true' : 'false') . '">' . $l . '</button>';
    }
    return '<div class="theme-pick"><span class="menu-group" style="padding:0">Appearance</span><div class="theme-seg" role="group" aria-label="Appearance">' . $out . '</div></div>';
}

/** Logo icons for the browser tab and "Add to Home screen" (Android & iPhone), and the app manifest. */
function app_icon_tags(): string
{
    return '<link rel="icon" href="' . h(asset('assets/icons/icon-32.png')) . '" sizes="32x32" type="image/png">'
        . '<link rel="icon" href="' . h(asset('assets/icons/icon-192.png')) . '" sizes="192x192" type="image/png">'
        . '<link rel="apple-touch-icon" href="' . h(asset('assets/icons/icon-180.png')) . '">'
        . '<link rel="manifest" href="' . h(base_url('manifest.webmanifest')) . '">'
        . '<meta name="apple-mobile-web-app-title" content="Looma">';
}

/** Asset URL with the file's modified time, so browsers always load the latest version after an update. */
function asset(string $path): string
{
    $file = APP_ROOT . '/' . $path;
    return base_url($path) . '?v=' . (is_file($file) ? filemtime($file) : '1');
}

/**
 * Full address (https://host/path) of a path on this site. Redirects use it: behind the hosting CDN a bare
 * "/partner/index.php" could be turned into an http:// address, which a Home Screen app treats as another site
 * (it then opens the page in a browser window with ✕ and an address bar).
 */
function absolute_url(string $path): string
{
    $host = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? ''))[0]));
    if ($host === '' || !preg_match('/^[a-z0-9.-]+(:\d+)?$/', $host)) {
        return $path; // unknown host: leave it to the browser
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || str_contains(strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')), 'https')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on'
        || str_contains((string)($_SERVER['HTTP_CF_VISITOR'] ?? ''), 'https')
        // a real domain is always served over https; local test servers are not
        || (!preg_match('/^(localhost|127\.|\d+\.\d+\.\d+\.\d+)/', $host) && !preg_match('/:\d+$/', $host)); // a named site without a port (live) is https; local test addresses keep http
    return ($https ? 'https' : 'http') . '://' . $host . $path;
}

function redirect(string $path): void
{
    header('Cache-Control: no-store'); // a CDN must never keep a redirect (it would send everyone to the same page)
    $to = preg_match('~^(https?:)?//~', $path) ? $path : (str_starts_with($path, '/') ? $path : base_url($path));
    header('Location: ' . (str_starts_with($to, '/') && !str_starts_with($to, '//') ? absolute_url($to) : $to));
    exit;
}

function flash(?string $msg = null, string $type = 'ok'): ?array
{
    start_session();
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

/** Small WhatsApp-style chat icon (inline SVG). */
function wa_icon(): string
{
    return '<svg class="wa-ico" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.8 11.9 11.9 0 0 0 4.6 4c1.7.7 2.4.8 3.2.7.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3Z"/></svg>';
}

/** "1 item", "3 items". */
function plural(int $n, string $one, ?string $many = null): string
{
    return $n . ' ' . ($n === 1 ? $one : ($many ?? $one . 's'));
}

function order_no($id): string
{
    return 'LA' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
}

function fmt_date(?string $d, bool $withTime = false): string
{
    if (!$d) {
        return '';
    }
    $t = strtotime($d);
    return $withTime ? date('d M, h:i A', $t) : date('d M Y', $t);
}

function user_names(): array
{
    static $names = null;
    if ($names === null) {
        $names = [];
        foreach (q('SELECT id, name, username FROM users')->fetchAll() as $r) {
            $names[$r['id']] = $r['name'] ?: $r['username'];
        }
    }
    return $names;
}

function user_name($id): string
{
    return $id ? (user_names()[$id] ?? 'Unknown') : '';
}

/** Order stage used for badges and filters. Uses item_count / printed_count when present. */
function order_status(array $o): array
{
    $delayed = !$o['shipped'] && $o['due_date'] && $o['due_date'] < today();
    $n = (int)($o['printable_count'] ?? $o['item_count'] ?? 0);
    $p = (int)($o['printed_count'] ?? 0);
    if ($o['shipped']) {
        $s = ['shipped', 'Shipped'];
    } elseif ($o['packed']) {
        $s = ['packed', 'Packed'];
    } elseif ($o['printed'] && isset($o['printable_count']) && !$n) {
        $s = ['printed', 'Plain · to pack'];
    } elseif ($o['printed']) {
        $s = ['printed', 'Printed'];
    } elseif ($p > 0 && $n > 1) {
        $s = ['printing', "Printing $p/$n"];
    } else {
        $s = ['pending', 'To print'];
    }
    return ['key' => $s[0], 'label' => $s[1], 'delayed' => $delayed];
}

function catalog(bool $forPartners = false): array
{
    $gsms = q('SELECT * FROM gsm_options ORDER BY sort, id')->fetchAll();
    // for partners: only the products ticked “Show to partners” (e.g. Mars Polo is for Looma's own orders only)
    $products = q('SELECT * FROM products WHERE active = 1' . ($forPartners ? ' AND partner = 1' : '') . ' ORDER BY sort, name')->fetchAll();
    $colors = q('SELECT c.* FROM product_colors c JOIN products p ON p.id = c.product_id
                 WHERE c.active = 1 AND p.active = 1 ORDER BY c.sort, c.name')->fetchAll();
    $byProduct = [];
    foreach ($colors as $c) {
        $byProduct[$c['product_id']][] = ['name' => $c['name'], 'hex' => $c['hex']];
    }
    $out = [];
    foreach ($gsms as $g) {
        $list = [];
        foreach ($products as $p) {
            if ((int)$p['gsm_id'] === (int)$g['id']) {
                $list[] = [
                    'name' => $p['name'],
                    'sizes' => array_values(array_filter(array_map('trim', explode(',', (string)$p['sizes'])), 'strlen')),
                    'colors' => $byProduct[$p['id']] ?? [],
                ];
            }
        }
        if ($list) { // a GSM with no product switched on (e.g. 230 GSM now) is not offered
            $out[] = ['gsm' => $g['label'], 'products' => $list];
        }
    }
    return $out;
}

/**
 * GSM number used for matching, with GSMs that count as the same (setting "gsm_same", e.g. "240=250"): "240 GSM" → "250".
 */
function gsm_key(string $gsm): string
{
    $map = [];
    foreach (preg_split('/[,;\s]+/', (string)setting('gsm_same', '240=250')) as $pair) {
        if (preg_match('/^(\d+)=(\d+)$/', $pair, $m)) {
            $map[$m[1]] = $m[2];
        }
    }
    $d = preg_replace('/\D/', '', $gsm);
    return $map[$d] ?? $d;
}

/** Catalog product (with its selling price) for a GSM label + product name, or null. */
function catalog_product(string $gsm, string $product): ?array
{
    if ($product === '') {
        return null;
    }
    return q('SELECT p.* FROM products p JOIN gsm_options g ON g.id = p.gsm_id WHERE g.label = ? AND p.name = ? ORDER BY p.active DESC, p.id LIMIT 1', [$gsm, $product])->fetch() ?: null;
}

/**
 * Selling price per piece set in the catalog for a blank, or null when none is set.
 * $qty = pieces of this product on the bill: the quantity price chart applies (e.g. 10+ → ₹265).
 */
function catalog_price(string $gsm, string $product, float $qty = 1): ?float
{
    $p = catalog_product($gsm, $product);
    return $p && $p['price'] !== null ? tier_price((float)$p['price'], (string)$p['price_tiers'], $qty) : null;
}

/** Quantity price chart "10:265, 25:260" → [[10, 265], [25, 260]] (sorted). */
function parse_tiers(string $tiers): array
{
    $out = [];
    foreach (preg_split('/[,;\n]+/', $tiers) as $part) {
        if (preg_match('/^\s*(\d+)\s*[:=+]\s*(\d+(?:\.\d+)?)\s*$/', $part, $m)) {
            $out[(int)$m[1]] = [(int)$m[1], (float)$m[2]];
        }
    }
    ksort($out);
    return array_values($out);
}

/** Price per piece for a quantity: the base price, or the chart price of the highest "from" quantity reached. */
function tier_price(float $base, string $tiers, float $qty): float
{
    $price = $base;
    foreach (parse_tiers($tiers) as [$from, $p]) {
        if ($qty >= $from) {
            $price = $p;
        }
    }
    return $price;
}

/** DTF printing charges: ['A3' => [1–9 price, 10+ price], …] (More → Order form options). */
function print_prices(): array
{
    $p = json_decode((string)setting('print_prices', ''), true);
    $p = is_array($p) && $p ? $p : ['A2' => [200, 175], 'A3' => [135, 100], 'A4' => [95, 70], 'A5' => [60, 50], 'A6' => [40, 30], 'Logo' => [20, 10], 'Roll' => [240, 240]];
    foreach (array_keys($p) as $k) {
        if (stripos((string)$k, 'neck') === 0) {
            return $p;
        }
    }
    return $p + ['Neck label' => [10, 5]]; // neck label: ₹10 for 1–9 pieces, ₹5 for 10+ (free with an A2/A3/A4 print)
}

/** Neck label price per piece for this many pieces (Order form options → printing prices, row "Neck label"). */
function neck_label_price(float $pieces): float
{
    foreach (print_prices() as $k => [$one, $ten]) {
        if (stripos((string)$k, 'neck') === 0) {
            return (float)($pieces >= 10 ? $ten : $one);
        }
    }
    return $pieces >= 10 ? 5.0 : 10.0;
}

/** How a print is made (asked per print place on the order). */
const PRINT_METHODS = ['dtf' => 'DTF', 'emb' => 'Embroidery', 'puff' => 'Puff print', 'hd' => 'HD / High density', 'screen' => 'Screen print'];

/** Minimum pieces per design (catalog): HD 10, screen print 60. */
const PRINT_MIN_QTY = ['hd' => 10, 'screen' => 60];

/** Embroidery ₹ per 1000 stitches by pieces, "1:7, 10:6, 50:4" (catalog: ₹7 single piece, ₹5–6 for 10+, ₹3.5–4 for 50+). */
function emb_rates(): string
{
    return (string)setting('emb_rates', '1:7, 10:6, 50:4');
}

/** Embroidery price of one piece: stitches × rate per 1000 for this many pieces. */
function emb_price(int $stitches, float $pieces): float
{
    return round($stitches / 1000 * tier_price(0, emb_rates(), max(1, $pieces)), 2);
}

/** Price of one print of a size ("A3 (11×16)" → A3) for this many pieces; null for custom / unknown sizes. */
function print_price(string $size, float $pieces): ?float
{
    $key = strtoupper(trim(strtok(trim($size) . ' ', ' (')));
    foreach (print_prices() as $k => [$one, $ten]) {
        if (strtoupper($k) === $key) {
            return (float)($pieces >= 10 ? $ten : $one);
        }
    }
    return null;
}

function couriers(): array
{
    return array_column(q('SELECT name FROM couriers WHERE active = 1 ORDER BY sort, name')->fetchAll(), 'name');
}
