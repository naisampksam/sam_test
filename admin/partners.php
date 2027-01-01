<?php
// Admin: one print-on-demand partner (Outfitcrew, Mangatholi …) on its own page with tabs — Summary, Orders, Money,
// Products, Logins, Settings (details, prices & payment, Shopify). Without a partner: the QR codes & WhatsApp page.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/shopify.php';
require __DIR__ . '/../inc/partner_money.php';
require __DIR__ . '/../inc/partner_stock.php';
require __DIR__ . '/../inc/partner_admin.php';
require __DIR__ . '/../inc/partner_reset.php';

require_login();
if (!cap('partners')) { // the admin, and staff the admin gave “Partners (POD)”
    http_response_code(403);
    exit('Not allowed. Ask the admin for the “Partners (POD)” permission.');
}
$id = (int)($_GET['id'] ?? 0);
$p = $id ? partner_by_id($id) : null;
$errors = [];
// The partner's page tabs (Settings has three parts). ?t=… — old links with #money, #shop … open the right one too.
$ptabs = ['summary' => 'Summary', 'orders' => 'Orders', 'money' => 'Money', 'products' => 'Products', 'logins' => 'Logins', 'settings' => 'Settings'];
$psubs = ['details' => 'Details', 'prices' => 'Prices & payment', 'shopify' => 'Shopify'];
$t = (string)($_GET['t'] ?? '');
if (isset($_GET['product'])) {
    $t = 'products';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = (string)($_POST['action'] ?? '');
    if ($act === 'partner') {
        [$newId, $errors] = save_partner($p ? $id : null, $_POST);
        if (!$errors) {
            flash($p ? 'Partner saved.' : 'Partner added. Now give them a login.');
            redirect('admin/partners.php?id=' . $newId . '&t=' . ($p ? 'details' : 'logins'));
        }
    } elseif (in_array($act, ['approve', 'reject'], true)) {
        $err = partner_approve((int)($_POST['pid'] ?? 0), $act === 'approve', (string)($_POST['code'] ?? ''));
        flash($err ?? ($act === 'approve' ? 'Approved — they can log in now. Set their prices below.' : 'Sign-up rejected.'), $err ? 'err' : 'ok');
        redirect($act === 'approve' && !$err ? 'admin/partners.php?id=' . (int)$_POST['pid'] . '&t=prices' : 'partners.php');
    } elseif (in_array($act, ['reset_ok', 'reset_no'], true)) { // a partner's "Forgot password?" request
        $err = partner_reset_decide((int)($_POST['rid'] ?? 0), $act === 'reset_ok');
        flash($err ?? ($act === 'reset_ok' ? '✓ Approved — they can set a new password on their phone for the next 24 hours.' : 'Password reset refused.'), $err ? 'err' : 'ok');
        redirect('partners.php');
    } elseif ($act === 'money' && $p) {
        $errors = save_partner_money($id, $_POST, $_FILES['qr_own'] ?? null);
        if (!$errors) {
            flash('Prices and payment saved.');
            redirect('admin/partners.php?id=' . $id . '&t=prices');
        }
    } elseif ($act === 'bank_clear' && $p) { // the partner asked to change their payout bank account
        partner_bank_clear($id);
        flash('Bank account cleared — the partner can add the new one on Get COD money.');
        redirect('admin/partners.php?id=' . $id . '&t=money');
    } elseif ($act === 'shop' && $p) {
        $errors = shop_settings_save($id, $_POST);
        if (!$errors) {
            flash('Shopify settings saved.');
            redirect('admin/partners.php?id=' . $id . '&t=shopify');
        }
    } elseif ($act === 'unlink' && $p) {
        q('DELETE FROM shop_links WHERE id = ? AND partner_id = ?', [(int)($_POST['link_id'] ?? 0), $id]);
        flash('Link removed. New orders with that product will ask again.');
        redirect('admin/partners.php?id=' . $id . '&t=shopify');
    } elseif ($act === 'product' && $p) { // staff add / edit one of the partner's products
        $did = (int)($_POST['design_id'] ?? 0);
        [$newId, $errors] = partner_save_product(staff_as_partner($p), $_POST, $_FILES['photos'] ?? null, $did ?: null);
        if (!$errors) {
            flash('Product “' . trim((string)$_POST['name']) . '” saved for ' . $p['name'] . '.');
            redirect('admin/partners.php?id=' . $id . '&t=products');
        }
    } elseif ($act === 'product_delete' && $p) {
        $err = partner_delete_product(staff_as_partner($p), (int)($_POST['design_id'] ?? 0));
        flash($err ?? 'Product deleted.', $err ? 'err' : 'ok');
        redirect('admin/partners.php?id=' . $id . '&t=products');
    } elseif ($act === 'pay_setup') { // payment QR codes + Looma WhatsApp for partners
        foreach (['partner_qr_gst' => 'qr_gst', 'partner_qr_nogst' => 'qr_nogst'] as $k => $field) {
            [$path, $err] = partner_qr_store($_FILES[$field] ?? null);
            if ($err) {
                $errors[] = $err;
                break;
            }
            if ($path) {
                $old = (string)setting($k, '');
                set_setting($k, $path);
                if ($old !== '') {
                    @unlink(upload_dir() . '/' . $old);
                }
            }
        }
        if (!$errors) {
            foreach (['gst', 'nogst'] as $kind) {
                $u = trim((string)($_POST['upi_' . $kind] ?? ''));
                if ($u !== '' && !partner_upi_valid($u)) {
                    $errors[] = 'UPI ID “' . $u . '” is not right — it looks like name@bank.';
                    continue;
                }
                set_setting('partner_upi_' . $kind, $u);
                set_setting('partner_upi_' . $kind . '_name', trim((string)($_POST['upi_' . $kind . '_name'] ?? '')));
            }
        }
        if (!$errors) {
            set_setting('partner_whatsapp', trim((string)($_POST['partner_whatsapp'] ?? '')));
            $jf = trim(str_replace([',', '₹', ' '], '', (string)($_POST['partner_join_fee'] ?? '1000')));
            set_setting('partner_join_fee', is_numeric($jf) && (float)$jf >= 0 ? (string)round((float)$jf, 2) : '1000');
            $vid = trim((string)($_POST['partner_help_video'] ?? ''));
            set_setting('partner_help_video', preg_match('~^https?://~i', $vid) ? mb_substr($vid, 0, 500) : '');
            flash('Payment QR codes, WhatsApp number, joining amount and help video saved.');
            redirect('admin/partners.php');
        }
    } elseif ($act === 'peek' && $p) { // the admin sees their portal, read only
        $code = partner_peek_start($id);
        if ($code) {
            redirect('partner/peek.php?k=' . $code);
        }
        flash('Only the admin can see a partner’s portal.', 'err');
        redirect('admin/partners.php?id=' . $id);
    } elseif ($act === 'login' && $p) {
        $errors = save_partner_user($id, ($_POST['user_id'] ?? '') !== '' ? (int)$_POST['user_id'] : null, $_POST);
        if (!$errors) {
            flash(($_POST['user_id'] ?? '') !== '' ? 'Login saved.' : 'Login added. Send the username and password to the partner.');
            redirect('admin/partners.php?id=' . $id . '&t=logins');
        }
    }
}
if ($errors) { // show the form that was sent again
    $t = ['partner' => 'details', 'money' => 'prices', 'shop' => 'shopify', 'product' => 'products', 'login' => 'logins'][$_POST['action'] ?? ''] ?? $t;
}
if (!isset($ptabs[$t]) && !isset($psubs[$t])) {
    $t = 'summary';
}
if ($t === 'settings') {
    $t = 'details';
}

