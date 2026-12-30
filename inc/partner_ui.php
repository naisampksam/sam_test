<?php
// Page frame of the partner portal (/partner/, partners.loomaapparels.com): a light, phone-first customer app —
// translucent top bar, large titles, bottom tab bar on phones. No staff menu or staff data.
declare(strict_types=1);

function partner_head(string $title, string $active = '', ?array $pu = null, string $bigTitle = ''): void
{
    $company = setting('company_name', 'Looma Apparels');
    $f = flash();
    $tabs = ['orders' => ['Orders', 'partner/index.php', '<path d="M8 6h13M8 12h13M8 18h13"/><circle cx="3.5" cy="6" r="1"/><circle cx="3.5" cy="12" r="1"/><circle cx="3.5" cy="18" r="1"/>'],
        'new' => ['New order', 'partner/order.php?new=1', '<path d="M12 5v14M5 12h14"/>'],
        'money' => ['Money', 'partner/money.php', '<rect x="2.5" y="6" width="19" height="13" rx="2.5"/><path d="M2.5 10h19M16 15h2"/>'],
        'stock' => ['Stock', 'partner/stock.php', '<path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/>'],
        'designs' => ['Products', 'partner/designs.php', '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>']];
    // Stock only when it means something for them: returns, or their own blanks switched on by Looma.
    if ($pu) {
        require_once __DIR__ . '/partner_stock.php';
        if (!partner_has_stock_tab($pu['partner'])) { // only when they have returns or their own T-shirts
            unset($tabs['stock']);
        }
    }
    ?><!doctype html>
<html lang="en"<?= theme_attr() ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light dark">
<meta name="robots" content="noindex, nofollow">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= h(explode(' ', $company)[0]) ?> Orders">
<title><?= h($title) ?> · <?= h($company) ?></title>
<link rel="icon" href="<?= h(asset('assets/icons/icon-32.png')) ?>" sizes="32x32" type="image/png">
<link rel="apple-touch-icon" href="<?= h(asset('assets/icons/icon-180.png')) ?>">
<link rel="manifest" href="<?= h(base_url('partner/manifest.webmanifest')) ?>">
<meta name="theme-color" content="#f4f1ea" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#0b1020" media="(prefers-color-scheme: dark)">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400..700&display=swap">
<link rel="stylesheet" href="<?= h(asset('assets/style.css')) ?>">
<link rel="stylesheet" href="<?= h(asset('assets/partner.css')) ?>">
</head>
<body class="pt<?= $pu ? ' pt-in' : '' ?><?= !empty($pu['peek']) ? ' pt-peeking' : '' ?>">
<?php if (!empty($pu['peek'])): ?>
<div class="pt-peek" role="status">👀 <span><b>Looma view</b> of <?= h($pu['partner']['name']) ?>’s portal — read only, nothing can be changed.</span>
  <a href="<?= h(base_url('partner/peek.php?end=1')) ?>">Exit</a></div>
<?php endif; ?>
<?php if ($pu): ?>
<header class="pt-bar">
  <a class="pt-brand" href="<?= h(base_url('partner/index.php')) ?>">
    <img src="<?= h(asset('assets/icons/icon-192.png')) ?>" alt="" width="30" height="30">
    <span><b><?= h($pu['partner']['name']) ?></b><small>with <?= h($company) ?></small></span>
  </a>
  <nav class="pt-tabs" aria-label="Main">
    <?php foreach ($tabs as $k => [$l, $u, $svg]): ?>
      <a href="<?= h(base_url($u)) ?>" class="<?= $active === $k ? 'on' : '' ?> <?= $k === 'new' ? 'is-new' : '' ?>" <?= $active === $k ? 'aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true"><?= $svg ?></svg><span><?= h($l) ?></span></a>
    <?php endforeach; ?>
  </nav>
  <details class="pt-me">
    <summary aria-label="Account"><span class="pt-avatar"><?= h(strtoupper(mb_substr($pu['name'] ?: $pu['username'], 0, 1))) ?></span></summary>
    <div class="pt-menu">
      <b><?= h($pu['name'] ?: $pu['username']) ?></b><small>@<?= h($pu['username']) ?> · <?= h($pu['partner']['name']) ?></small>
      <a class="pt-menu-link" href="<?= h(base_url('partner/account.php')) ?>">👤 My account</a>
      <a class="pt-menu-link" href="<?= h(base_url('partner/customers.php')) ?>">📒 Customers</a>
      <a class="pt-menu-link" href="<?= h(base_url('partner/report.php')) ?>">📊 Sales report</a>
      <a class="pt-menu-link" href="<?= h(base_url('partner/statement.php')) ?>">🧾 Monthly statement</a>
      <a class="pt-menu-link" href="<?= h(base_url('partner/help.php')) ?>">❓ Help &amp; videos</a>
      <?= theme_picker() ?>
      <form method="post" action="<?= h(base_url('partner/logout.php')) ?>"><?= csrf_field() ?><button class="pt-btn plain">Log out</button></form>
    </div>
  </details>
</header>
<?php endif; ?>
<main class="pt-main">
<?php if ($bigTitle !== ''): ?><h1 class="pt-title"><?= h($bigTitle) ?></h1><?php endif; ?>
<?php if ($f): ?><div class="pt-note <?= h($f['type']) ?>" role="status"><?= nl2br(h($f['msg'])) ?></div><?php endif;
}

