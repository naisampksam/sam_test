<?php
// Minimum stock per product, size (and colour), and planning a production from the fabric kg per colour:
// the pieces follow the same ratio as the minimum stock (production_plan.php).
declare(strict_types=1);

require_once __DIR__ . '/billing.php'; // piece_weights(), batch_stats()

/** Minimum stock of a product: ['' => [SIZE => n] (all colours), 'Black' => [SIZE => n] (only where a colour differs)]. */
function stock_mins(int $productId): array
{
    $out = [];
    foreach (q('SELECT color, size, qty FROM stock_min WHERE product_id = ?', [$productId])->fetchAll() as $r) {
        $out[$r['color']][strtoupper($r['size'])] = (int)$r['qty'];
    }
    return $out;
}

/** The minimum for one colour and size: the colour's own number, else the "all colours" number (0 = none). */
function min_for(array $mins, string $color, string $size): int
{
    $size = strtoupper($size);
    return $mins[$color][$size] ?? $mins[''][$size] ?? 0;
}

/** Save the minimums: $all = [size => n]; $byColor = [colour => [size => n|'']] ('' = same as all colours). */
function save_stock_mins(int $productId, array $all, array $byColor): void
{
    q('DELETE FROM stock_min WHERE product_id = ?', [$productId]);
    $ins = function (string $color, $size, $v) use ($productId) {
        if (trim((string)$v) === '' || trim((string)$size) === '') {
            return;
        }
        q('INSERT INTO stock_min (product_id, color, size, qty) VALUES (?, ?, ?, ?)', [$productId, $color, mb_substr(strtoupper(trim((string)$size)), 0, 40), max(0, (int)$v)]);
    };
    foreach ($all as $size => $v) {
        $ins('', $size, $v);
    }
    foreach ($byColor as $color => $sizes) {
        foreach ((array)$sizes as $size => $v) {
            if (trim((string)$v) !== '' && (int)$v !== (int)($all[$size] ?? -1)) { // only where it differs
                $ins(mb_substr((string)$color, 0, 80), $size, $v);
            }
        }
    }
}

/** A product with what it needs for planning: gsm label, sizes, colours, stock [colour lower][SIZE] => qty. */
function plan_product(int $productId): ?array
{
    $p = q('SELECT p.*, g.label AS gsm FROM products p JOIN gsm_options g ON g.id = p.gsm_id WHERE p.id = ?', [$productId])->fetch();
    if (!$p) {
        return null;
    }
    $p['size_list'] = array_values(array_filter(array_map(fn($s) => strtoupper(trim($s)), explode(',', (string)$p['sizes'])), 'strlen'));
    $p['colors'] = q('SELECT name, hex FROM product_colors WHERE product_id = ? AND active = 1 ORDER BY sort, id', [$productId])->fetchAll();
    $p['stock'] = [];
    foreach (q("SELECT color, size, qty FROM stock_items WHERE category = 'Blank T-shirt' AND active = 1 AND gsm = ? AND product = ?", [$p['gsm'], $p['name']])->fetchAll() as $it) {
        $p['stock'][strtolower($it['color'])][strtoupper($it['size'])] = ($p['stock'][strtolower($it['color'])][strtoupper($it['size'])] ?? 0) + (float)$it['qty'];
    }
    return $p;
}

/** Colours and sizes below their minimum: [['color', 'size', 'qty', 'min'], …]. */
function below_min(array $p, array $mins): array
{
    $out = [];
    foreach ($p['colors'] as $c) {
        foreach ($p['size_list'] as $sz) {
            $min = min_for($mins, $c['name'], $sz);
            $have = (float)($p['stock'][strtolower($c['name'])][$sz] ?? 0);
            if ($min > 0 && $have < $min) {
                $out[] = ['color' => $c['name'], 'size' => $sz, 'qty' => $have, 'min' => $min];
            }
        }
    }
    return $out;
}

/** Average fabric waste % of this product's production batches (Add stock → production batch); 15 when unknown. */
function plan_waste_pct(string $gsm, string $product): float
{
    $w = [];
    foreach (q('SELECT * FROM production_batches WHERE gsm = ? AND product = ? ORDER BY batch_date DESC LIMIT 10', [$gsm, $product])->fetchAll() as $b) {
        $st = batch_stats($b);
        if ($st['waste_pct'] !== null) {
            $w[] = $st['waste_pct'];
        }
    }
    return $w ? round(array_sum($w) / count($w), 1) : 15.0;
}