/** A QR upload with its UPI ID and name (filled by reading the picture; can be typed). */
function pm_qr_slot(string $file, string $label, string $idName, string $id, string $nameName, string $name): void
{
    ?><div class="pm-qrfields">
      <label class="field"><span class="lbl"><?= $label ?></span><input type="file" name="<?= h($file) ?>" accept="image/png,image/jpeg,image/webp" data-qr-read></label>
      <p class="pm-qrmsg small muted"></p>
      <div class="grid-2">
        <label class="field"><span class="lbl">UPI ID</span><input name="<?= h($idName) ?>" value="<?= h($id) ?>" placeholder="name@bank" data-upi-id autocomplete="off" spellcheck="false"></label>
        <label class="field"><span class="lbl">Name on UPI</span><input name="<?= h($nameName) ?>" value="<?= h($name) ?>" placeholder="LOOMA APPARELS LLP" data-upi-name></label>
      </div>
    </div><?php
}

$pageTitle = $p ? $p['name'] . ' · Partners' : 'Partners';
$active = 'partners';
require __DIR__ . '/../inc/header.php';
$portal = partner_portal_url();
?>
<?php if ($p): $acct = partner_account($p); $pbank = partner_bank($p); $wa = partner_wa_link($p);
  $st = q("SELECT SUM(status = 'new') waiting, SUM(change_state = 'open') changes, SUM(status = 'accepted' AND created_at >= ?) month, COUNT(*) total, MAX(created_at) last FROM partner_orders WHERE partner_id = ?", [date('Y-m-01'), $id])->fetch();
  $codDue = count(partner_cod_waiting($id));
  $toCheck = q("SELECT * FROM partner_ledger WHERE partner_id = ? AND status = 'pending' ORDER BY id", [$id])->fetchAll();
  $users = partner_users($id); $lastLogin = max(array_merge([''], array_map(fn($u) => (string)$u['last_login'], $users)));
  $nProducts = count(partner_designs($p)); ?>
<div class="pm-phead">
  <a class="pm-back" href="<?= h(base_url('partners.php')) ?>">‹ Partners</a>
  <div class="pm-pid">
    <span class="pm-avatar big" aria-hidden="true"><?= h(mb_strtoupper(mb_substr($p['name'], 0, 1))) ?></span>
    <div><h1><?= h($p['name']) ?><?= $p['active'] ? '' : ' <span class="badge">off</span>' ?></h1>
      <p class="small muted">Customer ID <?= h($p['code']) ?> · orders <?= h(partner_prefix($p)) ?>-… · <?= h(PARTNER_PAY_MODES[$p['pay_mode']] ?? '') ?><?= $p['phone'] !== '' ? ' · <a href="tel:' . h($p['phone']) . '">' . h($p['phone']) . '</a>' : '' ?></p></div>
  </div>
  <div class="pm-pheadacts">
    <?php if ($wa): ?><a class="btn small pm-wa" href="<?= h($wa) ?>" target="_blank" rel="noopener"><?= wa_icon() ?> WhatsApp</a><?php endif; ?>
    <?php if (is_admin()): ?><form method="post" target="_blank"><?= csrf_field() ?><input type="hidden" name="action" value="peek"><button class="btn small" title="Open their portal as they see it — read only">👀 See their portal</button></form><?php endif; ?>
  </div>
</div>
<?php if ($errors): ?><div class="alert err"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>
<nav class="tabs pm-ptabs" aria-label="<?= h($p['name']) ?>">
  <?php foreach ($ptabs as $k => $l): $on = $k === $t || ($k === 'settings' && isset($psubs[$t])); $n = ['orders' => (int)$st['waiting'] + (int)$st['changes'], 'money' => count($toCheck)][$k] ?? 0; ?>
    <a href="?id=<?= $id ?>&t=<?= $k ?>" data-tab="<?= $k ?>" class="<?= $on ? 'on' : '' ?><?= $n ? ' warn' : '' ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= h($l) ?><?= $n ? ' <span class="count">' . $n . '</span>' : '' ?></a>
  <?php endforeach; ?>
</nav>
<nav class="date-chips pm-subtabs" aria-label="Settings"<?= isset($psubs[$t]) ? '' : ' hidden' ?>>
  <?php foreach ($psubs as $k => $l): ?><a href="?id=<?= $id ?>&t=<?= $k ?>" data-tab="<?= $k ?>" class="<?= $k === $t ? 'on' : '' ?>"><?= h($l) ?></a><?php endforeach; ?>
</nav>

