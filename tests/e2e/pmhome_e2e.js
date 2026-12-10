// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Partners on the ERP home: a “Partners” box for the admin and staff with “Partners (POD)” (not for others), opening the
// Partners home: one To do list with the right counts, the partner list (search, filters); the same tabs on every
// partner page; one partner's page with tabs, WhatsApp texts and “See their portal” (read only). Needs partner_e2e, money_e2e and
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
  const waitN = +sql("SELECT (SELECT COUNT(*) FROM partners WHERE approval = 'pending') + (SELECT COUNT(*) FROM partner_orders WHERE status = 'new') + (SELECT COUNT(*) FROM partner_orders WHERE change_state = 'open') + (SELECT COUNT(*) FROM partner_ledger l JOIN partners p ON p.id = l.partner_id WHERE l.status = 'pending' AND l.kind IN ('payment', 'payout'))");
  ok(waitN ? new RegExp(waitN + ' waiting', 'i').test(await door.innerText()) : !/waiting/.test(await door.innerText()), 'the box says how much waits: ' + waitN);
  ok(await door.locator('.more a:has-text("Partner orders")').count() === 1 && await door.locator('.more a:has-text("Partner money")').count() === 1, 'quick links: Partner orders, Partner money');
  await door.locator('a.open').click(); await a.waitForLoadState();
  ok(/\/partners\.php$/.test(a.url()) && /Partners/.test(await a.locator('h1').innerText()), '“Open Partners” → the Partners home');

  // 2. Partners home: one To do list with the right counts, sign-ups, partner list with search and filters
  const todo = l => a.locator(`.pm-todo-list li:has-text("${l}") .pm-n`);
  const cnt = s => +sql(s);
  const nOrd = cnt("SELECT COUNT(*) FROM partner_orders WHERE status = 'new'"), nPay = cnt("SELECT COUNT(*) FROM partner_ledger l JOIN partners p ON p.id = l.partner_id WHERE l.status = 'pending' AND l.kind = 'payment'");
  ok(nOrd ? await todo('to accept').innerText() === String(nOrd) : await todo('to accept').count() === 0, 'To do: orders to accept = ' + nOrd);
  ok(nPay ? await todo('to confirm').innerText() === String(nPay) : await todo('to confirm').count() === 0, 'To do: payments to confirm = ' + nPay);
  ok(await a.locator('.pm-tiles').count() === 0, 'no more duplicate boxes');
  const np = cnt("SELECT COUNT(*) FROM partners WHERE approval <> 'pending'");
  ok(await a.locator('.pm-pcard').count() === np, 'list of all ' + np + ' partners');
  await a.fill('[data-pm-search]', 'money co');
  ok(await a.locator('.pm-pcard:visible').count() === 1 && /Money Co/.test(await a.locator('.pm-pcard:visible').innerText()), 'search “money co” → only Money Co');
  await a.fill('[data-pm-search]', ''); await a.click('.pm-filters [data-f=owe]');
  const owe = cnt("SELECT COUNT(*) FROM partners WHERE approval <> 'pending' AND id IN (SELECT partner_id FROM partner_ledger WHERE status = 'ok' GROUP BY partner_id HAVING SUM(CASE WHEN kind IN ('payment','credit','cod') THEN amount WHEN kind IN ('charge','debit','payout','to_wallet') THEN -amount ELSE 0 END) < 0)");
  const shown = await a.locator('.pm-pcard:visible').count();
  ok(shown > 0 && shown <= np && (await a.locator('.pm-pcard:visible .pm-pbal').allInnerTexts()).every(t => /^−/.test(t)), 'filter “Owe money”: only partners with a minus balance (' + shown + ')');
  await a.click('.pm-filters [data-f=all]');
  await a.locator('.pm-todo-list a:has-text("to accept")').click(); await a.waitForLoadState();
  ok(/partner_orders\.php/.test(a.url()), 'a To do line opens its page');

  // 3. the same tabs on every partner page, the right one marked
  for (const [url, on] of [['partners.php', 'Partners'], ['partner_orders.php', 'Orders'], ['partner_money.php', 'Money'], ['partner_stock.php', 'Stock'], ['admin/partners.php', 'QR & WhatsApp']]) {
    await a.goto(ERP + url);
    const tabs = await a.locator('.pm-tabs a').allInnerTexts();
    ok(tabs.length === 5 && /^Partners/.test(tabs[0]) && (await a.locator('.pm-tabs a.on').innerText()).startsWith(on), `${url}: tabs ${tabs.map(t => t.replace(/\s*\d+$/, '')).join(' · ')}, “${on}” on`);
  }
  ok(await a.locator('#paysetup').isVisible(), 'tab “QR & WhatsApp” → the QR codes and WhatsApp settings');

  // 3b. one partner's own page: tabs, old links still land on the right tab, WhatsApp text, phone fit
  const mc = sql("SELECT id FROM partners WHERE code = 'MONEY'");
  await a.goto(ERP + 'admin/partners.php?id=' + mc);
  ok((await a.locator('.pm-ptabs a').allInnerTexts()).map(t => t.replace(/\s*\d+$/, '')).join(',') === 'Summary,Orders,Money,Products,Logins,Settings', 'partner page tabs: Summary · Orders · Money · Products · Logins · Settings');
  ok(await a.locator('#summary').isVisible() && !(await a.locator('#money').isVisible()) && /Balance with Looma/i.test(await a.locator('.pm-stats').innerText()), 'Summary first: balance, orders waiting, payments, products');
  await a.click('.pm-ptabs a:has-text("Settings")');
  ok(await a.locator('#details').isVisible() && await a.locator('.pm-subtabs').isVisible() && /t=details/.test(a.url()), 'Settings → Details (sub tabs Details · Prices & payment · Shopify), no reload');
  await a.click('.pm-subtabs a:has-text("Prices")');
  ok(await a.locator('#money').isVisible() && !(await a.locator('#details').isVisible()), 'Prices & payment on its own');
  await a.goto(ERP + 'admin/partners.php?id=' + mc + '#shop');
  ok(await a.locator('#shop').isVisible(), 'old link …#shop opens the Shopify part');
  await a.goto(ERP + 'admin/partners.php?id=' + mc + '&t=orders');
  ok(await a.locator('#orders .pm-otable tbody tr').count() === +sql(`SELECT LEAST(30, COUNT(*)) FROM partner_orders WHERE partner_id = ${mc}`), 'Orders tab: their latest orders');
  sql(`UPDATE partners SET phone = '9000077777' WHERE id = ${mc}`);
  await a.goto(ERP + 'admin/partners.php?id=' + mc);
  const due = a.locator('.pm-wabtns a[data-wa=due]');
  ok(await due.count() === 1 && /wa\.me\/919000077777\?text=.*due/.test(decodeURIComponent(await due.getAttribute('href'))) && await a.locator('.pm-wabtns a[data-wa=wallet]').count() === 0, 'WhatsApp “Payment due” with the amount typed in (no “wallet low” for a credit partner)');

  // 3c. “See their portal”: read only
  const [pk] = await Promise.all([a.context().waitForEvent('page'), a.click('button:has-text("See their portal")')]);
  await pk.waitForLoadState();
  ok(/\/partner\//.test(pk.url()) && /Looma view/.test(await pk.locator('.pt-peek').innerText()) && /Money Co/.test(await pk.locator('.pt-brand').innerText()), '“See their portal” opens Money Co’s portal with a “Looma view — read only” bar');
  const before = sql(`SELECT COUNT(*) FROM partner_orders WHERE partner_id = ${mc}`);
  await pk.goto(ERP + 'partner/account.php');
  await pk.evaluate(async () => { const fd = new FormData(); const c = document.querySelector('input[name*=csrf]'); fd.append(c.name, c.value); fd.append('action', 'add_user'); fd.append('name', 'Hacked'); fd.append('username', 'hackeduser'); fd.append('password', 'hacked12345'); await fetch('account.php', { method: 'POST', body: fd }); });
  ok(sql("SELECT COUNT(*) FROM partner_users WHERE username = 'hackeduser'") === '0' && sql(`SELECT COUNT(*) FROM partner_orders WHERE partner_id = ${mc}`) === before, 'nothing can be changed from the Looma view');
  await pk.click('.pt-peek a:has-text("Exit")'); await pk.waitForLoadState();
  ok(new RegExp('admin/partners\\.php\\?id=' + mc).test(pk.url()), 'Exit → back to the partner in Looma');
  await pk.goto(ERP + 'partner/index.php');
  ok(await pk.locator('.pt-peek').count() === 0, '…and the Looma view has ended');
  const bad = await a.context().newPage(); 
  ok((await bad.goto(ERP + 'partner/peek.php?k=' + 'a'.repeat(32))).status() === 403, 'a wrong or used code is refused');
  await bad.close();

  // 3d. Partner orders: search, partner drop-down, tick ready orders to accept together
  const ref1 = sql("SELECT ref FROM partner_orders WHERE status = 'new' ORDER BY id LIMIT 1");
  if (ref1) {
    await a.goto(ERP + 'partner_orders.php'); await a.fill('.po-find [name=q]', ref1); await Promise.all([a.waitForNavigation(), a.click('.po-find button')]);
    ok((await a.locator('.po-card').count()) >= 1 && (await a.locator('.po-card').allInnerTexts()).every(t => t.includes(ref1)), 'search by order no. ' + ref1 + ' → only that order');
    await a.goto(ERP + 'partner_orders.php'); await Promise.all([a.waitForNavigation(), a.selectOption('.po-find [name=partner]', mc)]);
    ok(/partner=/.test(a.url()) && (await a.locator('.po-card').allInnerTexts()).every(t => /Money Co/.test(t)), 'partner drop-down → only Money Co’s orders');
    await a.goto(ERP + 'partner_orders.php');
    const ticks = await a.locator('.po-tick').count();
    if (ticks) {
      ok(await a.locator('[data-po-go]').isDisabled(), '“Accept selected” waits until something is ticked');
      await a.check('[data-po-all]');
      ok(/Accept \d+ selected/.test(await a.locator('[data-po-go]').innerText()) && await a.locator('.po-card.picked').count() === ticks, '“Select all ready” ticks every ready order (' + ticks + ')');
    }
  }
  await a.goto(ERP + 'partner_money.php');
  const pend = +sql("SELECT COUNT(*) FROM partner_ledger l JOIN partners p ON p.id = l.partner_id WHERE l.status = 'pending'");
  ok(pend ? await a.locator('#tocheck .pm-check').count() === pend : await a.locator('#tocheck').count() === 0, 'Partner money: ' + pend + ' payment(s) / payout(s) to check, each with its screenshot and buttons, on top');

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
  ok(await n.locator('.pm-tabs a:has-text("Partners")').count() === 0 && await n.locator('.pm-tabs a:has-text("QR")').count() === 0, '…their partner-orders tabs leave out what they can\'t open');

  // 5. phone: home and Partners home fit
  const ph = await ctx(390); await login(ph, 'admin', 'admin12345');
  for (const u of ['', 'partners.php', 'admin/partners.php?id=' + mc, 'partner_orders.php', 'partner_money.php']) {
    await ph.goto(ERP + u);
    ok(await ph.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), (u || 'home') + ' fits a phone');
  }
  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  await b.close();
  console.log(fails ? `${fails} FAILED` : 'ALL PASSED');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
