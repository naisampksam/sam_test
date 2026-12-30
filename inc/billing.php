<?php
// Stock, bills (tax invoices & proforma invoices), payments and monthly sales.
// Stock goes down when an invoice is saved and comes back when it is edited, cancelled or deleted.
// Proforma invoices count like tax invoices (stock, sales, dues); converting one moves its stock and payments to the invoice.
declare(strict_types=1);

const BILL_TYPES = ['invoice' => 'Tax invoice', 'proforma' => 'Proforma invoice'];
const STOCK_CATEGORIES = ['Blank T-shirt', 'DTF film', 'Labels', 'Packing', 'Ink & consumables', 'Other', 'Printing / service'];
// Printing, embroidery etc.: on bills with a price, but never counted as stock.
const SERVICE_CATEGORY = 'Printing / service';
const STOCK_REASONS = ['opening' => 'Opening stock', 'purchase' => 'Stock added', 'adjust' => 'Adjusted', 'bill' => 'Sold (bill)',
    'bill_back' => 'Bill edited / cancelled', 'return' => 'Returned', 'damage' => 'Damaged / mistake'];
const PAY_MODES = ['UPI', 'Cash', 'Bank transfer', 'Card', 'COD', 'Other'];
const EXPENSE_CATEGORIES = ['Blank T-shirts / fabric', 'DTF film & ink', 'Printing (outside)', 'Packing material', 'Courier & shipping', 'Staff salaries', 'Rent',
    'Electricity & water', 'Internet & phone', 'Machine & repairs', 'Marketing & ads', 'Transport & travel', 'Office & stationery', 'Bank charges', 'Other'];

function money(float $v, int $d = 2): string
{
    return ($v < 0 && round($v, $d) != 0 ? '−₹' : '₹') . inr_number(abs($v), $d);
}

function qty_fmt($v): string
{
    $v = (float)$v;
    return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
}

// ---------------------------------------------------------------- WhatsApp

/** Full address of this app, e.g. https://orders.loomaapparels.com/ (for links sent to customers). */
function public_url(string $path = ''): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . base_url($path);
}

/** Private link the customer can open without logging in (made the first time it is needed). */
function bill_share_url(array $b): string
{
    $t = (string)$b['share_token'];
    if ($t === '') {
        $t = bin2hex(random_bytes(16));
        q('UPDATE bills SET share_token = ? WHERE id = ?', [$t, $b['id']]);
    }
    return public_url('bill_print.php?t=' . $t);
}

/** Indian mobile number for wa.me (adds 91), or null. */
function wa_number(string $phone): ?string
{
    $d = preg_replace('/\D/', '', $phone);
    if (strlen($d) === 11 && $d[0] === '0') {
        $d = substr($d, 1);
    }
    if (strlen($d) === 10) {
        $d = '91' . $d;
    }
    return strlen($d) >= 11 ? $d : null;
}

/** WhatsApp message for a bill (template in Settings → Billing). */
function bill_whatsapp_text(array $b): string
{
    $due = max(0, (float)$b['total'] - (float)$b['paid']);
    $tpl = setting('wa_bill', '') ?: "Hi {name}, here is your {doc} {number} dated {date} for {total}.{due}\nView / download: {link}\nThank you!";
    $seller = $b['branding'] === 'plain' ? (string)$b['seller_name'] : setting('inv_seller_name', setting('company_name', 'Looma Apparels'));
    return strtr($tpl, [
        '{name}' => trim(explode(' ', trim((string)$b['bill_name']))[0] ?? '') ?: 'there',
        '{fullname}' => (string)$b['bill_name'],
        '{doc}' => $b['type'] === 'proforma' ? 'proforma invoice' : 'invoice',
        '{number}' => (string)$b['number'],
        '{date}' => date('d M Y', strtotime((string)$b['bill_date'])),
        '{total}' => money((float)$b['total']),
        '{due}' => $due > 0.004 ? ' Balance to pay: ' . money($due) . '.' : '',
        '{link}' => bill_share_url($b),
        '{brand}' => $seller,
    ]);
}

// ---------------------------------------------------------------- stock

function stock_get(int $id): ?array
{
    return q('SELECT * FROM stock_items WHERE id = ?', [$id])->fetch() ?: null;
}

