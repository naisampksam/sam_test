// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Partner extras: price while creating a product (T-shirt + print size front/back, wholesale at 10+ pieces, shipping
// ₹60 Kerala / ₹80 outside), price on product cards + profit calculator; customers (address book → new order filled
// in); shipped order: one tap “Send tracking” on WhatsApp + public tracking page with their brand (signed link, no
// address); Order again; sales report; monthly statement; staff delete a partner's order → the partner sees it
// cancelled and gets the charge back. Needs pproduct_e2e first (PTEST1 has a product with a T-shirt).
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/');
const ROOT = __dirname + '/../..';
const php = code => execSync(`php -r '${code.replace(/'/g, `'"'"'`)}'`, { cwd: ROOT }).toString();
const PRE = 'require "inc/bootstrap.php"; require "inc/partner_extras.php";';
(async () => {
  // a fresh partner on Looma's default prices, with one product printed A3 on the front
  for (const t of ['partner_ledger', 'partner_orders', 'partner_users']) sql(`DELETE x FROM ${t} x JOIN partners p ON p.id = x.partner_id WHERE p.code = 'PEX1'`);
  sql("DELETE d FROM designs d JOIN design_customers dc ON dc.design_id = d.id WHERE dc.customer_code = 'PEX1'");
  sql("DELETE FROM design_customers WHERE customer_code = 'PEX1'"); sql("DELETE FROM partners WHERE code = 'PEX1'");
  sql("INSERT INTO partners (name, code, prefix, phone, pay_mode, credit_limit, slip_brand, approval, active, created_at) VALUES ('Extra Tees', 'PEX1', 'EX', '9800022233', 'credit', 1000000, 'Moon Wear', 'approved', 1, NOW())");
  const pid = sql("SELECT id FROM partners WHERE code = 'PEX1'");
  php(`${PRE} save_partner_user(${pid}, null, ["username" => "exboss", "name" => "Ezra", "password" => "expass123"]);`);
  const [gsm, prod, col] = sql("SELECT CONCAT(d.gsm, '|', d.product, '|', d.color) FROM designs d JOIN design_customers dc ON dc.design_id = d.id WHERE dc.customer_code = 'PTEST1' AND d.active = 1 AND d.product <> '' ORDER BY d.id LIMIT 1").split('|');
  sql(`INSERT INTO designs (name, code, gsm, product, color, extra, active, created_at) VALUES ('Moon Tee', '', '${gsm}', '${prod}', '${col}', '{"partner":"PEX1"}', 1, NOW())`);
  sql(`UPDATE designs SET front_size = 'A3 (11×16)' WHERE name = 'Moon Tee'`); // usual print: front A3
  const did = sql("SELECT MAX(id) FROM designs WHERE name = 'Moon Tee'");
  sql(`INSERT INTO design_customers (design_id, customer_code, created_at) VALUES (${did}, 'PEX1', NOW())`);

  // 1. prices: print size, wholesale, shipping
  const q = JSON.parse(php(`${PRE} $p = partner_by_id(${pid}); $it = ["design_id" => ${did}, "design" => "Moon Tee", "gsm" => "${gsm}", "product" => "${prod}", "color" => "${col}", "size" => "M", "src" => "new", "pset" => 1, "pf" => "A3", "pb" => "none", "sd" => "", "sm" => "", "ssz" => ""];
    $one = partner_price_lines($p, [$it + ["qty" => 1]], "prepaid", ["pincode" => "682001"]); $ten = partner_price_lines($p, [$it + ["qty" => 10]], "prepaid", ["pincode" => "682001"]);
    $out = partner_price_lines($p, [$it + ["qty" => 1]], "prepaid", ["pincode" => "560001"]);
    $f = fn($ls, $w) => array_values(array_filter($ls, fn($l) => str_starts_with($l["description"], $w)))[0]["rate"] ?? null;
    echo json_encode(["p1" => $f($one, "Printing"), "p10" => $f($ten, "Printing"), "t1" => $f($one, "T-shirt"), "t10" => $f($ten, "T-shirt"), "c1" => catalog_price("${gsm}", "${prod}", 1), "c10" => catalog_price("${gsm}", "${prod}", 10),
      "kl" => $f($one, "Shipping"), "out" => $f($out, "Shipping"), "a3" => print_price("A3", 1), "a310" => print_price("A3", 10)]);`));
  ok(q.p1 === q.a3 && q.p10 === q.a310 && q.p10 < q.p1, `print by size: A3 front = ₹${q.p1} for 1 piece, ₹${q.p10} each at 10+`);
  ok(q.t1 === q.c1 && q.t10 === q.c10, `T-shirt: catalog price ₹${q.t1}, ₹${q.t10} at 10+ (wholesale)`);
  ok(php(`${PRE} echo json_encode(print_prices()["A5"] ?? null);`) === '[60,50]' && php(`${PRE} echo json_encode(print_prices()["A6"] ?? null);`) === '[40,30]' && php(`${PRE} echo json_encode([print_prices()["A4"], print_prices()["A3"]]);`) === '[[95,70],[135,100]]', 'A5 ₹60 / ₹50 (10+), A6 ₹40 / ₹30; A4 ₹95 / ₹70 and A3 ₹135 / ₹100 unchanged');
  ok(q.kl === 60 && q.out === 80, `shipping one piece: ₹${q.kl} Kerala, ₹${q.out} outside (Looma default)`);

  const b = await chromium.launch(); const errs = [];
  const ctx = async (o = { viewport: { width: 390, height: 844 } }) => { const c = await b.newContext(o); const p = await c.newPage(); p.on('pageerror', e => errs.push(e.message)); return p; };
  const t = await ctx();
  await t.goto(U + 'partner/'); await t.fill('[name=username]', 'exboss'); await t.fill('[name=password]', 'expass123'); await Promise.all([t.waitForNavigation(), t.click('.pt-login button')]);

  // 2. creating a product: the price shows and follows the print size
  await t.goto(U + 'partner/designs.php?new=1');
  ok(await t.locator('#pdRules, .pt-rules').count() === 0, 'create product: no copyright box (it is in the Terms)');
  await t.selectOption('#pdTshirt', `${gsm}|${prod}`);
  await t.selectOption('[data-pf]', 'A3'); await t.selectOption('[data-pb]', 'none');
  const gst = 1 + (+sql("SELECT IFNULL((SELECT v FROM settings WHERE k = 'inv_default_gst'), 5)")) / 100;
  const want = n => '₹' + Math.round(n).toLocaleString('en-IN');
  let box = await t.locator('#pdPrice').innerText();
  ok(box.includes(want(q.c1 + q.a3)) && /before GST/.test(box) && /wholesale/.test(box) && box.includes(want(q.c10 + q.a310)) && /Shipping/i.test(box) && /Total for 1 T-shirt/i.test(box), `designer: T-shirt ₹${q.c1} + printing ₹${q.a3} = ${want(q.c1 + q.a3)} before GST; shipping, GST and total on their own lines; ${want(q.c10 + q.a310)} at 10+`);
  ok((await t.locator('[data-pf] option').allInnerTexts()).slice(1, 5).join('|').match(/^No print\|Pocket \/ Logo.*\|A6.*\|A5/) !== null, 'designer: No print, Pocket / Logo, A6, A5 …');
  await t.selectOption('[data-pb]', 'A5');
  ok((await t.locator('#pdPrice').innerText()).includes(want(q.c1 + q.a3 + 60)), `A3 front + A5 back → ${want(q.c1 + q.a3 + 60)} before GST`);
  await t.selectOption('[data-pb]', 'A4');
  box = await t.locator('#pdPrice').innerText();
  ok(box.includes(want(q.c1 + q.a3 + +php(`${PRE} echo print_price("A4", 1);`))), 'add an A4 back print → the price goes up');
  ok(/Kerala/.test(box) && /Outside Kerala/.test(box), '…with delivered price in Kerala and outside');
  const srvTot = php(`${PRE} $p = partner_by_id(${pid}); $s = 0; foreach (partner_price_lines($p, [["design_id" => 0, "design" => "", "gsm" => "${gsm}", "product" => "${prod}", "color" => "", "size" => "", "qty" => 1, "src" => "new", "pset" => 1, "pf" => "A3", "pb" => "A4", "sd" => "", "sm" => "", "ssz" => ""]], "prepaid", ["pincode" => "682001"]) as $l) $s += $l["rate"] * $l["qty"]; echo $s;`);
  ok(box.includes(want(+srvTot)) && !/% on/.test(box) && /GST is added on the order/.test(box), `total for 1 T-shirt in Kerala before GST (${want(+srvTot)}); no GST amounts on the product — GST is added on the order`);
  // a design put on the T-shirt takes the usual size (A4 front); a side with no design is left as chosen
  await t.selectOption('#pdTshirt', `${gsm}|${prod}`); await t.locator('#pdColors .pt-sw').first().click();
  await t.selectOption('[data-pf]', ''); // nothing chosen yet for the front
  await t.setInputFiles('.ds-studio input[type=file]', __dirname + '/shots/pfast-photo.jpg');
  await t.waitForFunction(() => document.querySelector('[data-pf]').value === 'A4', null, { timeout: 8000 }).catch(() => {});
  await t.waitForTimeout(1500); // the design springs to its A4 size
  const ms = await t.evaluate(() => window.ptStudio.printSizes().front);
  ok(ms && ms.size === 'A4' && await t.inputValue('[data-pf]') === 'A4' && await t.inputValue('[data-pb]') === 'A4', `new design ${ms && ms.w} × ${ms && ms.h} in → front A4 by itself; back (no design) left as chosen`);
  ok((await t.locator('[data-size-btns] button').allInnerTexts()).join('|').startsWith('Pocket|A6|A5|A4'), 'the designer offers the print sizes Pocket, A6, A5, A4 …');
  // a sleeve design: the sleeve print is set by itself (Left sleeve, Pocket) and shows on the front mock-up
  await t.locator('.ds-studio [data-view="left"]').click();
  await t.setInputFiles('.ds-studio input[type=file]', __dirname + '/shots/pfast-photo.jpg');
  await t.waitForFunction(() => document.querySelector('[data-sd]').value === 'L', null, { timeout: 8000 }).catch(() => {});
  ok(await t.inputValue('[data-sd]') === 'L' && /^(Logo|Pocket)$/i.test(await t.inputValue('[data-ssz]')), 'design on the left sleeve → Sleeve print: Left sleeve, Pocket');
  ok(await t.evaluate(() => window.ptStudio.sides().join(',')) === 'front,left', 'saved pictures: front (with the sleeve) + left sleeve close-up');
  // both sleeves, each its own size; a sleeve offers only the sizes that fit it (Pocket, A6 on this T-shirt)
  const mx = await t.evaluate(() => window.ptStudio.maxSize('left'));
  ok((await t.locator('[data-size-btns] button').allInnerTexts()).join('|') === ['Pocket', 'A6', 'A5', 'A4', 'A3', 'A2'].slice(0, ['Logo', 'A6', 'A5', 'A4', 'A3', 'A2'].indexOf(mx) + 1).join('|') && ['A6', 'A5'].includes(mx),
    'sleeve: only the sizes that fit this T-shirt’s sleeve (up to ' + mx + ')');
  ok(await t.locator('[data-ssz] option:not([disabled])').count() === ['Logo', 'A6', 'A5', 'A4', 'A3', 'A2'].indexOf(mx) + 2, 'Sleeve size box: bigger sizes can’t be chosen');
  const TALL = __dirname + '/shots/tall-art.png';
  execSync(`php -r '$i = imagecreatetruecolor(200, 700); imagefill($i, 0, 0, imagecolorallocate($i, 242, 183, 5)); imagepng($i, "${TALL}");'`);
  await t.locator('.ds-studio [data-view="right"]').click();
  await t.setInputFiles('.ds-studio input[type=file]', TALL);
  await t.waitForFunction(() => document.querySelector('[data-sd]').value === 'B', null, { timeout: 8000 }).catch(() => {});
  await t.waitForTimeout(1500); // the design springs to the sleeve size
  ok(await t.inputValue('[data-sd]') === 'B' && await t.locator('[data-sleeve-size2]').isVisible() && await t.inputValue('[data-ssz2]') === '', 'design on the right sleeve too → Both sleeves, “Right sleeve size: Same as left” — ' + await t.inputValue('[data-ssz]') + '/' + await t.inputValue('[data-ssz2]') + ' ' + JSON.stringify(await t.evaluate(() => window.ptStudio.printSizes())));
  await t.locator('[data-size-btns] button:has-text("A6")').click();
  await t.waitForFunction(() => document.querySelector('[data-ssz2]').value === 'A6', null, { timeout: 8000 }).catch(() => {});
  await t.waitForTimeout(1500);
  ok(await t.inputValue('[data-ssz2]') === 'A6' && /^(Logo|Pocket)$/i.test(await t.inputValue('[data-ssz]')) && await t.evaluate(() => window.ptStudio.printSizes().right.size) === 'A6',
    'right sleeve A6 on the mock-up → Right sleeve size A6, left stays Pocket');
  const help = decodeURIComponent(await t.locator('#pdHelp').getAttribute('href'));
  ok(/^https:\/\/wa\.me\/\d*\?text=Hi Looma, I need help/.test(help) && /\(/.test(help), 'Need help? WhatsApp Looma: chat link with the partner’s name and code');
  await t.locator('#pdHelp').evaluate(a => { a.target = ''; a.addEventListener('click', e => e.preventDefault()); });
  await t.locator('#pdHelp').click();
  ok(/T-shirt: .+/.test(decodeURIComponent(await t.locator('#pdHelp').getAttribute('href'))) && /Left sleeve/.test(decodeURIComponent(await t.locator('#pdHelp').getAttribute('href'))), 'tapping it adds the T-shirt and the prints filled in so far');

  // 3. products page: price on the card + profit calculator
  await t.goto(U + 'partner/designs.php');
  ok(/\/ T-shirt · ₹[\d,]+ at 10\+/.test(await t.locator('.pt-dprice').first().innerText()), 'product card: “₹… / T-shirt · ₹… at 10+”');
  await t.click('.pt-calc summary'); await t.fill('[data-c="sell"]', '999');
  const calc = await t.locator('.pt-calc-out').innerText();
  ok(/You pay Looma/.test(calc) && /Your profit ₹/.test(calc), 'calculator: you pay Looma ₹…, your profit ₹… for ₹999');

  // 4. orders for a customer
  const mk = (name, phone) => php(`${PRE} $u = q("SELECT * FROM partner_users WHERE username = ?", ["exboss"])->fetch(); $u["partner"] = partner_by_id(${pid});
    [$id, $e] = partner_order_save($u, null, ["ship_name" => "${name}", "ship_phone" => "${phone}", "ship_address" => "7 Beach Road, Kochi", "ship_pincode" => "682001", "payment_type" => "prepaid", "dup_ok" => 1,
      "items" => [["design_id" => ${did}, "gsm" => "${gsm}", "product" => "${prod}", "color" => "${col}", "size" => "M", "qty" => 1, "pf" => "A3", "pb" => "none"]]]); echo $id ?: json_encode($e);`);
  const po1 = mk('Ravi Menon', '9811100011'), po2 = mk('Ravi Menon', '9811100011');
  ok(+po1 > 0 && +po2 > 0, 'two orders for Ravi');
  await t.goto(U + 'partner/customers.php');
  ok(await t.locator('.pt-cust li:has-text("Ravi Menon")').count() === 1 && /2 orders/.test(await t.locator('.pt-cust li:has-text("Ravi Menon")').innerText()), 'Customers: Ravi once, “2 orders”');
  await Promise.all([t.waitForNavigation(), t.click('.pt-cust li:has-text("Ravi Menon") a:has-text("New order")')]);
  ok(await t.inputValue('[name=ship_name]') === 'Ravi Menon' && await t.inputValue('[name=ship_address]') === '7 Beach Road, Kochi' && await t.inputValue('[name=ship_phone]') === '9811100011', '＋ New order: name, mobile and address filled in');

  // 5. Looma accepts and ships one
  const a = await ctx({ viewport: { width: 1280, height: 900 } });
  await a.goto(U + 'login.php'); await a.fill('[name=username]', 'admin'); await a.fill('[name=password]', 'admin12345'); await a.click('button.primary'); await a.waitForLoadState();
  for (const id of [po1, po2]) { await a.goto(U + 'partner_orders.php'); await a.locator(`.po-card[data-po="${id}"] button:has-text("✓ Accept")`).click(); await a.waitForLoadState(); }
  const oid1 = sql(`SELECT order_id FROM partner_orders WHERE id = ${po1}`), oid2 = sql(`SELECT order_id FROM partner_orders WHERE id = ${po2}`);
  ok(+oid1 > 0 && +oid2 > 0, 'Looma accepted both');
  ok(sql(`SELECT CONCAT(front_size, '|', back_size, '|', item_type) FROM order_items WHERE order_id = ${oid1}`) === 'A3 (11×16)||print', 'accepted: the Looma order gets the partner’s print (front A3, no back)');
  sql(`UPDATE orders SET shipped = 1, shipped_at = NOW(), courier = 'Delhivery', tracking_no = 'AWBEX123' WHERE id = ${oid1}`);
  await t.goto(U + 'partner/order.php?id=' + po1);
  const wa = await t.locator('.pt-share a:has-text("on WhatsApp")').getAttribute('href');
  const msg = decodeURIComponent(wa.split('text=')[1] || '');
  ok(/^https:\/\/wa\.me\/919811100011\?text=/.test(wa) && /Moon Wear/.test(msg) && /AWBEX123/.test(msg) && /partner\/track\.php\?o=\d+&s=\w+/.test(msg), 'shipped order: one tap “Send tracking to Ravi on WhatsApp” — their brand, AWB, tracking link');
  const turl = msg.match(/https?:\/\/\S+/)[0];
  const pub = await ctx();
  await pub.goto(turl);
  const pt = await pub.locator('main').innerText();
  ok(/Moon Wear/.test(pt) && /on the way/.test(pt) && /AWBEX123/.test(pt) && !/Looma/i.test(pt) && !/Beach Road|9811100011/.test(pt), 'tracking page (no login): their brand, “on the way”, AWB — no Looma name, no address or phone');
  ok(/delhivery\.com\/track-v2\/package\/AWBEX123/.test(await pub.locator('a:has-text("Track on")').getAttribute('href')), '“Track on Delhivery website” goes to the AWB');
  const bad = await pub.goto(turl.replace(/s=\w+/, 's=0000'));
  ok(bad.status() === 404 && /Order not found/.test(await pub.locator('main').innerText()), 'a changed link: “Order not found”');

  // 6. order list: Send tracking + Order again
  await t.goto(U + 'partner/index.php?tab=all');
  const card = t.locator('.pt-ocard', { has: t.locator(`[data-po="${po1}"]`) });
  ok(await card.locator('a:has-text("Send tracking")').count() === 1 && await card.locator('a:has-text("Order again")').count() === 1, 'Orders: shipped card has “📤 Send tracking” and “↻ Order again”');
  await Promise.all([t.waitForNavigation(), card.locator('a:has-text("Order again")').click()]);
  ok(await t.inputValue('[name=ship_name]') === 'Ravi Menon' && await t.locator('[data-line] .pt-tile input:checked').count() === 1, 'Order again: same customer and product filled in');

  // 7. report + statement
  await t.goto(U + 'partner/report.php');
  const rep = await t.locator('.pt-rep-tiles').innerText();
  ok(/Orders\s*2/.test(rep) && /T-shirts\s*2/.test(rep) && /Moon Tee/.test(await t.locator('.pt-rep').first().innerText()), 'Sales report: 2 orders, 2 T-shirts, Moon Tee on top');
  const charged = +sql(`SELECT SUM(amount) FROM partner_ledger WHERE partner_id = ${pid} AND kind = 'charge' AND status = 'ok'`);
  await t.goto(U + 'partner/statement.php');
  const stt = await t.locator('.pt-stmt').innerText();
  ok(/Opening balance\s*₹0\.00/.test(stt) && stt.includes('−₹' + charged.toLocaleString('en-IN', { minimumFractionDigits: 2 })) && (stt.match(/Order · EX-/g) || []).length === 2, `Monthly statement: opening ₹0, 2 order charges, closing −₹${charged}`);
  ok(await t.locator('button:has-text("Print / Save PDF")').count() === 1, '…with “Print / Save PDF”');

  // 8. staff delete the second (not shipped) order
  const before = +php(`${PRE} echo partner_account(partner_by_id(${pid}))["balance"];`);
  await a.goto(U + 'order.php?id=' + oid2);
  a.once('dialog', d => { ok(/partner order EX-\d+/.test(d.message()) && /money back/.test(d.message()), 'staff delete asks: “It is partner order … money back”'); d.accept(); });
  await Promise.all([a.waitForNavigation(), a.click('.danger-zone button')]);
  ok(/Cancelled by Looma/.test(await a.locator('body').innerText()) && /went back to their account/.test(await a.locator('body').innerText()), 'staff see: partner order cancelled, ₹… went back');
  const after = +php(`${PRE} echo partner_account(partner_by_id(${pid}))["balance"];`);
  ok(sql(`SELECT CONCAT(status, '|', reason) FROM partner_orders WHERE id = ${po2}`) === 'cancelled|Cancelled by Looma' && after > before, `partner order cancelled; balance ${before} → ${after} (charge given back)`);
  await t.goto(U + 'partner/order.php?id=' + po2);
  ok(/Cancelled/.test(await t.locator('main').innerText()) && /Cancelled by Looma/.test(await t.locator('main').innerText()), 'partner sees “Cancelled — Cancelled by Looma”');
  await t.goto(U + 'partner/money.php');
  ok(/order cancelled — not charged/.test(await t.locator('[data-panel=statement] .pt-list').last().innerText()), 'Money statement: “order cancelled — not charged”');
  // a shipped order deleted: the charge stays
  await a.goto(U + 'order.php?id=' + oid1); a.once('dialog', d => d.accept());
  await Promise.all([a.waitForNavigation(), a.click('.danger-zone button')]);
  ok(/it was shipped, so their charge stays/.test(await a.locator('body').innerText()) && +php(`${PRE} echo partner_account(partner_by_id(${pid}))["balance"];`) === after, 'deleting a shipped order: cancelled for them, the charge stays');

  ok(!errs.length, 'no script errors' + (errs.length ? ': ' + errs.join(' | ') : ''));
  await b.close();
  console.log(fails ? `${fails} FAILED` : 'ALL PASSED');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); console.log('FAILED'); process.exit(1); });
