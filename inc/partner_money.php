<?php
// Partner money: each partner's price list (T-shirt + print + packing + shipping, before GST), the bill of every
// accepted order (GST invoice when they have a GSTIN; otherwise an internal bill they never see — it keeps stock and
// sales right), and their account: charges, payments (proof → team confirms), COD received for them, payouts.
// Money in is put against the oldest unpaid bills first, so "Payments due" stays right.
declare(strict_types=1);

require_once __DIR__ . '/partners.php';
require_once __DIR__ . '/billing.php';

const PARTNER_PAY_MODES = ['wallet' => 'Wallet — pays in advance', 'per_order' => 'Pay per order', 'daily' => 'Daily bill', 'credit' => 'Credit — limit and days'];
const LEDGER_KINDS = ['charge' => 'Order', 'payment' => 'Payment', 'cod' => 'COD received', 'payout' => 'Paid out to you', 'credit' => 'Credit', 'debit' => 'Charge', 'to_wallet' => 'COD moved to wallet'];
const LEDGER_IN = ['payment', 'cod', 'credit'];
const PARTNER_SHIP_KL = 60.0;   // one piece, Kerala (when the partner has no shipping price of their own)
const PARTNER_SHIP_OUT = 80.0;  // one piece, outside Kerala
const PARTNER_WHOLESALE = 10;   // pieces in one order from which wholesale prices apply
const PARTNER_SHIP_EXTRA = 20.0; // each further piece in a box (when the partner has no price of their own)
const PARTNER_SHIP_BOX = 3;      // pieces per box: every 3 pieces start a new box at the first-piece price

/**
 * Shipping + packing of one order: pieces go in boxes of 3; each box costs the first-piece price, each further piece
 * in it adds the extra price. Kerala ₹60 / ₹20: 1 → 60, 2 → 80, 3 → 100, 4 → 120, 7 → 180, 10 → 240;
 * outside ₹80 / ₹20: 4 → 160, 7 → 240, 10 → 320.
 */
function partner_ship_cost(float $first, float $extra, int $pcs): float
{
    if ($pcs < 1) {
        return 0.0;
    }
    return $first * (int)ceil($pcs / PARTNER_SHIP_BOX) + $extra * (($pcs - 1) % PARTNER_SHIP_BOX);
}

// ---------------------------------------------------------------- prices

/** Price list (before GST): ['tshirt' => [gsm|product => ₹], 'print' => ₹ per piece, 'design' => [id => ₹], 'packing', 'ship_first', 'ship_extra', 'cod_fee']. */
function partner_prices(array $p): array
{
    $s = json_decode((string)($p['settings'] ?? '') ?: '{}', true) ?: [];
    $pr = (array)($s['prices'] ?? []);
    return ['tshirt' => (array)($pr['tshirt'] ?? []), 'print' => (float)($pr['print'] ?? 0), 'design' => (array)($pr['design'] ?? []),
        // shipping of one piece when Looma has not typed their own: ₹60 in Kerala, ₹80 outside
        'packing' => (float)($pr['packing'] ?? 0), 'ship_first' => (float)($pr['ship_first'] ?? PARTNER_SHIP_OUT), 'ship_extra' => (float)($pr['ship_extra'] ?? PARTNER_SHIP_EXTRA),
        'bulk_grams' => (float)($pr['bulk_grams'] ?? 300), 'bulk_kg' => (float)($pr['bulk_kg'] ?? 60),
        'ship_first_kl' => isset($pr['ship_first_kl']) ? (float)$pr['ship_first_kl'] : (isset($pr['ship_first']) ? null : PARTNER_SHIP_KL), 'ship_extra_kl' => isset($pr['ship_extra_kl']) ? (float)$pr['ship_extra_kl'] : null,
        'cod_fee' => (float)($pr['cod_fee'] ?? 0)];
}