<section class="pm-summary" id="summary" data-ptab="summary"<?= $t === 'summary' ? '' : ' hidden' ?>>
  <div class="pm-stats">
    <a class="pm-stat <?= $acct['balance'] < 0 ? 'neg' : 'pos' ?>" href="?id=<?= $id ?>&t=money" data-tab="money"><small>Balance with Looma</small>
      <b><?= $acct['balance'] < 0 ? '−' : '' ?>₹<?= h(inr_number(abs($acct['balance']), 2)) ?></b>
      <?php if ($acct['held_n']): ?><span class="small">🔒 ₹<?= h(inr_number($acct['held'], 2)) ?> held for <?= $acct['held_n'] ?> waiting order<?= $acct['held_n'] === 1 ? '' : 's' ?> · free ₹<?= h(inr_number($acct['free'], 2)) ?></span><?php endif; ?>
      <span class="small"><?= $acct['balance'] < 0 ? ($acct['overdue'] ? '<b class="err-text">overdue</b> since ' . h(fmt_date((string)$acct['due_by'])) : 'due from them' . ($acct['due_by'] ? ' by ' . h(fmt_date((string)$acct['due_by'])) : '')) : 'theirs, with Looma' ?></span></a>
    <a class="pm-stat <?= (int)$st['waiting'] ? 'due' : '' ?>" href="<?= h(base_url('partner_orders.php?partner=' . $id)) ?>"><small>Orders waiting</small><b><?= (int)$st['waiting'] ?></b>
      <span class="small"><?= (int)$st['changes'] ? (int)$st['changes'] . ' change request(s) · ' : '' ?><?= (int)$st['month'] ?> accepted this month</span></a>
    <a class="pm-stat <?= $toCheck ? 'due' : '' ?>" href="?id=<?= $id ?>&t=money" data-tab="money"><small>Payments to check</small><b><?= count($toCheck) ?></b>
      <span class="small"><?= $codDue ?> COD order<?= $codDue === 1 ? '' : 's' ?> to receive</span></a>
    <a class="pm-stat" href="?id=<?= $id ?>&t=products" data-tab="products"><small>Products</small><b><?= $nProducts ?></b>
      <span class="small"><?= count($users) ?> login<?= count($users) === 1 ? '' : 's' ?> · <?= $lastLogin !== '' ? 'last in ' . h(fmt_date($lastLogin, true)) : 'never logged in' ?></span></a>
  </div>
  <div class="panel pm-quick">
    <h2>WhatsApp them <small class="muted">ready message — check it, then send</small></h2>
    <?php if (!$wa): ?><p class="small muted">No phone number. Add it in <a href="?id=<?= $id ?>&t=details" data-tab="details">Settings → Details</a>.</p><?php else: ?>
    <div class="pm-wabtns">
      <?php foreach (partner_wa_reminders($p, $acct) as $k => [$l, $text, $now]): ?>
        <a class="btn small <?= $now ? 'primary' : '' ?>" data-wa="<?= h($k) ?>" href="<?= h((string)partner_wa_link($p, $text)) ?>" target="_blank" rel="noopener"><?= h($l) ?></a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <h2>Quick</h2>
    <div class="pm-wabtns">
      <a class="btn small" href="<?= h(base_url('partner_orders.php?partner=' . $id)) ?>">📦 Their orders</a>
      <a class="btn small" href="<?= h(base_url('partner_money.php?partner=' . $id . '#statement')) ?>">🎁 Add payment / credit</a>
      <a class="btn small" href="<?= h(base_url('partner_money.php?partner=' . $id . '#statement')) ?>">📄 Statement</a>
      <a class="btn small" href="?id=<?= $id ?>&t=products&product=new">＋ Add product</a>
      <a class="btn small" href="?id=<?= $id ?>&t=logins" data-tab="logins">🔑 Logins / password</a>
    </div>
    <p class="small muted" style="margin:10px 0 0">Shopify: <?= $p['shop_on'] ? '✓ on' . ($p['shop_seen_at'] ? ' · last order message ' . h(fmt_date($p['shop_seen_at'], true)) : ' · no message yet') : 'off' ?> · <?= $pbank ? '🏦 COD to ' . h(partner_bank_text($pbank, true)) : 'no bank account for COD yet' ?></p>
    <?php if (trim((string)$p['notes']) !== ''): ?><p class="small pm-note">📝 <?= nl2br(h((string)$p['notes'])) ?></p><?php endif; ?>
  </div>
</section>

<?php $recent = q('SELECT po.*, o.shipped, o.courier AS o_courier, o.tracking_no FROM partner_orders po LEFT JOIN orders o ON o.id = po.order_id AND o.deleted_at IS NULL WHERE po.partner_id = ? ORDER BY po.id DESC LIMIT 30', [$id])->fetchAll(); ?>
<section class="panel" id="orders" data-ptab="orders"<?= $t === 'orders' ? '' : ' hidden' ?>>
  <div class="row-between"><h2>Orders <small class="muted">last <?= count($recent) ?> of <?= (int)$st['total'] ?></small></h2>
    <a class="btn small primary" href="<?= h(base_url('partner_orders.php?partner=' . $id)) ?>">Open in Partner orders →</a></div>
  <?php if (!$recent): ?><p class="muted small">No orders yet.</p><?php else: ?>
  <div class="table-wrap"><table class="table compact pm-otable">
    <thead><tr><th>Order</th><th>Date</th><th>Customer</th><th class="num">Pcs</th><th>Pay</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($recent as $r): $its = json_decode($r['items'] ?: '[]', true) ?: []; $pcs = array_sum(array_map(fn($x) => (int)($x['qty'] ?? 0), $its)); ?>
      <tr><td data-l="Order"><b><?= h($r['ref']) ?></b><?= $r['source'] !== 'portal' ? ' <span class="mini-tag">Shopify</span>' : '' ?></td>
        <td class="small" data-l="Date"><?= h(fmt_date($r['created_at'], true)) ?></td>
        <td data-l="Customer"><?= h($r['ship_name']) ?> <span class="small muted"><?= h($r['ship_pincode']) ?></span></td>
        <td class="num" data-l="Pcs"><?= $pcs ?></td>
        <td class="small" data-l="Pay"><?= $r['payment_type'] === 'cod' ? 'COD ₹' . h(inr_number((float)$r['cod_amount'])) : 'Prepaid' ?></td>
        <td data-l="Status"><span class="badge pt-<?= h($r['status']) ?>"><?= h(PARTNER_STATUS[$r['status']] ?? $r['status']) ?></span><?= $r['change_state'] === 'open' ? ' <span class="mini-tag warn">change asked</span>' : '' ?><?= $r['rto_at'] ? ' <span class="mini-tag">↩ returned</span>' : ($r['shipped'] ? ' <span class="mini-tag">🚚 shipped</span>' : '') ?></td>
        <td class="pm-links">
          <?php if ($r['status'] === 'new' || $r['change_state'] === 'open'): ?><a href="<?= h(base_url('partner_orders.php?partner=' . $id . ($r['status'] === 'new' ? '' : '&tab=changes') . '#po' . (int)$r['id'])) ?>">Check →</a><?php endif; ?>
          <?php if ($r['order_id']): ?><a href="<?= h(base_url('order.php?id=' . (int)$r['order_id'])) ?>"><?= h(order_no((int)$r['order_id'])) ?></a><?php endif; ?>
          <?php if ($r['shipped'] && $wa): ?> · <a href="<?= h((string)partner_wa_link($p, partner_wa_shipped_text($p, $r, ['courier' => (string)$r['o_courier'], 'tracking_no' => (string)$r['tracking_no']]))) ?>" target="_blank" rel="noopener">Tell shipped</a><?php endif; ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>