function partner_foot(): void
{
    ?></main>
<script src="<?= h(asset('assets/viewer.js')) ?>"></script>
<script>window.CSRF = <?= json_encode(csrf_token()) ?>;
// Light / dark / auto (same as the staff app's account menu)
document.addEventListener('click', function (e) { var b = e.target.closest('[data-theme-set]'); if (!b) return;
  var t = b.getAttribute('data-theme-set'); document.cookie = 'looma_theme=' + t + ';path=/;max-age=31536000;samesite=lax';
  if (t === 'auto') document.documentElement.removeAttribute('data-theme'); else document.documentElement.setAttribute('data-theme', t);
  [].forEach.call(document.querySelectorAll('[data-theme-set]'), function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); });
// The account menu (top right) closes when you tap anywhere else, or press Esc.
// (that first tap only closes it — it does not also press whatever was under the finger)
document.addEventListener('click', function (e) { [].forEach.call(document.querySelectorAll('details.pt-me[open]'), function (d) { if (!d.contains(e.target)) { d.open = false; e.preventDefault(); e.stopPropagation(); } }); }, true);
document.addEventListener('keydown', function (e) { if (e.key === 'Escape') [].forEach.call(document.querySelectorAll('details.pt-me[open]'), function (d) { d.open = false; d.querySelector('summary').focus(); }); });
// A link to #export (or another closed section) opens it.
if (location.hash) { var t = document.getElementById(location.hash.slice(1)); if (t && t.tagName === 'DETAILS') t.open = true; }
document.addEventListener('click', function (e) { var c = e.target.closest('[data-copy]'); if (!c || !navigator.clipboard) return; e.preventDefault();
  navigator.clipboard.writeText(c.dataset.copy).then(function () { var t = c.textContent; c.textContent = 'Copied ✓'; setTimeout(function () { c.textContent = t; }, 1400); }); });
// Print pickers: the sleeve's “how” and size show only when a sleeve is chosen (size only for DTF); both sleeves get
// a second size box for the right sleeve (“Same as left” unless changed)
window.ptSleeveUI = function (b) {
  if (!b) return; var sd = b.querySelector('[data-sd]').value, smEl = b.querySelector('[data-sm]'), sm = smEl ? smEl.value : 'dtf';
  var sl = b.querySelector('[data-sleeve]'); if (sl) sl.hidden = !sd;
  var z = b.querySelector('[data-sleeve-size]'); if (z) { z.hidden = !sd || sm === 'emb'; var t = z.querySelector('span'); if (t) t.textContent = sd === 'B' ? 'Left sleeve size' : 'Sleeve size (DTF)'; }
  var z2 = b.querySelector('[data-sleeve-size2]'); if (z2) { z2.hidden = sd !== 'B' || sm === 'emb'; if (sd !== 'B') { var s2 = z2.querySelector('select'); if (s2) s2.value = ''; } }
};
document.addEventListener('change', function (e) {
  if (!e.target.matches || !e.target.matches('[data-sd], [data-sm]')) return;
  window.ptSleeveUI(e.target.closest('[data-prints]'));
});
// Share a link (phone share sheet), else copy it
document.addEventListener('click', function (e) { var c = e.target.closest('[data-share]'); if (!c) return; e.preventDefault();
  var url = c.dataset.share, text = c.dataset.shareText || '';
  if (navigator.share) { navigator.share({ text: text, url: text.indexOf(url) >= 0 ? undefined : url }).catch(function () {}); return; }
  if (navigator.clipboard) navigator.clipboard.writeText(text || url).then(function () { var t = c.textContent; c.textContent = 'Link copied ✓'; setTimeout(function () { c.textContent = t; }, 1600); }); });</script>
</body>
</html><?php
}

