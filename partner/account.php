<?php
// Partner: My account — change own password, the return address + brand printed on shipping slips, team logins.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partners.php';
require __DIR__ . '/../inc/partner_ui.php';

$pu = require_partner();
$p = $pu['partner'];
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = (string)($_POST['action'] ?? '');
    if ($act === 'password') {
        $new = (string)($_POST['new'] ?? '');
        if (!password_verify((string)($_POST['current'] ?? ''), (string)$pu['password_hash'])) {
            $errors[] = 'Your current password is not right.';
        } elseif ($new !== (string)($_POST['again'] ?? '')) {
            $errors[] = 'The two new passwords are not the same.';
        } else {
            $errors = save_partner_user((int)$p['id'], (int)$pu['id'], ['name' => $pu['name'], 'password' => $new, 'active' => 1]);
            if (!$errors) {
                // stay logged in on this phone; other devices are logged out
                $_SESSION['psv'] = (int)$pu['session_version'] + 1;
                flash('✓ Password changed. Other phones and computers are logged out.');
                redirect('partner/account.php');
            }
        }
    } elseif ($act === 'return') {
        $pin = preg_replace('/\D/', '', (string)($_POST['ret_pincode'] ?? ''));
        if ($pin !== '' && strlen($pin) !== 6) {
            $errors[] = 'Pincode: 6 digits.';
        } else {
            update_row('partners', (int)$p['id'], [
                'slip_brand' => mb_substr(trim((string)($_POST['slip_brand'] ?? '')), 0, 150),
                'ret_phone' => mb_substr(trim((string)($_POST['ret_phone'] ?? '')), 0, 40),
                'ret_address' => mb_substr(trim((string)($_POST['ret_address'] ?? '')), 0, 1000),
                'ret_pincode' => $pin,
                'updated_at' => now(),
            ]);
            flash('✓ Return address saved. New shipping slips use it.');
            redirect('partner/account.php');
        }
    } elseif ($act === 'add_user') {
        $errors = save_partner_user((int)$p['id'], null, $_POST);
        if (!$errors) {
            flash('✓ Login added. Share the username and password with your team member.');
            redirect('partner/account.php#team');
        }
    } elseif ($act === 'toggle_user') {
        $uid = (int)($_POST['uid'] ?? 0);
        $u = q('SELECT * FROM partner_users WHERE id = ? AND partner_id = ?', [$uid, $p['id']])->fetch();
        if (!$u || $uid === (int)$pu['id']) {
            $errors[] = 'You can’t switch off your own login.';
        } else {
            $errors = save_partner_user((int)$p['id'], $uid, ['name' => $u['name'], 'active' => $u['active'] ? 0 : 1]);
            if (!$errors) {
                flash($u['active'] ? '✓ ' . $u['username'] . ' can no longer log in.' : '✓ ' . $u['username'] . ' can log in again.');
                redirect('partner/account.php#team');
            }
        }
    }
}
$p = partner_by_id((int)$p['id']);
$team = partner_users((int)$p['id']);
$v = fn(string $k) => h((string)($_POST[$k] ?? $p[$k] ?? ''));

partner_head('My account', '', $pu);
?>
<a class="pt-back" href="<?= h(base_url('partner/index.php')) ?>">‹ Home</a>
<h1 class="pt-title">My account</h1>
<?php foreach ($errors as $e): ?><div class="pt-note err" role="alert"><?= h($e) ?></div><?php endforeach; ?>

<div class="pt-cols"><div class="pt-col">
<h2 class="pt-h2" id="return">Return address on labels</h2>
<form method="post" class="pt-form-block"><?= csrf_field() ?><input type="hidden" name="action" value="return">
  <p class="pt-sub">Printed as the sender on every shipping slip. Returned parcels come back here.</p>
  <div class="pt-fields">
    <label><span>Brand name on the label</span><input name="slip_brand" maxlength="150" value="<?= $v('slip_brand') ?>" placeholder="<?= h($p['name']) ?>"></label>
    <label><span>Phone</span><input name="ret_phone" inputmode="tel" maxlength="40" value="<?= $v('ret_phone') ?>"></label>
    <label><span>Address</span><textarea name="ret_address" rows="3"><?= $v('ret_address') ?></textarea></label>
    <label><span>Pincode</span><input name="ret_pincode" inputmode="numeric" maxlength="6" value="<?= $v('ret_pincode') ?>"></label>
  </div>
  <button class="pt-btn filled wide">Save address</button>
</form>

<h2 class="pt-h2" id="password">Change password</h2>
<form method="post" class="pt-form-block" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="password">
  <div class="pt-fields">
    <label><span>Current password</span><input type="password" name="current" required autocomplete="current-password"></label>
    <label><span>New password</span><input type="password" name="new" required minlength="8" autocomplete="new-password"></label>
    <label><span>New password again</span><input type="password" name="again" required minlength="8" autocomplete="new-password"></label>
  </div>
  <p class="pt-sub">At least 8 characters with letters and numbers.</p>
  <button class="pt-btn tinted wide">Change password</button>
</form>
</div><div class="pt-col">
<h2 class="pt-h2" id="team">Team logins</h2>
<p class="pt-sub">Give each person their own login. They see and send orders for <?= h($p['name']) ?>.</p>
<ul class="pt-team">
<?php foreach ($team as $u): ?>
  <li class="<?= $u['active'] ? '' : 'off' ?>"><span><b><?= h($u['name'] ?: $u['username']) ?></b><small>@<?= h($u['username']) ?><?= (int)$u['id'] === (int)$pu['id'] ? ' · you' : '' ?><?= $u['active'] ? '' : ' · switched off' ?><?= $u['last_login'] ? ' · last in ' . h(fmt_date($u['last_login'])) : '' ?></small></span>
    <?php if ((int)$u['id'] !== (int)$pu['id']): ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_user"><input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
      <button class="pt-btn plain"><?= $u['active'] ? 'Switch off' : 'Switch on' ?></button></form>
    <?php endif; ?></li>
<?php endforeach; ?>
</ul>
<details class="pt-card pt-addteam"<?= ($_POST['action'] ?? '') === 'add_user' ? ' open' : '' ?>><summary>＋ Add a login</summary>
<form method="post" class="pt-form-block" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="add_user">
  <div class="pt-fields">
    <label><span>Name</span><input name="name" maxlength="120" required value="<?= h((string)(($_POST['action'] ?? '') === 'add_user' ? ($_POST['name'] ?? '') : '')) ?>"></label>
    <label><span>Username</span><input name="username" maxlength="60" required autocapitalize="none" value="<?= h((string)(($_POST['action'] ?? '') === 'add_user' ? ($_POST['username'] ?? '') : '')) ?>"></label>
    <label><span>Password</span><input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
  </div>
  <button class="pt-btn filled wide">Add login</button>
</form></details>
</div></div>
<?php partner_foot();
