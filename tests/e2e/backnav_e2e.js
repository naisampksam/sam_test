// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// “← Back” goes to the page you came from (the order list with its tab and search), not always the list's first page;
// opened directly (nothing before it), the link works as written. Order cards show the order date.
const { chromium } = require(process.env.PWPATH);
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/');
(async () => {
  const b = await chromium.launch(); const errs = [];
  const p = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage(); p.on('pageerror', e => errs.push(e.message));
  await p.goto(U + 'login.php'); await p.fill('[name=username]', 'admin'); await p.fill('[name=password]', 'admin12345'); await p.click('button.primary'); await p.waitForLoadState();
  await p.goto(U + 'orders.php?tab=all&page=2');
  const card = p.locator('.order-card').first();
  ok(/^Ordered \d/.test(await card.locator('.order-date').innerText()), 'order card shows “Ordered <date>”: ' + await card.locator('.order-date').innerText());
  await p.goto(U + 'orders.php?tab=shipped');
  ok(await p.locator('.order-card .order-date').count() === await p.locator('.order-card').count(), 'shipped cards show the order date too');
  await p.goto(U + 'orders.php?tab=all&page=2');
  await Promise.all([p.waitForNavigation(), p.locator('.order-card a.card-link').first().evaluate(a => a.click())]);
  ok(/order\.php\?id=/.test(p.url()), 'opened an order');
  await Promise.all([p.waitForNavigation(), p.click('a.back')]);
  ok(/orders\.php\?tab=all&page=2/.test(p.url()), '← Orders goes back to the list page you were on: ' + p.url());
  // opened directly in a new tab: the link as written
  const q = await p.context().newPage();
  const oid = await p.locator('.order-card').first().getAttribute('data-id');
  await q.goto(U + 'order.php?id=' + oid);
  await Promise.all([q.waitForNavigation(), q.click('a.back')]);
  ok(/orders\.php$/.test(q.url()), 'opened directly: ← Orders goes to Orders');
  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  await b.close(); console.log(fails ? fails + ' FAILED' : 'ALL PASSED'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