/**
 * How far each size is filled ("level" k): stock + new pieces = k × ratio for the sizes that are behind; a size already
 * above that keeps its stock and gets none. $cost = what one piece uses (1 = count pieces, or g of fabric).
 * Returns the exact (not yet whole) new pieces per size for a budget, found by halving.
 */
function plan_level_fill(float $budget, array $ratio, array $stock, array $cost): array
{
    $use = function (float $k) use ($ratio, $stock, $cost): float {
        $t = 0.0;
        foreach ($ratio as $sz => $r) {
            $t += max(0.0, $k * $r - (float)($stock[$sz] ?? 0)) * $cost[$sz];
        }
        return $t;
    };
    $lo = 0.0;
    $hi = 1.0;
    while ($use($hi) < $budget && $hi < 1e9) {
        $hi *= 2;
    }
    for ($i = 0; $i < 80; $i++) {
        $mid = ($lo + $hi) / 2;
        if ($use($mid) <= $budget) {
            $lo = $mid;
        } else {
            $hi = $mid;
        }
    }
    $exact = [];
    foreach ($ratio as $sz => $r) {
        $exact[$sz] = max(0.0, $lo * $r - (float)($stock[$sz] ?? 0));
    }
    return [$exact, $lo];
}

/**
 * Pieces per size from the fabric, each piece using $fabricG [SIZE => g of fabric]: the stock now plus these pieces
 * comes out in the ratio of $ratio [SIZE => minimum stock] (sizes low in stock get more). Whole pieces; fabric left over
 * goes to the sizes furthest behind. $stock [SIZE => pieces now] — empty = split by the ratio only. Returns [SIZE => pieces].
 */
function plan_pieces(float $kg, array $ratio, array $fabricG, array $stock = []): array
{
    $ratio = array_filter($ratio, fn($r) => $r > 0);
    foreach ($ratio as $sz => $r) {
        if (empty($fabricG[$sz])) {
            return [];
        }
    }
    if (!$ratio || $kg <= 0) {
        return [];
    }
    [$exact, $k] = plan_level_fill($kg * 1000, $ratio, $stock, $fabricG);
    $out = [];
    $left = $kg * 1000;
    foreach ($exact as $sz => $x) {
        $out[$sz] = (int)floor($x + 1e-9);
        $left -= $out[$sz] * $fabricG[$sz];
    }
    // how far a size is below its share (reads $out as it is now)
    $behind = function ($sz) use ($k, $ratio, $stock, &$out) { return $k * $ratio[$sz] - (float)($stock[$sz] ?? 0) - $out[$sz]; };
    while (true) {
        $best = null;
        foreach ($ratio as $sz => $r) {
            if ($fabricG[$sz] <= $left + 1e-9 && ($best === null || $behind($sz) > $behind($best))) {
                $best = $sz;
            }
        }
        if ($best === null) {
            break;
        }
        $out[$best]++;
        $left -= $fabricG[$best];
    }
    return $out;
}

/**
 * Simple way: total pieces (kg × pieces per kg) shared so that stock now + new pieces is in the ratio (sizes low in
 * stock get more; a size already above its share gets none). Whole pieces, largest remainder first. [SIZE => pieces]
 */
function plan_pieces_count(int $total, array $ratio, array $stock = []): array
{
    $ratio = array_filter($ratio, fn($r) => $r > 0);
    if (!$ratio || $total <= 0) {
        return [];
    }
    [$exact] = plan_level_fill((float)$total, $ratio, $stock, array_fill_keys(array_keys($ratio), 1.0));
    $out = [];
    $rest = [];
    foreach ($exact as $sz => $x) {
        $out[$sz] = (int)floor($x + 1e-9);
        $rest[$sz] = $x - $out[$sz];
    }
    arsort($rest);
    $keys = array_keys($rest);
    for ($i = 0, $n = $total - array_sum($out); $i < $n; $i++) {
        $out[$keys[$i % count($keys)]]++;
    }
    return $out;
}
