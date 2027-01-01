<?php
// Partners home: what waits for the team (one short To do list), sign-ups to approve, and every partner — search,
// filter, WhatsApp, and open one partner (their own page with tabs). For the admin and staff given “Partners (POD)”.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/shopify.php';
require __DIR__ . '/inc/partner_admin.php';
require_once __DIR__ . '/inc/bank.php';
require_once __DIR__ . '/inc/partner_reset.php';

require_login();
if (!cap('partners')) {
    http_response_code(403);
    exit('Not allowed. Ask the admin for the “Partners (POD)” permission.');
}
$c = partner_admin_counts();
$list = partners_all();
$wait = array_filter($list, fn($x) => ($x['approval'] ?? 'approved') === 'pending');
$all = array_filter($list, fn($x) => ($x['approval'] ?? 'approved') !== 'pending');
usort($all, fn($a, $b) => [(int)!$a['active'], mb_strtolower($a['name'])] <=> [(int)!$b['active'], mb_strtolower($b['name'])]); // switched-off partners last
$waiting = [];
foreach (q("SELECT partner_id, COUNT(*) n FROM partner_orders WHERE status = 'new' GROUP BY partner_id")->fetchAll() as $r) {
    $waiting[(int)$r['partner_id']] = (int)$r['n'];
}
$lastOrder = [];
foreach (q('SELECT partner_id, MAX(created_at) t FROM partner_orders GROUP BY partner_id')->fetchAll() as $r) {
    $lastOrder[(int)$r['partner_id']] = (string)$r['t'];
}
$portal = partner_portal_url();
$todo = array_filter([
    ['📥', $c['orders'], 'order', 'orders', 'to accept', 'partner_orders.php'],
    ['✏️', $c['changes'], 'change request', 'change requests', 'to answer', 'partner_orders.php?tab=changes'],
    ['💳', $c['payments'], 'payment', 'payments', 'to confirm', 'partner_money.php#tocheck'],
    ['💸', $c['payouts'], 'payout', 'payouts', 'to send', 'partner_money.php#tocheck'],
    ['🚚', $c['cod'], 'COD order', 'COD orders', 'to tick when the courier pays', 'partner_money.php#cod'],
    ['🙋', $c['signups'], 'sign-up', 'sign-ups', 'to approve', '#signups'],
    ['🔑', $c['resets'], 'password reset', 'password resets', 'to check', '#resets'],
], fn($t) => $t[1] > 0);
$pageTitle = 'Partners';
$active = 'partners';
require __DIR__ . '/inc/header.php';
?>
<div class="page-head">
  <div><h1>Partners <small class="muted">print on demand</small></h1>
    <p class="muted small">They log in at <a href="<?= h($portal) ?>" target="_blank" rel="noopener"><b><?= h(preg_replace('~^https?://~', '', rtrim($portal, '/'))) ?></b></a>. Open a partner for everything about them.</p></div>
  <div class="actions"><a class="btn primary" href="<?= h(base_url('admin/partners.php?new=1')) ?>">＋ Add partner</a></div>
</div>
<?php partner_admin_tabs('home'); ?>

<section class="panel pm-todo" aria-label="To do">
  <h2>To do</h2>
  <?php if (!$todo): ?><p class="pm-done">✓ Nothing waiting — all partner work is done.</p><?php else: ?>
  <ul class="pm-todo-list">
    <?php foreach ($todo as [$ico, $n, $one, $many, $what, $url]): ?>
      <li><a href="<?= h(str_starts_with($url, '#') ? $url : base_url($url)) ?>"><span class="pm-ico" aria-hidden="true"><?= $ico ?></span>
        <span><b class="pm-n"><?= $n ?></b> <?= h($n === 1 ? $one : $many) ?> <?= h($what) ?></span><span class="pm-go" aria-hidden="true">›</span></a></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<?php if ($wait): ?>