/** Change a stock level and record why. Positive adds, negative takes away. */
function stock_move(int $stockId, float $change, string $reason, ?int $billId = null, string $note = '', ?float $unitCost = null): void
{
    if (abs($change) < 0.000001) {
        return;
    }
    q('UPDATE stock_items SET qty = qty + ?, updated_at = ? WHERE id = ?', [$change, now(), $stockId]);
    q('INSERT INTO stock_moves (stock_id, qty_change, reason, bill_id, unit_cost, note, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$stockId, $change, $reason, $billId, $unitCost, mb_substr($note, 0, 250), current_user()['id'] ?? null, now()]);
}

/**
 * Blank T-shirt in stock that matches an order item (same GSM, product, colour and size).
 * Exact first; otherwise a loose match, so "190 GSM · Regular Fit - Single Jersey · Black · M" finds "REGULAR FIT 190 BLACK -M".
 */
function stock_for_item(array $it): ?array
{
    if (!item_has_blank($it)) {
        return null;
    }
    $exact = q("SELECT * FROM stock_items WHERE active = 1 AND track = 1 AND gsm = ? AND product = ? AND color = ? AND size = ? ORDER BY id LIMIT 1",
        [$it['gsm'], $it['product'], $it['color'], $it['size']])->fetch();
    if ($exact) {
        return $exact;
    }
    $want = stock_match_key((string)$it['gsm'], (string)$it['product'], (string)$it['color'], (string)$it['size']);
    if ($want['size'] === '' || $want['color'] === '' || $want['style'] === '') {
        return null; // too little to go on: never guess (it would take the wrong stock)
    }
    foreach (q("SELECT * FROM stock_items WHERE active = 1 AND track = 1 AND size <> '' ORDER BY id")->fetchAll() as $s) {
        $k = stock_match_key($s['gsm'], $s['product'], $s['color'], $s['size']);
        if ($k['size'] === $want['size'] && $k['color'] === $want['color'] && ($want['gsm'] === '' || $k['gsm'] === $want['gsm'])
            && $k['style'] === $want['style']) {
            return $s;
        }
    }
    return null;
}

/** Comparable parts of a blank: GSM number, style (oversized / regular / polo…), colour letters, size. */
function stock_match_key(string $gsm, string $product, string $color, string $size): array
{
    $p = strtolower($product);
    $style = '';
    foreach (['acid' => 'acid', 'polo' => 'polo', 'hood' => 'hoodie', 'kid' => 'kids', 'sleeveless' => 'sleeveless', 'full sleeve' => 'fullsleeve',
                 'over' => 'oversized', 'regular' => 'regular', 'round' => 'regular'] as $needle => $name) {
        if (str_contains($p, $needle)) {
            $style = $name;
            break;
        }
    }
    $size = strtoupper(preg_replace('/\s+/', '', $size));
    $size = ['2XL' => 'XXL', '3XL' => 'XXXL', 'XXXXL' => '4XL'][$size] ?? $size;
    return ['gsm' => gsm_key($gsm), 'style' => $style, 'color' => preg_replace('/[^a-z]/', '', strtolower($color)), 'size' => $size];
}

function stock_name(array $s): string
{
    if ($s['category'] === 'Blank T-shirt' && ($s['product'] !== '' || $s['color'] !== '')) {
        return trim(implode(' · ', array_filter([$s['gsm'], $s['product'], $s['color'], $s['size']], 'strlen')));
    }
    return $s['name'];
}

/**
 * Bill line picker: every catalog T-shirt (product · colour · size, with its stock and quantity price chart),
 * other stock items and services, the DTF print sizes and shipping charges.
 * pkey + base + tiers let the bill form re-price lines by the total quantity of the same product / print size.
 */
function stock_for_picker(): array
{
    $out = [];
    $stock = [];
    foreach (q('SELECT * FROM stock_items WHERE active = 1 ORDER BY track DESC, category, name')->fetchAll() as $s) {
        if ($s['category'] === 'Blank T-shirt') {
            $stock[strtolower($s['gsm'] . '|' . $s['product'] . '|' . $s['color'] . '|' . $s['size'])] = $s;
        } else {
            $out[] = ['id' => (int)$s['id'], 'name' => $s['name'], 'unit' => $s['unit'], 'qty' => (float)$s['qty'],
                'rate' => (float)$s['sale_price'], 'hsn' => $s['hsn'], 'gst' => (float)$s['gst_rate'], 'track' => (bool)$s['track']];
        }
    }
    $hsn = setting('inv_default_hsn', '6109');
    $gst = (float)setting('inv_default_gst', '5');
    $tshirts = [];
    foreach (q('SELECT p.*, g.label AS gsm FROM products p JOIN gsm_options g ON g.id = p.gsm_id WHERE p.active = 1 ORDER BY g.sort, g.id, p.sort, p.id')->fetchAll() as $p) {
        $tiers = parse_tiers((string)$p['price_tiers']);
        foreach (q('SELECT name FROM product_colors WHERE product_id = ? AND active = 1 ORDER BY sort, id', [$p['id']])->fetchAll(PDO::FETCH_COLUMN) as $color) {
            foreach (array_filter(array_map('trim', explode(',', (string)$p['sizes'])), 'strlen') as $size) {
                $k = strtolower($p['gsm'] . '|' . $p['name'] . '|' . $color . '|' . $size);
                $s = $stock[$k] ?? null;
                unset($stock[$k]);
                $tshirts[] = ['id' => $s ? (int)$s['id'] : 0, 'blank' => $p['gsm'] . '|' . $p['name'] . '|' . $color . '|' . $size,
                    'name' => $p['gsm'] . ' ' . $p['name'] . ' · ' . $color . ' · ' . $size, 'unit' => 'pcs', 'qty' => $s ? (float)$s['qty'] : 0,
                    'rate' => (float)($p['price'] ?? 0), 'hsn' => $s && $s['hsn'] !== '' ? $s['hsn'] : $hsn, 'gst' => $s ? (float)$s['gst_rate'] : $gst, 'track' => true,
                    'pkey' => 'p' . $p['id'], 'base' => (float)($p['price'] ?? 0), 'tiers' => $tiers];
            }
        }
    }
    foreach ($stock as $s) { // T-shirt stock that is no longer a catalog product
        $tshirts[] = ['id' => (int)$s['id'], 'name' => $s['name'], 'unit' => $s['unit'], 'qty' => (float)$s['qty'], 'rate' => (float)$s['sale_price'],
            'hsn' => $s['hsn'], 'gst' => (float)$s['gst_rate'], 'track' => true];
    }
    $out = array_merge($tshirts, $out);
    foreach (print_prices() as $size => [$one, $ten]) {
        $roll = strcasecmp($size, 'Roll') === 0;
        $label = $roll ? 'DTF roll 24" (per metre)' : 'DTF print ' . $size . (($d = print_size_label($size)) !== '' ? ' ' . $d : '');
        $out[] = ['id' => 0, 'name' => $label, 'unit' => $roll ? 'm' : 'pcs', 'qty' => 0, 'rate' => (float)$one, 'hsn' => $hsn, 'gst' => print_only_gst(), 'track' => false,
            'service' => true, 'pkey' => 'print:' . $size, 'base' => (float)$one, 'tiers' => $roll ? [] : [[10, (float)$ten]]];
    }
    foreach (shipping_presets() as $p) {
        $out[] = ['id' => 0, 'name' => $p['name'], 'unit' => '', 'qty' => 0, 'rate' => (float)$p['rate'], 'hsn' => '', 'gst' => 0, 'track' => false, 'ship' => true];
    }
    return $out;
}

/** Stock item for a catalog T-shirt (made with 0 in stock the first time it is billed or stocked). */
function blank_stock_item(string $gsm, string $product, string $color, string $size): int
{
    $id = (int)q("SELECT id FROM stock_items WHERE category = 'Blank T-shirt' AND gsm = ? AND product = ? AND color = ? AND size = ? ORDER BY active DESC, id LIMIT 1",
        [$gsm, $product, $color, $size])->fetchColumn();
    if (!$id) {
        q('INSERT INTO stock_items (name, category, gsm, product, color, size, unit, sale_price, hsn, gst_rate, low_level, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            trim("$gsm $product $color $size"), 'Blank T-shirt', $gsm, $product, $color, $size, 'pcs', catalog_price($gsm, $product) ?? 0,
            setting('inv_default_hsn', '6109'), (float)setting('inv_default_gst', '5'), 5, now()]);
        $id = (int)db()->lastInsertId();
    }
    q('UPDATE stock_items SET active = 1 WHERE id = ?', [$id]);
    return $id;
}

/** "A3" → "(11×16)" from the print size list, if it is there. */
function print_size_label(string $size): string
{
    foreach (print_sizes() as $s) {
        if (stripos($s, $size . ' ') === 0 && preg_match('/\(.*\)/', $s, $m)) {
            return $m[0];
        }
    }
    return '';
}

/** Shipping charges kept from Vyapar ("PACKING AND SHIPPING - KERALA" …): picked on a bill they go to the shipping charge, not a line. */
function shipping_presets(): array
{
    $list = json_decode(setting('ship_items', '[]'), true);
    return is_array($list) ? $list : [];
}

/** Bill line looks like a shipping / courier charge. */
function is_shipping_text(string $s): bool
{
    return (bool)preg_match('/shipping|transportation|courier|delivery charge/i', $s);
}

// ---------------------------------------------------------------- bills

/** Indian financial year of a date, e.g. "26-27" for 2026-10-09. */
function fin_year(string $date): string
{
    $y = (int)substr($date, 0, 4);
    $m = (int)substr($date, 5, 2);
    $start = $m >= 4 ? $y : $y - 1;
    return sprintf('%02d-%02d', $start % 100, ($start + 1) % 100);
}