/**
 * UPI payment block: a QR made in the page with the amount typed in the box $amountSel (it changes as they type, so the
 * UPI app opens with that amount filled in), “Pay ₹… to NAME”, the UPI ID with Copy, and on a phone “Pay in UPI app”.
 */
function partner_upi_block(array $upi, string $amountSel, float $amount, string $note = ''): void
{
    static $js = false;
    $url = partner_upi_link($upi, $amount, $note);
    ?>
<div class="pt-upi" data-upi="<?= h($upi['id']) ?>" data-upi-name="<?= h($upi['name']) ?>" data-upi-note="<?= h(mb_substr($note, 0, 50)) ?>" data-upi-for="<?= h($amountSel) ?>">
  <div class="pt-upi-top"><span class="pt-upi-logo" aria-hidden="true"><?= h(mb_strtoupper(mb_substr($upi['name'], 0, 1))) ?></span><span class="pt-upi-to"><small>Paying</small><b><?= h($upi['name']) ?></b></span></div>
  <div class="pt-upi-frame"><div class="pt-upi-qr" role="img" aria-label="UPI QR code to pay <?= h($upi['name']) ?>"></div>
    <p class="pt-upi-off">Type the amount first</p></div>
  <p class="pt-upi-pay"><b data-upi-amt>₹<?= h(inr_number($amount, 2)) ?></b><small>fills in by itself when you scan</small></p>
  <p class="pt-upi-id"><code><?= h($upi['id']) ?></code> <button type="button" class="pt-upi-copy" data-copy="<?= h($upi['id']) ?>">Copy</button></p>
  <div class="pt-upi-go" aria-label="Pay in an app">
    <p class="pt-upi-go-h">Or pay straight in your app</p>
    <div class="pt-upi-go-list">
      <?php foreach (PARTNER_UPI_APPS as $k => [$label, $short, $bg]): ?>
        <a class="pt-upi-go-app" data-app="<?= h($k) ?>" href="<?= h($url) ?>"><span class="pt-upi-go-ico" style="--app:<?= h($bg) ?>" aria-hidden="true"><?= h($short) ?></span><span><?= h($label) ?></span></a>
      <?php endforeach; ?>
      <a class="pt-upi-go-app pt-upi-app" data-app="any" href="<?= h($url) ?>"><span class="pt-upi-go-ico more" aria-hidden="true">•••</span><span>More apps</span></a>
    </div>
  </div>
  <p class="pt-upi-apps" aria-label="Works with any UPI app"><span>GPay</span><span>PhonePe</span><span>Paytm</span><span>CRED</span><span>any UPI app</span></p>
</div>
<?php if (!$js): $js = true; ?>
<script src="<?= h(base_url('assets/vendor/qrcode.js')) ?>"></script>
<script src="<?= h(base_url('assets/partner_upi.js')) ?>?v=<?= @filemtime(__DIR__ . '/../assets/partner_upi.js') ?>"></script>
<?php endif;
}

/**
 * "Recharge your wallet" pop-up: amount (at least what is needed, rounded up to the next ₹100, can be raised),
 * the payment QR code to scan, then "I've paid" (payment screenshot). No QR set → WhatsApp chat (Looma sends the QR).
 */
