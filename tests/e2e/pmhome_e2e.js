// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Partners on the ERP home: a “Partners” box for the admin and staff with “Partners (POD)” (not for others), opening the
// Partners home: what waits (sign-ups, orders to accept, change requests, payments, payouts, COD) with the right counts,
// every partner tool, the partner list; the same tabs on every partner page. Needs partner_e2e, money_e2e and
// ppermission_e2e first (partners, the pmgr / nopart staff).
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const port = new URL(process.env.BASE_URL || 'http://127.0.0.1:8080/').port || '8080';
const ERP = `http://erp.looma.test:${port}/`;
(async () => {
  const b = await chromium.launch({ args: ['--host-resolver-rules=MAP erp.looma.test 127.0.0.1'] }); const errs = [];
  const ctx = async (w = 1280) => { const c = await b.newContext({ viewport: { width: w, height: 900 } }); const p = await c.newPage(); p.on('pageerror', e => errs.push(e.message)); return p; };
  const login = async (p, u, pw) => { await p.goto(ERP + 'login.php'); await p.fill('[name=username]', u); await p.fill('[name=password]', pw); await p.click('button.primary'); await p.waitForLoadState(); };

  // 1. admin: the Partners box on the home screen
  const a = await ctx(); await login(a, 'admin', 'admin12345');
  await a.goto(ERP);
  const door = a.locator('.door.partners');
  ok(await door.count() === 1 && /Partners/.test(await door.locator('h2').innerText()) && await a.locator('.door').count() === 4, 'admin: 4 boxes on the home screen — Orders, Tasks, Attendance, Partners');
  const waitN = +sql("SELECT (SELECT COUNT(*) FROM partners WHERE approval = 'pending') + (SELECT COUNT(*) FROM partner_orders WHERE status = 'new') + (SELECT COUNT(*) FROM partner_orders WHERE change_state = 'open') + (SELECT COUNT(*) FROM partner_ledger WHERE status = 'pending' AND kind IN ('payment', 'payout'))");
  ok(waitN ? new RegExp(waitN + ' waiting', 'i').test(await door.innerText()) : !/waiting/.test(await door.innerText()), 'the box says how much waits: ' + waitN);
  ok(await door.locator('.more a:has-text("Partner orders")').count() === 1 && await door.locator('.more a:has-text("Partner money")').count() === 1, 'quick links: Partner orders, Partner money');
  await door.locator('a.open').click(); await a.waitForLoadState();
  ok(/\/partners\.php$/.test(a.url()) && /Partners/.test(await a.locator('h1').innerText()), '“Open Partners” → the Partners home');

  // 2. Partners home: counts, tools, list
  const tile = l => a.locator(`.pm-tile:has-text("${l}") .pm-n`);
  ok(await tile('Orders to accept').innerText() === sql("SELECT COUNT(*) FROM partner_orders WHERE status = 'new'"), 'Orders to accept = ' + sql("SELECT COUNT(*) FROM partner_orders WHERE status = 'new'"));
  ok(await tile('Change requests').innerText() === sql("SELECT COUNT(*) FROM partner_orders WHERE change_state = 'open'"), 'Change requests count right');
  ok(await tile('Payments to confirm').innerText() === sql("SELECT COUNT(*) FROM partner_ledger WHERE status = 'pending' AND kind = 'payment'"), 'Payments to confirm count right');
  ok(await tile('Sign-ups to approve').innerText() === sql("SELECT COUNT(*) FROM partners WHERE approval = 'pending'"), 'Sign-ups to approve count right');
  for (const t of ['Partners & logins', 'Add a partner', 'Prices & payment', 'Partner products', 'Partner orders', 'Partner money', 'Partner stock', 'QR codes & WhatsApp', 'Shopify', 'How to']) {
    ok(await a.locator(`.pm-tiles.tools .pm-tile:has-text("${t}")`).count() === 1, 'tool: ' + t);
  }
  const np = +sql("SELECT COUNT(*) FROM partners WHERE approval <> 'pending'");
  ok(await a.locator('.pm-list tbody tr').count() === np, 'list of all ' + np + ' partners with balance, waiting and links');
  await a.click('.pm-tile:has-text("Orders to accept")'); await a.waitForLoadState();
  ok(/partner_orders\.php/.test(a.url()), 'a tile opens its page');

  // 3. the same tabs on every partner page, the right one marked
  for (const [url, on] of [['partners.php', 'Overview'], ['partner_orders.php', 'Orders'], ['partner_money.php', 'Money'], ['partner_stock.php', 'Stock'], ['admin/partners.php', 'Partners & logins']]) {
    await a.goto(ERP + url);
    const tabs = await a.locator('.pm-tabs a').allInnerTexts();
    ok(tabs.length === 6 && /^Overview/.test(tabs[0]) && (await a.locator('.pm-tabs a.on').innerText()).startsWith(on), `${url}: tabs ${tabs.map(t => t.replace(/\s*\d+$/, '')).join(' · ')}, “${on}” on`);
  }
  await a.click('.pm-tabs a:has-text("QR & WhatsApp")'); await a.waitForLoadState();
  ok(/admin\/partners\.php#paysetup/.test(a.url()) && await a.locator('#paysetup').isVisible(), 'tab “QR & WhatsApp” → Partner payments');
  await a.goto(ERP + 'orders.php');
  ok(/partners\.php/.test(await a.locator('a:has-text("Partners (POD)")').first().getAttribute('href')), 'menu “Partners (POD)” opens the Partners home');

  // 4. staff with “Partners (POD)” get it; others don't
  const m = await ctx(); await login(m, 'pmgr', 'pmgr12345');
  await m.goto(ERP);
  ok(await m.locator('.door.partners').count() === 1, 'staff with “Partners (POD)”: the Partners box');
  ok((await m.goto(ERP + 'partners.php')).status() === 200, '…and the Partners home');
  const n = await ctx(); await login(n, 'nopart', 'pmgr12345');
  await n.goto(ERP);
  ok(await n.locator('.door.partners').count() === 0, 'staff without it: no Partners box');
  ok((await n.goto(ERP + 'partners.php')).status() === 403, '…and the Partners home is refused');
  await n.goto(ERP + 'partner_orders.php');
  ok(await n.locator('.pm-tabs a:has-text("Overview")').count() === 0 && await n.locator('.pm-tabs a:has-text("Partners & logins")').count() === 0, '…their partner-orders tabs leave out what they can\'t open');

  // 5. phone: home and Partners home fit
  const ph = await ctx(390); await login(ph, 'admin', 'admin12345');
  for (const u of ['', 'partners.php']) {
    await ph.goto(ERP + u);
    ok(await ph.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), (u || 'home') + ' fits a phone');
  }
  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  await b.close();
  console.log(fails ? `${fails} FAILED` : 'ALL PASSED');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
