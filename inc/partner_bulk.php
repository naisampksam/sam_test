<?php
// Partner bulk orders from an Excel / CSV sheet: rows (read in the browser) → orders, checked like the New order form.
require_once __DIR__ . '/partners.php';
require_once __DIR__ . '/partner_money.php';

const PARTNER_BULK_COLS = ['Order no', 'Customer name', 'Phone', 'Address', 'Pincode', 'Product', 'Colour', 'Size', 'Qty', 'Front print', 'Back print', 'Sleeve', 'Sleeve print', 'Payment', 'COD amount', 'Notes'];
const PARTNER_BULK_MAX = 500;

/** Which field a sheet heading is (case and spaces don't matter), or ''. */
function partner_bulk_field(string $head): string
{
    $h = strtolower(trim(preg_replace('/[^a-z0-9₹]+/i', ' ', $head)));
    if ($h === '') {
        return '';
    }
    $is = fn(string $re) => (bool)preg_match($re, $h);
    return match (true) {
        $is('/\bcod\b.*\b(amount|amt|collect|value|rs)\b|\b(collect|cod amount)\b|₹/') => 'cod',
        $is('/^(payment|pay|payment type|payment mode|mode|cod|prepaid|cod prepaid)$/') || $is('/\bpayment\b/') => 'payment',
        $is('/\bsleeve\b.*\b(print|size|how|method)\b/') => 'ssz',
        $is('/\bsleeve\b/') => 'sd',
        $is('/\bfront\b/') => 'pf',
        $is('/\bback\b/') => 'pb',
        $is('/\b(alt|alternate|second|other)\b.*\b(phone|mobile)|\b(phone|mobile) ?2\b/') => 'phone2',
        $is('/\b(order|ref)\b.*\b(no|id|number|ref)\b|^(order|ref|#|sl no)$/') => 'order',
        $is('/\b(phone|mobile|contact)\b/') => 'phone',
        $is('/\bpin ?code\b|\bpin\b|\bzip\b|\bpostal\b/') => 'pincode',
        $is('/\blandmark\b/') => 'landmark',
        $is('/\baddress\b/') => 'address',
        $is('/\bemail\b/') => 'email',
        $is('/\b(product|design|item)\b/') => 'product',
        $is('/\b(customer|name|ship to)\b/') => 'name',
        $is('/\b(colou?r)\b/') => 'color',
        $is('/\bsize\b/') => 'size',
        $is('/\b(qty|quantity|pcs|nos|count)\b/') => 'qty',
        $is('/\b(note|notes|remark|remarks)\b/') => 'notes',
        default => '',
    };
}

/**
 * Sheet rows (first row = headings) → orders. Rows with the same Order no. are one order (customer from its first row);
 * a row without one is its own order. Returns [orders, sheet-level errors]; each order:
 * ['key', 'rows' (sheet row numbers), 'in' (form input for partner_order_clean / _save), 'errors', 'items', 'total', 'name', 'pcs'].
 */
