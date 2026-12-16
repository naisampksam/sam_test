<?php
// A print-on-demand company creates its own partner account; Looma approves it before it can log in.
// To keep the app for real businesses, a sign-up first pays the joining amount (₹1,000, set by Looma): it scans the
// UPI QR, pays, and sends the screenshot. The money goes into their wallet when Looma approves the account.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partners.php';
require __DIR__ . '/../inc/partner_money.php';
require __DIR__ . '/../inc/partner_ui.php';

start_session();
if (current_partner_user()) {
    redirect('partner/index.php');
}
ensure_schema();
$errors = [];
$fee = partner_join_fee();
$jid = (int)($_SESSION['partner_join'] ?? 0); // the sign-up made on this phone (or logged in with, not approved yet)
$jp = $jid ? partner_by_id($jid) : null;
if ($jp && $jp['approval'] !== 'pending') {
    unset($_SESSION['partner_join']);
    $jp = null;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'join_pay' && $jp) {
        if ($e = partner_join_pay((int)$jp['id'], $_FILES['proof'] ?? null, (string)($_POST['ref'] ?? ''))) {
            $errors[] = $e;
        }
    } elseif (!$jp) {
        $newId = null;
        // robot check: a person needs more than a few seconds to fill the form that this browser opened before
        $t = (int)($_SESSION['reg_t'] ?? 0);
        $errors = !$t || time() - $t < 3 ? ['Please check the form and tap Create account again.'] : partner_register($_POST, $newId);
        if (!$errors && $newId) {
            $_SESSION['partner_join'] = $newId;
            $jp = partner_by_id($newId);
        }
    }
}
$step = !$jp ? 'form' : (partner_join_due($jp) ? 'pay' : 'thanks');
if ($step === 'form' && ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SESSION['reg_t']) || $errors)) {
    $_SESSION['reg_t'] = $_SESSION['reg_t'] ?? time(); // when the form was first shown
}
$done = $step !== 'form';
$v = fn($k) => h($done ? '' : (string)($_POST[$k] ?? ''));
partner_head('Create an account');
?>
<div class="pt-login pt-register">
  <a class="pt-back pt-back-top" href="<?= h(base_url('partner/index.php')) ?>">‹ Log in</a>
  <img src="<?= h(asset('assets/icons/icon-192.png')) ?>" alt="" width="64" height="64">
  <h1>Become a partner</h1>
  <p>Order custom T-shirts from <?= h(setting('company_name', 'Looma Apparels')) ?> — for your customers or in bulk.</p>
  <?php if ($step === 'pay'): $upi = partner_upi($jp); $note = partner_upi_note($jp, 'JOIN'); ?>
    <?php if ($errors): ?><div class="pt-note err" role="alert"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>
    <section class="pt-card pt-join">
      <p class="pt-join-ok">✓ Account created for <b><?= h($jp['name']) ?></b></p>
      <h2 class="pt-h2">Last step: pay ₹<?= h(inr_number($fee)) ?></h2>
      <p class="pt-sub">Every new partner starts with ₹<?= h(inr_number($fee)) ?>. It is <b>not a fee</b> — it goes into <b>your wallet</b> and you use it for your orders. Looma checks it and switches your account on.</p>
      <?php if ($upi): ?>
        <p class="pt-dstep"><i class="pt-stepn">1</i> Scan and pay <b>₹<?= h(inr_number($fee)) ?></b></p>
        <input type="hidden" id="ptJoinAmt" value="<?= h((string)$fee) ?>">
        <?php partner_upi_block($upi, '#ptJoinAmt', $fee, $note); ?>
      <?php elseif (partner_qr_file($jp) !== ''): ?>
        <p class="pt-dstep"><i class="pt-stepn">1</i> Scan with GPay, PhonePe, Paytm or any UPI app and pay <b>₹<?= h(inr_number($fee)) ?></b></p>
        <img class="pt-qr" src="<?= h(base_url('partner/qr.php')) ?>" alt="Looma payment QR code" width="240" height="240">
      <?php else: ?>
        <p class="pt-dstep"><i class="pt-stepn">1</i> Get Looma’s payment QR on WhatsApp and pay <b>₹<?= h(inr_number($fee)) ?></b></p>
        <a class="pt-btn filled wide pt-wa" href="<?= h('https://wa.me/' . partner_wa_number() . '?text=' . rawurlencode('Hi Looma, I signed up as a partner (' . $jp['name'] . ', ' . $jp['code'] . '). Please send the QR to pay the joining ₹' . inr_number($fee) . '.')) ?>" target="_blank" rel="noopener">Get the QR on WhatsApp</a>
      <?php endif; ?>
      <p class="pt-dstep"><i class="pt-stepn">2</i> Add the payment screenshot and send it</p>
      <form method="post" enctype="multipart/form-data" class="pt-rform" id="ptJoinForm">
        <?= csrf_field() ?><input type="hidden" name="action" value="join_pay">
        <label class="pt-shot pt-shot-sm" id="ptJoinShot"><input type="file" name="proof" accept="image/jpeg,image/png,image/webp" required>
          <span class="pt-shot-empty"><span class="pt-shot-ico" aria-hidden="true">📸</span><b>Add screenshot</b><small>The “payment successful” screen</small></span>
          <img class="pt-shot-img" alt="Your payment screenshot" hidden><span class="pt-shot-change">Change</span></label>
        <label class="pt-join-ref"><span>UPI reference no. <small>(optional)</small></span><input name="ref" maxlength="100" inputmode="numeric" placeholder="12-digit UTR"></label>
        <button class="pt-btn filled wide">Send to Looma</button>
      </form>
      <p class="pt-hint">Paying later? Log in with your username and password any time — this page opens again.</p>
      <a class="pt-wa-link" href="<?= h('https://wa.me/' . partner_wa_number() . '?text=' . rawurlencode('Hi Looma, I need help with my partner sign-up (' . $jp['name'] . ', ' . $jp['code'] . ').')) ?>" target="_blank" rel="noopener">Need help? WhatsApp Looma</a>
    </section>
    <script>(function () {
      var shot = document.getElementById('ptJoinShot'); if (!shot) return;
      var si = shot.querySelector('input'), im = shot.querySelector('img');
      si.addEventListener('change', function () { var f = si.files[0]; shot.classList.toggle('has', !!f); im.hidden = !f; if (f) im.src = URL.createObjectURL(f); });
    })();</script>
  <?php elseif ($step === 'thanks'): ?>
    <div class="pt-note" role="status"><b>Thanks! Your account is waiting for approval.</b><br><?= $fee > 0 ? 'Looma will check your ₹' . h(inr_number($fee)) . ' payment and switch your account on — the ₹' . h(inr_number($fee)) . ' will be in your wallet.' : 'Looma will check it and contact you.' ?> Then log in with your username and password.</div>
    <a class="pt-btn tinted wide" href="<?= h(base_url('partner/index.php')) ?>">Back to log in</a>
  <?php else: ?>
    <?php if ($errors): ?><div class="pt-note err" role="alert"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <h2 class="pt-h2">Your business</h2>
      <section class="pt-card pt-fields">
        <label><span>Brand / company name</span><input name="company" value="<?= $v('company') ?>" required autocomplete="organization"></label>
        <label><span>GSTIN</span><input name="gstin" value="<?= $v('gstin') ?>" maxlength="15" placeholder="Optional" autocapitalize="characters"></label>
        <label class="tall"><span>Return address</span><textarea name="address" rows="2" placeholder="Where returned parcels should go"><?= $v('address') ?></textarea></label>
        <label><span>Pincode</span><input name="pincode" value="<?= $v('pincode') ?>" inputmode="numeric" maxlength="6"></label>
        <label class="tall"><span>About your business</span><textarea name="about" rows="2" placeholder="Where you sell (Shopify, Instagram…), orders a month"><?= $v('about') ?></textarea></label>
      </section>
      <h2 class="pt-h2">You</h2>
      <section class="pt-card pt-fields">
        <label><span>Your name</span><input name="name" value="<?= $v('name') ?>" required autocomplete="name"></label>
        <label><span>Mobile number</span><input name="phone" value="<?= $v('phone') ?>" required inputmode="tel" autocomplete="tel"></label>
        <label><span>Email</span><input name="email" type="email" value="<?= $v('email') ?>" required autocomplete="email"></label>
      </section>
      <h2 class="pt-h2">Login</h2>
      <section class="pt-card pt-fields">
        <label><span>Username</span><input name="username" value="<?= $v('username') ?>" required autocapitalize="none" autocomplete="username" placeholder="letters and numbers"></label>
        <label><span>Password</span><input name="password" type="password" required autocomplete="new-password" placeholder="8+ letters and numbers"></label>
        <label><span>Password again</span><input name="password2" type="password" required autocomplete="new-password"></label>
      </section>
      <div class="pt-hp" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
      <label class="pt-terms"><input type="checkbox" name="terms" value="1" required<?= !$done && !empty($_POST['terms']) ? ' checked' : '' ?>>
        <span>I have read and agree to the <a href="<?= h(base_url('partner/terms.php')) ?>" target="_blank" rel="noopener">Terms &amp; Conditions</a> — including: no copyrighted logos, brand names or offensive prints.</span></label>
      <?php if ($fee > 0): ?><p class="pt-hint">Next you pay ₹<?= h(inr_number($fee)) ?> by UPI to switch your account on. It goes into your wallet for your orders.</p><?php endif; ?>
      <button class="pt-btn filled wide pt-reg-btn">Create account</button>
      <p class="pt-sub">Already have an account? <a href="<?= h(base_url('partner/index.php')) ?>">Log in</a></p>
    </form>
  <?php endif; ?>
</div>
<?php partner_foot(); ?>
