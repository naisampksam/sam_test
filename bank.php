<?php
// Bank check: upload the bank statements of all accounts (each week, or the last 30 days), then go down the BILLS:
// each bill shows the bank line that paid it (✓), the likely lines to tick in one tap, or “paid another way”.
// Bank lines no bill took are listed apart. Partner wallet payments are matched on their own.
// The statement is read in the browser (assets/bank.js); only the money-in lines are saved. See inc/bank.php.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/orders.php';
require __DIR__ . '/inc/bank.php';

require_login();
$canOrders = cap('billing');
$canPartners = cap('billing') || cap('partners');
if (!$canOrders && !$canPartners) {
    http_response_code(403);
    exit('Not allowed. Ask the admin for the “Bills” permission.');
}
// search for the pickers: bank lines (free ones, or all with what took them), bills, partner payments
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    $qq = mb_substr((string)($_GET['q'] ?? ''), 0, 100);
    $kind = (string)$_GET['ajax'];
    $res = $kind === 'lines' ? bank_search_lines($qq, !empty($_GET['all']))
        : ($kind === 'bills' && $canOrders ? bank_search_bills($qq) : ($kind === 'ppays' ? bank_search_partner_pays($qq) : []));
    exit(json_encode($res, JSON_UNESCAPED_UNICODE));
}
$errors = [];
$keep = fn() => http_build_query(array_filter(['tab' => $_POST['tab'] ?? $_GET['tab'] ?? '', 'period' => $_POST['period'] ?? $_GET['period'] ?? '',
    'month' => $_POST['month'] ?? $_GET['month'] ?? '', 'account' => $_POST['account_f'] ?? $_GET['account'] ?? '', 'st' => $_POST['st'] ?? $_GET['st'] ?? '', 'bf' => $_POST['bf'] ?? $_GET['bf'] ?? '']));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = (string)($_POST['action'] ?? '');
    if ($act === 'import') {
        $rows = json_decode((string)($_POST['rows'] ?? ''), true);
        if (!is_array($rows)) {
            $errors[] = 'Read the statement first.';
        } else {
            $credits = array_values(array_filter($rows, fn($r) => ($r['dir'] ?? '') === 'C'));
            [$added, $skipped, $err] = bank_import((string)($_POST['account'] ?? ''), (string)($_POST['file_name'] ?? ''), $credits);
            if ($err) {
                $errors[] = $err;
            } else {
                $m = q("SELECT status, COUNT(*) n FROM bank_txns WHERE import_id = (SELECT MAX(id) FROM bank_imports) GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
                flash($added . ' money-in line' . ($added === 1 ? '' : 's') . ' saved' . ($skipped ? ' (' . $skipped . ' already there)' : '') . '. Matched: '
                    . (int)($m['auto'] ?? 0) . ' ✓, ' . (int)($m['doubt'] ?? 0) . ' to check, ' . (int)($m['open'] ?? 0) . ' not matched.');
                redirect('bank.php?' . $keep());
            }
        }
    } elseif (in_array($act, ['ok', 'order', 'bill', 'free', 'partner', 'ignore', 'reset'], true)) {
        $val = (string)($_POST['value'] ?? '');
        if ($act === 'free' && $val === '' && isset($_POST['bill'])) {
            $val = (string)(int)$_POST['bill']; // undo on a bill: only that bill's share of the line is freed
        }
        $err = bank_decide((int)($_POST['id'] ?? 0), $act, $val);
        flash($err ?? ['ok' => '✓ Checked.', 'order' => '✓ Matched to the order.', 'bill' => '✓ Bill matched to the bank.', 'partner' => '✓ Matched to the partner payment.', 'ignore' => 'Marked: not a bill payment.', 'reset' => 'Undone.', 'free' => 'Undone — that bank line is free again.'][$act], $err ? 'err' : 'ok');
        redirect('bank.php?' . $keep() . (isset($_POST['bill']) ? '#b' . (int)$_POST['bill'] : '#t' . (int)($_POST['id'] ?? 0)));
    } elseif ($act === 'mark' || $act === 'unmark') {
        $note = $act === 'mark' ? trim((string)($_POST['note'] ?? '') === 'Other' ? (string)($_POST['other'] ?? '') : (string)($_POST['note'] ?? '')) : '';
        if ($act === 'mark' && $note === '') {
            $errors[] = 'Say how it was paid.';
        } else {
            $err = bank_bill_mark((int)($_POST['bill'] ?? 0), $note);
            flash($err ?? ($act === 'mark' ? '✓ Marked: paid another way (' . $note . ').' : 'Undone.'), $err ? 'err' : 'ok');
            redirect('bank.php?' . $keep() . '#b' . (int)($_POST['bill'] ?? 0));
        }
    } elseif ($act === 'rematch') {
        bank_match_all();
        flash('Matched again.');
        redirect('bank.php?' . $keep());
    }
}

// period: last 7 / 30 days (default) or a month
$period = in_array($_GET['period'] ?? '', ['7', '30', 'month'], true) ? $_GET['period'] : '30';
$month = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['month'] ?? '')) ? (string)$_GET['month'] : date('Y-m');
[$from, $to] = $period === 'month' ? [$month . '-01', date('Y-m-t', strtotime($month . '-01'))] : [date('Y-m-d', strtotime('-' . ((int)$period - 1) . ' days')), today()];
$acctF = (string)($_GET['account'] ?? '');
$tab = ($_GET['tab'] ?? '') === 'orders' ? 'bills' : (in_array($_GET['tab'] ?? '', ['credits', 'bills', 'partners', 'porders'], true) ? $_GET['tab'] : ($canOrders ? 'bills' : 'partners'));
if (!$canOrders && !in_array($tab, ['partners', 'porders'], true)) {
    $tab = 'partners';
}
$accounts = bank_accounts();
$lastImp = q('SELECT account, MAX(date_to) d FROM bank_imports GROUP BY account ORDER BY account')->fetchAll();
$base = ['period' => $period, 'month' => $period === 'month' ? $month : '', 'account' => $acctF];
$bankUrl = fn(array $x) => 'bank.php?' . http_build_query(array_filter($x + $base));
$pageTitle = 'Bank check';
$active = 'bank';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head">
  <div><h1>Bank check <small class="muted">is each bill’s money in the bank?</small></h1>
    <p class="muted small">Upload the statement of each bank account (each week, or the last 30 days). Then go down the bills: the app finds the money-in line with the same amount (the bank drops the paise) from the bill’s day or just after — tick it, or say it was paid another way.
      <?php foreach ($lastImp as $li): ?><br><b><?= h($li['account']) ?></b> — statement up to <?= h(fmt_date($li['d'])) ?><?php endforeach; ?></p></div>
