<?php
// Orders sent by print-on-demand partners: check, then ✓ Accept (becomes a normal order) or ✗ Not accept (with why).
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/shopify.php';
require __DIR__ . '/inc/partner_money.php';
require __DIR__ . '/inc/partner_stock.php';
require_once __DIR__ . '/inc/bank.php';

require_login();
if (!cap('create') && !cap('partners')) {
    http_response_code(403);
    exit('You are not allowed to accept partner orders (needs “Create new orders”).');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ids = array_map('intval', (array)($_POST['ids'] ?? [$_POST['id'] ?? 0]));
    if (($_POST['action'] ?? '') === 'accept') {
        $made = [];
        $fail = [];
        foreach ($ids as $pid) {
            $po = partner_order($pid);
            [$oid, $errs] = partner_order_accept($pid, !empty($_POST['override']));
            if ($oid) {
                $made[] = ($po['ref'] ?? '') . ' → ' . order_no($oid);
            } else {
                $fail[] = ($po['ref'] ?? '#' . $pid) . ': ' . implode(' ', $errs);
            }
        }
        if ($made) {
            flash('Accepted: ' . implode(', ', $made) . ($fail ? "\nNot done: " . implode("\n", $fail) : ''), $fail ? 'err' : 'ok');
        } else {
            flash('Not done: ' . implode("\n", $fail), 'err');
        }
    } elseif (($_POST['action'] ?? '') === 'bulkship') {
        $err = partner_bulk_ship_save((int)$ids[0], (string)($_POST['bulk_ship'] ?? ''));
        flash($err ?? 'Shipping by weight saved.', $err ? 'err' : 'ok');
    } elseif (($_POST['action'] ?? '') === 'rto') {
        $err = partner_rto((int)$ids[0]);
        flash($err ?? 'Marked as returned. The T-shirts are in the partner’s return stock; no COD is expected.', $err ? 'err' : 'ok');
    } elseif (($_POST['action'] ?? '') === 'link') {
        $err = shop_link_save((int)($_POST['partner_id'] ?? 0), (string)($_POST['title'] ?? ''), (int)($_POST['design_id'] ?? 0), (string)($_POST['tshirt'] ?? ''));
        flash($err ?? 'Linked. Every order with this Shopify product now uses that design.', $err ? 'err' : 'ok');
    } elseif (($_POST['action'] ?? '') === 'fix') {
        $err = shop_fix_items((int)$ids[0], (array)($_POST['fix'] ?? []));
        flash($err ?? 'Saved.', $err ? 'err' : 'ok');
    } elseif (in_array($_POST['action'] ?? '', ['change_done', 'change_declined'], true)) {
        $ok = partner_change_answer((int)$ids[0], $_POST['action'] === 'change_done' ? 'done' : 'declined', (string)($_POST['reply'] ?? ''));
        flash($ok ? 'Answered. The partner sees it.' : 'Already answered.', $ok ? 'ok' : 'err');
    } elseif (($_POST['action'] ?? '') === 'import') {
        require_once __DIR__ . '/inc/vyapar.php';
        $pp = partner_by_id((int)($_POST['partner_id'] ?? 0));
        $f = $_FILES['export'] ?? null;
        if (!$pp || !$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            flash('Choose the partner and the Shopify export file (.csv).', 'err');
        } else {
            try {
                [$added, $skipped, $errs] = shop_import_export($pp, sheet_rows($f['tmp_name'], $f['name']));
                flash($errs ? implode(' ', $errs) : "$added order" . ($added === 1 ? '' : 's') . " added to Waiting; $skipped already here, cancelled or before the start number.", $errs ? 'err' : 'ok');
            } catch (Throwable $e) {
                flash($e->getMessage(), 'err');
            }
        }
    } elseif (($_POST['action'] ?? '') === 'reject') {
        $ok = partner_order_reject((int)$ids[0], (string)($_POST['reason'] ?? ''));
        flash($ok ? 'Marked as not accepted. The partner sees the reason.' : 'Type why it is not accepted.', $ok ? 'ok' : 'err');
    }
    $keep = array_filter(['tab' => (string)($_POST['tab'] ?? ''), 'partner' => (int)($_POST['partner'] ?? 0) ?: '', 'q' => trim((string)($_POST['q'] ?? ''))], fn($v) => $v !== '');
    redirect('partner_orders.php' . ($keep ? '?' . http_build_query($keep) : ''));
}

