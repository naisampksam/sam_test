// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// A product can be hidden from partners (“Show to partners” on the product; Mars Polo is set off once by the update):
// it is gone from the partner app's T-shirt lists but staff orders still offer it. Needs partner_e2e (login tcrew).
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/');
(async () => {
  sql("DELETE FROM products WHERE name = 'Mars Polo'");
  sql("INSERT INTO products (gsm_id, name, sizes, active, partner) SELECT id, 'Mars Polo', 'S,M,L,XL', 1, 0 FROM gsm_options WHERE label LIKE '250%' LIMIT 1");
  const mp = sql("SELECT id FROM products WHERE name = 'Mars Polo'");
  sql(`INSERT INTO product_colors (product_id, name, hex, sort) VALUES (${mp}, 'Navy', '#1F273A', 0)`);
  sql("UPDATE partners SET active = 1 WHERE code = 'PTEST1'");
  const b = await chromium.launch(); const errs = [];
  const ctx = async () => { const p = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage(); p.on('pageerror', e => errs.push(e.message)); return p; };
  const t = await ctx();
  await t.goto(U + 'partner/'); await t.fill('[name=username]', 'tcrew'); await t.fill('[name=password]', 'crew12345'); await t.click('.pt-login button'); await t.waitForLoadState();
  await t.goto(U + 'partner/designs.php?new=1');
  const opts = await t.locator('#pdTshirt option').allInnerTexts();
  ok(opts.length > 1 && !opts.some(o => /Mars Polo/i.test(o)), 'partner “Create product”: no Mars Polo in the T-shirt list');
  await t.goto(U + 'partner/order.php?new=1');
  ok(!/Mars Polo/.test(await t.locator('[data-catalog]').getAttribute('data-catalog')), 'partner new order: no Mars Polo');
  // staff still have it, and can switch it on for partners
  const a = await ctx();
  await a.goto(U + 'login.php'); await a.fill('[name=username]', 'admin'); await a.fill('[name=password]', 'admin12345'); await a.click('button.primary'); await a.waitForLoadState();
  await a.goto(U + 'order.php?new=1');
  ok(/Mars Polo/.test(await a.content()), 'staff order form still offers Mars Polo');
  await a.goto(U + 'stock.php');
  const box = a.locator(`form:has(input[name=id][value="${mp}"]) input[name=partner]`);
  ok(await box.count() === 1 && !(await box.isChecked()), 'product editor: “Show to partners” is off for Mars Polo');
  await box.locator('xpath=ancestor::details[1]/summary').click();
  await box.check(); await Promise.all([a.waitForNavigation(), a.locator(`form:has(input[name=id][value="${mp}"]) button[value=product_save]`).click()]);
  ok(sql(`SELECT partner FROM products WHERE id = ${mp}`) === '1', 'ticked and saved → shown to partners again');
  await t.goto(U + 'partner/designs.php?new=1');
  ok((await t.locator('#pdTshirt option').allInnerTexts()).some(o => /Mars Polo/i.test(o)), 'partner list now has Mars Polo');
  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  sql(`DELETE FROM product_colors WHERE product_id = ${mp}; DELETE FROM products WHERE id = ${mp}`);
  await b.close(); console.log(fails ? fails + ' FAILED' : 'ALL PASSED'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
