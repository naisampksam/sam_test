<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/orders.php';
require __DIR__ . '/inc/billing.php';

require_login();

$id = (int)($_GET['id'] ?? 0);
$isNew = !$id;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'delete') {
        if (cap('delete') && $id && ($delO = get_order($id))) {
            q('UPDATE orders SET deleted_at = ?, updated_by = ? WHERE id = ?', [now(), current_user()['id'], $id]);
            log_change($id, 'deleted', null, 'deleted');
            // The bill made with the order is cancelled too (its stock goes back).
            if (($ab = order_auto_bill($id)) && $ab['status'] === 'final' && !$ab['converted_to']) {
                bill_set_status((int)$ab['id'], 'cancelled');
            }
            // A partner's order: they see it cancelled, and get back what they were charged (not when shipped).
            require_once __DIR__ . '/inc/partner_money.php';
            $pmsg = partner_order_deleted($id, (bool)$delO['shipped']);
            flash('Order ' . order_no($id) . ' deleted.' . $pmsg);
            redirect('orders.php');
        }
        flash('You are not allowed to delete orders.', 'err');
        redirect('order.php?id=' . $id);
    }
    if (in_array($_POST['action'] ?? '', ['pay', 'del_pay'], true) && $id) {
        // Money received for this order (advance, part or final payment) goes on the order's bill.
        if (!can_edit('bill') || !($pb = order_pay_bill($id))) {
            flash('You cannot add payments to this order.', 'err');
            redirect('order.php?id=' . $id);
        }
        if ($_POST['action'] === 'pay') {
            $amt = round((float)str_replace(',', '.', (string)($_POST['amount'] ?? 0)), 2);
            add_payment((int)$pb['id'], $amt, (string)($_POST['mode'] ?? ''), (string)($_POST['paid_on'] ?? ''), (string)($_POST['note'] ?? ''));
            $pb = get_bill((int)$pb['id']);
            $left = round((float)$pb['total'] - (float)$pb['paid'], 2);
            flash($amt > 0 ? 'Payment of ' . money($amt) . ' recorded. ' . ($left > 0 ? 'Balance ' . money($left) . '.' : 'Fully paid ✓') : 'Type the amount received.', $amt > 0 ? 'ok' : 'err');
        } else {
            q('DELETE FROM bill_payments WHERE id = ? AND bill_id = ?', [(int)($_POST['pay_id'] ?? 0), $pb['id']]);
            bill_recount_paid((int)$pb['id']);
            flash('Payment removed.');
        }
        redirect('order.php?id=' . $id . '#payment');
    }
    if (in_array($_POST['action'] ?? '', ['proof_sent', 'proof_unsent'], true) && $id && ($po = get_order($id))) {
        // Photo / video the customer asked for: tick when it is sent (who & when are kept).
        $k = ($_POST['what'] ?? '') === 'video' ? 'video' : 'photo';
        if (can_view('proof_needed') && (can_edit('proof_needed') || can_edit('printed') || can_edit('packed'))) {
            $sent = $_POST['action'] === 'proof_sent';
            q("UPDATE orders SET {$k}_sent_at = ?, {$k}_sent_by = ? WHERE id = ?", [$sent ? now() : null, $sent ? current_user()['id'] : null, $id]);
            log_change($id, $k . '_sent', $sent ? null : 'sent', $sent ? ucfirst($k) . ' sent to customer' : null);
            flash($sent ? '✓ ' . ucfirst($k) . ' marked as sent to the customer.' : ucfirst($k) . ' marked as not sent.');
        }
        redirect('order.php?id=' . $id);
    }
    if (($_POST['action'] ?? '') === 'clear_images') {
        $n = clear_order_images($id);
        flash($n ? "Removed $n mock-up image(s). Order details are kept." : 'Nothing removed (only shipped orders can be cleared).', $n ? 'ok' : 'err');
        redirect('order.php?id=' . $id);
    }
    [$savedId, $errors] = save_order($isNew ? null : $id, $_POST, $_FILES);
    $billNote = '';
    if ($savedId && (!$errors || $isNew)) {
        // The order's bill is made / kept up to date with the order.
        $billIn = can_edit('bill') && is_array($_POST['bill'] ?? null) ? $_POST['bill'] : null;
        $hadBill = order_auto_bill($savedId);
        try {
            $bid = order_bill_sync($savedId, $billIn);
            if ($bid && ($b = get_bill($bid))) {
                $billNote = ' ' . ($hadBill ? 'Bill ' . $b['number'] . ' updated.' : bill_label($b) . ' ' . $b['number'] . ' made (' . money((float)$b['total'], 0) . ').');
            }
        } catch (Throwable $e) {
            $billNote = ' The bill could not be made: ' . $e->getMessage();
        }
    }
    if ($savedId && !$errors) {
        flash(($isNew ? 'Order ' . order_no($savedId) . ' created.' : 'Saved.') . $billNote);
        redirect('order.php?id=' . $savedId);
    }
    if ($savedId && $isNew) {
        // Saved, but an image failed: show the order with the error.
        flash(implode(' ', $errors), 'err');
        redirect('order.php?id=' . $savedId . '&edit=1');
    }
}

$blankItem = ['id' => 0, 'item_type' => 'print', 'sub_order_id' => '', 'length_m' => null, 'gsm' => '', 'product' => '', 'color' => '', 'size' => '', 'quantity' => 1, 'plain' => 0, 'front_print' => '', 'back_print' => '',
    'chest_print' => '', 'sleeve_print' => '', 'front_size' => '', 'back_size' => '', 'chest_size' => '', 'custom_size' => '', 'sleeve_size' => '', 'neck_label_on' => 0, 'neck_label' => '', 'neck_done' => 0, 'chest_logo_on' => 0, 'chest_logo' => '', 'logo_done' => 0, 'custom_print' => '', 'extra' => [], 'design_pick' => '', 'printed' => 0, 'printed_at' => null, 'printed_by' => null, 'rate' => null, 'print_rate' => null];

if ($isNew) {
    if (!cap('create')) {
        http_response_code(403);
        exit('You are not allowed to create orders.');
    }
    $o = ['id' => 0, 'customer_id' => '', 'customer_name' => '', 'cust_seq' => null, 'ship_name' => '', 'ship_phone' => '', 'ship_address' => '', 'ship_pincode' => '', 'ship_email' => '', 'payment_type' => 'prepaid', 'cod_amount' => null, 'proof_needed' => '', 'notes' => '', 'order_date' => today(), 'due_date' => compute_due_date(now()), 'production' => 0, 'printed' => 0, 'packed' => 0, 'shipped' => 0,
        'courier' => '', 'tracking_no' => '', 'extra' => []];
    $items = [$blankItem];
    // "Duplicate": copy the order and its items, but not progress or images.
    if (!empty($_GET['copy']) && ($src = get_order((int)$_GET['copy']))) {
        // Everything except progress, payments and the marketplace reference.
        foreach (['customer_id', 'customer_name', 'ship_name', 'ship_phone', 'ship_address', 'ship_pincode', 'ship_email', 'proof_needed', 'notes', 'extra',
                     'payment_type', 'cod_amount', 'courier', 'slip_brand', 'ret_phone', 'ret_address', 'ret_pincode'] as $f) {
            $o[$f] = $src[$f] ?? $o[$f] ?? '';
        }
        $srcImgs = order_images_by_item((int)$src['id']);
        $items = array_map(fn($it) => array_merge($it, ['id' => 0, 'printed' => 0, 'printed_at' => null, 'printed_by' => null, 'neck_done' => 0, 'logo_done' => 0,
            '_copy_imgs' => $srcImgs[(int)$it['id']] ?? []]), order_items((int)$src['id'])) ?: [$blankItem];
        $copyFrom = (int)$src['id'];
    }
    // "New order for this customer" (from the Customers page): fill the saved address.
    if (!empty($_GET['customer']) && ($c = q('SELECT * FROM customers WHERE code = ?', [(string)$_GET['customer']])->fetch())) {
        $o = array_merge($o, ['customer_id' => $c['code'], 'customer_name' => $c['name'], 'ship_name' => $c['ship_name'], 'ship_phone' => $c['phone'],
            'ship_address' => (string)$c['address'], 'ship_pincode' => $c['pincode'], 'ship_email' => (string)$c['email']]);
    }
    // "＋ Order" from Saved designs: the first item is that design (T-shirt, prints, neck label); its mock-ups come when saved.
    if (!empty($_GET['design']) && ($dz = q('SELECT * FROM designs WHERE id = ? AND active = 1', [(int)$_GET['design']])->fetch())) {
        $it0 = array_merge($items[0], ['item_type' => 'print', 'plain' => 0, 'design_pick' => (string)$dz['id'], 'neck_label_on' => (int)$dz['neck_label_on'],
            'neck_label' => (string)$dz['neck_label'], 'extra' => json_decode($dz['extra'] ?: '{}', true) ?: []]);
        foreach (['gsm', 'product', 'color', 'size', 'front_print', 'back_print', 'sleeve_print', 'chest_print', 'custom_print', 'front_size', 'back_size', 'sleeve_size', 'chest_size', 'custom_size'] as $f) {
            if ((string)($dz[$f] ?? '') !== '') {
                $it0[$f] = (string)$dz[$f];
            }
        }
        $items = [$it0];
        $fromDesign = $dz['name'];
    }
    $images = [];
    $editing = true;
} else {
    $o = get_order($id);
    if (!$o) {
        http_response_code(404);
        exit('Order not found. <a href="orders.php">Back to orders</a>');
    }
    $o['order_date'] = substr((string)$o['created_at'], 0, 10);
    $items = order_items($id);
    $images = with_design_images($items, order_images_by_item($id));
    $editing = !empty($_GET['edit']) || $errors;
}
if ($errors && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Keep what was typed.
    foreach (ORDER_TEXT_FIELDS as $f) {
        if (isset($_POST[$f])) {
            $o[$f] = $_POST[$f];
        }
    }
    foreach (['payment_type', 'cod_amount', 'order_date', 'due_date'] as $f) {
        if (isset($_POST[$f])) {
            $o[$f] = $_POST[$f];
        }
    }
    if (isset($_POST['production_sent'])) {
        $o['production'] = !empty($_POST['production']) ? 1 : 0;
    }
    if (isset($_POST['proof_sent'])) {
        $pf = array_values(array_intersect(['photo', 'video'], (array)($_POST['proof_needed'] ?? [])));
        $o['proof_needed'] = count($pf) === 2 ? 'both' : ($pf[0] ?? '');
    }
    $byKey = [];
    foreach ($items as $it) {
        $byKey['e' . $it['id']] = $it;
    }
    $posted = [];
    foreach ((array)($_POST['items'] ?? []) as $k => $ip) {
        if (!is_array($ip) || !empty($ip['delete'])) {
            continue;
        }
        $base = $byKey[$k] ?? $blankItem;
        foreach ($ip as $f => $v) {
            if (str_starts_with((string)$f, 'cf_')) {
                $base['extra'][$f] = $v;
            } elseif ($f === 'spec' && is_array($v)) {
                $base['print_spec'] = json_encode($v); // print methods typed before the form came back with an error
            } elseif ($f === 'design_id') {
                $base['design_pick'] = (string)(int)$v; // design picked before the form came back with an error
            } elseif (array_key_exists($f, $base) && $f !== 'id') {
                $base[$f] = $v;
            }
        }
        $posted[] = $base;
    }
    $items = $posted ?: $items;
}