function next_bill_number(string $type, string $date): array
{
    $fy = fin_year($date);
    $seq = 1 + (int)q('SELECT IFNULL(MAX(seq), 0) FROM bills WHERE type = ? AND fy = ?', [$type, $fy])->fetchColumn();
    $prefix = $type === 'proforma' ? setting('pi_prefix', 'PI') : setting('inv_prefix', 'INV');
    return [($prefix ?: strtoupper($type)) . '/' . $fy . '/' . str_pad((string)$seq, 4, '0', STR_PAD_LEFT), $fy, $seq];
}

/**
 * Totals of a bill. Line amount = qty × rate (before tax); the bill discount is shared over the lines
 * by amount before GST is worked out; shipping is added after tax. Returns [lines, totals].
 */
/** Sizes in the usual order: XS, S, M, L, XL, XXL, 3XL … (anything else after). */
function size_rank(string $s): int
{
    $s = strtoupper(trim($s));
    $order = ['XXS' => 0, 'XS' => 1, 'S' => 2, 'M' => 3, 'L' => 4, 'XL' => 5, 'XXL' => 6, '2XL' => 6, 'XXXL' => 7, '3XL' => 7, '4XL' => 8, '5XL' => 9];
    return $order[$s] ?? 50;
}

/** Finished weight of one piece per size (g), remembered per "GSM|product": ['M' => 210, …]. */
function piece_weights(string $gsm, string $product): array
{
    $all = json_decode((string)setting('piece_weights', ''), true) ?: [];
    return (array)($all[$gsm . '|' . $product] ?? []);
}

/**
 * One production batch with its numbers: pieces per kg, fabric per piece, waste (when piece weights are known),
 * sizes in order with their share.
 */
function batch_stats(array $b): array
{
    $sizes = json_decode((string)$b['sizes'], true) ?: [];
    uksort($sizes, fn($a, $c) => size_rank($a) <=> size_rank($c) ?: strcmp($a, $c));
    $w = json_decode((string)$b['piece_g'], true) ?: [];
    $kg = (float)$b['fabric_kg'] + (float)$b['rib_kg'];
    $pcs = array_sum($sizes);
    $used = null;
    if ($w && $pcs) {
        $used = 0.0;
        foreach ($sizes as $sz => $n) {
            if (empty($w[$sz])) {
                $used = null; // a size without its weight: no waste figure
                break;
            }
            $used += $n * (float)$w[$sz] / 1000;
        }
    }
    // Waste weighed after cutting (cutting scraps + other: damages, rejects, end bits) wins over the worked-out figure.
    $cut = isset($b['cut_waste_kg']) && $b['cut_waste_kg'] !== null ? (float)$b['cut_waste_kg'] : null;
    $other = isset($b['other_waste_kg']) && $b['other_waste_kg'] !== null ? (float)$b['other_waste_kg'] : null;
    $measured = $cut !== null || $other !== null ? (float)$cut + (float)$other : null;
    $calc = $used !== null ? $kg - $used : null;
    $waste = $measured ?? $calc;
    $cost = isset($b['cutting_cost']) && $b['cutting_cost'] !== null ? (float)$b['cutting_cost'] : null;
    // Making cost of the batch: fabric + rib (kg × ₹/kg) + cutting + CMT + transport.
    $num = fn(string $k) => isset($b[$k]) && $b[$k] !== null && $b[$k] !== '' ? (float)$b[$k] : null;
    $parts = [
        'fabric' => $num('fabric_rate') !== null ? (float)$b['fabric_kg'] * $num('fabric_rate') : null,
        'rib' => $num('rib_rate') !== null ? (float)$b['rib_kg'] * $num('rib_rate') : null,
        'cutting' => $cost, 'cmt' => $num('cmt_cost'), 'transport' => $num('transport_cost'),
    ];
    $known = array_filter($parts, fn($v) => $v !== null);
    $total = $known ? array_sum($known) : null;
    return ['sizes' => $sizes, 'pcs' => $pcs, 'kg' => $kg, 'per_kg' => $kg > 0 ? $pcs / $kg : 0.0, 'g_per_pc' => $pcs ? $kg * 1000 / $pcs : 0.0,
        'used_kg' => $used, 'waste_kg' => $waste, 'waste_pct' => $waste !== null && $kg > 0 ? $waste / $kg * 100 : null,
        'waste_measured' => $measured !== null, 'calc_waste_pct' => $calc !== null && $kg > 0 ? $calc / $kg * 100 : null,
        'cut_kg' => $cut, 'other_kg' => $other, 'cut_pct' => $cut !== null && $kg > 0 ? $cut / $kg * 100 : null,
        'other_pct' => $other !== null && $kg > 0 ? $other / $kg * 100 : null,
        'cutting_cost' => $cost, 'cut_cost_pc' => $cost !== null && $pcs ? $cost / $pcs : null,
        'cost_parts' => $parts, 'total_cost' => $total, 'cost_pc' => $total !== null && $pcs ? $total / $pcs : null,
        'parts_pc' => array_map(fn($v) => $v !== null && $pcs ? $v / $pcs : null, $parts),
        'share' => array_map(fn($n) => $pcs ? $n / $pcs * 100 : 0, $sizes)];
}

/**
 * Production figures per fabric for the cost estimator: one row per GSM + product (all colours), averaged over its batches.
 * ['gsm' => 250, 'label' => '250 GSM · Oversized Fit', 'batches' => 3, 'waste_pct' => 18.2, 'cut_pct' => …, 'other_pct' => …,
 *  'cut_cost_pc' => 6.5, 'g_per_pc' => 318, 'per_kg' => 3.1]
 */
function production_summary(): array
{
    $groups = [];
    foreach (q('SELECT * FROM production_batches ORDER BY batch_date, id')->fetchAll() as $b) {
        $groups[$b['gsm'] . '|' . $b['product']][] = batch_stats($b);
    }
    $out = [];
    foreach ($groups as $k => $list) {
        [$gsm, $product] = explode('|', $k, 2);
        $avg = function (string $f) use ($list) {
            $v = array_values(array_filter(array_column($list, $f), fn($x) => $x !== null));
            return $v ? round(array_sum($v) / count($v), 2) : null;
        };
        $kg = array_sum(array_column($list, 'kg'));
        $pcs = array_sum(array_column($list, 'pcs'));
        $out[] = ['gsm' => (int)preg_replace('/\D/', '', $gsm), 'label' => $gsm . ' · ' . $product, 'batches' => count($list),
            'waste_pct' => $avg('waste_pct'), 'cut_pct' => $avg('cut_pct'), 'other_pct' => $avg('other_pct'), 'cut_cost_pc' => $avg('cut_cost_pc'),
            'g_per_pc' => $pcs ? round($kg * 1000 / $pcs) : null, 'per_kg' => $kg > 0 ? round($pcs / $kg, 2) : null];
    }
    return $out;
}

