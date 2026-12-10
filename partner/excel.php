<?php
// Partner: download their orders as an Excel (CSV) file — quick periods or two dates.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partner_money.php';
require __DIR__ . '/../inc/partner_ui.php';

$pu = require_partner();
$t = today();
$presets = [
    'This month' => [date('Y-m-01'), $t],
    'Last month' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))],
    'Last 3 months' => [date('Y-m-d', strtotime('-3 months')), $t],
    'Everything' => ['2020-01-01', $t],
];
partner_head('Excel', 'money', $pu);
?>
<a class="pt-back" href="<?= h(base_url('partner/money.php')) ?>">‹ Money</a>
<h1 class="pt-title">Download orders</h1>
<p class="pt-sub">An Excel file of your orders: customer, T-shirts, payment, courier and tracking number. Opens in Excel or Google Sheets.</p>
<form method="get" action="<?= h(base_url('partner/export.php')) ?>" class="pt-form-block pt-xpage" id="ptExcel">
  <section class="pt-card pt-line">
    <div class="pt-sub2">Which orders</div>
    <div class="pt-xpre" role="group" aria-label="Which orders">
      <?php foreach ($presets as $l => [$f, $to]): ?><button type="button" class="pt-chipbtn<?= $l === 'This month' ? ' on' : '' ?>" data-from="<?= h($f) ?>" data-to="<?= h($to) ?>"><?= h($l) ?></button><?php endforeach; ?>
    </div>
    <div class="pt-fields pt-xdates">
      <label><span>From</span><input type="date" name="from" value="<?= h($presets['This month'][0]) ?>" max="<?= h($t) ?>"></label>
      <label><span>To</span><input type="date" name="to" value="<?= h($t) ?>" max="<?= h($t) ?>"></label>
    </div>
  </section>
  <button class="pt-btn filled wide">⬇ Download Excel</button>
</form>
<p class="pt-sub" style="margin-top:14px">Your money (payments, COD, payouts) month by month: <a href="<?= h(base_url('partner/statement.php')) ?>">Monthly statement · PDF</a>.</p>
<script>
(function () {
  var f = document.getElementById('ptExcel');
  f.addEventListener('click', function (e) { var c = e.target.closest('.pt-chipbtn'); if (!c) return; f.from.value = c.dataset.from; f.to.value = c.dataset.to; [].forEach.call(f.querySelectorAll('.pt-chipbtn'), function (x) { x.classList.toggle('on', x === c); }); });
  f.addEventListener('input', function (e) { if (e.target.type === 'date') [].forEach.call(f.querySelectorAll('.pt-chipbtn'), function (x) { x.classList.remove('on'); }); });
})();
</script>
<?php partner_foot();
