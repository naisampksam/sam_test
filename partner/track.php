<?php
// Public tracking page a partner shares with their customer (no login, signed link). Shows the partner's brand —
// not Looma — where the parcel is, the courier and tracking number. No address or phone on it.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partner_extras.php';

$id = (int)($_GET['o'] ?? 0);
$po = $id && hash_equals(partner_track_sig($id), (string)($_GET['s'] ?? '')) ? partner_order($id) : null;
$p = $po ? partner_by_id((int)$po['partner_id']) : null;
if (!$po || !$p) {
    http_response_code(404);
}
$o = $po && $po['order_id'] ? q('SELECT * FROM orders WHERE id = ? AND deleted_at IS NULL', [$po['order_id']])->fetch() : null;
$brand = $p ? partner_brand($p) : '';
$cancelled = $po && in_array($po['status'], ['cancelled', 'rejected'], true);
$steps = $po ? [
    ['Order placed', true, $po['created_at']],
    ['Being made', $o && ($o['print_processed'] || $o['printed'] || $o['packed'] || $o['shipped']), null],
    ['Packed', $o && ($o['packed'] || $o['shipped']), null],
    ['Shipped', $o && $o['shipped'], $o['shipped_at'] ?? null],
] : [];
$pcs = $po ? array_sum(array_column($po['items'], 'qty')) : 0;
$link = $o && $o['shipped'] ? courier_track_link((string)$o['courier'], (string)$o['tracking_no']) : '';
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<title><?= $po ? 'Track your order · ' . h($brand) : 'Order not found' ?></title>
<style>
:root { --bg: #f4f1ea; --card: #fff; --text: #141c2f; --muted: #6b7385; --accent: #2f6fed; --ok: #1f9d55; --line: rgba(20, 28, 47, .1); }
@media (prefers-color-scheme: dark) { :root { --bg: #0b1020; --card: #131a2c; --text: #eef1f7; --muted: #8b94aa; --accent: #7aa2ff; --ok: #3fcf8e; --line: rgba(214, 224, 255, .1); } }
* { box-sizing: border-box; }
body { margin: 0; background: var(--bg); color: var(--text); font: 16px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, system-ui, sans-serif; }
main { max-width: 520px; margin: 0 auto; padding: 28px 16px 40px; }
.brand { font-size: 1.05rem; font-weight: 700; color: var(--muted); letter-spacing: .02em; }
h1 { font-size: 1.7rem; line-height: 1.2; margin: 6px 0 4px; }
.sub { color: var(--muted); margin: 0 0 20px; }
.card { background: var(--card); border-radius: 18px; padding: 18px; box-shadow: 0 6px 24px -10px rgba(0, 0, 0, .18); margin-bottom: 14px; }
ol { list-style: none; margin: 0; padding: 0; }
ol li { position: relative; padding: 0 0 18px 36px; color: var(--muted); }
ol li:last-child { padding-bottom: 0; }
ol li::before { content: ''; position: absolute; left: 6px; top: 4px; width: 14px; height: 14px; border-radius: 50%; border: 2px solid var(--line); background: var(--card); }
ol li:not(:last-child)::after { content: ''; position: absolute; left: 13px; top: 22px; bottom: 2px; width: 2px; background: var(--line); }
ol li.done { color: var(--text); font-weight: 600; }
ol li.done::before { background: var(--ok); border-color: var(--ok); }
ol li.done:not(:last-child)::after { background: var(--ok); }
ol li small { display: block; font-weight: 400; color: var(--muted); }
.awb small { color: var(--muted); display: block; }
.awb b { font-size: 1.25rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; word-break: break-all; }
.btn { display: flex; align-items: center; justify-content: center; min-height: 48px; border-radius: 14px; font: inherit; font-weight: 600; text-decoration: none; border: 0; cursor: pointer; width: 100%; margin-top: 12px; }
.btn.fill { background: var(--accent); color: #fff; }
.btn.soft { background: transparent; color: var(--accent); border: 1.5px solid var(--line); }
.note { color: var(--muted); font-size: 14px; text-align: center; margin-top: 18px; }
</style>
</head>
<body>
<main>
<?php if (!$po || !$p): ?>
  <h1>Order not found</h1><p class="sub">Please check the link you were sent.</p>
<?php else: ?>
  <div class="brand"><?= h($brand) ?></div>
  <h1><?= $cancelled ? 'This order was cancelled' : ($o && $o['shipped'] ? 'Your order is on the way 🚚' : 'Your order is being prepared') ?></h1>
  <p class="sub">Order <?= h($po['ref']) ?> · <?= $pcs ?> item<?= $pcs === 1 ? '' : 's' ?></p>
  <?php if (!$cancelled): ?>
  <section class="card" aria-label="Progress"><ol>
    <?php foreach ($steps as [$l, $done, $at]): ?><li class="<?= $done ? 'done' : '' ?>"><?= h($l) ?><?php if ($done && $at): ?><small><?= h(fmt_date($at, true)) ?></small><?php endif; ?></li><?php endforeach; ?>
  </ol></section>
  <?php if ($o && $o['shipped']): ?>
  <section class="card awb">
    <small>Courier</small><b style="font-family:inherit;font-size:1.05rem"><?= h($o['courier'] ?: '—') ?></b>
    <small style="margin-top:10px">Tracking number</small><b id="awb"><?= h($o['tracking_no'] ?: 'Coming soon') ?></b>
    <?php if ($link): ?><a class="btn fill" href="<?= h($link) ?>" target="_blank" rel="noopener noreferrer">Track on <?= h($o['courier'] ?: 'courier') ?> website</a><?php endif; ?>
    <?php if ($o['tracking_no'] !== ''): ?><button class="btn soft" type="button" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('awb').textContent).then(() => { this.textContent = '✓ Copied'; })">Copy tracking number</button><?php endif; ?>
  </section>
  <?php endif; ?>
  <?php endif; ?>
  <p class="note">Questions about your order? Please contact <?= h($brand) ?>.</p>
<?php endif; ?>
</main>
</body>
</html>