$tabs = ['new' => 'Waiting', 'changes' => 'Change requests', 'accepted' => 'Accepted', 'closed' => 'Not accepted / cancelled'];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'new';
$partnerF = (int)($_GET['partner'] ?? 0);
$search = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
$st = ['new' => "po.status = 'new'", 'changes' => "po.change_state = 'open'", 'accepted' => "po.status = 'accepted'", 'closed' => "po.status IN ('rejected', 'cancelled')"];
// Search: order no. (theirs or Looma's), customer name, phone or pincode, partner name.
$filter = ($partnerF ? ' AND po.partner_id = ' . $partnerF : '');
$fArgs = [];
if ($search !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
    $digits = preg_replace('/\D/', '', $search);
    $filter .= ' AND (po.ref LIKE ? OR po.ship_name LIKE ? OR po.ship_phone LIKE ? OR po.ship_pincode LIKE ? OR p.name LIKE ? OR po.order_id = ?)';
    array_push($fArgs, $like, $like, $digits !== '' ? '%' . $digits . '%' : $like, $like, $like, (int)preg_replace('/^\D+0*/', '', $search) ?: -1);
}
$counts = [];
foreach ($st as $k => $w) {
    $counts[$k] = (int)q("SELECT COUNT(*) FROM partner_orders po JOIN partners p ON p.id = po.partner_id WHERE $w" . $filter, $fArgs)->fetchColumn();
}
if ($search !== '' && !$counts[$tab]) { // found only in another tab: show that one
    foreach ($counts as $k => $n) { if ($n) { $tab = $k; break; } }
}
$rows = q('SELECT po.*, p.name AS partner_name, p.code FROM partner_orders po JOIN partners p ON p.id = po.partner_id WHERE ' . $st[$tab]
    . $filter . ' ORDER BY ' . ($tab === 'new' ? 'po.urgent DESC, po.id ASC' : 'po.id DESC') . ' LIMIT 200', $fArgs)->fetchAll();
// Designs (with first photo) of the listed orders.
$dids = [];
foreach ($rows as &$r) {
    $r['items'] = json_decode($r['items'] ?: '[]', true) ?: [];
    foreach ($r['items'] as $it) {
        $dids[(int)$it['design_id']] = true;
    }
}
unset($r);
$des = [];
if ($dids) {
    foreach (q('SELECT d.id, d.name, d.extra, (SELECT filename FROM design_images i WHERE i.design_id = d.id ORDER BY i.id LIMIT 1) img FROM designs d WHERE d.id IN (' . implode(',', array_keys($dids)) . ')')->fetchAll() as $d) {
        $d['extra'] = json_decode($d['extra'] ?: '{}', true) ?: [];
        $des[(int)$d['id']] = $d;
    }
}

$pageTitle = 'Partner orders';
$active = 'partner_orders';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head">
  <div><h1>Partner orders</h1><p class="muted small">Sent by print-on-demand partners. ✓ Accept makes a normal order (customer = the partner, their brand on the label).</p></div>
  <div class="actions"><?php if (cap('partners')): ?><a class="btn" href="<?= h(base_url('partners.php')) ?>">All partners</a><?php endif; ?></div>
</div>
<?php partner_admin_tabs('orders'); ?>
<nav class="tabs" aria-label="Partner orders">
  <?php foreach ($tabs as $k => $l): ?><a href="?tab=<?= $k ?><?= $partnerF ? '&partner=' . $partnerF : '' ?><?= $search !== '' ? '&q=' . urlencode($search) : '' ?>" class="<?= $tab === $k ? 'on' : '' ?> <?= in_array($k, ['new', 'changes'], true) && $counts[$k] ? 'warn' : '' ?>"><?= h($l) ?> <span class="count"><?= $counts[$k] ?></span></a><?php endforeach; ?>