<section class="panel pm-wait" id="signups">
  <h2>Sign-ups to approve <span class="count"><?= count($wait) ?></span> <small class="muted">signed up themselves at <?= h(preg_replace('~^https?://~', '', rtrim($portal, '/'))) ?></small></h2>
  <?php foreach ($wait as $w): $wu = partner_users((int)$w['id'])[0] ?? null; ?>
    <div class="pm-row">
      <div><b><?= h($w['name']) ?></b> · <?= h($wu['name'] ?? '') ?> · <a href="tel:<?= h($w['phone']) ?>"><?= h($w['phone']) ?></a> · <?= h($w['email']) ?><?= $w['gstin'] !== '' ? ' · GSTIN ' . h($w['gstin']) : '' ?>
        <br><span class="small muted">Login <b><?= h($wu['username'] ?? '') ?></b> · <?= h(fmt_date($w['created_at'], true)) ?><?= !empty($w['terms_at']) ? ' · ✓ agreed to the terms' : '' ?><?= trim((string)$w['signup_note']) !== '' ? ' · ' . h(preg_replace('/\s*— signed up.*$/s', '', (string)$w['signup_note'])) : '' ?></span>
        <?php $jpay = partner_join_payment((int)$w['id']); $jfee = partner_join_fee(); $jAsk = ''; ?>
        <?php if ($jpay): ?><br><span class="pm-join <?= $jpay['status'] === 'ok' ? 'ok' : 'paid' ?>">💰 Joining ₹<?= h(inr_number((float)$jpay['amount'])) ?> <?= $jpay['status'] === 'ok' ? 'confirmed' : 'paid — check the screenshot; ✓ Approve puts it in their wallet' ?><?= $jpay['ref'] !== '' ? ' · ref ' . h($jpay['ref']) : '' ?></span>
          <?php if ($jpay['status'] !== 'ok') { [$bp, $jAsk] = bank_proof_html($jpay); echo '<br>' . $bp; } ?>
          <?php if ($jpay['proof'] !== ''): ?><a class="pm-shot" href="image.php?f=<?= h(urlencode($jpay['proof'])) ?>" target="_blank" rel="noopener" title="Open the full screenshot"><img src="image.php?f=<?= h(urlencode(thumb_path($jpay['proof']))) ?>" alt="Payment screenshot" loading="lazy"><span>🔍 full size</span></a><?php endif; ?>
        <?php elseif ($jfee > 0): ?><br><span class="pm-join no">⏳ Joining ₹<?= h(inr_number($jfee)) ?> not paid yet</span><?php endif; ?></div>
      <form method="post" action="<?= h(base_url('admin/partners.php')) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="pid" value="<?= (int)$w['id'] ?>">
        <label class="small">Customer ID <input name="code" value="<?= h($w['code']) ?>" style="max-width:150px"></label>
        <button class="btn small primary" name="action" value="approve"<?= !$jpay && $jfee > 0 ? ' onclick="return confirm(\'They have not paid the joining ₹' . h(inr_number($jfee)) . ' yet. Approve anyway?\')"' : $jAsk ?>>✓ Approve</button>
        <button class="btn small ghost" name="action" value="reject" onclick="return confirm('Reject this sign-up?')">Reject</button></form>
    </div>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?php $resets = partner_resets_waiting(); if ($resets): ?>