/** Admin: prices, GSTIN, GST on/off, how they pay. Returns errors. */
function save_partner_money(int $id, array $in, ?array $qrUpload = null): array
{
    $p = partner_by_id($id);
    if (!$p) {
        return ['Partner not found.'];
    }
    $num = fn($v) => max(0, round((float)str_replace([',', '₹', ' '], '', (string)$v), 2));
    $gstin = strtoupper(preg_replace('/\s/', '', (string)($in['gstin'] ?? '')));
    if ($gstin !== '' && !preg_match('/^\d{2}[A-Z0-9]{13}$/', $gstin)) {
        return ['GSTIN should be 15 letters and numbers (e.g. 32ABCDE1234F1Z5).'];
    }
    $prices = ['tshirt' => [], 'design' => [], 'print' => $num($in['print'] ?? 0), 'packing' => $num($in['packing'] ?? 0),
        'ship_first' => $num($in['ship_first'] ?? 0), 'ship_extra' => $num($in['ship_extra'] ?? 0), 'cod_fee' => $num($in['cod_fee'] ?? 0)];
    $prices['bulk_grams'] = trim((string)($in['bulk_grams'] ?? '')) !== '' ? max(1, $num($in['bulk_grams'])) : 300;
    $prices['bulk_kg'] = trim((string)($in['bulk_kg'] ?? '')) !== '' ? $num($in['bulk_kg']) : 60;
    foreach (['ship_first_kl', 'ship_extra_kl'] as $k) {
        if (trim((string)($in[$k] ?? '')) !== '') {
            $prices[$k] = $num($in[$k]);
        }
    }
    foreach ((array)($in['tshirt'] ?? []) as $k => $v) {
        if (trim((string)$v) !== '') {
            $prices['tshirt'][(string)$k] = $num($v);
        }
    }
    foreach ((array)($in['design'] ?? []) as $k => $v) {
        if (trim((string)$v) !== '') {
            $prices['design'][(string)(int)$k] = $num($v);
        }
    }
    $settings = json_decode((string)($p['settings'] ?? '') ?: '{}', true) ?: [];
    $settings['prices'] = $prices;
    $settings['own_blanks'] = !empty($in['own_blanks']) ? 1 : 0;
    $settings['qr'] = isset(PARTNER_QR_CHOICES[$in['qr'] ?? '']) ? $in['qr'] : 'auto';
    [$qrPath, $qrErr] = partner_qr_store($qrUpload);
    if ($qrErr) {
        return [$qrErr];
    }
    if ($qrPath) {
        $old = (string)($settings['qr_file'] ?? '');
        $settings['qr_file'] = $qrPath;
        $settings['qr'] = 'own';
        if ($old !== '') {
            @unlink(upload_dir() . '/' . $old);
        }
    }
    $ownUpi = trim((string)($in['own_upi'] ?? $settings['own_upi'] ?? ''));
    if ($ownUpi !== '' && !partner_upi_valid($ownUpi)) {
        return ['Their UPI ID “' . $ownUpi . '” is not right — it looks like name@bank.'];
    }
    if ($ownUpi !== '' && $ownUpi !== (string)($settings['own_upi'] ?? '')) {
        $settings['qr'] = 'own'; // a new UPI ID typed / read for them = use it
    }
    $settings['own_upi'] = $ownUpi;
    $settings['own_upi_name'] = trim((string)($in['own_upi_name'] ?? $settings['own_upi_name'] ?? ''));
    if ($settings['qr'] === 'own' && empty($settings['qr_file']) && $ownUpi === '') {
        return ['Upload their own QR picture (or type its UPI ID), or choose another QR.'];
    }
    update_row('partners', $id, ['gstin' => $gstin, 'gst_add' => !empty($in['gst_add']) ? 1 : 0,
        'pay_mode' => isset(PARTNER_PAY_MODES[$in['pay_mode'] ?? '']) ? $in['pay_mode'] : 'credit',
        'credit_limit' => $num($in['credit_limit'] ?? 0), 'credit_days' => max(1, min(120, (int)($in['credit_days'] ?? 15))),
        'settings' => json_encode($settings, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
    if ($gstin !== '') {
        q("UPDATE customers SET gstin = ? WHERE code = ?", [$gstin, $p['code']]);
    }
    return [];
}

/** Kerala pincodes start with 67, 68 or 69. */
function is_kerala_pincode(string $pin): bool
{
    return (bool)preg_match('/^6[789]\d{4}$/', trim($pin));
}

/** Where an order goes, for its shipping price: ['pincode', 'bulk', 'bulk_ship' (₹ typed by Looma, null = automatic by weight)]. */
function partner_dest(array $po): array
{
    return ['pincode' => (string)($po['ship_pincode'] ?? ''), 'bulk' => !empty($po['bulk']),
        'bulk_ship' => isset($po['bulk_ship']) && $po['bulk_ship'] !== null && $po['bulk_ship'] !== '' ? (float)$po['bulk_ship'] : null];
}

/**
 * Bill lines for a partner order. $items: partner order items (qty) or order items (quantity).
 * T-shirt at the partner's price (else the catalog price), printing per design (else their default),
 * packing + shipping + COD fee as lines. Shipping: first piece + each extra, Kerala and the rest of India priced
 * apart; a bulk order's shipping goes by weight (the amount Looma types on the order). GST only when "Add GST" is on.
 */
function partner_price_lines(array $p, array $items, string $paymentType, array $dest = []): array
{
    $pr = partner_prices($p);
    $gstOn = (bool)$p['gst_add'];
    $gst = $gstOn ? (float)setting('inv_default_gst', '5') : 0.0;
    $svc = $gstOn ? ship_gst_rate() : 0.0;
    $hsn = setting('inv_default_hsn', '6109');
    $lines = [];
    $pcs = 0;
    $prints = [];
    // Pieces in the whole order: 10+ gets the wholesale T-shirt and print prices (when lower than their own).
    $orderPcs = 0;
    foreach ($items as $it) {
        $orderPcs += max(0, (int)($it['qty'] ?? $it['quantity'] ?? 0));
    }
    $wholesale = $orderPcs >= PARTNER_WHOLESALE;
    foreach ($items as $it) {
        $q = (int)($it['qty'] ?? $it['quantity'] ?? 0);
        if ($q < 1) {
            continue;
        }
        $pcs += $q;
        // From their returns: packing + shipping only. Their own blank: printing, no T-shirt.
        $src = (string)($it['src'] ?? ($it['extra']['pod_src'] ?? 'new'));
        if ($src === 'return') {
            continue;
        }
        if ($src === 'new') {
            $key = $it['gsm'] . '|' . $it['product'];
            $cat = catalog_price((string)$it['gsm'], (string)$it['product'], max(1, $orderPcs));
            $rate = $pr['tshirt'][$key] ?? ($cat ?? 0);
            if ($wholesale && $cat !== null && $cat > 0) {
                $rate = min($rate, $cat);
            }
            $lines[] = ['stock_id' => null, 'description' => 'T-shirt – ' . implode(' · ', array_filter([$it['gsm'], $it['product'], $it['color'], $it['size'] !== '' ? 'Size ' . $it['size'] : ''], 'strlen')),
                'hsn' => $hsn, 'qty' => $q, 'unit' => 'pcs', 'rate' => (float)$rate, 'gst_rate' => $gst, '_stock' => $it];
        }
        $did = (int)($it['design_id'] ?? 0);
        $name = (string)($it['design'] ?? $it['design_name'] ?? '');
        // a price Looma typed for this partner wins: for this product, else their printing price per piece
        // (a product Looma made prints as saved: only its own typed price replaces the size / stitch price)
        $isFixedItem = !empty($it['fixed']) || (empty($it['pset']) && !empty($dest['sized']) && ($dr1 = partner_design_row($did)) && partner_design_fixed($dr1));
        $own = $pr['design'][(string)$did] ?? (!$isFixedItem && $pr['print'] > 0 ? $pr['print'] : null);
        $what = '';
        $asItem = !empty($it['pset']) ? partner_item_print_fields($it, partner_design_row($did))
            : (!empty($dest['sized']) && array_key_exists('print_spec', $it) ? $it : null);
        if ($asItem !== null) {
            // Print sizes chosen on the order: priced exactly like a Looma order (size list, 10+ prices, neck label free from A4)
            if (!empty($asItem['plain']) && empty($asItem['neck_label_on']) && empty($it['fixed']) && !(empty($it['pset']) && ($dr0 = partner_design_row($did)) && partner_design_fixed($dr0))) {
                continue; // plain T-shirt chosen on the order: no printing
            }
            [$auto, $what, $missing] = print_charge($asItem, $orderPcs);
            $fixed = !empty($it['fixed']) || (empty($it['pset']) && ($dr = partner_design_row($did)) && partner_design_fixed($dr));
            if ($fixed && ($auto <= 0 || $missing) && $pr['print'] > 0) {
                $auto = $pr['print']; // an older product Looma made without print sizes / stitches: their printing price, as before
                $what = '';
            }
            $rate = $own ?? $auto;
            if ($wholesale && $own !== null && $auto > 0) {
                $rate = min($own, $auto);
            }
        } else {
            // orders made before print sizes were chosen on each order: the product's price, else the flat printing price
            $rate = $own ?? $pr['print'];
        }
        $k = $did . '|' . $name . '|' . $rate . '|' . $what;
        $prints[$k] ??= ['q' => 0, 'rate' => (float)$rate, 'name' => $name, 'what' => $what];
        $prints[$k]['q'] += $q;
    }
    foreach ($prints as $x) {
        if ($x['rate'] > 0) {
            $lines[] = ['stock_id' => null, 'description' => 'Printing' . ($x['name'] !== '' ? ' – ' . preg_replace('/ · .*$/', '', $x['name']) : '') . ($x['what'] !== '' ? ' (' . $x['what'] . ')' : ''),
                'hsn' => $hsn, 'qty' => $x['q'], 'unit' => 'pcs', 'rate' => $x['rate'], 'gst_rate' => $gst];
        }
    }
    if ($pcs && $pr['packing'] > 0) {
        $lines[] = ['stock_id' => null, 'description' => 'Packing', 'hsn' => '9985', 'qty' => 1, 'unit' => 'order', 'rate' => $pr['packing'], 'gst_rate' => $svc];
    }
    $kl = is_kerala_pincode((string)($dest['pincode'] ?? '')) && $pr['ship_first_kl'] !== null;
    if (!empty($dest['bulk'])) {
        // Bulk: by weight — T-shirts × grams each, rounded up to whole kg, × ₹ per kg (or the amount Looma typed on the order)
        $kg = $pcs ? (int)ceil(round($pcs * $pr['bulk_grams'] / 1000, 3)) : 0;
        $typed = $dest['bulk_ship'] ?? null;
        $ship = $pcs ? ($typed ?? $kg * $pr['bulk_kg']) : 0;
        $what = 'Shipping by weight' . ($typed === null ? ' (' . $kg . ' kg)' : '');
    } else {
        $ship = $kl ? partner_ship_cost((float)$pr['ship_first_kl'], (float)($pr['ship_extra_kl'] ?? $pr['ship_extra']), $pcs)
            : partner_ship_cost((float)$pr['ship_first'], (float)$pr['ship_extra'], $pcs);
        $what = 'Shipping' . ($kl ? ' (Kerala)' : (($dest['pincode'] ?? '') !== '' && $pr['ship_first_kl'] !== null ? ' (outside Kerala)' : ''));
    }
    if ($ship > 0) {
        $lines[] = ['stock_id' => null, 'description' => $what, 'hsn' => '9968', 'qty' => 1, 'unit' => 'order', 'rate' => $ship, 'gst_rate' => $svc];
    }
    if ($pcs && $paymentType === 'cod' && $pr['cod_fee'] > 0) {
        $lines[] = ['stock_id' => null, 'description' => 'COD charge', 'hsn' => '9968', 'qty' => 1, 'unit' => 'order', 'rate' => $pr['cod_fee'], 'gst_rate' => $svc];
    }
    return $lines;
}

/** What an order costs the partner: [lines, totals] (same sums as its bill). */
function partner_quote(array $p, array $items, string $paymentType, array $dest = []): array
{
    [$lines, $t] = compute_bill(array_map(fn($l) => array_diff_key($l, ['_stock' => 1]), partner_price_lines($p, $items, $paymentType, $dest)), 0, 0, false, 0);
    return [$lines, $t];
}

/** Every line has its T-shirt (a Shopify product may still need linking). */
function partner_order_ready_safe(array $po): bool
{
    foreach ($po['items'] as $it) {
        if (($it['gsm'] ?? '') === '' || ($it['product'] ?? '') === '') {
            return false;
        }
    }
    return (bool)$po['items'];
}

// ---------------------------------------------------------------- the bill of an accepted order

/** Partner order behind a Looma order, or null. */
function partner_order_of(int $orderId): ?array
{
    try {
        $po = q('SELECT * FROM partner_orders WHERE order_id = ? LIMIT 1', [$orderId])->fetch();
    } catch (Throwable $e) {
        return null;
    }
    if (!$po) {
        return null;
    }
    $po['items'] = json_decode($po['items'] ?: '[]', true) ?: [];
    return $po;
}

/**
 * Make or refresh the bill of an accepted partner order from the order's items, and its charge on their account.
 * GST invoice (our name and GSTIN, theirs on it) when they have a GSTIN; an internal plain bill otherwise.
 */
function partner_bill_sync(int $orderId): ?int
{
    $po = partner_order_of($orderId);
    $o = get_order($orderId);
    if (!$po || !$o || $o['deleted_at']) {
        return null;
    }
    $p = partner_by_id((int)$po['partner_id']);
    $bill = $po['bill_id'] ? get_bill((int)$po['bill_id']) : null;
    if ($bill && ($bill['status'] !== 'final' || bill_lock_reason($bill) === 'old')) {
        return (int)$bill['id'];
    }
    // print sizes chosen on the partner order: its Looma order is priced from its own print fields (as staff may change them)
    $sized = (bool)array_filter($po['items'], fn($x) => !empty($x['pset']));
    $raw = partner_price_lines($p, order_items($orderId), (string)$o['payment_type'], ['pincode' => (string)$o['ship_pincode'], 'sized' => $sized] + partner_dest($po));
    $lines = [];
    foreach ($raw as $l) {
        if (isset($l['_stock'])) {
            $it = $l['_stock'];
            $s = stock_for_item($it) ?: (($it['size'] ?? '') !== '' && catalog_product((string)$it['gsm'], (string)$it['product'])
                ? stock_get(blank_stock_item((string)$it['gsm'], (string)$it['product'], (string)$it['color'], (string)$it['size'])) : null);
            $l['stock_id'] = $s ? (int)$s['id'] : null; // the T-shirts leave stock with the bill
            unset($l['_stock']);
        }
        $lines[] = $l;
    }
    if (!$lines) {
        return $bill ? (int)$bill['id'] : null;
    }
    $sellerState = setting('inv_state', 'Kerala');
    $hasGst = $p['gstin'] !== '';
    $state = $hasGst ? (gstin_state($p['gstin']) ?? $sellerState) : $sellerState;
    $head = ['order_id' => $orderId, 'auto' => 1, 'customer_code' => $p['code'], 'bill_name' => $p['name'], 'bill_phone' => $p['phone'],
        'bill_address' => (string)$p['ret_address'], 'bill_pincode' => $p['ret_pincode'], 'bill_gstin' => $p['gstin'], 'bill_state' => $state,
        'inter_state' => mb_strtolower($state) !== mb_strtolower($sellerState) ? 1 : 0, 'branding' => $hasGst ? 'looma' : 'plain',
        'discount' => 0, 'shipping' => 0, 'notes' => 'Partner order ' . $po['ref'] . ' · ship to ' . $o['ship_name'] . ' ' . $o['ship_pincode'],
        'bill_date' => $bill['bill_date'] ?? today(), 'no_stock' => 0];
    $head += $hasGst
        ? ['seller_name' => setting('inv_seller_name', setting('company_name', 'Looma Apparels')), 'seller_address' => setting('inv_seller_address', ''),
            'seller_phone' => setting('inv_seller_phone', ''), 'seller_gstin' => setting('inv_gstin', '')]
        : ['seller_name' => '', 'seller_address' => '', 'seller_phone' => '', 'seller_gstin' => ''];
    $billId = save_bill($bill ? (int)$bill['id'] : null, 'invoice', $head, $lines);
    $total = (float)get_bill($billId)['total'];
    q('UPDATE partner_orders SET bill_id = ? WHERE id = ?', [$billId, $po['id']]);
    // the charge on their account follows the bill
    $ch = q("SELECT id, amount FROM partner_ledger WHERE partner_order_id = ? AND kind = 'charge' LIMIT 1", [$po['id']])->fetch();
    if ($ch) {
        if (abs((float)$ch['amount'] - $total) > 0.004) {
            q('UPDATE partner_ledger SET amount = ?, note = ? WHERE id = ?', [$total, 'Order ' . $po['ref'] . ' (changed)', $ch['id']]);
        }
    } else {
        q("INSERT INTO partner_ledger (partner_id, kind, amount, partner_order_id, order_id, bill_id, ref, note, created_by, created_at)
           VALUES (?, 'charge', ?, ?, ?, ?, ?, ?, ?, ?)", [$p['id'], $total, $po['id'], $orderId, $billId, $po['ref'], 'Order ' . $po['ref'], current_user()['id'] ?? null, now()]);
    }
    partner_settle((int)$p['id']);
    return $billId;
}

/**
 * Staff deleted the Looma order behind a partner order: the partner sees it “Cancelled by Looma”, and what they were
 * charged comes back to them unless it was already shipped (then it stays — add a credit in Partner money if needed).
 * Returns a line for the staff message, or '' when it was not a partner order.
 */
function partner_order_deleted(int $orderId, bool $shipped): string
{
    $po = partner_order_of($orderId);
    if (!$po || $po['status'] !== 'accepted') {
        return '';
    }
    q("UPDATE partner_orders SET status = 'cancelled', reason = 'Cancelled by Looma', updated_at = ? WHERE id = ?", [now(), $po['id']]);
    $back = 0.0;
    if (!$shipped) {
        foreach (q("SELECT id, amount FROM partner_ledger WHERE partner_order_id = ? AND kind = 'charge' AND status = 'ok'", [$po['id']])->fetchAll() as $c) {
            q("UPDATE partner_ledger SET status = 'rejected', note = CONCAT(IFNULL(note, ''), ' — order deleted, money back') WHERE id = ?", [$c['id']]);
            $back += (float)$c['amount'];
        }
    }
    partner_settle((int)$po['partner_id']);
    $p = partner_by_id((int)$po['partner_id']);
    return ' Partner order ' . $po['ref'] . ' (' . ($p['name'] ?? '') . ') is now “Cancelled by Looma” for them'
        . ($shipped ? ' — it was shipped, so their charge stays.' : ($back > 0 ? ' and ₹' . inr_number($back, 2) . ' went back to their account.' : '.'));
}

/** State from the first two digits of a GSTIN (32 → Kerala), or null. */
function gstin_state(string $gstin): ?string
{
    $codes = ['01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand', '06' => 'Haryana', '07' => 'Delhi',
        '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim', '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram',
        '16' => 'Tripura', '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh',
        '24' => 'Gujarat', '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa', '31' => 'Lakshadweep', '32' => 'Kerala',
        '33' => 'Tamil Nadu', '34' => 'Puducherry', '35' => 'Andaman and Nicobar Islands', '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh'];
    return $codes[substr($gstin, 0, 2)] ?? null;
}

// ---------------------------------------------------------------- the account

/**
 * Money held for orders they sent that Looma has not accepted yet (oldest first), so the same wallet money can't be
 * used twice. $beforePo: only the orders sent before that one (what comes ahead of it); null = all waiting orders.
 * Returns ['amount', 'n']. Orders still missing a T-shirt / size (Shopify) hold nothing until they are complete.
 */
function partner_held(array $p, ?int $beforePo = null): array
{
    $amt = 0.0;
    $n = 0;
    foreach (q("SELECT * FROM partner_orders WHERE partner_id = ? AND status = 'new'" . ($beforePo ? ' AND id < ' . (int)$beforePo : '') . ' ORDER BY id', [$p['id']])->fetchAll() as $po) {
        $po['items'] = json_decode($po['items'] ?: '[]', true) ?: [];
        if (!partner_order_ready_safe($po)) {
            continue;
        }
        try {
            [, $t] = partner_quote($p, $po['items'], (string)$po['payment_type'], partner_dest($po));
        } catch (Throwable $e) {
            continue;
        }
        $amt += (float)$t['total'];
        $n++;
    }
    return ['amount' => round($amt, 2), 'n' => $n];
}

/**
 * Balance and what is due: ['balance' (+ = in their favour, from the statement), 'held' (for orders waiting for
 * Looma), 'free' (= balance − held: what they can still use), 'due', 'overdue' (bool), 'oldest_due' date,
 * 'pending_in', 'pending_out', 'available'].
 */
function partner_account(array $p): array
{
    $r = q("SELECT
              IFNULL(SUM(CASE WHEN status = 'ok' AND kind IN ('payment','cod','credit') THEN amount END), 0) cin,
              IFNULL(SUM(CASE WHEN status = 'ok' AND kind IN ('charge','payout','debit') THEN amount END), 0) cout,
              IFNULL(SUM(CASE WHEN status = 'pending' AND kind = 'payment' THEN amount END), 0) pin,
              IFNULL(SUM(CASE WHEN status = 'pending' AND kind = 'payout' THEN amount END), 0) pout,
              IFNULL(SUM(CASE WHEN status = 'ok' AND kind = 'cod' THEN amount END), 0) codin,
              IFNULL(SUM(CASE WHEN status IN ('ok', 'pending') AND kind IN ('payout', 'to_wallet') THEN amount END), 0) paidout
            FROM partner_ledger WHERE partner_id = ?", [$p['id']])->fetch();
    $bal = round((float)$r['cin'] - (float)$r['cout'], 2);
    $unpaid = q("SELECT MIN(b.bill_date) d, IFNULL(SUM(b.total - b.paid), 0) due FROM partner_orders po JOIN bills b ON b.id = po.bill_id
                 WHERE po.partner_id = ? AND b.status = 'final' AND b.paid < b.total - 0.005", [$p['id']])->fetch();
    $oldest = $unpaid['d'] ?: null;
    $days = ['daily' => 1, 'credit' => max(1, (int)$p['credit_days'])][$p['pay_mode']] ?? 0;
    $overdue = $oldest !== null && $oldest <= date('Y-m-d', strtotime('-' . $days . ' days'));
    $held = partner_held($p);
    return ['balance' => $bal, 'held' => $held['amount'], 'held_n' => $held['n'], 'free' => round($bal - $held['amount'], 2),
        'due' => round(max(0, -$bal), 2), 'overdue' => $overdue, 'oldest_due' => $oldest,
        'due_by' => $oldest ? date('Y-m-d', strtotime($oldest . ' +' . $days . ' days')) : null,
        'pending_in' => (float)$r['pin'], 'pending_out' => (float)$r['pout'], 'available' => round(max(0, $bal - $held['amount'] - (float)$r['pout']), 2),
        // cash-on-delivery money Looma collected for them and has not paid out yet (wallet recharges are not COD money);
        // money held for their waiting orders can't be paid out
        'cod_available' => round(max(0, min($bal - $held['amount'] - (float)$r['pout'], (float)$r['codin'] - (float)$r['paidout'])), 2)];
}

/** Put the money they have with Looma against their oldest unpaid bills (so the bills show paid). */
function partner_settle(int $partnerId): void
{
    $r = q("SELECT IFNULL(SUM(CASE WHEN kind IN ('payment','cod','credit') THEN amount WHEN kind IN ('payout','debit') THEN -amount END), 0)
            FROM partner_ledger WHERE partner_id = ? AND status = 'ok'", [$partnerId])->fetchColumn();
    $used = (float)q("SELECT IFNULL(SUM(bp.amount), 0) FROM bill_payments bp JOIN partner_orders po ON po.bill_id = bp.bill_id
                      WHERE po.partner_id = ? AND bp.note = 'Partner account'", [$partnerId])->fetchColumn();
    $avail = round((float)$r - $used, 2);
    if ($avail <= 0.004) {
        return;
    }
    foreach (q("SELECT b.id, b.total - b.paid due FROM partner_orders po JOIN bills b ON b.id = po.bill_id
                WHERE po.partner_id = ? AND b.status = 'final' AND b.paid < b.total - 0.005 ORDER BY b.bill_date, b.id", [$partnerId])->fetchAll() as $b) {
        $pay = round(min($avail, (float)$b['due']), 2);
        if ($pay <= 0) {
            break;
        }
        q('INSERT INTO bill_payments (bill_id, amount, mode, paid_on, note, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$b['id'], $pay, 'Other', today(), 'Partner account', current_user()['id'] ?? null, now()]);
        bill_recount_paid((int)$b['id']);
        $avail = round($avail - $pay, 2);
    }
}

/**
 * Can Looma accept an order of ₹$amount for this partner now? null = yes, else why not.
 * Wallet / per order: enough money with Looma. Daily bill: yesterday's bill paid. Credit: not overdue, within the limit.
 */
function partner_money_block(array $p, float $amount, ?int $poId = null): ?string
{
    $a = partner_account($p);
    // orders sent before this one come first: their money is held (a new order: every waiting order)
    $held = $poId ? partner_held($p, $poId) : ['amount' => $a['held'], 'n' => $a['held_n']];
    $free = round($a['balance'] - $held['amount'], 2);
    $need = round($amount - $free, 2);
    switch ($p['pay_mode']) {
        case 'credit':
            if ($a['overdue']) {
                return 'Payment overdue since ' . fmt_date($a['due_by']) . ' (₹' . inr_number($a['due']) . ' due).';
            }
            if ((float)$p['credit_limit'] > 0 && -$free + $amount > (float)$p['credit_limit'] + 0.004) {
                return 'Over the credit limit of ₹' . inr_number((float)$p['credit_limit']) . ' (₹' . inr_number($a['due']) . ' due' . ($held['n'] ? ' + ₹' . inr_number($held['amount']) . ' for ' . $held['n'] . ' earlier waiting order' . ($held['n'] === 1 ? '' : 's') : '') . ' + this order ₹' . inr_number($amount) . ').';
            }
            return null;
        case 'daily':
            return $a['overdue'] ? 'Earlier day’s bill not paid yet (₹' . inr_number($a['due']) . ' due).' : null;
        default: // wallet, per_order
            return $need > 0.004 ? 'Needs ₹' . inr_number($need, 2) . ' more with Looma (balance ₹' . inr_number($a['balance'], 2)
                . ($held['n'] ? ', ₹' . inr_number($held['amount'], 2) . ' held for ' . $held['n'] . ' earlier waiting order' . ($held['n'] === 1 ? '' : 's') : '') . ', order ₹' . inr_number($amount, 2) . ').' : null;
    }
}

/** Looma's WhatsApp number for partners, as wa.me wants it (91 + 10 digits), or ''. */
function partner_wa_number(): string
{
    foreach ([setting('partner_whatsapp', ''), setting('slip_ret_phone', ''), setting('inv_seller_phone', '')] as $n) {
        $d = preg_replace('/\D+/', '', (string)$n);
        if (strlen($d) === 10) {
            return '91' . $d;
        }
        if (strlen($d) === 12 && str_starts_with($d, '91')) {
            return $d;
        }
    }
    return '';
}

/** WhatsApp chat with Looma, with the recharge message typed in (Looma replies with the payment QR code). */
function partner_recharge_link(array $p, float $amount, string $ref = ''): string
{
    $msg = 'Hi Looma, I want to recharge my wallet' . ($amount > 0 ? ' with ₹' . inr_number($amount, 2) : '') . ($ref !== '' ? ' for order ' . $ref : '')
        . '. Please send the QR code.' . "\n" . $p['name'] . ' (' . $p['code'] . ')';
    $n = partner_wa_number();
    return 'https://wa.me/' . ($n !== '' ? $n : '') . '?text=' . rawurlencode($msg);
}

// ---------------------------------------------------------------- joining amount (self sign-ups)

/** Note of the joining payment in the ledger (how it is found again). */
const PARTNER_JOIN_NOTE = 'Joining amount — in your wallet';

/** What a company pays when it signs up by itself (₹, set in Partners → Partner payments). 0 = no joining amount. */
function partner_join_fee(): float
{
    return max(0.0, round((float)setting('partner_join_fee', '1000'), 2));
}

/** The joining payment a sign-up sent (pending or confirmed), or null. */
function partner_join_payment(int $partnerId): ?array
{
    $r = q("SELECT * FROM partner_ledger WHERE partner_id = ? AND kind = 'payment' AND note = ? AND status IN ('pending', 'ok') ORDER BY id DESC LIMIT 1",
        [$partnerId, PARTNER_JOIN_NOTE])->fetch();
    return $r ?: null;
}

/** A sign-up still has to pay the joining amount before Looma looks at it? */
function partner_join_due(array $p): bool
{
    return ($p['approval'] ?? '') === 'pending' && partner_join_fee() > 0 && !partner_join_payment((int)$p['id']);
}

/** Sign-up: the joining amount paid, with the payment screenshot. It waits for Looma, who confirms it when approving. */
function partner_join_pay(int $partnerId, ?array $file, string $ref = ''): ?string
{
    $p = partner_by_id($partnerId);
    if (!$p || $p['approval'] !== 'pending') {
        return 'This sign-up is not waiting for payment.';
    }
    if (partner_join_payment($partnerId)) {
        return null; // sent already
    }
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return 'Add the screenshot of your payment.';
    }
    $mime = $file['error'] === UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name']) ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) : '';
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return 'The screenshot must be a JPG, PNG or WEBP picture.';
    }
    [$path, $err] = store_upload($file, 1600, true);
    if ($err) {
        return $err;
    }
    $uid = (int)q('SELECT id FROM partner_users WHERE partner_id = ? ORDER BY id LIMIT 1', [$partnerId])->fetchColumn();
    q("INSERT INTO partner_ledger (partner_id, kind, amount, status, ref, note, proof, created_by_partner, created_at) VALUES (?, 'payment', ?, 'pending', ?, ?, ?, ?, ?)",
        [$partnerId, partner_join_fee(), mb_substr(trim($ref), 0, 100), PARTNER_JOIN_NOTE, (string)$path, $uid ?: null, now()]);
    partner_notify($p, 'new sign-up paid the joining ₹' . inr_number(partner_join_fee()) . ' — check it and approve', 'partners.php#signups');
    return null;
}

/** WhatsApp chat with Looma asking for help to make a product (the page adds what is filled in so far). */
function partner_design_help_link(array $p, string $extra = ''): string
{
    $msg = 'Hi Looma, I need help to create my product / design.' . "\n" . 'Partner: ' . $p['name'] . ' (' . $p['code'] . ')' . ($extra !== '' ? "\n" . $extra : '');
    return 'https://wa.me/' . partner_wa_number() . '?text=' . rawurlencode($msg);
}

/** Recharge amounts are rounded up to the next ₹100: 540 → 600, 450 → 500, 650 → 700, 500 → 500. */
function partner_round_up(float $amount): float
{
    return $amount <= 0.004 ? 0.0 : (float)(ceil(round($amount, 2) / 100) * 100);
}

const PARTNER_QR_CHOICES = ['auto' => 'Automatic: GST QR if they have a GSTIN, else non-GST QR', 'gst' => 'GST QR', 'nogst' => 'Non-GST QR', 'own' => 'Their own QR / UPI ID (below)', 'none' => 'No QR (WhatsApp only)'];

/** Save a payment QR picture as a sharp PNG (QR codes must stay crisp). [path under uploads/, error]. */
function partner_qr_store(?array $f): array
{
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] > 10 * 1024 * 1024) {
        return [null, 'The QR picture could not be uploaded (max 10 MB).'];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $src = in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) ? @imagecreatefromstring((string)file_get_contents($f['tmp_name'])) : false;
    if (!$src) {
        return [null, 'The QR code should be a JPG, PNG or WEBP picture.'];
    }
    $w = imagesx($src);
    $h = imagesy($src);
    $k = min(1, 1200 / max($w, $h));
    $dst = imagecreatetruecolor(max(1, (int)round($w * $k)), max(1, (int)round($h * $k)));
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
    $sub = date('Y/m');
    $dir = upload_dir() . '/' . $sub;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        return [null, 'Could not create the uploads folder.'];
    }
    $name = bin2hex(random_bytes(12)) . '.png';
    $ok = imagepng($dst, $dir . '/' . $name, 9);
    return $ok ? [$sub . '/' . $name, null] : [null, 'Could not save the QR picture.'];
}

/** The payment QR this partner sees (path under uploads/), or ''. */
function partner_qr_file(array $p): string
{
    $s = json_decode((string)($p['settings'] ?? '') ?: '{}', true) ?: [];
    $choice = $s['qr'] ?? 'auto';
    $file = match ($choice) {
        'own' => (string)($s['qr_file'] ?? ''),
        'gst' => (string)setting('partner_qr_gst', ''),
        'nogst' => (string)setting('partner_qr_nogst', ''),
        'none' => '',
        default => (string)setting(trim((string)$p['gstin']) !== '' ? 'partner_qr_gst' : 'partner_qr_nogst', ''),
    };
    return $file !== '' && is_file(upload_dir() . '/' . $file) ? $file : '';
}

/** UPI IDs partners pay to: GST partners / non-GST partners. Changed in Partners → Partner payments. */
const PARTNER_UPI_DEFAULTS = [
    'gst' => ['looma78qr@fbl', 'LOOMA APPARELS LLP'],
    'nogst' => ['loomaapparels1@oksbi', 'Looma Apparels'],
];

/** Phone buttons that open one UPI app with the payment filled in: key => [label, icon letters, colour]. */
const PARTNER_UPI_APPS = [
    'gpay' => ['Google Pay', 'G', '#1a73e8'],
    'phonepe' => ['PhonePe', 'पे', '#5f259f'],
    'paytm' => ['Paytm', 'P', '#00baf2'],
    'cred' => ['CRED', 'C', '#111111'],
];

/** A UPI ID looks like name@bank. */
function partner_upi_valid(string $id): bool
{
    return (bool)preg_match('/^[A-Za-z0-9._-]{2,256}@[A-Za-z][A-Za-z0-9.-]{1,64}$/', $id);
}

/**
 * Where this partner pays by UPI: ['id' => 'looma78qr@fbl', 'name' => 'LOOMA APPARELS LLP'] (GST or non-GST, as their
 * QR choice says), or null — their own QR picture, “no QR”, or no UPI ID set. The page then makes a QR with the amount in it.
 */
function partner_upi(array $p): ?array
{
    $s = json_decode((string)($p['settings'] ?? '') ?: '{}', true) ?: [];
    $kind = match ($s['qr'] ?? 'auto') {
        'gst' => 'gst',
        'nogst' => 'nogst',
        'own' => 'own',
        'none' => '',
        default => trim((string)$p['gstin']) !== '' ? 'gst' : 'nogst',
    };
    if ($kind === '') {
        return null;
    }
    if ($kind === 'own') {
        $id = trim((string)($s['own_upi'] ?? ''));
        $name = trim((string)($s['own_upi_name'] ?? ''));
        return partner_upi_valid($id) ? ['id' => $id, 'name' => $name !== '' ? $name : 'Looma Apparels'] : null;
    }
    $id = trim((string)setting('partner_upi_' . $kind, PARTNER_UPI_DEFAULTS[$kind][0]));
    $name = trim((string)setting('partner_upi_' . $kind . '_name', PARTNER_UPI_DEFAULTS[$kind][1]));
    return partner_upi_valid($id) ? ['id' => $id, 'name' => $name !== '' ? $name : 'Looma Apparels'] : null;
}

/** Note shown in the partner's UPI app and Looma's bank statement: “Looma PTEST1 OC-0012”. */
function partner_upi_note(array $p, string $ref = ''): string
{
    return trim('Looma ' . $p['code'] . ' ' . $ref);
}

/** upi:// payment link (what the QR holds): payee, amount (₹, 2 decimals; 0 = partner types it), note. */
function partner_upi_link(array $upi, float $amount, string $note = ''): string
{
    $q = ['pa' => $upi['id'], 'pn' => $upi['name']];
    if ($amount > 0) {
        $q['am'] = number_format($amount, 2, '.', '');
    }
    $q['cu'] = 'INR';
    if ($note !== '') {
        $q['tn'] = mb_substr($note, 0, 50);
    }
    return 'upi://pay?' . str_replace('%40', '@', http_build_query($q, '', '&', PHP_QUERY_RFC3986));
}

/** Staff: change the shipping of one bulk order (₹). '' = automatic by weight. An accepted order's bill is updated. */
function partner_bulk_ship_save(int $poId, string $amount): ?string
{
    $po = partner_order($poId);
    if (!$po || empty($po['bulk'])) {
        return 'Bulk order not found.';
    }
    $a = trim(str_replace([',', '₹', ' '], '', $amount));
    if ($a !== '' && (!is_numeric($a) || (float)$a < 0 || (float)$a > 1000000)) {
        return 'Type the shipping amount in ₹.';
    }
    q('UPDATE partner_orders SET bulk_ship = ? WHERE id = ?', [$a === '' ? null : round((float)$a, 2), $poId]);
    if ($po['status'] === 'accepted' && $po['order_id']) {
        partner_bill_sync((int)$po['order_id']);
    }
    return null;
}

/** Pays before Looma accepts (wallet / pay per order)? */
function partner_prepays(array $p): bool
{
    return in_array($p['pay_mode'], ['wallet', 'per_order'], true);
}

/** Statement rows, newest first. */
function partner_statement(int $partnerId, int $limit = 200): array
{
    return q('SELECT l.*, po.ref AS po_ref FROM partner_ledger l LEFT JOIN partner_orders po ON po.id = l.partner_order_id
              WHERE l.partner_id = ? ORDER BY l.id DESC LIMIT ' . (int)$limit, [$partnerId])->fetchAll();
}

/** Partner: "I paid ₹X" with the payment screenshot — waits for the team to confirm. */
function partner_payment_send(array $pu, array $in, ?array $file, ?int $poId = null): ?string
{
    $amt = round((float)str_replace([',', '₹', ' '], '', (string)($in['amount'] ?? '')), 2);
    $ref = mb_substr(trim((string)($in['ref'] ?? '')), 0, 100);
    if ($amt <= 0 || $amt > 10000000) {
        return 'Type the amount you paid.';
    }
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return 'Add the screenshot of your payment.';
    }
    $proof = '';
    if ($file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
        $mime = $file['error'] === UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name']) ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) : '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return 'The screenshot must be a JPG, PNG or WEBP picture.';
        }
        [$path, $err] = store_upload($file, 1600, true); // a screenshot: WebP, still readable, a fraction of the size
        if ($err) {
            return $err;
        }
        $proof = (string)$path;
    }
    if ($poId && !partner_order($poId, (int)$pu['partner']['id'])) {
        $poId = null;
    }
    q("INSERT INTO partner_ledger (partner_id, kind, amount, status, partner_order_id, ref, note, proof, created_by_partner, created_at)
       VALUES (?, 'payment', ?, 'pending', ?, ?, ?, ?, ?, ?)",
        [$pu['partner']['id'], $amt, $poId, $ref, mb_substr(trim((string)($in['note'] ?? '')), 0, 255), $proof, $pu['id'], now()]);
    partner_notify($pu['partner'], 'paid ₹' . inr_number($amt) . ($ref !== '' ? ' · ' . $ref : '') . ' — confirm it', 'partner_money.php');
    return null;
}

/** The partner's bank account for COD payouts (added once by them; Looma can clear it), or null. */
function partner_bank(array $p): ?array
{
    $s = json_decode((string)($p['settings'] ?? '') ?: '{}', true) ?: [];
    return !empty($s['bank']['account']) ? $s['bank'] : null;
}

/** “A/c ••••4321 · IFSC FDRL0001234 · Name” for showing / the payout note. */
function partner_bank_text(array $b, bool $full = false): string
{
    $acc = (string)$b['account'];
    return trim(($b['name'] ?? '') . ' · A/c ' . ($full ? $acc : '••••' . substr($acc, -4)) . ' · IFSC ' . ($b['ifsc'] ?? '') . (($b['bank'] ?? '') !== '' ? ' · ' . $b['bank'] : ''), ' ·');
}

/** Partner: add their bank account once (name, account number twice, IFSC). Returns an error or null. */
function partner_bank_save(array $pu, array $in): ?string
{
    $p = partner_by_id((int)$pu['partner']['id']);
    if (partner_bank($p)) {
        return 'Your bank account is already added. To change it, message Looma.';
    }
    $name = mb_substr(trim((string)($in['bank_name'] ?? '')), 0, 120);
    $acc = preg_replace('/\s+/', '', (string)($in['bank_account'] ?? ''));
    $acc2 = preg_replace('/\s+/', '', (string)($in['bank_account2'] ?? ''));
    $ifsc = strtoupper(preg_replace('/\s+/', '', (string)($in['bank_ifsc'] ?? '')));
    if ($name === '') {
        return 'Type the account holder’s name.';
    }
    if (!preg_match('/^\d{9,18}$/', $acc)) {
        return 'Account number: 9 to 18 digits.';
    }
    if ($acc !== $acc2) {
        return 'The two account numbers are not the same.';
    }
    if (!preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc)) {
        return 'IFSC looks wrong — 11 letters and numbers, e.g. FDRL0001234.';
    }
    $s = json_decode((string)($p['settings'] ?? '') ?: '{}', true) ?: [];
    $s['bank'] = ['name' => $name, 'account' => $acc, 'ifsc' => $ifsc, 'bank' => mb_substr(trim((string)($in['bank_bank'] ?? '')), 0, 80),
        'added_at' => now(), 'added_by' => $pu['id']];
    q('UPDATE partners SET settings = ?, updated_at = ? WHERE id = ?', [json_encode($s, JSON_UNESCAPED_UNICODE), now(), $p['id']]);
    partner_notify($p, 'added their bank account for COD payouts', 'partner_money.php');
    return null;
}

/** Team: clear a partner's bank account so they can add a new one. */
function partner_bank_clear(int $partnerId): void
{
    $p = partner_by_id($partnerId);
    $s = json_decode((string)($p['settings'] ?? '') ?: '{}', true) ?: [];
    unset($s['bank']);
    q('UPDATE partners SET settings = ? WHERE id = ?', [json_encode($s, JSON_UNESCAPED_UNICODE), $partnerId]);
}

/** Partner: move ₹X of their COD money into the wallet (for their next orders) — at once, nothing to confirm. */
function partner_cod_to_wallet(array $pu, float $amount): ?string
{
    $a = partner_account($pu['partner']);
    $amount = round($amount, 2);
    if ($amount <= 0) {
        return 'Type the amount.';
    }
    if ($amount > $a['cod_available'] + 0.004) {
        return 'You have ₹' . inr_number($a['cod_available'], 2) . ' of COD money.';
    }
    q("INSERT INTO partner_ledger (partner_id, kind, amount, status, note, created_by_partner, created_at) VALUES (?, 'to_wallet', ?, 'ok', ?, ?, ?)",
        [$pu['partner']['id'], $amount, 'COD money moved to the wallet', $pu['id'], now()]);
    return null;
}

/** Partner: pay out ₹X of their COD money to their bank account (added once). */
function partner_payout_request(array $pu, float $amount, string $note = ''): ?string
{
    $a = partner_account($pu['partner']);
    $amount = round($amount, 2);
    if ($amount <= 0) {
        return 'Type the amount.';
    }
    if ($amount > $a['cod_available'] + 0.004) {
        return $a['cod_available'] > 0 ? 'You can ask for up to ₹' . inr_number($a['cod_available'], 2) . ' (your COD money).' : 'Only cash-on-delivery money can be paid out. Wallet money is for your orders.';
    }
    $bank = partner_bank(partner_by_id((int)$pu['partner']['id']));
    if (!$bank) {
        return 'Add your bank account first.';
    }
    $note = 'To ' . partner_bank_text($bank, true);
    q("INSERT INTO partner_ledger (partner_id, kind, amount, status, note, created_by_partner, created_at) VALUES (?, 'payout', ?, 'pending', ?, ?, ?)",
        [$pu['partner']['id'], $amount, mb_substr(trim($note), 0, 255), $pu['id'], now()]);
    partner_notify($pu['partner'], 'asks for a payout of ₹' . inr_number($amount), 'partner_money.php');
    return null;
}

/** Team: confirm / reject a payment, mark a payout paid / reject it. */
function partner_ledger_decide(int $id, bool $ok, string $ref = ''): bool
{
    if (!cap('billing') && !cap('partners')) {
        return false;
    }
    $l = q("SELECT * FROM partner_ledger WHERE id = ? AND status = 'pending'", [$id])->fetch();
    if (!$l) {
        return false;
    }
    q('UPDATE partner_ledger SET status = ?, ref = IF(? <> \'\', ?, ref), done_by = ?, done_at = ? WHERE id = ?',
        [$ok ? 'ok' : 'rejected', $ref, mb_substr($ref, 0, 100), current_user()['id'], now(), $id]);
    if ($ok) {
        partner_settle((int)$l['partner_id']);
    }
    return true;
}

/** Team: money received another way (cash, bank) or a correction. */
function partner_ledger_add(int $partnerId, string $kind, float $amount, string $ref, string $note): ?string
{
    if ((!cap('billing') && !cap('partners')) || !in_array($kind, ['payment', 'credit', 'debit'], true)) {
        return 'Not allowed.';
    }
    $amount = round($amount, 2);
    if ($amount <= 0) {
        return 'Type the amount.';
    }
    q('INSERT INTO partner_ledger (partner_id, kind, amount, ref, note, created_by, created_at, done_by, done_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$partnerId, $kind, $amount, mb_substr(trim($ref), 0, 100), mb_substr(trim($note), 0, 255), current_user()['id'], now(), current_user()['id'], now()]);
    partner_settle($partnerId);
    return null;
}

// ---------------------------------------------------------------- COD collected for them

/** Shipped COD partner orders whose money has not come in yet. */
function partner_cod_waiting(int $partnerId = 0): array
{
    return q("SELECT o.id, o.cod_amount, o.tracking_no, o.courier, o.shipped_at, o.ship_name, po.ref, po.id AS po_id, p.name AS partner_name, p.id AS partner_id
              FROM partner_orders po JOIN orders o ON o.id = po.order_id JOIN partners p ON p.id = po.partner_id
              WHERE po.status = 'accepted' AND po.rto_at IS NULL AND o.payment_type = 'cod' AND o.shipped = 1 AND o.deleted_at IS NULL"
        . ($partnerId ? ' AND po.partner_id = ' . $partnerId : '') . "
                AND NOT EXISTS (SELECT 1 FROM partner_ledger l WHERE l.order_id = o.id AND l.kind = 'cod' AND l.status = 'ok')
              ORDER BY o.shipped_at")->fetchAll();
}

/** COD money of these Looma orders came in from the courier: it goes to each partner's account. Returns how many. */
function partner_cod_received(array $orderIds, string $ref = ''): int
{
    if (!cap('billing') && !cap('partners')) {
        return 0;
    }
    $n = 0;
    $touched = [];
    foreach (array_unique(array_map('intval', $orderIds)) as $oid) {
        $row = q("SELECT o.cod_amount, o.tracking_no, po.id po_id, po.partner_id, po.ref FROM partner_orders po JOIN orders o ON o.id = po.order_id
                  WHERE o.id = ? AND o.payment_type = 'cod' AND po.status = 'accepted'
                    AND NOT EXISTS (SELECT 1 FROM partner_ledger l WHERE l.order_id = o.id AND l.kind = 'cod' AND l.status = 'ok')", [$oid])->fetch();
        if (!$row || (float)$row['cod_amount'] <= 0) {
            continue;
        }
        q("INSERT INTO partner_ledger (partner_id, kind, amount, partner_order_id, order_id, ref, note, created_by, created_at, done_by, done_at)
           VALUES (?, 'cod', ?, ?, ?, ?, ?, ?, ?, ?, ?)", [$row['partner_id'], $row['cod_amount'], $row['po_id'], $oid, $ref !== '' ? $ref : $row['tracking_no'],
            'COD of ' . $row['ref'], current_user()['id'], now(), current_user()['id'], now()]);
        log_change($oid, 'partner_order', null, 'COD ₹' . inr_number((float)$row['cod_amount']) . ' received — to the partner’s account');
        $touched[$row['partner_id']] = true;
        $n++;
    }
    foreach (array_keys($touched) as $pid) {
        partner_settle((int)$pid);
    }
    return $n;
}

/**
 * Courier's COD remittance report (.csv / .xlsx): rows matched to partner COD orders by AWB / tracking number.
 * Returns [received, not matched].
 */
function partner_cod_import(array $rows): array
{
    if (count($rows) < 2) {
        return [0, 0];
    }
    $h = array_map(fn($x) => strtolower(preg_replace('/[^a-z0-9]/i', '', (string)$x)), $rows[0]);
    $tcol = null;
    foreach ($h as $i => $name) {
        if (preg_match('/^(awb|awbno|awbnumber|waybill|waybillno|trackingid|trackingno|trackingnumber|tracking|consignmentno|cnno)$/', $name)) {
            $tcol = $i;
            break;
        }
    }
    if ($tcol === null) {
        return [0, -1];
    }
    $ids = [];
    $miss = 0;
    foreach (array_slice($rows, 1) as $r) {
        $t = trim((string)($r[$tcol] ?? ''), " '\t");
        if ($t === '') {
            continue;
        }
        $oid = q("SELECT o.id FROM orders o JOIN partner_orders po ON po.order_id = o.id WHERE o.tracking_no = ? AND o.payment_type = 'cod' LIMIT 1", [$t])->fetchColumn();
        $oid ? $ids[] = (int)$oid : $miss++;
    }
    return [partner_cod_received($ids, ''), $miss];
}