function partner_recharge_dialog(array $p, float $need, float $orderTotal, float $wallet, string $ref = '', int $poId = 0, bool $open = false): void
{
    $min = round($need, 2);
    $amt = partner_round_up($min);
    $upi = partner_upi($p);
    $qr = $upi || partner_qr_file($p) !== '';
    $paid = base_url('partner/money.php?' . ($poId ? 'po=' . $poId . '&' : '') . 'amount=');
    ?>
<dialog class="pt-dialog" id="ptRecharge" aria-labelledby="ptRechargeT" data-min="<?= h((string)$min) ?>" data-paid="<?= h($paid) ?>">
  <div class="pt-dialog-ico" aria-hidden="true">👛</div>
  <h2 id="ptRechargeT">Recharge your wallet</h2>
  <p><?= $wallet < 0 ? 'You owe Looma <b>₹' . h(inr_number(-$wallet, 2)) . '</b>' : 'Your wallet has <b>₹' . h(inr_number($wallet, 2)) . '</b>' ?><?= $orderTotal > 0 ? '. This order needs <b>₹' . h(inr_number($orderTotal, 2)) . '</b>' : '' ?>.</p>
  <label class="pt-amount"><span><i class="pt-stepn">1</i> How much? (₹)</span><input type="number" inputmode="decimal" id="ptRAmt" min="<?= h((string)$min) ?>" step="1" value="<?= h((string)$amt) ?>"></label>
  <p class="pt-hint" id="ptRHint"><?= $min > 0 ? 'At least ₹' . h(inr_number($min, 2)) . '. The rest stays in your wallet for the next orders.' : 'Any amount — it stays in your wallet for your orders.' ?></p>
  <?php if ($qr): ?>
    <?php if ($upi): ?>
    <p class="pt-dstep"><i class="pt-stepn">2</i> Scan and pay <b id="ptRPay">₹<?= h(inr_number($amt)) ?></b></p>
    <?php partner_upi_block($upi, '#ptRAmt', $amt, partner_upi_note($p, $ref)); ?>
    <?php else: ?>
    <p class="pt-dstep"><i class="pt-stepn">2</i> Scan with GPay, PhonePe, Paytm or any UPI app and pay <b id="ptRPay">₹<?= h(inr_number($amt)) ?></b></p>
    <img class="pt-qr" src="<?= h(base_url('partner/qr.php')) ?>" alt="Looma payment QR code" width="240" height="240">
    <?php endif; ?>
    <p class="pt-dstep"><i class="pt-stepn">3</i> Add the payment screenshot and send it — Looma adds it to your wallet</p>
    <form method="post" action="<?= h(base_url('partner/money.php')) ?>" enctype="multipart/form-data" class="pt-rform" id="ptRForm">
      <?= csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="po" value="<?= $poId ?: '' ?>"><input type="hidden" name="back" value="<?= $poId ? 'order' : '' ?>">
      <input type="hidden" name="amount" id="ptRAmtH" value="<?= h((string)$amt) ?>">
      <label class="pt-shot pt-shot-sm" id="ptRShot"><input type="file" name="proof" accept="image/jpeg,image/png,image/webp" required>
        <span class="pt-shot-empty"><span class="pt-shot-ico" aria-hidden="true">📸</span><b>Add screenshot</b><small>The “payment successful” screen</small></span>
        <img class="pt-shot-img" alt="Your payment screenshot" hidden><span class="pt-shot-change">Change</span></label>
      <button class="pt-btn filled wide" id="ptRSend">Send to Looma</button>
    </form>
    <a class="pt-wa-link" id="ptRPaid" href="<?= h($paid . $amt) ?>">Paid earlier? Send it on the Money page</a>
    <a class="pt-wa-link" href="<?= h(partner_recharge_link($p, $amt, $ref)) ?>" target="_blank" rel="noopener">Need help? WhatsApp Looma</a>
  <?php else: ?>
    <p class="pt-dstep"><i class="pt-stepn">2</i> Get the payment QR on WhatsApp and pay</p>
    <a class="pt-btn filled wide pt-wa" id="ptRWa" href="<?= h(partner_recharge_link($p, $amt, $ref)) ?>" target="_blank" rel="noopener">Recharge on WhatsApp</a>
    <p class="pt-dstep"><i class="pt-stepn">3</i> Add the payment screenshot and send it — Looma adds it to your wallet</p>
    <form method="post" action="<?= h(base_url('partner/money.php')) ?>" enctype="multipart/form-data" class="pt-rform" id="ptRForm">
      <?= csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="po" value="<?= $poId ?: '' ?>"><input type="hidden" name="back" value="<?= $poId ? 'order' : '' ?>">
      <input type="hidden" name="amount" id="ptRAmtH" value="<?= h((string)$amt) ?>">
      <label class="pt-shot pt-shot-sm" id="ptRShot"><input type="file" name="proof" accept="image/jpeg,image/png,image/webp" required>
        <span class="pt-shot-empty"><span class="pt-shot-ico" aria-hidden="true">📸</span><b>Add screenshot</b><small>The “payment successful” screen</small></span>
        <img class="pt-shot-img" alt="Your payment screenshot" hidden><span class="pt-shot-change">Change</span></label>
      <button class="pt-btn filled wide" id="ptRSend">Send to Looma</button>
    </form>
    <a class="pt-wa-link" id="ptRPaid2" href="<?= h($paid . $amt) ?>">Or send it later on the Money page</a>
  <?php endif; ?>
  <form method="dialog"><button class="pt-btn plain wide">Later</button></form>
</dialog>
<script>(function () {
  var d = document.getElementById('ptRecharge'), a = document.getElementById('ptRAmt'), min = parseFloat(d.dataset.min) || 0;
  function sync() {
    var v = parseFloat(a.value) || 0, ok = v >= min - 0.004 && v > 0;
    a.setCustomValidity(ok ? '' : 'At least ₹' + min);
    d.classList.toggle('bad', !ok);
    var pay = document.getElementById('ptRPay'); if (pay) pay.textContent = '₹' + Math.round(v * 100) / 100;
    var paid = document.getElementById('ptRPaid') || document.getElementById('ptRPaid2'); if (paid) paid.href = d.dataset.paid + (ok ? v : min);
    var ah = document.getElementById('ptRAmtH'); if (ah) ah.value = ok ? v : min;
    var wa = document.getElementById('ptRWa'); if (wa) wa.href = wa.href.replace(/with%20%E2%82%B9[0-9.,]+/, 'with%20%E2%82%B9' + (ok ? v : min));
  }
  a.addEventListener('input', sync);
  // the payment screenshot right here: preview, made small on the phone, then “Send to Looma”
  var shot = document.getElementById('ptRShot'), rf = document.getElementById('ptRForm'), busy = null;
  if (shot) {
    var si = shot.querySelector('input'), im = shot.querySelector('img');
    si.addEventListener('change', function () {
      var f = si.files[0]; shot.classList.toggle('has', !!f); if (!f) { im.hidden = true; return; }
      im.src = URL.createObjectURL(f); im.hidden = false;
      if (si._small === f || !window.ptShrink || typeof DataTransfer === 'undefined') return;
      busy = window.ptShrink(f, 1600, 0.9).then(function (s) { try { var dt = new DataTransfer(); dt.items.add(s); si._small = s; si.files = dt.files; } catch (e) {} busy = null; });
    });
    rf.addEventListener('submit', function (e) {
      sync();
      if (!si.files.length) { e.preventDefault(); shot.classList.add('pt-bad'); return; }
      if (busy) { e.preventDefault(); busy.then(function () { rf.submit(); }); }
      document.getElementById('ptRSend').disabled = true; document.getElementById('ptRSend').textContent = 'Sending…';
    });
  }
  a.addEventListener('change', function () { if ((parseFloat(a.value) || 0) < min) { a.value = Math.ceil(min); } sync(); });
  [].forEach.call(document.querySelectorAll('[data-recharge]'), function (b) { b.addEventListener('click', function (e) { e.preventDefault(); d.showModal ? d.showModal() : d.setAttribute('open', ''); }); });
  <?php if ($open): ?>if (d.showModal) d.showModal(); else d.setAttribute('open', '');
  if (history.replaceState) history.replaceState(null, '', location.pathname + location.search.replace(/[?&]recharge=1/, '').replace(/^&/, '?'));<?php endif; ?>
})();</script>
<?php
}

