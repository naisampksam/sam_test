<?php
// Bank check: upload the bank statements (each week, or the last 30 days) and see which money came in for which order
// — and which orders' money is not in the bank yet. Partner wallet payments are matched on their own.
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
    'month' => $_POST['month'] ?? $_GET['month'] ?? '', 'account' => $_POST['account_f'] ?? $_GET['account'] ?? '', 'st' => $_POST['st'] ?? $_GET['st'] ?? '']));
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
    } elseif (in_array($act, ['ok', 'order', 'partner', 'ignore', 'reset'], true)) {
        $err = bank_decide((int)($_POST['id'] ?? 0), $act, (string)($_POST['value'] ?? ''));
        flash($err ?? ['ok' => '✓ Checked.', 'order' => '✓ Matched to the order.', 'partner' => '✓ Matched to the partner payment.', 'ignore' => 'Marked: not an order payment.', 'reset' => 'Back to not matched.'][$act], $err ? 'err' : 'ok');
        redirect('bank.php?' . $keep() . '#t' . (int)($_POST['id'] ?? 0));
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
$tab = in_array($_GET['tab'] ?? '', ['credits', 'orders', 'partners'], true) ? $_GET['tab'] : ($canOrders ? 'credits' : 'partners');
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
  <div><h1>Bank check <small class="muted">money in the bank ↔ orders</small></h1>
    <p class="muted small">Upload the bank statement each week (or the last 30 days). Each money-in line is matched to its order: same amount (the bank drops the paise) and the order made that day or the day before.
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
  <?php if ($canOrders): ?><a class="<?= $tab === 'credits' ? 'on' : '' ?>" href="<?= h($bankUrl(['tab' => 'credits'])) ?>">🏦 Money in</a>
  <a class="<?= $tab === 'orders' ? 'on' : '' ?>" href="<?= h($bankUrl(['tab' => 'orders'])) ?>">🧾 Orders</a><?php endif; ?>
  <a class="<?= $tab === 'partners' ? 'on' : '' ?>" href="<?= h($bankUrl(['tab' => 'partners'])) ?>">🤝 Partner payments</a>
</nav>
<form method="get" class="inline-form bank-filter">
  <input type="hidden" name="tab" value="<?= h($tab) ?>">
  <select name="period" onchange="this.form.submit()"><?php foreach (['7' => 'Last 7 days', '30' => 'Last 30 days', 'month' => 'A month'] as $k => $l): ?><option value="<?= $k ?>" <?= $period === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
  <?php if ($period === 'month'): ?><input type="month" name="month" value="<?= h($month) ?>" onchange="this.form.submit()"><?php endif; ?>
  <?php if ($accounts): ?><select name="account" onchange="this.form.submit()"><option value="">All accounts</option><?php foreach ($accounts as $a): ?><option <?= $acctF === $a ? 'selected' : '' ?>><?= h($a) ?></option><?php endforeach; ?></select><?php endif; ?>
  <noscript><button class="btn small">Show</button></noscript>
  <span class="small muted"><?= h(fmt_date($from)) ?> – <?= h(fmt_date($to)) ?></span>
</form>

<?php
$hidden = fn(int $id) => csrf_field() . '<input type="hidden" name="id" value="' . $id . '">' . implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $k . '" value="' . h((string)$v) . '">',
    ['tab', 'period', 'month', 'account_f', 'st'], [$tab, $period, $period === 'month' ? $month : '', $acctF, $_GET['st'] ?? '']));
$orderInfo = function (?int $oid): string {
    if (!$oid || !($o = get_order($oid))) {
        return '';
    }
    $b = order_auto_bill($oid);
    return '<a href="order.php?id=' . $oid . '"><b>' . h(order_no($oid)) . '</b></a> ' . h($o['customer_name'] ?: $o['ship_name']) . ' · ' . h(fmt_date($o['created_at'])) . ($b ? ' · bill ' . h(money((float)$b['total'])) : '');
};
if ($tab === 'credits' && $canOrders):
    $st = in_array($_GET['st'] ?? '', ['auto', 'doubt', 'open', 'ignored', 'matched'], true) ? $_GET['st'] : '';
    $w = ["txn_date BETWEEN ? AND ?", "kind <> 'partner'"];
    $a = [$from, $to];
    if ($acctF !== '') { $w[] = 'account = ?'; $a[] = $acctF; }
    $counts = q('SELECT status, COUNT(*) FROM bank_txns WHERE ' . implode(' AND ', $w) . ' GROUP BY status', $a)->fetchAll(PDO::FETCH_KEY_PAIR);
    if ($st === 'matched') { $w[] = "status IN ('auto', 'done')"; } elseif ($st !== '') { $w[] = 'status = ?'; $a[] = $st; }
    $txns = q('SELECT * FROM bank_txns WHERE ' . implode(' AND ', $w) . ' ORDER BY txn_date DESC, id DESC LIMIT 500', $a)->fetchAll();
    $sum = fn(array $k) => array_sum(array_map(fn($x) => (int)($counts[$x] ?? 0), $k)); ?>
