<?php
// Partner: sales report — orders Looma accepted in a period: T-shirts, spend, COD, returns (RTO), best products / sizes / colours.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partner_extras.php';
require __DIR__ . '/../inc/partner_ui.php';

$pu = require_partner();
$p = $pu['partner'];
$periods = [
    'month' => ['This month', date('Y-m-01'), today()],
    'last' => ['Last month', date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))],
    '90' => ['Last 90 days', date('Y-m-d', strtotime('-89 days')), today()],
    'year' => ['Last 12 months', date('Y-m-01', strtotime('first day of -11 months')), today()],
];
$per = isset($periods[$_GET['p'] ?? '']) ? $_GET['p'] : 'month';
[$plabel, $from, $to] = $periods[$per];
$r = partner_report($p, $from, $to);
$maxOf = fn(array $a) => max(1, $a ? max($a) : 1);
$bars = function (array $rows, int $n = 6) use ($maxOf): string {
    $m = $maxOf($rows);
    $out = '';
    foreach (array_slice($rows, 0, $n, true) as $k => $v) {
        $out .= '<li><span>' . h((string)$k) . '</span><i style="--w:' . round($v / $m * 100) . '%"></i><b>' . (int)$v . '</b></li>';
    }
    return $out ?: '<li class="none">—</li>';
};

partner_head('Sales report', '', $pu);
?>
<a class="pt-back" href="<?= h(base_url('partner/index.php')) ?>">‹ Home</a>
<h1 class="pt-title">Sales report</h1>
<nav class="pt-chips" aria-label="Period"><?php foreach ($periods as $k => [$l]): ?><a href="?p=<?= $k ?>" class="<?= $per === $k ? 'on' : '' ?>"><?= h($l) ?></a><?php endforeach; ?></nav>
<p class="pt-sub"><?= h(fmt_date($from)) ?> – <?= h(fmt_date($to)) ?> · orders Looma accepted</p>

<section class="pt-rep-tiles" aria-label="Totals">
  <div><small>Orders</small><b><?= $r['orders'] ?></b></div>
  <div><small>T-shirts</small><b><?= $r['pcs'] ?></b></div>
  <div><small>Paid to Looma</small><b>₹<?= h(inr_number($r['spend'])) ?></b></div>
  <div><small>COD orders</small><b><?= $r['cod'] ?></b><em>₹<?= h(inr_number($r['cod_value'])) ?> to collect</em></div>
  <div><small>Prepaid orders</small><b><?= $r['prepaid'] ?></b></div>
  <div class="<?= $r['rto_rate'] >= 15 ? 'bad' : '' ?>"><small>Came back (RTO)</small><b><?= $r['rto'] ?></b><em><?= $r['rto_rate'] ?>% of shipped</em></div>
</section>

<?php if ($r['orders']): ?>
<div class="pt-rep-cols">
  <section class="pt-card pt-rep"><h2 class="pt-h2">Best products</h2><ul class="pt-bars"><?= $bars($r['products'], 8) ?></ul></section>
  <section class="pt-card pt-rep"><h2 class="pt-h2">Sizes</h2><ul class="pt-bars"><?= $bars($r['sizes'], 10) ?></ul></section>
  <section class="pt-card pt-rep"><h2 class="pt-h2">Colours</h2><ul class="pt-bars"><?= $bars($r['colours'], 8) ?></ul></section>
</div>
<?php if (count($r['months']) > 1): ?>
<h2 class="pt-h2">By month</h2>
<section class="pt-card pt-list">
  <?php foreach (array_reverse($r['months'], true) as $m => $x): ?>
    <div class="pt-row"><span class="pt-row-main"><b><?= h(date('M Y', strtotime($m . '-01'))) ?></b><small><?= plural($x['orders'], 'order') ?> · <?= plural($x['pcs'], 'T-shirt') ?></small></span>
      <span class="pt-row-end"><b>₹<?= h(inr_number($x['spend'])) ?></b></span></div>
  <?php endforeach; ?>
</section>
<?php endif; ?>
<?php else: ?>
  <div class="pt-empty"><div class="pt-empty-ico">📊</div><b>No orders in this period</b><p>Pick another period above.</p></div>
<?php endif; ?>
<?php partner_foot();
