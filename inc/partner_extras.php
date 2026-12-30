<?php
// Partner portal extras: tracking page to share with their customer, price per T-shirt, saved customers,
// sales report, monthly statement.
require_once __DIR__ . '/partners.php';
require_once __DIR__ . '/partner_money.php';
require_once __DIR__ . '/shop_export.php';

// ---------------------------------------------------------------- tracking to share with their customer

/** Signature for a partner order's public tracking page (it can't be guessed from the number). */
function partner_track_sig(int $poId): string
{
    return substr(hash_hmac('sha256', 'track|' . $poId, shop_img_key()), 0, 20);
}

/** The public tracking page of a partner order. */
function partner_track_url(int $poId): string
{
    return absolute_url(base_url('partner/track.php?o=' . $poId . '&s=' . partner_track_sig($poId)));
}

/** The courier's own tracking page for an AWB (known couriers), else a web search for it. */
function courier_track_link(string $courier, string $awb): string
{
    $awb = trim($awb);
    if ($awb === '') {
        return '';
    }
    $c = strtolower($courier);
    $e = rawurlencode($awb);
    return match (true) {
        str_contains($c, 'delhivery') => 'https://www.delhivery.com/track-v2/package/' . $e,
        str_contains($c, 'blue') && str_contains($c, 'dart') => 'https://www.bluedart.com/web/guest/trackdartresult?trackFor=0&trackNo=' . $e,
        str_contains($c, 'ekart') => 'https://ekartlogistics.com/shipmenttrack/' . $e,
        str_contains($c, 'ecom') => 'https://ecomexpress.in/tracking/?awb_field=' . $e,
        str_contains($c, 'xpressbees') => 'https://www.xpressbees.com/shipment/tracking?awbNo=' . $e,
        str_contains($c, 'shadowfax') => 'https://tracker.shadowfax.in/#/track/' . $e,
        str_contains($c, 'india post') || str_contains($c, 'speed post') => 'https://www.indiapost.gov.in/_layouts/15/dop.portal.tracking/trackconsignment.aspx',
        default => 'https://www.google.com/search?q=' . rawurlencode(trim($courier . ' tracking ' . $awb)),
    };
}

/** The brand the partner's customer knows (label brand, else the partner's name). */
function partner_brand(array $p): string
{
    return trim((string)$p['slip_brand']) !== '' ? trim((string)$p['slip_brand']) : (string)$p['name'];
}

/** WhatsApp message for the customer: shipped, courier, tracking number, link. */
function partner_track_message(array $p, array $po, array $o): string
{
    $first = explode(' ', trim((string)$po['ship_name']))[0] ?? '';
    return 'Hi ' . $first . ', your order from ' . partner_brand($p) . ' is shipped 🎉'
        . "\nCourier: " . ($o['courier'] ?: '—') . "\nTracking no: " . ($o['tracking_no'] ?: '—')
        . "\nTrack it here: " . partner_track_url((int)$po['id']);
}

/** wa.me link straight to the customer's WhatsApp with the message. */
function partner_track_wa(array $p, array $po, array $o): string
{
    $d = preg_replace('/\D/', '', (string)$po['ship_phone']);
    $to = strlen($d) === 10 ? '91' . $d : $d;
    return 'https://wa.me/' . $to . '?text=' . rawurlencode(partner_track_message($p, $po, $o));
}

// ---------------------------------------------------------------- price per T-shirt

/**
 * What one T-shirt costs the partner, for each T-shirt type: ['tshirt|key' => ['piece' (T-shirt + print, with GST),
 * 'extra_kl' / 'extra_out' (packing + shipping for one piece), 'total_kl' / 'total_out', 'cod' (COD fee)]].
 */
function partner_piece_prices(array $p, int $designId = 0): array
{
    $out = [];
    foreach (catalog(true) as $g) {
        foreach ($g['products'] as $prod) {
            $out[$g['gsm'] . '|' . $prod['name']] = partner_item_price($p, (string)$g['gsm'], (string)$prod['name'], $designId);
        }
    }
    return $out;
}

