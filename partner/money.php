<?php
// Partner: money with Looma — balance, what is due, "I paid" (amount + payment screenshot), payout of COD money,
// statement. (GST invoices are sent by Looma separately, not shown here.)
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partner_money.php';
require __DIR__ . '/../inc/partner_ui.php';

$pu = require_partner();
$p = $pu['partner'];
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'pay') {
        // Paying for an order: at least what the order still needs.
        $pf = (int)($_POST['po'] ?? 0) ? partner_order((int)$_POST['po'], (int)$p['id']) : null;
        $minPay = 0.0;
        if ($pf && $pf['status'] === 'new') {
            [, $qq] = partner_quote($p, $pf['items'], (string)$pf['payment_type'], partner_dest($pf));
            $minPay = max(0, round((float)$qq['total'] - (partner_account($p)['balance'] - partner_held($p, (int)$pf['id'])['amount']), 2));
        }
        $paidAmt = (float)str_replace([',', '₹', ' '], '', (string)($_POST['amount'] ?? ''));
        $err = $minPay > 0 && $paidAmt < $minPay - 0.004 ? 'Order ' . $pf['ref'] . ' needs at least ₹' . inr_number($minPay, 2) . '.' : partner_payment_send($pu, $_POST, $_FILES['proof'] ?? null, (int)($_POST['po'] ?? 0) ?: null);
        if (!$err) {
            flash('✓ Payment sent to Looma. It is added to your wallet once Looma checks it' . ($pf ? ' — then ' . $pf['ref'] . ' goes ahead by itself.' : '.'));
            redirect($pf && ($_POST['back'] ?? '') === 'order' ? 'partner/order.php?id=' . (int)$pf['id'] : 'partner/money.php');
        }
        $errors[] = $err;
    } elseif (($_POST['action'] ?? '') === 'payout') {
        $err = partner_payout_request($pu, (float)str_replace([',', '₹', ' '], '', (string)($_POST['amount'] ?? '')));
        if (!$err) {
            flash('✓ Payout asked. Looma transfers it to your bank account and it shows in your statement.');
            redirect('partner/money.php?v=payout');
        }
        $errors[] = $err;
    } elseif (($_POST['action'] ?? '') === 'cod_use') {
        // each time they choose: to their bank account (details saved the first time) or into their wallet
        $amt = (float)str_replace([',', '₹', ' '], '', (string)($_POST['amount'] ?? ''));
        if (($_POST['to'] ?? '') === 'wallet') {
            $err = partner_cod_to_wallet($pu, $amt);
            $okMsg = '✓ ₹' . inr_number($amt, 2) . ' moved to your wallet — it pays for your next orders.';
        } elseif (($_POST['to'] ?? '') === 'bank') {
            $err = partner_bank(partner_by_id((int)$p['id'])) ? null : partner_bank_save($pu, $_POST);
            $err = $err ?? partner_payout_request($pu, $amt);
            $okMsg = '✓ Payout of ₹' . inr_number($amt, 2) . ' asked. Looma transfers it to your bank account.';
        } else {
            $err = 'Choose where the money goes: your bank account or your wallet.';
        }
        if (!$err) {
            flash($okMsg);
            redirect('partner/money.php?v=payout');
        }
        $errors[] = $err;
    } elseif (($_POST['action'] ?? '') === 'to_wallet') {
        $err = partner_cod_to_wallet($pu, (float)str_replace([',', '₹', ' '], '', (string)($_POST['amount'] ?? '')));
        if (!$err) {
            flash('✓ COD money moved to your wallet — it pays for your next orders.');
            redirect('partner/money.php?v=payout');
        }
        $errors[] = $err;
    } elseif (($_POST['action'] ?? '') === 'bank') {
        $err = partner_bank_save($pu, $_POST);
        if (!$err) {
            flash('✓ Bank account saved. Your COD payouts go here.');
            redirect('partner/money.php?v=payout');
        }
        $errors[] = $err;
    }
}
// Recharge on the Money page; Get COD money and Statement each on their own page (money.php?v=…)
$view = in_array($_GET['v'] ?? '', ['payout', 'statement'], true) ? $_GET['v'] : 'recharge';
if ($view === 'recharge' && in_array($_POST['action'] ?? '', ['payout', 'to_wallet', 'bank', 'cod_use'], true)) {
    $view = 'payout';
}
$a = partner_account($p);
$rows = partner_statement((int)$p['id'], 100);
$forPo = (int)($_GET['po'] ?? 0);
$poFor = $forPo ? partner_order($forPo, (int)$p['id']) : null;
$suggest = '';
$minPay = 0.0;
if ($poFor) {
    [, $qt] = partner_quote($p, $poFor['items'], (string)$poFor['payment_type'], partner_dest($poFor));
    $minPay = $poFor['status'] === 'new' ? max(0, round((float)$qt['total'] - ($a['balance'] - partner_held($p, (int)$poFor['id'])['amount']), 2)) : 0.0;
    $suggest = (string)$minPay;
} elseif ($a['due'] > 0) {
    $suggest = (string)$a['due'];
}
// Wallet / pay in advance: rounded up to the next ₹100 (540 → 600); a link may bring the amount chosen in the pop-up.
if (partner_prepays($p) && $suggest !== '') {
    $suggest = (string)partner_round_up((float)$suggest);
}
if (isset($_GET['amount']) && is_numeric($_GET['amount']) && (float)$_GET['amount'] >= $minPay) {
    $suggest = (string)round((float)$_GET['amount'], 2);
}
$upi = partner_upi($p);
$hasQr = $upi || partner_qr_file($p) !== '';
// Orders that wait for money (wallet / pay in advance): what each still needs.
$waiting = [];
if (partner_prepays($p)) {
    // the wallet pays the orders in turn; money owed to Looma comes first
    $bal = $a['balance'];
    $sum = 0.0;
    foreach (q("SELECT id FROM partner_orders WHERE partner_id = ? AND status = 'new' ORDER BY id", [$p['id']])->fetchAll(PDO::FETCH_COLUMN) as $wid) {
        $wo = partner_order((int)$wid, (int)$p['id']);
        [, $wq] = partner_quote($p, $wo['items'], (string)$wo['payment_type'], partner_dest($wo));
        $need = round(min((float)$wq['total'], max(0, (float)$wq['total'] - $bal)), 2);
        $bal -= (float)$wq['total'];
        $sum += (float)$wq['total'];
        if ($need > 0.004) {
            $waiting[] = ['id' => (int)$wid, 'ref' => $wo['ref'], 'name' => $wo['ship_name'], 'total' => (float)$wq['total'], 'need' => $need];
        }
    }
    $allNeed = max(0, round($sum - $a['balance'], 2));
    if (!$poFor && !isset($_GET['amount']) && $waiting) {
        $suggest = (string)partner_round_up($allNeed);
    }
}
$vTitle = ['recharge' => 'Money', 'payout' => 'Get COD money', 'statement' => 'Statement'][$view];
partner_head($vTitle, 'money', $pu);
?>
<?php if ($view === 'recharge'): ?><a class="pt-back" href="<?= h(base_url('partner/index.php')) ?>">‹ Home</a>
<?php else: ?><a class="pt-back" href="<?= h(base_url('partner/money.php')) ?>">‹ Money</a><?php endif; ?>
<h1 class="pt-title"><?= h($vTitle) ?></h1>
<?php if ($errors): ?><div class="pt-note err" role="alert"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>