</div>
<?php if ($errors): ?><div class="alert err"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>

<details class="panel bank-up" <?= !$accounts ? 'open' : '' ?> id="upload">
  <summary><b>⬆ Upload a bank statement</b> <small class="muted">PDF (password too), Excel or CSV</small></summary>
  <div class="bank-up-body">
    <div class="grid-2">
      <label class="field"><span class="lbl">Statement file</span><input type="file" id="bankFile" accept=".pdf,.xlsx,.xls,.csv,application/pdf"></label>
      <label class="field" id="bankPwBox" hidden><span class="lbl">PDF password</span><input type="password" id="bankPw" autocomplete="off" placeholder="The statement’s password"></label>
    </div>
    <p class="small muted" style="margin:4px 0 10px">The file is read here in your browser — only the money-in lines (date, amount, details) are saved.</p>
    <button type="button" class="btn" id="bankRead">Read statement</button>
    <p class="small" id="bankMsg" role="status"></p>
    <form method="post" id="bankSave" hidden>
      <?= csrf_field() ?><input type="hidden" name="action" value="import"><input type="hidden" name="rows" id="bankRows"><input type="hidden" name="file_name" id="bankFileName">
      <?php foreach (['tab' => $tab, 'period' => $period, 'month' => $period === 'month' ? $month : ''] as $k => $v): ?><input type="hidden" name="<?= $k ?>" value="<?= h($v) ?>"><?php endforeach; ?>
      <label class="field"><span class="lbl">Bank account</span><input name="account" id="bankAcct" list="dl_bank_acct" required placeholder="e.g. Federal ••4780"></label>
      <datalist id="dl_bank_acct"><?php foreach ($accounts as $a): ?><option value="<?= h($a) ?>"><?php endforeach; ?></datalist>
      <div class="table-wrap"><table class="table compact" id="bankPrev"></table></div>
      <div class="status-btns"><button class="btn primary">💾 Save &amp; match</button></div>
    </form>
  </div>
</details>

<nav class="tabs" style="margin:14px 0">
  <?php if ($canOrders): ?><a class="<?= $tab === 'bills' ? 'on' : '' ?>" href="<?= h($bankUrl(['tab' => 'bills'])) ?>">🧾 Bills</a>
  <a class="<?= $tab === 'credits' ? 'on' : '' ?>" href="<?= h($bankUrl(['tab' => 'credits'])) ?>">🏦 Bank lines left over</a><?php endif; ?>
  <a class="<?= $tab === 'partners' ? 'on' : '' ?>" href="<?= h($bankUrl(['tab' => 'partners'])) ?>">🤝 Partner payments</a>
  <a class="<?= $tab === 'porders' ? 'on' : '' ?>" href="<?= h($bankUrl(['tab' => 'porders'])) ?>">📦 Partner orders &amp; wallets</a>
</nav>
<form method="get" class="inline-form bank-filter">
  <input type="hidden" name="tab" value="<?= h($tab) ?>">
  <select name="period" onchange="this.form.submit()"><?php foreach (['7' => 'Last 7 days', '30' => 'Last 30 days', 'month' => 'A month'] as $k => $l): ?><option value="<?= $k ?>" <?= $period === (string)$k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
  <?php if ($period === 'month'): ?><input type="month" name="month" value="<?= h($month) ?>" onchange="this.form.submit()"><?php endif; ?>
  <?php if ($accounts): ?><select name="account" onchange="this.form.submit()"><option value="">All accounts</option><?php foreach ($accounts as $a): ?><option <?= $acctF === $a ? 'selected' : '' ?>><?= h($a) ?></option><?php endforeach; ?></select><?php endif; ?>
  <noscript><button class="btn small">Show</button></noscript>
  <span class="small muted"><?= h(fmt_date($from)) ?> – <?= h(fmt_date($to)) ?></span>
</form>

<?php
$hidden = fn(int $id) => csrf_field() . '<input type="hidden" name="id" value="' . $id . '">' . implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $k . '" value="' . h((string)$v) . '">',
    ['tab', 'period', 'month', 'account_f', 'st', 'bf'], [$tab, $period, $period === 'month' ? $month : '', $acctF, $_GET['st'] ?? '', $_GET['bf'] ?? '']));