/** What one T-shirt of this type (with this design's print price) costs: see partner_piece_prices(). */
function partner_item_price(array $p, string $gsm, string $product, int $designId = 0, ?array $usual = null): array
{
    static $cod = [];
    $cod[$p['id']] ??= (float)partner_prices($p)['cod_fee'];
    // priced with the product's usual print sizes (as on an order line); a product without them: front A4 as an example
    $d = $designId ? partner_design_row($designId) : null;
    $u = $usual ?? ($d ? partner_design_usual($d) : []);
    $u = ['pf' => ($u['pf'] ?? '') !== '' ? $u['pf'] : 'A4', 'pb' => ($u['pb'] ?? '') !== '' ? $u['pb'] : 'none', 'sd' => $u['sd'] ?? '', 'sm' => $u['sm'] ?? '', 'ssz' => $u['ssz'] ?? '', 'ssz2' => $u['ssz2'] ?? '', 'pset' => 1, 'pf2' => $u['pf2'] ?? '', 'pb2' => $u['pb2'] ?? ''];
    if ($d && partner_design_fixed($d)) {
        $u = ['pset' => 1, 'fixed' => 1]; // made by Looma: its saved print (DTF sizes, embroidery stitches)
    }
    $it = ['design_id' => $designId, 'design' => '', 'gsm' => $gsm, 'product' => $product, 'color' => '', 'size' => '', 'qty' => 1, 'src' => 'new'] + $u;
    // product prices are shown before GST (GST is added on the order)
    $sum = function (array $lines, bool $pieceOnly) {
        $t = 0.0;
        foreach ($lines as $l) {
            if (!$pieceOnly || str_starts_with($l['description'], 'T-shirt') || str_starts_with($l['description'], 'Printing')) {
                $t += $l['rate'] * $l['qty'];
            }
        }
        return round($t, 2);
    };
    $row = [];
    foreach (['kl' => '682001', 'out' => '560001'] as $k => $pin) {
        $row['total_' . $k] = $sum(partner_price_lines($p, [$it], 'prepaid', ['pincode' => $pin]), false);
    }
    $row['piece'] = $sum(partner_price_lines($p, [$it], 'prepaid', ['pincode' => '560001']), true);
    $row['example'] = ($usual === null && (!$d || (!partner_design_fixed($d) && partner_design_usual($d)['pf'] === ''))); // no usual print yet: priced as a front A4
    // 10+ pieces in one order: wholesale price of one piece
    $row['piece10'] = round($sum(partner_price_lines($p, [['qty' => PARTNER_WHOLESALE] + $it], 'prepaid', ['pincode' => '560001']), true) / PARTNER_WHOLESALE, 2);
    $row['extra_kl'] = round($row['total_kl'] - $row['piece'], 2);
    $row['extra_out'] = round($row['total_out'] - $row['piece'], 2);
    $row['cod'] = round($cod[$p['id']], 2);
    $row['gst'] = (bool)$p['gst_add'];
    return $row;
}

/**
 * Everything the product form needs to show the price live while the partner picks the T-shirt and print sizes:
 * T-shirt [1 piece, 10+] per type, print [1–9, 10+] per size, their own prices, GST, packing, shipping, COD.
 */