<section class="panel" id="moneytab" data-ptab="money"<?= $t === 'money' ? '' : ' hidden' ?>>
  <div class="row-between"><h2>Money</h2><a class="btn small primary" href="<?= h(base_url('partner_money.php?partner=' . $id . '#statement')) ?>">Full statement · add payment / credit →</a></div>
  <p class="pm-bigbal <?= $acct['balance'] < 0 ? 'neg' : '' ?>"><?= $acct['balance'] < 0 ? '−' : '' ?>₹<?= h(inr_number(abs($acct['balance']), 2)) ?>
    <small><?= $acct['balance'] < 0 ? 'due from them' : 'theirs, with Looma' ?><?= $acct['overdue'] ? ' · <b class="err-text">overdue</b>' : '' ?><?= $acct['cod_available'] > 0 ? ' · COD ready ₹' . h(inr_number((float)$acct['cod_available'], 2)) : '' ?></small></p>
  <div class="inline-form pm-bank"><span class="small">🏦 COD payouts to: <?= $pbank ? '<b>' . h(partner_bank_text($pbank, true)) . '</b>' : '<span class="muted">no bank account added yet (the partner adds it once on Get COD money)</span>' ?></span>
    <?php if ($pbank): ?><form method="post" onsubmit="return confirm('Clear this bank account? The partner adds the new one themselves.')"><?= csrf_field() ?><input type="hidden" name="action" value="bank_clear"><button class="btn small ghost">Change (clear)</button></form><?php endif; ?></div>
  <?php if ($toCheck): ?><div class="alert warn">💳 <?= count($toCheck) ?> payment / payout to check — <a href="<?= h(base_url('partner_money.php#tocheck')) ?>">open Partner money</a>.</div><?php endif; ?>
  <?php $led = array_slice(partner_statement($id), 0, 12); if ($led): ?>
  <h3>Latest</h3>
  <div class="table-wrap"><table class="table compact"><thead><tr><th>Date</th><th>What</th><th class="num">In</th><th class="num">Out</th></tr></thead><tbody>
  <?php foreach ($led as $l): $in = in_array($l['kind'], LEDGER_IN, true); ?>
    <tr class="<?= $l['status'] !== 'ok' ? 'muted' : '' ?>"><td class="small"><?= h(fmt_date($l['created_at'], true)) ?></td><td><?= h(LEDGER_KINDS[$l['kind']] ?? $l['kind']) ?><?= $l['note'] !== '' ? ' · ' . h($l['note']) : '' ?><?= $l['status'] === 'pending' ? ' <span class="mini-tag warn">waiting</span>' : ($l['status'] !== 'ok' ? ' <span class="mini-tag">not done</span>' : '') ?></td>
      <td class="num"><?= $in ? '₹' . h(inr_number((float)$l['amount'], 2)) : '' ?></td><td class="num"><?= !$in && $l['kind'] !== 'to_wallet' ? '₹' . h(inr_number((float)$l['amount'], 2)) : '' ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($p || !empty($_GET['new'])): $v = $_POST && ($_POST['action'] ?? '') === 'partner' ? $_POST + ['active' => 0] : ($p ?: ['name' => '', 'code' => '', 'prefix' => '', 'phone' => '', 'email' => '',
    'slip_brand' => '', 'ret_phone' => '', 'ret_address' => '', 'ret_pincode' => '', 'courier' => '', 'notes' => '', 'active' => 1]); ?>
<?php if (!$p): ?>
<div class="page-head"><div><a class="pm-back" href="<?= h(base_url('partners.php')) ?>">‹ Partners</a><h1>New partner</h1></div></div>
<?php if ($errors): ?><div class="alert err"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>
<?php endif; ?>
<section class="panel" id="details"<?= $p ? ' data-ptab="details"' . ($t === 'details' ? '' : ' hidden') : '' ?>>
  <h2><?= $p ? 'Details' : 'New partner' ?></h2>
  <form method="post" class="stack">
    <?= csrf_field() ?><input type="hidden" name="action" value="partner">
    <div class="grid-2">
      <label class="field"><span class="lbl">Partner name <i class="req">*</i></span><input name="name" value="<?= h($v['name']) ?>" required placeholder="e.g. Outfitcrew"></label>
      <label class="field"><span class="lbl">Customer ID <i class="req">*</i> <small class="muted">their orders are made under it</small></span><input name="code" value="<?= h($v['code']) ?>" required placeholder="e.g. C900" list="dl_codes"></label>
      <label class="field"><span class="lbl">Order number letters <small class="muted">e.g. OC → OC-0001</small></span><input name="prefix" value="<?= h($v['prefix']) ?>" maxlength="10" placeholder="<?= $p ? h(partner_prefix($p)) : 'auto' ?>"></label>
      <label class="field"><span class="lbl">Phone</span><input name="phone" value="<?= h($v['phone']) ?>"></label>
      <label class="field"><span class="lbl">Email</span><input name="email" type="email" value="<?= h($v['email']) ?>"></label>
      <label class="field"><span class="lbl">Usual courier</span><input name="courier" value="<?= h($v['courier']) ?>" list="dl_couriers"></label>
    </div>
    <h3>Shipping label <small class="muted">their brand on the parcel instead of Looma</small></h3>
    <div class="grid-2">
      <label class="field"><span class="lbl">Seller name on label</span><input name="slip_brand" value="<?= h($v['slip_brand']) ?>" placeholder="e.g. Outfitcrew"></label>
      <label class="field"><span class="lbl">Return phone</span><input name="ret_phone" value="<?= h($v['ret_phone']) ?>"></label>
      <label class="field"><span class="lbl">Return address</span><textarea name="ret_address" rows="2"><?= h((string)$v['ret_address']) ?></textarea></label>
      <label class="field"><span class="lbl">Return pincode</span><input name="ret_pincode" value="<?= h($v['ret_pincode']) ?>" maxlength="12"></label>
    </div>
    <label class="field"><span class="lbl">Notes (only staff see this)</span><textarea name="notes" rows="2"><?= h((string)$v['notes']) ?></textarea></label>
    <label class="check"><input type="checkbox" name="active" value="1" <?= !empty($v['active']) ? 'checked' : '' ?>> Active (untick to stop their logins and orders)</label>
    <div class="status-btns"><button class="btn primary">Save partner</button><a class="btn ghost" href="<?= h(base_url($p ? 'admin/partners.php?id=' . $id : 'partners.php')) ?>">Cancel</a></div>
  </form>
  <datalist id="dl_codes"><?php foreach (q('SELECT code FROM customers ORDER BY code LIMIT 500')->fetchAll(PDO::FETCH_COLUMN) as $c): ?><option value="<?= h($c) ?>"><?php endforeach; ?></datalist>
  <datalist id="dl_couriers"><?php foreach (couriers() as $c): ?><option value="<?= h($c) ?>"><?php endforeach; ?></datalist>
</section>