function partner_bulk_orders(array $p, array $sheet): array
{
    $sheet = array_values(array_filter($sheet, fn($r) => is_array($r) && implode('', array_map(fn($c) => trim((string)$c), $r)) !== ''));
    if (count($sheet) < 2) {
        return [[], ['The sheet is empty — fill one row for each T-shirt line under the headings.']];
    }
    $map = [];
    foreach (array_values($sheet[0]) as $i => $head) {
        $f = partner_bulk_field((string)$head);
        if ($f !== '' && !in_array($f, $map, true)) {
            $map[$i] = $f;
        }
    }
    $missing = array_diff(['name', 'phone', 'address', 'pincode', 'product', 'size', 'qty', 'pf', 'pb'], $map);
    if ($missing) {
        $names = ['name' => 'Customer name', 'phone' => 'Phone', 'address' => 'Address', 'pincode' => 'Pincode', 'product' => 'Product', 'size' => 'Size', 'qty' => 'Qty',
            'pf' => 'Front print', 'pb' => 'Back print'];
        return [[], ['Columns not found: ' . implode(', ', array_map(fn($k) => $names[$k], $missing)) . '. Use the sample sheet’s headings.']];
    }
    if (count($sheet) - 1 > PARTNER_BULK_MAX) {
        return [[], ['At most ' . PARTNER_BULK_MAX . ' rows in one sheet — split it in two.']];
    }
    $designs = partner_designs($p);
    $cat = [];
    foreach (catalog(true) as $g) {
        foreach ($g['products'] as $pr) {
            $cat[$g['gsm'] . '|' . $pr['name']] = $pr;
        }
    }
    $groups = [];
    foreach (array_slice($sheet, 1) as $ri => $raw) {
        $r = [];
        foreach ($map as $i => $f) {
            $r[$f] = trim(preg_replace('/\s+/u', ' ', (string)($raw[$i] ?? '')));
        }
        $rowNo = $ri + 2;
        $key = ($r['order'] ?? '') !== '' ? 'o:' . mb_strtolower($r['order']) : 'r:' . $rowNo;
        if (!isset($groups[$key])) {
            $cod = str_contains(mb_strtolower($r['payment'] ?? ''), 'cod') || str_contains(mb_strtolower($r['payment'] ?? ''), 'cash')
                || (($r['payment'] ?? '') === '' && (float)str_replace([',', '₹', ' '], '', $r['cod'] ?? '') > 0);
            $groups[$key] = ['key' => $r['order'] ?? '', 'rows' => [], 'rowErr' => [], 'items' => [], 'in' => [
                'ship_name' => $r['name'], 'ship_phone' => $r['phone'], 'ship_phone2' => $r['phone2'] ?? '', 'ship_address' => $r['address'],
                'landmark' => $r['landmark'] ?? '', 'ship_pincode' => preg_replace('/\D/', '', $r['pincode']), 'ship_email' => $r['email'] ?? '',
                'payment_type' => $cod ? 'cod' : 'prepaid', 'cod_amount' => $r['cod'] ?? '', 'notes' => $r['notes'] ?? '']];
        }
        $g = &$groups[$key];
        $g['rows'][] = $rowNo;
        // product: same name, else the only one whose name contains it
        $want = mb_strtolower($r['product']);
        $hit = array_values(array_filter($designs, fn($d) => mb_strtolower($d['name']) === $want));
        if (!$hit && $want !== '') {
            $hit = array_values(array_filter($designs, fn($d) => str_contains(mb_strtolower($d['name']), $want)));
        }
        if (count($hit) !== 1) {
            $g['rowErr'][] = 'Row ' . $rowNo . ': ' . ($r['product'] === '' ? 'Product is empty.' : (count($hit) ? 'more than one product matches “' . $r['product'] . '” — type the full name.' : 'no product called “' . $r['product'] . '”. Create it in Products first.'));
            unset($g);
            continue;
        }
        $d = $hit[0];
        $pr = $cat[$d['gsm'] . '|' . $d['product']] ?? null;
        if ($d['product'] === '' || !$pr) {
            $g['rowErr'][] = 'Row ' . $rowNo . ': “' . $d['name'] . '” has no T-shirt type yet — wait till Looma checks it, or set it in Products.';
            unset($g);
            continue;
        }
        $color = ($r['color'] ?? '') !== '' ? $r['color'] : (string)$d['color'];
        foreach (array_column($pr['colors'], 'name') as $cn) {
            if (mb_strtolower($cn) === mb_strtolower($color)) {
                $color = $cn;
            }
        }
        $size = strtoupper(str_replace(' ', '', $r['size']));
        foreach ($pr['sizes'] as $sz) {
            if (strtoupper($sz) === $size) {
                $size = $sz;
            }
        }
        $g['items'][] = ['design_id' => (int)$d['id'], 'gsm' => $d['gsm'], 'product' => $d['product'], 'color' => $color, 'size' => $size,
            'qty' => (int)preg_replace('/\D/', '', $r['qty']), 'src' => 'new', 'line_label' => 'Row ' . $rowNo] + partner_bulk_prints($r);
        unset($g);
    }
    $out = [];
    foreach ($groups as $g) {
        $g['in']['items'] = $g['items'];
        [$d, $errs] = partner_order_clean($p, $g['in']);
        if ($g['rowErr']) { // the product row's own message says it better
            $errs = array_filter($errs, fn($x) => $x !== 'Add at least one T-shirt.');
        }
        $errs = array_merge($g['rowErr'], $errs);
        $total = 0.0;
        if ($d && !$errs) {
            [, $qq] = partner_quote($p, $d['items'], $d['payment_type'], partner_dest($d));
            $total = (float)$qq['total'];
        }
        $out[] = ['key' => $g['key'], 'rows' => $g['rows'], 'in' => $g['in'], 'errors' => array_values(array_unique($errs)), 'total' => $total,
            'name' => $g['in']['ship_name'], 'pcs' => array_sum(array_column($g['items'], 'qty'))];
    }
    return [$out, []];
}