$canAddItems = cap('create');
$designs = $editing && can_edit('mockups') ? designs_for_picker() : [];
$hasDesigns = (bool)$designs;
// Dispatch-by: whoever makes orders sees it (they set it for production / embroidery / puff / HD / screen orders).
$orderFields = array_filter(scoped_fields('order'), fn($f, $k) => !in_array($f['type'], ['stage', 'meta'], true) && (can_view($k) || ($k === 'due_date' && cap('create'))), ARRAY_FILTER_USE_BOTH);
$canProduction = $isNew ? cap('create') : (cap('create') || can_edit('due_date'));
$itemFields = array_filter(scoped_fields('item'), fn($f, $k) => !in_array($k, ['printed', 'mockups'], true) && $f['type'] !== 'meta' && can_view($k), ARRAY_FILTER_USE_BOTH);
$canEditAny = (bool)array_filter(array_keys(all_fields()), 'can_edit');
$st = $isNew ? null : order_status($o);
$always = ['customer_id', 'gsm', 'product', 'color', 'size', 'quantity'];

function val(array $row, string $k): string
{
    if (str_starts_with($k, 'cf_')) {
        return (string)($row['extra'][$k] ?? '');
    }
    return (string)($row[$k] ?? '');
}

function show_value(array $row, string $k, array $f): string
{
    $v = val($row, $k);
    if ($f['type'] === 'checkbox') {
        return $v ? '✓ Yes' : '—';
    }
    if ($f['type'] === 'date' || $f['type'] === 'orderdate') {
        return $v ? h(fmt_date($v)) : '—';
    }
    if ($f['type'] === 'tel' && $v !== '') {
        return '<a href="tel:' . h(preg_replace('/[^\d+]/', '', $v)) . '">' . h($v) . '</a>';
    }
    if ($f['type'] === 'email' && $v !== '') {
        return '<a href="mailto:' . h($v) . '">' . h($v) . '</a>';
    }
    if ($f['type'] === 'payment') {
        return payment_badge($row) ?: '<span class="muted">—</span>';
    }
    if ($f['type'] === 'proof') {
        return proof_badge($v) ?: '<span class="muted">Not needed</span>';
    }
    return $v === '' ? '<span class="muted">—</span>' : nl2br(h($v));
}

/** Form control for one field; $name is the full input name. */
function field_input(string $name, string $v, string $k, array $f): string
{
    $name = h($name);
    switch ($f['type']) {
        case 'gsm':
        case 'product':
        case 'color':
        case 'size':
            return '<select name="' . $name . '" data-cat="' . h($f['type']) . '" data-value="' . h($v) . '"><option value="' . h($v) . '">' . h($v ?: 'Select…') . '</option></select>';
        case 'courier':
        case 'select':
            $opts = $f['type'] === 'courier' ? couriers() : $f['options'];
            $html = '<select name="' . $name . '" data-other="1"><option value="">Select…</option>';
            $found = $v === '';
            foreach ($opts as $opt) {
                $sel = $opt === $v ? ' selected' : '';
                $found = $found || $sel;
                $html .= '<option' . $sel . '>' . h($opt) . '</option>';
            }
            if (!$found) {
                $html .= '<option selected>' . h($v) . '</option>';
            }
            return $html . '<option value="__other">Other… (type)</option></select>';
        case 'number':
            return '<div class="stepper"><button type="button" data-step="-1" aria-label="Less">−</button>'
                . '<input type="number" inputmode="numeric" min="1" name="' . $name . '" value="' . h($v) . '" required data-qty>'
                . '<button type="button" data-step="1" aria-label="More">+</button></div>';
        case 'tel':
            return '<input type="tel" inputmode="tel" autocomplete="off" name="' . $name . '" value="' . h($v) . '" placeholder="10-digit mobile" data-customer-suggest>';
        case 'pincode':
            return '<input type="text" maxlength="12" autocomplete="postal-code" name="' . $name . '" value="' . h($v) . '" placeholder="PIN / postal code">';
        case 'date':
            if ($k === 'due_date') {
                // DTF: the set working days, locked (admin excepted). Production / other print methods: set by hand (app.js).
                return '<input type="date" name="' . $name . '" value="' . h($v) . '" data-due-date data-due-admin="' . (is_admin() ? 1 : 0) . '"'
                    . ' data-dispatch-days="' . (int)setting('dispatch_days', '2') . '" data-skip-sundays="' . (setting('skip_sundays', '1') === '1' ? 1 : 0) . '">'
                    . '<small class="hint" data-due-hint></small>';
            }
            return '<input type="date" name="' . $name . '" value="' . h($v) . '">';
        case 'orderdate':
            // Changing it moves "Dispatch by" the same way new orders get it (Settings: dispatch days, Sundays off).
            return '<input type="date" name="' . $name . '" value="' . h($v) . '" max="' . h(today()) . '" data-order-date'
                . ' data-dispatch-days="' . (int)setting('dispatch_days', '2') . '" data-skip-sundays="' . (setting('skip_sundays', '1') === '1' ? 1 : 0) . '">'
                . '<small class="hint">Change it for an order taken earlier — dispatch-by date follows.</small>';
        case 'email':
            return '<input type="email" inputmode="email" autocomplete="off" name="' . $name . '" value="' . h($v) . '" placeholder="customer@email.com">';
        case 'payment':
            // $v = "type|amount" (see render_fields)
            [$pt, $amt] = array_pad(explode('|', $v, 2), 2, '');
            $amt = $amt !== '' ? rtrim(rtrim($amt, '0'), '.') : '';
            $html = '<div class="pay-type" data-pay-type><div class="seg-toggle">';
            foreach (['prepaid' => '✓ Prepaid', 'cod' => '💵 COD'] as $pk => $pl) {
                $html .= '<label><input type="radio" name="payment_type" value="' . $pk . '"' . ($pt === $pk ? ' checked' : '') . '><span>' . $pl . '</span></label>';
            }
            return $html . '</div><div class="cod-amount"' . ($pt === 'cod' ? '' : ' hidden') . '><label class="money-input"><span>₹</span>'
                . '<input type="text" inputmode="decimal" name="cod_amount" value="' . h($amt) . '" placeholder="Amount to collect" data-cod-input></label>'
                . '<small class="hint" data-cod-words></small></div></div>';
        case 'proof':
            $html = '<input type="hidden" name="proof_sent" value="1"><div class="proof-toggles">';
            foreach (['photo' => '📷 Photo', 'video' => '🎥 Video'] as $pk => $pl) {
                $on = $v === 'both' || $v === $pk;
                $html .= '<label class="chip-toggle"><input type="checkbox" name="proof_needed[]" value="' . $pk . '"' . ($on ? ' checked' : '') . '><span>' . $pl . '</span></label>';
            }
            return $html . '</div><small class="hint">Tick if the customer wants to see the T-shirt while it is being made — shows in red on the order.</small>';
        case 'textarea':
            $req = $k === 'ship_address' ? ' placeholder="House / street, area, city, state"' : '';
            return '<textarea name="' . $name . '" rows="' . ($k === 'ship_address' ? 3 : 2) . '"' . $req . '>' . h($v) . '</textarea>';
        case 'checkbox':
            return '<label class="check"><input type="checkbox" name="' . $name . '" value="1"' . ($v ? ' checked' : '') . '> Yes</label>';
        default:
            $req = $k === 'customer_id' ? ' required' : '';
            // Customer ID and name look up saved customers as you type.
            $suggest = in_array($k, ['customer_id', 'customer_name', 'ship_name'], true) ? ' data-customer-suggest autocomplete="off"' : '';
            $suggest .= $k === 'customer_id' ? ' data-customer-lookup' : '';
            $ph = ['customer_id' => ' placeholder="Type ID, phone or name to find a customer"',
                'customer_name' => ' placeholder="Filled in for saved customers, or type a new one"'][$k] ?? '';
            return '<input type="text" name="' . $name . '" value="' . h($v) . '"' . $req . $suggest . $ph . '>';
    }
}