<?php $showBal = partner_prepays($p) ? $a['free'] : $a['balance']; ?>
<section class="pt-card pt-balance <?= $showBal < 0 ? 'neg' : '' ?>">
  <small><?= partner_prepays($p) ? ($showBal < 0 ? ($a['balance'] < 0 ? 'You owe Looma (with waiting orders)' : 'Short for your waiting orders') : 'Wallet balance — free to use') : ($a['balance'] < 0 ? 'You owe Looma' : 'Your money with Looma') ?></small>
  <b><?= $showBal < 0 ? '−' : '' ?>₹<?= h(inr_number(abs($showBal), 2)) ?></b>
  <?php if ($a['held_n']): ?><span class="pt-sub pt-held">🔒 ₹<?= h(inr_number($a['held'], 2)) ?> held for <?= $a['held_n'] ?> order<?= $a['held_n'] === 1 ? '' : 's' ?> waiting for Looma<?= partner_prepays($p) ? ' (in wallet ₹' . h(inr_number($a['balance'], 2)) . ')' : '' ?>. If Looma doesn’t accept an order, its money is free again.</span><?php endif; ?>
  <span class="pt-sub"><?= h(PARTNER_PAY_MODES[$p['pay_mode']] ?? '') ?><?php if ($p['pay_mode'] === 'credit'): ?> · limit ₹<?= h(inr_number((float)$p['credit_limit'])) ?>, pay within <?= (int)$p['credit_days'] ?> days<?php endif; ?></span>
  <?php if ($a['overdue']): ?><span class="pt-note err">Payment overdue since <?= h(fmt_date($a['due_by'])) ?> — new orders wait until it is paid.</span>
  <?php elseif ($a['due'] > 0 && $a['due_by']): ?><span class="pt-sub">Pay by <b><?= h(fmt_date($a['due_by'])) ?></b></span><?php endif; ?>
  <?php if ($a['pending_in'] > 0): ?><span class="pt-sub">⏳ ₹<?= h(inr_number($a['pending_in'], 2)) ?> you paid is waiting for Looma to confirm.</span><?php endif; ?>