</nav>
<?php $plist = partners_all(); ?>
<form method="get" class="po-find" role="search"><input type="hidden" name="tab" value="<?= h($tab) ?>">
  <input type="search" name="q" value="<?= h($search) ?>" placeholder="🔍 Order no., customer, phone or pincode" aria-label="Search partner orders">
  <?php if (count($plist) > 1): ?><select name="partner" aria-label="Partner" onchange="this.form.submit()"><option value="">All partners</option>
    <?php foreach ($plist as $x): ?><option value="<?= (int)$x['id'] ?>" <?= $partnerF === (int)$x['id'] ? 'selected' : '' ?>><?= h($x['name']) ?></option><?php endforeach; ?></select><?php endif; ?>
  <button class="btn small">Find</button>
  <?php if ($search !== '' || $partnerF): ?><a class="btn small ghost" href="?tab=<?= h($tab) ?>">Clear</a><?php endif; ?>
  <?php if ($partnerF && cap('partners')): ?><a class="small" href="<?= h(base_url('admin/partners.php?id=' . $partnerF)) ?>">Open partner →</a><?php endif; ?>
</form>
<?php foreach (array_filter($plist, fn($x) => $x['shop_on'] && (!$partnerF || (int)$x['id'] === $partnerF)) as $sp): $miss = shop_missing_numbers($sp); if ($miss): ?>
  <div class="alert warn">⚠ <?= h($sp['name']) ?>: Shopify order<?= count($miss) === 1 ? '' : 's' ?> <b><?= h(implode(', ', array_map(fn($n) => '#' . $n, array_slice($miss, 0, 12)))) ?><?= count($miss) > 12 ? ' …' : '' ?></b> did not arrive (maybe cancelled or deleted in Shopify). Missing real orders? Upload their Shopify export below.</div>
<?php endif; endforeach; ?>
<?php if ($shopPartners = array_filter($plist, fn($x) => $x['shop_on'])): ?>
<details class="po-import"><summary class="small">⬆ Upload a Shopify orders export (adds any order that did not arrive)</summary>
  <form method="post" enctype="multipart/form-data" class="inline-form" data-plain-submit><?= csrf_field() ?><input type="hidden" name="action" value="import"><input type="hidden" name="tab" value="new">
    <select name="partner_id" required><?php foreach ($shopPartners as $sp): ?><option value="<?= (int)$sp['id'] ?>" <?= $partnerF === (int)$sp['id'] ? 'selected' : '' ?>><?= h($sp['name']) ?></option><?php endforeach; ?></select>
    <input type="file" name="export" accept=".csv,.xlsx" required><button class="btn small">Upload</button></form>
  <p class="hint">Partner's Shopify → Orders → Export → “CSV for Excel”. Orders already here are skipped.</p></details>
<?php endif; ?>
<?php if (!$rows): ?><p class="empty"><?= $tab === 'new' ? 'Nothing waiting. New partner orders show up here (and on your phone).' : 'No orders here.' ?></p><?php endif; ?>

<?php $readyIds = [];
if ($tab === 'new') { // ready = Shopify product linked, sizes known and money OK: these can be ticked and accepted together
    foreach ($rows as $x) { if (!partner_order_ready($x)) continue; $pp = partner_by_id((int)$x['partner_id']); [, $qt] = partner_quote($pp, $x['items'], (string)$x['payment_type'], partner_dest($x)); if (!partner_money_block($pp, (float)$qt['total'], (int)$x['id'])) $readyIds[(int)$x['id']] = true; }
} ?>
<?php if ($tab === 'new' && $readyIds): ?>
<form method="post" id="poBulk" class="po-bulk"><?= csrf_field() ?><input type="hidden" name="action" value="accept"><input type="hidden" name="tab" value="new"><input type="hidden" name="partner" value="<?= $partnerF ?: '' ?>"><input type="hidden" name="q" value="<?= h($search) ?>">
  <label class="check"><input type="checkbox" data-po-all> Select all <?= count($readyIds) ?> ready</label>
  <button class="btn primary" data-po-go disabled>✓ Accept selected</button>
  <span class="small muted">or tick orders below</span></form>
<?php endif; ?>