<?php if ($p): ?>
<section class="panel" id="logins" data-ptab="logins"<?= $t === 'logins' ? '' : ' hidden' ?>>
  <h2>Logins <small class="muted">people at <?= h($p['name']) ?> who send orders</small></h2>
  <?php if ($users): ?>
  <div class="table-wrap"><table class="table compact pt-logins">
    <thead><tr><th>Username</th><th>Name</th><th>Last login</th><th>Change</th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr><td><b><?= h($u['username']) ?></b><?= $u['active'] ? '' : ' <span class="badge">off</span>' ?></td><td><?= h($u['name']) ?></td>
        <td class="small muted"><?= $u['last_login'] ? h(fmt_date($u['last_login'], true)) : 'never' ?></td>
        <td><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="login"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
          <input name="name" value="<?= h($u['name']) ?>" placeholder="Name" aria-label="Name">
          <input name="password" type="password" placeholder="New password (optional)" autocomplete="new-password" aria-label="New password">
          <label class="check"><input type="checkbox" name="active" value="1" <?= $u['active'] ? 'checked' : '' ?>> Active</label>
          <button class="btn small">Save</button></form></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
  <form method="post" class="inline-form pt-newlogin"><?= csrf_field() ?><input type="hidden" name="action" value="login">
    <input name="username" required placeholder="Username, e.g. outfitcrew" autocapitalize="none" aria-label="Username">
    <input name="name" placeholder="Person's name" aria-label="Name">
    <input name="password" type="password" required placeholder="Password (8+, letters and numbers)" autocomplete="new-password" aria-label="Password">
    <button class="btn primary small">＋ Add login</button></form>
  <p class="hint">A new password or switching a login off logs that person out at once.</p>
  <?php if ($ph = partner_reset_history($id)): $phs = ['pending' => '⏳ waiting', 'approved' => '✓ approved, not set yet', 'used' => '✓ new password set', 'refused' => '✗ refused', 'expired' => 'expired', 'replaced' => 'replaced by a newer one']; ?>
  <h3 class="small">“Forgot password?” requests</h3>
  <ul class="small muted pm-resethist">
  <?php foreach ($ph as $r): ?><li><?= h(fmt_date($r['created_at'], true)) ?> · <b><?= h($r['username']) ?></b> · <?= h($phs[$r['status']] ?? $r['status']) ?><?= $r['staff'] ? ' · by ' . h($r['staff']) : '' ?> · <?= h(preset_device((string)$r['device'])) ?></li><?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
<section class="panel" id="money" data-ptab="prices"<?= $t === 'prices' ? '' : ' hidden' ?>>
  <h2>Prices &amp; payment <small class="muted">before GST · charged when you accept an order</small></h2>
  <?php $pr = partner_prices($p); $pd = partner_designs($p); ?>
  <form method="post" class="stack" enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="action" value="money">
    <div class="pm-row-fields">
      <label class="field"><span class="lbl">How they pay</span><select name="pay_mode" data-paymode><?php foreach (PARTNER_PAY_MODES as $k => $l): ?><option value="<?= $k ?>" <?= $p['pay_mode'] === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></label>
      <label class="field" data-credit><span class="lbl">Credit limit ₹ <small class="muted">0 = no limit</small></span><input name="credit_limit" inputmode="decimal" value="<?= h((string)(float)$p['credit_limit']) ?>"></label>
      <label class="field" data-credit><span class="lbl">Pay within (days)</span><input name="credit_days" inputmode="numeric" value="<?= (int)$p['credit_days'] ?>"></label>
    </div>
    <div class="pm-row-fields">
      <label class="field"><span class="lbl">Their GSTIN <small class="muted">empty = no GST bill</small></span><input name="gstin" value="<?= h($p['gstin']) ?>" maxlength="15" style="text-transform:uppercase"></label>
      <label class="check"><input type="checkbox" name="gst_add" value="1" <?= $p['gst_add'] ? 'checked' : '' ?>> Add GST on their charges</label>
    </div>
    <label class="check"><input type="checkbox" name="own_blanks" value="1" <?= partner_own_blanks($p) ? 'checked' : '' ?>> Print-only partner (sends their own blank T-shirts)</label>
    <?php $ps = json_decode((string)($p['settings'] ?? '') ?: '{}', true) ?: []; $qrNow = partner_qr_file($p); ?>
    <h3>Payment QR code <small class="muted">shown when their wallet needs a recharge · the GST / non-GST ones are in <a href="<?= h(base_url('admin/partners.php')) ?>">QR codes &amp; WhatsApp</a></small></h3>
    <div class="grid-2">
      <label class="field"><span class="lbl">QR code they see</span><select name="qr"><?php foreach (PARTNER_QR_CHOICES as $k => $l): ?><option value="<?= $k ?>" <?= ($ps['qr'] ?? 'auto') === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></label>
      <?php pm_qr_slot('qr_own', 'Their own QR <small class="muted">upload = use it</small>', 'own_upi', (string)($ps['own_upi'] ?? ''), 'own_upi_name', (string)($ps['own_upi_name'] ?? '')); ?>
    </div>
    <?php $upiNow = partner_upi($p); ?>
    <p class="small"><?= $upiNow ? 'Now showing: a QR to <b>' . h($upiNow['id']) . '</b> (' . h($upiNow['name']) . ') with the amount filled in' : ($qrNow !== '' ? 'Now showing: <a href="' . h(base_url('image.php?f=' . urlencode($qrNow))) . '" target="_blank" rel="noopener">QR picture</a> (they type the amount)' : '<span class="err-text">No QR yet — they get “Recharge on WhatsApp” only.</span> Add the QR codes in QR &amp; WhatsApp.') ?></p>
    <h3>T-shirt price <small class="muted">per piece · empty = your catalog price</small></h3>
    <div class="grid-3 pm-prices">
      <?php foreach (catalog() as $g) foreach ($g['products'] as $cp): $k = $g['gsm'] . '|' . $cp['name']; ?>
        <label class="field"><span class="lbl"><?= h($cp['name'] . ' · ' . $g['gsm']) ?></span><input name="tshirt[<?= h($k) ?>]" inputmode="decimal" value="<?= isset($pr['tshirt'][$k]) ? h((string)$pr['tshirt'][$k]) : '' ?>" placeholder="₹ <?= h((string)(catalog_price($g['gsm'], $cp['name'], 1) ?? '')) ?>"></label>
      <?php endforeach; ?>
    </div>
    <h3>Printing, packing, COD</h3>
    <div class="pm-row-fields">
      <label class="field"><span class="lbl">Printing per piece (leave empty to price by print size: Pocket / A6 / A5 / A4 / A3 / A2, sleeves, neck label)</span><input name="print" inputmode="decimal" value="<?= h((string)$pr['print']) ?>"></label>
      <label class="field"><span class="lbl">Packing per order</span><input name="packing" inputmode="decimal" value="<?= h((string)$pr['packing']) ?>"></label>
      <label class="field"><span class="lbl">COD charge per COD order</span><input name="cod_fee" inputmode="decimal" value="<?= h((string)$pr['cod_fee']) ?>"></label>
    </div>
    <h3>Shipping <small class="muted">per order · Kerala = pincodes 67…, 68…, 69…</small></h3>
    <div class="pm-ship">
      <b></b><b>First piece ₹</b><b>Each further piece in the box ₹</b>
      <span>Kerala</span>
      <input name="ship_first_kl" inputmode="decimal" aria-label="Kerala: first piece" value="<?= $pr['ship_first_kl'] !== null ? h((string)$pr['ship_first_kl']) : '' ?>" placeholder="same as outside">
      <input name="ship_extra_kl" inputmode="decimal" aria-label="Kerala: each extra piece" value="<?= $pr['ship_extra_kl'] !== null ? h((string)$pr['ship_extra_kl']) : '' ?>" placeholder="same as outside">
      <span>Outside Kerala</span>
      <input name="ship_first" inputmode="decimal" aria-label="Outside Kerala: first piece" value="<?= h((string)$pr['ship_first']) ?>">
      <input name="ship_extra" inputmode="decimal" aria-label="Outside Kerala: each extra piece" value="<?= h((string)$pr['ship_extra']) ?>">
    </div>
    <p class="small muted" style="margin:4px 0 8px">Shipping and packing go in boxes of 3 pieces: every new box costs the first-piece price again, each further piece in it the extra price. Kerala ₹60 + ₹20: 1 pc 60 · 2 pcs 80 · 3 pcs 100 · 4 pcs 120 · 7 pcs 180 · 10 pcs 240. Outside ₹80 + ₹20: 4 pcs 160 · 7 pcs 240 · 10 pcs 320.</p>
    <div class="pm-row-fields">
      <label class="field"><span class="lbl">Bulk: weight of one T-shirt (g)</span><input name="bulk_grams" inputmode="decimal" value="<?= h((string)$pr['bulk_grams']) ?>"></label>
      <label class="field"><span class="lbl">Bulk: shipping per kg ₹</span><input name="bulk_kg" inputmode="decimal" value="<?= h((string)$pr['bulk_kg']) ?>"></label>
    </div>
    <p class="small muted" style="margin:0">Bulk orders (to the partner): T-shirts × weight, rounded up to whole kg, × ₹ per kg (e.g. 4 × 300 g = 1.2 kg → 2 kg × ₹60 = ₹120). One order can be changed in Partner orders.</p>
    <?php if ($pd): ?>
      <details><summary class="small">Printing price for a design (if different from the default) · <?= count($pd) ?> designs</summary>
        <div class="grid-3"><?php foreach ($pd as $dd): ?><label class="field"><span class="lbl"><?= h($dd['name']) ?></span><input name="design[<?= (int)$dd['id'] ?>]" inputmode="decimal" value="<?= isset($pr['design'][(string)$dd['id']]) ? h((string)$pr['design'][(string)$dd['id']]) : '' ?>" placeholder="₹ <?= h((string)$pr['print']) ?>"></label><?php endforeach; ?></div></details>
    <?php endif; ?>
    <div class="status-btns"><button class="btn primary">Save prices &amp; payment</button></div>
  </form>
  <script>(function () { var s = document.querySelector('[data-paymode]'); function t() { [].forEach.call(document.querySelectorAll('[data-credit]'), function (c) { c.hidden = s.value !== 'credit'; }); } s.addEventListener('change', t); t(); })();</script>