function partner_price_table(array $p, int $designId = 0): array
{
    $pr = partner_prices($p);
    $gst = (bool)$p['gst_add'] ? (float)setting('inv_default_gst', '5') : 0.0;
    $svc = (bool)$p['gst_add'] ? ship_gst_rate() : 0.0;
    $ts = [];
    foreach (catalog(true) as $g) {
        foreach ($g['products'] as $prod) {
            $k = $g['gsm'] . '|' . $prod['name'];
            $c1 = catalog_price((string)$g['gsm'], (string)$prod['name'], 1) ?? 0;
            $c10 = catalog_price((string)$g['gsm'], (string)$prod['name'], PARTNER_WHOLESALE) ?? $c1;
            $own = $pr['tshirt'][$k] ?? null;
            $ts[$k] = [(float)($own ?? $c1), (float)min($own ?? $c10, $c10 > 0 ? $c10 : ($own ?? $c1))];
        }
    }
    $sizes = [];
    foreach (partner_print_size_options() as $sz) {
        $sizes[$sz] = [print_price($sz, 1) ?? 0, print_price($sz, PARTNER_WHOLESALE) ?? 0];
    }
    $kl = $pr['ship_first_kl'] ?? $pr['ship_first'];
    return ['tshirt' => $ts, 'print' => $sizes, 'print_default' => $pr['print'], 'design' => ($designId ? ($pr['design'][(string)$designId] ?? null) : null) ?? ($pr['print'] > 0 ? $pr['print'] : null),
        'neck' => [neck_label_price(1), neck_label_price(PARTNER_WHOLESALE)],
        'gst' => 1 + $gst / 100, 'svc' => 1 + $svc / 100, 'packing' => $pr['packing'], 'ship_kl' => $kl, 'ship_out' => $pr['ship_first'], 'cod' => $pr['cod_fee'],
        'extra_kl' => $pr['ship_extra_kl'] ?? $pr['ship_extra'], 'extra_out' => $pr['ship_extra'], 'gst_pct' => $gst, 'svc_pct' => $svc,
        'wholesale' => PARTNER_WHOLESALE];
}

// ---------------------------------------------------------------- saved customers (address book)