// a search picker: type an amount, name, UTR, bill no. … → tap the one it is. $kind lines | bills | ppays; the picked
// one fills id (a bank line) or value (a bill / partner payment); the rest is fixed here.
$picker = function (string $kind, array $fix, string $ph): string {
    $d = '';
    foreach ($fix as $k => $v) {
        $d .= ' data-' . $k . '="' . h((string)$v) . '"';
    }
    return '<div class="bank-search" data-kind="' . $kind . '"' . $d . '><div class="bank-search-bar"><input type="search" placeholder="' . h($ph) . '" data-bs-q aria-label="Search">'
        . ($kind === 'lines' ? '<label class="small"><input type="checkbox" data-bs-all> Show matched too</label>' : '')
        . '<button type="button" class="btn small" data-bs-go>🔍 Search</button></div><div class="bank-search-out" data-bs-out></div></div>';
};
$orderInfo = function (?int $oid): string {
    if (!$oid || !($o = get_order($oid))) {
        return '';
    }
    $b = order_auto_bill($oid);
    return '<a href="order.php?id=' . $oid . '"><b>' . h(order_no($oid)) . '</b></a> ' . h($o['customer_name'] ?: $o['ship_name']) . ' · ' . h(fmt_date($o['created_at'])) . ($b ? ' · bill ' . h(money((float)$b['total'])) : '');
};
?><template id="bankKeep"><?= $hidden(0) ?></template>
<?php
if ($tab === 'credits' && $canOrders):
    $st = in_array($_GET['st'] ?? 'open', ['auto', 'doubt', 'open', 'ignored', 'matched', 'all'], true) ? ($_GET['st'] ?? 'open') : 'open';
    $st = $st === 'all' ? '' : $st;
    $w = ["txn_date BETWEEN ? AND ?", "kind <> 'partner'"];
    $a = [$from, $to];
    if ($acctF !== '') { $w[] = 'account = ?'; $a[] = $acctF; }
    $counts = q('SELECT status, COUNT(*) FROM bank_txns WHERE ' . implode(' AND ', $w) . ' GROUP BY status', $a)->fetchAll(PDO::FETCH_KEY_PAIR);
    $partLeft = "(status = 'done' AND kind = 'order' AND amount - (SELECT IFNULL(SUM(x.amount), 0) FROM bank_allocs x WHERE x.txn_id = bank_txns.id) >= 1 AND EXISTS (SELECT 1 FROM bank_allocs y WHERE y.txn_id = bank_txns.id))";
    if ($st === 'matched') { $w[] = "status IN ('auto', 'done')"; } elseif ($st === 'open') { $w[] = "(status = 'open' OR $partLeft)"; } elseif ($st !== '') { $w[] = 'status = ?'; $a[] = $st; }
    $txns = q('SELECT * FROM bank_txns WHERE ' . implode(' AND ', $w) . ' ORDER BY txn_date DESC, id DESC LIMIT 500', $a)->fetchAll();
    // one payment for two orders: which bills each line paid, and what is left of it
    $allocs = [];
    if ($txns) {
        foreach (q('SELECT a.txn_id, a.amount, b.number FROM bank_allocs a JOIN bills b ON b.id = a.bill_id WHERE a.txn_id IN (' . implode(',', array_map(fn($x) => (int)$x['id'], $txns)) . ') ORDER BY a.id')->fetchAll() as $x) {
            $allocs[(int)$x['txn_id']][] = $x;
        }
    }
    $sum = fn(array $k) => array_sum(array_map(fn($x) => (int)($counts[$x] ?? 0), $k)); ?>
<nav class="chips bank-chips">
  <?php foreach (['open' => ['✗ No bill yet', $sum(['open'])], 'doubt' => ['? Guessed', $sum(['doubt'])], 'matched' => ['✓ Matched', $sum(['auto', 'done'])], 'ignored' => ['Not a bill', $sum(['ignored'])], '' => ['All', $sum(array_keys(BANK_STATUS))]] as $k => [$l, $n]): ?>
    <a class="<?= $st === $k ? 'on' : '' ?> <?= $k === 'doubt' && $n ? 'warn' : '' ?>" href="<?= h($bankUrl(['tab' => 'credits', 'st' => $k === '' ? 'all' : $k])) ?>"><?= $l ?> <b><?= $n ?></b></a>
  <?php endforeach; ?>
  <form method="post" style="display:inline"><?= $hidden(0) ?><input type="hidden" name="action" value="rematch"><button class="btn small ghost" title="Look again for orders made after the upload">↻ Match again</button></form>
</nav>
<p class="small muted">Money-in lines that no bill took. Usually other income (refunds, transfers) — mark it “Not a bill”, or pick the bill it paid.</p>
<input type="search" class="bank-find" placeholder="🔍 Amount, name, UTR, account or date" aria-label="Find a bank line" data-row-find>
<?php if (!$txns): ?><p class="empty"><?= $accounts ? 'Nothing left over for this period.' : 'Upload a bank statement to start.' ?></p><?php else: ?>
<section class="panel"><div class="table-wrap"><table class="table compact bank-table">
  <thead><tr><th>Date</th><th class="num">Amount</th><th>From (bank details)</th><th>Order</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($txns as $t): $sugg = in_array($t['status'], ['open', 'doubt'], true) ? bank_suggest_orders($t) : []; ?>
    <tr id="t<?= (int)$t['id'] ?>" class="bank-<?= h($t['status']) ?>" data-find="<?= h(mb_strtolower($t['particulars'] . ' ' . $t['ref'] . ' ' . $t['account'] . ' ' . $t['txn_date'] . ' ' . fmt_date($t['txn_date']) . ' ' . (float)$t['amount'] . ' ' . $t['note'] . ($t['order_id'] ? ' ' . order_no((int)$t['order_id']) : ''))) ?>">
      <td data-l="Date"><b><?= h(fmt_date($t['txn_date'])) ?></b><br><small class="muted"><?= h($t['txn_time']) ?> · <?= h($t['account']) ?></small></td>
      <td class="num" data-l="Amount"><b><?= h(money((float)$t['amount'])) ?></b></td>
      <td class="small wrap-cell" data-l="From"><?= h($t['particulars']) ?></td>
      <td data-l="Order"><span class="badge bank-st <?= h($t['status']) ?>"><?= h(BANK_STATUS[$t['status']] ?? $t['status']) ?></span>
        <?= $t['kind'] === 'order' ? ' ' . $orderInfo($t['order_id'] ? (int)$t['order_id'] : null) : '' ?>
        <?= $t['note'] !== '' ? '<br><small class="muted">' . h($t['note']) . '</small>' : '' ?>
        <?= $t['matched_by'] ? '<br><small class="muted">by ' . h(user_name((int)$t['matched_by'])) . '</small>' : '' ?>
        <?php $al = $allocs[(int)$t['id']] ?? []; $left = round((float)$t['amount'] - array_sum(array_map(fn($x) => (float)$x['amount'], $al)), 2);
          if ($al && (count($al) > 1 || $left >= 1)): ?>
          <br><small>Paid: <?= h(implode(' + ', array_map(fn($x) => 'Bill ' . $x['number'] . ' ' . money((float)$x['amount']), $al))) ?><?= $left >= 1 ? ' · <b class="warn-text">' . h(money($left)) . ' left</b>' : '' ?></small>
        <?php endif; ?></td>
      <td class="bank-acts">
        <?php if ($t['status'] === 'doubt' && $t['order_id']): ?>
          <form method="post"><?= $hidden((int)$t['id']) ?><button class="btn small primary" name="action" value="ok">✓ Yes, this order</button></form>
        <?php endif; ?>
        <?php if (in_array($t['status'], ['open', 'doubt'], true)): ?>
          <details class="bank-pick"><summary class="btn small"><?= $t['status'] === 'doubt' ? 'Another bill' : 'Choose bill' ?></summary>
            <div class="bank-pick-body">
              <?php foreach ($sugg as $c): ?>
                <form method="post"><?= $hidden((int)$t['id']) ?><input type="hidden" name="action" value="bill"><input type="hidden" name="value" value="<?= (int)$c['bill_id'] ?>">
                  <button class="bank-sugg <?= abs($c['amount'] - (float)$t['amount']) < 1 ? 'same' : '' ?>"><b><?= h($c['no']) ?></b><?= $c['order_id'] ? ' · ' . h(order_no($c['order_id'])) : '' ?><?= $c['cust'] !== '' ? ' · <span class="bank-cust">' . h($c['cust']) . '</span>' : '' ?> <?= h($c['name']) ?> · <?= h(money($c['amount'])) ?> · <?= h(fmt_date($c['date'])) ?></button></form>
              <?php endforeach; ?>
              <p class="small muted" style="margin:4px 0 0">Search bills — amount, bill no., customer no., name, order no.:</p>
              <?= $picker('bills', ['act' => 'bill', 'id' => (int)$t['id']], 'e.g. 1250 or C1322 or Rahul') ?>
              <p class="small muted" style="margin:4px 0 0">Or a partner’s wallet recharge:</p>
              <?= $picker('ppays', ['act' => 'partner', 'id' => (int)$t['id']], 'Partner name, amount or UTR') ?>
              <form method="post" class="inline-form"><?= $hidden((int)$t['id']) ?><input type="hidden" name="action" value="order">
                <input name="value" placeholder="Order no." size="10" required><button class="btn small">Match</button></form>
              <form method="post"><?= $hidden((int)$t['id']) ?><input type="hidden" name="action" value="ignore"><button class="btn small ghost">Not a bill</button></form>
            </div></details>
        <?php else: ?>
          <?php if ($t['status'] === 'done' && $t['kind'] === 'order' && ($allocs[(int)$t['id']] ?? []) && $left >= 1): ?>
            <details class="bank-pick"><summary class="btn small primary">Pick the other bill (<?= h(money($left)) ?> left)</summary>
              <div class="bank-pick-body"><p class="small muted" style="margin:0 0 4px">One payment for two orders: the rest goes to this bill.</p>
                <?= $picker('bills', ['act' => 'bill', 'id' => (int)$t['id']], 'e.g. 1250 or C1322 or Rahul') ?></div></details>
          <?php endif; ?>
          <form method="post"><?= $hidden((int)$t['id']) ?><button class="btn small ghost" name="action" value="reset" title="Undo the match">Undo</button></form>
        <?php endif; ?>
      </td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div></section>
