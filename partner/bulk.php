<?php
// Partner: many orders at once from an Excel / CSV sheet — sample sheet, upload, check every row, send the good ones.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partner_bulk.php';
require __DIR__ . '/../inc/partner_ui.php';

$pu = require_partner();
$p = $pu['partner'];
if (isset($_GET['sample'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="looma-bulk-orders.csv"');
    echo partner_bulk_sample($p);
    exit;
}
$orders = null;
$sheetErr = [];
$failed = [];
$sheetJson = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $sheetJson = (string)($_POST['sheet'] ?? '');
    $sheet = json_decode($sheetJson, true);
    if (!is_array($sheet)) {
        $sheetErr[] = 'The sheet could not be read. Save it as .xlsx or .csv and try again.';
    } elseif (($_POST['action'] ?? '') === 'send') {
        [$sent, $failed, $skipped] = partner_bulk_send($pu, $sheet);
        if ($sent && !$failed) {
            flash('✓ ' . count($sent) . ' order' . (count($sent) === 1 ? '' : 's') . ' sent to Looma (' . implode(', ', array_slice($sent, 0, 8)) . (count($sent) > 8 ? ' …' : '') . ').'
                . ($skipped ? ' ' . $skipped . ' in red left out — fix them in your sheet and upload those rows again.' : '')
                . (partner_prepays($p) ? ' Orders wait for money in your wallet if it is short.' : ''));
            redirect('partner/index.php?tab=new');
        }
        if ($sent) {
            flash('✓ ' . count($sent) . ' sent (' . implode(', ', array_slice($sent, 0, 8)) . '). The ones below were not sent — fix them in the sheet and upload only those rows again.', 'ok');
        }
    } else {
        [$orders, $sheetErr] = partner_bulk_orders($p, $sheet);
    }
}
$good = $orders ? array_values(array_filter($orders, fn($o) => !$o['errors'])) : [];
$bad = $orders ? array_values(array_filter($orders, fn($o) => (bool)$o['errors'])) : [];

partner_head('Upload Excel', 'new', $pu);
?>
<a class="pt-back" href="<?= h(base_url('partner/order.php?new=1')) ?>">‹ New order</a>
<h1 class="pt-title">Many orders from Excel</h1>
<?php foreach ($sheetErr as $e): ?><div class="pt-note err" role="alert"><?= h($e) ?></div><?php endforeach; ?>
<?php if ($failed): ?><div class="pt-note err" role="alert"><b>Not sent:</b><ul class="pt-bulk-errs"><?php foreach ($failed as $k => $es): ?><li><b><?= h($k) ?></b> — <?= h(implode(' ', $es)) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<?php if ($orders): ?>
  <section class="pt-bulk-sum" aria-label="Check">
    <div><b><?= count($good) ?></b><small>ready to send</small></div>
    <div class="<?= $bad ? 'bad' : '' ?>"><b><?= count($bad) ?></b><small>need fixing</small></div>
    <div><b>₹<?= h(inr_number(array_sum(array_column($good, 'total')), 2)) ?></b><small>total</small></div>
  </section>
  <ul class="pt-bulk-list">
  <?php foreach (array_merge($bad, $good) as $o): ?>
    <li class="<?= $o['errors'] ? 'bad' : '' ?>"><div><b><?= h($o['name'] !== '' ? $o['name'] : '—') ?></b>
      <small><?= $o['key'] !== '' ? 'Order ' . h($o['key']) . ' · ' : '' ?>row<?= count($o['rows']) > 1 ? 's' : '' ?> <?= h(implode(', ', $o['rows'])) ?> · <?= plural((int)$o['pcs'], 'T-shirt') ?> · <?= $o['in']['payment_type'] === 'cod' ? 'COD ₹' . h((string)$o['in']['cod_amount']) : 'Prepaid' ?></small></div>
      <?php if ($o['errors']): ?><span class="pt-bulk-err"><?= h(implode(' ', $o['errors'])) ?></span><?php else: ?><span>₹<?= h(inr_number($o['total'], 2)) ?></span><?php endif; ?></li>
  <?php endforeach; ?>
  </ul>
  <?php if ($good): ?>
  <form method="post" class="pt-bulk-send" data-bulk-send><?= csrf_field() ?><input type="hidden" name="action" value="send"><input type="hidden" name="sheet" value="<?= h($sheetJson) ?>">
    <button class="pt-btn filled wide">Send <?= count($good) ?> order<?= count($good) === 1 ? '' : 's' ?> to Looma</button>
    <?php if ($bad): ?><p class="pt-sub">The <?= count($bad) ?> in red are not sent. Fix them in your sheet and upload those rows again.</p><?php endif; ?>
  </form>
  <?php endif; ?>
  <h2 class="pt-h2">Upload another sheet</h2>
<?php endif; ?>

<?php if (!$orders): ?>
<ol class="pt-bulk-how">
  <li><b>Download the sample sheet</b> and open it in Excel or Google Sheets.</li>
  <li><b>One row for each T-shirt line</b> — product name (as in Products), colour, size, qty, and the print: <b>Front print</b> / <b>Back print</b> (Pocket, A6, A5, A4, A3, A2 or “No print”), <b>Sleeve</b> (Left / Right / Both, or empty) and <b>Sleeve print</b> (its size — DTF). Products Looma made for you print as they are. Rows with the same <b>Order no.</b> become one order; the customer goes in its first row.</li>
  <li><b>Upload it</b> — every row is checked before anything is sent.</li>
</ol>
<a class="pt-btn tinted" href="?sample=1" download>⬇ Sample sheet</a>
<?php endif; ?>
<form method="post" class="pt-bulk-up" id="ptBulk" data-xlsx="<?= h(asset('assets/vendor/xlsx.full.min.js')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="check"><input type="hidden" name="sheet" id="ptBulkSheet">
  <label class="pt-bulk-drop"><input type="file" id="ptBulkFile" accept=".xlsx,.xls,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv">
    <span aria-hidden="true">📄</span><b>Choose your Excel or CSV file</b><small>.xlsx, .xls or .csv · up to <?= PARTNER_BULK_MAX ?> rows</small></label>
  <p class="pt-note err" id="ptBulkErr" hidden role="alert"></p>
</form>
<script>
(function () {
  var f = document.getElementById('ptBulk'), file = document.getElementById('ptBulkFile'), err = document.getElementById('ptBulkErr');
  function load() {
    return new Promise(function (ok, bad) {
      if (window.XLSX) return ok(window.XLSX);
      var s = document.createElement('script'); s.src = f.dataset.xlsx;
      s.onload = function () { ok(window.XLSX); }; s.onerror = function () { bad(new Error('The Excel reader could not load. Check the internet and try again.')); };
      document.head.appendChild(s);
    });
  }
  file.addEventListener('change', function () {
    var fl = file.files[0]; if (!fl) return;
    err.hidden = true; f.classList.add('busy');
    var csv = /\.csv$/i.test(fl.name);
    Promise.all([load(), fl.arrayBuffer()]).then(function (r) {
      var X = r[0], wb = csv ? X.read(new TextDecoder().decode(r[1]), { type: 'string', raw: true }) : X.read(r[1], { type: 'array' });
      var ws = wb.Sheets[wb.SheetNames[0]];
      var rows = X.utils.sheet_to_json(ws, { header: 1, raw: true, defval: '' }).map(function (row) {
        return row.map(function (c) { return typeof c === 'number' ? String(Math.round(c * 100) / 100) : String(c); });
      });
      document.getElementById('ptBulkSheet').value = JSON.stringify(rows);
      f.submit();
    }).catch(function (e) { f.classList.remove('busy'); err.textContent = e.message || 'The file could not be read.'; err.hidden = false; });
  });
  var s = document.querySelector('[data-bulk-send]');
  if (s) s.addEventListener('submit', function () { var b = s.querySelector('button'); b.disabled = true; b.textContent = 'Sending…'; });
})();
</script>
<?php partner_foot();
