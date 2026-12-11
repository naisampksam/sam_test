<?php
// Partner: send a new order (few taps: pick the design picture, colour, + on sizes), see where an order is,
// change or cancel it while Looma has not accepted it yet, or order the same T-shirts again.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partner_money.php';
require __DIR__ . '/../inc/partner_stock.php';
require __DIR__ . '/../inc/partner_extras.php';
require __DIR__ . '/../inc/partner_ui.php';

$pu = require_partner();
$p = $pu['partner'];
$id = (int)($_GET['id'] ?? 0);
$po = $id ? partner_order($id, (int)$p['id']) : null;
if ($id && !$po) {
    http_response_code(404);
    exit('Order not found.');
}
$errors = [];
$in = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'change' && $po) {
        $err = partner_change_request($pu, $id, (string)($_POST['change'] ?? ''));
        flash($err ?? 'Change request sent. Looma will reply here.', $err ? 'err' : 'ok');
        redirect('partner/order.php?id=' . $id);
    }
    if (($_POST['action'] ?? '') === 'prints' && $po) {
        // a Shopify order: the partner chooses the print sizes before Looma can take it
        require_once __DIR__ . '/../inc/shopify.php';
        $pe = partner_order_set_prints($pu, $id, $_POST);
        flash($pe ? implode("\n", $pe) : '✓ Print sizes saved — ' . $po['ref'] . ' goes to Looma now.', $pe ? 'err' : 'ok');
        redirect('partner/order.php?id=' . $id . ($pe ? '&prints=1#prints' : ''));
    }
    if ($po && $po['source'] !== 'portal') {
        flash('This order came from your Shopify — change or cancel it there.', 'err');
        redirect('partner/order.php?id=' . $id);
    }
    if (($_POST['action'] ?? '') === 'cancel' && $po) {
        $ok = partner_order_cancel($pu, $id);
        flash($ok ? $po['ref'] . ' cancelled.' : 'Looma has already accepted this order. Call or WhatsApp us to change it.', $ok ? 'ok' : 'err');
        redirect('partner/order.php?id=' . $id);
    }
    [$newId, $errors] = partner_order_save($pu, $po ? $id : null, $_POST);
    if (!$errors) {
        $saved = partner_order((int)$newId, (int)$p['id']);
        // Wallet / pay in advance without enough money: the order waits, and a pop-up asks to recharge.
        $short = 0.0;
        if (partner_prepays($p)) {
            [, $sq] = partner_quote($p, $saved['items'], (string)$saved['payment_type'], partner_dest($saved));
            $short = round((float)$sq['total'] - (partner_account($p)['balance'] - partner_held($p, (int)$newId)['amount']), 2); // earlier waiting orders come first
        }
        flash($po ? $saved['ref'] . ' updated.' : ($short > 0.004 ? $saved['ref'] . ' saved. It goes to Looma once your wallet has the money.'
            : '✓ ' . $saved['ref'] . ' sent to Looma. Follow it here: accepted → printing → shipped.'));
        redirect('partner/order.php?id=' . $newId . ($short > 0.004 ? '&recharge=1' : ''));
    }
    $in = $_POST;
}

$designs = partner_designs($p);
$byId = [];
foreach ($designs as $d) {
    $byId[(int)$d['id']] = $d;
}
$editing = !$po || ($po['status'] === 'new' && $po['source'] === 'portal' && (!empty($_GET['edit']) || $errors));

// ---------------------------------------------------------------- one order
if (!$editing):
    $o = $po['order_id'] ? get_order((int)$po['order_id']) : null;
    [$label, $cls, $detail] = partner_order_stage($po, $o);
    $pcs = array_sum(array_column($po['items'], 'qty'));
    partner_head($po['ref'], 'orders', $pu); ?>
<a class="pt-back" href="<?= h(base_url('partner/index.php')) ?>">‹ Orders</a>
<div class="pt-head">
  <div><h1 class="pt-title"><?= h($po['ref']) ?></h1><p class="pt-sub"><?= h($po['ship_name']) ?> · <?= plural((int)$pcs, 'T-shirt') ?> · sent <?= h(fmt_date($po['created_at'], true)) ?></p></div>
  <span class="pt-pill s-<?= h($cls) ?>"><?= h($label) ?></span>
