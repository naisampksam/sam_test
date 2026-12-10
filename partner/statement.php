<?php
// Partner: monthly statement — opening balance, every confirmed entry, closing balance. Print or save as PDF.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partner_extras.php';
require __DIR__ . '/../inc/partner_ui.php';

$pu = require_partner();
$p = $pu['partner'];
$months = partner_statement_months($p);
$ym = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['m'] ?? '')) ? (string)$_GET['m'] : $months[0];
$st = partner_month_statement($p, $ym);
$company = setting('company_name', 'Looma Apparels');
$money = fn(float $v) => ($v < 0 ? '−' : '') . '₹' . inr_number(abs($v), 2);

partner_head('Statement ' . date('M Y', strtotime($ym . '-01')), 'money', $pu);
?>
<a class="pt-back pt-noprint" href="<?= h(base_url('partner/money.php?v=statement')) ?>">‹ Statement</a>
<div class="pt-head pt-noprint"><h1 class="pt-title">Monthly statement</h1>
  <button type="button" class="pt-btn filled pt-small" onclick="window.print()">🖨 Print / Save PDF</button></div>
<form method="get" class="pt-noprint pt-st-pick"><label><span class="pt-sub">Month</span>
  <select name="m" onchange="this.form.submit()"><?php foreach ($months as $m): ?><option value="<?= h($m) ?>" <?= $m === $ym ? 'selected' : '' ?>><?= h(date('F Y', strtotime($m . '-01'))) ?></option><?php endforeach; ?></select></label></form>

<article class="pt-card pt-stmt">
  <header><div><b><?= h($p['name']) ?></b><small><?= h($p['code']) ?><?= $p['gstin'] !== '' ? ' · GSTIN ' . h($p['gstin']) : '' ?></small></div>
    <div class="r"><b>Statement · <?= h(date('F Y', strtotime($ym . '-01'))) ?></b><small><?= h($company) ?> · <?= h(fmt_date($st['from'])) ?> – <?= h(fmt_date($st['to'])) ?></small></div></header>
  <div class="pt-stmt-sum">
    <div><small>Opening balance</small><b><?= h($money($st['open'])) ?></b></div>
    <?php foreach (LEDGER_KINDS as $k => $l): if (empty($st['kinds'][$k])) continue; ?>
      <div><small><?= h($l) ?></small><b><?= $k === 'to_wallet' ? '↔' : (in_array($k, LEDGER_IN, true) ? '+' : '−') ?>₹<?= h(inr_number($st['kinds'][$k], 2)) ?></b></div>
    <?php endforeach; ?>
    <div class="tot"><small>Closing balance</small><b><?= h($money($st['close'])) ?></b></div>
  </div>
  <?php if (!$st['rows']): ?><p class="pt-sub">Nothing this month.</p><?php else: ?>
  <div class="pt-stmt-wrap"><table class="pt-stmt-t">
    <thead><tr><th>Date</th><th>What</th><th class="n">In</th><th class="n">Out</th><th class="n">Balance</th></tr></thead>
    <tbody>
    <?php foreach ($st['rows'] as $l): $in = in_array($l['kind'], LEDGER_IN, true); ?>
      <tr><td><?= h(fmt_date($l['created_at'])) ?></td>
        <td><?= h(LEDGER_KINDS[$l['kind']] ?? $l['kind']) ?><?= $l['po_ref'] ? ' · ' . h($l['po_ref']) : '' ?><?= $l['ship_name'] ? ' · ' . h($l['ship_name']) : '' ?><?= in_array($l['kind'], ['credit', 'debit', 'payout'], true) && trim((string)$l['note']) !== '' ? '<small>' . h($l['note']) . '</small>' : '' ?><?= $l['ref'] !== '' && $l['kind'] !== 'charge' ? '<small>' . h($l['ref']) . '</small>' : '' ?></td>
        <td class="n"><?= $in ? '₹' . h(inr_number((float)$l['amount'], 2)) : '' ?></td><td class="n"><?= !$in && $l['kind'] !== 'to_wallet' ? '₹' . h(inr_number((float)$l['amount'], 2)) : '' ?></td>
        <td class="n"><?= h($money((float)$l['balance'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
  <p class="pt-sub pt-stmt-foot">Only confirmed entries. Balance + = your money with <?= h($company) ?>; − = you owe. GST invoices are sent separately.</p>
</article>
<?php partner_foot();
