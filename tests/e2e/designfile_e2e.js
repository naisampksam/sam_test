// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Staff get the design file where they work: an order line made from a saved product shows “⬇ Design file” (the
// original design file in Looma's Google Drive) and “⬇ Text file” (a text made in the partner designer) on the order
// page and on the Print list.
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/'), ROOT = __dirname + '/../..';
(async () => {
  execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; ensure_schema();'`);
  for (const id of sql("SELECT id FROM orders WHERE customer_name = 'DFILE Test'").split('\n').filter(Boolean)) sql(`DELETE FROM order_items WHERE order_id = ${id}; DELETE FROM orders WHERE id = ${id}`);
  sql("DELETE FROM designs WHERE name IN ('DFILE Tee', 'DFILE Plain')");
  const extra = JSON.stringify({ print_link: 'https://drive.google.com/file/d/DFMAIN/view', print_file: { id: 'DFMAIN', name: 'kanye-original.pdf', size: 1234 },
    text_files: [{ id: 'DFTXT', name: 'text-front-kanye.png', link: 'https://drive.google.com/file/d/DFTXT/view' }] }).replace(/'/g, "''");
  sql(`INSERT INTO designs (name, code, gsm, product, color, extra, active, created_at) VALUES ('DFILE Tee', '', '250 GSM', 'Oversized Fit - French Terry', 'Black', '${extra}', 1, NOW())`);
  sql(`INSERT INTO designs (name, code, gsm, product, color, extra, active, created_at) VALUES ('DFILE Plain', '', '250 GSM', 'Oversized Fit - French Terry', 'Black', '{}', 1, NOW())`);
  const d1 = sql("SELECT id FROM designs WHERE name = 'DFILE Tee'"), d2 = sql("SELECT id FROM designs WHERE name = 'DFILE Plain'");
  sql(`INSERT INTO orders (customer_id, customer_name, ship_name, payment_type, due_date, created_at, updated_at) VALUES ('C777', 'DFILE Test', 'DFILE Test', 'prepaid', CURDATE(), NOW(), NOW())`);
  const oid = sql("SELECT MAX(id) FROM orders WHERE customer_name = 'DFILE Test'");
  sql(`INSERT INTO order_items (order_id, sort, gsm, product, color, size, item_type, quantity, design_id, design_name, front_print, created_at) VALUES (${oid}, 0, '250 GSM', 'Oversized Fit - French Terry', 'Black', 'M', 'print', 2, ${d1}, 'DFILE Tee', 'DTF A4', NOW()), (${oid}, 1, '250 GSM', 'Oversized Fit - French Terry', 'Black', 'L', 'print', 1, ${d2}, 'DFILE Plain', 'DTF A4', NOW())`);
  const b = await chromium.launch(); const errs = [];
  const p = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage(); p.on('pageerror', e => errs.push(e.message));
  await p.goto(U + 'login.php'); await p.fill('[name=username]', 'admin'); await p.fill('[name=password]', 'admin12345'); await p.click('button.primary'); await p.waitForLoadState();
  // order page
  await p.goto(U + 'order.php?id=' + oid);
  const v = p.locator('.item-view');
  const a1 = v.nth(0).locator('a.design-file');
  ok(await a1.count() === 2 && /Design file/.test(await a1.nth(0).innerText()) && await a1.nth(0).getAttribute('href') === 'https://drive.google.com/file/d/DFMAIN/view' && await a1.nth(0).getAttribute('target') === '_blank',
    'order page, line 1: “⬇ Design file” opens the original design file in Google Drive');
  ok(/Text file/.test(await a1.nth(1).innerText()) && /DFTXT/.test(await a1.nth(1).getAttribute('href')), 'order page, line 1: “⬇ Text file” (text made in the designer)');
  ok(await v.nth(1).locator('a.design-file').count() === 0, 'order page, line 2: no file → no button');
  // print list
  await p.goto(U + 'print_list.php?show=all');
  const card = p.locator('.pi-files a.design-file[href*="DFMAIN"]');
  ok(await card.count() >= 1, 'Print list: “⬇ Design file” on the line');
  ok(await p.locator('.pi-files a.design-file[href*="DFTXT"]').count() >= 1, 'Print list: “⬇ Text file” on the line');
  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  if (process.env.SHOT) { await p.goto(U + 'order.php?id=' + oid); await p.locator('.item-view').first().screenshot({ path: process.env.SHOT }); await p.goto(U + 'print_list.php?show=all'); await p.locator('.pi-files').first().locator('xpath=ancestor::*[contains(@class,"pi-") or self::article or self::li][1]').screenshot({ path: process.env.SHOT.replace('.png', '-pl.png') }).catch(() => {}); }
  sql(`DELETE FROM order_items WHERE order_id = ${oid}; DELETE FROM orders WHERE id = ${oid}`); sql("DELETE FROM designs WHERE name IN ('DFILE Tee', 'DFILE Plain')");
  await b.close(); console.log(fails ? fails + ' FAILED' : 'ALL PASSED'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
