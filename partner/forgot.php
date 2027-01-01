<?php
// Partner portal: "Forgot password?" — ask on this phone, Looma checks it is really you and approves, then set a new
// password here (see inc/partner_reset.php for why this is safe).
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partners.php';
require __DIR__ . '/../inc/partner_reset.php';
require __DIR__ . '/../inc/partner_ui.php';

start_session();
if (current_partner_user()) {
    redirect('partner/account.php#password'); // logged in: change it there
}
ensure_schema();
$error = '';
$errors = [];
$mine = partner_reset_mine();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = (string)($_POST['action'] ?? '');
    if ($act === 'ask') {
        $error = partner_reset_request((string)($_POST['username'] ?? ''), (string)($_POST['phone'] ?? '')) ?? '';
        if ($error === '') {
            redirect('partner/forgot.php');
        }
    } elseif ($act === 'set' && $mine) {
        $errors = partner_reset_finish($mine, (string)($_POST['new'] ?? ''), (string)($_POST['again'] ?? ''));
        if (!$errors) {
            flash('✓ Password changed. Log in with your new password.');
            redirect('partner/index.php');
        }
    } elseif ($act === 'again') { // start over on this phone
        preset_cookie_set('', time() - 3600);
        redirect('partner/forgot.php');
    }
    $mine = partner_reset_mine();
}
$wa = preg_replace('/\D/', '', (string)setting('partner_whatsapp', ''));
$show = $mine && in_array($mine['status'], ['pending', 'approved', 'refused'], true) ? $mine['status'] : ($mine ? 'closed' : 'ask');
partner_head('Forgot password');
?>
<div class="pt-login pt-forgot">
  <img class="pt-login-logo" src="<?= h(asset('assets/icons/icon-192.png')) ?>" alt="" width="72" height="72">
  <h1>Forgot password</h1>
  <?php if ($show === 'ask'): ?>
    <p>Type your username and the mobile number you gave Looma. Looma will call that number to check it is you.</p>
    <?php if ($error): ?><p class="pt-note err" role="alert"><?= h($error) ?></p><?php endif; ?>
    <form method="post" class="pt-login-form">
      <?= csrf_field() ?><input type="hidden" name="action" value="ask">
      <div class="pt-login-fields">
        <label><span>Username</span><input name="username" required autocapitalize="none" autocorrect="off" autocomplete="username" value="<?= h($_POST['username'] ?? '') ?>"></label>
        <label><span>Registered mobile</span><input name="phone" required inputmode="tel" autocomplete="tel" placeholder="10-digit mobile" value="<?= h($_POST['phone'] ?? '') ?>"></label>
      </div>
      <button class="pt-btn filled wide">Ask Looma to reset</button>
    </form>
    <p class="pt-hint">Only for accounts Looma has approved. Keep using this phone — the new password can be set only on the phone that asked.</p>
  <?php elseif ($show === 'pending'): ?>
    <div class="pt-note warn" role="status"><b>⏳ Request sent for <?= h($mine['username']) ?>.</b><br>Looma will call your registered mobile to check it was you, then approve it. Come back to this page on this phone — it opens the new-password form once approved.</div>
    <a class="pt-btn tinted wide" href="<?= h(base_url('partner/forgot.php')) ?>">Check again</a>
  <?php elseif ($show === 'approved'): ?>
    <div class="pt-note" role="status"><b>✓ Approved.</b> Set a new password for <b><?= h($mine['username']) ?></b> within <?= PRESET_SET_HOURS ?> hours.</div>
    <?php foreach ($errors as $e): ?><p class="pt-note err" role="alert"><?= h($e) ?></p><?php endforeach; ?>
    <form method="post" class="pt-login-form" autocomplete="off">
      <?= csrf_field() ?><input type="hidden" name="action" value="set">
      <input type="text" name="username" value="<?= h($mine['username']) ?>" autocomplete="username" hidden>
      <div class="pt-login-fields">
        <label><span>New password</span><input type="password" name="new" required minlength="8" autocomplete="new-password" placeholder="8+ letters and numbers"></label>
        <label><span>New password again</span><input type="password" name="again" required minlength="8" autocomplete="new-password"></label>
      </div>
      <button class="pt-btn filled wide">Save new password</button>
    </form>
    <p class="pt-hint">Saving logs your account out on every phone. Log in again with the new password.</p>
  <?php else: ?>
    <div class="pt-note err" role="status"><?= $show === 'refused' ? '<b>Looma did not approve this request.</b> If you asked, please call Looma.' : 'This request is closed (too old, already used, or a newer one was made).' ?></div>
    <form method="post"><?= csrf_field() ?><button class="pt-btn tinted wide" name="action" value="again">Ask again</button></form>
  <?php endif; ?>
  <?php if ($wa !== ''): ?><p class="pt-sub">Need help? <a href="https://wa.me/<?= h($wa) ?>" target="_blank" rel="noopener">WhatsApp Looma</a></p><?php endif; ?>
  <p class="pt-sub"><a href="<?= h(base_url('partner/index.php')) ?>">‹ Back to log in</a></p>
</div>
<?php partner_foot(); ?>