</div>
<?php if (!empty($po['bulk'])): ?><p class="pt-sub">📦 Bulk order — delivered to you</p><?php endif; ?>
<?php if ($po['status'] === 'new' && $po['source'] === 'portal'): ?>
  <div class="pt-wait-acts"><span>Looma hasn’t accepted it yet — you can still change or cancel it.</span>
    <div><a class="pt-btn tinted pt-small" href="?id=<?= $id ?>&edit=1">✎ Change</a>
    <form method="post" onsubmit="return confirm('Cancel <?= h($po['ref']) ?>?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="pt-btn plain danger pt-small">✕ Cancel order</button></form></div></div>
<?php endif; ?>

<?php if ($po['status'] === 'new' && $po['source'] !== 'portal'):
    require_once __DIR__ . '/../inc/shopify.php';
    if (shop_needs_print($po) || !empty($_GET['prints'])): ?>
  <form method="post" class="pt-card pt-setprints" id="prints"><?= csrf_field() ?><input type="hidden" name="action" value="prints">
    <h2 class="pt-h2">🖨 Choose the print sizes</h2>
    <p class="pt-sub">This order came from your Shopify. Pick front, back and sleeve for each T-shirt — Looma takes the order after that. “No print” on all = plain T-shirt. They are saved on the product, so its next Shopify orders come ready.</p>
    <?php foreach ($po['items'] as $i => $it): if (($it['src'] ?? 'new') === 'return' || !empty($it['fixed'])) continue; ?>
      <div class="pt-setp-row"><b><?= h($it['design']) ?></b> <small><?= h(trim($it['color'] . ' · ' . $it['size'], ' ·')) ?> × <?= (int)$it['qty'] ?></small>
        <?= partner_print_pickers('p[' . (int)$i . ']', !empty($it['pset']) ? $it : (isset($byId[(int)$it['design_id']]) ? partner_design_usual($byId[(int)$it['design_id']]) : [])) ?></div>
    <?php endforeach; ?>
    <button class="pt-btn filled wide">Save print sizes</button>
  </form>
    <?php else: ?>
  <p class="pt-sub"><a href="?id=<?= $id ?>&prints=1#prints">✎ Change the print sizes</a></p>
    <?php endif; ?>
<?php endif; ?>

<?php if (in_array($po['status'], ['rejected', 'cancelled'], true)): ?>
  <div class="pt-note err"><b><?= h($label) ?></b><?= $po['reason'] !== '' ? ' — ' . h($po['reason']) : '' ?></div>
<?php else: ?>
  <ol class="pt-steps" aria-label="Progress">
    <?php foreach (partner_steps($po, $o) as [$sl, $done]): ?><li class="<?= $done ? 'done' : '' ?>"><span></span><?= h($sl) ?></li><?php endforeach; ?>
  </ol>
  <?php if (($po['label_file'] ?? '') !== ''): ?><p class="pt-hint pt-label-now">🏷 Your courier label is with this order — <a href="<?= h(partner_img($po['label_file'], false)) ?>" target="_blank" rel="noopener">open it</a></p><?php endif; ?>
  <?php if ($o && $o['shipped']): ?>
    <section class="pt-card pt-track">
      <div><small>Shipped with <?= h($o['courier'] ?: 'courier') ?></small><b class="mono"><?= h($o['tracking_no'] ?: '—') ?></b></div>
      <?php if ($o['tracking_no'] !== ''): ?><button type="button" class="pt-btn tinted" data-copy="<?= h($o['tracking_no']) ?>">Copy tracking</button><?php endif; ?>
    </section>
    <?php if (!$po['bulk']): $tUrl = partner_track_url((int)$po['id']); ?>
    <div class="pt-share">
      <a class="pt-btn filled wide" href="<?= h(partner_track_wa($p, $po, $o)) ?>" target="_blank" rel="noopener">📤 Send tracking to <?= h(explode(' ', trim((string)$po['ship_name']))[0]) ?> on WhatsApp</a>
      <div class="pt-share-more"><button type="button" class="pt-btn tinted pt-small" data-share="<?= h($tUrl) ?>" data-share-text="<?= h(partner_track_message($p, $po, $o)) ?>">Share link…</button>
        <a class="pt-btn plain pt-small" href="<?= h($tUrl) ?>" target="_blank" rel="noopener">Open tracking page</a></div>
    </div>
    <?php endif; ?>
  <?php elseif ($detail !== ''): ?><p class="pt-sub"><?= h($detail) ?></p><?php endif; ?>