/**
 * Average making cost per piece for each GSM (never mixed), from production batches dated $from…$to:
 * ['250 GSM' => ['batches' => 4, 'pcs' => 820, 'cost' => 152000, 'avg' => 185.37, 'avg_of_avgs' => 186.1, 'parts' => [...per pc]]].
 * avg = total cost ÷ total pieces; avg_of_avgs = plain average of each batch's cost per piece.
 */
function making_cost_by_gsm(string $from = '2000-01-01', string $to = '2999-12-31'): array
{
    $out = [];
    foreach (q('SELECT * FROM production_batches WHERE batch_date BETWEEN ? AND ? ORDER BY batch_date, id', [$from, $to])->fetchAll() as $b) {
        $st = batch_stats($b);
        if ($st['total_cost'] === null || !$st['pcs']) {
            continue;
        }
        $g = &$out[$b['gsm']];
        $g ??= ['batches' => 0, 'pcs' => 0, 'cost' => 0.0, 'per' => [], 'parts' => ['fabric' => 0.0, 'rib' => 0.0, 'cutting' => 0.0, 'cmt' => 0.0, 'transport' => 0.0], 'colors' => []];
        $g['batches']++;
        $g['pcs'] += $st['pcs'];
        $g['cost'] += $st['total_cost'];
        $g['per'][] = $st['cost_pc'];
        foreach ($st['cost_parts'] as $k => $v) {
            $g['parts'][$k] += (float)$v;
        }
        $g['colors'][$b['color']] = true;
        unset($g);
    }
    foreach ($out as &$g) {
        $g['avg'] = $g['cost'] / $g['pcs'];
        $g['avg_of_avgs'] = array_sum($g['per']) / count($g['per']);
        $g['parts'] = array_map(fn($v) => $v / $g['pcs'], $g['parts']);
        $g['colors'] = array_keys($g['colors']);
    }
    unset($g);
    ksort($out, SORT_NATURAL);
    return $out;
}

/** GST % on the shipping charge for new bills (Settings → Billing; 5% by default). */
function ship_gst_rate(): float
{
    return max(0, (float)setting('ship_gst', '5'));
}

/**
 * Bill totals. Shipping carries GST at $shipGst % (null = the current setting); saved bills pass their own rate,
 * so bills made before GST on shipping keep their totals.
 */
function compute_bill(array $lines, float $discount, float $shipping, bool $interState, ?float $shipGst = null): array
{
    $sub = 0.0;
    foreach ($lines as &$l) {
        $l['qty'] = max(0, (float)$l['qty']);
        $l['rate'] = max(0, (float)$l['rate']);
        $l['gst_rate'] = max(0, (float)$l['gst_rate']);
        $l['amount'] = round($l['qty'] * $l['rate'], 2);
        $sub += $l['amount'];
    }
    unset($l);
    $discount = min(max(0, $discount), $sub);
    $taxable = 0.0;
    $tax = 0.0;
    $byRate = [];
    foreach ($lines as &$l) {
        $l['taxable'] = $sub > 0 ? round($l['amount'] - $discount * $l['amount'] / $sub, 2) : 0.0;
        $l['tax'] = round($l['taxable'] * $l['gst_rate'] / 100, 2);
        $taxable += $l['taxable'];
        $tax += $l['tax'];
        $k = (string)(float)$l['gst_rate'];
        $byRate[$k] ??= ['rate' => (float)$l['gst_rate'], 'taxable' => 0.0, 'tax' => 0.0];
        $byRate[$k]['taxable'] += $l['taxable'];
        $byRate[$k]['tax'] += $l['tax'];
    }
    unset($l);
    $shipping = max(0, $shipping);
    $shipGst = $shipGst ?? ship_gst_rate();
    $shipTax = round($shipping * $shipGst / 100, 2);
    if ($shipTax > 0) {
        $k = (string)(float)$shipGst;
        $byRate[$k] ??= ['rate' => $shipGst, 'taxable' => 0.0, 'tax' => 0.0];
        $byRate[$k]['taxable'] += $shipping;
        $byRate[$k]['tax'] += $shipTax;
        $tax += $shipTax;
    }
    ksort($byRate, SORT_NUMERIC);
    $raw = $taxable + $tax + $shipping;
    $total = round($raw);
    return [$lines, [
        'subtotal' => round($sub, 2), 'discount' => round($discount, 2), 'taxable' => round($taxable, 2), 'tax_total' => round($tax, 2),
        'cgst' => $interState ? 0.0 : round($tax / 2, 2), 'sgst' => $interState ? 0.0 : round($tax - round($tax / 2, 2), 2),
        'igst' => $interState ? round($tax, 2) : 0.0, 'shipping' => round($shipping, 2), 'ship_gst' => $shipTax > 0 ? $shipGst : 0.0, 'ship_tax' => $shipTax,
        'round_off' => round($total - $raw, 2),
        'total' => $total, 'by_rate' => array_values($byRate),
    ]];
}

function get_bill(int $id): ?array
{
    return q('SELECT * FROM bills WHERE id = ?', [$id])->fetch() ?: null;
}

function bill_items(int $id): array
{
    return q('SELECT * FROM bill_items WHERE bill_id = ? ORDER BY sort, id', [$id])->fetchAll();
}

/** Stock this bill took (only final tax invoices take stock). */
function bill_takes_stock(array $b): bool
{
    // Tax invoices and proforma invoices alike (a proforma is a real bill); a converted proforma hands its stock to the invoice.
    // no_stock: bill made later for an old order whose stock was already counted.
    return $b['status'] === 'final' && empty($b['converted_to']) && empty($b['no_stock']);
}

/** Give back the stock a bill took (before an edit, cancel or delete). */
function bill_restore_stock(array $b, string $why): void
{
    if (!bill_takes_stock($b)) {
        return;
    }
    foreach (bill_items((int)$b['id']) as $l) {
        if ($l['stock_id'] && stock_get((int)$l['stock_id'])) {
            stock_move((int)$l['stock_id'], (float)$l['qty'], 'bill_back', (int)$b['id'], $why . ' ' . $b['number']);
        }
    }
}

/** Take the stock for a bill's lines. */
function bill_take_stock(array $b): void
{
    if (!bill_takes_stock($b)) {
        return;
    }
    foreach (bill_items((int)$b['id']) as $l) {
        if ($l['stock_id'] && stock_get((int)$l['stock_id'])) {
            stock_move((int)$l['stock_id'], -(float)$l['qty'], 'bill', (int)$b['id'], $b['number']);
        }
    }
}

/**
 * Create or update a bill with its lines. $head = bill fields, $lines = [description, stock_id, hsn, qty, unit, rate, gst_rate].
 * Returns the bill id.
 */