</section>

<?php if ($view === 'recharge'): ?>
<nav class="pt-acts" aria-label="What you can do">
  <a href="<?= h(base_url('partner/money.php')) ?>#recharge"><span aria-hidden="true">👛</span><b><?= partner_prepays($p) ? 'Recharge wallet' : 'Pay Looma' ?></b><small>Scan the QR, send the screenshot</small></a>
  <a href="<?= h(base_url('partner/money.php?v=payout')) ?>"><span aria-hidden="true">💸</span><b>Get COD money</b><small><?= $a['cod_available'] > 0 ? '₹' . h(inr_number($a['cod_available'], 2)) . ' ready' : 'Nothing to pay out yet' ?></small></a>
  <a href="<?= h(base_url('partner/money.php?v=statement')) ?>"><span aria-hidden="true">🧾</span><b>Statement</b><small>Every order and payment</small></a>
  <a href="<?= h(base_url('partner/excel.php')) ?>"><span aria-hidden="true">⬇️</span><b>Excel</b><small>Download your orders</small></a>
</nav>
<?php endif; ?>

<div class="pt-mpanels"><section class="pt-mpanel" data-panel="recharge"<?= $view !== 'recharge' ? ' hidden' : '' ?>>
<?php if ($waiting && !$poFor): ?>
<h2 class="pt-h2">Waiting for your recharge</h2>
<section class="pt-card pt-list">
  <?php foreach ($waiting as $w): ?>
    <a class="pt-row" href="<?= h(base_url('partner/money.php?po=' . $w['id'])) ?>#recharge"><span class="pt-row-main"><b><?= h($w['ref']) ?></b><small><?= h($w['name']) ?> · order ₹<?= h(inr_number($w['total'], 2)) ?></small></span>
      <span class="pt-row-end"><b class="pt-need">needs ₹<?= h(inr_number($w['need'], 2)) ?></b><small>Pay ›</small></span></a>
  <?php endforeach; ?>
</section>
<p class="pt-hint">Recharge once for all of them: ₹<?= h(inr_number(partner_round_up($allNeed))) ?> is filled in below<?= $a['balance'] < 0 ? ' (with the ₹' . h(inr_number(-$a['balance'], 2)) . ' you owe Looma)' : '' ?>.</p>
<?php endif; ?>

<h2 class="pt-h2" id="recharge"><?= $poFor ? 'Pay for ' . h($poFor['ref']) : (partner_prepays($p) ? 'Recharge your wallet' : 'Pay Looma') ?></h2>
<form method="post" enctype="multipart/form-data" class="pt-form-block pt-stepform" id="ptPayForm">
  <?= csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="po" value="<?= $poFor ? (int)$poFor['id'] : '' ?>">
  <ol class="pt-stepper">
    <li><span class="pt-stepn">1</span><div class="pt-stepb"><b>How much?</b>
      <label class="pt-amount"><span class="pt-vh">Amount ₹</span><input name="amount" type="number" step="1" inputmode="decimal" required value="<?= h($_POST['amount'] ?? $suggest) ?>" placeholder="₹ amount"<?= $minPay > 0 ? ' min="' . h((string)$minPay) . '"' : ' min="1"' ?>></label>
      <p class="pt-hint"><?= $minPay > 0 ? 'At least ₹' . h(inr_number($minPay, 2)) . ' for ' . h($poFor['ref']) . '. ' : '' ?><?= partner_prepays($p) ? 'Rounded up to the next ₹100 — what is left stays in your wallet for the next orders. You can change it.' : 'Type what you pay.' ?></p></div></li>
    <li><span class="pt-stepn">2</span><div class="pt-stepb"><b>Scan and pay</b>
      <?php if ($upi): ?>
        <?php partner_upi_block($upi, '#ptPayForm [name=amount]', (float)($_POST['amount'] ?? $suggest), partner_upi_note($p, $poFor['ref'] ?? '')); ?>
      <?php elseif ($hasQr): ?>
        <img class="pt-qr" src="<?= h(base_url('partner/qr.php')) ?>" alt="Looma payment QR code" width="220" height="220">
        <p class="pt-hint" style="text-align:center">Open GPay, PhonePe, Paytm or any UPI app, scan, and pay <b data-payamt>₹<?= h($_POST['amount'] ?? $suggest) ?></b>.</p>
      <?php else: ?>
        <p class="pt-hint">Chat with Looma on WhatsApp — we send you the payment QR code.</p>
        <a class="pt-btn filled wide pt-wa" href="<?= h(partner_recharge_link($p, (float)($suggest !== '' ? $suggest : 0), $poFor['ref'] ?? '')) ?>" target="_blank" rel="noopener">Get the QR on WhatsApp</a>
      <?php endif; ?></div></li>
    <li><span class="pt-stepn">3</span><div class="pt-stepb"><b>Add the payment screenshot</b>
      <label class="pt-shot" id="ptShot"><input type="file" name="proof" accept="image/jpeg,image/png,image/webp" required>
        <span class="pt-shot-empty"><span class="pt-shot-ico" aria-hidden="true">📸</span><b>Add screenshot</b><small>The “payment successful” screen from your UPI app</small></span>
        <img class="pt-shot-img" alt="Your payment screenshot" hidden><span class="pt-shot-change">Change</span></label>
      </div></li>
  </ol>
  <button class="pt-btn filled wide">Send to Looma</button>
  <p class="pt-hint" style="text-align:center">Looma checks it and adds it to your <?= partner_prepays($p) ? 'wallet' : 'account' ?> — waiting orders then go ahead by themselves.<?php if ($hasQr): ?> <a class="pt-wa-link" style="display:inline" href="<?= h(partner_recharge_link($p, 0)) ?>" target="_blank" rel="noopener">Questions? WhatsApp Looma</a><?php endif; ?></p>