<section class="panel pm-wait pm-resets" id="resets">
  <h2>🔑 Password resets to check <span class="count"><?= count($resets) ?></span> <small class="muted">partners who tapped “Forgot password?”</small></h2>
  <p class="alert warn small"><b>Before you approve:</b> call the <b>registered mobile</b> shown here (not a number from WhatsApp or a new caller) and ask if they asked for a new password just now. Not them, or no answer? Tap <b>Refuse</b>.</p>
  <?php foreach ($resets as $r): ?>
    <div class="pm-row">
      <div><b><?= h($r['partner_name']) ?></b> · login <b><?= h($r['username']) ?></b><?= $r['user_name'] !== '' ? ' (' . h($r['user_name']) . ')' : '' ?> · 📞 <a href="tel:<?= h($r['phone']) ?>"><?= h($r['phone']) ?></a>
        <br><span class="small muted">Asked <?= h(fmt_date($r['created_at'], true)) ?> · <?= h(preset_device((string)$r['device'])) ?> · IP <?= h($r['ip']) ?></span></div>
      <form method="post" action="<?= h(base_url('admin/partners.php')) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="rid" value="<?= (int)$r['id'] ?>">
        <button class="btn small primary" name="action" value="reset_ok" onclick="return confirm('Did you call <?= h($r['phone']) ?> and did <?= h(addslashes($r['partner_name'])) ?> say they asked? Approve?')">✓ Approve</button>
        <button class="btn small ghost" name="action" value="reset_no" onclick="return confirm('Refuse this password reset?')">Refuse</button></form>
    </div>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<section class="panel pm-panel" id="partners">
  <div class="pm-listhead">
    <h2>Partners <span class="count"><?= count($all) ?></span></h2>
    <input type="search" class="pm-search" placeholder="🔍 Search name, ID or phone" aria-label="Search partners" data-pm-search>
  </div>
  <?php $nWait = count(array_filter($all, fn($x) => !empty($waiting[(int)$x['id']])));
    $accts = []; foreach ($all as $x) { $accts[(int)$x['id']] = partner_account($x); }
    $nOwe = count(array_filter($all, fn($x) => $accts[(int)$x['id']]['balance'] < 0));
    $nOff = count(array_filter($all, fn($x) => !$x['active'])); ?>
  <nav class="date-chips pm-filters" aria-label="Show">
    <button type="button" class="on" data-f="all">All <span class="count"><?= count($all) ?></span></button>
    <button type="button" data-f="wait">Waiting orders <span class="count"><?= $nWait ?></span></button>
    <button type="button" data-f="owe">Owe money <span class="count"><?= $nOwe ?></span></button>
    <?php if ($nOff): ?><button type="button" data-f="off">Switched off <span class="count"><?= $nOff ?></span></button><?php endif; ?>
  </nav>
  <?php if (!$all): ?><p class="empty">No partners yet. “＋ Add partner”, or approve a sign-up.</p><?php else: ?>
  <div class="pm-plist">
  <?php foreach ($all as $x): $pid = (int)$x['id']; $acct = $accts[$pid]; $w = $waiting[$pid] ?? 0; $wa = partner_wa_link($x, 'Hi ' . $x['name'] . ', '); ?>
    <article class="pm-pcard<?= $x['active'] ? '' : ' off' ?>" data-wait="<?= $w ? 1 : 0 ?>" data-owe="<?= $acct['balance'] < 0 ? 1 : 0 ?>" data-off="<?= $x['active'] ? 0 : 1 ?>"
      data-s="<?= h(mb_strtolower($x['name'] . ' ' . $x['code'] . ' ' . $x['phone'] . ' ' . $x['email'])) ?>">
      <a class="pm-pmain" href="<?= h(base_url('admin/partners.php?id=' . $pid)) ?>">
        <span class="pm-avatar" aria-hidden="true"><?= h(mb_strtoupper(mb_substr($x['name'], 0, 1))) ?></span>
        <span class="pm-pname"><b><?= h($x['name']) ?><?= $x['active'] ? '' : ' <span class="badge">off</span>' ?></b>
          <small class="muted"><?= h($x['code']) ?> · <?= h(PARTNER_PAY_MODES[$x['pay_mode']] ?? '') ?><?= isset($lastOrder[$pid]) ? ' · last order ' . h(fmt_date($lastOrder[$pid])) : '' ?></small></span>
      </a>
      <span class="pm-pbal <?= $acct['balance'] < 0 ? 'neg' : '' ?>" title="Balance with Looma"><?= $acct['balance'] < 0 ? '−' : '' ?>₹<?= h(inr_number(abs($acct['balance']), 2)) ?><?= $acct['overdue'] ? ' <b class="err-text">overdue</b>' : '' ?></span>
      <span class="pm-pacts">
        <?php if ($w): ?><a class="btn small pm-wbtn" href="<?= h(base_url('partner_orders.php?partner=' . $pid)) ?>"><?= $w ?> waiting</a><?php endif; ?>
        <?php if ($wa): ?><a class="btn small ghost pm-wa" href="<?= h($wa) ?>" target="_blank" rel="noopener" title="WhatsApp <?= h($x['name']) ?>" aria-label="WhatsApp <?= h($x['name']) ?>"><?= wa_icon() ?></a><?php endif; ?>
        <a class="btn small" href="<?= h(base_url('admin/partners.php?id=' . $pid)) ?>">Open</a>
      </span>
    </article>
  <?php endforeach; ?>
  </div>
  <p class="empty" data-pm-none hidden>No partner matches.</p>
  <?php endif; ?>
</section>
<p class="small muted pm-more">More: <a href="<?= h(base_url('partner_stock.php')) ?>">Partner stock</a> · <a href="<?= h(base_url('admin/partners.php')) ?>">QR codes &amp; WhatsApp</a> · <a href="<?= h(base_url('help.php?q=partner')) ?>">How to</a></p>
<script>(function () {
  var q = document.querySelector('[data-pm-search]'), f = 'all', cards = [].slice.call(document.querySelectorAll('.pm-pcard')), none = document.querySelector('[data-pm-none]');
  function run() {
    var s = (q.value || '').toLowerCase().trim(), n = 0;
    cards.forEach(function (c) { var show = (!s || c.dataset.s.indexOf(s) >= 0) && (f === 'all' || c.dataset[f] === '1'); c.hidden = !show; if (show) n++; });
    if (none) none.hidden = n > 0;
  }
  if (q) q.addEventListener('input', run);
  [].forEach.call(document.querySelectorAll('.pm-filters [data-f]'), function (b) {
    b.addEventListener('click', function () { f = b.dataset.f; [].forEach.call(document.querySelectorAll('.pm-filters [data-f]'), function (x) { x.classList.toggle('on', x === b); }); run(); });
  });
})();</script>
<?php require __DIR__ . '/inc/footer.php'; ?>
