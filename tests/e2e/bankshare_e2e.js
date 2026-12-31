// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// One payment for two orders: a customer pays ₹1,000 once for two ₹500 bills. Ticking the ₹1,000 line on the first bill
// gives it ₹500; the other ₹500 is offered on the second bill as “balance from another order”; Undo on one bill frees
// only its share.
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/'), ROOT = __dirname + '/../..';
const day = n => new Date(Date.now() - n * 864e5).toISOString().slice(0, 10);
(async () => {
  execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; ensure_schema();'`);
  sql("DELETE a FROM bank_allocs a JOIN bank_txns t ON t.id = a.txn_id WHERE t.account = 'Share Test'; DELETE FROM bank_txns WHERE account = 'Share Test'");
  for (const id of sql("SELECT id FROM orders WHERE customer_name LIKE 'SHARETEST%'").split('\n').filter(Boolean)) sql(`DELETE FROM bills WHERE order_id = ${id}; DELETE FROM orders WHERE id = ${id}`);
  const mk = (name, total) => { sql(`INSERT INTO orders (customer_id, customer_name, ship_name, payment_type, created_at, updated_at) VALUES ('C888', '${name}', '${name}', 'prepaid', '${day(2)} 11:00:00', NOW())`);
    const id = sql(`SELECT MAX(id) FROM orders WHERE customer_name = '${name}'`); sql(`INSERT INTO bills (type, number, bill_date, order_id, total, status, created_at) VALUES ('invoice', 'SH-${id}', '${day(2)}', ${id}, ${total}, 'final', NOW())`);
    return [id, sql(`SELECT id FROM bills WHERE order_id = ${id}`)]; };
  const [oA, bA] = mk('SHARETEST Ammu one', 500), [oB, bB] = mk('SHARETEST Ammu two', 500);
  sql(`INSERT INTO bank_txns (account, txn_date, txn_time, particulars, ref, amount, kind, status, created_at) VALUES ('Share Test', '${day(1)}', '', 'UPI IN/777000000001/AMMU', '', 1000, '', 'open', NOW())`);
  const L = sql("SELECT id FROM bank_txns WHERE account = 'Share Test'");
  const b = await chromium.launch(); const errs = [];
  const p = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage(); p.on('pageerror', e => errs.push(e.message));
  await p.goto(U + 'login.php'); await p.fill('[name=username]', 'admin'); await p.fill('[name=password]', 'admin12345'); await p.click('button.primary'); await p.waitForLoadState();
  await p.goto(U + 'bank.php?tab=bills');
  // bill A: Find it → search 1000 → pick the ₹1,000 line
  const cA = p.locator('#b' + bA);
  await cA.locator('summary:has-text("Find it"), summary:has-text("None of these")').first().click();
  const box = cA.locator('.bank-search');
  await box.locator('[data-bs-q]').fill('1000'); await box.locator('[data-bs-go]').click();
  await box.locator(`[data-pick="${L}"]`).waitFor({ timeout: 5000 });
  await Promise.all([p.waitForNavigation(), box.locator(`[data-pick="${L}"]`).click()]);
  ok(sql(`SELECT GROUP_CONCAT(CONCAT(bill_id, ':', amount)) FROM bank_allocs WHERE txn_id = ${L}`) === `${bA}:500.00`, 'the ₹1,000 line ticked for bill A gives it ₹500 (what it needs)');
  await p.goto(U + 'bank.php?tab=bills&bf=all');
  ok(/of a ₹1,000(\.00)? payment/.test(await p.locator('#b' + bA).innerText()) && /500(\.00)? still free/.test(await p.locator('#b' + bA).innerText()), 'bill A: ✓ in the bank — “of a ₹1,000 payment · ₹500 still free for another bill”');
  // bill B: the other ₹500 is offered as the balance from another order
  const cB = p.locator('#b' + bB);
  const tB = await cB.innerText();
  ok(/balance from another order/i.test(tB) && /left of a ₹1,000/.test(tB) && /SH-/.test(tB), 'bill B: the ₹500 left is offered — “balance from another order · left of a ₹1,000 payment · used for SH-…”');
  await Promise.all([p.waitForNavigation(), cB.locator('.bank-cand button').first().click()]);
  ok(sql(`SELECT GROUP_CONCAT(CONCAT(bill_id, ':', amount) ORDER BY id) FROM bank_allocs WHERE txn_id = ${L}`) === `${bA}:500.00,${bB}:500.00`, 'ticked on bill B → the one payment pays both bills (₹500 + ₹500)');
  await p.goto(U + 'bank.php?tab=bills&bf=all');
  ok(/In the bank/i.test(await p.locator('#b' + bB).innerText()) && /shared with another bill/.test(await p.locator('#b' + bB).innerText()), 'bill B: ✓ in the bank, shared with another bill');
  // the line is fully used: not offered elsewhere
  const left = JSON.parse(execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; require_once "${ROOT}/inc/orders.php"; require_once "${ROOT}/inc/bank.php"; echo json_encode(bank_search_lines("1000"));'`).toString());
  ok(!left.some(x => x.id === +L), 'fully used: the line is no longer offered as free');
  // Undo on bill B frees only its share
  await Promise.all([p.waitForNavigation(), p.locator('#b' + bB).locator('button:has-text("Undo")').first().click()]);
  ok(sql(`SELECT GROUP_CONCAT(CONCAT(bill_id, ':', amount)) FROM bank_allocs WHERE txn_id = ${L}`) === `${bA}:500.00` && sql(`SELECT status FROM bank_txns WHERE id = ${L}`) === 'done', 'Undo on bill B: only its ₹500 is freed; bill A keeps its share');
  // 2. a line ticked before split payments (whole ₹1,000 on bill A): after the update bill A keeps ₹500, ₹500 is free
  sql(`DELETE FROM bank_allocs WHERE txn_id = ${L}; INSERT INTO bank_allocs (txn_id, bill_id, amount, created_at) VALUES (${L}, ${bA}, 1000, NOW()); UPDATE bank_txns SET status = 'done', kind = 'order', bill_id = ${bA}, order_id = ${oA}, matched_by = 1 WHERE id = ${L}; DELETE FROM settings WHERE k = 'bank_allocs_cap'`);
  execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; require_once "${ROOT}/inc/schema.php"; migrate(db());'`);
  ok(sql(`SELECT amount FROM bank_allocs WHERE txn_id = ${L}`) === '500.00', 'old tick (whole ₹1,000 on a ₹500 bill) → bill keeps ₹500, ₹500 free again');
  // 3. Bank lines tab: the line shows what it paid and what is left, and “Pick the other bill” gives the rest to bill B
  await p.goto(U + 'bank.php?tab=credits&st=open');
  const row = p.locator('#t' + L);
  ok(/Paid: Bill SH-\d+ ₹500(\.00)? · ₹500(\.00)? left/.test(await row.innerText()), 'Bank lines (✗ No bill yet): “Paid: Bill … ₹500 · ₹500 left”');
  await row.locator('summary:has-text("Pick the other bill")').click();
  const bx = row.locator('.bank-search'); await bx.locator('[data-bs-q]').fill(sql(`SELECT number FROM bills WHERE id = ${bB}`)); await bx.locator('[data-bs-go]').click();
  await bx.locator(`[data-pick="${bB}"]`).waitFor({ timeout: 5000 });
  await Promise.all([p.waitForNavigation(), bx.locator(`[data-pick="${bB}"]`).click()]);
  ok(sql(`SELECT GROUP_CONCAT(CONCAT(bill_id, ':', amount) ORDER BY id) FROM bank_allocs WHERE txn_id = ${L}`) === `${bA}:500.00,${bB}:500.00`, 'Pick the other bill → ₹500 + ₹500');
  // 4. matched by order number: the order's bill takes ₹500, the rest stays free
  sql(`DELETE FROM bank_allocs WHERE txn_id = ${L}; UPDATE bank_txns SET status = 'open', kind = '', bill_id = NULL, order_id = NULL, matched_by = NULL WHERE id = ${L}`);
  const r4 = execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; require_once "${ROOT}/inc/orders.php"; require_once "${ROOT}/inc/bank.php"; echo json_encode(bank_decide(${L}, "order", "${oA}"));'`).toString().trim();
  ok(sql(`SELECT GROUP_CONCAT(CONCAT(bill_id, ':', amount)) FROM bank_allocs WHERE txn_id = ${L}`) === `${bA}:500.00`, 'matched by order number → its bill takes ₹500, ₹500 left');
  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  sql(`DELETE FROM bank_allocs WHERE txn_id = ${L}; DELETE FROM bank_txns WHERE id = ${L}`);
  for (const id of [oA, oB]) sql(`DELETE FROM bills WHERE order_id = ${id}; DELETE FROM orders WHERE id = ${id}`);
  await b.close(); console.log(fails ? fails + ' FAILED' : 'ALL PASSED'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