<?php endif; ?>

<div class="pt-cols"><div class="pt-col">
<h2 class="pt-h2">T-shirts</h2>
<section class="pt-card pt-list">
  <?php foreach ($po['items'] as $it): $d = $byId[(int)$it['design_id']] ?? null; ?>
    <div class="pt-row"><?php if ($d && $d['images']): ?><img class="pt-thumb" src="<?= h(partner_img($d['images'][0])) ?>" alt="" loading="lazy"><?php else: ?><span class="pt-thumb">👕</span><?php endif; ?>
      <span class="pt-row-main"><b><?= h($it['design']) ?></b><small><?= h($it['product'] . ' · ' . $it['gsm'] . ' · ' . $it['color']) ?><?= ($it['src'] ?? 'new') !== 'new' ? ' · ' . h(PARTNER_SRC[$it['src']] ?? '') : '' ?></small><?php if (($pt = partner_print_text($it)) !== ''): ?><small class="pt-ptext">🖨 <?= h($pt) ?></small><?php endif; ?></span>
      <span class="pt-row-end"><b><?= h($it['size']) ?></b> × <?= (int)$it['qty'] ?></span></div>
  <?php endforeach; ?>
</section>

<?php if (!in_array($po['status'], ['rejected', 'cancelled'], true) && partner_order_ready_safe($po)):
    $bill = $po['bill_id'] ? get_bill((int)$po['bill_id']) : null;
    [$qlines, $qt] = partner_quote($p, $po['items'], (string)$po['payment_type'], partner_dest($po));
    $total = $bill ? (float)$bill['total'] : (float)$qt['total'];
    $acct = partner_account($p); ?>
<h2 class="pt-h2">Cost<?= $bill ? '' : ' (when Looma accepts)' ?></h2>
<section class="pt-card pt-list pt-cost">
  <?php foreach ($qlines as $ql): ?><div class="pt-row"><span class="pt-row-main"><span><?= h($ql['description']) ?></span></span><span class="pt-row-end"><small><?= (float)$ql['qty'] != 1 ? h(qty_fmt($ql['qty'])) . ' × ₹' . h(inr_number((float)$ql['rate'], 2)) : '' ?></small> ₹<?= h(inr_number((float)$ql['amount'], 2)) ?></span></div><?php endforeach; ?>
  <?php if ((float)$qt['tax_total'] > 0): ?><div class="pt-row"><span class="pt-row-main"><span>GST</span></span><span class="pt-row-end">₹<?= h(inr_number((float)$qt['tax_total'], 2)) ?></span></div><?php endif; ?>
  <div class="pt-row tot"><span class="pt-row-main"><b>Total</b></span><span class="pt-row-end"><b>₹<?= h(inr_number($total, 2)) ?></b><?= $bill ? '<small>' . ((float)$bill['paid'] >= (float)$bill['total'] - 0.005 ? 'Paid' : 'Due') . '</small>' : '' ?></span></div>
