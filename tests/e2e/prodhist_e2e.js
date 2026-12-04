// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Production history: staff with the Stock permission see every production batch (Products & stock → “🧵 Production
// history”, by month / product) and edit it; changing the pieces per size changes the stock by the difference
// (untick = report only); removing a batch can take its pieces off the stock. Staff without Stock don't see it.
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/');
(async () => {
  const [gsm, product, color] = sql("SELECT g.label, p.name, (SELECT name FROM product_colors c WHERE c.product_id = p.id ORDER BY sort, id LIMIT 1) FROM products p JOIN gsm_options g ON g.id = p.gsm_id WHERE p.active = 1 AND p.sizes LIKE '%M%' ORDER BY g.sort, p.sort, p.id LIMIT 1").split('\t');
  const hash = execSync(`php -r 'echo password_hash("stk12345", PASSWORD_DEFAULT);'`).toString().replace(/\$/g, '\\$');
  sql("DELETE FROM users WHERE username IN ('stk', 'nostk')");
  sql(`INSERT INTO users (username, name, password_hash, role, active, perms, caps, created_at) VALUES ('stk', 'Stock Keeper', '${hash}', 'staff', 1, '{}', '{"stock":1}', NOW()), ('nostk', 'No Stock', '${hash}', 'staff', 1, '{}', '{"create":1}', NOW())`);
  sql("DELETE FROM production_batches WHERE note LIKE 'HISTTEST%'");
  const old = new Date(Date.now() - 40 * 864e5).toISOString().slice(0, 10);
  sql(`INSERT INTO production_batches (batch_date, gsm, product, color, fabric_kg, rib_kg, pieces, sizes, note, created_at) VALUES
    ('${old}', '${gsm}', '${product}', '${color}', 20, 1, 60, '{"M":50,"L":10}', 'HISTTEST old', NOW()),
    (CURDATE(), '${gsm}', '${product}', '${color}', 10, 0.5, 30, '{"M":30}', 'HISTTEST new', NOW())`);
  const oldId = sql("SELECT id FROM production_batches WHERE note = 'HISTTEST old'"), newId = sql("SELECT id FROM production_batches WHERE note = 'HISTTEST new'");
  const stockM = () => +sql(`SELECT IFNULL(SUM(qty), 0) FROM stock_items WHERE category = 'Blank T-shirt' AND gsm = '${gsm}' AND product = '${product}' AND color = '${color}' AND size = 'M'`);
  const b = await chromium.launch(); const errs = [];
  const login = async (u, pw, w = 390) => { const p = await (await b.newContext({ viewport: { width: w, height: 900 } })).newPage(); p.on('pageerror', e => errs.push(e.message)); p.on('dialog', d => d.accept());
    await p.goto(U + 'login.php'); await p.fill('[name=username]', u); await p.fill('[name=password]', pw); await p.click('button.primary'); await p.waitForLoadState(); return p; };

  // 1. staff with Stock: the tab and every batch (also older than the dashboard's latest 12)
  const s = await login('stk', 'stk12345');
  await s.goto(U + 'stock.php');
  await s.click('nav.tabs a:has-text("Production history")'); await s.waitForLoadState();
  const rows = s.locator('.prod-hist-table tbody tr');
  ok(/view=production/.test(s.url()) && await s.locator('.prod-hist-table tr:has-text("HISTTEST old")').count() === 1 && await s.locator('.prod-hist-table tr:has-text("HISTTEST new")').count() === 1, 'staff with Stock: “Production history” lists every batch, old ones too');
  await Promise.all([s.waitForNavigation(), s.selectOption('select[name=month]', old.slice(0, 7))]);
  ok(await s.locator('.prod-hist-table tr:has-text("HISTTEST old")').count() === 1 && await s.locator('.prod-hist-table tr:has-text("HISTTEST new")').count() === 0, 'month filter: only that month');
  ok(await s.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'fits a phone');

  // 2. edit: M 50 → 48 takes 2 M off the stock
  const m0 = stockM();
  await s.locator('.prod-hist-table tr:has-text("HISTTEST old") a:has-text("Edit")').click(); await s.waitForLoadState();
  ok(/Edit production batch/.test(await s.locator('h1').innerText()) && await s.locator('[name=adjust_stock]').first().isChecked(), 'edit page opens; “change the stock by the difference” is ticked');
  await s.fill('[name="qty[M]"]', '48'); await s.fill('[name=fabric_kg]', '19.5');
  await Promise.all([s.waitForNavigation(), s.click('button:has-text("Save batch")')]);
  ok(sql(`SELECT CONCAT_WS('|', pieces, fabric_kg) FROM production_batches WHERE id = ${oldId}`) === '58|19.500' && stockM() === m0 - 2, `saved: 58 pieces, 19.5 kg; stock M ${m0} → ${stockM()} (−2)`);
  ok(/Stock changed: M −2/.test(await s.locator('.alert').first().innerText()) && /view=production/.test(s.url()), 'message “Stock changed: M −2”, back on the history');
  ok(sql(`SELECT note FROM stock_moves WHERE stock_id = (SELECT id FROM stock_items WHERE category = 'Blank T-shirt' AND gsm = '${gsm}' AND product = '${product}' AND color = '${color}' AND size = 'M' LIMIT 1) ORDER BY id DESC LIMIT 1`).startsWith('Production batch of'), 'stock history says “Production batch of … corrected”');
  // untick: report only
  await s.goto(U + 'stock.php?batch=' + oldId);
  await s.fill('[name="qty[M]"]', '45'); await s.locator('form:has(button:has-text("Save batch")) [name=adjust_stock]').uncheck();
  await Promise.all([s.waitForNavigation(), s.click('button:has-text("Save batch")')]);
  ok(sql(`SELECT pieces FROM production_batches WHERE id = ${oldId}`) === '55' && stockM() === m0 - 2, 'unticked: batch 55 pieces, stock not changed');

  // 3. remove a batch entered by mistake: its pieces come off the stock
  const m1 = stockM();
  await s.goto(U + 'stock.php?batch=' + newId);
  await Promise.all([s.waitForNavigation(), s.click('button:has-text("Remove batch")')]);
  ok(sql(`SELECT COUNT(*) FROM production_batches WHERE id = ${newId}`) === '0' && stockM() === m1 - 30, `removed; its 30 M taken off the stock (${m1} → ${stockM()})`);

  // 4. staff without Stock: no tab, no edit
  const n = await login('nostk', 'stk12345');
  await n.goto(U + 'stock.php?view=production');
  ok(await n.locator('a:has-text("Production history")').count() === 0 && await n.locator('.prod-hist-table').count() === 0, 'staff without Stock: no production history');
  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  sql("DELETE FROM production_batches WHERE note LIKE 'HISTTEST%'"); sql("DELETE FROM users WHERE username IN ('stk', 'nostk')");
  await b.close();
  console.log(fails ? `${fails} FAILED` : 'ALL PASSED');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