function save_bill(?int $id, string $type, array $head, array $lines): int
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $old = $id ? get_bill($id) : null;
        if ($old) {
            bill_restore_stock($old, 'Edited');
        }
        [$lines, $t] = compute_bill($lines, (float)$head['discount'], (float)$head['shipping'], !empty($head['inter_state']));
        $row = array_merge($head, [
            'subtotal' => $t['subtotal'], 'discount' => $t['discount'], 'taxable' => $t['taxable'], 'tax_total' => $t['tax_total'],
            'shipping' => $t['shipping'], 'ship_gst' => $t['ship_gst'], 'round_off' => $t['round_off'], 'total' => $t['total'], 'updated_at' => now(),
        ]);
        if ($old) {
            $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($row)));
            q("UPDATE bills SET $sets WHERE id = ?", array_merge(array_values($row), [$id]));
            q('DELETE FROM bill_items WHERE bill_id = ?', [$id]);
        } else {
            [$number, $fy, $seq] = next_bill_number($type, $row['bill_date']);
            $row += ['type' => $type, 'number' => $number, 'fy' => $fy, 'seq' => $seq, 'status' => 'final',
                'created_by' => current_user()['id'], 'created_at' => now()];
            q('INSERT INTO bills (' . implode(',', array_keys($row)) . ') VALUES (' . rtrim(str_repeat('?,', count($row)), ',') . ')', array_values($row));
            $id = (int)$pdo->lastInsertId();
        }
        foreach (array_values($lines) as $i => $l) {
            q('INSERT INTO bill_items (bill_id, stock_id, description, hsn, qty, unit, rate, gst_rate, amount, sort) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $l['stock_id'] ?: null, mb_substr((string)$l['description'], 0, 250), mb_substr((string)$l['hsn'], 0, 20), $l['qty'],
                    mb_substr((string)($l['unit'] ?: 'pcs'), 0, 10), $l['rate'], $l['gst_rate'], $l['amount'], $i]);
        }
        $b = get_bill($id);
        bill_take_stock($b);
        bill_recount_paid($id);
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * What a bill is called: "Invoice" (no branding, GST added), "GST invoice" (our name, address, GSTIN) or "Proforma invoice".
 */
function bill_label(array $b): string
{
    if ($b['type'] === 'proforma') {
        return 'Proforma invoice';
    }
    return ($b['branding'] ?? 'plain') === 'plain' ? 'Invoice' : 'GST invoice';
}

/** Record money received against a bill (advance, part or final payment). */
function add_payment(int $billId, float $amount, string $mode, string $date, string $note): void
{
    if ($amount <= 0) {
        return;
    }
    q('INSERT INTO bill_payments (bill_id, amount, mode, paid_on, note, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)', [
        $billId, round($amount, 2), in_array($mode, PAY_MODES, true) ? $mode : 'Other',
        preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : today(), mb_substr(trim($note), 0, 250), current_user()['id'] ?? null, now()]);
    bill_recount_paid($billId);
}

/** The bill that money for an order goes to: the order's own bill, else its latest open bill (not cancelled / converted). */
function order_pay_bill(int $orderId): ?array
{
    $b = order_auto_bill($orderId);
    if ($b && $b['status'] === 'final' && !$b['converted_to']) {
        return $b;
    }
    return q("SELECT * FROM bills WHERE order_id = ? AND status = 'final' AND converted_to IS NULL ORDER BY (type = 'invoice') DESC, id DESC LIMIT 1", [$orderId])->fetch() ?: null;
}

function bill_recount_paid(int $id): void
{
    q('UPDATE bills SET paid = (SELECT IFNULL(SUM(amount), 0) FROM bill_payments WHERE bill_id = ?) WHERE id = ?', [$id, $id]);
}

function bill_set_status(int $id, string $status): void
{
    $b = get_bill($id);
    if (!$b || $b['status'] === $status) {
        return;
    }
    $pdo = db();
    $pdo->beginTransaction();
    if ($status === 'cancelled') {
        bill_restore_stock($b, 'Cancelled');
    }
    q('UPDATE bills SET status = ?, updated_at = ? WHERE id = ?', [$status, now(), $id]);
    if ($status === 'final') {
        bill_take_stock(get_bill($id));
    }
    $pdo->commit();
}

/** Turn a proforma into a tax invoice (new number, today's date); stock is taken now. */
function convert_proforma(int $id): ?int
{
    $p = get_bill($id);
    if (!$p || $p['type'] !== 'proforma' || $p['converted_to']) {
        return null;
    }
    $head = array_intersect_key($p, array_flip(['order_id', 'customer_code', 'bill_name', 'bill_phone', 'bill_address', 'bill_pincode', 'bill_gstin',
        'bill_state', 'branding', 'seller_name', 'seller_address', 'seller_phone', 'seller_gstin', 'inter_state', 'discount', 'shipping', 'notes']));
    $head['bill_date'] = today();
    $head['converted_from'] = $id;
    $lines = array_map(fn($l) => array_intersect_key($l, array_flip(['stock_id', 'description', 'hsn', 'qty', 'unit', 'rate', 'gst_rate'])), bill_items($id));
    // The proforma's stock goes back first; the tax invoice takes it again (counted once).
    bill_restore_stock($p, 'Converted');
    $new = save_bill(null, 'invoice', $head, $lines);
    q('UPDATE bills SET converted_to = ? WHERE id = ?', [$new, $id]);
    // Advance paid on the proforma counts on the tax invoice.
    q('UPDATE bill_payments SET bill_id = ? WHERE bill_id = ?', [$new, $id]);
    bill_recount_paid($id);
    bill_recount_paid($new);
    return $new;
}

/** Sales in a month (YYYY-MM) from tax invoices that are not cancelled: before tax, without shipping. */
function month_sales(string $month): float
{
    return (float)q("SELECT IFNULL(SUM(taxable), 0) FROM bills WHERE status = 'final' AND converted_to IS NULL AND bill_date >= ? AND bill_date <= LAST_DAY(?)",
        [$month . '-01', $month . '-01'])->fetchColumn();
}

/**
 * Printing charge per piece for an order item, from the catalog and how each place is printed:
 * DTF by size (A2 / A3 / A4 / Logo; custom size = the price typed), embroidery by stitches (₹ per 1000 by pieces),
 * puff / HD / screen at the price typed per print. Chest logo = a DTF logo; the neck label is free with an
 * A2/A3/A4 print (else a logo). $pieces = printed pieces in the order (10+ etc. get the lower prices).
 * Returns [₹ per piece, "Back A3 DTF + Chest embroidery 8,000 st", missing price?, digitizing ₹ (one time)].
 */