/** URL of one of the partner's images (served only to them by partner/image.php). */
function partner_img(string $file, bool $thumb = true): string
{
    return base_url('partner/image.php?f=' . urlencode($thumb ? thumb_path($file) : $file));
}

/** Steps of an order for the progress line: [label, done?]. */
/**
 * Front / back / sleeve print pickers of one order line. $prefix = field name prefix (e.g. “lines[3]”), $v = chosen values.
 * No size is ever pre-chosen unless $v has one. Sleeve: which sleeve, DTF or embroidery, and (DTF) its size.
 */
function partner_print_pickers(string $prefix, array $v = []): string
{
    $sizes = partner_print_size_options();
    $opt = fn($val, $label, $cur) => '<option value="' . h($val) . '"' . ((string)$cur === (string)$val ? ' selected' : '') . '>' . h($label) . '</option>';
    $sizeOpts = function ($cur, bool $none) use ($sizes, $opt) {
        $o = $opt('', 'Choose…', $cur) . ($none ? $opt('none', 'No print', $cur) : '');
        foreach ($sizes as $sz) {
            $o .= $opt($sz, partner_print_size_label($sz), $cur);
        }
        return $o;
    };
    $sd = (string)($v['sd'] ?? '');
    $nm = fn($k) => h($prefix === '' ? $k : $prefix . '[' . $k . ']');
    $h = '<div class="pt-prints" data-prints>'
        . '<label class="pt-pp"><span>Front print</span><select name="' . $nm('pf') . '" data-pf>' . $sizeOpts($v['pf'] ?? '', true) . '</select></label>'
        // a second, separate design on the front / back (e.g. chest logo + big print): its own size, shown when there is one
        . '<label class="pt-pp" data-pf2-wrap' . (($v['pf2'] ?? '') === '' ? ' hidden' : '') . '><span>Front — 2nd design</span><select name="' . $nm('pf2') . '" data-pf2>'
        . str_replace('>Choose…<', '>No 2nd design<', $sizeOpts($v['pf2'] ?? '', false)) . '</select></label>'
        . '<label class="pt-pp"><span>Back print</span><select name="' . $nm('pb') . '" data-pb>' . $sizeOpts($v['pb'] ?? '', true) . '</select></label>'
        . '<label class="pt-pp" data-pb2-wrap' . (($v['pb2'] ?? '') === '' ? ' hidden' : '') . '><span>Back — 2nd design</span><select name="' . $nm('pb2') . '" data-pb2>'
        . str_replace('>Choose…<', '>No 2nd design<', $sizeOpts($v['pb2'] ?? '', false)) . '</select></label>'
        . '<label class="pt-pp"><span>Sleeve print</span><select name="' . $nm('sd') . '" data-sd>' . $opt('', 'No sleeve print', $sd);
    foreach (SLEEVE_SIDES as $k => $l) {
        $h .= $opt($k, $l, $sd);
    }
    $h .= '</select></label>'
        . '<input type="hidden" name="' . $nm('sm') . '" value="dtf" data-sm><span data-sleeve hidden></span>' // sleeve: DTF (embroidery products are made by Looma)
        . '<label class="pt-pp" data-sleeve-size' . ($sd === '' ? ' hidden' : '') . '><span>' . ($sd === 'B' ? 'Left sleeve size' : 'Sleeve size (DTF)') . '</span><select name="' . $nm('ssz') . '" data-ssz>' . $sizeOpts($v['ssz'] ?? '', false) . '</select></label>'
        . '<label class="pt-pp" data-sleeve-size2' . ($sd !== 'B' ? ' hidden' : '') . '><span>Right sleeve size</span><select name="' . $nm('ssz2') . '" data-ssz2>'
        . str_replace('>Choose…<', '>Same as left<', $sizeOpts($v['ssz2'] ?? '', false)) . '</select></label>'
        . '</div>';
    return $h;
}

function partner_steps(array $po, ?array $o): array
{
    return [
        ['Sent', true],
        ['Accepted', $po['status'] === 'accepted'],
        ['Printing', (bool)($o['print_processed'] ?? 0) || (bool)($o['printed'] ?? 0)],
        ['Packed', (bool)($o['packed'] ?? 0)],
        ['Shipped', (bool)($o['shipped'] ?? 0)],
    ];
}