/** Grid of fields; editable ones become inputs named via $nameFn. Empty optional fields are skipped when read-only. */
function render_fields(array $row, array $fields, bool $editing, callable $nameFn, array $always): void
{
    $out = '';
    $anchor = isset($fields['customer_name']) && ($editing ? can_edit_field('customer_name', !empty($GLOBALS['isNew'])) || val($row, 'customer_name') !== '' : val($row, 'customer_name') !== '')
        ? 'customer_name' : 'customer_id';
    foreach ($fields as $k => $f) {
        $edit = $editing && can_edit_field($k, !empty($GLOBALS['isNew']));
        if (!$edit && val($row, $k) === '' && !in_array($k, $always, true)) {
            continue;
        }
        $req = $edit && $k === 'customer_id' ? ' <i class="req" title="Required">*</i>' : '';
        $out .= '<div class="field' . ($f['type'] === 'textarea' ? ' full' : '') . '"><span class="lbl">' . h($f['label']) . $req . '</span>';
        if ($edit) {
            $out .= field_input($nameFn($k), $f['type'] === 'payment' ? val($row, $k) . '|' . val($row, 'cod_amount') : val($row, $k), $k, $f);
        } else {
            $out .= '<div class="val' . ($k === 'customer_id' ? ' strong' : '') . '">';
            if ($k === 'color' && ($row['color'] ?? '') !== '') {
                $out .= '<span class="dot" data-color="' . h($row['product'] . '|' . $row['color']) . '"></span>';
            }
            $out .= show_value($row, $k, $f) . '</div>';
        }
        $out .= '</div>';
        // Customer's order number for the day (C101-1, C101-2 …) sits right after the customer ID and name.
        if ($k === $anchor && can_view('customer_id')) {
            $no = customer_order_no($row);
            if ($editing) {
                $out .= '<div class="field"><span class="lbl">Customer order no.</span><div class="val strong cust-no" id="custOrderNo" data-order="' . (int)($row['id'] ?? 0) . '">'
                    . ($no !== '' && !empty($row['cust_seq']) ? h($no) : '<span class="muted">Fills in from the customer ID</span>') . '</div>'
                    . '<small class="hint">Automatic: the customer’s 1st, 2nd … order of the day</small></div>';
            } elseif ($no !== '') {
                $out .= '<div class="field"><span class="lbl">Customer order no.</span><div class="val strong">' . h($no) . '</div></div>';
            }
        }
    }
    if ($out !== '') {
        echo '<div class="grid">' . $out . '</div>';
    }
}

function blank_title(array $it): string
{
    $s = item_spec($it);
    return $s ?: 'Item';
}

/** Photos copied from the order being duplicated (same files): tiles with ✕, sent as copy_img[KEY][]. */
function copied_tiles(string $key, array $it, string $kind): string
{
    $out = '';
    foreach ($it['_copy_imgs'] ?? [] as $img) {
        if ((string)($img['kind'] ?? '') !== $kind || empty($img['id'])) {
            continue;
        }
        $out .= '<div class="up-tile done copied"><img src="image.php?f=' . h(urlencode(thumb_path($img['filename']))) . '" alt="">'
            . '<button type="button" class="up-x" title="Remove this photo" aria-label="Remove this photo">✕</button>'
            . '<input type="hidden" name="copy_img[' . h($key) . '][]" value="' . (int)$img['id'] . '"></div>';
    }
    return $out;
}

/** Neck label / chest logo: switch + name + their own images (shown for printed and plain T-shirts). */
function addon_edit(string $key, array $it, string $kind, array $imgs): void
{
    $ad = ITEM_ADDONS[$kind];
    if (!can_view($ad['field'])) {
        return;
    }
    $on = !empty($it[$ad['on']]);
    $own = images_of($imgs, $kind);
    if (!can_edit($ad['field'])) {
        echo '<div class="neck-row"><span class="lbl">' . h($ad['label']) . '</span><div class="val">' . ($on ? $ad['icon'] . ' ' . h($it[$ad['field']] ?: 'Yes') : '<span class="muted">No ' . h(strtolower($ad['label'])) . '</span>') . '</div>';
        if ($on && $own && can_view('mockups')) {
            echo '<div class="gallery small-gallery">';
            foreach ($own as $img) {
                echo '<a href="image.php?f=' . h(urlencode($img['filename'])) . '" class="gal-item" data-full="image.php?f=' . h(urlencode($img['filename'])) . '"><img src="image.php?f=' . h(urlencode(thumb_path($img['filename']))) . '" alt=""></a>';
            }
            echo '</div>';
        }
        echo '</div>';
        return;
    }
    ?>
    <div class="neck-row" data-neck="<?= $kind ?>">
      <input type="hidden" name="items[<?= h($key) ?>][<?= $ad['on'] ?>]" value="0">
      <label class="switch">
        <input type="checkbox" name="items[<?= h($key) ?>][<?= $ad['on'] ?>]" value="1" <?= $on ? 'checked' : '' ?> data-neck-toggle>
        <span class="switch-ui" aria-hidden="true"></span>
        <span class="switch-label"><?= h($ad['label']) ?></span>
      </label>
      <div class="neck-text" <?= $on ? '' : 'hidden' ?>>
        <div class="field">
          <span class="lbl"><?= h($ad['text_label']) ?></span>
          <input type="text" name="items[<?= h($key) ?>][<?= $ad['field'] ?>]" value="<?= h((string)$it[$ad['field']]) ?>" placeholder="<?= h($ad['placeholder']) ?>" <?= $kind === 'neck' ? 'list="dl_necklabel"' : '' ?> autocomplete="off">
        </div>
        <?php if ($kind === 'neck' && can_view('item_price')): $nr = $it['neck_rate'] ?? null; ?>
          <div class="field neck-price">
            <span class="lbl">Neck label price ₹ / pc</span>
            <input type="number" inputmode="decimal" step="any" min="0" class="no-spin" name="items[<?= h($key) ?>][neck_rate]"
                   value="<?= h($nr === null || $nr === '' ? '' : rtrim(rtrim((string)$nr, '0'), '.')) ?>" placeholder="Auto" data-neck-rate<?= can_edit('item_price') ? '' : ' disabled' ?>>
            <small class="hint" data-neck-note>Auto: ₹<?= h(rtrim(rtrim(number_format(neck_label_price(1), 2, '.', ''), '0'), '.')) ?> per piece, ₹<?= h(rtrim(rtrim(number_format(neck_label_price(10), 2, '.', ''), '0'), '.')) ?> for 10+ · free with an A4 / A3 / A2 print. Type to change.</small>
          </div>
        <?php endif; ?>
        <?php if (can_view('mockups')): ?>
          <?php if ($own): ?>
            <div class="gallery edit small-gallery">
              <?php foreach ($own as $img): ?>
                <label class="gal-item">
                  <img src="image.php?f=<?= h(urlencode(thumb_path($img['filename']))) ?>" alt="">
                  <?php if (can_edit('mockups')): ?><span class="del"><input type="checkbox" name="delete_images[]" value="<?= (int)$img['id'] ?>"> Remove</span><?php endif; ?>
                </label>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <?php if (can_edit('mockups')): ?>
            <label class="upload-box small-upload">
              <input type="file" name="item_<?= $kind ?>[<?= h($key) ?>][]" accept="image/*" multiple data-preview>
              <span class="upload-icon" aria-hidden="true"><?= $ad['icon'] ?></span>
              <span><b><?= h($ad['label']) ?> mock-up</b><small>Photo or design of the <?= h(strtolower($ad['label'])) ?></small></span>
            </label>
            <div class="preview"><?= copied_tiles($key, $it, $kind) ?></div>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
    <?php
}

/** Order page: neck label / chest logo box with its name, images and a "done" tick. */
function addon_view(array $it, string $kind, array $imgs): void
{
    $ad = ITEM_ADDONS[$kind];
    if (!can_view($ad['field']) || empty($it[$ad['on']])) {
        return;
    }
    $own = can_view('mockups') ? images_of($imgs, $kind) : [];
    $done = !empty($it[$ad['done']]);
    ?>
    <div class="addon-box">
      <div class="addon-head">
        <span class="addon-title"><?= $ad['icon'] ?> <?= h($ad['label']) ?><?= $it[$ad['field']] !== '' && $it[$ad['field']] !== null ? ': <b>' . h($it[$ad['field']]) . '</b>' : '' ?></span>
        <?php if (can_view('printed')): ?>
          <button type="button" class="tick addon-tick <?= $done ? 'done' : '' ?>" data-stage="<?= $ad['done'] ?>" data-item="<?= (int)$it['id'] ?>" <?= can_edit('printed') ? '' : 'disabled' ?>
                  title="<?= $done ? h(user_name($it[$ad['done'] . '_by']) . ' · ' . fmt_date($it[$ad['done'] . '_at'], true)) : '' ?>">
            <span class="box"><?= $done ? '✓' : '' ?></span> <?= h($ad['label']) ?> done
          </button>
        <?php endif; ?>
      </div>
      <?php if ($own): ?>
        <div class="gallery small-gallery">
          <?php foreach ($own as $img): ?>
            <a href="image.php?f=<?= h(urlencode($img['filename'])) ?>" class="gal-item" data-full="image.php?f=<?= h(urlencode($img['filename'])) ?>"><img loading="lazy" src="image.php?f=<?= h(urlencode(thumb_path($img['filename']))) ?>" alt="<?= h($img['original_name']) ?>"></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <?php
}

