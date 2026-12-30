// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Bank check search: “Find it” on a bill searches every bank line (amount, name, UTR, date), “Show matched too” lists
// lines already matched (green, can't be picked); left-over lines search bills and partner payments; partner payments
// search bank lines; every tab has a search box. “Partner orders & wallets”: partner orders (not in Bills) and what is
// left in each wallet — a wallet recharge can never be ticked for a bill.
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/'), ROOT = __dirname + '/../..';
const day = n => new Date(Date.now() - n * 864e5).toISOString().slice(0, 10);
const php = code => execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; require_once "${ROOT}/inc/orders.php"; require_once "${ROOT}/inc/bank.php"; ${code}'`).toString();
(async () => {
  execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; ensure_schema();'`);
  // clean up earlier runs
  sql("DELETE FROM bank_txns WHERE account = 'BS Test'");
  for (const id of sql("SELECT id FROM orders WHERE customer_name LIKE 'BSTEST%'").split('\n').filter(Boolean)) sql(`DELETE FROM bank_bill_marks WHERE bill_id IN (SELECT id FROM bills WHERE order_id = ${id}); DELETE FROM bills WHERE order_id = ${id}; DELETE FROM orders WHERE id = ${id}`);
  const oldP = sql("SELECT IFNULL(GROUP_CONCAT(id), '') FROM partners WHERE code = 'BSCREW'");
  if (oldP) sql(`DELETE FROM bills WHERE id IN (SELECT bill_id FROM partner_orders WHERE partner_id IN (${oldP})); DELETE FROM partner_orders WHERE partner_id IN (${oldP}); DELETE FROM partner_ledger WHERE partner_id IN (${oldP}); DELETE FROM partners WHERE id IN (${oldP})`);
  // two bills (₹760 and ₹480), a partner with ₹1,000 recharged and a ₹900 order, and bank lines
  const mk = (name, total) => { sql(`INSERT INTO orders (customer_id, customer_name, ship_name, payment_type, created_at, updated_at) VALUES ('C777', '${name}', '${name}', 'prepaid', '${day(2)} 11:00:00', NOW())`);
    const id = sql(`SELECT MAX(id) FROM orders WHERE customer_name = '${name}'`); sql(`INSERT INTO bills (type, number, bill_date, order_id, total, status, created_at) VALUES ('invoice', 'BS-${id}', '${day(2)}', ${id}, ${total}, 'final', NOW())`);
    return [id, sql(`SELECT id FROM bills WHERE order_id = ${id}`)]; };
  const [oA, bA] = mk('BSTEST Asha', 760), [oB, bB] = mk('BSTEST Binu', 480);
  sql(`INSERT INTO partners (name, code, active, approval, pay_mode, created_at) VALUES ('BS Crew', 'BSCREW', 1, 'approved', 'wallet', NOW())`);
  const pid = sql("SELECT id FROM partners WHERE code = 'BSCREW'");
  sql(`INSERT INTO partner_ledger (partner_id, kind, amount, status, ref, note, created_at) VALUES (${pid}, 'payment', 1000, 'ok', '512345678901', 'recharge', '${day(25)} 10:00:00')`);
  const led = sql(`SELECT id FROM partner_ledger WHERE partner_id = ${pid} AND kind = 'payment'`);
  sql(`INSERT INTO bills (type, number, bill_date, total, paid, status, created_at) VALUES ('invoice', 'BSP-1', '${day(3)}', 900, 900, 'final', NOW())`);
  const pbill = sql("SELECT id FROM bills WHERE number = 'BSP-1'");
  sql(`INSERT INTO partner_orders (partner_id, ref, status, ship_name, payment_type, bill_id, created_at) VALUES (${pid}, 'BS-ORD-1', 'accepted', 'Meera', 'prepaid', ${pbill}, '${day(3)} 12:00:00')`);
  sql(`INSERT INTO partner_ledger (partner_id, kind, amount, status, note, created_at) VALUES (${pid}, 'charge', 900, 'ok', 'order BS-ORD-1', '${day(3)} 12:00:00')`);
  const line = (d, amt, txt, extra = '') => { sql(`INSERT INTO bank_txns (account, txn_date, txn_time, particulars, ref, amount, kind, status, created_at${extra ? ', ' + extra.split('=')[0] : ''}) VALUES ('BS Test', '${d}', '', '${txt}', '', ${amt}, '', 'open', NOW()${extra ? ', ' + extra.split('=')[1] : ''})`); return sql(`SELECT MAX(id) FROM bank_txns WHERE account = 'BS Test'`); };
  const L1 = line(day(1), 750, 'UPI IN/600000000001/ASHA K/okicici');
  const L2 = line(day(0), 1000, 'IMPS/700000000002/BSCREW LLP');
  const L3 = line(day(1), 470, 'NEFT 800000000003 BINU TRADERS'); // ₹10 short: the app can't guess it
  const L4 = line(day(4), 1234, 'UPI IN/900000000004/SOMEONE ELSE');
  sql(`UPDATE bank_txns SET status = 'ignored', note = 'refund' WHERE id = ${L4}`);

  // ✓ by itself only on an exact detail: the customer's phone number (or the UTR) in the bank line; same amount alone → a suggestion to tick
  const [oC, bC] = mk('BSTEST Chinnu', 555), [oD, bD] = mk('BSTEST Deepa', 666);
  sql(`UPDATE orders SET ship_phone = '+91 98470 12345' WHERE id = ${oC}`);
  const L5 = line(day(2), 555, 'UPI IN/610000000005/9847012345@ybl/CHINNU');
  const L6 = line(day(2), 666, 'UPI IN/620000000006/someone@okaxis');
  php('bank_match_all();');
  ok(sql(`SELECT CONCAT_WS('|', status, bill_id) FROM bank_txns WHERE id = ${L5}`) === `auto|${bC}`, 'customer’s phone number in the UPI line → ✓ matched by itself');
  ok(sql(`SELECT CONCAT_WS('|', status, bill_id) FROM bank_txns WHERE id = ${L6}`) === `doubt|${bD}`, 'same amount only (no phone / UTR) → not matched by itself, offered to tick');
  const b = await chromium.launch(); const errs = [];
  const p = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage(); p.on('pageerror', e => errs.push(e.message));
  await p.goto(U + 'login.php'); await p.fill('[name=username]', 'admin'); await p.fill('[name=password]', 'admin12345'); await p.click('button.primary'); await p.waitForLoadState();

  // 1. a bill with no same-amount line: Find it → search every bank line
  await p.goto(U + 'bank.php?tab=bills');
  const card = p.locator('#b' + bA);
  ok(await card.count() === 1, 'bill ₹760 is in the To do list');
  await card.locator('summary:has-text("Find it"), summary:has-text("None of these")').first().click();
  const box = card.locator('.bank-search');
  await box.locator('[data-bs-out] .bank-sugg, [data-bs-out] p').first().waitFor();
  await box.locator('[data-bs-q]').fill('ASHA'); await box.locator('[data-bs-go]').click();
  await box.locator('[data-bs-out] [data-pick]').first().waitFor({ timeout: 5000 }).catch(() => {});
  ok(/750/.test(await box.locator('[data-bs-out]').innerText()) && !/1,234/.test(await box.locator('[data-bs-out]').innerText()), 'search by name “ASHA” finds the ₹750 line');
  await box.locator('[data-bs-q]').fill('1234 else'); await box.locator('[data-bs-go]').click(); await p.waitForTimeout(600);
  ok(/Nothing found/.test(await box.locator('[data-bs-out]').innerText()), 'search ₹1234: an already-used line is hidden by default');
  await box.locator('[data-bs-all]').check(); await p.waitForTimeout(600);
  const used = box.locator('[data-bs-out] .bank-sugg.used');
  ok(await used.count() === 1 && /Not a bill/i.test(await used.innerText()) && await used.isDisabled(), '“Show matched too”: the ₹1,234 line shows green with what took it, can’t be picked — ' + (await box.locator('[data-bs-out]').innerText()).replace(/\s+/g, ' '));
  await box.locator('[data-bs-all]').uncheck();
  await box.locator('[data-bs-q]').fill('750'); await box.locator('[data-bs-go]').click();
  await box.locator(`[data-pick="${L1}"]`).waitFor({ timeout: 5000 });
  await Promise.all([p.waitForNavigation(), box.locator(`[data-pick="${L1}"]`).click()]);
  ok(sql(`SELECT CONCAT_WS('|', status, bill_id) FROM bank_txns WHERE id = ${L1}`) === `done|${bA}`, 'picked by amount → the ₹750 line is ticked for the ₹760 bill');

  // 2. bank lines left over: search bills (and partner payments)
  await p.goto(U + 'bank.php?tab=credits');
  await p.fill('[data-row-find]', 'binu');
  ok(await p.locator(`#t${L3}`).isVisible() && await p.locator('.bank-table tbody tr:visible').count() === 1, 'left-over lines: search box filters by name');
  await p.fill('[data-row-find]', '');
  const row = p.locator(`#t${L3}`);
  await row.locator('summary').first().click();
  const bbox = row.locator('.bank-search[data-kind="bills"]');
  await bbox.locator('[data-bs-q]').fill('Binu'); await bbox.locator('[data-bs-go]').click();
  await bbox.locator(`[data-pick="${bB}"]`).waitFor({ timeout: 5000 });
  ok(!/BSP-1/.test(await bbox.locator('[data-bs-out]').innerText()), 'bill search does not offer partner-order bills');
  await Promise.all([p.waitForNavigation(), bbox.locator(`[data-pick="${bB}"]`).click()]);
  ok(sql(`SELECT CONCAT_WS('|', status, bill_id) FROM bank_txns WHERE id = ${L3}`) === `done|${bB}`, 'left-over ₹470 line → picked bill BS (₹480) by searching the name');

  // 3. partner payments: Find it → search bank lines → pick
  await p.goto(U + 'bank.php?tab=partners');
  await p.fill('[data-row-find]', '512345678901');
  const prow = p.locator('tr', { hasText: 'BS Crew' });
  ok(await prow.isVisible(), 'partner payments: search by UTR');
  await prow.locator('summary').click();
  const pbox = prow.locator('.bank-search');
  await pbox.locator('[data-bs-q]').fill('BSCREW'); await pbox.locator('[data-bs-go]').click();
  await pbox.locator(`[data-pick="${L2}"]`).waitFor({ timeout: 5000 });
  await Promise.all([p.waitForNavigation(), pbox.locator(`[data-pick="${L2}"]`).click()]);
  ok(sql(`SELECT CONCAT_WS('|', status, kind, ledger_id) FROM bank_txns WHERE id = ${L2}`) === `done|partner|${led}`, 'the ₹1,000 bank line is matched to BS Crew’s recharge');
  // a wallet recharge can never pay a bill
  ok(/wallet recharge/.test(php(`echo bank_decide(${L2}, "bill", "${bA}");`)) && sql(`SELECT kind FROM bank_txns WHERE id = ${L2}`) === 'partner', 'the recharge line can’t be ticked for a bill');

  // 4. partner orders & wallets
  await p.goto(U + 'bank.php?tab=porders');
  const wrow = p.locator('[data-find-table="wallets"] tr', { hasText: 'BS Crew' });
  const wt = await wrow.innerText();
  ok(/1,000/.test(wt) && /900/.test(wt) && /₹100/.test(wt), 'wallet: recharged ₹1,000, orders ₹900, ₹100 left — ' + wt.replace(/\s+/g, ' '));
  ok(/1,000/.test(await wrow.locator('[data-l="In the bank"]').innerText()), 'wallet: the ₹1,000 recharge is in the bank');
  const orow = p.locator('[data-find-table="porders"] tr', { hasText: 'BS-ORD-1' });
  ok(await orow.count() === 1 && /Paid/i.test(await orow.innerText()), 'partner order BS-ORD-1 listed, paid from the wallet');
  await p.fill('[data-row-find="porders"]', 'meera');
  ok(await orow.isVisible(), 'partner orders: search by customer name');
  await p.goto(U + 'bank.php?tab=bills&bf=all');
  ok(!(await p.locator('.bank-bill', { hasText: 'BSP-1' }).count()), 'partner order bills are not in Bills');

  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  // tidy up
  sql("DELETE FROM bank_txns WHERE account = 'BS Test'");
  for (const id of [oA, oB, oC, oD]) sql(`DELETE FROM bills WHERE order_id = ${id}; DELETE FROM orders WHERE id = ${id}`);
  sql(`DELETE FROM bills WHERE id = ${pbill}; DELETE FROM partner_orders WHERE partner_id = ${pid}; DELETE FROM partner_ledger WHERE partner_id = ${pid}; DELETE FROM partners WHERE id = ${pid}`);
  await b.close(); console.log(fails ? fails + ' FAILED' : 'ALL PASSED'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