</section>
<section class="panel" id="shop" data-ptab="shopify"<?= $t === 'shopify' ? '' : ' hidden' ?>>
  <h2>Shopify <small class="muted">their shop sends each order here — no access to their store</small></h2>
  <form method="post" class="stack">
    <?= csrf_field() ?><input type="hidden" name="action" value="shop">
    <label class="check"><input type="checkbox" name="shop_on" value="1" <?= $p['shop_on'] ? 'checked' : '' ?>> Take orders from <?= h($p['name']) ?>’s Shopify</label>
    <div class="grid-2">
      <label class="field"><span class="lbl">Webhook signing key <small class="muted">from their Shopify (step 4)</small></span>
        <input name="shop_secret" value="<?= $p['shop_secret'] !== '' ? '••••••••' : '' ?>" autocomplete="off" placeholder="paste the long code"></label>
      <label class="field"><span class="lbl">Start from order no. <small class="muted">older orders are ignored</small></span>
        <input name="shop_from" value="<?= h((string)($p['shop_from'] ?? '')) ?>" inputmode="numeric" placeholder="e.g. 2700"></label>
    </div>
    <div class="status-btns"><button class="btn primary">Save Shopify settings</button></div>
  </form>
  <?php if ($p['shop_token'] !== ''): ?>
    <div class="field"><span class="lbl">Webhook address <small class="muted">private — only for <?= h($p['name']) ?></small></span>
      <div class="inline-form"><input readonly value="<?= h(shop_webhook_url($p)) ?>" onclick="this.select()" id="shopUrl"><button type="button" class="btn small" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('shopUrl').value); this.textContent='Copied ✓'">Copy</button></div></div>
    <p class="small muted"><?= $p['shop_seen_at'] ? 'Last message from their Shopify: ' . h(fmt_date($p['shop_seen_at'], true)) : 'No message from their Shopify yet.' ?></p>
    <?php if ($slog = shop_log_rows($p)): ?>
    <h3>Messages from their Shopify <small class="muted">latest first — what Looma did with each</small></h3>
    <div class="table-wrap"><table class="table compact pm-shoplog"><thead><tr><th>When</th><th>Shopify order</th><th>What happened</th></tr></thead><tbody>
      <?php foreach ($slog as [$at, $no, $what, $good, $topic]): ?><tr><td class="small"><?= h(fmt_date($at, true)) ?></td><td><?= h($no !== '' ? '#' . $no : '—') ?> <small class="muted"><?= h($topic === 'orders/cancelled' ? 'cancel' : 'new') ?></small></td><td class="<?= $good ? '' : 'err-text' ?>"><?= h($what) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?><p class="small muted">Messages from their Shopify are listed here with what Looma did — none since this list was added. Place a real order in their store to see one.</p>
    <?php endif; ?>
    <?php $shopOrders = q("SELECT ref, status, created_at FROM partner_orders WHERE partner_id = ? AND source <> 'portal' ORDER BY id DESC LIMIT 5", [$id])->fetchAll(); ?>
    <p class="small"><?= $shopOrders ? 'Latest Shopify orders here: ' . implode(' · ', array_map(fn($o) => h($o['ref']) . ' <span class="badge pt-' . h($o['status']) . '">' . h(PARTNER_STATUS[$o['status']] ?? $o['status']) . '</span>', $shopOrders)) . ' — <a href="' . h(base_url('partner_orders.php?partner=' . $id)) . '">open</a>' : 'No Shopify order here yet.' ?></p>
  <?php endif; ?>
  <details class="pt-guide"><summary><b>Steps for <?= h($p['name']) ?></b> (send them this)</summary>
    <ol class="small">
      <li>Shopify Admin → <b>Settings</b> → <b>Notifications</b> → scroll down → <b>Webhooks</b>.</li>
      <li><b>Create webhook</b> → Event: <b>Order creation</b> · Format: <b>JSON</b> · URL: the webhook address above → Save.</li>
      <li>Again: <b>Create webhook</b> → Event: <b>Order cancellation</b> · same URL → Save.</li>
      <li>Copy the line “Your webhooks will be signed with <b>…</b>” code and send it to Looma (it only proves the orders come from their shop).</li>
      <li>Test: place a real order in their store (COD or a 100% discount code) — it shows up in Partner orders. Shopify’s “Send test notification” only checks the connection (its sample order is a cancelled one).</li>
    </ol></details>
  <?php $links = q('SELECT l.*, d.name AS design FROM shop_links l LEFT JOIN designs d ON d.id = l.design_id WHERE l.partner_id = ? ORDER BY l.title', [$id])->fetchAll(); if ($links): ?>
    <h3>Linked Shopify products</h3>
    <div class="table-wrap"><table class="table compact"><thead><tr><th>Shopify product</th><th>Design</th><th>T-shirt</th><th></th></tr></thead><tbody>
    <?php foreach ($links as $l): ?><tr><td><?= h($l['title']) ?></td><td><?= h((string)$l['design']) ?></td><td><?= h($l['gsm'] . ' · ' . $l['product']) ?></td>
      <td><form method="post" onsubmit="return confirm('Remove this link?')"><?= csrf_field() ?><input type="hidden" name="action" value="unlink"><input type="hidden" name="link_id" value="<?= (int)$l['id'] ?>"><button class="btn small ghost">Remove</button></form></td></tr><?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</section>