<div class="cards po-cards<?= $tab === 'new' ? ' is-new' : '' ?>">
<?php $catOpts = [];
foreach (catalog() as $g) { foreach ($g['products'] as $pr) { $catOpts[$g['gsm'] . '|' . $pr['name']] = $pr; } }
$pdes = [];
$pcache = [];
foreach ($rows as $r): $block = null; $pcs = array_sum(array_column($r['items'], 'qty'));
    $isShop = $r['source'] !== 'portal';
    $open = $r['status'] === 'new' ? shop_open_points($r['items']) : ['link' => [], 'fix' => []];
    $needPrint = $r['status'] === 'new' && shop_needs_print($r);
    $ready = !$open['link'] && !$open['fix'] && !$needPrint; ?>
  <article id="po<?= (int)$r['id'] ?>" class="card po-card <?= $r['urgent'] ? 'is-delayed' : '' ?>" data-po="<?= (int)$r['id'] ?>">
    <div class="po-c1">
    <div class="row-between"><strong><?php if (isset($readyIds[(int)$r['id']])): ?><input type="checkbox" class="po-tick" name="ids[]" value="<?= (int)$r['id'] ?>" form="poBulk" aria-label="Select <?= h($r['ref']) ?>"> <?php endif; ?><?= h($r['partner_name']) ?> · <?= h($r['ref']) ?><?= $isShop ? ' <span class="mini-tag">Shopify</span>' : '' ?><?= !empty($r['bulk']) ? ' <span class="mini-tag warn">📦 Bulk — to the partner</span>' : '' ?></strong>
      <span class="badge pt-<?= h($r['status']) ?>"><?= h(PARTNER_STATUS[$r['status']]) ?></span></div>
    <div class="small muted"><?= h(fmt_date($r['created_at'], true)) ?><?= $r['urgent'] ? ' · <b class="err-text">⚡ Urgent</b>' : '' ?></div>
    <div class="po-cust"><b><?= h($r['ship_name']) ?></b> · <?= h($r['ship_phone']) ?><?= $r['ship_phone2'] !== '' ? ' / ' . h($r['ship_phone2']) : '' ?><br>
      <span class="small"><?= nl2br(h($r['ship_address'])) ?><?= $r['landmark'] !== '' ? '<br>Landmark: ' . h($r['landmark']) : '' ?> · <b><?= h($r['ship_pincode']) ?></b></span></div>
    </div>
    <div class="po-c2">
    <ul class="pt-lines">
      <?php foreach ($r['items'] as $it): $d = $des[(int)$it['design_id']] ?? null; ?>
        <li><?php if ($d && $d['img']): ?><img src="image.php?f=<?= h(urlencode(thumb_path($d['img']))) ?>" alt="" loading="lazy"><?php endif; ?>
          <span><?= ($it['src'] ?? 'new') !== 'new' ? '<span class="mini-tag warn">' . h(PARTNER_SRC[$it['src']] ?? '') . '</span> ' : '' ?><b><?= h($it['design']) ?></b><?= $isShop && ($it['shop_title'] ?? '') !== '' && $it['shop_title'] !== $it['design'] ? ' <small class="muted">(' . h($it['shop_title']) . ')</small>' : '' ?><?= $d && !empty($d['extra']['partner_new']) ? ' <span class="mini-tag warn">new design · check it</span>' : '' ?><br>
          <?= h(implode(' · ', array_filter([$it['gsm'], $it['product'], $it['color'] ?: '<colour?>', $it['size'] ?: '<size?>']))) ?><?= $isShop && ($it['variant'] ?? '') !== '' ? ' <small class="muted">— Shopify: ' . h($it['variant']) . '</small>' : '' ?> <b>× <?= (int)$it['qty'] ?></b>
          <?php if (($pt = partner_print_text($it)) !== ''): ?><br><span class="mini-tag">🖨 <?= h($pt) ?></span><?php endif; ?>
          <?php if ($d && !empty($d['extra']['partner_note'])): ?><br><small class="muted">Note: <?= h($d['extra']['partner_note']) ?></small><?php endif; ?>
          <?php $dfb = $d && ($it['src'] ?? 'new') !== 'return' ? design_file_buttons(['design_id' => (int)$it['design_id']]) : ''; ?>
          <?php if ($dfb !== ''): ?><br><?= $dfb ?><?php elseif ($d && ($it['src'] ?? 'new') !== 'return'): ?><br><small class="muted">No design file yet — ask the partner to add it on the product (upload or Drive link)</small><?php endif; ?></span></li>
      <?php endforeach; ?>
    </ul>
    <div class="meta"><b class="qty"><?= plural((int)$pcs, 'pc', 'pcs') ?></b><?= $r['payment_type'] === 'cod' ? ' <span class="badge cod">COD ₹' . h(inr_number((float)$r['cod_amount'])) . '</span>' : ' <span>Prepaid</span>' ?>
      <?= $r['courier'] !== '' ? '<span>' . h($r['courier']) . '</span>' : '' ?></div>
    <?php if ($r['notes'] !== ''): ?><p class="small">📝 <?= nl2br(h($r['notes'])) ?></p><?php endif; ?>
    </div>
    <div class="po-c3">
    <?php foreach ($open['link'] as $title): $pdes[$r['partner_id']] ??= partner_designs(['code' => $r['code']]); ?>
      <form method="post" class="po-link"><?= csrf_field() ?><input type="hidden" name="action" value="link"><input type="hidden" name="partner_id" value="<?= (int)$r['partner_id'] ?>"><input type="hidden" name="title" value="<?= h($title) ?>"><input type="hidden" name="tab" value="new">
        <b>🔗 Link “<?= h($title) ?>”</b> <small class="muted">once — later orders with it are automatic</small>
        <div class="inline-form">
          <select name="design_id" required><option value="">Saved design…</option><?php foreach ($pdes[$r['partner_id']] as $dd): ?><option value="<?= (int)$dd['id'] ?>" <?= shop_title_key($dd['name']) === shop_title_key($title) ? 'selected' : '' ?>><?= h($dd['name']) ?></option><?php endforeach; ?></select>
          <select name="tshirt" required><option value="">T-shirt…</option><?php foreach ($catOpts as $ck => $cp): ?><option value="<?= h($ck) ?>"><?= h($cp['name'] . ' · ' . explode('|', $ck)[0]) ?></option><?php endforeach; ?></select>
          <button class="btn small primary">Link</button></div>
        <?php if (!$pdes[$r['partner_id']]): ?><p class="hint">No saved designs for <?= h($r['partner_name']) ?> yet: add one in <a href="designs.php">Saved designs</a> with customer ID <?= h($r['code']) ?>.</p><?php endif; ?>
      </form>
    <?php endforeach; ?>
    <?php if ($open['fix']): ?>
      <form method="post" class="po-link"><?= csrf_field() ?><input type="hidden" name="action" value="fix"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="tab" value="new">
        <b>Pick what Shopify didn't make clear</b>
        <?php foreach ($open['fix'] as $i => $miss): $it = $r['items'][$i]; $cp = $catOpts[$it['gsm'] . '|' . $it['product']] ?? null; ?>
          <div class="inline-form"><span class="small"><?= h($it['design'] . ' — ' . ($it['variant'] ?? '')) ?></span>
            <?php if (in_array('colour', $miss, true)): ?><select name="fix[<?= (int)$i ?>][color]" required><option value="">Colour…</option><?php foreach ($cp['colors'] ?? [] as $cc): ?><option><?= h($cc['name']) ?></option><?php endforeach; ?></select><?php endif; ?>
            <?php if (in_array('size', $miss, true)): ?><select name="fix[<?= (int)$i ?>][size]" required><option value="">Size…</option><?php foreach ($cp['sizes'] ?? [] as $sz): ?><option><?= h($sz) ?></option><?php endforeach; ?></select><?php endif; ?></div>
        <?php endforeach; ?>
        <button class="btn small primary">Save</button></form>
    <?php endif; ?>
    <?php if ($needPrint && !$open['link']): ?><p class="po-wait-print">⏳ <b>Waiting for <?= h($r['partner_name']) ?> to choose the print sizes</b> (front / back / sleeve) — then it can be accepted.</p><?php endif; ?>
    <?php if (($r['label_file'] ?? '') !== ''): ?>
      <div class="po-label">🏷 <b>Use their own courier label</b> — <a href="<?= h(base_url('image.php?f=' . urlencode($r['label_file']))) ?>" target="_blank" rel="noopener">open / print</a></div>
    <?php endif; ?>
    <?php if ($r['change_state'] !== ''): ?>
      <div class="po-change <?= h($r['change_state']) ?>"><b>🔁 Change asked <?= $r['change_at'] ? h(fmt_date($r['change_at'], true)) : '' ?>:</b> <?= nl2br(h((string)$r['change_req'])) ?>
        <?php if ($r['change_state'] === 'open'): ?>
          <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="tab" value="changes">
            <input name="reply" maxlength="255" placeholder="Reply for the partner (optional)">
            <button class="btn small primary" name="action" value="change_done">✓ Done</button><button class="btn small ghost" name="action" value="change_declined">Not possible</button></form>
          <?php if ($r['order_id']): ?><p class="hint">Change the order itself first: <a href="order.php?id=<?= (int)$r['order_id'] ?>">open <?= h(order_no($r['order_id'])) ?></a>.</p><?php endif; ?>
        <?php else: ?><span class="small muted"> — <?= $r['change_state'] === 'done' ? 'done' : 'not possible' ?><?= $r['change_reply'] !== '' ? ': ' . h($r['change_reply']) : '' ?></span><?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if (!empty($r['bulk']) && in_array($r['status'], ['new', 'accepted'], true)): ?>
      <form method="post" class="inline-form po-bulkship"><?= csrf_field() ?><input type="hidden" name="action" value="bulkship"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="tab" value="<?= h($r['status']) ?>">
        <?php $bp = $pcache[$r['partner_id']] ??= partner_by_id((int)$r['partner_id']); $auto = 0.0; $autoKg = 0;
          foreach (partner_price_lines($bp, $r['items'], (string)$r['payment_type'], ['bulk_ship' => null] + partner_dest($r)) as $bl) { if (str_starts_with($bl['description'], 'Shipping')) { $auto = (float)$bl['rate']; $autoKg = (int)preg_replace('/\D/', '', $bl['description']); } } ?>
        <label class="small">📦 Shipping by weight ₹ <input name="bulk_ship" inputmode="decimal" size="7" value="<?= $r['bulk_ship'] !== null ? h((string)(float)$r['bulk_ship']) : '' ?>" placeholder="<?= h((string)$auto) ?>"></label>
        <span class="small muted"><?= $r['bulk_ship'] === null ? 'auto: ₹' . h(inr_number($auto)) . ' for ' . $autoKg . ' kg' : 'changed by you · empty = auto ₹' . h(inr_number($auto)) ?></span>
        <button class="btn small">Save</button></form>
    <?php endif; ?>
    <?php if ($r['status'] === 'new' && $ready):
        $pp = $pcache[$r['partner_id']] ??= partner_by_id((int)$r['partner_id']);
        [, $qt] = partner_quote($pp, $r['items'], (string)$r['payment_type'], partner_dest($r));
        $block = partner_money_block($pp, (float)$qt['total'], (int)$r['id']); ?>
      <div class="po-money <?= $block ? 'warn' : '' ?>">Charge <b>₹<?= h(inr_number((float)$qt['total'], 2)) ?></b> · <?= h(PARTNER_PAY_MODES[$pp['pay_mode']] ?? '') ?><?= $block ? '<br>⚠ ' . h($block) : ' · ✓ money OK' ?></div>
      <?php // payments the partner sent and Looma has not checked yet: confirm them right here (then the order can be accepted)
      $payQ = $payCache[$r['partner_id']] ??= q("SELECT * FROM partner_ledger WHERE partner_id = ? AND kind = 'payment' AND status = 'pending' ORDER BY id", [$r['partner_id']])->fetchAll();
      foreach ($payQ as $pl): ?>
        <div class="po-pay"><span>💳 <b>Payment sent ₹<?= h(inr_number((float)$pl['amount'], 2)) ?></b> · <?= h(fmt_date($pl['created_at'], true)) ?><?= (int)$pl['partner_order_id'] === (int)$r['id'] ? ' · for this order' : '' ?><?= $pl['ref'] !== '' ? ' · UTR ' . h($pl['ref']) : '' ?></span>
          <?php [$bp, $bpAsk] = bank_proof_html($pl); ?><?= $bp ?>
          <?php if ($pl['proof'] !== ''): ?><a href="image.php?f=<?= h(urlencode($pl['proof'])) ?>" target="_blank" rel="noopener"><img class="pm-proof" src="image.php?f=<?= h(urlencode(thumb_path($pl['proof']))) ?>" alt="Payment screenshot"></a><?php endif; ?>
          <?php if (cap('billing') || cap('partners')): ?>
          <form method="post" action="partner_money.php" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$pl['id'] ?>"><input type="hidden" name="back" value="partner_orders.php?tab=new#po<?= (int)$r['id'] ?>">
            <button class="btn small primary" name="action" value="confirm"<?= $bpAsk ?>>✓ Received</button><button class="btn small ghost" name="action" value="reject" onclick="return confirm('Not received?')">Not received</button></form>
          <?php endif; ?></div>
      <?php endforeach; ?>
    <?php endif; ?>
    <?php if ($r['status'] === 'new'): ?>
      <div class="po-actions">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="accept"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="tab" value="new">
          <?php if (!empty($block) && cap('partners')): ?>
            <button class="btn primary" name="override" value="1" onclick="return confirm(<?= h(json_encode('⚠ ' . $block . "\n\nAccept anyway? It is charged to their account.", JSON_UNESCAPED_UNICODE)) ?>)">✓ Accept anyway</button>
          <?php else: ?>
          <button class="btn primary" <?= $ready && empty($block) ? '' : 'disabled title="' . ($ready ? 'Money first' : 'Link the Shopify product first') . '"' ?>>✓ Accept</button><?php endif; ?></form>
        <details><summary class="btn ghost">✗ Not accept</summary>
          <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="tab" value="new">
            <input name="reason" required maxlength="255" placeholder="Why? The partner sees this" list="dl_po_reasons"><button class="btn small danger">Send</button></form></details>
      </div>
    <?php elseif ($r['status'] === 'accepted' && $r['order_id']): $shippedNow = (int)q('SELECT shipped FROM orders WHERE id = ?', [$r['order_id']])->fetchColumn(); ?>
      <div class="po-actions"><a class="btn small" href="order.php?id=<?= (int)$r['order_id'] ?>">Open <?= h(order_no($r['order_id'])) ?> →</a>
        <?php if ($r['rto_at']): ?><span class="badge pt-rejected">↩ Returned <?= h(fmt_date($r['rto_at'])) ?></span>
        <?php elseif ($shippedNow): ?><form method="post" onsubmit="return confirm('This parcel came back (RTO)? Its T-shirts go into the partner’s return stock.')"><?= csrf_field() ?><input type="hidden" name="action" value="rto"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="tab" value="accepted"><button class="btn small ghost">↩ Returned (RTO)</button></form><?php endif; ?></div>
    <?php elseif ($r['reason'] !== ''): ?><p class="small muted">Why: <?= h($r['reason']) ?></p><?php endif; ?>
    </div>
  </article>
