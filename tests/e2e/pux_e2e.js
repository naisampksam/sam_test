// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Partner portal ease-of-use: Get started checklist on Home (ticks as product / recharge / first order are done), Help page
// (video placeholder, then the link Looma sets in Partners; English ⇄ Malayalam steps), My account (return address,
// password, team logins), product search on Products, many orders from an Excel/CSV sheet (check, red rows, send),
// COD money: only real cash-on-delivery money can be paid out, the new-order draft comes back, Change / Cancel at the top
// of a waiting order. Needs partner_e2e and pproduct_e2e first (partner PTEST1 with products).
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
const fs = require('fs');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/');
const ROOT = __dirname + '/../..';
const CSV = __dirname + '/shots/pux-bulk.csv';
(async () => {
  // a fresh wallet partner with nothing done yet
  sql("DELETE pl FROM partner_ledger pl JOIN partners p ON p.id = pl.partner_id WHERE p.code = 'PUX1'");
  sql("DELETE po FROM partner_orders po JOIN partners p ON p.id = po.partner_id WHERE p.code = 'PUX1'");
  sql("DELETE pu FROM partner_users pu JOIN partners p ON p.id = pu.partner_id WHERE p.code = 'PUX1'");
  sql("DELETE FROM design_customers WHERE customer_code = 'PUX1'");
  sql("DELETE FROM partners WHERE code = 'PUX1'");
  sql("DELETE FROM settings WHERE k = 'partner_help_video'");
  sql("INSERT INTO partners (name, code, prefix, phone, pay_mode, approval, active, created_at) VALUES ('UX Tees', 'PUX1', 'UX', '9800011122', 'wallet', 'approved', 1, NOW())");
  const pid = sql("SELECT id FROM partners WHERE code = 'PUX1'");
  execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; require "${ROOT}/inc/partners.php"; save_partner_user(${pid}, null, ["username" => "uxboss", "name" => "Uma Boss", "password" => "uxpass123"]);'`);
  sql("DELETE FROM partner_users WHERE username = 'uxhelper'");

  const b = await chromium.launch(); const errs = [];
  const ctx = async () => { const c = await b.newContext({ viewport: { width: 390, height: 844 } }); const p = await c.newPage(); p.on('pageerror', e => errs.push(e.message)); return p; };
  const login = async (t, u, pw) => { await t.goto(U + 'partner/'); await t.fill('[name=username]', u); await t.fill('[name=password]', pw); await Promise.all([t.waitForNavigation(), t.click('.pt-login button')]); };
  const t = await ctx();
  await login(t, 'uxboss', 'uxpass123');

  // 1. Get started checklist
  let st = t.locator('.pt-start');
  ok(await st.count() === 1 && /0 of 3 done/.test(await st.innerText()), 'Home: “Get started — 0 of 3 done”');
  ok(/Create your first product/.test(await st.innerText()) && /Recharge your wallet/.test(await st.innerText()) && /Send your first order/.test(await st.innerText()), '…① product ② recharge ③ first order');
  const tdes = sql("SELECT d.id FROM designs d JOIN design_customers dc ON dc.design_id = d.id WHERE dc.customer_code = 'PTEST1' AND d.active = 1 AND d.product <> '' ORDER BY d.id LIMIT 1");
  const dname = sql(`SELECT name FROM designs WHERE id = ${tdes}`), dcol = sql(`SELECT color FROM designs WHERE id = ${tdes}`);
  sql(`INSERT INTO design_customers (design_id, customer_code, created_at) VALUES (${tdes}, 'PUX1', NOW())`);
  await t.reload();
  ok(await t.locator('.pt-start li.done').count() === 1 && /1 of 3 done/.test(await t.locator('.pt-start').innerText()), 'a product saved → ticked, “1 of 3 done”');

  // 2. Help page
  await t.click('.pt-me summary'); await Promise.all([t.waitForNavigation(), t.click('.pt-menu a:has-text("Help")')]);
  ok(/partner\/help\.php/.test(t.url()) && /Tutorial video coming soon/.test(await t.locator('.pt-video').innerText()), 'menu → Help: “Tutorial video coming soon” until Looma sets the link');
  ok(await t.locator('.pt-guide > li').count() >= 8 && await t.locator('.pt-back').count() === 1, 'Help: step guide with a back link');
  await t.click('.pt-lang button[data-lang="ml"]');
  ok(/ഓർഡർ/.test(await t.locator('.pt-guide').innerText()) && !/Send an order/.test(await t.locator('.pt-guide').innerText()), 'മലയാളം: the steps switch to Malayalam');
  await t.reload();
  ok(/ഓർഡർ/.test(await t.locator('.pt-guide').innerText()), '…and stay Malayalam next time');
  await t.click('.pt-lang button[data-lang="en"]');
  // staff set the video link
  const a = await ctx();
  await a.goto(U + 'login.php'); await a.fill('[name=username]', 'admin'); await a.fill('[name=password]', 'admin12345'); await Promise.all([a.waitForNavigation(), a.click('button.primary')]);
  await a.goto(U + 'admin/partners.php');
  await a.fill('[name=partner_help_video]', 'https://youtu.be/dQw4w9WgXcQ');
  await Promise.all([a.waitForNavigation(), a.locator('[name=partner_help_video]').evaluate(e => e.form.requestSubmit())]);
  ok(sql("SELECT v FROM settings WHERE k = 'partner_help_video'") === 'https://youtu.be/dQw4w9WgXcQ', 'staff: Partners → payment setup saves the tutorial video link');
  await t.reload();
  ok(/youtube-nocookie\.com\/embed\/dQw4w9WgXcQ/.test(await t.locator('.pt-video iframe').getAttribute('src') || ''), 'Help: the video plays in the page');

  // 3. My account
  await t.goto(U + 'partner/account.php');
  await t.fill('[name=slip_brand]', 'UX Brand'); await t.fill('[name=ret_phone]', '9800011122'); await t.fill('[name=ret_address]', '5 Market Road, Kochi'); await t.fill('[name=ret_pincode]', '682001');
  await Promise.all([t.waitForNavigation(), t.click('button:has-text("Save address")')]);
  ok(sql("SELECT CONCAT(slip_brand, '|', ret_address, '|', ret_pincode) FROM partners WHERE code = 'PUX1'") === 'UX Brand|5 Market Road, Kochi|682001', 'My account: return address + label brand saved');
  await t.fill('[name=ret_pincode]', '12'); await Promise.all([t.waitForNavigation(), t.click('button:has-text("Save address")')]);
  ok(/Pincode looks wrong/.test(await t.locator('.pt-note.err').innerText()), 'a wrong pincode is not saved');
  await t.fill('[name=current]', 'wrongpass1'); await t.fill('[name=new]', 'uxnewpass9'); await t.fill('[name=again]', 'uxnewpass9');
  await Promise.all([t.waitForNavigation(), t.click('button:has-text("Change password")')]);
  ok(/current password is not right/.test(await t.locator('.pt-note.err').innerText()), 'password: the current one must be right');
  await t.fill('[name=current]', 'uxpass123'); await t.fill('[name=new]', 'uxnewpass9'); await t.fill('[name=again]', 'uxnewpass9');
  await Promise.all([t.waitForNavigation(), t.click('button:has-text("Change password")')]);
  ok(/Password changed/.test(await t.locator('.pt-note').first().innerText()) && await t.locator('.pt-me').count() === 1, 'password changed — still logged in here');
  const t2 = await ctx(); await login(t2, 'uxboss', 'uxnewpass9');
  ok(await t2.locator('.pt-me').count() === 1, '…the new password works');
  await t.click('.pt-addteam summary');
  await t.fill('.pt-addteam [name=name]', 'Helper'); await t.fill('.pt-addteam [name=username]', 'uxhelper'); await t.fill('.pt-addteam [name=password]', 'helper123');
  await Promise.all([t.waitForNavigation(), t.click('button:has-text("Add login")')]);
  ok(await t.locator('.pt-team li:has-text("@uxhelper")').count() === 1, 'team: a login added');
  await Promise.all([t.waitForNavigation(), t.locator('.pt-team li:has-text("@uxhelper") button').click()]);
  ok(sql("SELECT active FROM partner_users WHERE username = 'uxhelper'") === '0' && /switched off/.test(await t.locator('.pt-team li:has-text("@uxhelper")').innerText()), '…and switched off');
  ok(await t.locator('.pt-team li:has-text("· you") button').count() === 0, 'you can’t switch off your own login');

  // 4. Many orders from a sheet
  fs.writeFileSync(CSV, [
    'Order no,Customer name,Phone,Address,Pincode,Product,Colour,Size,Qty,Front print,Back print,Sleeve,Sleeve print,Payment,COD amount,Notes',
    `A1,Arun K,9876500011,12 MG Road Kochi,682016,${dname},${dcol},M,1,A4,No print,,,Prepaid,,`,
    `A1,,,,,${dname},${dcol},L,2,A4,A3,Both,Pocket,,,`,
    `A2,Divya S,9876500022,Pattom TVM,695004,${dname},,S,1,No print,No print,,,COD,799,`,
    `A3,Bad Row,12345,Somewhere,682016,No Such Product,,M,1,A4,,,,,,`,
  ].join('\n'));
  await t.goto(U + 'partner/order.php?new=1');
  await Promise.all([t.waitForNavigation(), t.click('a:has-text("Upload Excel")')]);
  ok(/partner\/bulk\.php/.test(t.url()) && await t.locator('a:has-text("Sample sheet")').count() === 1, 'New order → Upload Excel: sample sheet + upload');
  const smp = await t.request.get(U + 'partner/bulk.php?sample=1'); const smpT = (await smp.text()).replace(/"/g, '');
  ok(/Order no,Customer name,Phone/.test(smpT) && smpT.includes(dname), 'the sample sheet has the headings and their own product');
  await Promise.all([t.waitForNavigation(), t.setInputFiles('#ptBulkFile', CSV)]);
  const sum = await t.locator('.pt-bulk-sum').innerText();
  ok(/2\s*ready to send/i.test(sum) && /1\s*need fixing/i.test(sum), 'checked: 2 ready, 1 needs fixing');
  const badT = await t.locator('.pt-bulk-list li.bad').innerText();
  ok(/no product called “No Such Product”/.test(badT) && /10-digit mobile/.test(badT), 'the red row says what is wrong');
  ok(/rows 2, 3 · 3 T-shirts/.test(await t.locator('.pt-bulk-list li:has-text("Arun K")').innerText()), 'rows with the same order no. are one order (3 T-shirts)');
  const before = +sql(`SELECT COUNT(*) FROM partner_orders WHERE partner_id = ${pid}`);
  ok(before === 0, 'nothing is sent before tapping Send');
  await Promise.all([t.waitForNavigation(), t.click('button:has-text("Send 2 orders")')]);
  ok(+sql(`SELECT COUNT(*) FROM partner_orders WHERE partner_id = ${pid}`) === 2, 'Send: 2 orders created');
  ok(sql(`SELECT CONCAT(payment_type, ' ', cod_amount) FROM partner_orders WHERE partner_id = ${pid} AND ship_name = 'Divya S'`) === 'cod 799.00', '…the COD one with ₹799 to collect');
  const arun = JSON.parse(sql(`SELECT items FROM partner_orders WHERE partner_id = ${pid} AND ship_name = 'Arun K'`));
  ok(arun.some(x => x.pf === 'A4' && x.pb === 'none' && !x.sd) && arun.some(x => x.pf === 'A4' && x.pb === 'A3' && x.sd === 'B' && x.ssz === 'Logo'), 'sheet print columns: front A4 · back A3 · both sleeves Pocket kept per line');
  const sentNote = await t.locator('.pt-note').allInnerTexts(); ok(sentNote.some(x => /2 orders sent/.test(x)), '“✓ 2 orders sent to Looma” ' + JSON.stringify(sentNote));
  ok(/Plain/.test(await (async () => { await t.goto(U + 'partner/order.php?id=' + sql(`SELECT id FROM partner_orders WHERE partner_id = ${pid} AND ship_name = 'Divya S'`)); return t.locator('.pt-ptext').first().innerText(); })()), '“No print” front and back → plain T-shirt');

  // 5. checklist: order done, recharge done after a payment
  await t.goto(U + 'partner/index.php');
  ok(/2 of 3 done/.test(await t.locator('.pt-start').innerText()), 'Home: first order ticked (2 of 3)');
  sql(`INSERT INTO partner_ledger (partner_id, kind, amount, status, note, created_at) VALUES (${pid}, 'payment', 500, 'pending', 'ux', NOW())`);
  await t.reload();
  ok(await t.locator('.pt-start').count() === 0, 'all done → the checklist goes away');

  // 6. COD money: wallet money is not paid out (first with no order waiting, so nothing is held)
  sql(`UPDATE partner_ledger SET status = 'ok' WHERE partner_id = ${pid}`);
  const waitIds = sql(`SELECT IFNULL(GROUP_CONCAT(id), '') FROM partner_orders WHERE partner_id = ${pid} AND status = 'new'`);
  if (waitIds) sql(`UPDATE partner_orders SET status = 'rejected' WHERE id IN (${waitIds})`);
  await t.goto(U + 'partner/money.php');
  ok(/Nothing to pay out yet/.test(await t.locator('.pt-acts a[href*="v=payout"]').innerText()) && await t.locator('button:has-text("Ask for payout")').count() === 0, 'wallet money only: “Get COD money — nothing to pay out”, no payout form');
  ok(/in your wallet is for your orders/.test(await t.locator('[data-panel=payout] .pt-sub').allInnerTexts().then(x => x.join(' '))), '…“the money in your wallet is for your orders”');
  const err = execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; require "${ROOT}/inc/partners.php"; require "${ROOT}/inc/partner_money.php"; $u = q("SELECT * FROM partner_users WHERE username = ?", ["uxboss"])->fetch(); $u["partner"] = partner_by_id(${pid}); echo partner_payout_request($u, 100, "x");'`).toString();
  ok(/Only cash-on-delivery money/.test(err), 'a payout of wallet money is refused');
  sql(`INSERT INTO partner_ledger (partner_id, kind, amount, status, note, created_at) VALUES (${pid}, 'cod', 300, 'ok', 'ux cod', NOW())`);
  await t.reload();
  ok(/₹300\.00 ready/.test(await t.locator('.pt-acts a[href*="v=payout"]').innerText()) && await t.locator('[data-panel=payout] form [name=amount]').inputValue() === '300', 'COD received ₹300 → “₹300 ready”, payout form with ₹300');
  // orders sent but not accepted yet: their money is held at once — less to use or pay out
  if (waitIds) {
    sql(`UPDATE partner_orders SET status = 'new' WHERE id IN (${waitIds})`);
    const acct = JSON.parse(execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; require "${ROOT}/inc/partners.php"; require "${ROOT}/inc/partner_money.php"; echo json_encode(partner_account(partner_by_id(${pid})));'`).toString());
    await t.reload();
    ok(acct.held > 0 && Math.abs(acct.free - (acct.balance - acct.held)) < 0.01 && /held for \d+ orders? waiting for Looma/.test(await t.locator('.pt-balance').innerText())
      && new RegExp('₹' + Math.abs(acct.free).toLocaleString('en-IN', { minimumFractionDigits: 2 }).replace(/[.,]/g, '\\$&')).test(await t.locator('.pt-balance b').innerText()),
      `waiting orders hold their money at once: wallet ₹${acct.balance} − held ₹${acct.held} = free ₹${acct.free} shown`);
    ok(acct.cod_available <= Math.max(0, acct.free) + 0.01, 'held money can’t be paid out as COD');
  }

  // Money: Get COD money, Statement and Excel each open their own page (with ‹ Money)
  await t.goto(U + 'partner/money.php');
  for (const [sel, title] of [['.pt-acts a[href*="v=payout"]', 'Get COD money'], ['.pt-acts a[href*="v=statement"]', 'Statement'], ['.pt-acts a[href*="excel.php"]', 'Download orders']]) {
    await t.goto(U + 'partner/money.php'); await Promise.all([t.waitForNavigation(), t.click(sel)]);
    ok((await t.locator('h1.pt-title').innerText()) === title && /‹ Money/.test(await t.locator('.pt-back').innerText()) && await t.locator('.pt-acts').count() === 0, `Money → “${title}” opens its own page with ‹ Money`);
  }
  await t.click('.pt-chipbtn:has-text("Last month")');
  const lm = await t.inputValue('[name=from]');
  const dl = await Promise.all([t.waitForEvent('download'), t.click('button:has-text("Download Excel")')]).then(r => r[0]).catch(() => null);
  ok(/-\d{2}-01$/.test(lm) && dl && /orders-.*\.csv$/.test(dl.suggestedFilename()), 'Excel page: “Last month” fills the dates, Download gives the file ' + (dl ? dl.suggestedFilename() : ''));

  // 7. Products search
  for (let i = 1; i <= 5; i++) sql(`INSERT IGNORE INTO design_customers (design_id, customer_code, created_at) SELECT d.id, 'PUX1', NOW() FROM designs d JOIN design_customers dc ON dc.design_id = d.id WHERE dc.customer_code = 'PTEST1' AND d.active = 1 ORDER BY d.id LIMIT ${i}`);
  const nP = +sql("SELECT COUNT(*) FROM design_customers dc JOIN designs d ON d.id = dc.design_id WHERE dc.customer_code = 'PUX1' AND d.active = 1");
  await t.goto(U + 'partner/designs.php');
  if (nP > 3) {
    await t.fill('#ptPSearch', dname.toLowerCase());
    ok(await t.locator(`#ptPGrid .pt-dwrap:visible:has-text("${dname}")`).count() >= 1 && await t.locator('#ptPGrid .pt-dwrap:visible').count() < nP, `Products: search “${dname.toLowerCase()}” narrows the list`);
    await t.fill('#ptPSearch', 'zzqqxx');
    ok(await t.locator('#ptPGrid .pt-dwrap:visible').count() === 0 && await t.locator('#ptPNone').isVisible(), '…“No product matches.”');
  } else ok(await t.locator('#ptPSearch').count() === 0, `Products: ${nP} products — no search box needed'); ok(false, 'need 4+ products for the search check`);

  // 8. Waiting order: Change / Cancel at the top; draft comes back
  const wid = sql(`SELECT id FROM partner_orders WHERE partner_id = ${pid} ORDER BY id LIMIT 1`);
  await t.goto(U + 'partner/order.php?id=' + wid);
  ok(await t.locator('.pt-wait-acts a:has-text("Change")').count() === 1 && await t.locator('.pt-wait-acts button:has-text("Cancel order")').count() === 1, 'waiting order: ✎ Change and ✕ Cancel at the top');
  await t.goto(U + 'partner/order.php?new=1');
  await t.fill('[name=ship_name]', 'Draft Person');
  await t.goto(U + 'partner/order.php?new=1');
  ok(await t.locator('[name=ship_name]').inputValue() === 'Draft Person' && await t.locator('.pt-draft').count() === 1, 'New order: an unsent order comes back as a draft');
  await t.locator('.pt-draft button, .pt-draft a').first().click();
  await t.goto(U + 'partner/order.php?new=1');
  ok(await t.locator('[name=ship_name]').inputValue() === '', '…Clear removes it');

  // 9. back links + no overflow on phone
  for (const pg of ['partner/account.php', 'partner/help.php', 'partner/bulk.php']) {
    await t.goto(U + pg);
    const w = await t.evaluate(() => document.documentElement.scrollWidth);
    ok(await t.locator('.pt-back').count() >= 1 && w <= 390, `${pg}: back link, fits the phone (${w}px)`);
  }
  ok(!errs.length, 'no script errors' + (errs.length ? ': ' + errs.join(' | ') : ''));
  await b.close();
  sql("DELETE FROM partner_users WHERE username = 'uxhelper'");
  console.log(fails ? `${fails} FAILED` : 'ALL PASSED');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); console.log('FAILED'); process.exit(1); });
