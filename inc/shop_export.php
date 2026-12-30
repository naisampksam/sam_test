<?php
// Partner products → Shopify: a products CSV in Shopify's own import format (Products → Import), so a partner who
// made their T-shirts here can put them in their Shopify store. One product per Looma product (same name — Shopify
// orders then match the product by name, no link needed), each colour × size a variant at the price the partner
// typed, the product pictures by a signed link Shopify can download (partner/pimg.php). The reverse of
// inc/shop_import.php; importing this file back into Looma finds the same T-shirt and colours.
require_once __DIR__ . '/partner_money.php'; // partners.php + partner_prices() (weight of a T-shirt)

/** Shopify's product CSV columns (a subset Shopify accepts; empty ones are left out). */
const SHOP_EXPORT_COLS = ['Handle', 'Title', 'Body (HTML)', 'Vendor', 'Type', 'Tags', 'Published', 'Option1 Name', 'Option1 Value',
    'Option2 Name', 'Option2 Value', 'Variant SKU', 'Variant Grams', 'Variant Inventory Policy', 'Variant Fulfillment Service',
    'Variant Price', 'Variant Requires Shipping', 'Variant Taxable', 'Image Src', 'Image Position', 'Image Alt Text', 'Variant Weight Unit', 'Status'];

/** Secret for picture links (made once, kept in Settings). */
function shop_img_key(): string
{
    $k = (string)setting('img_sign_key', '');
    if (strlen($k) < 32) {
        $k = bin2hex(random_bytes(32));
        set_setting('img_sign_key', $k);
    }
    return $k;
}

/** Signature for one product picture's public link. */
function shop_img_sig(string $file): string
{
    return substr(hash_hmac('sha256', 'pimg|' . $file, shop_img_key()), 0, 32);
}

/** Public link to a product picture that Shopify can download (only signed product pictures are served). */
function shop_img_url(string $file): string
{
    return absolute_url(base_url('partner/pimg.php?f=' . rawurlencode($file) . '&s=' . shop_img_sig($file)));
}

/** URL-friendly handle from the product name (Shopify's “handle”), unique per product id. */
function shop_handle(string $name, int $id): string
{
    $h = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name), '-'));
    return ($h !== '' ? substr($h, 0, 60) : 'tee') . '-' . $id;
}

/** A product's colours (several when the product has more than one) and the T-shirt's sizes from the catalog. */
function shop_export_variants(array $d): array
{
    $cols = array_values(array_filter(array_map('strval', (array)($d['extra']['colours'] ?? [])), 'strlen')) ?: ($d['color'] !== '' ? [$d['color']] : []);
    $sizes = [];
    foreach (catalog(true) as $g) {
        if ($g['gsm'] !== $d['gsm']) {
            continue;
        }
        foreach ($g['products'] as $pr) {
            if ($pr['name'] === $d['product']) {
                $sizes = $pr['sizes'];
                if (!$cols) {
                    $cols = array_slice(array_column($pr['colors'], 'name'), 0, 1);
                }
            }
        }
    }
    return [$cols, $sizes];
}

/**
 * Rows of the Shopify CSV for the chosen products. $prices = [design id => selling price ₹].
 * Returns [rows (arrays keyed by SHOP_EXPORT_COLS), products skipped with why].
 */
function shop_export_rows(array $p, array $designs, array $prices): array
{
    $rows = [];
    $skipped = [];
    $vendor = trim((string)($p['slip_brand'] ?? '')) ?: (string)$p['name'];
    $grams = (int)(partner_prices($p)['bulk_grams'] ?? 300) ?: 300;
    foreach ($designs as $d) {
        $price = $prices[(int)$d['id']] ?? null;
        if ($price === null || $price <= 0) {
            $skipped[] = $d['name'] . ' (no price)';
            continue;
        }
        [$cols, $sizes] = shop_export_variants($d);
        if (!$cols || !$sizes || $d['product'] === '') {
            $skipped[] = $d['name'] . ' (no T-shirt / colour yet)';
            continue;
        }
        $handle = shop_handle($d['name'], (int)$d['id']);
        $imgs = array_values($d['images']);
        $first = true;
        $i = 0;
        foreach ($cols as $c) {
            foreach ($sizes as $s) {
                $r = array_fill_keys(SHOP_EXPORT_COLS, '');
                $r['Handle'] = $handle;
                if ($first) {
                    $r['Title'] = $d['name'];
                    $r['Body (HTML)'] = '<p>' . htmlspecialchars($d['product'] . ' · ' . $d['gsm'], ENT_QUOTES) . '</p>';
                    $r['Vendor'] = $vendor;
                    $r['Type'] = 'T-Shirt';
                    $r['Tags'] = implode(', ', array_filter([$d['product'], $d['gsm'], 'Looma']));
                    $r['Published'] = 'TRUE';
                    $r['Status'] = 'active';
                    $r['Option1 Name'] = 'Color';
                    $r['Option2 Name'] = 'Size';
                }
                $r['Option1 Value'] = $c;
                $r['Option2 Value'] = $s;
                $r['Variant SKU'] = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', (string)$p['code'])) . '-' . (int)$d['id'] . '-' . strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', $c)) . '-' . strtoupper($s);
                $r['Variant Grams'] = (string)$grams;
                $r['Variant Weight Unit'] = 'g';
                $r['Variant Inventory Policy'] = 'continue'; // made to order: never “sold out”
                $r['Variant Fulfillment Service'] = 'manual';
                $r['Variant Price'] = number_format((float)$price, 2, '.', '');
                $r['Variant Requires Shipping'] = 'TRUE';
                $r['Variant Taxable'] = 'TRUE';
                if (isset($imgs[$i])) {
                    $r['Image Src'] = shop_img_url($imgs[$i]);
                    $r['Image Position'] = (string)($i + 1);
                    $r['Image Alt Text'] = $d['name'];
                }
                $rows[] = $r;
                $first = false;
                $i++;
            }
        }
        for (; $i < count($imgs); $i++) { // more pictures than variants: picture-only rows
            $r = array_fill_keys(SHOP_EXPORT_COLS, '');
            $r['Handle'] = $handle;
            $r['Image Src'] = shop_img_url($imgs[$i]);
            $r['Image Position'] = (string)($i + 1);
            $r['Image Alt Text'] = $d['name'];
            $rows[] = $r;
        }
    }
    return [$rows, $skipped];
}

/** The CSV text (UTF-8, Excel-safe), Shopify's header first. */
function shop_export_csv(array $rows): string
{
    $fh = fopen('php://temp', 'w+');
    fputcsv($fh, SHOP_EXPORT_COLS, ',', '"', '');
    foreach ($rows as $r) {
        fputcsv($fh, array_map(fn($k) => $r[$k] ?? '', SHOP_EXPORT_COLS), ',', '"', '');
    }
    rewind($fh);
    return (string)stream_get_contents($fh);
}