<?php endif; ?>

<?php elseif ($tab === 'bills' && $canOrders):
    $list = bank_bills_check($from, $to, $acctF);
    $n = ['check' => 0, 'part' => 0, 'none' => 0, 'in' => 0, 'other' => 0];
    $tot = ['all' => 0, 'in' => 0];
    foreach ($list as $r) { $n[$r['st']]++; $tot['all'] += (float)$r['total']; if ($r['st'] === 'in' || $r['st'] === 'other') { $tot['in'] += (float)$r['total']; } }
    $order = ['check' => 0, 'part' => 1, 'none' => 2, 'in' => 3, 'other' => 4];
    usort($list, fn($a, $b) => $order[$a['st']] <=> $order[$b['st']] ?: strcmp($b['d'], $a['d']) ?: $b['id'] <=> $a['id']);
    $bf = in_array($_GET['bf'] ?? '', ['todo', 'in', 'other', 'all'], true) ? $_GET['bf'] : 'todo';
    // one payment for two orders: a line's share on this bill, or what is left of a line another bill already took
    $line = fn(array $t) => h(fmt_date($t['txn_date'])) . ' · <b>' . h(money((float)$t['amount'])) . '</b>'
        . (isset($t['left_of']) ? ' <span class="badge bank-st doubt">balance from another order</span> <small class="muted">left of a ' . h(money((float)$t['left_of'])) . ' payment · used for ' . h($t['used_for']) . '</small>'
            : (!empty($t['shared']) ? ' <small class="muted">of a ' . h(money((float)$t['whole'])) . ' payment' . ($t['left'] >= 1 ? ' · ' . h(money((float)$t['left'])) . ' still free for another bill' : ' · shared with another bill') . '</small>' : ''))
        . ' · ' . h($t['account']) . '<br><small class="muted">' . h(mb_substr($t['particulars'], 0, 70)) . '</small>';
    $billHidden = fn(int $tid, int $bid) => $hidden($tid) . '<input type="hidden" name="bill" value="' . $bid . '">';
    $ways = ['Cash', 'Another bank account', 'Adjusted / credit note', 'Not paid yet']; ?>
<p class="bank-sum"><b><?= count($list) ?></b> bills <small class="muted">(by their last payment date)</small> · <span class="warn-text">? <?= $n['check'] ?> to tick</span> · <span class="err-text">✗ <?= $n['none'] + $n['part'] ?> not (fully) in the bank</span> · <span class="ok-text">✓ <?= $n['in'] ?> in the bank</span><?= $n['other'] ? ' · ' . $n['other'] . ' paid another way' : '' ?>
  <br><small class="muted"><?= h(money($tot['in'])) ?> of <?= h(money($tot['all'])) ?> accounted for</small></p>
<div class="inline-form bank-bf">
  <nav class="chips"><?php foreach (['todo' => ['To do', $n['check'] + $n['part'] + $n['none']], 'in' => ['✓ In the bank', $n['in']], 'other' => ['Paid another way', $n['other']], 'all' => ['All', count($list)]] as $k => [$l, $c]): ?>
    <a class="<?= $bf === $k ? 'on' : '' ?>" href="<?= h($bankUrl(['tab' => 'bills', 'bf' => $k])) ?>"><?= $l ?> <b><?= $c ?></b></a><?php endforeach; ?></nav>
  <input type="search" class="bank-find" placeholder="🔍 Bill no., customer no., name or amount" aria-label="Find a bill" data-bank-find>
  <form method="post" style="display:inline"><?= $hidden(0) ?><input type="hidden" name="action" value="rematch"><button class="btn small ghost" title="Look again (bills made after the upload)">↻ Match again</button></form>
