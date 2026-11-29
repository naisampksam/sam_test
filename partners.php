<?php
// Partners home: everything for print-on-demand partners in one place — what waits for the team (sign-ups, orders to
// accept, change requests, payments, payouts, COD) and every page to manage them. For the admin and staff the admin
// gave “Partners (POD)”. Opened from the ERP home (the Partners box).
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/shopify.php';
require __DIR__ . '/inc/partner_money.php';

require_login();
if (!cap('partners')) {
    http_response_code(403);
    exit('Not allowed. Ask the admin for the “Partners (POD)” permission.');
}
$c = partner_admin_counts();
$all = array_filter(partners_all(), fn($x) => ($x['approval'] ?? 'approved') !== 'pending');
$portal = is_erp_site() ? 'https://partners.' . preg_replace('/^(erp|www|orders)\./', '', strtolower(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'loomaapparels.com'))[0])) . '/' : base_url('partner/');
$pageTitle = 'Partners';
$active = 'partners';
require __DIR__ . '/inc/header.php';
$waits = [
    ['🙋', 'Sign-ups to approve', $c['signups'], 'admin/partners.php', 'New partners who signed up themselves'],
    ['📥', 'Orders to accept', $c['orders'], 'partner_orders.php', 'Check and ✓ Accept — they become normal orders'],
    ['✏️', 'Change requests', $c['changes'], 'partner_orders.php?tab=changes', 'Partners asked to change an accepted order'],
    ['💳', 'Payments to confirm', $c['payments'], 'partner_money.php', 'Recharges / payments they sent with UTR or screenshot'],
    ['💸', 'Payouts asked', $c['payouts'], 'partner_money.php', 'COD money they asked Looma to transfer'],
    ['🚚', 'COD to receive', $c['cod'], 'partner_money.php', 'Shipped COD orders — tick when the courier pays'],
];
$tools = [
    ['🏢', 'Partners & logins', 'admin/partners.php', 'Add or edit a partner, their logins, label brand and return address'],
    ['➕', 'Add a partner', 'admin/partners.php?new=1', 'A new print-on-demand company and its first login'],
    ['🏷', 'Prices & payment', 'admin/partners.php', 'Open a partner → T-shirt and print prices, wallet / credit, GSTIN, shipping'],
    ['👕', 'Partner products', 'admin/partners.php', 'Open a partner → Products: add, edit, delete their T-shirts with designs'],
    ['📦', 'Partner orders', 'partner_orders.php', 'Waiting, change requests, accepted, not accepted'],
    ['💰', 'Partner money', 'partner_money.php', 'Balances, payments, COD and payouts, statements'],
    ['↩️', 'Partner stock', 'partner_stock.php', 'Returned T-shirts (RTO) and their own blank T-shirts'],
    ['🔳', 'QR codes & WhatsApp', 'admin/partners.php#paysetup', 'GST / non-GST UPI ID or QR (their amount filled in) and the Looma WhatsApp'],
    ['🛍', 'Shopify', 'admin/partners.php', 'Open a partner → Shopify: webhook, signing key, linked products'],
    ['❓', 'How to', 'help.php?q=partner', 'Step-by-step help for partner work, English and Malayalam'],
];
?>
<div class="page-head">
  <div><h1>Partners <small class="muted">print on demand</small></h1>
    <p class="muted small">Everything for partners in one place. They log in at <a href="<?= h($portal) ?>" target="_blank" rel="noopener"><b><?= h(preg_replace('~^https?://~', '', rtrim($portal, '/'))) ?></b></a>.</p></div>
  <div class="actions"><a class="btn primary" href="<?= h(base_url('admin/partners.php?new=1')) ?>">＋ Add partner</a></div>
</div>
<?php partner_admin_tabs('home'); ?>

<h2 class="pm-h">Waiting for you</h2>
<div class="pm-tiles">
  <?php foreach ($waits as [$ico, $label, $n, $url, $hint]): ?>
    <a class="pm-tile<?= $n ? ' due' : '' ?>" href="<?= h(base_url($url)) ?>"><span class="pm-ico" aria-hidden="true"><?= $ico ?></span>
      <span class="pm-n"><?= $n ?></span><b><?= h($label) ?></b><small><?= h($hint) ?></small></a>
  <?php endforeach; ?>
</div>

<h2 class="pm-h">Manage</h2>
<div class="pm-tiles tools">
  <?php foreach ($tools as [$ico, $label, $url, $hint]): ?>
    <a class="pm-tile" href="<?= h(base_url($url)) ?>"><span class="pm-ico" aria-hidden="true"><?= $ico ?></span><b><?= h($label) ?></b><small><?= h($hint) ?></small></a>
  <?php endforeach; ?>
</div>

<h2 class="pm-h">Partners <span class="count"><?= count($all) ?></span></h2>
<?php if (!$all): ?><p class="empty">No partners yet. “＋ Add partner”, or approve a sign-up.</p><?php else: ?>
<section class="panel pm-panel"><div class="table-wrap"><table class="table compact pm-list">
  <thead><tr><th>Partner</th><th>Pays by</th><th class="num">Balance</th><th class="num">Waiting</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($all as $x): $acct = partner_account($x); $w = (int)q("SELECT COUNT(*) FROM partner_orders WHERE partner_id = ? AND status = 'new'", [$x['id']])->fetchColumn(); ?>
    <tr><td><a href="<?= h(base_url('admin/partners.php?id=' . (int)$x['id'])) ?>"><b><?= h($x['name']) ?></b></a> <span class="small muted"><?= h($x['code']) ?></span><?= $x['active'] ? '' : ' <span class="badge">off</span>' ?></td>
      <td class="small" data-l="Pays by"><?= h(PARTNER_PAY_MODES[$x['pay_mode']] ?? '') ?></td>
      <td class="num <?= $acct['balance'] < 0 ? 'err-text' : '' ?>" data-l="Balance"><?= $acct['balance'] < 0 ? '−' : '' ?>₹<?= h(inr_number(abs($acct['balance']), 2)) ?></td>
      <td class="num" data-l="Waiting"><?= $w ? '<b class="err-text">' . $w . '</b>' : '0' ?></td>
      <td class="pm-links"><a href="<?= h(base_url('partner_orders.php?partner=' . (int)$x['id'])) ?>">Orders</a> · <a href="<?= h(base_url('partner_money.php?partner=' . (int)$x['id'])) ?>">Money</a> · <a href="<?= h(base_url('admin/partners.php?id=' . (int)$x['id'] . '#products')) ?>">Products</a> · <a href="<?= h(base_url('admin/partners.php?id=' . (int)$x['id'])) ?>">Edit</a></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div></section>
<?php endif; ?>
<?php require __DIR__ . '/inc/footer.php'; ?>
