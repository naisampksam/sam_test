// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Bank check: upload a bank statement (CSV here; a password-protected PDF too) → money-in lines saved (money out
// left out), each matched: an order's bill within ₹1 (₹542.20 comes in as ₹542) made that day or the day before →
// ✓ matched; two orders with the same amount that day → ? doubt (a person ticks ✓ Yes); nothing near → not matched
// a partner's recharge with their name in the bank text → ✓ (Partner payments tab). The team works from the BILLS:
// tick the bank line a bill shows, pick another line (“None of these”), mark “paid another way”, or Undo (the line
// stays free). Left-over lines: “Not a bill”. The same statement again adds nothing.
// Needs partner_e2e first (partner PTEST1 “Test Crew”). Needs qpdf for the password PDF (skipped without it).
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
const fs = require('fs');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/');
const ROOT = __dirname + '/../..', SH = __dirname + '/shots/';
const day = n => { const d = new Date(Date.now() - n * 864e5); return d.toISOString().slice(0, 10); };
const dmy = iso => iso.split('-').reverse().join('-');
(async () => {
  // clean up earlier runs
  sql("DELETE FROM bank_txns WHERE account LIKE 'Test%'; DELETE FROM bank_imports WHERE account LIKE 'Test%'");
  for (const id of sql("SELECT id FROM orders WHERE customer_name LIKE 'BANKTEST%'").split('\n').filter(Boolean)) sql(`DELETE FROM bill_payments WHERE bill_id IN (SELECT id FROM bills WHERE order_id = ${id}); DELETE FROM bills WHERE order_id = ${id}; DELETE FROM orders WHERE id = ${id}`);
  sql("DELETE FROM partner_ledger WHERE note = 'BANKTEST'");
  execSync(`php -r 'require "${__dirname}/../../inc/bootstrap.php"; ensure_schema();'`); // the newest tables
  sql("DELETE m FROM bank_bill_marks m JOIN bills b ON b.id = m.bill_id WHERE b.number LIKE 'BT-%'");
  // orders with their bills: A ₹542.20 (3 days ago) · B and C ₹999 the same day · D ₹1,234 ten days ago
  const mk = (name, total, d) => {
    sql(`INSERT INTO orders (customer_id, customer_name, ship_name, payment_type, created_at, updated_at) VALUES ('C1214', '${name}', '${name}', 'prepaid', '${d} 11:00:00', NOW())`);
    const id = sql(`SELECT MAX(id) FROM orders WHERE customer_name = '${name}'`);
    sql(`INSERT INTO bills (type, number, bill_date, order_id, total, status, created_at) VALUES ('invoice', 'BT-${id}', '${d}', ${id}, ${total}, 'final', NOW())`);
    return id;
  };
  const A = mk('BANKTEST A', 542.20, day(3)), B = mk('BANKTEST B', 999, day(5)), C = mk('BANKTEST C', 999, day(5)), D = mk('BANKTEST D', 1234, day(10));
  // E: ₹2,000 paid in two parts typed in the ERP — ₹500 (UPI, 12 days ago) and ₹1,500 (UPI, paid 2 days ago, typed yesterday)
  const E = mk('BANKTEST E', 2000, day(14));
  const billE = sql(`SELECT id FROM bills WHERE order_id = ${E}`);
  // F: ₹294 bill with its ₹294 UPI payment typed twice
  const F = mk('BANKTEST F', 294, day(6)), billF = sql(`SELECT id FROM bills WHERE order_id = ${F}`);
  sql(`INSERT INTO bill_payments (bill_id, amount, mode, paid_on, note, created_at) VALUES (${billF}, 294, 'UPI', '${day(6)}', '', NOW()), (${billF}, 294, 'UPI', '${day(6)}', '', NOW())`);
  sql(`INSERT INTO bill_payments (bill_id, amount, mode, paid_on, note, created_at) VALUES (${billE}, 500, 'UPI', '${day(12)}', 'UTR 655555555555', '${day(12)} 10:00:00'), (${billE}, 1500, 'UPI', '${day(2)}', '', '${day(1)} 18:00:00')`);
  // a ✓ by itself needs an exact detail in the bank line: A's phone number; E's ₹500 and the partner's recharge by their UTR
  sql(`UPDATE orders SET ship_phone = '98000 00542' WHERE id = ${A}`);
  const noOf = id => execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; echo order_no(${id});'`).toString();
  const pid = sql("SELECT id FROM partners WHERE code = 'PTEST1'"), pname = sql(`SELECT name FROM partners WHERE id = ${pid}`);
  sql(`INSERT INTO partner_ledger (partner_id, kind, amount, status, note, created_at) VALUES (${pid}, 'payment', 2500, 'pending', 'BANKTEST', '${day(1)} 10:00:00')`);
  sql(`UPDATE partner_ledger SET ref = '644444444444' WHERE note = 'BANKTEST'`);
  const L = sql("SELECT id FROM partner_ledger WHERE note = 'BANKTEST'");
  // the statement: money in (₹542 without the paise, ₹999, ₹1,234 eight days late, the partner's IMPS, a refund) and money out
  const csv = ['Statement of account', 'Tran Date,Particulars,Chq/Ref No,Withdrawal,Deposit,Balance',
    `${dmy(day(3))},UPI IN/611111111111/9800000542@okaxis/5699,,,542.00,10542.00`,
    `${dmy(day(5))},UPI IN/622222222222/customer-b@ybl/5699,,,999.00,11541.00`,
    `${dmy(day(2))},MB FTB/633333333333/LATE PAYER/,,,1234.00,12775.00`,
    `${dmy(day(1))},FT IMPS/IFI/644444444444/${pname.toUpperCase()} LLP/null,,,2500.00,15275.00`,
    `${dmy(day(1))},NEFT REFUND FROM SUPPLIER,,,50000.00,65275.00`,
    `${dmy(day(13))},UPI IN/655555555555/esplit@okaxis/5699,,,500.00,65775.00`,
    `${dmy(day(9))},UPI IN/666666666666/esplit@okaxis/5699,,,1500.00,67275.00`,
    `${dmy(day(1))},NFT/FBBT555 FABRIC SUPPLIER,,20000.00,,45275.00`].join('\n');
  fs.writeFileSync(SH + 'bank-test.csv', csv);

  const b = await chromium.launch(); const errs = [];
  const p = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage(); p.on('pageerror', e => errs.push(e.message)); p.on('dialog', d => d.accept());
  await p.goto(U + 'login.php'); await p.fill('[name=username]', 'admin'); await p.fill('[name=password]', 'admin12345'); await p.click('button.primary'); await p.waitForLoadState();

  // 1. menu → Bank check; upload the CSV
  await p.goto(U + 'orders.php');
  ok(await p.locator('a[href$="bank.php"]').count() >= 1, 'menu has “Bank check”');
  await p.goto(U + 'bank.php');
  if (!(await p.locator('#upload').evaluate(d => d.open))) await p.click('#upload summary');
  await p.setInputFiles('#bankFile', SH + 'bank-test.csv');
  await p.waitForSelector('#bankSave:not([hidden])', { timeout: 20000 });
  ok(/8 lines read — 7 money in/.test(await p.locator('#bankMsg').innerText()) && await p.locator('#bankPrev tbody tr').count() === 7, 'statement read in the browser: 8 lines, 7 money in (money out not saved) — ' + await p.locator('#bankMsg').innerText());
  await p.fill('#bankAcct', 'TestBank ••0001');
  await Promise.all([p.waitForNavigation(), p.click('#bankSave button.primary')]);
  ok(/7 money-in lines saved\. Matched: 3 ✓, 2 to check, 2 not matched/.test(await p.locator('.alert').first().innerText()), 'saved and matched: ' + await p.locator('.alert').first().innerText());
  ok(/^auto\|/.test(sql(`SELECT CONCAT_WS('|', status, bill_id) FROM bank_txns WHERE account = 'TestBank ••0001' AND amount = 500`)) && sql(`SELECT bill_id FROM bank_txns WHERE account = 'TestBank ••0001' AND amount = 500`) === billE,
    'split payment: the ₹500 line (a day before it was typed) → ✓ bill E');
  ok(sql(`SELECT CONCAT_WS('|', status, bill_id) FROM bank_txns WHERE account = 'TestBank ••0001' AND amount = 1500`) === `doubt|${billE}`, 'split payment: the ₹1,500 line came a week before it was typed → ? guessed for bill E');
  const st = amt => sql(`SELECT CONCAT_WS('|', status, IFNULL(order_id, ''), IFNULL(ledger_id, ''), kind) FROM bank_txns WHERE account = 'TestBank ••0001' AND amount = ${amt}`);
  ok(st(542) === `auto|${A}||order`, `₹542 (bill ₹542.20, order 3 days ago) → ✓ matched to ${noOf(A)}`);
  ok(/^doubt\|(\d+)\|\|order$/.test(st(999)) && [B, C].includes(st(999).split('|')[1]), '₹999 with two ₹999 orders that day → ? doubt, one of them suggested');
  ok(st(1234) === 'open|||', '₹1,234 eight days after the order → not matched');
  ok(st(2500) === `auto||${L}|partner`, `₹2,500 IMPS with the recharge’s UTR → ✓ the partner's recharge`);
  ok(st(50000) === 'open|||', 'supplier refund → not matched');
  // fake screenshots: Partner money “To check” shows whether the money is in the bank
  sql(`INSERT INTO partner_ledger (partner_id, kind, amount, status, note, created_at) VALUES (${pid}, 'payment', 777, 'pending', 'BANKTEST', '${day(2)} 11:00:00')`);
  await p.goto(U + 'partner_money.php');
  const chk = amt => p.locator('.pm-check', { hasText: '₹' + amt }).locator('.bank-proof');
  ok(/In the bank/.test(await chk('2,500').innerText()) && await chk('2,500').evaluate(e => e.classList.contains('found')), 'To check: the ₹2,500 matched in the bank → ✓ In the bank');
  ok(/Not in the uploaded bank statements/.test(await chk('777').innerText()) && await chk('777').evaluate(e => e.classList.contains('missing')), 'To check: ₹777 with no bank line → ⚠ may be fake');
  ok(/not in the uploaded bank statements/.test(await p.locator('.pm-check', { hasText: '₹777' }).locator('button[value=confirm]').getAttribute('onclick') || '')
    && !(await p.locator('.pm-check', { hasText: '₹2,500' }).locator('button[value=confirm]').getAttribute('onclick')), '✓ Received asks “did you see it in the bank app?” only when not in the bank');

  // 2. Bills tab (the start page): to do = the ₹999 bills B and C and the ₹1,234 bill D; A is in the bank
  const billOf = id => sql(`SELECT id FROM bills WHERE order_id = ${id}`);
  const card = id => p.locator('#b' + billOf(id));
  await p.goto(U + 'bank.php');
  ok(await p.locator('nav.tabs a.on').innerText() === '🧾 Bills' && await card(B).count() === 1 && await card(C).count() === 1 && await card(D).count() === 1 && await card(A).count() === 0,
    'Bills tab first; “To do”: B, C, D (A is in the bank)');
  ok(/Which bank line|Is this the money/.test(await card(B).innerText()) && /999/.test(await card(B).locator('.bank-cand').first().innerText()), 'bill B: the ₹999 bank line to tick');
  await Promise.all([p.waitForNavigation(), card(B).locator('.bank-cand button').first().click()]);
  ok(st(999) === `done|${B}||order`, 'ticked on bill B → that bank line is B’s money');
  ok(await card(C).count() === 1 && /Not in the bank/i.test(await card(C).innerText()), 'bill C (same amount): now “✗ Not in the bank” — the line is taken');
  // D: its line came 8 days later — “Find it” lists it
  await card(D).locator('summary:has-text("Find it")').click();
  await Promise.all([p.waitForNavigation(), card(D).locator('.bank-sugg', { hasText: '1,234' }).first().click()]);
  ok(st(1234) === `done|${D}||order`, 'bill D: “Find it” → picked the ₹1,234 line');
  // C was paid in cash
  await card(C).locator('summary').click();
  await card(C).locator('select[name=note]').selectOption('Cash');
  await Promise.all([p.waitForNavigation(), card(C).locator('.bank-way button').click()]);
  ok(sql(`SELECT note FROM bank_bill_marks WHERE bill_id = ${billOf(C)}`) === 'Cash' && await card(C).count() === 0, 'bill C: “Paid another way: Cash” → off the to-do list');
  // Undo on A: the line stays free (Match again does not put it back), then tick it again
  await p.goto(U + 'bank.php?tab=bills&bf=in');
  await Promise.all([p.waitForNavigation(), card(A).locator('button:has-text("Undo")').click()]);
  await p.goto(U + 'bank.php'); await Promise.all([p.waitForNavigation(), p.click('button:has-text("Match again")')]);
  ok(/^open\|\|\|/.test(st(542)), 'Undo → the ₹542 line is free and “Match again” leaves it');
  await p.goto(U + 'bank.php');
  await Promise.all([p.waitForNavigation(), card(A).locator('.bank-cand button').first().click()]);
  ok(st(542) === `done|${A}||order`, 'ticked again on bill A');
  // F: a payment typed twice → one part to find and a warning, not two
  ok(await card(F).locator('.bank-part').count() === 1 && /looks typed twice/.test(await card(F).innerText()) && /₹588\.00/.test(await card(F).innerText()), 'bill F: payment typed twice → one part + “looks typed twice — check the bill’s payments”');
  // E: split payment shown part by part, by its last payment date; tick the ₹1,500 line
  ok(/2 payments typed in the ERP/.test(await card(E).innerText()) && /₹500\.00 of ₹2,000\.00 found/.test(await card(E).innerText()) && /last paid/.test(await card(E).innerText()),
    'bill E: “2 payments typed in the ERP · ₹500 of ₹2,000 found”, dated by its last payment');
  ok(/7 days before/.test(await card(E).locator('.bank-cand').first().innerText()), 'bill E: the ₹1,500 line offered (7 days before the payment was typed)');
  await Promise.all([p.waitForNavigation(), card(E).locator('.bank-cand button').first().click()]);
  ok(sql(`SELECT GROUP_CONCAT(status ORDER BY amount) FROM bank_txns WHERE bill_id = ${billE}`) === 'auto,done' && await card(E).count() === 0, 'bill E: both parts in the bank → off the to-do list');
  await p.goto(U + 'bank.php?tab=bills&bf=in');
  ok(/In the bank[\s\S]*500[\s\S]*In the bank[\s\S]*1,500/i.test(await card(E).innerText()), 'bill E (In the bank): each part with its own bank line');
  // search
  await p.goto(U + 'bank.php?tab=bills&bf=all');
  await p.fill('[data-bank-find]', 'BANKTEST D');
  ok(await card(D).isVisible() && !(await card(A).isVisible()), 'search finds a bill by name');
  ok(/C1214/.test(await card(D).innerText()), 'each bill shows the customer number (C1214)');
  await p.fill('[data-bank-find]', 'c1214');
  ok(await card(D).isVisible() && await card(A).isVisible(), 'search by customer number');

  // 3. Bank lines left over: the supplier refund → “Not a bill”
  await p.goto(U + 'bank.php?tab=credits');
  const row = amt => p.locator('tr', { has: p.locator(`td.num:has-text("${Number(amt).toLocaleString('en-IN', { minimumFractionDigits: 2 })}")`) }).first();
  ok(await row(50000).count() === 1, 'left over: the ₹50,000 refund (no bill)');
  await row(50000).locator('summary').click();
  await Promise.all([p.waitForNavigation(), row(50000).locator('button:has-text("Not a bill")').click()]);
  ok(/^ignored\|/.test(st(50000)), 'refund → “Not a bill”');
  // 4. Partner payments tab
  await p.goto(U + 'bank.php?tab=partners');
  ok(/In the bank/i.test(await p.locator('.bank-table tr', { hasText: pname }).filter({ hasText: /2,500/ }).first().innerText()), 'Partner payments: the ₹2,500 recharge is in the bank');
  // 5. the same statement again adds nothing
  await p.goto(U + 'bank.php'); await p.click('#upload summary').catch(() => {});
  await p.setInputFiles('#bankFile', SH + 'bank-test.csv'); await p.waitForSelector('#bankSave:not([hidden])');
  await p.fill('#bankAcct', 'TestBank ••0001');
  await Promise.all([p.waitForNavigation(), p.click('#bankSave button.primary')]);
  ok(/0 money-in lines saved \(7 already there\)/.test(await p.locator('.alert').first().innerText()) && sql("SELECT COUNT(*) FROM bank_txns WHERE account = 'TestBank ••0001'") === '7', 'same statement again: “already there”, nothing doubled');

  // 6. a password-protected PDF statement (another bank's layout)
  let hasQpdf = true; try { execSync('qpdf --version'); } catch (e) { hasQpdf = false; }
  if (hasQpdf) {
    const g = await b.newPage();
    await g.setContent(`<style>body{font:11px Arial} td,th{padding:6px 8px;text-align:left} .n{text-align:right}</style><p>STATE BANK OF INDIA · Account Number : 00000031234567</p>
      <table><tr><th>Txn Date</th><th>Description</th><th>Ref No.</th><th class=n>Debit</th><th class=n>Credit</th><th class=n>Balance</th></tr>
      <tr><td>${dmy(day(4))}</td><td>BY TRANSFER-UPI/CR/677777777777/PDFPAYER</td><td>677777777777</td><td class=n></td><td class=n>777.00</td><td class=n>5777.00</td></tr>
      <tr><td>${dmy(day(3))}</td><td>TO TRANSFER-RENT</td><td></td><td class=n>3000.00</td><td class=n></td><td class=n>2777.00</td></tr>
      <tr><td>${dmy(day(2))}</td><td>BY TRANSFER-NEFT/ANOTHER CUSTOMER</td><td></td><td class=n></td><td class=n>1500.00</td><td class=n>4277.00</td></tr></table>`);
    await g.pdf({ path: SH + 'bank-plain.pdf' }); await g.close();
    execSync(`qpdf --encrypt pass123 owner123 256 -- ${SH}bank-plain.pdf ${SH}bank-locked.pdf`);
    await p.goto(U + 'bank.php'); await p.click('#upload summary').catch(() => {});
    await p.setInputFiles('#bankFile', SH + 'bank-locked.pdf');
    await p.waitForSelector('#bankPwBox:not([hidden])', { timeout: 15000 });
    ok(/has a password/.test(await p.locator('#bankMsg').innerText()), 'password PDF: “This PDF has a password” + password box');
    await p.fill('#bankPw', 'wrong'); await p.click('#bankRead');
    await p.waitForFunction(() => /Wrong password/.test(document.getElementById('bankMsg').textContent), null, { timeout: 15000 }).catch(() => {});
    ok(/Wrong password/.test(await p.locator('#bankMsg').innerText()), 'wrong password: “Wrong password — try again”');
    await p.fill('#bankPw', 'pass123'); await p.click('#bankRead');
    await p.waitForSelector('#bankSave:not([hidden])', { timeout: 15000 });
    ok(/3 lines read — 2 money in/.test(await p.locator('#bankMsg').innerText()) && /SBI ••4567/.test(await p.inputValue('#bankAcct')), 'right password: 3 lines, 2 money in, account “SBI ••4567” found in the PDF — ' + await p.locator('#bankMsg').innerText());
    await p.fill('#bankAcct', 'TestSBI ••4567');
    await Promise.all([p.waitForNavigation(), p.click('#bankSave button.primary')]);
    ok(sql("SELECT GROUP_CONCAT(amount ORDER BY amount) FROM bank_txns WHERE account = 'TestSBI ••4567'") === '777.00,1500.00', 'PDF money-in saved: ₹777, ₹1,500');
  } else console.log('SKIP password PDF (no qpdf)');

  // 7. phone, and staff without Bills
  const ph = await (await b.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  await ph.goto(U + 'login.php'); await ph.fill('[name=username]', 'admin'); await ph.fill('[name=password]', 'admin12345'); await ph.click('button.primary'); await ph.waitForLoadState();
  await ph.goto(U + 'bank.php');
  ok(await ph.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'fits a phone');
  const hash = execSync(`php -r 'echo password_hash("nb12345", PASSWORD_DEFAULT);'`).toString().replace(/\$/g, '\\$');
  sql("DELETE FROM users WHERE username = 'nobank'");
  sql(`INSERT INTO users (username, name, password_hash, role, active, perms, caps, created_at) VALUES ('nobank', 'No Bank', '${hash}', 'staff', 1, '{}', '{"create":1}', NOW())`);
  const n = await (await b.newContext()).newPage();
  await n.goto(U + 'login.php'); await n.fill('[name=username]', 'nobank'); await n.fill('[name=password]', 'nb12345'); await n.click('button.primary'); await n.waitForLoadState();
  ok((await n.goto(U + 'bank.php')).status() === 403, 'staff without Bills: refused');
  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  // tidy up
  sql("DELETE FROM users WHERE username = 'nobank'");
  sql("DELETE FROM bank_txns WHERE account LIKE 'Test%'; DELETE FROM bank_imports WHERE account LIKE 'Test%'; DELETE FROM partner_ledger WHERE note = 'BANKTEST'");
  for (const id of [A, B, C, D, E, F]) sql(`DELETE FROM bill_payments WHERE bill_id IN (SELECT id FROM bills WHERE order_id = ${id}); DELETE FROM bank_bill_marks WHERE bill_id IN (SELECT id FROM bills WHERE order_id = ${id}); DELETE FROM bills WHERE order_id = ${id}; DELETE FROM orders WHERE id = ${id}`);
  await b.close();
  console.log(fails ? `${fails} FAILED` : 'ALL PASSED');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