</section>
<?php $heldBefore = $po['status'] === 'new' ? partner_held($p, $id) : ['amount' => 0.0, 'n' => 0]; $freeFor = round($acct['balance'] - $heldBefore['amount'], 2);
  if ($po['status'] === 'new' && partner_prepays($p) && $freeFor < $total - 0.004):
    $need = round($total - $freeFor, 2); ?>
  <?php if (($acct['pending_in'] ?? 0) > 0): ?>
  <div class="pt-note pt-paysent" role="status">💳 <b>Your payment of ₹<?= h(inr_number((float)$acct['pending_in'], 2)) ?> is with Looma for checking.</b> This order goes ahead by itself once it is confirmed<?= (float)$acct['pending_in'] < $need - 0.004 ? ' — it is still ₹' . h(inr_number($need - (float)$acct['pending_in'], 2)) . ' short, so recharge the rest.' : '.' ?></div>
  <?php endif; ?>
  <?php if (($acct['pending_in'] ?? 0) < $need - 0.004): ?>
  <section class="pt-card pt-recharge">
    <b>Recharge ₹<?= h(inr_number(partner_round_up($need))) ?> to send this order</b>
    <span class="pt-sub"><?= $acct['balance'] < 0 ? 'You owe ₹' . h(inr_number(-$acct['balance'], 2)) : 'Wallet ₹' . h(inr_number($acct['balance'], 2)) ?><?= $heldBefore['n'] ? ' · ₹' . h(inr_number($heldBefore['amount'], 2)) . ' held for your earlier waiting order' . ($heldBefore['n'] === 1 ? '' : 's') : '' ?> · this order ₹<?= h(inr_number($total, 2)) ?>. Looma accepts it once the money is in your wallet.</span>
    <div class="pt-recharge-acts"><a class="pt-btn filled" href="#" data-recharge>Recharge now</a>
      <a class="pt-btn tinted" href="<?= h(base_url('partner/money.php?po=' . $id)) ?>">I already paid</a></div>
  </section>
  <?php endif; ?>
  <?php partner_recharge_dialog($p, $need, $total, $freeFor, $po['ref'], $id, !empty($_GET['recharge'])); ?>
<?php endif; endif; ?>

</div><div class="pt-col">
<h2 class="pt-h2">Customer</h2>
<section class="pt-card pt-kv">
  <div><small>Name</small><b><?= h($po['ship_name']) ?></b></div>
  <div><small>Mobile</small><a href="tel:<?= h($po['ship_phone']) ?>"><?= h($po['ship_phone']) ?></a><?= $po['ship_phone2'] !== '' ? ' · ' . h($po['ship_phone2']) : '' ?></div>
  <div><small>Address</small><span><?= nl2br(h($po['ship_address'])) ?><?= $po['landmark'] !== '' ? '<br>Landmark: ' . h($po['landmark']) : '' ?><br><b><?= h($po['ship_pincode']) ?></b></span></div>
  <div><small>Payment</small><span><?= $po['payment_type'] === 'cod' ? 'Cash on delivery · ₹' . h(inr_number((float)$po['cod_amount'])) : 'Prepaid' ?><?= $po['urgent'] ? ' · ⚡ Urgent' : '' ?><?= $po['courier'] !== '' ? ' · ' . h($po['courier']) : '' ?></span></div>
  <?php if ($po['notes'] !== ''): ?><div><small>Note</small><span><?= nl2br(h($po['notes'])) ?></span></div><?php endif; ?>
</section>

<?php if ($po['change_state'] !== ''): ?>
  <h2 class="pt-h2">Change request</h2>
  <section class="pt-card pt-kv">
    <div><small>You asked</small><span><?= nl2br(h((string)$po['change_req'])) ?></span></div>
    <div><small>Looma</small><span><b><?= ['open' => 'Looking at it…', 'done' => '✓ Done', 'declined' => 'Not possible'][$po['change_state']] ?? '' ?></b><?= $po['change_reply'] !== '' ? ' — ' . h($po['change_reply']) : '' ?></span></div>
  </section>
<?php endif; ?>
<?php if ($po['status'] === 'accepted' && !($o['shipped'] ?? 0) && $po['change_state'] !== 'open'): ?>
  <details class="pt-more"><summary>Request a change</summary>
    <form method="post" class="pt-form-block"><?= csrf_field() ?><input type="hidden" name="action" value="change">
      <div class="pt-card pt-fields"><label class="tall"><span>What should change</span><textarea name="change" rows="3" required maxlength="1000" placeholder="e.g. size M instead of L, new address…"></textarea></label></div>
      <button class="pt-btn filled wide">Send to Looma</button></form></details>
<?php endif; ?>
<div class="pt-actions">
  <?php if ($po['source'] === 'portal'): ?><a class="pt-btn tinted" href="<?= h(base_url('partner/order.php?new=1&again=' . $id)) ?>">↻ Order these again</a><?php endif; ?>
  <?php if ($po['status'] === 'new' && $po['source'] !== 'portal'): ?><p class="pt-sub">From your Shopify — to change or cancel it, do it in Shopify.</p>
  <?php endif; ?>