/** Send the good orders of a sheet. Returns [sent refs, [order key/row => errors] for those that failed on sending, how many were left out (red when checked)]. */
function partner_bulk_send(array $pu, array $sheet): array
{
    [$orders, $errs] = partner_bulk_orders($pu['partner'], $sheet);
    if ($errs) {
        return [[], ['Sheet' => $errs], 0];
    }
    $sent = [];
    $failed = [];
    $skipped = 0;
    foreach ($orders as $o) {
        $label = $o['key'] !== '' ? 'Order ' . $o['key'] : 'Row ' . $o['rows'][0];
        if ($o['errors']) {
            $skipped++;
            continue;
        }
        $in = $o['in'] + ['notes' => ''];
        [$id, $e] = partner_order_save($pu, null, $in);
        if ($e) {
            $failed[$label] = $e;
        } else {
            $sent[] = (string)q('SELECT ref FROM partner_orders WHERE id = ?', [$id])->fetchColumn();
        }
    }
    return [$sent, $failed, $skipped];
}

/** Print choices from a sheet row: Front / Back print (size or “No print”), Sleeve (left / right / both), Sleeve print (size or embroidery). */
function partner_bulk_prints(array $r): array
{
    $size = function (string $v): string {
        $v = strtolower(trim($v));
        if (in_array($v, ['no print', 'none', 'no', '-', 'nil', 'plain', 'nothing'], true)) {
            return 'none';
        }
        if (in_array($v, ['pocket', 'pocket size', 'logo', 'pocket / logo'], true)) {
            $v = 'logo';
        }
        foreach (partner_print_size_options() as $o) {
            if (strtolower($o) === $v || str_starts_with($v, strtolower($o) . ' ')) {
                return $o;
            }
        }
        return '';
    };
    $out = ['pf' => $size((string)($r['pf'] ?? '')), 'pb' => $size((string)($r['pb'] ?? ''))];
    $sd = strtolower(trim((string)($r['sd'] ?? '')));
    $out['sd'] = match (true) { in_array($sd, ['left', 'l', 'left sleeve'], true) => 'L', in_array($sd, ['right', 'r', 'right sleeve'], true) => 'R',
        in_array($sd, ['both', 'b', 'both sleeves', 'left and right', 'left & right'], true) => 'B', default => '' };
    $how = strtolower(trim((string)($r['ssz'] ?? '')));
    $out['sm'] = $out['sd'] === '' ? '' : 'dtf'; // sleeve prints are DTF (embroidery products are made by Looma)
    $out['ssz'] = $out['sm'] === 'dtf' ? $size($how) : '';
    if ($out['ssz'] === 'none') {
        $out['ssz'] = '';
    }
    return $out;
}

/** The sample sheet (CSV) with the partner's first product filled in. */
function partner_bulk_sample(array $p): string
{
    $d = partner_designs($p)[0] ?? null;
    $prod = $d['name'] ?? 'Your product name';
    $col = $d['color'] ?? 'Black';
    $rows = [PARTNER_BULK_COLS,
        ['1', 'Arun Kumar', '9876543210', '12 MG Road, Kochi', '682016', $prod, $col, 'M', '1', 'A4', 'No print', '', '', 'Prepaid', '', ''],
        ['1', '', '', '', '', $prod, $col, 'L', '2', 'A4', 'A3', 'Left', 'Pocket', '', '', 'Same order as the row above'],
        ['2', 'Divya S', '9812345678', 'TC 4/120, Pattom, Thiruvananthapuram', '695004', $prod, $col, 'S', '1', 'No print', 'No print', '', '', 'COD', '799', 'Plain T-shirt']];
    $f = fopen('php://temp', 'w+');
    fwrite($f, "\xEF\xBB\xBF");
    foreach ($rows as $r) {
        fputcsv($f, $r, ',', '"', '');
    }
    rewind($f);
    return (string)stream_get_contents($f);
}