</div>
<?php $shown = array_filter($list, fn($r) => $bf === 'all' || ($bf === 'todo' ? in_array($r['st'], ['check', 'part', 'none'], true) : $r['st'] === $bf)); ?>
<?php if (!$list): ?><p class="empty">No bills to check in this period.</p><?php elseif (!$shown): ?><p class="empty"><?= $bf === 'todo' ? '✓ Every bill here is in the bank or marked.' : 'None here.' ?></p><?php else: ?>
<section class="panel bank-bills">
  <?php foreach ($shown as $r): $bid = (int)$r['id']; ?>
  <article class="bank-bill bank-b-<?= h($r['st']) ?>" id="b<?= $bid ?>" data-find="<?= h(strtolower($r['number'] . ' ' . ($r['order_id'] ? order_no((int)$r['order_id']) : '') . ' ' . $r['cust'] . ' ' . $r['name'] . ' ' . (float)$r['total'] . ' ' . number_format((float)$r['total']))) ?>">
    <div class="bank-bill-head">
      <div><b><?= h($r['number']) ?></b><?= $r['order_id'] ? ' · <a href="order.php?id=' . (int)$r['order_id'] . '">' . h(order_no((int)$r['order_id'])) . '</a>' : '' ?> <span class="muted">· <?= $r['d'] !== $r['made'] ? 'last paid ' . h(fmt_date($r['d'])) . ' · order ' . h(fmt_date($r['made'])) : h(fmt_date($r['d'])) ?></span>
        <br><?= $r['cust'] !== '' && $r['cust'] !== null ? '<span class="bank-cust">' . h($r['cust']) . '</span> ' : '' ?><span><?= h($r['name']) ?></span></div>
      <div class="bank-bill-amt"><?= h(money((float)$r['total'])) ?></div>
    </div>
    <div class="bank-bill-body">
    <?php if ($r['st'] === 'other'): ?>
      <div class="bank-found"><span class="badge bank-st done">✓ Paid another way</span> <span><?= h($r['mark']) ?></span>
        <form method="post"><?= $billHidden(0, $bid) ?><button class="btn small ghost" name="action" value="unmark">Undo</button></form></div>
    <?php else: ?>
      <?php if (count($r['parts']) > 1): ?><p class="bank-q"><?= count(array_filter($r['parts'], fn($pt) => empty($pt['rest']) && empty($pt['extra']))) ?> payments typed in the ERP · <?= h(money($r['found'])) ?> of <?= h(money((float)$r['total'])) ?> found<?= $r['left'] >= 1 ? ' · <span class="err-text">' . h(money($r['left'])) . ' still to find</span>' : '' ?></p><?php endif; ?>
      <?php if ($r['over']): ?><p class="bank-warn">⚠ Payments typed on this bill add up to <b><?= h(money($r['typed_all'])) ?></b> — more than the bill (<?= h(money((float)$r['total'])) ?>). <?= h(money((float)$r['over'][0]['amount'])) ?> looks typed twice — <a href="bill.php?id=<?= $bid ?>">check the bill’s payments</a>.</p><?php endif; ?>
      <?php foreach ($r['parts'] as $pt): ?>
      <div class="bank-part<?= $pt['line'] || $pt['cash'] ? ' done' : '' ?>">
        <div class="bank-part-head"><b><?= h(money($pt['amount'])) ?></b> <small class="muted"><?= h($pt['label']) ?></small></div>
        <?php if ($pt['cash']): ?>
          <div class="bank-found"><span class="badge bank-st done">✓ Cash</span> <small class="muted">not in the bank</small></div>
        <?php elseif ($pt['line']): $t = $pt['line']; ?>
          <div class="bank-found"><span class="badge bank-st auto">✓ In the bank</span> <span><?= $line($t) ?></span>
            <form method="post"><?= $billHidden((int)$t['id'], $bid) ?><button class="btn small ghost" name="action" value="free" title="Not this bank line">Undo</button></form></div>
        <?php elseif ($r['left'] < 1): ?>
          <div class="bank-found"><small class="muted">covered by the lines above</small></div>
        <?php elseif ($pt['sugg']): ?>
          <p class="bank-q"><?= count($pt['sugg']) > 1 ? 'Which bank line is it?' : 'Is this the money' . (count($r['parts']) > 1 ? ' for this part?' : ' for this bill?') ?></p>
          <?php foreach ($pt['sugg'] as $k => $t): ?>
            <form method="post" class="bank-cand<?= $k === 0 ? ' best' : '' ?>"><?= $billHidden((int)$t['id'], $bid) ?><input type="hidden" name="value" value="<?= $bid ?>">
              <button class="bank-sugg same" name="action" value="bill"><span class="bank-tick">✓</span><span><?= $line($t) ?><?= $t['hit'] ? ' <small class="ok-text">name matches</small>' : '' ?><?= $t['days'] ? ' <small class="muted">' . h(abs($t['days']) . ' day' . (abs($t['days']) === 1 ? '' : 's') . ($t['days'] < 0 ? ' before' : ' after')) . '</small>' : '' ?></span></button></form>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="bank-found"><span class="badge bank-st open">✗ Not in the bank</span> <small class="muted">no line of <?= h(money($pt['amount'])) ?> from 2 weeks before to a week after</small></div>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
      <?php if ($r['left'] >= 1): ?>
      <details class="bank-pick"><summary class="btn small ghost"><?= $r['st'] === 'check' ? 'None of these' : 'Find it' ?></summary>
        <div class="bank-pick-body">
          <?php if ($r['near']): ?><p class="small muted" style="margin:0">Other money-in lines around then (nearest to <?= h(money($r['left'])) ?> first) — a split payment can be any amount:</p>
            <?php foreach ($r['near'] as $t): ?><form method="post"><?= $billHidden((int)$t['id'], $bid) ?><input type="hidden" name="value" value="<?= $bid ?>">
              <button class="bank-sugg" name="action" value="bill"><?= $line($t) ?></button></form><?php endforeach; ?>
          <?php endif; ?>
          <p class="small muted" style="margin:6px 0 0">Not there? Search every bank line:</p>
          <?= $picker('lines', ['act' => 'bill', 'value' => $bid, 'bill' => $bid], 'Amount, name, UTR or date (2026-12-03)') ?>
          <form method="post" class="inline-form bank-way"><?= $billHidden(0, $bid) ?><input type="hidden" name="action" value="mark">
            <label class="small">Paid another way <select name="note" onchange="this.form.querySelector('[name=other]').hidden = this.value !== 'Other'"><?php foreach ($ways as $w0): ?><option><?= h($w0) ?></option><?php endforeach; ?><option>Other</option></select></label>
            <input name="other" placeholder="How?" maxlength="200" hidden><button class="btn small">Save</button></form>
        </div></details>
      <?php endif; ?>
    <?php endif; ?>
    </div>
  </article>
  <?php endforeach; ?>