/** The partner's customers from their orders, newest first: name, phones, address, pincode, orders, last order. */
function partner_customers(array $p, string $search = '', int $limit = 300): array
{
    $rows = q("SELECT ship_phone, ship_name, ship_phone2, ship_address, landmark, ship_pincode, ship_email, created_at, status
               FROM partner_orders WHERE partner_id = ? AND bulk = 0 AND ship_phone <> '' ORDER BY id DESC", [$p['id']])->fetchAll();
    $by = [];
    foreach ($rows as $r) {
        $k = $r['ship_phone'];
        if (!isset($by[$k])) {
            $by[$k] = $r + ['orders' => 0, 'last' => $r['created_at']];
        }
        if (!in_array($r['status'], ['cancelled', 'rejected'], true)) {
            $by[$k]['orders']++;
        }
    }
    $words = array_filter(preg_split('/\s+/', mb_strtolower(trim($search))));
    $out = [];
    foreach ($by as $c) {
        $hay = mb_strtolower($c['ship_name'] . ' ' . $c['ship_phone'] . ' ' . $c['ship_address'] . ' ' . $c['ship_pincode']);
        foreach ($words as $w) {
            if (!str_contains($hay, $w)) {
                continue 2;
            }
        }
        $out[] = $c;
        if (count($out) >= $limit) {
            break;
        }
    }
    return $out;
}

// ---------------------------------------------------------------- sales report

/** Orders Looma accepted from $from to $to (dates): totals, best products / sizes / colours, by month. */
function partner_report(array $p, string $from, string $to): array
{
    $rows = q("SELECT po.id, po.items, po.payment_type, po.cod_amount, po.rto_at, po.created_at, o.shipped, o.deleted_at
               FROM partner_orders po LEFT JOIN orders o ON o.id = po.order_id
               WHERE po.partner_id = ? AND po.status = 'accepted' AND po.created_at >= ? AND po.created_at < ? + INTERVAL 1 DAY ORDER BY po.id",
        [$p['id'], $from, $to])->fetchAll();
    $r = ['orders' => 0, 'pcs' => 0, 'cod' => 0, 'prepaid' => 0, 'cod_value' => 0.0, 'shipped' => 0, 'rto' => 0, 'spend' => 0.0,
        'products' => [], 'sizes' => [], 'colours' => [], 'months' => []];
    $ids = [];
    foreach ($rows as $row) {
        if ($row['deleted_at']) {
            continue;
        }
        $ids[] = (int)$row['id'];
        $items = json_decode($row['items'] ?: '[]', true) ?: [];
        $pcs = array_sum(array_map(fn($i) => (int)($i['qty'] ?? 0), $items));
        $m = substr($row['created_at'], 0, 7);
        $r['orders']++;
        $r['pcs'] += $pcs;
        $r[$row['payment_type'] === 'cod' ? 'cod' : 'prepaid']++;
        $r['cod_value'] += $row['payment_type'] === 'cod' ? (float)$row['cod_amount'] : 0;
        $r['shipped'] += $row['shipped'] ? 1 : 0;
        $r['rto'] += $row['rto_at'] ? 1 : 0;
        $r['months'][$m] ??= ['orders' => 0, 'pcs' => 0, 'spend' => 0.0];
        $r['months'][$m]['orders']++;
        $r['months'][$m]['pcs'] += $pcs;
        foreach ($items as $it) {
            $q = (int)($it['qty'] ?? 0);
            $r['products'][(string)($it['design'] ?? '—')] = ($r['products'][(string)($it['design'] ?? '—')] ?? 0) + $q;
            if (($it['size'] ?? '') !== '') {
                $r['sizes'][$it['size']] = ($r['sizes'][$it['size']] ?? 0) + $q;
            }
            if (($it['color'] ?? '') !== '') {
                $r['colours'][$it['color']] = ($r['colours'][$it['color']] ?? 0) + $q;
            }
        }
    }
    if ($ids) {
        foreach (q("SELECT pl.amount, po.created_at FROM partner_ledger pl JOIN partner_orders po ON po.id = pl.partner_order_id
                    WHERE pl.kind = 'charge' AND pl.status = 'ok' AND pl.partner_order_id IN (" . implode(',', $ids) . ')')->fetchAll() as $c) {
            $r['spend'] += (float)$c['amount'];
            $r['months'][substr($c['created_at'], 0, 7)]['spend'] += (float)$c['amount'];
        }
    }
    arsort($r['products']);
    arsort($r['colours']);
    arsort($r['sizes']);
    ksort($r['months']);
    $r['rto_rate'] = $r['shipped'] ? round($r['rto'] / $r['shipped'] * 100, 1) : 0.0;
    return $r;
}

// ---------------------------------------------------------------- monthly statement

/** One month of the account: opening balance, every confirmed entry, closing balance, totals by kind. $ym = 'YYYY-MM'. */
function partner_month_statement(array $p, string $ym): array
{
    $start = $ym . '-01';
    $end = date('Y-m-d', strtotime($start . ' +1 month'));
    $sign = "CASE WHEN kind IN ('payment','cod','credit') THEN amount WHEN kind IN ('charge','payout','debit') THEN -amount ELSE 0 END";
    $open = (float)q("SELECT IFNULL(SUM($sign), 0) FROM partner_ledger WHERE partner_id = ? AND status = 'ok' AND created_at < ?", [$p['id'], $start])->fetchColumn();
    $rows = q("SELECT pl.*, $sign AS signed, po.ref AS po_ref, po.ship_name FROM partner_ledger pl LEFT JOIN partner_orders po ON po.id = pl.partner_order_id
               WHERE pl.partner_id = ? AND pl.status = 'ok' AND pl.created_at >= ? AND pl.created_at < ? ORDER BY pl.created_at, pl.id",
        [$p['id'], $start, $end])->fetchAll();
    $bal = $open;
    $kinds = [];
    foreach ($rows as &$r) {
        $bal += (float)$r['signed'];
        $r['balance'] = round($bal, 2);
        $kinds[$r['kind']] = ($kinds[$r['kind']] ?? 0) + (float)$r['amount'];
    }
    unset($r);
    return ['from' => $start, 'to' => date('Y-m-d', strtotime($end . ' -1 day')), 'open' => round($open, 2), 'close' => round($bal, 2), 'rows' => $rows, 'kinds' => $kinds];
}

/** Months the partner has entries in, newest first ('YYYY-MM'), always including this month. */
function partner_statement_months(array $p): array
{
    $m = q("SELECT DISTINCT DATE_FORMAT(created_at, '%Y-%m') FROM partner_ledger WHERE partner_id = ? AND status = 'ok' ORDER BY 1 DESC LIMIT 36", [$p['id']])->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array(date('Y-m'), $m, true)) {
        array_unshift($m, date('Y-m'));
    }
    return $m;
}
