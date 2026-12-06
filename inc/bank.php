<?php
// Bank check: credits from the bank statements (read in the browser — PDF, password PDF, Excel, CSV — see
// assets/bank.js) are saved here and matched to what should have come in:
//   orders  — an order's bill (not COD, not a partner order): the bill total or a payment typed on it,
//   partner — a partner's wallet recharge / payment (partner_ledger), matched on its own.
// Rules: the bank drops the paise (₹542.20 comes in as ₹542), so amounts within ₹1 match. The money usually comes in
// on the day the order was made or the day after (order the same day or the day before the credit).
//   ✓ auto   one clear match (amount + date)              → counted as “in the bank”
//   ? doubt  a likely match, but two candidates or the date a little off → a person checks
//   ✓ done   checked / matched by a person                 → counted as “in the bank”
//   open     nothing found · ignored  not an order payment (e.g. other income)
require_once __DIR__ . '/billing.php';

const BANK_STATUS = ['auto' => '✓ Matched', 'done' => '✓ Checked', 'doubt' => '? Doubt', 'open' => '✗ Not matched', 'ignored' => 'Not an order'];
const BANK_MATCHED = ['auto', 'done'];

/** Accounts seen so far (for the upload form and the filter). */
function bank_accounts(): array
{
    return q("SELECT DISTINCT account FROM bank_txns WHERE account <> '' ORDER BY account")->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Save the credits read from one statement. $rows = [{date: Y-m-d, time, particulars, ref, amount, balance}] (credits
 * only). Rows already saved (same account, date, amount, reference, time) are skipped, so overlapping weeks are fine.
 * Returns [added, skipped, error].
 */
function bank_import(string $account, string $fileName, array $rows): array
{
    $account = mb_substr(trim($account), 0, 60);
    if ($account === '') {
        return [0, 0, 'Choose or type the bank account.'];
    }
    $clean = [];
    foreach ($rows as $r) {
        $d = (string)($r['date'] ?? '');
        $amt = round((float)($r['amount'] ?? 0), 2);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || $amt <= 0 || $amt > 100000000) {
            continue;
        }
        $part = mb_substr(trim(preg_replace('/\s+/', ' ', (string)($r['particulars'] ?? ''))), 0, 500);
        $ref = mb_substr(trim((string)($r['ref'] ?? '')), 0, 60);
        if ($ref === '' && preg_match('/\b(\d{9,16})\b/', $part, $m)) {
            $ref = $m[1]; // UTR / IMPS / UPI reference in the bank's text
        }
        $clean[] = ['date' => $d, 'time' => mb_substr(trim((string)($r['time'] ?? '')), 0, 12), 'particulars' => $part, 'ref' => $ref, 'amount' => $amt,
            'balance' => isset($r['balance']) && is_numeric($r['balance']) ? round((float)$r['balance'], 2) : null];
    }
    if (!$clean) {
        return [0, 0, 'No money-in (credit) lines were found in this file.'];
    }
    $dates = array_column($clean, 'date');
    q('INSERT INTO bank_imports (account, file_name, date_from, date_to, credits, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$account, mb_substr($fileName, 0, 200), min($dates), max($dates), count($clean), current_user()['id'] ?? null, now()]);
    $imp = (int)db()->lastInsertId();
    $added = 0;
    foreach ($clean as $r) {
        $st = q('INSERT IGNORE INTO bank_txns (account, txn_date, txn_time, particulars, ref, amount, balance, import_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$account, $r['date'], $r['time'], $r['particulars'], $r['ref'], $r['amount'], $r['balance'], $imp, now()]);
        $added += $st->rowCount();
    }
    q('UPDATE bank_imports SET added = ? WHERE id = ?', [$added, $imp]);
    bank_match_all();
    return [$added, count($clean) - $added, null];
}

/** Days between two dates (b − a). */
function bank_days(string $a, string $b): int
{
    return (int)round((strtotime($b) - strtotime($a)) / 86400);
}

/**
 * What an order credit could be: orders that are not COD and not from a partner, with their bill total and any
 * payments typed on the bill (not cash). [[order_id, bill_id, amount, date, label]] around the given dates.
 */
function bank_order_candidates(string $from, string $to): array
{
    $out = [];
    $rows = q("SELECT o.id, DATE(o.created_at) d, o.customer_name, o.ship_name, b.id bill_id, b.total
        FROM orders o JOIN bills b ON b.order_id = o.id AND b.status = 'final' AND b.converted_to IS NULL
        WHERE o.deleted_at IS NULL AND IFNULL(o.payment_type, '') <> 'cod' AND DATE(o.created_at) BETWEEN ? AND ?
          AND NOT EXISTS (SELECT 1 FROM partner_orders po WHERE po.order_id = o.id)", [$from, $to])->fetchAll();
    foreach ($rows as $r) {
        $name = trim((string)($r['customer_name'] ?: $r['ship_name']));
        $out[] = ['order_id' => (int)$r['id'], 'bill_id' => (int)$r['bill_id'], 'amount' => (float)$r['total'], 'date' => $r['d'], 'name' => $name, 'what' => 'bill'];
    }
    $pays = q("SELECT p.amount, p.paid_on, b.id bill_id, b.order_id, o.customer_name, o.ship_name
        FROM bill_payments p JOIN bills b ON b.id = p.bill_id JOIN orders o ON o.id = b.order_id
        WHERE p.mode NOT IN ('Cash', 'COD') AND p.paid_on BETWEEN ? AND ? AND o.deleted_at IS NULL", [$from, $to])->fetchAll();
    foreach ($pays as $r) {
        $out[] = ['order_id' => (int)$r['order_id'], 'bill_id' => (int)$r['bill_id'], 'amount' => (float)$r['amount'], 'date' => $r['paid_on'],
            'name' => trim((string)($r['customer_name'] ?: $r['ship_name'])), 'what' => 'payment'];
    }
    return $out;
}

/** Partner payments (wallet recharges) around the given dates: [[ledger_id, partner name, amount, date]]. */
function bank_partner_candidates(string $from, string $to): array
{
    return array_map(fn($r) => ['ledger_id' => (int)$r['id'], 'amount' => (float)$r['amount'], 'date' => $r['d'], 'name' => $r['name'], 'status' => $r['status']],
        q("SELECT l.id, l.amount, DATE(l.created_at) d, l.status, p.name FROM partner_ledger l JOIN partners p ON p.id = l.partner_id
           WHERE l.kind = 'payment' AND l.status <> 'rejected' AND DATE(l.created_at) BETWEEN ? AND ?", [$from, $to])->fetchAll());
}

/** True when a word of the name (4+ letters) is in the bank's text: “OUTFITCREW LLP” ↔ “Outfitcrew”. */
function bank_name_hit(string $name, string $text): bool
{
    $t = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', $text));
    foreach (preg_split('/[^A-Za-z0-9]+/', strtoupper($name)) as $w) {
        if (strlen($w) >= 4 && !in_array($w, ['LOOMA', 'APPARELS', 'PRIVATE', 'LIMITED', 'CLOTHING', 'STORE'], true) && str_contains($t, $w)) {
            return true;
        }
    }
    return false;
}

/** Amounts match when within ₹1 (the bank drops paise: 542.20 → 542). */
function bank_amount_ok(float $bank, float $want): bool
{
    return abs($bank - $want) < 1.0;
}

/**
 * Match every credit not checked by a person yet (open / doubt / auto). Partner payments first (their name is often in
 * the bank text), then orders. Each order / payment is used once; a person's choice is never changed.
 */
function bank_match_all(): void
{
    $txns = q("SELECT * FROM bank_txns WHERE status IN ('open', 'doubt', 'auto') AND matched_by IS NULL ORDER BY txn_date, id")->fetchAll();
    if (!$txns) {
        return;
    }
    $from = date('Y-m-d', strtotime(min(array_column($txns, 'txn_date')) . ' -7 days'));
    $to = date('Y-m-d', strtotime(max(array_column($txns, 'txn_date')) . ' +3 days'));
    // already used by a person's match (or a match outside this run)
    $usedOrders = array_flip(array_map('intval', q("SELECT order_id FROM bank_txns WHERE order_id IS NOT NULL AND matched_by IS NOT NULL AND status IN ('done', 'doubt')")->fetchAll(PDO::FETCH_COLUMN)));
    $usedLedger = array_flip(array_map('intval', q("SELECT ledger_id FROM bank_txns WHERE ledger_id IS NOT NULL AND matched_by IS NOT NULL AND status IN ('done', 'doubt')")->fetchAll(PDO::FETCH_COLUMN)));
    $orders = bank_order_candidates($from, $to);
    $partners = bank_partner_candidates($from, $to);
    foreach ($txns as $t) {
        $amt = (float)$t['amount'];
        $set = ['status' => 'open', 'kind' => '', 'order_id' => null, 'bill_id' => null, 'ledger_id' => null, 'note' => ''];
        // partner recharge: amount + (name in the text, or the right day)
        $pc = [];
        foreach ($partners as $c) {
            if (isset($usedLedger[$c['ledger_id']]) || !bank_amount_ok($amt, $c['amount'])) {
                continue;
            }
            $d = bank_days($c['date'], $t['txn_date']); // payment noted d days before the credit (screenshot sent after paying: d ≤ 0)
            $hit = bank_name_hit($c['name'], $t['particulars']);
            if ($d >= -3 && $d <= 3) {
                $pc[] = $c + ['score' => ($hit ? 2 : 0) + (abs($d) <= 1 ? 1 : 0), 'd' => $d, 'hit' => $hit];
            }
        }
        usort($pc, fn($a, $b) => $b['score'] <=> $a['score'] ?: abs($a['d']) <=> abs($b['d']));
        if ($pc && $pc[0]['score'] >= 2 && (count($pc) === 1 || $pc[1]['score'] < $pc[0]['score'])) {
            $c = $pc[0];
            $set = ['status' => 'auto', 'kind' => 'partner', 'ledger_id' => $c['ledger_id'], 'order_id' => null, 'bill_id' => null, 'note' => $c['name'] . ($c['hit'] ? ' (name in the bank text)' : '')];
            $usedLedger[$c['ledger_id']] = 1;
        } else {
            // order: amount + order made the same day or the day before the credit
            $oc = [];
            foreach ($orders as $c) {
                if (isset($usedOrders[$c['order_id']]) || !bank_amount_ok($amt, $c['amount'])) {
                    continue;
                }
                $d = bank_days($c['date'], $t['txn_date']);
                if ($d >= -1 && $d <= 4) {
                    $oc[$c['order_id']] = ($oc[$c['order_id']] ?? null) && abs($oc[$c['order_id']]['d']) <= abs($d) ? $oc[$c['order_id']] : $c + ['d' => $d, 'good' => $d === 0 || $d === 1];
                }
            }
            $oc = array_values($oc);
            $good = array_values(array_filter($oc, fn($c) => $c['good']));
            usort($oc, fn($a, $b) => $b['good'] <=> $a['good'] ?: abs($a['d']) <=> abs($b['d']));
            if (count($good) === 1) {
                $c = $good[0];
                $set = ['status' => 'auto', 'kind' => 'order', 'order_id' => $c['order_id'], 'bill_id' => $c['bill_id'], 'ledger_id' => null, 'note' => ''];
                $usedOrders[$c['order_id']] = 1;
            } elseif ($oc) {
                $c = $oc[0];
                $why = count($good) > 1 ? count($good) . ' orders with this amount that day — check which' : 'order date ' . ($c['d'] < 0 ? 'after' : $c['d'] . ' days before') . ' the credit';
                $set = ['status' => 'doubt', 'kind' => 'order', 'order_id' => $c['order_id'], 'bill_id' => $c['bill_id'], 'ledger_id' => null, 'note' => $why];
            } elseif ($pc) {
                $c = $pc[0];
                $set = ['status' => 'doubt', 'kind' => 'partner', 'ledger_id' => $c['ledger_id'], 'order_id' => null, 'bill_id' => null, 'note' => $c['name'] . ' — same amount, check'];
            }
        }
        q('UPDATE bank_txns SET status = ?, kind = ?, order_id = ?, bill_id = ?, ledger_id = ?, note = ?, matched_at = ? WHERE id = ?',
            [$set['status'], $set['kind'], $set['order_id'], $set['bill_id'], $set['ledger_id'], mb_substr($set['note'], 0, 255), $set['status'] === 'open' ? null : now(), $t['id']]);
    }
}

/** A person's decision on one credit: ok (doubt → checked), order (match to an order no.), partner, ignore, reset. */
function bank_decide(int $id, string $what, string $value = ''): ?string
{
    $t = q('SELECT * FROM bank_txns WHERE id = ?', [$id])->fetch();
    if (!$t) {
        return 'Bank line not found.';
    }
    $me = (int)(current_user()['id'] ?? 0) ?: null;
    switch ($what) {
        case 'ok':
            if (!$t['order_id'] && !$t['ledger_id']) {
                return 'Choose the order first.';
            }
            q("UPDATE bank_txns SET status = 'done', matched_by = ?, matched_at = ? WHERE id = ?", [$me, now(), $id]);
            return null;
        case 'order':
            $oid = order_id_from_text($value);
            if (!$oid || !get_order($oid)) {
                return 'Order “' . $value . '” not found.';
            }
            $bill = order_auto_bill($oid);
            q("UPDATE bank_txns SET status = 'done', kind = 'order', order_id = ?, bill_id = ?, ledger_id = NULL, note = ?, matched_by = ?, matched_at = ? WHERE id = ?",
                [$oid, $bill['id'] ?? null, 'matched by hand', $me, now(), $id]);
            bank_match_all(); // what that order was matched to before is looked at again
            return null;
        case 'partner':
            $l = q("SELECT l.id, p.name FROM partner_ledger l JOIN partners p ON p.id = l.partner_id WHERE l.id = ? AND l.kind = 'payment'", [(int)$value])->fetch();
            if (!$l) {
                return 'Partner payment not found.';
            }
            q("UPDATE bank_txns SET status = 'done', kind = 'partner', ledger_id = ?, order_id = NULL, bill_id = NULL, note = ?, matched_by = ?, matched_at = ? WHERE id = ?",
                [$l['id'], $l['name'], $me, now(), $id]);
            bank_match_all();
            return null;
        case 'ignore':
            q("UPDATE bank_txns SET status = 'ignored', kind = '', order_id = NULL, bill_id = NULL, ledger_id = NULL, note = ?, matched_by = ?, matched_at = ? WHERE id = ?",
                [mb_substr(trim($value) ?: 'not an order payment', 0, 255), $me, now(), $id]);
            bank_match_all();
            return null;
        case 'reset':
            q("UPDATE bank_txns SET status = 'open', kind = '', order_id = NULL, bill_id = NULL, ledger_id = NULL, note = '', matched_by = NULL, matched_at = NULL WHERE id = ?", [$id]);
            bank_match_all();
            return null;
    }
    return 'Unknown action.';
}

/** “LA00081”, “81”, “#81” → order id. */
function order_id_from_text(string $s): int
{
    $s = trim($s);
    if (preg_match('/^\d+$/', $s)) {
        return (int)$s;
    }
    return preg_match('/(\d+)\s*$/', $s, $m) ? (int)$m[1] : 0;
}

/** Orders that should have money in the bank (not COD, not partner) in a period, with what was found: [[order, bill total, txn|null]]. */
function bank_orders_check(string $from, string $to): array
{
    $rows = q("SELECT o.id, o.created_at, o.customer_name, o.ship_name, o.payment_type, b.id bill_id, b.number, b.total, b.paid
        FROM orders o JOIN bills b ON b.order_id = o.id AND b.status = 'final' AND b.converted_to IS NULL
        WHERE o.deleted_at IS NULL AND IFNULL(o.payment_type, '') <> 'cod' AND DATE(o.created_at) BETWEEN ? AND ?
          AND NOT EXISTS (SELECT 1 FROM partner_orders po WHERE po.order_id = o.id)
        ORDER BY o.created_at DESC, o.id DESC", [$from, $to])->fetchAll();
    $tx = [];
    if ($rows) {
        foreach (q('SELECT * FROM bank_txns WHERE order_id IN (' . implode(',', array_map(fn($r) => (int)$r['id'], $rows)) . ") AND status IN ('auto', 'done', 'doubt') ORDER BY id")->fetchAll() as $t) {
            $tx[(int)$t['order_id']][] = $t;
        }
    }
    return array_map(fn($r) => $r + ['txns' => $tx[(int)$r['id']] ?? []], $rows);
}

/** Orders near a credit for the “Choose order” list: same amount (±₹1) within a week first, then the nearest amounts. */
function bank_suggest_orders(array $t, int $limit = 8): array
{
    $from = date('Y-m-d', strtotime($t['txn_date'] . ' -10 days'));
    $to = date('Y-m-d', strtotime($t['txn_date'] . ' +3 days'));
    $c = bank_order_candidates($from, $to);
    usort($c, fn($a, $b) => (abs($a['amount'] - $t['amount']) < 1 ? 0 : 1) <=> (abs($b['amount'] - $t['amount']) < 1 ? 0 : 1)
        ?: abs($a['amount'] - $t['amount']) <=> abs($b['amount'] - $t['amount']) ?: abs(bank_days($a['date'], $t['txn_date'])) <=> abs(bank_days($b['date'], $t['txn_date'])));
    $seen = [];
    $out = [];
    foreach ($c as $x) {
        if (isset($seen[$x['order_id']])) {
            continue;
        }
        $seen[$x['order_id']] = 1;
        $out[] = $x;
        if (count($out) >= $limit) {
            break;
        }
    }
    return $out;
}