</section>
<script>(function () {
  var f = document.querySelector('[data-bank-find]'); if (!f) return;
  f.addEventListener('input', function () { var q = f.value.trim().toLowerCase().replace(/[₹,]/g, '');
    [].forEach.call(document.querySelectorAll('.bank-bill'), function (a) { a.hidden = q !== '' && a.dataset.find.replace(/,/g, '').indexOf(q) < 0; }); });
})();</script>
<?php endif; ?>

<?php elseif ($tab === 'porders'):
    // Partner orders are paid from the partner's wallet (their recharges), not by bank lines: they are checked here, not under Bills.
    require_once __DIR__ . '/inc/partners.php';
    $wallets = bank_partner_wallets();
    $pos = q("SELECT po.*, p.name pname, b.number bill_no, b.total, b.paid FROM partner_orders po JOIN partners p ON p.id = po.partner_id
              LEFT JOIN bills b ON b.id = po.bill_id WHERE DATE(po.created_at) BETWEEN ? AND ? ORDER BY po.created_at DESC, po.id DESC LIMIT 500", [$from, $to])->fetchAll(); ?>
<p class="small muted">Orders partners send from the partner app are paid from their wallet (the money they recharged), so they are not in Bills. What is left in a wallet stays that partner’s — it is never matched to another bill.</p>
<h2 class="pm-h">Wallets</h2>
<?php if (!$wallets): ?><p class="empty">No partner money yet.</p><?php else: ?>
<input type="search" class="bank-find" placeholder="🔍 Partner name or customer ID" aria-label="Find a partner" data-row-find="wallets">
<section class="panel"><div class="table-wrap"><table class="table compact bank-table" data-find-table="wallets">
  <thead><tr><th>Partner</th><th class="num">Recharged</th><th class="num">Of that in the bank</th><th class="num">COD / credits</th><th class="num">Orders</th><th class="num">Paid out</th><th class="num">Wallet left</th></tr></thead>
  <tbody>
  <?php foreach ($wallets as $w): ?>
    <tr data-find="<?= h(mb_strtolower($w['name'] . ' ' . $w['code'] . ' ' . $w['balance'])) ?>">
      <td data-l="Partner"><b><?= h($w['name']) ?></b> <small class="muted"><?= h($w['code']) ?></small><?= $w['pending'] > 0 ? '<br><small class="warn-text">' . h(money($w['pending'])) . ' recharge not confirmed yet</small>' : '' ?></td>
      <td class="num" data-l="Recharged"><?= h(money($w['paid'])) ?></td>
      <td class="num" data-l="In the bank"><?= $w['paid'] > 0 ? '<span class="' . ($w['in_bank'] >= $w['paid'] - 1 ? 'ok-text' : 'warn-text') . '">' . h(money($w['in_bank'])) . '</span>' : '—' ?></td>
      <td class="num" data-l="COD / credits"><?= $w['other_in'] ? h(money($w['other_in'])) : '—' ?></td>
      <td class="num" data-l="Orders"><?= h(money($w['orders'])) ?></td>
      <td class="num" data-l="Paid out"><?= $w['other_out'] ? h(money($w['other_out'])) : '—' ?></td>
      <td class="num" data-l="Wallet left"><b class="<?= $w['balance'] < 0 ? 'err-text' : 'ok-text' ?>"><?= h(money($w['balance'])) ?></b><?= $w['balance'] < 0 ? '<br><small class="err-text">they owe</small>' : '' ?><?= $w['held'] > 0 ? '<br><small class="muted">' . h(money($w['held'])) . ' held for waiting orders</small>' : '' ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div></section>
<?php endif; ?>
<h2 class="pm-h">Partner orders <small class="muted"><?= count($pos) ?> in this period</small></h2>
<?php if (!$pos): ?><p class="empty">No partner orders in this period.</p><?php else: ?>
<input type="search" class="bank-find" placeholder="🔍 Partner, order no., customer, amount or date" aria-label="Find a partner order" data-row-find="porders">
<section class="panel"><div class="table-wrap"><table class="table compact bank-table" data-find-table="porders">
  <thead><tr><th>Date</th><th>Partner</th><th>Order</th><th>Status</th><th class="num">Bill</th><th class="num">Paid from wallet</th></tr></thead>
  <tbody>
  <?php foreach ($pos as $po): $tot = (float)($po['total'] ?? 0); $paid = (float)($po['paid'] ?? 0); ?>
    <tr data-find="<?= h(mb_strtolower($po['pname'] . ' ' . $po['ref'] . ' ' . $po['ship_name'] . ' ' . $po['ship_phone'] . ' ' . ($po['bill_no'] ?? '') . ' ' . $tot . ' ' . fmt_date($po['created_at']) . ' ' . substr($po['created_at'], 0, 10) . ($po['order_id'] ? ' ' . order_no((int)$po['order_id']) : ''))) ?>">
      <td data-l="Date"><?= h(fmt_date($po['created_at'])) ?></td>
      <td data-l="Partner"><b><?= h($po['pname']) ?></b></td>
      <td data-l="Order"><?= h($po['ref']) ?><?= $po['order_id'] ? ' · <a href="order.php?id=' . (int)$po['order_id'] . '">' . h(order_no((int)$po['order_id'])) . '</a>' : '' ?><br><small class="muted"><?= h($po['ship_name']) ?><?= $po['payment_type'] === 'cod' ? ' · COD ' . h(money((float)$po['cod_amount'])) : '' ?></small></td>
      <td data-l="Status"><span class="badge"><?= h(PARTNER_STATUS[$po['status']] ?? $po['status']) ?></span></td>
      <td class="num" data-l="Bill"><?= $po['bill_no'] ? h(money($tot)) . '<br><small class="muted">' . h($po['bill_no']) . '</small>' : '<span class="muted">—</span>' ?></td>
      <td class="num" data-l="Paid from wallet"><?= $po['bill_no'] ? ($paid >= $tot - 0.5 ? '<span class="badge bank-st auto">✓ Paid</span>' : '<span class="err-text">' . h(money($paid)) . '</span><br><small class="err-text">' . h(money($tot - $paid)) . ' due</small>') : '<span class="muted">—</span>' ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div></section>
<?php endif; ?>

<?php else: // partners
    $pays = q("SELECT l.*, p.name pname FROM partner_ledger l JOIN partners p ON p.id = l.partner_id WHERE l.kind = 'payment' AND l.status <> 'rejected' AND DATE(l.created_at) BETWEEN ? AND ? ORDER BY l.created_at DESC", [$from, $to])->fetchAll();
    $byLedger = [];
    foreach (q("SELECT * FROM bank_txns WHERE ledger_id IS NOT NULL AND status IN ('auto', 'done', 'doubt')")->fetchAll() as $t) {
        $byLedger[(int)$t['ledger_id']] = $t;
    }
    $pOpen = q("SELECT * FROM bank_txns WHERE txn_date BETWEEN ? AND ? AND status IN ('open', 'doubt') AND (kind = 'partner' OR kind = '')" . ($acctF !== '' ? ' AND account = ?' : '') . ' ORDER BY txn_date DESC', array_merge([$from, $to], $acctF !== '' ? [$acctF] : []))->fetchAll(); ?>
<p class="bank-sum"><b><?= count($pays) ?></b> partner payments · <span class="ok-text">✓ <?= count(array_filter($pays, fn($l) => isset($byLedger[(int)$l['id']]) && in_array($byLedger[(int)$l['id']]['status'], BANK_MATCHED, true))) ?> in the bank</span></p>
<?php if (!$pays): ?><p class="empty">No partner payments in this period.</p><?php else: ?>
<input type="search" class="bank-find" placeholder="🔍 Partner, amount, UTR or date" aria-label="Find a partner payment" data-row-find>
<section class="panel"><div class="table-wrap"><table class="table compact bank-table">
  <thead><tr><th>Partner</th><th>Sent</th><th class="num">Amount</th><th>Money in the bank</th></tr></thead>
  <tbody>
  <?php foreach ($pays as $l): $t = $byLedger[(int)$l['id']] ?? null; $in = $t && in_array($t['status'], BANK_MATCHED, true); ?>
    <tr class="<?= $in ? 'bank-auto' : ($t ? 'bank-doubt' : 'bank-open') ?>" data-find="<?= h(mb_strtolower($l['pname'] . ' ' . $l['ref'] . ' ' . (float)$l['amount'] . ' ' . fmt_date($l['created_at']) . ' ' . substr($l['created_at'], 0, 10))) ?>">
      <td data-l="Partner"><b><?= h($l['pname']) ?></b><?= $l['ref'] !== '' ? '<br><small class="muted">UTR ' . h($l['ref']) . '</small>' : '' ?><?= $l['status'] === 'pending' ? ' <span class="badge">not confirmed</span>' : '' ?></td>
      <td data-l="Sent"><?= h(fmt_date($l['created_at'])) ?></td>
      <td class="num" data-l="Amount"><?= h(money((float)$l['amount'])) ?></td>
      <td data-l="Bank"><?php if ($t): ?><span class="badge bank-st <?= $in ? 'auto' : 'doubt' ?>"><?= $in ? '✓ In the bank' : '? Check' ?></span> <?= h(money((float)$t['amount'])) ?> · <?= h(fmt_date($t['txn_date'])) ?> · <?= h($t['account']) ?>
          <?php if (!$in): ?><form method="post" style="display:inline"><?= $hidden((int)$t['id']) ?><button class="btn small primary" name="action" value="ok">✓ Yes</button></form><?php endif; ?>
        <?php else: ?><span class="badge bank-st open">✗ Not found</span>
          <?php $same = array_filter($pOpen, fn($x) => bank_amount_ok((float)$x['amount'], (float)$l['amount'])); ?>
            <details class="bank-pick"><summary class="btn small"><?= $same ? 'Choose bank line' : 'Find it' ?></summary><div class="bank-pick-body">
              <?php foreach ($same as $x): ?><form method="post"><?= $hidden((int)$x['id']) ?><input type="hidden" name="action" value="partner"><input type="hidden" name="value" value="<?= (int)$l['id'] ?>">
                <button class="bank-sugg same"><?= h(fmt_date($x['txn_date'])) ?> · <?= h(money((float)$x['amount'])) ?> · <?= h(mb_substr($x['particulars'], 0, 60)) ?></button></form><?php endforeach; ?>
              <p class="small muted" style="margin:4px 0 0"><?= $same ? 'Not these? ' : '' ?>Search every bank line:</p>
              <?= $picker('lines', ['act' => 'partner', 'value' => (int)$l['id']], 'Amount, name, UTR or date (2026-12-03)') ?>
            </div></details>
        <?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div></section>
<?php endif; ?>
<?php endif; ?>

<script>(function () {
  // search boxes on each tab: rows that hold every typed word stay (amount without ₹ or commas)
  [].forEach.call(document.querySelectorAll('[data-row-find]'), function (f) {
    var tb = f.getAttribute('data-row-find') ? document.querySelector('[data-find-table="' + f.getAttribute('data-row-find') + '"]') : document.querySelector('.bank-table');
    if (!tb) return;
    f.addEventListener('input', function () {
      var words = f.value.toLowerCase().replace(/[₹,]/g, '').split(/\s+/).filter(Boolean);
      [].forEach.call(tb.querySelectorAll('tbody tr[data-find]'), function (tr) { var t = tr.dataset.find.replace(/,/g, ''); tr.hidden = !words.every(function (w) { return t.indexOf(w) >= 0; }); });
    });
  });
  // pickers: search bank lines / bills / partner payments on the server, tap one to match it
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  var rs = function (v) { return '₹' + (+v).toLocaleString('en-IN', { maximumFractionDigits: 2 }); };
  function row(kind, x) {
    if (kind === 'lines') return '<button type="button" class="bank-sugg' + (x.free ? '' : ' used') + '" data-pick="' + x.id + '"' + (x.free ? '' : ' disabled') + '>'
      + (x.free ? '' : '<span class="badge bank-st auto">✓ ' + esc(x.used) + '</span> ') + esc(x.date) + ' · <b>' + rs(x.left !== null && x.left !== undefined ? x.left : x.amount) + '</b>'
      + (x.left !== null && x.left !== undefined ? ' <span class="badge bank-st doubt">balance from another order</span> <small class="muted">left of a ' + rs(x.amount) + ' payment · ' + esc(x.left_used) + '</small>' : '') + ' · ' + esc(x.account)
      + '<br><small class="muted">' + esc(x.particulars) + '</small></button>';
    if (kind === 'bills') return '<button type="button" class="bank-sugg" data-pick="' + x.id + '"><b>' + esc(x.number) + '</b>' + (x.order ? ' · ' + esc(x.order) : '')
      + (x.cust ? ' · <span class="bank-cust">' + esc(x.cust) + '</span>' : '') + ' ' + esc(x.name) + ' · <b>' + rs(x.total) + '</b> · ' + esc(x.date)
      + (x.full ? ' <span class="badge bank-st auto">✓ in the bank</span>' : x.inbank > 0 ? ' <small class="muted">' + rs(x.inbank) + ' found</small>' : '') + '</button>';
    return '<button type="button" class="bank-sugg" data-pick="' + x.id + '"><b>' + esc(x.partner) + '</b> · <b>' + rs(x.amount) + '</b> · ' + esc(x.date) + (x.ref ? ' · UTR ' + esc(x.ref) : '')
      + (x.inbank ? ' <span class="badge bank-st auto">✓ in the bank</span>' : '') + (x.confirmed ? '' : ' <small class="muted">not confirmed</small>') + '</button>';
  }
  function search(box) {
    var q = box.querySelector('[data-bs-q]').value, all = box.querySelector('[data-bs-all]'), out = box.querySelector('[data-bs-out]'), kind = box.dataset.kind;
    out.innerHTML = '<p class="small muted">Searching…</p>';
    fetch('bank.php?ajax=' + kind + '&q=' + encodeURIComponent(q) + (all && all.checked ? '&all=1' : ''), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (list) {
      out.innerHTML = list.length ? list.map(function (x) { return row(kind, x); }).join('') : '<p class="small muted">Nothing found' + (all && !all.checked && kind === 'lines' ? ' — tick “Show matched too” to see lines already matched' : '') + '.</p>';
    }, function () { out.innerHTML = '<p class="small err-text">Could not search — check the connection.</p>'; });
  }
  document.addEventListener('click', function (e) {
    var go = e.target.closest('[data-bs-go]'); if (go) { search(go.closest('.bank-search')); return; }
    var pk = e.target.closest('[data-pick]'); if (!pk || pk.disabled) return;
    var box = pk.closest('.bank-search'), d = box.dataset, f = document.createElement('form');
    f.method = 'post'; f.appendChild(document.getElementById('bankKeep').content.cloneNode(true));
    var set = function (n, v) { var i = f.querySelector('[name="' + n + '"]'); if (!i) { i = document.createElement('input'); i.type = 'hidden'; i.name = n; f.appendChild(i); } i.value = v; };
    set('action', d.act);
    if (d.kind === 'lines') { set('id', pk.dataset.pick); set('value', d.value); } else { set('id', d.id); set('value', pk.dataset.pick); }
    if (d.bill) set('bill', d.bill);
    document.body.appendChild(f); f.submit();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.matches('[data-bs-q]')) { e.preventDefault(); search(e.target.closest('.bank-search')); } });
  document.addEventListener('change', function (e) { if (e.target.matches('[data-bs-all]')) search(e.target.closest('.bank-search')); });
  // a picker shows the latest free lines as soon as it is opened
  document.addEventListener('toggle', function (e) { if (e.target.open) [].forEach.call(e.target.querySelectorAll('.bank-search'), function (b) { if (!b.dataset.done) { b.dataset.done = 1; search(b); } }); }, true);
})();</script>
<script>window.BANK_PDFJS = <?= json_encode(base_url('assets/studio/pdfjs/')) ?>; window.BANK_XLSX = <?= json_encode(asset('assets/vendor/xlsx.full.min.js')) ?>;</script>
<script src="<?= h(asset('assets/bank.js')) ?>"></script>
<script>(function () {
  var file = document.getElementById('bankFile'), pwBox = document.getElementById('bankPwBox'), pw = document.getElementById('bankPw'), msg = document.getElementById('bankMsg');
  var form = document.getElementById('bankSave'), prev = document.getElementById('bankPrev'), acct = document.getElementById('bankAcct');
  var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  var rs = function (v) { return '₹' + (+v).toLocaleString('en-IN', { maximumFractionDigits: 2 }); };
  function read() {
    var f = file.files[0]; if (!f) { msg.textContent = 'Choose the statement file first.'; return; }
    msg.textContent = 'Reading…'; form.hidden = true;
    LoomaBank.read(f, pw.value).then(function (r) {
      var cr = r.rows.filter(function (x) { return x.dir === 'C'; });
      msg.innerHTML = '✓ <b>' + r.rows.length + '</b> lines read — <b>' + cr.length + ' money in</b> (' + rs(cr.reduce(function (a, x) { return a + x.amount; }, 0)) + '), ' + (r.rows.length - cr.length) + ' money out (not saved) · ' + esc(r.from) + ' to ' + esc(r.to);
      if (r.account && !acct.value) acct.value = r.account;
      prev.innerHTML = '<thead><tr><th>Date</th><th class="num">Money in</th><th>Details</th></tr></thead><tbody>' + cr.slice(0, 200).map(function (x) {
        return '<tr><td>' + esc(x.date) + ' <small class="muted">' + esc(x.time) + '</small></td><td class="num">' + rs(x.amount) + '</td><td class="small">' + esc(x.particulars) + '</td></tr>'; }).join('') + '</tbody>';
      document.getElementById('bankRows').value = JSON.stringify(cr);
      document.getElementById('bankFileName').value = f.name;
      form.hidden = !cr.length;
    }, function (e) { msg.textContent = e.message; if (e.password) { pwBox.hidden = false; pw.focus(); } });
  }
  document.getElementById('bankRead').addEventListener('click', read);
  file.addEventListener('change', function () { pw.value = ''; pwBox.hidden = true; read(); });
  pw.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); read(); } });
})();</script>
<?php require __DIR__ . '/inc/footer.php'; ?>