</form>
<script src="<?= h(asset('assets/partner_upload.js')) ?>"></script>
<script>(function () { var s = document.getElementById('ptShot'), i = s.querySelector('input'), im = s.querySelector('img'), form = i.form, busy = null;
  // the screenshot is made smaller on the phone at once (still easy to read), so "Send to Looma" goes quickly
  i.addEventListener('change', function () {
    var f = i.files[0]; s.classList.toggle('has', !!f);
    if (!f) { im.hidden = true; return; }
    im.src = URL.createObjectURL(f); im.hidden = false;
    if (i._small === f || !window.ptShrink || typeof DataTransfer === 'undefined') return;
    busy = window.ptShrink(f, 1600, 0.9).then(function (small) {
      try { var dt = new DataTransfer(); dt.items.add(small); i._small = small; i.files = dt.files; } catch (e) { /* old browser: the original goes */ }
      busy = null;
    });
  });
  form.addEventListener('submit', function (e) { if (busy) { e.preventDefault(); busy.then(function () { form.requestSubmit ? form.requestSubmit() : form.submit(); }); } });
})();</script>
<script>(function () { var f = document.getElementById('ptPayForm'), a = f.elements.amount, o = f.querySelector('[data-payamt]');
  if (o) a.addEventListener('input', function () { o.textContent = '₹' + (a.value || 0); }); })();</script>

</section><section class="pt-mpanel" data-panel="payout"<?= $view !== 'payout' ? ' hidden' : '' ?>>
<?php if ($view !== 'payout'): ?><h2 class="pt-h2" id="payout">Get your COD money</h2><?php endif; ?>
<?php $bank = partner_bank(partner_by_id((int)$p['id'])); $codFmt = h((string)$a['cod_available']); ?>
<section class="pt-card pt-codready"><small>COD money ready</small><b>₹<?= h(inr_number($a['cod_available'], 2)) ?></b>
  <span class="pt-sub">Cash your customers paid on delivery, sent to Looma by the courier.</span></section>