<?php $pdes = partner_designs($p); $pe = isset($_GET['product']) ? ($_GET['product'] === 'new' ? 'new' : partner_design($p, (int)$_GET['product'])) : null;
  if (($_POST['action'] ?? '') === 'product' && $errors) { $pe = (int)($_POST['design_id'] ?? 0) ? partner_design($p, (int)$_POST['design_id']) : 'new'; }
  $catTs = []; foreach (catalog() as $g) foreach ($g['products'] as $cp) $catTs[$g['gsm'] . '|' . $cp['name']] = ['label' => $cp['name'] . ' · ' . $g['gsm'], 'colours' => array_column($cp['colors'], 'name')]; ?>
<section class="panel" id="products" data-ptab="products"<?= $t === 'products' ? '' : ' hidden' ?>>
  <div class="row-between"><h2>Products <small class="muted">their T-shirts with their design — what they pick in an order</small></h2>
    <?php if (!$pe): ?><a class="btn small primary" href="?id=<?= $id ?>&t=products&product=new">＋ Add product</a><?php endif; ?></div>
  <?php if ($pe): $ev = $pe === 'new' ? ['name' => '', 'gsm' => '', 'product' => '', 'color' => '', 'extra' => []] : $pe;
      $fv = ($_POST['action'] ?? '') === 'product' ? $_POST : ['name' => $ev['name'], 'tshirt' => $ev['product'] !== '' ? $ev['gsm'] . '|' . $ev['product'] : '', 'color' => $ev['color'],
          'print_link' => (string)($ev['extra']['print_link'] ?? ''), 'note' => (string)($ev['extra']['partner_note'] ?? '')];
      $pimgs = $pe === 'new' ? [] : q('SELECT id, filename FROM design_images WHERE design_id = ? ORDER BY id', [(int)$pe['id']])->fetchAll(); ?>
    <form method="post" enctype="multipart/form-data" class="stack pm-product" data-ts="<?= h(json_encode($catTs, JSON_UNESCAPED_UNICODE)) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="product"><input type="hidden" name="design_id" value="<?= $pe === 'new' ? '' : (int)$pe['id'] ?>">
      <h3><?= $pe === 'new' ? 'New product for ' . h($p['name']) : 'Edit “' . h($pe['name']) . '”' ?></h3>
      <div class="pm-row-fields">
        <label class="field"><span class="lbl">Product name <small class="muted">same as on their Shopify, if they use it</small></span><input name="name" required maxlength="150" value="<?= h((string)$fv['name']) ?>"></label>
        <label class="field"><span class="lbl">T-shirt</span><select name="tshirt" required data-pm-ts><option value="">Choose…</option>
          <?php foreach ($catTs as $k => $t): ?><option value="<?= h($k) ?>" <?= ($fv['tshirt'] ?? '') === $k ? 'selected' : '' ?>><?= h($t['label']) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span class="lbl">Colour</span><select name="color" required data-pm-col data-sel="<?= h((string)($fv['color'] ?? '')) ?>"><option value="">Choose the T-shirt first</option></select></label>
      </div>
      <div class="pm-row-fields">
        <label class="field"><span class="lbl">Print file link <small class="muted">Google Drive</small></span><input name="print_link" type="url" value="<?= h((string)($fv['print_link'] ?? '')) ?>" placeholder="https://drive.google.com/…"></label>
        <label class="field"><span class="lbl">Note</span><input name="note" maxlength="2000" value="<?= h((string)($fv['note'] ?? '')) ?>"></label>
        <label class="field"><span class="lbl">Add mock-up photos <small class="muted">stored small</small></span><input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple></label>
      </div>
      <?php if ($pimgs): ?><div class="pm-pics"><?php foreach ($pimgs as $im): ?>
        <label class="pm-pic"><img src="<?= h(base_url('image.php?f=' . urlencode(thumb_path($im['filename'])))) ?>" alt=""><span class="check small"><input type="checkbox" name="remove_img[]" value="<?= (int)$im['id'] ?>"> Remove</span></label>
      <?php endforeach; ?></div><?php endif; ?>
      <?php if (!empty($ev['extra']['shop_colours'])): ?><p class="small muted">Their Shopify colours: <?= h(implode(', ', array_map(fn($k, $v) => $k . ' → ' . $v, array_keys($ev['extra']['shop_colours']), $ev['extra']['shop_colours']))) ?></p><?php endif; ?>
      <div class="status-btns"><button class="btn primary">Save product</button><a class="btn ghost" href="?id=<?= $id ?>&t=products">Cancel</a></div>
    </form>
    <script>(function () { var f = document.querySelector('.pm-product'), T = JSON.parse(f.dataset.ts), ts = f.querySelector('[data-pm-ts]'), c = f.querySelector('[data-pm-col]');
      function fill() { var t = T[ts.value], keep = c.value || c.dataset.sel; c.innerHTML = '<option value="">' + (t ? 'Choose…' : 'Choose the T-shirt first') + '</option>' + (t ? t.colours.map(function (n) { var o = document.createElement('option'); o.textContent = n; if (n === keep) o.setAttribute('selected', ''); return o.outerHTML; }).join('') : ''); }
      ts.addEventListener('change', fill); fill(); })();</script>
  <?php elseif (!$pdes): ?><p class="muted small">No products yet. They create them in their portal (or import from Shopify) — or add one here.</p>
  <?php else: ?>
    <div class="pm-products">
      <?php foreach ($pdes as $d): ?>
        <div class="pm-prod">
          <?php if ($d['images']): ?><img src="<?= h(base_url('image.php?f=' . urlencode(thumb_path($d['images'][0])))) ?>" alt="" loading="lazy"><?php else: ?><span class="pm-noimg">👕</span><?php endif; ?>
          <div><b><?= h($d['name']) ?></b><span class="small muted"><?= $d['product'] !== '' ? h($d['product'] . ' · ' . $d['gsm'] . ' · ' . (count((array)($d['extra']['colours'] ?? [])) > 1 ? implode(', ', $d['extra']['colours']) : $d['color'])) : 'No T-shirt set' ?></span>
            <span class="small"><?= !empty($d['extra']['print_link']) ? '<a href="' . h($d['extra']['print_link']) . '" target="_blank" rel="noopener">Print file ↗</a>' : '<span class="muted">No print file link</span>' ?></span></div>
          <div class="pm-prod-acts"><a class="btn small" href="?id=<?= $id ?>&t=products&product=<?= (int)$d['id'] ?>">Edit</a>
            <form method="post" onsubmit="return confirm('Delete “<?= h(addslashes($d['name'])) ?>”?')"><?= csrf_field() ?><input type="hidden" name="action" value="product_delete"><input type="hidden" name="design_id" value="<?= (int)$d['id'] ?>"><button class="btn small ghost">Delete</button></form></div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>
