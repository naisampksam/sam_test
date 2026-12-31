<?php
// Bank check: credits from the bank statements (read in the browser — PDF, password PDF, Excel, CSV — see
// assets/bank.js) are saved here and matched to what should have come in. The team works from the BILLS: each bill
// shows the bank line that paid it, or the likely lines to tick, or “paid another way” (cash, another account).
//   bills   — a final bill (not of a COD order, not of a partner order): the bill total or a payment typed on it,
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
    $rows = q("SELECT b.id bill_id, b.number, b.order_id, COALESCE(NULLIF(o.customer_id, ''), b.customer_code) cust, COALESCE(DATE(o.created_at), b.bill_date) d, COALESCE(NULLIF(o.customer_name, ''), NULLIF(o.ship_name, ''), b.bill_name) name, b.total,
            CONCAT_WS('|', o.ship_phone, b.bill_phone, (SELECT c.phone FROM customers c WHERE c.code = COALESCE(NULLIF(o.customer_id, ''), b.customer_code) LIMIT 1)) phones
        FROM bills b LEFT JOIN orders o ON o.id = b.order_id
        WHERE b.status = 'final' AND b.converted_to IS NULL AND COALESCE(DATE(o.created_at), b.bill_date) BETWEEN ? AND ?
          AND (b.order_id IS NULL OR (o.id IS NOT NULL AND o.deleted_at IS NULL AND IFNULL(o.payment_type, '') <> 'cod'
               AND NOT EXISTS (SELECT 1 FROM partner_orders po WHERE po.order_id = o.id)))
          AND NOT EXISTS (SELECT 1 FROM bank_bill_marks m WHERE m.bill_id = b.id)", [$from, $to])->fetchAll();
    foreach ($rows as $r) {
        $out[] = ['order_id' => $r['order_id'] ? (int)$r['order_id'] : null, 'bill_id' => (int)$r['bill_id'], 'no' => $r['number'], 'cust' => (string)$r['cust'], 'amount' => (float)$r['total'], 'date' => $r['d'], 'name' => trim((string)$r['name']), 'what' => 'bill',
            'phones' => (string)$r['phones'], 'refs' => ''];
    }
    $pays = q("SELECT p.amount, p.paid_on, DATE(p.created_at) added, p.note, b.id bill_id, b.number, b.order_id, COALESCE(NULLIF(o.customer_id, ''), b.customer_code) cust, COALESCE(NULLIF(o.customer_name, ''), NULLIF(o.ship_name, ''), b.bill_name) name,
            CONCAT_WS('|', o.ship_phone, b.bill_phone, (SELECT c.phone FROM customers c WHERE c.code = COALESCE(NULLIF(o.customer_id, ''), b.customer_code) LIMIT 1)) phones
        FROM bill_payments p JOIN bills b ON b.id = p.bill_id LEFT JOIN orders o ON o.id = b.order_id
        WHERE p.mode NOT IN ('Cash', 'COD') AND (p.paid_on BETWEEN ? AND ? OR DATE(p.created_at) BETWEEN ? AND ?) AND b.status = 'final' AND (o.id IS NULL OR o.deleted_at IS NULL)
          AND NOT EXISTS (SELECT 1 FROM bank_bill_marks m WHERE m.bill_id = b.id)", [$from, $to, $from, $to])->fetchAll();
    foreach ($pays as $r) {
        $out[] = ['order_id' => $r['order_id'] ? (int)$r['order_id'] : null, 'bill_id' => (int)$r['bill_id'], 'no' => $r['number'], 'cust' => (string)$r['cust'], 'amount' => (float)$r['amount'], 'date' => $r['paid_on'], 'date2' => $r['added'],
            'name' => trim((string)$r['name']), 'what' => 'payment', 'phones' => (string)$r['phones'], 'refs' => (string)$r['note']];
    }
    return $out;
}

/** Partner payments (wallet recharges) around the given dates: [[ledger_id, partner name, amount, date]]. */
function bank_partner_candidates(string $from, string $to): array
{
    return array_map(fn($r) => ['ledger_id' => (int)$r['id'], 'amount' => (float)$r['amount'], 'date' => $r['d'], 'name' => $r['name'], 'status' => $r['status'],
        'phones' => $r['phone'] . '|' . $r['ret_phone'], 'refs' => (string)$r['ref']],
        q("SELECT l.id, l.amount, DATE(l.created_at) d, l.status, l.ref, p.name, p.phone, p.ret_phone FROM partner_ledger l JOIN partners p ON p.id = l.partner_id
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

/**
 * An exact detail in the bank line: one of the customer's / partner's phone numbers (UPI ids often carry it, e.g.
 * 9876543210@ybl), or the UTR / reference typed with the payment. Returns what matched ('phone' / 'UTR') or ''.
 */
function bank_exact_hit(string $phones, string $refs, array $t): string
{
    $digits = preg_replace('/\D/', '', $t['particulars'] . ' ' . $t['ref']);
    foreach (preg_split('/[|,;\/]+/', $phones) as $ph) { // numbers are kept whole: “+91 98470 12345”
        $ph = preg_replace('/\D/', '', $ph);
        if (strlen($ph) >= 10 && str_contains($digits, substr($ph, -10))) {
            return 'phone';
        }
    }
    foreach (preg_split('/[^A-Za-z0-9]+/', $refs) as $ref) {
        if (strlen($ref) >= 6 && preg_match('/\d{6,}/', $ref) && stripos($t['particulars'] . ' ' . $t['ref'], $ref) !== false) {
            return 'UTR';
        }
    }
    return '';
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
    $to = date('Y-m-d', strtotime(max(array_column($txns, 'txn_date')) . ' +' . BANK_PAY_BEFORE . ' days')); // a payment may be typed in up to 2 weeks after the money came
    // already used by a person's match (or a match outside this run)
    // what each bill already has from a person's tick (a bill can be paid in parts: one bank line per payment)
    $taken = [];
    foreach (q("SELECT bill_id, amount FROM bank_allocs UNION ALL SELECT bill_id, amount FROM bank_txns WHERE bill_id IS NOT NULL AND matched_by IS NOT NULL AND status = 'doubt'")->fetchAll() as $x) {
        $taken[(int)$x['bill_id']][] = (float)$x['amount'];
    }
    $isTaken = function (array $c) use (&$taken): bool {
        $have = $taken[$c['bill_id']] ?? [];
        if ($c['what'] === 'bill') {
            return (bool)$have; // part of it already found: the whole total is not looked for again
        }
        foreach ($have as $a) {
            if (bank_amount_ok($a, $c['amount'])) {
                return true; // this payment's line is already there
            }
        }
        return false;
    };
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
            $exact = bank_exact_hit($c['phones'], $c['refs'], $t);
            if ($d >= -3 && $d <= 3 || ($exact && $d >= -10 && $d <= 10)) {
                $pc[] = $c + ['score' => ($exact ? 4 : 0) + ($hit ? 2 : 0) + (abs($d) <= 1 ? 1 : 0), 'd' => $d, 'hit' => $hit, 'exact' => $exact];
            }
        }
        usort($pc, fn($a, $b) => $b['score'] <=> $a['score'] ?: abs($a['d']) <=> abs($b['d']));
        // ✓ by itself only on an exact detail (their phone number or the UTR in the bank line); same amount alone → a person picks
        if ($pc && $pc[0]['exact'] !== '' && (count($pc) === 1 || $pc[1]['exact'] === '')) {
            $c = $pc[0];
            $set = ['status' => 'auto', 'kind' => 'partner', 'ledger_id' => $c['ledger_id'], 'order_id' => null, 'bill_id' => null, 'note' => $c['name'] . ' (' . $c['exact'] . ' in the bank line)'];
            $usedLedger[$c['ledger_id']] = 1;
        } else {
            // order: amount + order made the same day or the day before the credit
            $oc = [];
            foreach ($orders as $c) {
                if (!bank_amount_ok($amt, $c['amount']) || $isTaken($c)) {
                    continue;
                }
                $d = bank_days($c['date'], $t['txn_date']);
                if (!empty($c['date2'])) { // a payment: the day it was paid or the day it was added in the ERP, whichever is nearer
                    $d2 = bank_days($c['date2'], $t['txn_date']);
                    $d = abs($d2) < abs($d) ? $d2 : $d;
                }
                $pay = $c['what'] === 'payment';
                if ($pay ? $d >= -BANK_PAY_BEFORE && $d <= BANK_PAY_AFTER : $d >= -1 && $d <= 4) { // d = credit day − candidate day (negative: the money came before it was typed)
                    $ex = bank_exact_hit($c['phones'], $c['refs'], $t);
                    $c = $c + ['d' => $d, 'good' => $pay ? abs($d) <= 2 : ($d === 0 || $d === 1), 'exact' => $ex];
                    $prev = $oc[$c['bill_id']] ?? null;
                    $oc[$c['bill_id']] = $prev && ($prev['exact'] !== '') >= ($c['exact'] !== '') && abs($prev['d']) <= abs($d) ? $prev : $c;
                }
            }
            $oc = array_values($oc);
            $good = array_values(array_filter($oc, fn($c) => $c['good']));
            $exact = array_values(array_filter($oc, fn($c) => $c['exact'] !== ''));
            usort($oc, fn($a, $b) => ($b['exact'] !== '') <=> ($a['exact'] !== '') ?: $b['good'] <=> $a['good'] ?: abs($a['d']) <=> abs($b['d']));
            // ✓ by itself only on an exact detail (the customer's phone number or the payment's UTR in the bank line);
            // the same amount alone is only a suggestion: a person ticks it
            if (count($exact) === 1) {
                $c = $exact[0];
                $set = ['status' => 'auto', 'kind' => 'order', 'order_id' => $c['order_id'], 'bill_id' => $c['bill_id'], 'ledger_id' => null, 'note' => $c['exact'] . ' in the bank line'];
                $taken[$c['bill_id']][] = $amt;
            } elseif ($oc) {
                $c = $oc[0];
                $why = count($exact) > 1 ? count($exact) . ' bills match — check which' : (count($good) > 1 ? count($good) . ' bills with this amount that day — check which'
                    : ($c['good'] ? 'same amount — no phone number or UTR in the bank line, check' : 'bill date ' . ($c['d'] < 0 ? 'after' : $c['d'] . ' days before') . ' the credit'));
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

/** How much of each bank line is already given to bills (split payments): [txn_id => ₹]. */
function bank_alloc_sums(array $ids = []): array
{
    $w = $ids ? ' WHERE txn_id IN (' . implode(',', array_map('intval', $ids)) . ')' : '';
    return array_map('floatval', q("SELECT txn_id, SUM(amount) FROM bank_allocs$w GROUP BY txn_id")->fetchAll(PDO::FETCH_KEY_PAIR));
}

/** What a bill still needs from the bank: its total minus lines given to it and cash typed on it. */
function bank_bill_left(int $billId): float
{
    $b = q('SELECT total FROM bills WHERE id = ?', [$billId])->fetch();
    if (!$b) {
        return 0.0;
    }
    $got = (float)q('SELECT IFNULL(SUM(amount), 0) FROM bank_allocs WHERE bill_id = ?', [$billId])->fetchColumn()
        + (float)q("SELECT IFNULL(SUM(amount), 0) FROM bank_txns WHERE bill_id = ? AND status = 'auto' AND matched_by IS NULL", [$billId])->fetchColumn()
        + (float)q("SELECT IFNULL(SUM(amount), 0) FROM bill_payments WHERE bill_id = ? AND mode IN ('Cash', 'COD')", [$billId])->fetchColumn();
    return max(0.0, round((float)$b['total'] - $got, 2));
}

/** A person's decision on one credit: ok (doubt → checked), order (match to an order no.), partner, ignore, reset. */
function bank_decide(int $id, string $what, string $value = ''): ?string
{
    $t = q('SELECT * FROM bank_txns WHERE id = ?', [$id])->fetch();
    if (!$t) {
        return 'Bank line not found.';
    }
    $me = (int)(current_user()['id'] ?? 0) ?: null;
    // a partner's wallet recharge stays the partner's: it is never ticked for a bill or an order
    if (in_array($what, ['order', 'bill'], true) && $t['kind'] === 'partner' && in_array($t['status'], BANK_MATCHED, true)) {
        return 'That bank line is a partner’s wallet recharge — it can’t pay a bill. Undo it in Partner payments first if it is wrong.';
    }
    if ($what === 'partner' && $t['kind'] === 'order' && $t['status'] === 'done' && $t['matched_by']) {
        return 'That bank line is already ticked for a bill — undo it on the bill first.';
    }
    switch ($what) {
        case 'ok':
            if (!$t['order_id'] && !$t['ledger_id']) {
                return 'Choose the order first.';
            }
            if ($t['kind'] !== 'partner' && $t['bill_id'] && !q('SELECT 1 FROM bank_allocs WHERE txn_id = ?', [$id])->fetchColumn()) {
                return bank_decide($id, 'bill', (string)$t['bill_id']); // the bill takes what it needs; the rest stays free
            }
            q("UPDATE bank_txns SET status = 'done', matched_by = ?, matched_at = ? WHERE id = ?", [$me, now(), $id]);
            return null;
        case 'order':
            $oid = order_id_from_text($value);
            if (!$oid || !get_order($oid)) {
                return 'Order “' . $value . '” not found.';
            }
            $bill = order_auto_bill($oid) ?: (q("SELECT * FROM bills WHERE order_id = ? AND status = 'final' ORDER BY id DESC LIMIT 1", [$oid])->fetch() ?: null);
            if ($bill) { // like ticking it on the bill: the bill takes what it needs, the rest stays free for another bill
                if ($t['status'] === 'auto' || $t['status'] === 'doubt' || !q('SELECT 1 FROM bank_allocs WHERE txn_id = ?', [$id])->fetchColumn()) {
                    q("UPDATE bank_txns SET status = 'open', bill_id = NULL, order_id = NULL WHERE id = ? AND matched_by IS NULL", [$id]);
                }
                return bank_decide($id, 'bill', (string)$bill['id']);
            }
            q('DELETE FROM bank_allocs WHERE txn_id = ?', [$id]);
            q("UPDATE bank_txns SET status = 'done', kind = 'order', order_id = ?, bill_id = ?, ledger_id = NULL, note = ?, matched_by = ?, matched_at = ? WHERE id = ?",
                [$oid, $bill['id'] ?? null, 'matched by hand', $me, now(), $id]);
            if ($bill) {
                q('INSERT INTO bank_allocs (txn_id, bill_id, amount, created_by, created_at) VALUES (?, ?, ?, ?, ?)', [$id, $bill['id'], (float)$t['amount'], $me, now()]);
            }
            bank_match_all(); // what that order was matched to before is looked at again
            return null;
        case 'bill': // this bank line (or what is left of it) paid that bill (the team works from the bills)
            $b = q("SELECT id, order_id FROM bills WHERE id = ? AND status = 'final'", [(int)$value])->fetch();
            if (!$b) {
                return 'Bill not found.';
            }
            if ($t['status'] === 'ignored' || ($t['kind'] === 'partner' && in_array($t['status'], BANK_MATCHED, true))) {
                return 'That bank line is used for something else — undo it there first.';
            }
            if (q('SELECT 1 FROM bank_allocs WHERE txn_id = ? AND bill_id = ?', [$id, $b['id']])->fetchColumn()) {
                return 'That bank line is already ticked for this bill.';
            }
            // one payment for two orders (₹1,000 = ₹500 + ₹500): the bill takes what it still needs, the rest of the line
            // stays free for the customer's other bill
            $left = (float)$t['amount'] - (bank_alloc_sums([$id])[$id] ?? 0.0);
            if ($left < 1) {
                return 'That bank line is already used in full for other bills.';
            }
            $need = bank_bill_left((int)$b['id']);
            $give = round(min($left, $need >= 1 ? $need : $left), 2);
            q('INSERT INTO bank_allocs (txn_id, bill_id, amount, created_by, created_at) VALUES (?, ?, ?, ?, ?)', [$id, $b['id'], $give, $me, now()]);
            $first = $t['status'] === 'done' && $t['matched_by'] && $t['bill_id'] ? null : $b; // the line shows its first bill
            q("UPDATE bank_txns SET status = 'done', kind = 'order', order_id = COALESCE(?, order_id), bill_id = COALESCE(?, bill_id), ledger_id = NULL, note = '', matched_by = ?, matched_at = ? WHERE id = ?",
                [$first['order_id'] ?? null, $first['id'] ?? null, $me, now(), $id]);
            bank_match_all(); // the app's other guesses are looked at again (a bill paid in parts keeps its other lines)
            return null;
        case 'partner':
            $l = q("SELECT l.id, p.name FROM partner_ledger l JOIN partners p ON p.id = l.partner_id WHERE l.id = ? AND l.kind = 'payment'", [(int)$value])->fetch();
            if (!$l) {
                return 'Partner payment not found.';
            }
            q('DELETE FROM bank_allocs WHERE txn_id = ?', [$id]);
            q("UPDATE bank_txns SET status = 'done', kind = 'partner', ledger_id = ?, order_id = NULL, bill_id = NULL, note = ?, matched_by = ?, matched_at = ? WHERE id = ?",
                [$l['id'], $l['name'], $me, now(), $id]);
            bank_match_all();
            return null;
        case 'ignore':
            q('DELETE FROM bank_allocs WHERE txn_id = ?', [$id]);
            q("UPDATE bank_txns SET status = 'ignored', kind = '', order_id = NULL, bill_id = NULL, ledger_id = NULL, note = ?, matched_by = ?, matched_at = ? WHERE id = ?",
                [mb_substr(trim($value) ?: 'not an order payment', 0, 255), $me, now(), $id]);
            bank_match_all();
            return null;
        case 'free': // not this bill's money: that share of the line is free again (the app does not put it back by itself)
            if ((int)$value) {
                q('DELETE FROM bank_allocs WHERE txn_id = ? AND bill_id = ?', [$id, (int)$value]);
                $rest = q('SELECT a.bill_id, b.order_id FROM bank_allocs a JOIN bills b ON b.id = a.bill_id WHERE a.txn_id = ? ORDER BY a.id LIMIT 1', [$id])->fetch();
                if ($rest) { // still paying another bill
                    q('UPDATE bank_txns SET bill_id = ?, order_id = ? WHERE id = ?', [$rest['bill_id'], $rest['order_id'], $id]);
                    bank_match_all();
                    return null;
                }
            }
            q('DELETE FROM bank_allocs WHERE txn_id = ?', [$id]);
            q("UPDATE bank_txns SET status = 'open', kind = '', order_id = NULL, bill_id = NULL, ledger_id = NULL, note = 'unticked', matched_by = ?, matched_at = ? WHERE id = ?", [$me, now(), $id]);
            bank_match_all();
            return null;
        case 'reset':
            q('DELETE FROM bank_allocs WHERE txn_id = ?', [$id]);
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
        if (isset($seen[$x['bill_id']])) {
            continue;
        }
        $seen[$x['bill_id']] = 1;
        $out[] = $x;
        if (count($out) >= $limit) {
            break;
        }
    }
    return $out;
}

/** A bill paid another way (not into the uploaded accounts): cash, another account, adjusted … ('' note = undo). */
function bank_bill_mark(int $billId, string $note): ?string
{
    if (!q("SELECT 1 FROM bills WHERE id = ? AND status = 'final'", [$billId])->fetchColumn()) {
        return 'Bill not found.';
    }
    $note = mb_substr(trim($note), 0, 255);
    if ($note === '') {
        q('DELETE FROM bank_bill_marks WHERE bill_id = ?', [$billId]);
        bank_match_all();
        return null;
    }
    q('REPLACE INTO bank_bill_marks (bill_id, note, created_by, created_at) VALUES (?, ?, ?, ?)', [$billId, $note, current_user()['id'] ?? null, now()]);
    // a bank line only guessed for this bill is free again
    q("UPDATE bank_txns SET status = 'open', kind = '', order_id = NULL, bill_id = NULL, note = '', matched_at = NULL WHERE bill_id = ? AND matched_by IS NULL", [$billId]);
    bank_match_all();
    return null;
}

/** How far a bank line may be from a payment typed in the ERP: up to 2 weeks before it (paid first, typed later), a week after. */
const BANK_PAY_BEFORE = 14;
const BANK_PAY_AFTER = 7;

/**
 * The bills of a period that should have money in the bank (final, not of a COD order or a partner order). A bill's
 * day is its LAST payment typed in the ERP (or the order / bill date when none), newest first. A bill can be paid in
 * parts (split payments); each bill has 'parts', one per payment typed in the ERP, plus the rest of the bill:
 *   ['label', 'amount', 'cash' (cash never reaches the bank), 'line' (the bank line that paid it), 'sugg' (free bank
 *    lines of that amount ±₹1, from 2 weeks before to a week after its day; the app's guess first)]
 * and 'found' (money accounted for), 'left', 'near' (other free lines, nearest amount to what is left first),
 * 'mark' (paid another way) and 'st' = in · other · check · part · none.
 */
function bank_bills_check(string $from, string $to, string $account = ''): array
{
    $key = "COALESCE((SELECT MAX(bp.paid_on) FROM bill_payments bp WHERE bp.bill_id = b.id), DATE(o.created_at), b.bill_date)";
    $rows = q("SELECT b.id, b.number, b.bill_date, b.order_id, b.total, b.paid, $key d, COALESCE(DATE(o.created_at), b.bill_date) made,
            COALESCE(NULLIF(o.customer_id, ''), b.customer_code) cust, COALESCE(NULLIF(o.customer_name, ''), NULLIF(o.ship_name, ''), b.bill_name) name, o.payment_type, m.note mark
        FROM bills b LEFT JOIN orders o ON o.id = b.order_id LEFT JOIN bank_bill_marks m ON m.bill_id = b.id
        WHERE b.status = 'final' AND b.converted_to IS NULL AND $key BETWEEN ? AND ?
          AND NOT EXISTS (SELECT 1 FROM partner_orders pb WHERE pb.bill_id = b.id)
          AND (b.order_id IS NULL OR (o.id IS NOT NULL AND o.deleted_at IS NULL AND IFNULL(o.payment_type, '') <> 'cod'
               AND NOT EXISTS (SELECT 1 FROM partner_orders po WHERE po.order_id = o.id)))
        ORDER BY d DESC, b.id DESC", [$from, $to])->fetchAll();
    if (!$rows) {
        return [];
    }
    $ids = implode(',', array_map(fn($r) => (int)$r['id'], $rows));
    $in = $guess = $pays = [];
    // lines a person gave to the bill (a line can be shared: ₹1,000 paying two ₹500 bills — each bill sees its share)
    foreach (q("SELECT t.*, a.bill_id abill, a.amount alloc, (SELECT SUM(a2.amount) FROM bank_allocs a2 WHERE a2.txn_id = t.id) used
                FROM bank_allocs a JOIN bank_txns t ON t.id = a.txn_id WHERE a.bill_id IN ($ids) ORDER BY t.txn_date, t.id")->fetchAll() as $t) {
        $t['whole'] = (float)$t['amount'];
        $t['amount'] = (float)$t['alloc'];
        $t['shared'] = $t['whole'] - $t['amount'] >= 0.5;
        $t['left'] = max(0.0, round($t['whole'] - (float)$t['used'], 2));
        $in[(int)$t['abill']][] = $t;
    }
    foreach (q("SELECT * FROM bank_txns WHERE bill_id IN ($ids) AND matched_by IS NULL AND status IN ('auto', 'doubt') ORDER BY txn_date, id")->fetchAll() as $t) {
        if ($t['status'] === 'auto') {
            $in[(int)$t['bill_id']][] = $t;
        } else {
            $guess[(int)$t['bill_id']][] = $t;
        }
    }
    foreach (q("SELECT id, bill_id, amount, mode, paid_on, DATE(created_at) added FROM bill_payments WHERE bill_id IN ($ids) ORDER BY paid_on, id")->fetchAll() as $p) {
        $pays[(int)$p['bill_id']][] = $p;
    }
    $acc = $account !== '' ? ' AND account = ?' : '';
    $win = array_merge([date('Y-m-d', strtotime($from . ' -' . (BANK_PAY_BEFORE + 31) . ' days')), date('Y-m-d', strtotime($to . ' +' . (BANK_PAY_AFTER + 5) . ' days'))], $account !== '' ? [$account] : []);
    $free = q("SELECT * FROM bank_txns WHERE (status = 'open' OR (status = 'doubt' AND matched_by IS NULL)) AND kind <> 'partner' AND txn_date BETWEEN ? AND ?$acc ORDER BY txn_date, id", $win)->fetchAll();
    // what is left of a line already given to a bill (one payment for two orders): offered as “balance from another order”
    foreach (q("SELECT t.*, SUM(a.amount) used, GROUP_CONCAT(b.number ORDER BY a.id SEPARATOR ', ') bills
                FROM bank_txns t JOIN bank_allocs a ON a.txn_id = t.id JOIN bills b ON b.id = a.bill_id
                WHERE t.status = 'done' AND t.kind = 'order' AND t.txn_date BETWEEN ? AND ?$acc GROUP BY t.id HAVING t.amount - SUM(a.amount) >= 1", $win)->fetchAll() as $t) {
        $t['left_of'] = (float)$t['amount'];
        $t['amount'] = round((float)$t['amount'] - (float)$t['used'], 2);
        $t['used_for'] = (string)$t['bills'];
        $free[] = $t;
    }
    $fits = function (array $t, float $amount, array $days): ?int { // days from the nearest of the part's days, or null
        if (!bank_amount_ok((float)$t['amount'], $amount)) {
            return null;
        }
        $best = null;
        foreach ($days as $d) {
            $dd = bank_days($d, $t['txn_date']);
            if ($dd >= -BANK_PAY_BEFORE && $dd <= BANK_PAY_AFTER && ($best === null || abs($dd) < abs($best))) {
                $best = $dd;
            }
        }
        return $best;
    };
    foreach ($rows as &$r) {
        $bid = (int)$r['id'];
        $total = (float)$r['total'];
        $lines = $in[$bid] ?? [];
        $parts = [];
        $typed = 0.0;
        $over = [];
        $seenPay = [];
        foreach ($pays[$bid] ?? [] as $p) {
            // a payment typed twice (same amount, day and mode), or payments past the bill total, are not looked for:
            // the bill shows a warning to check its payments instead
            $sig = $p['mode'] . '|' . (float)$p['amount'] . '|' . $p['paid_on'];
            if (isset($seenPay[$sig]) || $typed + (float)$p['amount'] > $total + 1) {
                $over[] = $p;
                continue;
            }
            $seenPay[$sig] = 1;
            $typed += (float)$p['amount'];
            $cash = in_array($p['mode'], ['Cash', 'COD'], true);
            $parts[] = ['label' => $p['mode'] . ' · paid ' . fmt_date($p['paid_on']) . ($p['added'] !== $p['paid_on'] ? ' · added ' . fmt_date($p['added']) : ''),
                'amount' => (float)$p['amount'], 'cash' => $cash, 'days' => array_values(array_unique([$p['paid_on'], $p['added']])), 'line' => null, 'sugg' => []];
        }
        if ($total - $typed >= 1) {
            $parts[] = ['label' => $typed > 0 ? 'Rest of the bill (not typed as paid)' : 'Bill total', 'amount' => round($total - $typed, 2), 'cash' => false,
                'days' => array_values(array_unique([$r['made'], $r['d']])), 'line' => null, 'sugg' => [], 'rest' => true];
        }
        // the bank lines ticked for the bill go to the part of the same amount; any other one is shown on its own
        foreach ($lines as $t) {
            $k = null;
            foreach ($parts as $i => $pt) {
                if (!$pt['cash'] && !$pt['line'] && bank_amount_ok((float)$t['amount'], $pt['amount'])) {
                    $k = $i;
                    break;
                }
            }
            if ($k === null) {
                $parts[] = ['label' => 'Bank line', 'amount' => (float)$t['amount'], 'cash' => false, 'days' => [], 'line' => $t, 'sugg' => [], 'extra' => true];
            } else {
                $parts[$k]['line'] = $t;
            }
        }
        $found = 0.0;
        foreach ($parts as $pt) {
            $found += $pt['cash'] ? $pt['amount'] : ($pt['line'] ? (float)$pt['line']['amount'] : 0);
        }
        $r['found'] = round($found, 2);
        $r['left'] = max(0.0, round($total - $found, 2));
        $open = $r['left'] >= 1;
        // what each part still waiting could be: the app's guess, then free lines that fit
        $any = false;
        $offered = [];
        foreach ($parts as &$pt) {
            if ($pt['cash'] || $pt['line'] || !$open) {
                continue;
            }
            foreach (array_merge($guess[$bid] ?? [], $free) as $t) {
                $dd = $fits($t, $pt['amount'], $pt['days']);
                if ($dd === null && !((int)($t['bill_id'] ?? 0) === $bid && $t['status'] === 'doubt' && bank_amount_ok((float)$t['amount'], $pt['amount']))) {
                    continue;
                }
                if (isset($offered[(int)$t['id']])) {
                    continue; // already offered for another part of this bill
                }
                $pt['sugg'][(int)$t['id']] = $t + ['days' => $dd ?? 0, 'hit' => bank_name_hit((string)$r['name'], $t['particulars']), 'guess' => (int)($t['bill_id'] ?? 0) === $bid && $t['status'] === 'doubt'];
            }
            $pt['sugg'] = array_values($pt['sugg']);
            usort($pt['sugg'], fn($a, $b) => $b['guess'] <=> $a['guess'] ?: $b['hit'] <=> $a['hit'] ?: abs($a['days']) <=> abs($b['days']));
            $pt['sugg'] = array_slice($pt['sugg'], 0, 4);
            foreach ($pt['sugg'] as $t) {
                $offered[(int)$t['id']] = 1;
            }
            $any = $any || $pt['sugg'];
        }
        unset($pt);
        $near = [];
        if ($open) {
            $inSugg = [];
            foreach ($parts as $pt) {
                foreach ($pt['sugg'] as $t) {
                    $inSugg[(int)$t['id']] = 1;
                }
            }
            foreach ($free as $t) {
                $dn = bank_days($r['d'], $t['txn_date']);
                if (!isset($inSugg[(int)$t['id']]) && $dn >= -BANK_PAY_BEFORE - 7 && $dn <= BANK_PAY_AFTER + 3) {
                    $near[] = $t;
                }
            }
            usort($near, fn($a, $b) => abs($a['amount'] - $r['left']) <=> abs($b['amount'] - $r['left']) ?: abs(bank_days($r['d'], $a['txn_date'])) <=> abs(bank_days($r['d'], $b['txn_date'])));
        }
        $r['parts'] = $parts;
        $r['over'] = $over;
        $r['typed_all'] = round(array_sum(array_map(fn($p) => (float)$p['amount'], $pays[$bid] ?? [])), 2);
        $r['near'] = array_slice($near, 0, 10);
        $r['split'] = count(array_filter($parts, fn($pt) => empty($pt['rest']) || count($parts) > 1)) > 1;
        $r['st'] = !$open && $r['found'] > 0 ? 'in' : ($r['mark'] !== null ? 'other' : ($any ? 'check' : ($r['found'] > 0 ? 'part' : 'none')));
    }
    unset($r);
    return $rows;
}

/**
 * Fake-screenshot check for a partner payment (partner_ledger row) before staff confirm it: is the money in the
 * uploaded bank statements? Returns ['state' => found|maybe|missing|noupload, 'text' => short line for the card].
 *   found    a bank line is linked to it, or a line carries its UTR
 *   maybe    a credit of the same amount (±₹1) from the day before to 3 days after, not used for something else
 *   missing  statements cover that day but no such credit — do not confirm before checking the bank app
 *   noupload no statement uploaded up to that day yet — check the bank app yourself
 */
function bank_proof_check(array $l): array
{
    $day = substr((string)$l['created_at'], 0, 10);
    $utr = preg_replace('/\D/', '', (string)$l['ref']);
    $hit = q('SELECT txn_date, account FROM bank_txns WHERE ledger_id = ? LIMIT 1', [(int)$l['id']])->fetch();
    if (!$hit && strlen($utr) >= 6) {
        $hit = q('SELECT txn_date, account FROM bank_txns WHERE (ref LIKE ? OR particulars LIKE ?) AND ABS(amount - ?) < 1 LIMIT 1',
            ['%' . $utr . '%', '%' . $utr . '%', (float)$l['amount']])->fetch();
    }
    if ($hit) {
        return ['state' => 'found', 'text' => '✓ In the bank on ' . fmt_date($hit['txn_date']) . ($hit['account'] !== '' ? ' (' . $hit['account'] . ')' : '')];
    }
    $from = date('Y-m-d', strtotime($day . ' -1 day'));
    $to = date('Y-m-d', strtotime($day . ' +3 days'));
    $maybe = q("SELECT txn_date FROM bank_txns WHERE ABS(amount - ?) < 1 AND txn_date BETWEEN ? AND ? AND status IN ('open', 'doubt', 'auto')
                AND order_id IS NULL AND (ledger_id IS NULL OR ledger_id = ?) LIMIT 1", [(float)$l['amount'], $from, $to, (int)$l['id']])->fetch();
    if ($maybe) {
        return ['state' => 'maybe', 'text' => '? A credit of the same amount came on ' . fmt_date($maybe['txn_date']) . ' — check the name in your bank app'];
    }
    if ((string)q('SELECT MAX(txn_date) FROM bank_txns')->fetchColumn() >= $day) {
        return ['state' => 'missing', 'text' => '⚠ Not in the uploaded bank statements — check your bank app before you confirm (the screenshot may be fake)'];
    }
    return ['state' => 'noupload', 'text' => 'Bank statement for this day not uploaded yet — check your bank app before you confirm'];
}

/** The bank check of a partner payment as a small line, plus the “are you sure” for the ✓ button when it is not found. */
function bank_proof_html(array $l): array
{
    $c = bank_proof_check($l);
    $ask = $c['state'] === 'found' ? '' : ' onclick="return confirm(' . h(json_encode($c['state'] === 'maybe'
        ? 'Did you see this money in the bank app, with their name?' : 'This payment is not in the uploaded bank statements. Did you see it in the bank app?')) . ')"';
    return ['<span class="bank-proof ' . $c['state'] . '">' . h($c['text']) . '</span>', $ask];
}

/**
 * Search words → SQL: a number is an amount (within ₹1) or part of a reference / UTR; words are looked for in the text.
 * $text = the columns words are looked in. Returns [where, params].
 */
function bank_search_where(string $q, array $text, string $amountCol): array
{
    $w = [];
    $p = [];
    foreach (preg_split('/\s+/', trim(str_replace(['₹', ','], ['', ''], $q))) as $word) {
        if ($word === '') {
            continue;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $word)) { // a date
            $w[] = 'DATE(' . $text['date'] . ') = ?';
            $p[] = $word;
            continue;
        }
        $or = [];
        foreach ($text['cols'] as $c) {
            $or[] = "$c LIKE ?";
            $p[] = '%' . $word . '%';
        }
        if (is_numeric($word)) {
            $or[] = "ABS($amountCol - ?) < 1";
            $p[] = (float)$word;
        }
        $w[] = '(' . implode(' OR ', $or) . ')';
    }
    return [$w ? implode(' AND ', $w) : '1', $p];
}

/**
 * Bank lines for the pickers: unmatched ones (free to choose), or all with what each is matched to.
 * Each row: id, date, time, account, amount, particulars, ref, status, free (bool), used (what took it).
 */
function bank_search_lines(string $q, bool $all = false, int $limit = 40): array
{
    [$w, $p] = bank_search_where($q, ['cols' => ['t.particulars', 't.ref', 't.account'], 'date' => 't.txn_date'], 't.amount');
    $st = $all ? '' : " AND (t.status = 'open' OR (t.status = 'doubt' AND t.matched_by IS NULL)
        OR (t.status = 'done' AND t.kind = 'order' AND t.amount - (SELECT IFNULL(SUM(a.amount), 0) FROM bank_allocs a WHERE a.txn_id = t.id) >= 1))";
    $rows = q("SELECT t.*, b.number bill_no, p.name partner FROM bank_txns t LEFT JOIN bills b ON b.id = t.bill_id
               LEFT JOIN partner_ledger l ON l.id = t.ledger_id LEFT JOIN partners p ON p.id = l.partner_id
               WHERE $w$st ORDER BY t.txn_date DESC, t.id DESC LIMIT " . max(1, min(200, $limit)), $p)->fetchAll();
    $sums = bank_alloc_sums(array_column($rows, 'id'));
    return array_map(function ($t) use ($sums) {
        $left = round((float)$t['amount'] - ($sums[(int)$t['id']] ?? 0.0), 2);
        $part = $t['status'] === 'done' && $t['kind'] === 'order' && ($sums[(int)$t['id']] ?? 0) > 0 && $left >= 1; // the rest of a shared payment
        $free = $t['status'] === 'open' || ($t['status'] === 'doubt' && !$t['matched_by']) || $part;
        $used = '';
        if (!$free) {
            $used = $t['status'] === 'ignored' ? 'Not a bill' . ($t['note'] !== '' ? ' (' . $t['note'] . ')' : '')
                : ($t['kind'] === 'partner' ? 'Partner wallet: ' . ($t['partner'] ?? $t['note'])
                : ($t['bill_no'] ? 'Bill ' . $t['bill_no'] : ($t['order_id'] ? 'Order ' . order_no((int)$t['order_id']) : 'Matched')));
        }
        return ['id' => (int)$t['id'], 'date' => fmt_date($t['txn_date']), 'time' => $t['txn_time'], 'account' => $t['account'], 'amount' => (float)$t['amount'],
            'particulars' => mb_substr($t['particulars'], 0, 120), 'ref' => $t['ref'], 'status' => $t['status'], 'free' => $free, 'used' => $used,
            'left' => $part ? $left : null, 'left_used' => $part ? ($t['bill_no'] ? 'Bill ' . $t['bill_no'] : 'another bill') : ''];
    }, $rows);
}

/** Bills for the “which bill did this money pay?” picker (not partner orders: their money is the partner's wallet). */
function bank_search_bills(string $q, int $limit = 30): array
{
    $oid = preg_match('/^[A-Za-z]{0,4}0*(\d{1,7})$/', trim($q), $m) ? (int)$m[1] : 0;
    [$w, $p] = bank_search_where($q, ['cols' => ['b.number', 'b.bill_name', 'b.customer_code', 'o.customer_id', 'o.customer_name', 'o.ship_name', 'o.ship_phone'], 'date' => 'b.bill_date'], 'b.total');
    if ($oid) {
        $w = "($w OR b.order_id = ?)";
        $p[] = $oid;
    }
    $rows = q("SELECT b.id, b.number, b.bill_date, b.total, b.order_id, COALESCE(NULLIF(o.customer_id, ''), b.customer_code) cust,
               COALESCE(NULLIF(o.customer_name, ''), NULLIF(o.ship_name, ''), b.bill_name) name,
               (SELECT IFNULL(SUM(t.amount), 0) FROM bank_txns t WHERE t.bill_id = b.id AND t.status IN ('auto', 'done')) inbank
               FROM bills b LEFT JOIN orders o ON o.id = b.order_id
               WHERE b.status = 'final' AND b.converted_to IS NULL AND NOT EXISTS (SELECT 1 FROM partner_orders po WHERE po.order_id = b.order_id OR po.bill_id = b.id)
                 AND $w ORDER BY b.bill_date DESC, b.id DESC LIMIT " . max(1, min(100, $limit)), $p)->fetchAll();
    return array_map(fn($b) => ['id' => (int)$b['id'], 'number' => $b['number'], 'date' => fmt_date($b['bill_date']), 'total' => (float)$b['total'],
        'order' => $b['order_id'] ? order_no((int)$b['order_id']) : '', 'cust' => (string)$b['cust'], 'name' => (string)$b['name'],
        'inbank' => (float)$b['inbank'], 'full' => (float)$b['inbank'] >= (float)$b['total'] - 1], $rows);
}

/** Partner payments (wallet recharges) for the picker: [id, partner, amount, date, utr, status, inbank]. */
function bank_search_partner_pays(string $q, int $limit = 30): array
{
    [$w, $p] = bank_search_where($q, ['cols' => ['p.name', 'p.code', 'l.ref', 'l.note'], 'date' => 'l.created_at'], 'l.amount');
    $rows = q("SELECT l.id, l.amount, l.created_at, l.ref, l.status, p.name,
               (SELECT COUNT(*) FROM bank_txns t WHERE t.ledger_id = l.id AND t.status IN ('auto', 'done')) inbank
               FROM partner_ledger l JOIN partners p ON p.id = l.partner_id
               WHERE l.kind = 'payment' AND l.status <> 'rejected' AND $w ORDER BY l.created_at DESC LIMIT " . max(1, min(100, $limit)), $p)->fetchAll();
    return array_map(fn($l) => ['id' => (int)$l['id'], 'partner' => $l['name'], 'amount' => (float)$l['amount'], 'date' => fmt_date($l['created_at']),
        'ref' => $l['ref'], 'confirmed' => $l['status'] === 'ok', 'inbank' => (int)$l['inbank'] > 0], $rows);
}

/**
 * Each partner's wallet: money in (recharges confirmed, COD, credits), spent on orders, and what is left. What is left
 * stays theirs — it is never matched to anyone's bill. Partners with any money movement only.
 */
function bank_partner_wallets(): array
{
    require_once __DIR__ . '/partner_money.php';
    $out = [];
    foreach (q("SELECT DISTINCT p.* FROM partners p JOIN partner_ledger l ON l.partner_id = p.id ORDER BY p.name")->fetchAll() as $p) {
        $r = q("SELECT IFNULL(SUM(CASE WHEN status = 'ok' AND kind = 'payment' THEN amount END), 0) paid,
                       IFNULL(SUM(CASE WHEN status = 'ok' AND kind IN ('cod', 'credit') THEN amount END), 0) other_in,
                       IFNULL(SUM(CASE WHEN status = 'ok' AND kind = 'charge' THEN amount END), 0) orders,
                       IFNULL(SUM(CASE WHEN status = 'ok' AND kind IN ('payout', 'debit') THEN amount END), 0) other_out,
                       IFNULL(SUM(CASE WHEN status = 'pending' AND kind = 'payment' THEN amount END), 0) pending
                FROM partner_ledger WHERE partner_id = ?", [$p['id']])->fetch();
        $inBank = (float)q("SELECT IFNULL(SUM(l.amount), 0) FROM partner_ledger l WHERE l.partner_id = ? AND l.kind = 'payment' AND l.status = 'ok'
                            AND EXISTS (SELECT 1 FROM bank_txns t WHERE t.ledger_id = l.id AND t.status IN ('auto', 'done'))", [$p['id']])->fetchColumn();
        $a = partner_account($p);
        $out[] = ['id' => (int)$p['id'], 'name' => $p['name'], 'code' => $p['code'], 'paid' => (float)$r['paid'], 'in_bank' => $inBank,
            'other_in' => (float)$r['other_in'], 'orders' => (float)$r['orders'], 'other_out' => (float)$r['other_out'], 'pending' => (float)$r['pending'],
            'balance' => $a['balance'], 'held' => $a['held'], 'free' => $a['free']];
    }
    return $out;
}
