<?php
// Partner: their customers (address book) — everyone they sent an order to, found by name, mobile, place or pincode.
// One tap starts a new order with the name and address filled in.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partner_extras.php';
require __DIR__ . '/../inc/partner_ui.php';

$pu = require_partner();
$p = $pu['partner'];
$qtext = trim((string)($_GET['q'] ?? ''));
$list = partner_customers($p, $qtext);
$all = $qtext === '' ? count($list) : count(partner_customers($p));

partner_head('Customers', '', $pu);
?>
<a class="pt-back" href="<?= h(base_url('partner/index.php')) ?>">‹ Home</a>
<div class="pt-head"><div><h1 class="pt-title">Customers</h1><p class="pt-sub"><?= plural($all, 'customer') ?> from your orders. Tap one to send them a new order.</p></div></div>
<?php if ($all): ?>
<form class="pt-search" method="get" role="search"><input type="search" name="q" value="<?= h($qtext) ?>" placeholder="Search name, mobile, place, pincode" aria-label="Search customers"></form>
<?php endif; ?>
<?php if (!$list): ?>
  <div class="pt-empty"><div class="pt-empty-ico"><?= $all ? '🔍' : '📒' ?></div><b><?= $all ? 'No customer matches' : 'No customers yet' ?></b>
    <p><?= $all ? 'Try a shorter search.' : 'Everyone you send an order to is saved here — next time, pick them instead of typing the address.' ?></p></div>
<?php else: ?>
<ul class="pt-cust">
<?php foreach ($list as $c): ?>
  <li><div class="pt-cust-main"><b><?= h($c['ship_name']) ?></b>
      <a class="pt-cust-ph" href="tel:+91<?= h($c['ship_phone']) ?>"><?= h($c['ship_phone']) ?></a>
      <small><?= h(trim($c['ship_address'] . ($c['landmark'] !== '' ? ', ' . $c['landmark'] : ''))) ?> · <?= h($c['ship_pincode']) ?></small>
      <small class="pt-cust-n"><?= plural((int)$c['orders'], 'order') ?> · last <?= h(fmt_date($c['last'])) ?></small></div>
    <div class="pt-cust-acts"><a class="pt-btn filled pt-small" href="<?= h(base_url('partner/order.php?new=1&cust=' . rawurlencode($c['ship_phone']))) ?>">＋ New order</a>
      <a class="pt-btn plain pt-small" href="<?= h(base_url('partner/index.php?tab=all&q=' . rawurlencode($c['ship_phone']))) ?>">Orders</a>
      <a class="pt-btn plain pt-small" href="https://wa.me/91<?= h($c['ship_phone']) ?>" target="_blank" rel="noopener">WhatsApp</a></div></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php partner_foot();