/** Print places (front / back / chest / custom): text + print size dropdown each, then any other print fields. */
function print_details_edit(string $key, array $it, array $print, array $always): void
{
    $sizes = print_sizes();
    $spec = print_spec($it);
    $places = array_intersect_key(PRINT_PLACES, $print);
    $editable = array_filter(array_keys($places), 'can_edit');
    $used = [];
    $out = '';
    foreach ($places as $k => [$label, $sizeCol]) {
        $text = (string)($it[$k] ?? '');
        $size = (string)($it[$sizeCol] ?? '');
        $sp = $spec[$k];
        $isUsed = $text !== '' || $size !== '' || $sp['m'] !== 'dtf' || $sp['st'] || $sp['pr'] !== null || $sp['n'] > 1 || $sp['sd'] !== '';
        $used[$k] = $isUsed;
        if (in_array($k, PRINT_PLACES_OLD, true) && !$isUsed) {
            continue; // chest print: only on items that already have one
        }
        $sleeve = $k === 'sleeve_print';
        $nm = fn($f) => 'items[' . h($key) . '][spec][' . $k . '][' . $f . ']';
        $fmt = fn($v) => $v === null ? '' : rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.');
        if (can_edit($k)) {
            $out .= '<div class="field full print-place" data-place="' . $k . '" data-method="' . h($sp['m']) . '"' . ($isUsed ? '' : ' hidden') . '>'
                . '<div class="pp-head"><span class="lbl">' . h($label) . '</span><button type="button" class="icon-btn small" data-pp-off title="Remove this print" aria-label="Remove ' . h($label) . '">✕</button></div>';
            $m = '<select name="' . $nm('m') . '" aria-label="' . h($label) . ' method" data-pm>';
            foreach (PRINT_METHODS as $mk => $ml) {
                if ($sleeve && !in_array($mk, SLEEVE_METHODS, true)) {
                    continue;
                }
                $m .= '<option value="' . $mk . '"' . ($mk === $sp['m'] ? ' selected' : '') . '>' . h($ml) . '</option>';
            }
            $sd = '';
            if ($sleeve) {
                $sd = '<label class="pp-sd"><span>Which sleeve</span><select name="' . $nm('sd') . '" aria-label="Which sleeve" data-psd><option value="">Choose…</option>';
                foreach (SLEEVE_SIDES as $sk => $sl) {
                    $sd .= '<option value="' . $sk . '"' . ($sk === $sp['sd'] ? ' selected' : '') . '>' . h($sl) . '</option>';
                }
                $sd .= '</select></label>';
            }
            $opts = $sizes;
            if ($size !== '' && !in_array($size, $opts, true)) {
                $opts[] = $size;
            }
            $sz = '<select name="items[' . h($key) . '][' . $sizeCol . ']" aria-label="' . h($label) . ' size" data-other="1" data-ps><option value="">Choose…</option>';
            foreach ($opts as $o) {
                $sz .= '<option' . ($o === $size ? ' selected' : '') . '>' . h($o) . '</option>';
            }
            $out .= '<div class="pp-row">' . $sd
                . '<label class="pp-m"><span>Method</span>' . $m . '</select></label>'
                . '<label class="pp-sizebox"><span>Size</span>' . $sz . '</select></label>'
                . ($sleeve ? '<input type="hidden" name="' . $nm('n') . '" value="' . (int)$sp['n'] . '" data-pn>'
                    : '<label class="pp-n"><span>Prints</span><input type="number" inputmode="numeric" min="1" max="20" step="1" name="' . $nm('n') . '" value="' . (int)$sp['n'] . '" data-pn></label>')
                . '<label class="pp-st"><span>Stitches</span><input type="number" inputmode="numeric" min="0" step="100" name="' . $nm('st') . '" value="' . ($sp['st'] ?: '') . '" placeholder="e.g. 8000" data-pst></label>'
                . '<label class="pp-dg"><span>Digitizing ₹</span><input type="number" min="0" step="any" class="no-spin" name="' . $nm('dg') . '" value="' . h($fmt($sp['dg'])) . '" placeholder="optional"></label>'
                . '<label class="pp-pr"><span>Price ₹ / print</span><input type="number" min="0" step="any" class="no-spin" name="' . $nm('pr') . '" value="' . h($fmt($sp['pr'])) . '" placeholder="type" data-ppr></label>'
                . '</div><small class="pp-hint hint" data-pp-hint></small>'
                . '<textarea name="items[' . h($key) . '][' . $k . ']" rows="2" placeholder="What to print here (text, position, colour…)">' . h($text) . '</textarea></div>';
        } elseif ($isUsed) {
            $mt = print_method_text($sp);
            $out .= '<div class="field full print-place"><div class="pp-head"><span class="lbl">' . h($label) . '</span>'
                . ($mt !== '' ? '<span class="tag">' . h($mt) . '</span>' : '') . ($size !== '' ? '<span class="tag">' . h($size) . '</span>' : '')
                . '</div><div class="val">' . ($text !== '' ? nl2br(h($text)) : '<span class="muted">—</span>') . '</div></div>';
        }
    }
    if ($editable) {
        echo '<div class="pp-toggles" role="group" aria-label="Where do you print?"><span class="lbl">Where do you print?</span>';
        foreach ($editable as $k) {
            if (in_array($k, PRINT_PLACES_OLD, true) && !$used[$k]) {
                continue;
            }
            echo '<button type="button" class="pp-toggle' . ($used[$k] ? ' on' : '') . '" data-pp-toggle="' . $k . '" aria-pressed="' . ($used[$k] ? 'true' : 'false') . '">'
                . h(str_replace(' print', '', $places[$k][0])) . '</button>';
        }
        echo '</div><p class="hint pp-empty"' . (array_filter($used) ? ' hidden' : '') . '>Tap the places this item is printed — front, back, sleeve or a custom place.</p>';
    }
    if ($out !== '') {
        echo '<div class="grid pp-list">' . $out . '</div>';
    }
    $rest = array_diff_key($print, PRINT_PLACES);
    if ($rest) {
        render_fields($it, $rest, true, fn($k) => "items[$key][$k]", $always);
    }
}

/** One item card in the edit form. $key is "e<ID>", "n<N>", or "__KEY__" for the add-item template. */
function item_card_edit(string $key, array $it, array $imgs, int $num, array $itemFields, array $always, bool $canAddItems): void
{
    $p = fn($k) => "items[$key][$k]";
    $vals = json_encode(['gsm' => $it['gsm'], 'product' => $it['product'], 'color' => $it['color'], 'size' => $it['size']], JSON_UNESCAPED_UNICODE);
    $blank = array_filter($itemFields, fn($f, $k) => $f['group'] === 'Blank T-shirt' && $k !== 'quantity', ARRAY_FILTER_USE_BOTH);
    $print = array_filter($itemFields, fn($f, $k) => !in_array($f['group'], ['Blank T-shirt', 'Item'], true) && !in_array($k, ['neck_label', 'chest_logo'], true), ARRAY_FILTER_USE_BOTH);
    $type = $it['item_type'] ?? (!empty($it['plain']) ? 'plain' : 'print');
    $plain = $type === 'plain';
    $icons = ['print' => '🎨', 'plain' => '👕', 'print_only' => '🖨', 'dtf_roll' => '🧻'];
    ?>
    <section class="panel item-card type-<?= h($type) ?>" data-key="<?= h($key) ?>" data-values="<?= h($vals) ?>">
      <div class="item-head">
        <h2><span class="item-num"><?= $num ?></span> Item</h2>
        <?php if ($canAddItems): ?>
          <div class="item-tools">
            <button type="button" class="btn small sizes-btn" data-size-grid title="The same T-shirt in several sizes: type pieces per size">📏 Many sizes</button>
            <button type="button" class="btn small dup-btn" data-dup-item title="Add a copy of this item below — then change colour, size or quantity">⧉ Duplicate</button>
            <?php if ($it['id']): ?>
              <label class="icon-btn remove-toggle" title="Remove this item"><input type="checkbox" name="<?= h($p('delete')) ?>" value="1"> 🗑</label>
            <?php else: ?>
              <button type="button" class="icon-btn" data-remove-item title="Remove this item" aria-label="Remove item">✕</button>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
      <input type="hidden" name="<?= h($p('keep')) ?>" value="1">
      <?php if (can_edit('product')): ?>
        <div class="seg-toggle type-toggle" role="radiogroup" aria-label="Item type">
          <?php foreach (ITEM_TYPES as $tk => $tl): ?>
            <label><input type="radio" name="<?= h($p('item_type')) ?>" value="<?= $tk ?>" <?= $type === $tk ? 'checked' : '' ?> data-type-toggle><span><?= $icons[$tk] ?> <?= h(['print' => 'T-shirt + print', 'plain' => 'Plain T-shirt', 'print_only' => 'Print only', 'dtf_roll' => 'DTF roll'][$tk] ?? $tl) ?></span></label>
          <?php endforeach; ?>
        </div>
      <?php elseif ($type !== 'print'): ?>
        <p><span class="badge plain"><?= h(ITEM_TYPES[$type]) ?></span></p>
      <?php endif; ?>
      <?php if (can_view('sub_order_id')): ?>
        <div class="grid sub-order">
          <div class="field"><span class="lbl">Sub-order ID <small class="muted">(optional)</small></span>
            <?php if (can_edit('sub_order_id')): ?>
              <input type="text" name="<?= h($p('sub_order_id')) ?>" value="<?= h($it['sub_order_id'] ?? '') ?>" placeholder="e.g. C1246-2" autocomplete="off">
            <?php else: ?><div class="val"><?= h(($it['sub_order_id'] ?? '') ?: '—') ?></div><?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
      <?php if (can_edit('mockups') && !empty($GLOBALS['hasDesigns'])): ?>
        <div class="design-pick design-only">
          <?php $pick = (int)($it['design_pick'] ?? 0); $pickName = '';
          foreach ($GLOBALS['designs'] as $dd) { if ($dd['id'] === $pick) { $pickName = $dd['name'] . ($dd['code'] !== '' ? ' · ' . $dd['code'] : ''); } } ?>
          <input type="hidden" name="<?= h($p('design_id')) ?>" value="<?= $pickName !== '' ? $pick : '' ?>" data-design-id>
          <button type="button" class="btn design-btn" data-pick-design>⭐ <span>Pick a saved design</span></button>
          <div class="design-chosen" hidden></div>
          <?php if ($pickName !== '' || ($it['design_name'] ?? '') !== ''): ?><p class="small design-current">⭐ Saved design: <b><?= h($pickName !== '' ? $pickName : $it['design_name']) ?></b><?= $pickName !== '' ? ' — its mock-ups are added when you save' : '' ?></p><?php endif; ?>
        </div>
      <?php endif; ?>
      <?php if (($it['design_name'] ?? '') !== '' && !(can_edit('mockups') && !empty($GLOBALS['hasDesigns']))): ?><p class="small design-current">⭐ Saved design: <b><?= h($it['design_name']) ?></b></p><?php endif; ?>
      <?php if ($it['printed'] && !$plain): ?><p class="small printed-note">✓ Printed by <?= h(user_name($it['printed_by'])) ?> · <?= h(fmt_date($it['printed_at'], true)) ?></p><?php endif; ?>
      <div class="blank-only"><?php render_fields($it, $blank, true, $p, $always); ?></div>
      <?php if (can_view('quantity')): ?>
        <div class="grid qty-row">
          <div class="field qty-only"><span class="lbl"><span class="qty-lbl-shirt">Quantity</span><span class="qty-lbl-print">Number of prints</span></span>
            <?php if (can_edit('quantity')): ?><?= field_input($p('quantity'), (string)$it['quantity'], 'quantity', ['type' => 'number']) ?>
            <?php else: ?><div class="val"><?= (int)$it['quantity'] ?></div><?php endif; ?>
          </div>
          <div class="field roll-only"><span class="lbl">Roll length (metres) <i class="req">*</i></span>
            <?php if (can_edit('quantity')): ?>
              <div class="unit-input"><input type="number" inputmode="decimal" step="0.1" min="0.1" name="<?= h($p('length_m')) ?>" value="<?= h($it['length_m'] !== null && $it['length_m'] !== '' ? rtrim(rtrim((string)$it['length_m'], '0'), '.') : '') ?>" placeholder="e.g. 2.5" data-roll-len><span>m</span></div>
              <small class="muted">24" wide DTF film</small>
            <?php else: ?><div class="val"><?= h((string)$it['length_m']) ?> m</div><?php endif; ?>
          </div>
          <?php if (can_view('item_price')): $fmt = fn($v) => $v === null || $v === '' ? '' : rtrim(rtrim((string)$v, '0'), '.'); $ro = can_edit('item_price') ? '' : ' disabled'; ?>
            <div class="field rate-field"><span class="lbl">Price ₹ / pc</span>
              <input type="number" inputmode="decimal" step="any" min="0" class="no-spin" name="<?= h($p('rate')) ?>" value="<?= h($fmt($it['rate'] ?? null)) ?>" placeholder="Auto" data-rate<?= $ro ?>>
              <small class="hint field-note" data-rate-note>From the catalog — type to change</small></div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
      <div class="no-roll"><?php addon_edit($key, $it, 'neck', $imgs); addon_edit($key, $it, 'logo', $imgs); ?></div>
      <div class="design-only">
      <?php if (can_view('mockups')): ?>
      <div class="field full mockup-field">
        <span class="lbl">Mock-up images</span>
        <?php $mockImgs = images_of($imgs, ''); if ($mockImgs): ?>
          <div class="gallery edit">
            <?php foreach ($mockImgs as $img): ?>
              <label class="gal-item">
                <img src="image.php?f=<?= h(urlencode(thumb_path($img['filename']))) ?>" alt="">
                <?php if (!empty($img['from_design'])): ?><span class="del">⭐ From design</span><?php elseif (can_edit('mockups')): ?><span class="del"><input type="checkbox" name="delete_images[]" value="<?= (int)$img['id'] ?>"> Remove</span><?php endif; ?>
              </label>
            <?php endforeach; ?>
          </div>
        <?php elseif (!can_edit('mockups')): ?>
          <p class="muted small">No mock-up.</p>
        <?php endif; ?>
        <?php if (can_edit('mockups')): ?>
          <label class="upload-box">
            <input type="file" name="item_mockups[<?= h($key) ?>][]" accept="image/*" multiple data-preview>
            <span class="upload-icon" aria-hidden="true">📷</span>
            <span><b>Add mock-up photos</b><small>Front, back… take a photo or choose from gallery</small></span>
          </label>
          <div class="preview"><?= copied_tiles($key, $it, '') ?></div>
        <?php endif; ?>
      </div>
      <?php endif; ?>
      <?php if ($print): $filled = array_filter(array_keys($print), fn($k) => val($it, $k) !== '' || (isset(PRINT_PLACES[$k]) && ($it[PRINT_PLACES[$k][1]] ?? '') !== '')); ?>
        <details class="print-details" open>
          <summary>✍️ Prints <span class="muted small">where, how and what to print — sets the printing price</span></summary>
          <?php if (can_view('item_price')): ?><p class="pp-total" data-print-note>Printing: tap where this item is printed — the price comes from the catalog.</p><?php endif; ?>
          <?php print_details_edit($key, $it, $print, $always); ?>
        </details>
      <?php endif; ?>
      </div>
      <?php if ($canAddItems): ?>
        <div class="item-foot"><button type="button" class="btn dup-foot" data-dup-item>⧉ Duplicate this item <small>same T-shirt, prints &amp; mock-ups — change what differs</small></button></div>
      <?php endif; ?>
    </section>
    <?php
}