function print_charge(array $it, float $pieces): array
{
    $total = 0.0;
    $parts = [];
    $big = false;
    $missing = false;
    $digit = 0.0;
    $spec = print_spec($it);
    foreach (PRINT_PLACES as $k => [$label, $sizeCol]) {
        $text = trim((string)($it[$k] ?? ''));
        $size = trim((string)($it[$sizeCol] ?? ''));
        $sp = $spec[$k];
        if ($text === '' && $size === '' && $sp['m'] === 'dtf' && !$sp['st'] && $sp['pr'] === null) {
            continue;
        }
        $place = str_replace(' print', '', $label);
        $short = trim(strtok($size . ' ', '('));
        $short2 = $k !== 'sleeve_print' ? trim((string)strtok(($sp['sz2'] ?? '') . ' ', '(')) : '';
        $big = $big || ($k !== 'sleeve_print' && $sp['m'] === 'dtf' && (in_array(strtoupper($short), ['A2', 'A3', 'A4'], true) || in_array(strtoupper($short2), ['A2', 'A3', 'A4'], true))); // free neck label from A4 up (not a sleeve)
        if ($sp['pr'] !== null) {
            $p = $sp['pr']; // price typed for this print
        } elseif ($sp['m'] === 'dtf' && $short2 !== '') {
            // front / back with a second, separate design: each design priced by its own size
            $pl = $size !== '' ? print_price($size, $pieces) : null;
            $pr2 = print_price($sp['sz2'], $pieces);
            $p = $pl !== null && $pr2 !== null ? $pl + $pr2 : null;
        } elseif ($sp['m'] === 'dtf' && ($sp['sz2'] ?? '') !== '') {
            // both sleeves, two sizes: left (the sleeve size) + right — one price for the pair
            $pl = $size !== '' ? print_price($size, $pieces) : null;
            $pr2 = print_price($sp['sz2'], $pieces);
            $p = $pl !== null && $pr2 !== null ? ($pl + $pr2) / 2 : null; // × 2 prints below
        } elseif ($sp['m'] === 'dtf') {
            $p = $size !== '' ? print_price($size, $pieces) : null;
        } elseif ($sp['m'] === 'emb') {
            $p = $sp['st'] ? emb_price($sp['st'], $pieces) : null;
        } else {
            $p = null; // puff / HD / screen: price depends on size & colours
        }
        $times = $sp['n'] > 1 ? $sp['n'] . '× ' : '';
        if ($sp['m'] === 'emb') {
            $parts[] = $place . ' ' . ($sp['sd'] !== '' ? '(' . ['L' => 'left', 'R' => 'right', 'B' => 'both'][$sp['sd']] . ') ' : $times) . 'embroidery' . ($sp['st'] ? ' ' . number_format($sp['st']) . ' st' : '');
            $digit += (float)$sp['dg'];
        } else {
            $parts[] = $short2 !== '' ? $place . ' ' . $short . ' + ' . $short2 . ' DTF'
                : (($sp['sz2'] ?? '') !== '' ? $place . ' (left ' . $short . ', right ' . trim((string)strtok($sp['sz2'] . ' ', '(')) . ') DTF'
                : $place . ' ' . ($sp['sd'] !== '' ? '(' . ['L' => 'left', 'R' => 'right', 'B' => 'both'][$sp['sd']] . ') ' : $times) . trim(($short !== '' ? $short . ' ' : '') . ($sp['m'] === 'dtf' ? 'DTF' : PRINT_METHODS[$sp['m']])));
        }
        if ($p === null) {
            $missing = true;
            continue;
        }
        $total += $p * $sp['n'];
    }
    if (!empty($it['chest_logo_on'])) {
        $total += (float)print_price('Logo', $pieces);
        $parts[] = 'Chest logo';
    }
    if (!empty($it['neck_label_on'])) {
        $own = $it['neck_rate'] ?? null;
        if ($own !== null && $own !== '') {
            $total += (float)$own; // price typed on the order
            $parts[] = (float)$own > 0 ? 'Neck label' : 'Neck label (free)';
        } elseif ($big) {
            $parts[] = 'Neck label (free)';
        } else {
            $total += neck_label_price($pieces);
            $parts[] = 'Neck label';
        }
    }
    return [round($total, 2), implode(' + ', $parts), $missing, $digit];
}

/**
 * Bill lines from an order: each T-shirt at its price (the order's price, else the catalog price for the
 * product's total pieces in the order, else the stock price) and a printing line priced from the catalog
 * (or the order's printing charge); print-only items and DTF rolls at the catalog print prices.
 */
function bill_lines_from_order(int $orderId, ?float $printGst = null): array
{
    return bill_lines_from_items(order_items($orderId), true, $printGst);
}

/** GST % on print-only jobs (printing on the customer's own T-shirt, DTF rolls): a service, 18% unless changed in Settings. */
function print_only_gst(): float
{
    return max(0, (float)setting('inv_print_only_gst', '18'));
}

/** Bill lines for order items (rows like order_items). $forReal = false (quotation): nothing is written, no stock items made. */
function bill_lines_from_items(array $items, bool $forReal = true, ?float $printGst = null): array
{
    $hsn = setting('inv_default_hsn', '6109');
    $gst = (float)setting('inv_default_gst', '5');
    $gstPrint = $printGst ?? print_only_gst(); // this order's own GST % for print-only / DTF, else Settings (18%)
    $perProduct = [];
    $printed = 0;
    foreach ($items as $it) {
        if (item_has_blank($it)) {
            $perProduct[$it['gsm'] . '|' . $it['product']] = ($perProduct[$it['gsm'] . '|' . $it['product']] ?? 0) + (int)$it['quantity'];
        }
        if ($it['item_type'] !== 'plain' && $it['item_type'] !== 'dtf_roll') {
            $printed += (int)$it['quantity'];
        }
    }
    $set = fn($v) => $v !== null && $v !== '';
    $lines = [];
    foreach ($items as $it) {
        $s = stock_for_item($it);
        $type = $it['item_type'];
        $qty = $type === 'dtf_roll' ? (float)$it['length_m'] : (int)$it['quantity'];
        if ($type === 'dtf_roll') {
            $lines[] = ['stock_id' => null, 'description' => 'DTF print roll (24")', 'hsn' => $hsn, 'qty' => $qty, 'unit' => 'm',
                'rate' => $set($it['rate']) ? (float)$it['rate'] : (float)print_price('Roll', $qty), 'gst_rate' => $gstPrint];
            continue;
        }
        if ($type === 'print_only') {
            [$pc, $what, , $dg] = print_charge($it, $printed);
            $lines[] = ['stock_id' => null, 'description' => 'Printing' . ($what !== '' ? ' – ' . $what : ''), 'hsn' => $hsn, 'qty' => $qty, 'unit' => 'pcs',
                'rate' => $set($it['rate']) ? (float)$it['rate'] : $pc, 'gst_rate' => $gstPrint];
            if ($dg > 0) {
                $lines[] = ['stock_id' => null, 'description' => 'Embroidery digitizing (one time)', 'hsn' => $hsn, 'qty' => 1, 'unit' => 'pcs', 'rate' => $dg, 'gst_rate' => $gstPrint];
            }
            continue;
        }
        if ($forReal && !$s && $it['size'] !== '' && catalog_product((string)$it['gsm'], (string)$it['product'])) {
            $s = stock_get(blank_stock_item((string)$it['gsm'], (string)$it['product'], (string)$it['color'], (string)$it['size'])); // stock goes down (even below 0)
        }
        $spec = implode(' · ', array_filter([$it['gsm'], $it['product'], $it['color'], $it['size'] !== '' ? 'Size ' . $it['size'] : ''], 'strlen'));
        $rate = $set($it['rate']) ? (float)$it['rate']
            : (catalog_price((string)$it['gsm'], (string)$it['product'], $perProduct[$it['gsm'] . '|' . $it['product']] ?? $qty) ?? ($s ? (float)$s['sale_price'] : 0));
        $lines[] = [
            'stock_id' => $s ? (int)$s['id'] : null,
            'description' => 'T-shirt' . ($spec !== '' ? ' – ' . $spec : '') . ($type === 'plain' ? ' (plain)' : ''),
            'hsn' => $s && $s['hsn'] !== '' ? $s['hsn'] : $hsn, 'qty' => $qty, 'unit' => 'pcs', 'rate' => $rate,
            'gst_rate' => $s ? (float)$s['gst_rate'] : $gst,
        ];
        if ($type === 'print') {
            [$pc, $what, , $dg] = print_charge($it, $printed);
            $pr = $pc; // priced per print place (a place can carry its own price)
            if ($pr > 0 || $what !== '') {
                $lines[] = ['stock_id' => null, 'description' => 'Printing' . ($what !== '' ? ' – ' . $what : ''), 'hsn' => $hsn, 'qty' => $qty, 'unit' => 'pcs',
                    'rate' => $pr, 'gst_rate' => $gst];
            }
            if ($dg > 0) {
                $lines[] = ['stock_id' => null, 'description' => 'Embroidery digitizing (one time)', 'hsn' => $hsn, 'qty' => 1, 'unit' => 'pcs', 'rate' => $dg, 'gst_rate' => $gst];
            }
        }
    }
    return $lines;
}

