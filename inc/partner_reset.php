<?php
// Partner portal "Forgot password?" — safe without e-mail or SMS:
//  1. On their phone the partner types their username + the mobile number registered with Looma. Only an approved,
//     switched-on partner and login can ask. Wrong details count as wrong login attempts (10 in 15 min → wait).
//  2. Looma staff see the request on Partners, call the REGISTERED mobile to make sure the partner asked, then approve.
//  3. Only the phone that asked (a secret kept in that browser; only its hash is stored) can then set a new password,
//     within 24 hours. The new password logs the login out everywhere.

const PRESET_COOKIE = 'LOOMAPR';
const PRESET_WAIT_HOURS = 48;   // a request staff have not answered goes stale
const PRESET_SET_HOURS = 24;    // time to set the new password after approval

/** Last 10 digits of a phone number (so +91 98460 12345 and 9846012345 match). */
function preset_phone(string $s): string
{
    return substr(preg_replace('/\D/', '', $s), -10);
}

function preset_cookie_set(string $v, int $until): void
{
    setcookie(PRESET_COOKIE, $v, [
        'expires' => $until, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    if ($v === '') {
        unset($_COOKIE[PRESET_COOKIE]);
    } else {
        $_COOKIE[PRESET_COOKIE] = $v;
    }
}

/** Stale requests close by themselves. */
function preset_expire(): void
{
    q("UPDATE partner_resets SET status = 'expired' WHERE status = 'pending' AND created_at < ?", [date('Y-m-d H:i:s', time() - PRESET_WAIT_HOURS * 3600)]);
    q("UPDATE partner_resets SET status = 'expired' WHERE status = 'approved' AND expires_at < ?", [now()]);
}

/**
 * The partner asks to reset. Returns an error for the form, or null when the request was made (this phone now
 * holds the secret).
 */
function partner_reset_request(string $username, string $phone): ?string
{
    $ip = client_ip();
    q('DELETE FROM login_attempts WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 900)]);
    if ((int)q('SELECT COUNT(*) FROM login_attempts WHERE ip = ?', [$ip])->fetchColumn() >= 10) {
        return 'Too many wrong attempts. Please wait 15 minutes.';
    }
    if ((int)q('SELECT COUNT(*) FROM partner_resets WHERE ip = ? AND created_at > ?', [$ip, date('Y-m-d H:i:s', time() - 3600)])->fetchColumn() >= 5) {
        return 'Too many requests from this network. Please try again in an hour.';
    }
    $username = strtolower(trim($username));
    $digits = preset_phone($phone);
    $u = $username === '' || strlen($digits) < 10 ? null : q("SELECT u.id, u.partner_id, p.phone FROM partner_users u JOIN partners p ON p.id = u.partner_id
        WHERE u.username = ? AND u.active = 1 AND p.active = 1 AND IFNULL(p.approval, 'approved') = 'approved'", [$username])->fetch();
    if (!$u || preset_phone((string)$u['phone']) !== $digits) {
        q('INSERT INTO login_attempts (ip, created_at) VALUES (?, ?)', [$ip, now()]);
        return 'The username and mobile number do not match an approved account. Use the mobile number you gave Looma when you joined.';
    }
    preset_expire();
    if ((int)q('SELECT COUNT(*) FROM partner_resets WHERE partner_user_id = ? AND created_at > ?', [$u['id'], date('Y-m-d H:i:s', time() - 86400)])->fetchColumn() >= 3) {
        return 'This login already asked 3 times today. Please call Looma.';
    }
    // a new request replaces older open ones for the same login (only one can be approved)
    q("UPDATE partner_resets SET status = 'replaced' WHERE partner_user_id = ? AND status IN ('pending', 'approved')", [$u['id']]);
    $token = bin2hex(random_bytes(32));
    q('INSERT INTO partner_resets (partner_user_id, partner_id, token_hash, ip, device, created_at) VALUES (?, ?, ?, ?, ?, ?)',
        [$u['id'], $u['partner_id'], hash('sha256', $token), $ip, mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), now()]);
    preset_cookie_set($token, time() + (PRESET_WAIT_HOURS + PRESET_SET_HOURS) * 3600);
    return null;
}

/** The request made on this phone (from its secret), with the login name — or null. */
function partner_reset_mine(): ?array
{
    $token = (string)($_COOKIE[PRESET_COOKIE] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    preset_expire();
    $r = q('SELECT r.*, u.username FROM partner_resets r JOIN partner_users u ON u.id = r.partner_user_id WHERE r.token_hash = ?', [hash('sha256', $token)])->fetch();
    return $r ?: null;
}

/** The partner sets the new password on the phone that asked, after staff approved. Returns errors. */
function partner_reset_finish(array $r, string $new, string $again): array
{
    if ($r['status'] !== 'approved' || $r['used_at'] !== null || (string)$r['expires_at'] < now()) {
        return ['This reset is not open. Please ask again.'];
    }
    $u = q("SELECT u.* FROM partner_users u JOIN partners p ON p.id = u.partner_id WHERE u.id = ? AND u.active = 1 AND p.active = 1
        AND IFNULL(p.approval, 'approved') = 'approved'", [$r['partner_user_id']])->fetch();
    if (!$u) {
        return ['This login is switched off. Please contact Looma.'];
    }
    if ($new !== $again) {
        return ['The two new passwords are not the same.'];
    }
    if (password_verify($new, (string)$u['password_hash'])) {
        return ['Choose a new password — not the old one.'];
    }
    // the same checks as everywhere; a new password also logs the login out on every phone and unlocks it
    $errors = save_partner_user((int)$u['partner_id'], (int)$u['id'], ['name' => $u['name'], 'password' => $new, 'active' => 1]);
    if ($errors) {
        return $errors;
    }
    // claim it once (two taps at the same time can't both use it)
    q("UPDATE partner_resets SET status = 'used', used_at = ? WHERE id = ? AND status = 'approved'", [now(), $r['id']]);
    preset_cookie_set('', time() - 3600);
    return [];
}

/** Requests waiting for staff, oldest first, with the partner and login. */
function partner_resets_waiting(): array
{
    try {
        preset_expire();
        return q("SELECT r.*, u.username, u.name AS user_name, p.name AS partner_name, p.phone, p.id AS pid
            FROM partner_resets r JOIN partner_users u ON u.id = r.partner_user_id JOIN partners p ON p.id = r.partner_id
            WHERE r.status = 'pending' ORDER BY r.id")->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/** Staff approve or refuse a request. Returns an error or null. */
function partner_reset_decide(int $id, bool $ok): ?string
{
    preset_expire();
    $r = q("SELECT * FROM partner_resets WHERE id = ?", [$id])->fetch();
    if (!$r || $r['status'] !== 'pending') {
        return 'This request is no longer waiting (answered, replaced by a newer one, or more than ' . PRESET_WAIT_HOURS . ' hours old).';
    }
    $n = q("UPDATE partner_resets SET status = ?, decided_by = ?, decided_at = ?, expires_at = ? WHERE id = ? AND status = 'pending'",
        [$ok ? 'approved' : 'refused', current_user()['id'] ?? null, now(), $ok ? date('Y-m-d H:i:s', time() + PRESET_SET_HOURS * 3600) : null, $id])->rowCount();
    return $n ? null : 'This request was already answered.';
}

/** The last few resets of a partner (for the Logins tab). */
function partner_reset_history(int $partnerId): array
{
    try {
        return q("SELECT r.*, u.username, s.name AS staff FROM partner_resets r JOIN partner_users u ON u.id = r.partner_user_id
            LEFT JOIN users s ON s.id = r.decided_by WHERE r.partner_id = ? ORDER BY r.id DESC LIMIT 5", [$partnerId])->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/** A short name for the phone/computer that asked ("Chrome on Android"). */
function preset_device(string $ua): string
{
    $os = preg_match('/Android/i', $ua) ? 'Android' : (preg_match('/iPhone|iPad/i', $ua) ? 'iPhone' : (preg_match('/Windows/i', $ua) ? 'Windows' : (preg_match('/Mac OS/i', $ua) ? 'Mac' : (preg_match('/Linux/i', $ua) ? 'Linux' : ''))));
    $br = preg_match('/Edg\//', $ua) ? 'Edge' : (preg_match('/SamsungBrowser/', $ua) ? 'Samsung Internet' : (preg_match('/Chrome\//', $ua) ? 'Chrome' : (preg_match('/Firefox\//', $ua) ? 'Firefox' : (preg_match('/Safari\//', $ua) ? 'Safari' : ''))));
    return trim($br . ($br && $os ? ' on ' : '') . $os) ?: 'Unknown device';
}