<?php if ($a['cod_available'] > 0): $to = (string)($_POST['to'] ?? 'bank'); ?>
<form method="post" class="pt-form-block pt-codform" id="ptCod" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="cod_use">
  <h2 class="pt-h2">Where should this money go?</h2>
  <div class="pt-codopts" role="radiogroup" aria-label="Where the COD money goes">
    <label class="pt-card pt-codopt"><input type="radio" name="to" value="bank" <?= $to === 'bank' ? 'checked' : '' ?>>
      <span><b>🏦 My bank account</b><small><?= $bank ? h(partner_bank_text($bank)) : 'Add it once — it is saved for next time' ?></small></span></label>
    <label class="pt-card pt-codopt"><input type="radio" name="to" value="wallet" <?= $to === 'wallet' ? 'checked' : '' ?>>
      <span><b>👛 My wallet</b><small>At once — pays for your next orders</small></span></label>
  </div>
  <?php if (!$bank): ?>
  <section class="pt-card pt-fields pt-bankform" data-bankform <?= $to === 'wallet' ? 'hidden' : '' ?>>
    <p class="pt-sub">Your bank account — asked only this once, then saved.</p>
    <label><span>Account holder name</span><input name="bank_name" maxlength="120" value="<?= h((string)($_POST['bank_name'] ?? '')) ?>"></label>
    <label><span>Account number</span><input name="bank_account" inputmode="numeric" maxlength="18" value="<?= h((string)($_POST['bank_account'] ?? '')) ?>"></label>
    <label><span>Account number again</span><input name="bank_account2" inputmode="numeric" maxlength="18"></label>
    <label><span>IFSC</span><input name="bank_ifsc" maxlength="11" autocapitalize="characters" placeholder="e.g. FDRL0001234" value="<?= h((string)($_POST['bank_ifsc'] ?? '')) ?>"></label>
    <label><span>Bank (optional)</span><input name="bank_bank" maxlength="80" value="<?= h((string)($_POST['bank_bank'] ?? '')) ?>"></label>
  </section>
  <?php else: ?><p class="pt-hint" data-bankform <?= $to === 'wallet' ? 'hidden' : '' ?>>Saved bank account. To change it, message Looma.</p><?php endif; ?>
  <section class="pt-card pt-fields"><label><span>Amount ₹</span><input name="amount" inputmode="decimal" required value="<?= h((string)($_POST['amount'] ?? $a['cod_available'])) ?>"></label></section>
  <button class="pt-btn filled wide" id="ptCodGo"><?= $to === 'wallet' ? 'Move to my wallet' : 'Send to my bank' ?></button>
</form>
<script>
(function () {
  var f = document.getElementById('ptCod');
  f.addEventListener('change', function (e) {
    if (e.target.name !== 'to') return;
    var w = e.target.value === 'wallet';
    [].forEach.call(f.querySelectorAll('[data-bankform]'), function (x) { x.hidden = w; });
    document.getElementById('ptCodGo').textContent = w ? 'Move to my wallet' : 'Send to my bank';
  });
})();
</script>
<?php endif; ?>
<?php if ($a['cod_available'] <= 0): ?><p class="pt-sub">No COD money yet. When your customers pay cash on delivery, it comes here — then send it to your bank or move it to your wallet.</p><?php endif; ?>
<?php if ($a['available'] > 0 && $a['cod_available'] <= 0): ?><p class="pt-sub">The ₹<?= h(inr_number($a['available'], 2)) ?> in your wallet is for your orders. Need it back? Message Looma on WhatsApp.</p><?php endif; ?>

</section><section class="pt-mpanel" data-panel="statement"<?= $view !== 'statement' ? ' hidden' : '' ?>>
<div class="pt-head"><h2 class="pt-h2" id="statement"><?= $view === 'statement' ? 'Every order and payment' : 'Statement' ?></h2><a class="pt-btn tinted pt-small" href="<?= h(base_url('partner/statement.php')) ?>">🧾 Monthly · PDF</a></div>
<?php if (!$rows): ?><p class="pt-sub">Nothing yet.</p><?php else: ?>
<section class="pt-card pt-list">
  <?php foreach ($rows as $l): $in = in_array($l['kind'], LEDGER_IN, true); ?>
    <div class="pt-row pt-led <?= $l['status'] !== 'ok' ? 'pending' : '' ?>">
      <span class="pt-row-main"><b><?= h(LEDGER_KINDS[$l['kind']] ?? $l['kind']) ?><?= $l['po_ref'] ? ' · ' . h($l['po_ref']) : '' ?></b>
        <small><?= h(fmt_date($l['created_at'], true)) ?><?= $l['ref'] !== '' ? ' · ' . h($l['ref']) : '' ?><?= $l['status'] === 'pending' ? ' · waiting for Looma' : ($l['status'] === 'rejected' ? ($l['kind'] === 'charge' ? ' · order cancelled — not charged' : ' · not received') : '') ?><?= in_array($l['kind'], ['credit', 'debit'], true) && trim((string)$l['note']) !== '' ? ' · ' . h($l['note']) : '' ?></small></span>
      <span class="pt-row-end"><b class="<?= $in ? 'pt-in' : '' ?><?= $l['status'] === 'rejected' ? ' pt-struck' : '' ?>"><?= $l['kind'] === 'to_wallet' ? '↔' : ($in ? '+' : '−') ?> ₹<?= h(inr_number((float)$l['amount'], 2)) ?></b></span>
    </div>
  <?php endforeach; ?>
</section>
<?php endif; ?>
</section></div>

<?php partner_foot(); ?>