/** The bill the app keeps in step with an order (made with the order), if any. */
function order_auto_bill(int $orderId): ?array
{
    return q("SELECT * FROM bills WHERE order_id = ? AND auto = 1 ORDER BY id DESC LIMIT 1", [$orderId])->fetch() ?: null;
}

/**
 * Create or refresh the order's bill after the order is saved. $in = bill fields from the order form
 * (type invoice|proforma|none, gstin, state, inter_state, discount, shipping, branding, paid, pay_mode) or null when not shown.
 * Old orders (before automatic bills) get a bill that does not take stock again. Returns the bill id or null.
 */
/**
 * Why an order's bill is no longer changed with the order: 'paid' (paid in full) or 'old' (older than the lock days in
 * Settings → Billing, 30 by default; 0 = never). null = it follows the order. The bill page can still change it by hand.
 */
function bill_lock_reason(?array $bill): ?string
{
    if (!$bill || $bill['status'] !== 'final') {
        return null;
    }
    if ((float)$bill['total'] > 0 && (float)$bill['paid'] >= (float)$bill['total'] - 0.005) {
        return 'paid';
    }
    $days = (int)setting('bill_lock_days', '30');
    return $days > 0 && $bill['bill_date'] < date('Y-m-d', strtotime("-$days days")) ? 'old' : null;
}

function order_bill_sync(int $orderId, ?array $in): ?int
{
    // A print-on-demand partner's order: its bill is priced from the partner's price list.
    require_once __DIR__ . '/partner_money.php';
    if (partner_order_of($orderId)) {
        return partner_bill_sync($orderId);
    }
    $o = get_order($orderId);
    if (!$o || $o['deleted_at']) {
        return null;
    }
    $bill = order_auto_bill($orderId);
    if ($bill && ($bill['status'] !== 'final' || $bill['converted_to'])) {
        return (int)$bill['id']; // cancelled or turned into an invoice: leave it alone
    }
    if (bill_lock_reason($bill)) {
        return (int)$bill['id']; // paid in full or old: the customer has it, it stays as it is
    }
    $type = $in['type'] ?? null;
    $old = $o['created_at'] < setting('auto_bill_since', '2000-01-01');
    if (!$bill) {
        if (q('SELECT id FROM bills WHERE order_id = ? LIMIT 1', [$orderId])->fetch()) {
            return null; // a bill was made by hand for this order
        }
        // Orders from before automatic bills only get one when someone picks a bill type on the order form.
        $type = $type ?? ($old ? 'none' : 'invoice');
        if ($type !== 'invoice') {
            return null;
        }
    }
    // GST % on print-only / DTF lines: typed on the order, else what this bill had, else Settings (18%)
    $pg = $bill && $bill['print_gst'] !== null ? (float)$bill['print_gst'] : null;
    if ($in !== null && array_key_exists('print_gst', $in)) {
        $raw = trim((string)$in['print_gst']);
        $pg = $raw === '' ? null : max(0, min(28, (float)str_replace(',', '.', $raw)));
    }
    $lines = bill_lines_from_order($orderId, $pg);
    if (!$lines) {
        return $bill ? (int)$bill['id'] : null;
    }
    $cust = $o['customer_id'] !== '' ? q('SELECT * FROM customers WHERE code = ?', [$o['customer_id']])->fetch() : null;
    $num = fn($v) => max(0, round((float)str_replace(',', '.', (string)$v), 2));
    $sellerState = setting('inv_state', 'Kerala');
    $head = [
        'order_id' => $orderId, 'auto' => 1, 'customer_code' => $o['customer_id'],
        'bill_name' => $o['customer_name'] !== '' ? $o['customer_name'] : $o['ship_name'],
        'bill_phone' => $o['ship_phone'], 'bill_address' => (string)$o['ship_address'], 'bill_pincode' => $o['ship_pincode'],
        'print_gst' => $pg,
    ];
    if ($bill) {
        $head += array_intersect_key($bill, array_flip(['bill_date', 'bill_gstin', 'bill_state', 'inter_state', 'branding', 'seller_name', 'seller_address',
            'seller_phone', 'seller_gstin', 'discount', 'shipping', 'notes', 'no_stock']));
    } else {
        $head += ['bill_date' => substr($o['created_at'], 0, 10), 'bill_gstin' => $cust['gstin'] ?? '', 'bill_state' => $sellerState, 'inter_state' => 0,
            'branding' => 'plain', 'discount' => 0, 'shipping' => 0, 'notes' => '',
            'no_stock' => $old ? 1 : 0];
    }
    if ($in !== null) {
        $state = trim((string)($in['state'] ?? '')) ?: $sellerState;
        $head = array_merge($head, [
            'bill_gstin' => strtoupper(mb_substr(trim((string)($in['gstin'] ?? '')), 0, 20)), 'bill_state' => mb_substr($state, 0, 60),
            'inter_state' => mb_strtolower($state) !== mb_strtolower($sellerState) ? 1 : 0,
            'discount' => $num($in['discount'] ?? 0), 'shipping' => $num($in['shipping'] ?? 0),
            'branding' => !empty($in['gst']) ? 'looma' : 'plain', // GST bill: our name, address & GSTIN
        ]);
        if ($head['bill_gstin'] !== '' && $o['customer_id'] !== '') {
            q("UPDATE customers SET gstin = ? WHERE code = ? AND gstin = ''", [$head['bill_gstin'], $o['customer_id']]);
        }
    }
    if ($head['branding'] === 'looma') {
        $head = array_merge($head, ['seller_name' => setting('inv_seller_name', setting('company_name', 'Looma Apparels')), 'seller_address' => setting('inv_seller_address', ''),
            'seller_phone' => setting('inv_seller_phone', ''), 'seller_gstin' => setting('inv_gstin', '')]);
    } elseif (!$bill || $bill['branding'] !== 'plain') {
        $head = array_merge($head, ['seller_name' => '', 'seller_address' => '', 'seller_phone' => '', 'seller_gstin' => '']);
    }
    $newType = $bill ? $bill['type'] : 'invoice';
    $paid = $in !== null ? $num($in['paid'] ?? 0) : 0;
    // Nothing on the bill changed: don't re-save it (keeps the stock history clean).
    $key = fn(array $l) => implode('|', [(int)($l['stock_id'] ?? 0), $l['description'], $l['hsn'], round((float)$l['qty'], 2), $l['unit'], round((float)$l['rate'], 2), round((float)$l['gst_rate'], 2)]);
    if ($bill && $paid <= 0 && array_map($key, bill_items((int)$bill['id'])) === array_map($key, $lines)
        && !array_filter(array_keys($head), fn($k) => (string)$head[$k] !== (string)$bill[$k] && !(is_numeric($head[$k]) && is_numeric($bill[$k]) && (float)$head[$k] == (float)$bill[$k]))) {
        return (int)$bill['id'];
    }
    $billId = save_bill($bill ? (int)$bill['id'] : null, $newType, $head, $lines);
    if ($paid > 0) {
        add_payment($billId, $paid, (string)($in['pay_mode'] ?? 'UPI'), today(), $bill ? 'Payment' : 'Advance');
    }
    return $billId;
}