<nav class="chips bank-chips">
  <?php foreach (['' => ['All', $sum(array_keys(BANK_STATUS))], 'matched' => ['✓ Matched', $sum(['auto', 'done'])], 'doubt' => ['? Doubt', $sum(['doubt'])], 'open' => ['✗ Not matched', $sum(['open'])], 'ignored' => ['Not an order', $sum(['ignored'])]] as $k => [$l, $n]): ?>
    <a class="<?= $st === $k ? 'on' : '' ?> <?= $k === 'doubt' && $n ? 'warn' : '' ?>" href="<?= h($bankUrl(['tab' => 'credits', 'st' => $k])) ?>"><?= $l ?> <b><?= $n ?></b></a>
  <?php endforeach; ?>
  <form method="post" style="display:inline"><?= $hidden(0) ?><input type="hidden" name="action" value="rematch"><button class="btn small ghost" title="Look again for orders made after the upload">↻ Match again</button></form>
</nav>
<?php if (!$txns): ?><p class="empty"><?= $accounts ? 'No money-in lines here for this period.' : 'Upload a bank statement to start.' ?></p><?php else: ?>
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
          <details class="bank-pick"><summary class="btn small"><?= $t['status'] === 'doubt' ? 'Another order' : 'Choose order' ?></summary>
            <div class="bank-pick-body">
              <?php foreach ($sugg as $c): ?>
                <form method="post"><?= $hidden((int)$t['id']) ?><input type="hidden" name="action" value="order"><input type="hidden" name="value" value="<?= (int)$c['order_id'] ?>">
                  <button class="bank-sugg <?= abs($c['amount'] - (float)$t['amount']) < 1 ? 'same' : '' ?>"><b><?= h(order_no($c['order_id'])) ?></b> <?= h($c['name']) ?> · <?= h(money($c['amount'])) ?> · <?= h(fmt_date($c['date'])) ?></button></form>
              <?php endforeach; ?>
              <form method="post" class="inline-form"><?= $hidden((int)$t['id']) ?><input type="hidden" name="action" value="order">
                <input name="value" placeholder="Order no." size="10" required><button class="btn small">Match</button></form>
              <form method="post"><?= $hidden((int)$t['id']) ?><input type="hidden" name="action" value="ignore"><button class="btn small ghost">Not an order</button></form>
            </div></details>
        <?php else: ?>
          <form method="post"><?= $hidden((int)$t['id']) ?><button class="btn small ghost" name="action" value="reset" title="Undo the match">Undo</button></form>
        <?php endif; ?>
      </td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div></section>
<?php endif; ?>

<?php elseif ($tab === 'orders' && $canOrders):
    $list = bank_orders_check($from, $to);
    $n = ['in' => 0, 'doubt' => 0, 'none' => 0];
    foreach ($list as $r) {
        $s = array_filter($r['txns'], fn($t) => in_array($t['status'], BANK_MATCHED, true)) ? 'in' : ($r['txns'] ? 'doubt' : 'none');
        $n[$s]++;
    } ?>
<p class="bank-sum"><b><?= count($list) ?></b> orders (not COD) · <span class="ok-text">✓ <?= $n['in'] ?> in the bank</span> · <span class="warn-text">? <?= $n['doubt'] ?> to check</span> · <span class="err-text">✗ <?= $n['none'] ?> not found yet</span></p>
<?php if (!$list): ?><p class="empty">No prepaid orders in this period.</p><?php else: ?>
<section class="panel"><div class="table-wrap"><table class="table compact bank-table">
  <thead><tr><th>Order</th><th>Date</th><th class="num">Bill</th><th>Money in the bank</th></tr></thead>
  <tbody>
  <?php foreach ($list as $r): $ok = array_values(array_filter($r['txns'], fn($t) => in_array($t['status'], BANK_MATCHED, true))); ?>
    <tr class="<?= $ok ? 'bank-auto' : ($r['txns'] ? 'bank-doubt' : 'bank-open') ?>">
      <td data-l="Order"><a href="order.php?id=<?= (int)$r['id'] ?>"><b><?= h(order_no($r['id'])) ?></b></a> <?= h($r['customer_name'] ?: $r['ship_name']) ?></td>
      <td data-l="Date"><?= h(fmt_date($r['created_at'])) ?></td>
      <td class="num" data-l="Bill"><?= h(money((float)$r['total'])) ?></td>
      <td data-l="Bank"><?php if ($ok): foreach ($ok as $t): ?><span class="badge bank-st auto">✓ In the bank</span> <?= h(money((float)$t['amount'])) ?> · <?= h(fmt_date($t['txn_date'])) ?> · <?= h($t['account']) ?><br><?php endforeach;
        elseif ($r['txns']): ?><a class="badge bank-st doubt" href="<?= h($bankUrl(['tab' => 'credits', 'st' => 'doubt'])) ?>#t<?= (int)$r['txns'][0]['id'] ?>">? Check</a> <?= h(money((float)$r['txns'][0]['amount'])) ?> · <?= h(fmt_date($r['txns'][0]['txn_date'])) ?>
        <?php else: ?><span class="badge bank-st open">✗ Not found</span><?php endif; ?></td></tr>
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