<script>// Partner tabs without reloading (links still work on their own). Old links: #money → Prices, #shop → Shopify …
(function () {
  var subs = ['details', 'prices', 'shopify'], old = { money: 'prices', shop: 'shopify', products: 'products', logins: 'logins', paysetup: 'prices' };
  function show(k, push) {
    if (!document.querySelector('[data-ptab="' + k + '"]')) return false;
    [].forEach.call(document.querySelectorAll('[data-ptab]'), function (s) { s.hidden = s.dataset.ptab !== k; });
    [].forEach.call(document.querySelectorAll('.pm-ptabs [data-tab]'), function (a) { var on = a.dataset.tab === k || (a.dataset.tab === 'settings' && subs.indexOf(k) >= 0); a.classList.toggle('on', on); if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current'); });
    var sn = document.querySelector('.pm-subtabs'); if (sn) { sn.hidden = subs.indexOf(k) < 0; [].forEach.call(sn.querySelectorAll('[data-tab]'), function (a) { a.classList.toggle('on', a.dataset.tab === k); }); }
    if (push) { var u = new URL(location.href); u.searchParams.set('t', k); u.searchParams.delete('product'); u.hash = ''; history.replaceState(null, '', u); }
    return true;
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest('a[data-tab]'); if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
    var k = a.dataset.tab === 'settings' ? 'details' : a.dataset.tab;
    if (show(k, true)) { e.preventDefault(); window.scrollTo({ top: 0 }); }
  });
  var h = location.hash.slice(1); if (old[h]) show(old[h], false);
})();</script>
<?php else: ?>
<div class="page-head">
  <div><h1>Partners <small class="muted">print on demand</small></h1>
    <p class="muted small">QR codes partners scan to pay Looma, the Looma WhatsApp for their questions and their tutorial video.</p></div>
  <div class="actions"><a class="btn primary" href="?new=1">＋ Add partner</a></div>
</div>
<?php partner_admin_tabs('payments'); ?>
<?php if ($errors): ?><div class="alert err"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>
<section class="panel" id="paysetup">
  <h2>QR codes &amp; WhatsApp <small class="muted">QR codes they scan to recharge · Looma WhatsApp for their questions</small></h2>
  <form method="post" enctype="multipart/form-data" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="pay_setup">
    <div class="pm-row-fields">
      <?php foreach (['gst' => 'For partners with GST', 'nogst' => 'For partners without GST'] as $kind => $label): $cur = (string)setting('partner_qr_' . $kind, ''); ?>
        <div class="pm-qrslot"><b><?= h($label) ?></b>
          <?php pm_qr_slot('qr_' . $kind, 'Upload QR picture <small class="muted">its UPI ID is read by itself</small>', 'upi_' . $kind, (string)setting('partner_upi_' . $kind, PARTNER_UPI_DEFAULTS[$kind][0]), 'upi_' . $kind . '_name', (string)setting('partner_upi_' . $kind . '_name', PARTNER_UPI_DEFAULTS[$kind][1])); ?>
          <?php if ($cur !== ''): ?><a href="<?= h(base_url('image.php?f=' . urlencode($cur))) ?>" target="_blank" rel="noopener"><img class="pm-qr" src="<?= h(base_url('image.php?f=' . urlencode($cur))) ?>" alt="<?= h($label) ?> QR"></a><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <label class="field"><span class="lbl">Looma WhatsApp for partners</span><input name="partner_whatsapp" value="<?= h((string)setting('partner_whatsapp', '')) ?>" inputmode="tel" placeholder="<?= h(setting('slip_ret_phone', '') ?: '10-digit mobile') ?>"></label>
      <label class="field"><span class="lbl">Joining amount for new sign-ups (₹) <small class="muted">paid by UPI after signing up, goes to their wallet · 0 = none</small></span><input name="partner_join_fee" inputmode="decimal" value="<?= h((string)setting('partner_join_fee', '1000')) ?>"></label>
      <label class="field"><span class="lbl">Partner tutorial video (YouTube or video link)</span><input name="partner_help_video" type="url" value="<?= h((string)setting('partner_help_video', '')) ?>" placeholder="https://youtu.be/…"></label>
    </div>
    <p class="small muted" style="margin:0">With a UPI ID, partners see a QR with the amount they type already in it (and “Pay in UPI app” on a phone). No UPI ID → your QR picture as it is. A partner with a GSTIN gets the GST one, others the non-GST one — change it for one partner in their Prices &amp; payment.</p>
    <div class="status-btns"><button class="btn primary">Save</button></div>
  </form>
</section>
<?php endif; ?>
<script src="<?= h(base_url('assets/vendor/jsQR.js')) ?>"></script>
<script src="<?= h(base_url('assets/vendor/jsQR.js')) ?>"></script>
<script>// Upload a QR picture → read its UPI ID and name into the boxes next to it (so partners get the amount filled in).
document.addEventListener('change', function (e) {
  var f = e.target.closest('[data-qr-read]'); if (!f || !f.files[0] || !window.jsQR) return;
  var slot = f.closest('.pm-qrfields'), msg = slot.querySelector('.pm-qrmsg'), img = new Image(), url = URL.createObjectURL(f.files[0]);
  img.onload = function () {
    var res = null;
    for (var size of [1000, 1600, 600]) {
      var k = Math.min(1, size / Math.max(img.width, img.height)), c = document.createElement('canvas');
      c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
      var x = c.getContext('2d'); x.drawImage(img, 0, 0, c.width, c.height);
      res = jsQR(x.getImageData(0, 0, c.width, c.height).data, c.width, c.height); if (res) break;
    }
    URL.revokeObjectURL(url);
    var m = res && /^upi:\/\/pay\?(.*)$/i.exec(res.data.trim());
    if (!m) { msg.textContent = res ? 'This QR is not a UPI payment QR — it is shown as it is.' : 'Could not read the QR — type the UPI ID, or it is shown as a picture.'; msg.className = 'pm-qrmsg small err-text'; slot.querySelector('[data-upi-id]').value = ''; return; }
    var q = new URLSearchParams(m[1]);
    slot.querySelector('[data-upi-id]').value = q.get('pa') || '';
    if (q.get('pn')) slot.querySelector('[data-upi-name]').value = q.get('pn');
    msg.textContent = '✓ Read from the QR: ' + (q.get('pa') || '') + (q.get('pn') ? ' · ' + q.get('pn') : '') + ' — press Save.'; msg.className = 'pm-qrmsg small ok-text';
  };
  img.src = url;
});</script>
<?php require __DIR__ . '/../inc/footer.php'; ?>
