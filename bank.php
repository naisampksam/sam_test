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
        $err = bank_decide((int)($_POST['id'] ?? 0), $act, (string)($_POST['value'] ?? ''));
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
$tab = ($_GET['tab'] ?? '') === 'orders' ? 'bills' : (in_array($_GET['tab'] ?? '', ['credits', 'bills', 'partners'], true) ? $_GET['tab'] : ($canOrders ? 'bills' : 'partners'));
if (!$canOrders && $tab !== 'partners') {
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
$orderInfo = function (?int $oid): string {
    if (!$oid || !($o = get_order($oid))) {
        return '';
    }
    $b = order_auto_bill($oid);
    return '<a href="order.php?id=' . $oid . '"><b>' . h(order_no($oid)) . '</b></a> ' . h($o['customer_name'] ?: $o['ship_name']) . ' · ' . h(fmt_date($o['created_at'])) . ($b ? ' · bill ' . h(money((float)$b['total'])) : '');
};
if ($tab === 'credits' && $canOrders):
    $st = in_array($_GET['st'] ?? 'open', ['auto', 'doubt', 'open', 'ignored', 'matched', 'all'], true) ? ($_GET['st'] ?? 'open') : 'open';
    $st = $st === 'all' ? '' : $st;
    $w = ["txn_date BETWEEN ? AND ?", "kind <> 'partner'"];
    $a = [$from, $to];
    if ($acctF !== '') { $w[] = 'account = ?'; $a[] = $acctF; }
    $counts = q('SELECT status, COUNT(*) FROM bank_txns WHERE ' . implode(' AND ', $w) . ' GROUP BY status', $a)->fetchAll(PDO::FETCH_KEY_PAIR);
    if ($st === 'matched') { $w[] = "status IN ('auto', 'done')"; } elseif ($st !== '') { $w[] = 'status = ?'; $a[] = $st; }
    $txns = q('SELECT * FROM bank_txns WHERE ' . implode(' AND ', $w) . ' ORDER BY txn_date DESC, id DESC LIMIT 500', $a)->fetchAll();
    $sum = fn(array $k) => array_sum(array_map(fn($x) => (int)($counts[$x] ?? 0), $k)); ?>
<nav class="chips bank-chips">
  <?php foreach (['open' => ['✗ No bill yet', $sum(['open'])], 'doubt' => ['? Guessed', $sum(['doubt'])], 'matched' => ['✓ Matched', $sum(['auto', 'done'])], 'ignored' => ['Not a bill', $sum(['ignored'])], '' => ['All', $sum(array_keys(BANK_STATUS))]] as $k => [$l, $n]): ?>
    <a class="<?= $st === $k ? 'on' : '' ?> <?= $k === 'doubt' && $n ? 'warn' : '' ?>" href="<?= h($bankUrl(['tab' => 'credits', 'st' => $k === '' ? 'all' : $k])) ?>"><?= $l ?> <b><?= $n ?></b></a>
  <?php endforeach; ?>
  <form method="post" style="display:inline"><?= $hidden(0) ?><input type="hidden" name="action" value="rematch"><button class="btn small ghost" title="Look again for orders made after the upload">↻ Match again</button></form>
</nav>
<p class="small muted">Money-in lines that no bill took. Usually other income (refunds, transfers) — mark it “Not a bill”, or pick the bill it paid.</p>
<?php if (!$txns): ?><p class="empty"><?= $accounts ? 'Nothing left over for this period.' : 'Upload a bank statement to start.' ?></p><?php else: ?>
<section class="panel"><div class="table-wrap"><table class="table compact bank-table">
  <thead><tr><th>Date</th><th class="num">Amount</th><th>From (bank details)</th><th>Order</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($txns as $t): $sugg = in_array($t['status'], ['open', 'doubt'], true) ? bank_suggest_orders($t) : []; ?>
    <tr id="t<?= (int)$t['id'] ?>" class="bank-<?= h($t['status']) ?>">
      <td data-l="Date"><b><?= h(fmt_date($t['txn_date'])) ?></b><br><small class="muted"><?= h($t['txn_time']) ?> · <?= h($t['account']) ?></small></td>
      <td class="num" data-l="Amount"><b><?= h(money((float)$t['amount'])) ?></b></td>
      <td class="small wrap-cell" data-l="From"><?= h($t['particulars']) ?></td>
      <td data-l="Order"><span class="badge bank-st <?= h($t['status']) ?>"><?= h(BANK_STATUS[$t['status']] ?? $t['status']) ?></span>
        <?= $t['kind'] === 'order' ? ' ' . $orderInfo($t['order_id'] ? (int)$t['order_id'] : null) : '' ?>
        <?= $t['note'] !== '' ? '<br><small class="muted">' . h($t['note']) . '</small>' : '' ?>
        <?= $t['matched_by'] ? '<br><small class="muted">by ' . h(user_name((int)$t['matched_by'])) . '</small>' : '' ?></td>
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
              <form method="post" class="inline-form"><?= $hidden((int)$t['id']) ?><input type="hidden" name="action" value="order">
                <input name="value" placeholder="Order no." size="10" required><button class="btn small">Match</button></form>
              <form method="post"><?= $hidden((int)$t['id']) ?><input type="hidden" name="action" value="ignore"><button class="btn small ghost">Not a bill</button></form>
            </div></details>
        <?php else: ?>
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
    $line = fn(array $t) => h(fmt_date($t['txn_date'])) . ' · <b>' . h(money((float)$t['amount'])) . '</b> · ' . h($t['account']) . '<br><small class="muted">' . h(mb_substr($t['particulars'], 0, 70)) . '</small>';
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

<?php else: // partners
    $pays = q("SELECT l.*, p.name pname FROM partner_ledger l JOIN partners p ON p.id = l.partner_id WHERE l.kind = 'payment' AND l.status <> 'rejected' AND DATE(l.created_at) BETWEEN ? AND ? ORDER BY l.created_at DESC", [$from, $to])->fetchAll();
    $byLedger = [];
    foreach (q("SELECT * FROM bank_txns WHERE ledger_id IS NOT NULL AND status IN ('auto', 'done', 'doubt')")->fetchAll() as $t) {
        $byLedger[(int)$t['ledger_id']] = $t;
    }
    $pOpen = q("SELECT * FROM bank_txns WHERE txn_date BETWEEN ? AND ? AND status IN ('open', 'doubt') AND (kind = 'partner' OR kind = '')" . ($acctF !== '' ? ' AND account = ?' : '') . ' ORDER BY txn_date DESC', array_merge([$from, $to], $acctF !== '' ? [$acctF] : []))->fetchAll(); ?>
<p class="bank-sum"><b><?= count($pays) ?></b> partner payments · <span class="ok-text">✓ <?= count(array_filter($pays, fn($l) => isset($byLedger[(int)$l['id']]) && in_array($byLedger[(int)$l['id']]['status'], BANK_MATCHED, true))) ?> in the bank</span></p>
<?php if (!$pays): ?><p class="empty">No partner payments in this period.</p><?php else: ?>
<section class="panel"><div class="table-wrap"><table class="table compact bank-table">
  <thead><tr><th>Partner</th><th>Sent</th><th class="num">Amount</th><th>Money in the bank</th></tr></thead>
  <tbody>
  <?php foreach ($pays as $l): $t = $byLedger[(int)$l['id']] ?? null; $in = $t && in_array($t['status'], BANK_MATCHED, true); ?>
    <tr class="<?= $in ? 'bank-auto' : ($t ? 'bank-doubt' : 'bank-open') ?>">
      <td data-l="Partner"><b><?= h($l['pname']) ?></b><?= $l['ref'] !== '' ? '<br><small class="muted">UTR ' . h($l['ref']) . '</small>' : '' ?><?= $l['status'] === 'pending' ? ' <span class="badge">not confirmed</span>' : '' ?></td>
      <td data-l="Sent"><?= h(fmt_date($l['created_at'])) ?></td>
      <td class="num" data-l="Amount"><?= h(money((float)$l['amount'])) ?></td>
      <td data-l="Bank"><?php if ($t): ?><span class="badge bank-st <?= $in ? 'auto' : 'doubt' ?>"><?= $in ? '✓ In the bank' : '? Check' ?></span> <?= h(money((float)$t['amount'])) ?> · <?= h(fmt_date($t['txn_date'])) ?> · <?= h($t['account']) ?>
          <?php if (!$in): ?><form method="post" style="display:inline"><?= $hidden((int)$t['id']) ?><button class="btn small primary" name="action" value="ok">✓ Yes</button></form><?php endif; ?>
        <?php else: ?><span class="badge bank-st open">✗ Not found</span>
          <?php $same = array_filter($pOpen, fn($x) => bank_amount_ok((float)$x['amount'], (float)$l['amount'])); if ($same): ?>
            <details class="bank-pick"><summary class="btn small">Choose bank line</summary><div class="bank-pick-body">
              <?php foreach ($same as $x): ?><form method="post"><?= $hidden((int)$x['id']) ?><input type="hidden" name="action" value="partner"><input type="hidden" name="value" value="<?= (int)$l['id'] ?>">
                <button class="bank-sugg same"><?= h(fmt_date($x['txn_date'])) ?> · <?= h(money((float)$x['amount'])) ?> · <?= h(mb_substr($x['particulars'], 0, 60)) ?></button></form><?php endforeach; ?>
            </div></details>
          <?php endif; ?>
        <?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div></section>
<?php endif; ?>
<?php endif; ?>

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