</div>
</div></div>
<script src="<?= h(asset('assets/partner_upload.js')) ?>"></script>
<?php partner_foot(); exit; endif;

// ---------------------------------------------------------------- new order / change
$blank = ['ship_name' => '', 'ship_phone' => '', 'ship_phone2' => '', 'ship_address' => '', 'landmark' => '', 'ship_pincode' => '', 'ship_email' => '',
    'payment_type' => 'prepaid', 'cod_amount' => '', 'courier' => '', 'urgent' => 0, 'notes' => ''];
$v = $in ?? ($po ?: $blank);
if ($in !== null) {
    $lines = array_values((array)($in['lines'] ?? []));
} elseif ($po) {
    $lines = partner_lines($po['items']);
} elseif (!empty($_GET['again']) && ($ag = partner_order((int)$_GET['again'], (int)$p['id']))) {
    $lines = partner_lines($ag['items']);
    // the same customer (or “To me”) and payment, ready to send again
    $v = array_intersect_key($ag, $blank + ['bulk' => 0]) + $blank;
} elseif (!empty($_GET['stock']) && ($st = q('SELECT * FROM partner_stock WHERE id = ? AND partner_id = ? AND qty > 0', [(int)$_GET['stock'], $p['id']])->fetch())) {
    $lines = [['design_id' => (int)$st['design_id'], 'tshirt' => $st['gsm'] . '|' . $st['product'], 'color' => $st['color'], 'qty' => [$st['size'] => 1], 'src' => $st['kind']]];
} else {
    $lines = [['design_id' => (int)($_GET['design'] ?? 0), 'tshirt' => '', 'color' => '', 'qty' => []]];
}
// from Customers: their saved name and address
if (!$po && $in === null && !empty($_GET['cust']) && ($cu = partner_customer_lookup($p, (string)$_GET['cust']))) {
    $v = ['ship_phone' => preg_replace('/\D/', '', (string)$_GET['cust'])] + $cu + $blank;
}
partner_head($po ? 'Change ' . $po['ref'] : 'New order', $po ? 'orders' : 'new', $pu);
?>
<?php if ($po): ?><a class="pt-back" href="?id=<?= $id ?>">‹ <?= h($po['ref']) ?></a><?php else: ?><a class="pt-back" href="<?= h(base_url('partner/index.php')) ?>" data-leave>‹ Orders</a><?php endif; ?>
<div class="pt-head"><h1 class="pt-title"><?= $po ? 'Change ' . h($po['ref']) : 'New order' ?></h1>
<?php if (!$po && $designs): ?><a class="pt-btn tinted pt-small" href="<?= h(base_url('partner/bulk.php')) ?>" data-leave>📄 Upload Excel</a><?php endif; ?></div>
<?php if (!$po && partner_prepays($p)): $wa = partner_account($p); $wal = $wa['free']; ?>
  <div class="pt-wallet<?= $wal <= 0 ? ' low' : '' ?>"><span>👛 Wallet <b>₹<?= h(inr_number(max(0, $wal), 2)) ?></b><?= $wa['held_n'] ? ' <small>(₹' . h(inr_number($wa['held'], 2)) . ' held for ' . $wa['held_n'] . ' waiting order' . ($wa['held_n'] === 1 ? '' : 's') . ')</small>' : '' ?></span>
    <a href="<?= h(base_url('partner/money.php#recharge')) ?>">Recharge</a></div>
<?php endif; ?>
<?php if ($errors): ?><div class="pt-note err" role="alert"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>
<?php if (!$designs): ?>
  <div class="pt-empty"><div class="pt-empty-ico">🎨</div><b>Save your first product</b><p>Choose the T-shirt, colour and make its mock-up once — then every order is a few taps.</p>
    <a class="pt-btn filled" href="<?= h(base_url('partner/designs.php?new=1')) ?>">＋ Create your product</a></div>
<?php partner_foot(); exit; endif; ?>