/** Bill step on the order form: type, customer GSTIN, discount, shipping, payment and a live preview. Made / updated when the order is saved. */
function order_bill_panel(?array $o): void
{
    $bill = $o ? order_auto_bill((int)$o['id']) : null;
    $other = $o && !$bill ? q('SELECT id, number FROM bills WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$o['id']])->fetch() : null;
    $cust = $o && $o['customer_id'] !== '' ? q('SELECT gstin FROM customers WHERE code = ?', [$o['customer_id']])->fetch() : null;
    $v = $bill ?: ['bill_gstin' => $cust['gstin'] ?? '', 'bill_state' => setting('inv_state', 'Kerala'), 'discount' => 0, 'shipping' => 0, 'branding' => 'plain'];
    $locked = $bill && ($bill['status'] !== 'final' || $bill['converted_to']);
    $edit = can_edit('bill');
    $ro = $edit ? '' : ' disabled';
    $n = fn($x) => (float)$x ? rtrim(rtrim((string)$x, '0'), '.') : '';
    $oldOrder = $o && !$bill && $o['created_at'] < setting('auto_bill_since', '2000-01-01');
    ?>
    <section class="panel bill-panel" data-gst="<?= h(setting('inv_default_gst', '5')) ?>" data-gst-print="<?= h((string)print_only_gst()) ?>" data-seller-state="<?= h(setting('inv_state', 'Kerala')) ?>">
      <?php if ($other): ?>
        <p>This order already has bill <a href="bill.php?id=<?= (int)$other['id'] ?>"><?= h($other['number']) ?></a> (made by hand). Change it on the bill page.</p>
      <?php elseif ($bill && !$locked && ($lockWhy = bill_lock_reason($bill))): ?>
        <p class="bill-locked">🔒 <?= h(bill_label($bill)) ?> <a href="bill.php?id=<?= (int)$bill['id'] ?>"><b><?= h($bill['number']) ?></b></a> · <?= h(money((float)$bill['total'], 0)) ?> is locked —
          <?= $lockWhy === 'paid' ? 'paid in full' : 'older than ' . (int)setting('bill_lock_days', '30') . ' days' ?>, so changes to this order do not change it.
          <?= can_edit('bill') ? 'To change it, edit the bill itself.' : '' ?><?= (float)$bill['paid'] < (float)$bill['total'] - 0.005 ? ' Payments: use the Payment box on the order page.' : '' ?></p>
      <?php elseif ($locked): ?>
        <p>Bill <a href="bill.php?id=<?= (int)$bill['id'] ?>"><?= h($bill['number']) ?></a> is <?= $bill['status'] === 'cancelled' ? 'cancelled' : 'converted' ?>, so it is not changed with the order.</p>
      <?php else: ?>
        <?php if ($bill): ?>
          <p class="small"><?= h(bill_label($bill)) ?> <a href="bill.php?id=<?= (int)$bill['id'] ?>"><b><?= h($bill['number']) ?></b></a> · <?= h(money((float)$bill['total'], 0)) ?><?= (float)$bill['paid'] > 0 ? ' · received ' . h(money((float)$bill['paid'], 0)) : '' ?> — updated with the order when you save.<?= $bill['no_stock'] ? ' <span class="muted">(older order: stock is not taken again)</span>' : '' ?></p>
          <input type="hidden" name="bill[type]" value="<?= h($bill['type']) ?>">
        <?php elseif ($oldOrder): ?>
          <input type="hidden" name="bill[type]" value="none">
          <label class="field check"><input type="checkbox" name="bill[type]" value="invoice" data-make-bill<?= $ro ?>> Make an invoice for this older order <small class="muted">(its stock is not taken again)</small></label>
        <?php else: ?>
          <input type="hidden" name="bill[type]" value="invoice">
          <p class="hint" data-stock-note>An <b>invoice</b> (no branding, GST added) is made when you save, and the T-shirts are taken out of stock.</p>
        <?php endif; ?>
        <label class="gst-switch"><input type="checkbox" name="bill[gst]" value="1" <?= ($v['branding'] ?? 'plain') === 'looma' ? 'checked' : '' ?><?= $ro ?>>
          <span><b>Make it a GST bill</b><small>Tax invoice with your company name, address, GSTIN and bank details — only when the customer needs it.</small></span></label>
        <div class="bill-fields">
          <div class="grid">
            <label class="field"><span class="lbl">Customer GSTIN</span><input name="bill[gstin]" value="<?= h((string)$v['bill_gstin']) ?>" maxlength="15" placeholder="If a business"<?= $ro ?>></label>
            <label class="field"><span class="lbl">State</span><input name="bill[state]" value="<?= h((string)$v['bill_state']) ?>" list="dlStates" placeholder="<?= h(setting('inv_state', 'Kerala')) ?>" data-bstate<?= $ro ?>><small class="hint">Other state → IGST</small></label>
            <label class="field"><span class="lbl">Discount ₹</span><input type="number" step="any" min="0" class="no-spin" name="bill[discount]" value="<?= h($n($v['discount'])) ?>" placeholder="0" data-bdisc<?= $ro ?>></label>
            <label class="field"><span class="lbl">Shipping charge ₹<?= ship_gst_rate() > 0 ? ' <small class="muted">+ ' . h(qty_fmt(ship_gst_rate())) . '% GST</small>' : '' ?></span><input type="number" step="any" min="0" class="no-spin" name="bill[shipping]" value="<?= h($n($v['shipping'])) ?>" placeholder="0" data-bship<?= $ro ?>></label>
            <label class="field" data-pgst-wrap hidden><span class="lbl">GST % on print only / DTF</span><input type="number" step="any" min="0" max="28" class="no-spin" name="bill[print_gst]" value="<?= h(qty_fmt($bill && $bill['print_gst'] !== null ? (float)$bill['print_gst'] : print_only_gst())) ?>" data-bpgst<?= $ro ?>><small class="hint">18% for print-only and DTF sheets — change it for this order if needed</small></label>
            <?php if ($edit): ?>
            <label class="field"><span class="lbl"><?= $bill ? 'Payment received now ₹' : 'Advance received ₹' ?></span><input type="number" step="any" min="0" class="no-spin" name="bill[paid]" placeholder="0" data-pay-amount>
              <span class="pay-quick"><button type="button" class="chip" data-pay-half>50% advance</button><button type="button" class="chip" data-pay-full>Full amount</button></span></label>
            <label class="field"><span class="lbl">Paid by</span><select name="bill[pay_mode]"><?php foreach (PAY_MODES as $m): ?><option><?= $m ?></option><?php endforeach; ?></select></label>
            <?php endif; ?>
          </div>
          <h3 class="est-h3">Bill preview <small class="muted">— updates as you fill the order</small></h3>
          <div class="table-wrap"><table class="table compact bill-preview" id="billPreview"><tbody><tr><td class="muted">Choose a T-shirt and quantity above.</td></tr></tbody></table></div>
          <p class="hint">Prices: T-shirts by the total pieces of each product (10+, 25+ … cost less), DTF by size and number of prints (10+ pieces cheaper; neck label free with an A2/A3/A4 print), embroidery by stitches. Type a price on an item to use your own. You can still change the bill after saving.</p>
        </div>
        <datalist id="dlStates"><?php foreach (['Kerala', 'Tamil Nadu', 'Karnataka', 'Maharashtra', 'Delhi', 'Telangana', 'Andhra Pradesh', 'Goa', 'Gujarat', 'Rajasthan', 'Uttar Pradesh', 'West Bengal', 'Punjab', 'Haryana', 'Madhya Pradesh', 'Bihar', 'Odisha', 'Assam', 'Puducherry'] as $stt): ?><option value="<?= $stt ?>"><?php endforeach; ?></datalist>
      <?php endif; ?>
    </section>
    <?php
}

$history = (!$isNew && is_admin())
    ? q('SELECT * FROM order_log WHERE order_id = ? ORDER BY id DESC LIMIT 150', [$id])->fetchAll()
    : [];
$itemNo = [];
foreach ($items as $i => $it) {
    $itemNo[(int)$it['id']] = $i + 1;
}
$totalQty = array_sum(array_map(fn($it) => (int)$it['quantity'], $items));

$pageTitle = $isNew ? 'New order' : order_no($id);
$active = $isNew ? 'new' : 'orders';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head">
  <div>
    <a class="back" href="orders.php">← Orders</a>
    <h1><?= $isNew ? 'New order' : h(order_no($id)) ?>
      <?php if (!$isNew && can_view('customer_id') && customer_order_no($o) !== ''): ?><span class="cust-chip"><?= h(customer_order_no($o)) ?></span><?php endif; ?>
      <?php if ($st): ?><span class="badge <?= h($st['key']) ?>" id="statusBadge"><?= h($st['label']) ?></span><?php endif; ?>
      <?php if ($st && $st['delayed']): ?><span class="badge delayed">⚠ Delayed</span><?php endif; ?>
      <?php if (!$isNew && can_view('proof_needed')): ?><?= proof_status_html($o) ?><?php endif; ?>
      <?php if (!$isNew && can_view('payment_type') && $o['payment_type'] === 'cod'): ?><?= payment_badge($o) ?><?php endif; ?>
    </h1>
    <?php if (!$isNew): ?>
      <p class="muted small"><?= plural(count($items), 'item') ?> · <?= plural($totalQty, 'pc', 'pcs') ?> ·
        created <?= h(fmt_date($o['created_at'], true)) ?> by <?= h(user_name($o['created_by'])) ?>
        <?php if ($o['updated_at']): ?> · updated <?= h(fmt_date($o['updated_at'], true)) ?> by <?= h(user_name($o['updated_by'])) ?><?php endif; ?></p>
    <?php endif; ?>
  </div>
  <?php if (!$isNew && !$editing): ?>
  <div class="actions">
    <?php if ($canEditAny): ?><a class="btn primary" href="order.php?id=<?= $id ?>&edit=1">✎ Edit</a><?php endif; ?>
    <?php if (cap('slips')): ?><a class="btn" href="slip.php?id=<?= $id ?>">🖨 Shipping label</a><?php endif; ?>
    <?php if (cap('billing') && ($orderBills = q('SELECT id, number, type, status, total FROM bills WHERE order_id = ? ORDER BY id', [$id])->fetchAll())): ?>
      <details class="dropdown">
        <summary class="btn">🧾 Bill<?= $orderBills ? ' (' . count($orderBills) . ')' : '' ?></summary>
        <div class="menu">
          <?php foreach ($orderBills as $ob): ?><a href="bill.php?id=<?= (int)$ob['id'] ?>"><?= h($ob['number']) ?> · ₹<?= h(inr_number((float)$ob['total'], 0)) ?><?= $ob['status'] === 'cancelled' ? ' <small>(cancelled)</small>' : '' ?></a><?php endforeach; ?>
        </div>
      </details>
    <?php endif; ?>
    <?php if (can_view('ship_phone') && ($waConfirm = whatsapp_link($o, 'confirm'))): $waShipped = whatsapp_link($o, 'shipped'); ?>
      <details class="dropdown">
        <summary class="btn wa-btn"><?= wa_icon() ?> WhatsApp</summary>
        <div class="menu">
          <a href="<?= h($waConfirm) ?>" target="_blank" rel="noopener">📝 Order confirmation</a>
          <a href="<?= h($waShipped) ?>" target="_blank" rel="noopener" class="<?= $o['shipped'] ? '' : 'muted' ?>">🚚 Shipped + tracking<?= $o['tracking_no'] === '' ? ' <small>(no tracking yet)</small>' : '' ?></a>
          <a href="https://wa.me/<?= h(preg_replace('/\D/', '', parse_url($waConfirm, PHP_URL_PATH))) ?>" target="_blank" rel="noopener">💬 Open chat (no message)</a>
        </div>
      </details>
    <?php endif; ?>
    <?php if (cap('create')): ?><a class="btn" href="order.php?new=1&copy=<?= $id ?>">Duplicate</a><?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<?php if (!$isNew && !$editing && $o['shipped'] && can_view('ship_phone') && ($waShipped ?? null) && empty($_GET['edit'])): ?>
  <a class="wa-banner" href="<?= h($waShipped) ?>" target="_blank" rel="noopener">
    <?= wa_icon() ?><span><b>Send shipping update on WhatsApp</b><small>Opens WhatsApp with <?= h($o['courier'] ?: 'courier') ?><?= $o['tracking_no'] !== '' ? ' · ' . h($o['tracking_no']) : '' ?> filled in</small></span><span aria-hidden="true">›</span>
  </a>
<?php endif; ?>

<?php if (!$isNew && !$editing && can_view('proof_needed') && ($pp = proof_parts($o))): $canTick = can_edit('proof_needed') || can_edit('printed') || can_edit('packed'); ?>
  <section class="panel proof-panel <?= proof_pending($o) ? 'pending' : 'done' ?>">
    <b><?= proof_pending($o) ? '📸 The customer wants to see the T-shirt while it is made' : '✓ Photo / video sent to the customer' ?></b>
    <div class="proof-actions">
      <?php foreach ($pp as $k => $sent): ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="what" value="<?= $k ?>">
          <?php if ($sent): ?>
            <span class="proof-flag sent">✓ <?= ucfirst($k) ?> sent · <?= h(user_name($o[$k . '_sent_by'])) ?>, <?= h(fmt_date($o[$k . '_sent_at'], true)) ?></span>
            <?php if ($canTick): ?><button class="btn small ghost" name="action" value="proof_unsent" title="Undo">↺</button><?php endif; ?>
          <?php elseif ($canTick): ?>
            <button class="btn" name="action" value="proof_sent"><?= $k === 'video' ? '🎥' : '📷' ?> Mark <?= $k ?> sent</button>
          <?php else: ?><span class="proof-flag"><?= ucfirst($k) ?> needed</span><?php endif; ?>
        </form>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<?php if ($errors): ?><div class="alert err"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>

<?php if (!$isNew && !$editing): ?>
<!-- ============================== VIEW ============================== -->
<?php require_once __DIR__ . '/inc/partners.php'; if ($chg = partner_change_for_order($id)): ?>
  <div class="alert warn">🔁 <b><?= h($chg['name']) ?> asked for a change</b> (<?= h($chg['ref']) ?>, <?= h(fmt_date($chg['change_at'], true)) ?>): <?= nl2br(h((string)$chg['change_req'])) ?>
    <br><a href="partner_orders.php?tab=changes">Answer it in Partner orders →</a></div>
<?php endif; ?>
<?php if ($plab = partner_label_for_order($id)): ?>
  <div class="alert warn po-label-alert">🏷 <b>The partner booked the courier — use their label</b> (<?= h($plab['ref']) ?>): <a href="<?= h(base_url('image.php?f=' . urlencode($plab['label_file']))) ?>" target="_blank" rel="noopener">open / print the label</a></div>
<?php endif; ?>
<section class="panel ticks-panel" data-id="<?= $id ?>">
  <?php $stageTick = function (string $s) use ($o): void { if (!can_view($s)) return; ?>
    <button type="button" class="tick big <?= $o[$s] ? 'done' : '' ?>" data-stage="<?= $s ?>" <?= can_edit($s) ? '' : 'disabled' ?>>
      <span class="box"><?= $o[$s] ? '✓' : '' ?></span>
      <span><b><?= h(STAGE_LABELS[$s]) ?></b><small class="by"><?= $o[$s] ? h(user_name($o[$s . '_by']) . ' · ' . fmt_date($o[$s . '_at'], true)) : (can_edit($s) ? 'Tap to mark' : 'Not yet') ?></small></span>
    </button>
  <?php }; $stageTick('print_processed'); ?>
  <?php $rec = order_received($o); foreach (outside_methods($o) as $m): $r = $rec[$m] ?? null; ?>
    <button type="button" class="tick big recv-tick pm-<?= $m ?> <?= $r ? 'done' : '' ?>" data-stage="recv_<?= $m ?>" <?= can_tick_received() ? '' : 'disabled' ?>>
      <span class="box"><?= $r ? '✓' : '' ?></span>
      <span><b><?= h(RECEIVED_LABELS[$m]) ?></b><small class="by"><?= $r ? h(user_name($r['by']) . ' · ' . fmt_date($r['at'], true)) : (can_tick_received() ? 'Tap when it comes back' : 'Not yet') ?></small></span>
    </button>
  <?php endforeach; ?>
  <?php if (can_view('printed')): ?>
    <div class="tick big info <?= $o['printed'] ? 'done' : '' ?>" id="printSummary">
      <span class="box"><?= $o['printed'] ? '✓' : '' ?></span>
      <span><b>Printed</b><small class="by"><?php if ((int)$o['printable_count'] === 0): ?>Plain only · no printing<?php else: ?><span data-printed-count><?= (int)$o['printed_count'] ?></span> of <?= plural((int)$o['printable_count'], 'item') ?><?php endif; ?></small></span>
    </div>
  <?php endif; ?>
  <?php $stageTick('packed'); $stageTick('shipped'); ?>
  <?php if ($ppBox = pp_reason_html($o, true)): ?><?= $ppBox . pp_reasons_datalist() ?><?php endif; ?>
</section>

<?php if (can_view('bill') && ($pb = order_pay_bill($id))):
    $pays = q('SELECT * FROM bill_payments WHERE bill_id = ? ORDER BY paid_on, id', [$pb['id']])->fetchAll();
    $due = round((float)$pb['total'] - (float)$pb['paid'], 2); ?>
<section class="panel pay-panel" id="payment">
  <div class="item-head"><h2>💰 Payment <small class="muted"><a href="bill.php?id=<?= (int)$pb['id'] ?>"><?= h($pb['number']) ?></a></small></h2>
    <span class="badge <?= $due <= 0 ? 'shipped' : ((float)$pb['paid'] > 0 ? 'printing' : 'delayed') ?>"><?= $due <= 0 ? 'Paid' : ((float)$pb['paid'] > 0 ? 'Part paid' : 'Not paid') ?></span></div>
  <div class="pay-sums">
    <div><span>Bill total</span><b><?= h(money((float)$pb['total'], 0)) ?></b></div>
    <div><span>Received</span><b class="ok-text"><?= h(money((float)$pb['paid'], 0)) ?></b></div>
    <div><span>Balance</span><b class="<?= $due > 0 ? 'err-text' : '' ?>"><?= h(money(max(0, $due), 0)) ?></b></div>
  </div>
  <?php if ($pays): ?>
    <div class="table-wrap"><table class="table compact"><tbody>
      <?php foreach ($pays as $py): ?>
        <tr><td><?= h(fmt_date($py['paid_on'])) ?></td><td><?= h($py['note'] !== '' ? $py['note'] : 'Payment') ?></td><td><?= h($py['mode']) ?></td><td class="num"><b><?= h(money((float)$py['amount'], 0)) ?></b></td>
          <td><?php if (can_edit('bill')): ?><form method="post" class="inline" onsubmit="return confirm('Remove this payment?');"><?= csrf_field() ?><input type="hidden" name="action" value="del_pay"><input type="hidden" name="pay_id" value="<?= (int)$py['id'] ?>"><button class="icon-btn small" title="Remove">✕</button></form><?php endif; ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><p class="muted small">No payment received yet.</p><?php endif; ?>
  <?php if (can_edit('bill') && $due > 0): ?>
    <form method="post" class="grid pay-form">
      <?= csrf_field() ?><input type="hidden" name="action" value="pay">
      <label class="field"><span class="lbl">Amount received ₹</span><input type="number" step="any" min="0" class="no-spin" name="amount" required data-pay-amount>
        <span class="pay-quick"><button type="button" class="chip" data-pay-fill="<?= h((string)$due) ?>">Full balance <?= h(money($due, 0)) ?></button><?php if ((float)$pb['paid'] <= 0): ?><button type="button" class="chip" data-pay-fill="<?= h((string)round((float)$pb['total'] / 2)) ?>">50% advance <?= h(money(round((float)$pb['total'] / 2), 0)) ?></button><?php endif; ?></span></label>
      <label class="field"><span class="lbl">What</span><select name="note"><?php foreach ((float)$pb['paid'] > 0 ? ['Final payment', 'Part payment'] : ['Advance', 'Full payment', 'Part payment'] as $nt): ?><option><?= $nt ?></option><?php endforeach; ?></select></label>
      <label class="field"><span class="lbl">Paid by</span><select name="mode"><?php foreach (PAY_MODES as $m): ?><option><?= $m ?></option><?php endforeach; ?></select></label>
      <label class="field"><span class="lbl">Date</span><input type="date" name="paid_on" value="<?= h(today()) ?>"></label>
      <div class="field"><span class="lbl">&nbsp;</span><button class="btn primary">＋ Record payment</button></div>
    </form>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php $top = array_filter($orderFields, fn($f) => $f['group'] === 'Order'); if ($top): ?>
<section class="panel">
  <h2>Order <?php if ($mb = method_badges($o)): ?><span class="pm-badges"><?= $mb ?></span><?php endif; ?></h2>
  <?php render_fields($o, $top, false, fn($k) => $k, $always); ?>
</section>
<?php endif; ?>
<?php $addr = array_filter($orderFields, fn($f) => $f['group'] === 'Shipping address'); if ($addr && array_filter(array_keys($addr), fn($k) => val($o, $k) !== '')): ?>
<section class="panel address">
  <div class="item-head"><h2>Shipping address</h2><button type="button" class="btn small" data-copy-address>Copy</button></div>
  <?php render_fields($o, $addr, false, fn($k) => $k, []); ?>
</section>
<?php endif; ?>

<div class="items-head">
  <h2><?= plural(count($items), 'item') ?> · <?= plural($totalQty, 'pc', 'pcs') ?></h2>
  <?php if (can_edit('printed') && (int)$o['printable_count'] > 1): ?>
    <button type="button" class="btn small" data-print-all data-id="<?= $id ?>" data-on="<?= $o['printed'] ? '0' : '1' ?>"><?= $o['printed'] ? 'Untick all printed' : '✓ Mark all printed' ?></button>
  <?php endif; ?>
</div>
<?php foreach ($items as $i => $it): $imgs = $images[(int)$it['id']] ?? []; ?>
  <section class="panel item-view <?= $it['plain'] ? 'is-plain' : ($it['printed'] ? 'is-printed' : '') ?>" data-id="<?= $id ?>">
    <div class="item-head">
      <h2><span class="item-num"><?= $i + 1 ?></span> <?= h(blank_title($it)) ?></h2>
      <span class="qty-pill"><?= $it['item_type'] === 'dtf_roll' ? h(rtrim(rtrim((string)$it['length_m'], '0'), '.')) . ' m' : '× ' . (int)$it['quantity'] ?></span>
    </div>
    <div class="item-tags">
      <?php if ($it['item_type'] !== 'print'): ?><span class="badge plain"><?= h(ITEM_TYPES[$it['item_type']] ?? $it['item_type']) ?></span><?php endif; ?>
      <?php if (($it['sub_order_id'] ?? '') !== '' && can_view('sub_order_id')): ?><span class="tag">Sub-order <b>#<?= h($it['sub_order_id']) ?></b></span><?php endif; ?>
      <?php if (($it['design_name'] ?? '') !== ''): ?><span class="tag design-tag">⭐ Design <b><?= h($it['design_name']) ?></b></span><?php endif; ?>
      <?php if (can_view('color') && $it['color'] !== ''): ?><span class="tag"><span class="dot" data-color="<?= h($it['product'] . '|' . $it['color']) ?>"></span><?= h($it['color']) ?></span><?php endif; ?>
      <?php if (can_view('size') && $it['size'] !== ''): ?><span class="tag">Size <b><?= h($it['size']) ?></b></span><?php endif; ?>
      <?php if (can_view('neck_label') && !$it['neck_label_on']): ?><span class="tag tag-off">🏷 No neck label</span><?php endif; ?>
    </div>
    <?php if (!$it['plain']): ?>
      <?php if (can_view('printed')): ?>
        <button type="button" class="tick big item-tick <?= $it['printed'] ? 'done' : '' ?>" data-stage="printed" data-item="<?= (int)$it['id'] ?>" <?= can_edit('printed') ? '' : 'disabled' ?>>
          <span class="box"><?= $it['printed'] ? '✓' : '' ?></span>
          <span><b>Printed</b><small class="by"><?= $it['printed'] ? h(user_name($it['printed_by']) . ' · ' . fmt_date($it['printed_at'], true)) : (can_edit('printed') ? 'Tap when this item is printed' : 'Not yet') ?></small></span>
        </button>
      <?php endif; ?>
      <?php if (can_view('mockups')): ?>
        <?php $mockImgs = images_of($imgs, ''); if ($mockImgs): ?>
          <div class="gallery">
            <?php foreach ($mockImgs as $img): ?>
              <a href="image.php?f=<?= h(urlencode($img['filename'])) ?>" class="gal-item" data-full="image.php?f=<?= h(urlencode($img['filename'])) ?>">
                <img loading="lazy" src="image.php?f=<?= h(urlencode(thumb_path($img['filename']))) ?>" alt="<?= h($img['original_name']) ?>">
              </a>
            <?php endforeach; ?>
          </div>
        <?php elseif ($o['images_cleared_at']): ?>
          <p class="muted small">🗑 Mock-ups removed to free space on <?= h(fmt_date($o['images_cleared_at'])) ?>.</p>
        <?php else: ?>
          <p class="muted small">No mock-up for this item — see print details.</p>
        <?php endif; ?>
      <?php endif; ?>
      <?php $pl = print_lines($it); if ($pl): ?>
        <div class="grid">
          <?php foreach ($pl as $line): ?>
            <div class="field full"><span class="lbl"><?= h($line['label']) ?><?php if ($line['size'] !== ''): ?> <span class="tag size-tag"><?= h($line['size']) ?></span><?php endif; ?></span>
              <div class="val"><?= $line['text'] !== '' ? nl2br(h($line['text'])) : '<span class="muted">—</span>' ?></div></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php render_fields($it, array_diff_key($itemFields, array_flip(['gsm', 'product', 'color', 'size', 'quantity', 'neck_label', 'chest_logo', 'sub_order_id']), PRINT_PLACES), false, fn($k) => $k, []); ?>
    <?php else: ?>
      <p class="muted small">No printing needed — goes straight to packing.</p>
    <?php endif; ?>
    <?php addon_view($it, 'neck', $imgs); addon_view($it, 'logo', $imgs); ?>
  </section>
<?php endforeach; ?>

<?php $ship = array_filter($orderFields, fn($f) => $f['group'] === 'Shipping'); if ($ship && ($o['courier'] !== '' || $o['tracking_no'] !== '')): ?>
<section class="panel">
  <h2>Shipping</h2>
  <?php render_fields($o, $ship, false, fn($k) => $k, []); ?>
</section>
<?php endif; ?>

<?php if (cap('cleanup') && $o['shipped'] && $images): ?>
<form method="post" class="danger-zone" onsubmit="return confirm('Delete all mock-up images of this order to free space? Order details stay.');">
  <?= csrf_field() ?><input type="hidden" name="action" value="clear_images">
  <button class="btn">🗑 Remove mock-up images (free space)</button>
</form>
<?php endif; ?>
<?php if (cap('delete')): ?>
<?php $delPo = q('SELECT ref FROM partner_orders WHERE order_id = ? LIMIT 1', [$id])->fetchColumn(); ?>
<form method="post" class="danger-zone" onsubmit="return confirm(<?= h(json_encode('Delete order ' . order_no($id) . '?' . ($delPo ? ' It is partner order ' . $delPo . ' — the partner will see it cancelled and get their money back (if not shipped).' : ''))) ?>);">
  <?= csrf_field() ?><input type="hidden" name="action" value="delete">
  <button class="btn danger">Delete order</button>
</form>
<?php endif; ?>

<?php else: ?>
<!-- ============================== EDIT ============================== -->
<form method="post" enctype="multipart/form-data" class="order-form" id="orderForm"
      data-new-order="<?= $isNew ? 1 : 0 ?>" data-prefilled="<?= $isNew && ($errors || !empty($_GET['copy']) || !empty($_GET['design']) || !empty($_GET['customer'])) ? 1 : 0 ?>"
      data-catalog="<?= h(json_encode(catalog(), JSON_UNESCAPED_UNICODE)) ?>"
      data-designs="<?= h(json_encode($designs, JSON_UNESCAPED_UNICODE)) ?>"
      data-pricing="<?= h(json_encode(['print' => print_prices(), 'emb' => parse_tiers(emb_rates()), 'min' => PRINT_MIN_QTY, 'ship_gst' => ship_gst_rate()], JSON_UNESCAPED_UNICODE)) ?>">
  <?= csrf_field() ?>
  <?php if (!empty($copyFrom)): ?><input type="hidden" name="copy_from" value="<?= (int)$copyFrom ?>"><?php endif; ?>
  <?php $showBill = can_view('bill'); ?>
  <nav class="steps" aria-label="Order steps">
    <a href="#step-order"><b>1</b> Order details</a>
    <a href="#step-products"><b>2</b> Products &amp; prints</a>
    <?php if ($showBill): ?><a href="#step-bill"><b>3</b> Bill</a><?php endif; ?>
  </nav>

  <h2 class="step-title" id="step-order"><span>1</span> Order details <small class="muted">customer, address, dispatch</small></h2>
  <?php $top = array_filter($orderFields, fn($f) => $f['group'] === 'Order'); if ($top): ?>
  <section class="panel">
    <h2>Customer &amp; order</h2>
    <?php if ($canProduction): ?>
      <label class="prod-tick"><input type="hidden" name="production_sent" value="1"><input type="checkbox" name="production" value="1" data-production <?= !empty($o['production']) ? 'checked' : '' ?>>
        <span><b>🏭 Production order</b><small>Tick if we make these T-shirts for this order. It takes longer, so you set the dispatch date.</small></span></label>
    <?php endif; ?>
    <?php render_fields($o, $top, true, fn($k) => $k, $always); ?>
  </section>
  <?php endif; ?>
  <?php $addr = array_filter($orderFields, fn($f) => $f['group'] === 'Shipping address'); if ($addr): ?>
  <section class="panel">
    <h2>Shipping address <small class="muted">(optional)</small></h2>
    <details class="paste-box" <?= $isNew ? 'open' : '' ?>>
      <summary>📋 Paste the customer’s details <small class="muted">from WhatsApp — name, phone, address, pincode fill in by themselves</small></summary>
      <textarea rows="3" data-paste-addr placeholder="Paste here, e.g.&#10;Rahul Menon&#10;9876543210&#10;House 12, MG Road, Kochi, Kerala 682016"></textarea>
      <small class="hint" data-paste-note></small>
    </details>
    <?php render_fields($o, $addr, true, fn($k) => $k, []); ?>
  </section>
  <?php endif; ?>
  <?php $ship = array_filter($orderFields, fn($f) => $f['group'] === 'Shipping'); if ($ship): ?>
  <section class="panel">
    <h2>Delivery &amp; payment <small class="muted">(optional)</small></h2>
    <?php render_fields($o, $ship, true, fn($k) => $k, ['courier', 'tracking_no']); ?>
  </section>
  <?php endif; ?>

  <h2 class="step-title" id="step-products"><span>2</span> Products &amp; prints <small class="muted">T-shirt, quantity, mock-ups, neck label, prints</small></h2>
  <div id="items">
    <?php $n = 0; foreach ($items as $it): $n++;
        item_card_edit($it['id'] ? 'e' . $it['id'] : 'n' . $n, $it, $images[(int)$it['id']] ?? [], $n, $itemFields, $always, $canAddItems);
    endforeach; ?>
  </div>
  <?php if ($canAddItems): ?>
    <button type="button" class="btn add-item" id="addItem">+ Add another product</button>
    <template id="itemTemplate"><?php item_card_edit('__KEY__', $blankItem, [], 0, $itemFields, $always, $canAddItems); ?></template>
  <?php endif; ?>

  <?php if ($showBill): ?>
  <h2 class="step-title" id="step-bill"><span>3</span> Bill <small class="muted">made when you save · prices from the catalog</small></h2>
  <?php order_bill_panel($isNew ? null : $o); ?>
  <?php endif; ?>

  <div class="sticky-actions">
    <span class="total-pcs"><span id="totalPcs"></span><?php if (can_view('bill')): ?> <b id="billTotalBar"></b><?php endif; ?></span>
    <button class="btn primary"><?= $isNew ? ($showBill ? 'Create order &amp; bill' : 'Create order') : 'Save changes' ?></button>
    <?php if ($showBill): ?><button type="submit" class="btn quote-btn" formaction="quote.php" formtarget="_blank" formnovalidate data-quote title="See and send a quotation — nothing is saved">📝 Quotation</button><?php endif; ?>
    <a class="btn ghost" href="<?= $isNew ? 'orders.php' : 'order.php?id=' . $id ?>">Cancel</a>
  </div>
</form>
<?php endif; ?>

<?php if ($history): ?>
<section class="panel">
  <details>
    <summary><h2 class="inline">History</h2> <span class="muted small">(admin only)</span></summary>
    <ul class="history">
      <?php foreach ($history as $hrow): ?>
        <li><span class="muted"><?= h(fmt_date($hrow['created_at'], true)) ?></span> · <b><?= h(user_name($hrow['user_id'])) ?></b>
          <?php if ($hrow['item_id'] && isset($itemNo[(int)$hrow['item_id']])): ?><span class="badge pending">Item <?= $itemNo[(int)$hrow['item_id']] ?></span><?php endif; ?>
          <?= h(field_label($hrow['field'])) ?>:
          <?php if (in_array($hrow['field'], STAGES, true)): ?>
            <?= $hrow['new_value'] ? 'ticked ✓' : 'unticked' ?>
          <?php else: ?>
            <?php if ($hrow['new_value'] === null): ?><?= h(mb_strimwidth((string)$hrow['old_value'], 0, 80, '…')) ?>
            <?php elseif ($hrow['old_value'] !== null && $hrow['old_value'] !== ''): ?><s><?= h(mb_strimwidth($hrow['old_value'], 0, 60, '…')) ?></s> → <?php endif; ?>
            <?php if ($hrow['new_value'] !== null): ?><?= h(mb_strimwidth((string)$hrow['new_value'], 0, 60, '…')) ?><?php endif; ?>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  </details>
</section>
<?php endif; ?>

<?php if ($editing): ?>
<datalist id="dl_necklabel"><?php foreach (neck_label_suggestions() as $nl): ?><option value="<?= h($nl) ?>"><?php endforeach; ?></datalist>
<?php endif; ?>
<div class="lightbox" id="lightbox" hidden><img alt=""><button type="button" class="lb-close" aria-label="Close">✕</button></div>
<?php if ($editing && $hasDesigns): ?>
<div class="modal" id="designModal" hidden>
  <div class="modal-card" role="dialog" aria-modal="true" aria-label="Pick a saved design">
    <div class="modal-head">
      <h2>Pick a saved design</h2>
      <button type="button" class="icon-btn" data-close-modal aria-label="Close">✕</button>
    </div>
    <input type="search" id="designSearch" placeholder="Search name, code, product…" autocomplete="off">
    <div class="design-grid in-modal" id="designList"></div>
  </div>
</div>
<?php endif; ?>
<script>window.COLOR_HEX = <?= json_encode((function () {
    $m = [];
    foreach (q('SELECT p.name AS product, c.name, c.hex FROM product_colors c JOIN products p ON p.id = c.product_id')->fetchAll() as $c) {
        $m[$c['product'] . '|' . $c['name']] = $c['hex'];
    }
    return $m;
})(), JSON_UNESCAPED_UNICODE) ?>;</script>
<?php require __DIR__ . '/inc/footer.php'; ?>
