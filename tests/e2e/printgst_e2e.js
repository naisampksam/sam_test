// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// GST on print-only jobs: a “Print only” item (their own T-shirt) is billed at 18% (Settings → “GST % for print-only
// jobs”), in the live preview while creating the order and on the saved bill; T-shirts stay at the default 5%.
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/');
(async () => {
  sql("DELETE FROM settings WHERE k = 'inv_print_only_gst'");
  const b = await chromium.launch(); const errs = [];
  const p = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
  p.on('pageerror', e => errs.push(e.message)); p.on('dialog', d => d.accept());
  await p.goto(U + 'login.php'); await p.fill('[name=username]', 'admin'); await p.fill('[name=password]', 'admin12345'); await p.click('button'); await p.waitForLoadState();

  // Settings shows the new rate, 18 to start with
  await p.goto(U + 'admin/settings.php');
  ok(await p.inputValue('[name=inv_print_only_gst]') === '18', 'Settings: “GST % for print-only jobs” = 18');

  // a print-only order: 10 pieces at ₹100, no shipping → ₹1,000 + 18% = ₹1,180
  await p.goto(U + 'order.php?new=1');
  await p.fill('[name=customer_id]', 'C1214');
  const c = p.locator('#items .item-card').first();
  await c.locator('[data-type-toggle][value=print_only]').check({ force: true });
  await c.locator('[name$="[quantity]"]').fill('10');
  await c.locator('[data-rate]').fill('100');
  await c.locator('[name$="[custom_print]"]').fill('A4 DTF on their T-shirts').catch(() => {});
  await p.waitForFunction(() => /1,180/.test((document.getElementById('billPreview') || {}).textContent || ''), null, { timeout: 8000 }).catch(() => {});
  const prev = (await p.locator('#billPreview').innerText()).replace(/\s+/g, ' ');
  ok(/₹180\.00/.test(prev) && /Total ₹1,180\.00/.test(prev), 'live preview while creating: 10 × ₹100 + 18% GST ₹180 = ₹1,180 — ' + prev.slice(0, 160));
  await p.click('.sticky-actions .btn.primary'); await p.waitForURL(/order\.php\?id=\d+/, { timeout: 15000 }).catch(() => {});
  const oid = new URL(p.url()).searchParams.get('id');
  const bill = oid ? sql(`SELECT CONCAT_WS('|', b.total, GROUP_CONCAT(DISTINCT i.gst_rate)) FROM bills b JOIN bill_items i ON i.bill_id = b.id WHERE b.order_id = ${oid} GROUP BY b.id`) : '';
  ok(bill === '1180.00|18.00', 'saved bill: total ₹1,180, GST 18% — ' + bill);
  // this order only: change its GST % (e.g. 12%) on the order → bill follows; field shows only for print-only / DTF
  if (oid) {
    await p.goto(U + 'order.php?id=' + oid + '&edit=1');
    await p.locator('[data-pgst-wrap]').waitFor({ state: 'visible', timeout: 5000 }).catch(() => {});
    ok(await p.locator('[data-pgst-wrap]').isVisible() && await p.inputValue('[data-bpgst]') === '18', 'order: “GST % on print only / DTF” shows 18');
    await p.fill('[data-bpgst]', '12');
    await p.waitForFunction(() => /1,120/.test((document.getElementById('billPreview') || {}).textContent || ''), null, { timeout: 8000 }).catch(() => {});
    ok(/Total ₹1,120\.00/.test((await p.locator('#billPreview').innerText()).replace(/\s+/g, ' ')), 'preview follows the typed 12%: ₹1,120');
    await p.click('.sticky-actions .btn.primary'); await p.waitForLoadState();
    const b2 = sql(`SELECT CONCAT_WS('|', b.total, b.print_gst, GROUP_CONCAT(DISTINCT i.gst_rate)) FROM bills b JOIN bill_items i ON i.bill_id = b.id WHERE b.order_id = ${oid} GROUP BY b.id`);
    ok(b2 === '1120.00|12.00|12.00', 'saved: this order billed at 12% — ' + b2);
    sql(`UPDATE orders SET deleted_at = NOW() WHERE id = ${oid}`);
  }
  // a normal printed T-shirt order: no print-only GST field
  await p.goto(U + 'order.php?new=1');
  ok(!(await p.locator('[data-pgst-wrap]').isVisible()), 'T-shirt order: the print-only GST field is hidden');

  // the rate follows Settings
  await p.goto(U + 'admin/settings.php');
  await p.fill('[name=inv_print_only_gst]', '12');
  await Promise.all([p.waitForNavigation(), p.locator('form:has([name=inv_print_only_gst]) button.primary').first().click()]);
  ok(sql("SELECT v FROM settings WHERE k = 'inv_print_only_gst'") === '12', 'changed in Settings to 12%');
  sql("DELETE FROM settings WHERE k = 'inv_print_only_gst'");
  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  await b.close();
  console.log(fails ? `${fails} FAILED` : 'ALL PASSED');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