/**
 * Make the production order for a bill that has none (one form does both). Lines from stock become T-shirt items
 * (printed when the bill also has printing, else plain); a bill with only printing becomes print-only / DTF roll items.
 * Shipping is never an item. Returns the new order id, or null when the bill has nothing to make.
 */
function order_from_bill(int $billId): ?int
{
    $b = get_bill($billId);
    if (!$b || $b['order_id']) {
        return $b['order_id'] ?? null;
    }
    $shirts = $services = [];
    foreach (bill_items($billId) as $l) {
        $st = $l['stock_id'] ? stock_get((int)$l['stock_id']) : null;
        if (is_shipping_text((string)$l['description'])) {
            continue;
        }
        if (($st && $st['track']) || (!$st && preg_match('/t-?shirt|oversi|regular fit|polo|hoodie|sleeve/i', (string)$l['description']))) {
            $shirts[] = [$l, $st];
        } else {
            $services[] = $l;
        }
    }
    if (!$shirts && !$services) {
        return null;
    }
    $code = trim((string)$b['customer_code']) ?: (trim((string)$b['bill_name']) ?: 'Shop sale');
    if ($saved = q('SELECT code FROM customers WHERE code = ?', [$code])->fetchColumn()) {
        $code = $saved;
    }
    $cust = q('SELECT * FROM customers WHERE code = ?', [$code])->fetch();
    $printing = implode(', ', array_map(fn($l) => $l['description'] . ' × ' . qty_fmt($l['qty']), $services));
    $created = now();
    $row = [
        'customer_id' => mb_substr($code, 0, 80), 'customer_name' => $cust ? (string)$cust['name'] : '',
        'order_ref' => $b['number'], 'ship_name' => (string)$b['bill_name'], 'ship_phone' => (string)$b['bill_phone'],
        'ship_address' => (string)$b['bill_address'], 'ship_pincode' => (string)$b['bill_pincode'],
        'notes' => trim(($shirts && $printing !== '' ? 'Printing: ' . $printing . "\n" : '') . (string)$b['notes']),
        'cust_seq' => next_cust_seq($code, substr($created, 0, 10)), 'due_date' => compute_due_date($created),
        'extra' => '{}', 'created_at' => $created, 'created_by' => current_user()['id'],
    ];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        q('INSERT INTO orders (' . implode(',', array_keys($row)) . ') VALUES (' . rtrim(str_repeat('?,', count($row)), ',') . ')', array_values($row));
        $orderId = (int)$pdo->lastInsertId();
        $sort = 0;
        $add = function (array $it) use ($orderId, &$sort) {
            $it += ['order_id' => $orderId, 'sort' => ++$sort, 'extra' => '{}', 'created_at' => now()];
            q('INSERT INTO order_items (' . implode(',', array_keys($it)) . ') VALUES (' . rtrim(str_repeat('?,', count($it)), ',') . ')', array_values($it));
        };
        foreach ($shirts as [$l, $st]) {
            $type = $services ? 'print' : 'plain';
            $add([
                'item_type' => $type, 'plain' => $type === 'plain' ? 1 : 0,
                'gsm' => $st ? $st['gsm'] : '', 'product' => $st ? ($st['product'] !== '' ? $st['product'] : $st['name']) : mb_substr((string)$l['description'], 0, 150),
                'color' => $st ? $st['color'] : '', 'size' => $st ? $st['size'] : '',
                'quantity' => max(1, (int)round((float)$l['qty'])), 'custom_print' => $type === 'print' ? mb_substr($printing, 0, 1000) : '',
            ]);
        }
        if (!$shirts) {
            foreach ($services as $l) {
                $roll = preg_match('/roll/i', (string)$l['description']) || in_array(strtolower((string)$l['unit']), ['m', 'meters', 'mtr'], true);
                $add($roll
                    ? ['item_type' => 'dtf_roll', 'plain' => 0, 'quantity' => 1, 'length_m' => max(0.01, (float)$l['qty']), 'custom_print' => mb_substr((string)$l['description'], 0, 1000)]
                    : ['item_type' => 'print_only', 'plain' => 0, 'quantity' => max(1, (int)round((float)$l['qty'])), 'custom_print' => mb_substr((string)$l['description'], 0, 1000)]);
            }
        }
        q('UPDATE bills SET order_id = ? WHERE id = ?', [$orderId, $billId]);
        log_change($orderId, 'created', null, order_no($orderId) . ' from bill ' . $b['number']);
        refresh_order_methods($orderId);
        remember_customer($orderId);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $orderId;
}

/** Amount in Indian words, e.g. 1250 → "One Thousand Two Hundred Fifty Rupees Only". */
function amount_in_words(float $amount): string
{
    $n = (int)round($amount);
    $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen',
        'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $two = fn(int $x) => $x < 20 ? $ones[$x] : trim($tens[intdiv($x, 10)] . ' ' . $ones[$x % 10]);
    $three = fn(int $x) => trim(($x >= 100 ? $ones[intdiv($x, 100)] . ' Hundred ' : '') . $two($x % 100));
    if ($n === 0) {
        return 'Zero Rupees Only';
    }
    $parts = [];
    foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand']] as [$div, $word]) {
        if ($n >= $div) {
            $parts[] = $three(intdiv($n, $div)) . ' ' . $word;
            $n %= $div;
        }
    }
    if ($n > 0) {
        $parts[] = $three($n);
    }
    return trim(implode(' ', $parts)) . ' Rupees Only';
}