<?php $draftOk = !$po && $in === null && empty($_GET['again']) && empty($_GET['stock']) && empty($_GET['design']) && empty($_GET['cust']); ?>
<form method="post" class="pt-form" id="ptForm" novalidate data-draft-key="looma_pt_draft_<?= (int)$p['id'] ?>_<?= (int)$pu['id'] ?>"<?= $draftOk ? ' data-draft="1"' : (!$po ? ' data-draft="save"' : '') ?>
      data-catalog="<?= h(json_encode(catalog(), JSON_UNESCAPED_UNICODE)) ?>"
      data-designs="<?= h(json_encode(array_map(fn($d) => ['id' => (int)$d['id'], 'name' => $d['name'], 'thumb' => $d['images'] ? partner_img($d['images'][0]) : '', 'tshirt' => $d['product'] !== '' ? $d['gsm'] . '|' . $d['product'] : '', 'color' => $d['color'], 'usual' => partner_design_usual($d), 'opts' => (object)partner_design_options($d), 'fixed' => partner_design_fixed($d) ? design_print_text($d) : ''], $designs), JSON_UNESCAPED_UNICODE)) ?>"
      data-pick="<?= h(partner_print_pickers('lines[__N__]')) ?>"
      data-me="<?= h(json_encode(['ship_name' => $p['name'], 'ship_phone' => $p['phone'], 'ship_address' => (string)$p['ret_address'], 'ship_pincode' => $p['ret_pincode'], 'ship_email' => $p['email']], JSON_UNESCAPED_UNICODE)) ?>"
      data-lines="<?= h(json_encode($lines, JSON_UNESCAPED_UNICODE)) ?>" data-stock="<?= h(json_encode(array_merge(partner_stock_map((int)$p['id']), partner_own_blanks($p) ? [] : ['blank' => (object)[]]), JSON_UNESCAPED_UNICODE)) ?>" data-lookup="<?= h(base_url('partner/customer.php')) ?>" data-newdesign="<?= h(base_url('partner/designs.php?new=1')) ?>" data-quote="<?= h(base_url('partner/quote.php')) ?>">
  <?= csrf_field() ?>

  <div class="pt-cols"><div class="pt-col">
  <h2 class="pt-h2">T-shirts</h2>
  <div id="ptLines"></div>
  <button type="button" class="pt-btn tinted wide" id="ptAddLine">＋ Add another product</button>

  </div><div class="pt-col">
  <h2 class="pt-h2">Deliver to</h2>
  <div class="pt-seg pt-dest" role="radiogroup" aria-label="Deliver to">
    <label><input type="radio" name="bulk" value="0" <?= empty($v['bulk']) ? 'checked' : '' ?>><span>My customer</span></label>
    <label><input type="radio" name="bulk" value="1" <?= !empty($v['bulk']) ? 'checked' : '' ?>><span>To me</span></label>
  </div>
  <p class="pt-hint pt-bulk-only" <?= empty($v['bulk']) ? 'hidden' : '' ?>>Sent to you — your saved address is filled in; change it if needed. Prepaid; shipping goes by weight.</p>
  <section class="pt-card pt-fields">
    <label><span>Mobile</span><input name="ship_phone" value="<?= h($v['ship_phone']) ?>" inputmode="tel" autocomplete="off" placeholder="10-digit mobile" required></label>
    <p class="pt-hint" id="ptKnown" hidden></p>
    <label><span>Name</span><input name="ship_name" value="<?= h($v['ship_name']) ?>" autocomplete="off" required></label>
    <label class="tall"><span>Address</span><textarea name="ship_address" rows="3" required placeholder="House, street, area, city"><?= h($v['ship_address']) ?></textarea></label>
    <label><span>Landmark</span><input name="landmark" value="<?= h($v['landmark']) ?>" placeholder="Optional"></label>
    <label><span>Pincode</span><input name="ship_pincode" value="<?= h($v['ship_pincode']) ?>" inputmode="numeric" maxlength="6" required></label>
  </section>
  <details class="pt-more" <?= $v['ship_phone2'] !== '' || $v['ship_email'] !== '' ? 'open' : '' ?>><summary>Second mobile, email</summary>
    <section class="pt-card pt-fields">
      <label><span>2nd mobile</span><input name="ship_phone2" value="<?= h($v['ship_phone2']) ?>" inputmode="tel"></label>
      <label><span>Email</span><input name="ship_email" type="email" value="<?= h($v['ship_email']) ?>"></label>
    </section></details>

  <h2 class="pt-h2">Payment</h2>
  <div class="pt-seg" role="radiogroup">
    <label><input type="radio" name="payment_type" value="prepaid" <?= ($v['payment_type'] ?? '') !== 'cod' ? 'checked' : '' ?>><span>Prepaid</span></label>
    <label class="pt-cust-only"><input type="radio" name="payment_type" value="cod" <?= ($v['payment_type'] ?? '') === 'cod' ? 'checked' : '' ?>><span>Cash on delivery</span></label>
  </div>
  <section class="pt-card pt-fields pt-cod" <?= ($v['payment_type'] ?? '') === 'cod' ? '' : 'hidden' ?>>
    <label><span>Collect ₹</span><input name="cod_amount" inputmode="decimal" value="<?= h((string)($v['cod_amount'] ?? '')) ?>" placeholder="Amount the courier collects"></label>
  </section>
  <details class="pt-more" <?= $v['courier'] !== '' || $v['notes'] !== '' ? 'open' : '' ?>><summary>Courier, note for Looma</summary>
    <section class="pt-card pt-fields">
      <label><span>Courier</span><input name="courier" value="<?= h($v['courier']) ?>" list="dl_pt_courier" placeholder="Looma chooses"></label>
      <label class="tall"><span>Note</span><textarea name="notes" rows="2" placeholder="Anything Looma should know"><?= h($v['notes']) ?></textarea></label>
    </section></details>
  <?php $curLabel = (string)($po['label_file'] ?? ''); $tmpLabel = (int)($in['tmp_label'] ?? 0); ?>
  <h2 class="pt-h2">Courier label <small>Booked the courier yourself? Add its label — Looma puts it on the parcel.</small></h2>
  <?php if ($curLabel !== ''): ?>
    <p class="pt-hint pt-label-now">🏷 Label added — <a href="<?= h(partner_img($curLabel, false)) ?>" target="_blank" rel="noopener">open it</a>
      <label class="pt-label-rm"><input type="checkbox" name="label_remove" value="1"> Remove</label></p>
  <?php endif; ?>
  <?php if ($tmpLabel): ?><p class="pt-hint pt-label-now">🏷 Label added ✓<input type="hidden" name="tmp_label" value="<?= $tmpLabel ?>"></p><?php endif; ?>
  <label class="pt-drop pt-labeldrop">
    <input type="file" accept="application/pdf,image/jpeg,image/png,image/webp" data-up="<?= h(base_url('partner/upload_temp.php')) ?>" data-up-kind="label" data-up-name="tmp_label" data-up-list="#ptLabelUp" data-up-max="1">
    <span class="pt-drop-empty"><span class="pt-empty-ico">🏷</span><b><?= $curLabel !== '' || $tmpLabel ? 'Change the courier label' : 'Add courier label' ?></b><small>PDF or photo · only if you booked the courier</small></span>
  </label>
  <div class="pt-ups" id="ptLabelUp" hidden></div>
  <datalist id="dl_pt_courier"><?php foreach (couriers() as $c): ?><option value="<?= h($c) ?>"><?php endforeach; ?></datalist>
  <?php if ($errors && preg_grep('/already sent today/', $errors)): ?>
    <section class="pt-card pt-fields"><label class="pt-switch"><span>Yes, send it again (a second order)</span><input type="checkbox" name="dup_ok" value="1" role="switch"><i></i></label></section>
  <?php endif; ?>

  </div></div>
  <div class="pt-dock">
    <span class="pt-dock-sum"><span id="ptCount">0 T-shirts</span><button type="button" id="ptTotal" class="pt-totalbtn" aria-live="polite" aria-haspopup="dialog" title="See the full bill"></button></span>
    <button class="pt-btn filled" id="ptSend"><?= $po ? 'Save changes' : 'Send order' ?></button>
  </div>
</form>
<script src="<?= h(asset('assets/partner_upload.js')) ?>"></script>
<script src="<?= h(asset('assets/partner.js')) ?>"></script>
<?php partner_foot(); ?>