<?php endforeach; ?>
</div>
<script>// Keep the partner and search after any button on this page; tick orders and accept them together.
(function () {
  var u = new URL(location.href), pf = u.searchParams.get('partner') || '', qs = u.searchParams.get('q') || '';
  [].forEach.call(document.querySelectorAll('.po-cards form[method=post]'), function (f) {
    if (f.getAttribute('action')) return;
    [['partner', pf], ['q', qs]].forEach(function (kv) { if (kv[1] && !f.querySelector('[name=' + kv[0] + ']')) { var i = document.createElement('input'); i.type = 'hidden'; i.name = kv[0]; i.value = kv[1]; f.appendChild(i); } });
  });
  var all = document.querySelector('[data-po-all]'), go = document.querySelector('[data-po-go]'), ticks = [].slice.call(document.querySelectorAll('.po-tick'));
  if (!go) return;
  function upd() { var n = ticks.filter(function (t) { return t.checked; }).length; go.disabled = !n; go.textContent = n ? '✓ Accept ' + n + ' selected' : '✓ Accept selected'; if (all) all.checked = n === ticks.length; ticks.forEach(function (t) { t.closest('.po-card').classList.toggle('picked', t.checked); }); }
  ticks.forEach(function (t) { t.addEventListener('change', upd); });
  if (all) all.addEventListener('change', function () { ticks.forEach(function (t) { t.checked = all.checked; }); upd(); });
  document.getElementById('poBulk').addEventListener('submit', function (e) { var n = ticks.filter(function (t) { return t.checked; }).length; if (!n || !confirm('Accept ' + n + ' order' + (n === 1 ? '' : 's') + '?')) e.preventDefault(); });
})();</script>
<datalist id="dl_po_reasons"><option value="Design not clear — send a better mock-up"><option value="Address incomplete"><option value="Pincode not serviceable"><option value="Size / colour out of stock"><option value="Duplicate order"></datalist>
<?php require __DIR__ . '/inc/footer.php'; ?>
