// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Products made by Looma for a partner: in Saved designs every print place can be DTF or embroidery (stitch count
// fixes the price), with the T-shirts and colours the design comes in. The partner sees “Made by Looma”, the fixed
// print and price, can only change the T-shirts / colours, can't delete it; on New order the line is limited to those
// T-shirts / colours, shows the fixed print (no size pickers); the bill uses the embroidery price; the accepted order
// gets the embroidery. Also: “▦ All” products pop-up on New order; no Urgent switch; partners' sleeve is DTF only;
// Shopify import takes each product's print file link. Needs pextra_e2e first (partner PEX1 “Extra Tees”).
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/');
const ROOT = __dirname + '/../..';
const php = code => execSync(`php -r '${code.replace(/'/g, `'"'"'`)}'`, { cwd: ROOT }).toString();
const PRE = 'require "inc/bootstrap.php"; require "inc/partner_extras.php";';
(async () => {
  const pid = sql("SELECT id FROM partners WHERE code = 'PEX1'");
  if (!pid) { console.log('FAIL needs pextra_e2e first'); console.log('1 FAILED'); process.exit(1); }
  sql("DELETE d FROM designs d JOIN design_customers dc ON dc.design_id = d.id WHERE dc.customer_code = 'PEX1' AND d.name = 'Looma Emb Tee'");
  // a catalog T-shirt with 2+ colours, and another T-shirt
  const cat = JSON.parse(php(`${PRE} $o = []; foreach (catalog() as $g) foreach ($g["products"] as $p) $o[] = ["k" => $g["gsm"] . "|" . $p["name"], "gsm" => $g["gsm"], "p" => $p["name"], "c" => array_column($p["colors"], "name"), "s" => $p["sizes"]]; echo json_encode($o);`));
  const main = cat.find(x => x.c.length >= 3), other = cat.find(x => x.k !== main.k && x.c.length >= 1);
  const b = await chromium.launch(); const errs = [];
  const ctx = async (w = 1280) => { const c = await b.newContext({ viewport: { width: w, height: 900 } }); const p = await c.newPage(); p.on('pageerror', e => errs.push(e.message)); return p; };

  // 1. staff make the product for the partner: front A4 DTF, back embroidery 8,000 stitches; 2 colours + another T-shirt
  const a = await ctx();
  await a.goto(U + 'login.php'); await a.fill('[name=username]', 'admin'); await a.fill('[name=password]', 'admin12345'); await a.click('button.primary'); await a.waitForLoadState();
  await a.goto(U + 'designs.php?new=1');
  await a.fill('[name=name]', 'Looma Emb Tee'); await a.fill('[name=customers]', 'PEX1');
  await a.selectOption('.design-card [name=gsm]', main.gsm); await a.selectOption('.design-card [name=product]', main.p); await a.selectOption('.design-card [name=color]', main.c[0]);
  await a.waitForTimeout(300);
  await a.locator('.staff-opts .pt-optcol', { hasText: main.c[1] }).click();
  await a.click('.staff-opts button:has-text("Also on another T-shirt")');
  await a.selectOption('.staff-opts .pt-optrow select', other.k);
  await a.locator('.staff-opts .pt-optrow .pt-optcol').first().click();
  const fr = a.locator('.print-place', { has: a.locator('[name=front_print]') }), bk = a.locator('.print-place', { has: a.locator('[name=back_print]') });
  await fr.locator('select.pp-size').selectOption({ label: 'A4 (8×11)' }); await fr.locator('textarea').fill('Logo front');
  await bk.locator('[data-dpm]').selectOption('emb');
  ok(await bk.locator('.pp-st-in').isVisible(), 'staff: embroidery → stitch count box');
  await Promise.all([a.waitForLoadState(), a.click('form#orderForm button.primary, form#orderForm .btn.primary >> nth=0')]);
  ok(/type the stitch count/.test(await a.locator('body').innerText()), 'embroidery without a stitch count → asked (it fixes the price)');
  const bk2 = a.locator('.print-place', { has: a.locator('[name=back_print]') });
  await bk2.locator('[data-dpm]').selectOption('emb'); await bk2.locator('.pp-st-in').fill('8000'); await bk2.locator('textarea').fill('Emb back');
  await Promise.all([a.waitForLoadState(), a.click('form#orderForm button.primary, form#orderForm .btn.primary >> nth=0')]);
  const did = sql("SELECT d.id FROM designs d JOIN design_customers dc ON dc.design_id = d.id WHERE dc.customer_code = 'PEX1' AND d.name = 'Looma Emb Tee'");
  const x = JSON.parse(sql(`SELECT extra FROM designs WHERE id = ${did}`) || '{}');
  ok(+did > 0 && x.staff_made === 1 && x.print_spec.back_print.m === 'emb' && x.print_spec.back_print.st === 8000, 'saved: made by Looma, back embroidery 8,000 stitches');
  ok(x.colours.includes(main.c[0]) && x.colours.includes(main.c[1]) && x.options_more.length === 1 && x.options_more[0].tshirt === other.k, `comes in ${main.c[0]}, ${main.c[1]} + ${other.p}`);

  // 2. the partner sees it made by Looma, with its fixed price
  const t = await ctx(390);
  await t.goto(U + 'partner/'); await t.fill('[name=username]', 'exboss'); await t.fill('[name=password]', 'uxnewpass9'); await t.click('.pt-login button'); await t.waitForLoadState();
  if (!(await t.locator('.pt-me').count())) { await t.fill('[name=username]', 'exboss'); await t.fill('[name=password]', 'expass123'); await Promise.all([t.waitForNavigation(), t.click('.pt-login button')]); }
  await t.goto(U + 'partner/designs.php');
  const card = t.locator('.pt-dwrap', { hasText: 'Looma Emb Tee' });
  ok(/Made by Looma/i.test(await card.innerText()) && await card.locator('button:has-text("Delete")').count() === 0, 'partner: “Made by Looma”, no Delete');
  const price = JSON.parse(php(`${PRE} echo json_encode(partner_item_price(partner_by_id(${pid}), "${main.gsm}", "${main.p}", ${did}));`));
  const pr = JSON.parse(php(`${PRE} echo json_encode([print_price("A4", 1), emb_price(8000, 1)]);`));
  await card.locator('a:has-text("Colours")').click(); await t.waitForLoadState();
  const fx = await t.locator('.pt-fixed').innerText();
  ok(/Front A4 · Back embroidery 8,000 stitches/.test(fx) && fx.includes('₹' + Math.round(price.piece).toLocaleString('en-IN')), `fixed print and price shown: ₹${price.piece} (A4 ₹${pr[0]} + embroidery ₹${pr[1]} + T-shirt)`);
  ok(await t.locator('[data-pf], [data-studio], [name=name]').count() === 0, 'the design and print cannot be changed');
  await t.locator('.pt-optcol', { hasText: main.c[2] }).click();
  await Promise.all([t.waitForNavigation(), t.click('.pt-fixed button:has-text("Save")')]);
  ok(JSON.parse(sql(`SELECT extra FROM designs WHERE id = ${did}`)).colours.includes(main.c[2]) && /Looma Emb Tee/.test(sql(`SELECT name FROM designs WHERE id = ${did}`)), `partner added ${main.c[2]}; design unchanged`);
  const del = php(`${PRE} $u = q("SELECT * FROM partner_users WHERE username = ?", ["exboss"])->fetch(); $u["partner"] = partner_by_id(${pid}); echo partner_delete_product($u, ${did});`);
  ok(/made for you by Looma/.test(del), 'partner cannot delete it');

  // 3. New order: “▦ All” pop-up, fixed print, only its T-shirts / colours, no Urgent
  await t.goto(U + 'partner/order.php?new=1');
  ok(await t.locator('[name=urgent]').count() === 0, 'no Urgent switch on New order');
  const line = t.locator('[data-line]').first();
  await line.locator('[data-allp]').click();
  ok(await t.locator('dialog.pt-allp[open]').isVisible() && await t.locator('dialog.pt-allp [data-pick-des]').count() >= 2, '“▦ All” opens a pop-up with all products');
  await t.fill('dialog.pt-allp .pt-allp-q', 'emb');
  await t.locator('dialog.pt-allp [data-pick-des]:visible', { hasText: 'Looma Emb Tee' }).click();
  ok(!(await t.locator('dialog.pt-allp').isVisible()) && await line.locator(`.pt-tile input[value="${did}"]`).isChecked(), 'tap one → chosen for this line, pop-up closes');
  ok(/Made by Looma/i.test(await line.locator('.pt-fixedprint').innerText()) && /embroidery 8,000/.test(await line.locator('.pt-fixedprint').innerText()) && await line.locator('[data-prints]').isHidden(), 'line shows the fixed print — no size pickers');
  const tsOpts = await line.locator('[data-tshirt] option:not([hidden]):not([value=""])').evaluateAll(o => o.map(x => x.value));
  ok(tsOpts.length === 2 && tsOpts.includes(main.k) && tsOpts.includes(other.k), 'T-shirt list: only the 2 it is made on');
  await line.locator('[data-pedit]').click().catch(() => {});
  const cols = await line.locator('.pt-sw input').evaluateAll(i => i.map(x => x.value));
  ok(cols.length === 3 && cols.includes(main.c[2]) && !cols.includes(main.c[3] || '##'), `colours: only ${cols.join(', ')}`);
  // the live order total (with GST) — the same as the order is charged
  await line.locator('.pt-sw').first().click().catch(() => {});
  await line.locator('.pt-step [data-d="1"]').first().click();
  await t.fill('[name=ship_pincode]', '682001');
  await t.waitForFunction(() => /Order total ₹/.test(document.getElementById('ptTotal').textContent), null, { timeout: 8000 }).catch(() => {});
  const liveTot = (await t.locator('#ptTotal').innerText()).replace(/[^\d.]/g, '');
  await t.click('#ptTotal'); await t.waitForSelector('.pt-billdlg[open]');
  const billTxt = await t.locator('.pt-billdlg').innerText();
  ok(/T-shirt/.test(billTxt) && /Shipping/.test(billTxt) && new RegExp('Order total\\s*₹' + Number(liveTot).toLocaleString('en-IN', { minimumFractionDigits: 2 }).replace(/[.,]/g, '\\$&')).test(billTxt), 'tap “Order total” → the full bill, line by line, same total');
  await t.click('.pt-billdlg [data-bill-x]');
  const colNow = await line.locator('.pt-sw input:checked').inputValue().catch(() => main.c[0]);
  const sz0 = await line.locator('.pt-step b').first().evaluate(e => e.firstChild.textContent.trim());
  const srv = php(`${PRE} [, $t] = partner_quote(partner_by_id(${pid}), [["design_id" => ${did}, "design" => "Looma Emb Tee", "gsm" => "${main.gsm}", "product" => "${main.p}", "color" => "${colNow}", "size" => "${sz0}", "qty" => 1, "src" => "new", "pset" => 1, "fixed" => 1]], "prepaid", ["pincode" => "682001"]); echo number_format($t["total"], 2, ".", "");`);
  ok(liveTot !== '' && Math.abs(+liveTot - +srv) < 0.01, `New order shows the order total live: ₹${liveTot} (order charge ₹${srv}, with GST)`);
  // server check: a colour it is not made in is refused
  const bad = main.c.find(c => !cols.includes(c));
  if (bad) {
    const r = php(`${PRE} $u = q("SELECT * FROM partner_users WHERE username = ?", ["exboss"])->fetch(); $u["partner"] = partner_by_id(${pid});
      [$d, $e] = partner_order_clean($u["partner"], ["ship_name" => "X", "ship_phone" => "9811100099", "ship_address" => "A", "ship_pincode" => "682001", "items" => [["design_id" => ${did}, "gsm" => "${main.gsm}", "product" => "${main.p}", "color" => "${bad}", "size" => "${main.s[0]}", "qty" => 1]]]); echo implode(" ", $e);`);
    ok(/comes in/.test(r), `a colour it is not made in (${bad}) is refused: ` + r.slice(0, 90));
  }
  // send it; the bill has the embroidery; accepted order gets it
  const mk = php(`${PRE} $u = q("SELECT * FROM partner_users WHERE username = ?", ["exboss"])->fetch(); $u["partner"] = partner_by_id(${pid});
    [$id, $e] = partner_order_save($u, null, ["ship_name" => "Emb Buyer", "ship_phone" => "9811100077", "ship_address" => "1 Road", "ship_pincode" => "682001", "dup_ok" => 1,
      "items" => [["design_id" => ${did}, "gsm" => "${main.gsm}", "product" => "${main.p}", "color" => "${main.c[1]}", "size" => "${main.s[0]}", "qty" => 1]]]); echo $id ?: json_encode($e);`);
  ok(+mk > 0, 'order for the Looma-made product sent (no print choices needed)');
  const pl = php(`${PRE} $po = partner_order(${+mk || 0}); [$l] = partner_quote(partner_by_id(${pid}), $po["items"], "prepaid", partner_dest($po)); foreach ($l as $x) if (str_starts_with($x["description"], "Printing")) echo $x["description"], " = ", $x["rate"];`);
  ok(new RegExp('Back embroidery 8,000 st.* = ' + (pr[0] + pr[1])).test(pl), 'price: A4 DTF + embroidery 8,000 stitches — ' + pl);
  await a.goto(U + 'partner_orders.php');
  await a.locator(`.po-card[data-po="${mk}"] button:has-text("✓ Accept")`).click(); await a.waitForLoadState();
  const oid = sql(`SELECT order_id FROM partner_orders WHERE id = ${mk}`);
  ok(sql(`SELECT CONCAT(front_size, '|', JSON_UNQUOTE(JSON_EXTRACT(print_spec, '$.back_print.m')), '|', JSON_EXTRACT(print_spec, '$.back_print.st')) FROM order_items WHERE order_id = ${oid}`) === 'A4 (8×11)|emb|8000', 'accepted: Looma order has front A4 + back embroidery 8,000 stitches');

  // 4. partners' sleeve is DTF only
  await t.goto(U + 'partner/order.php?new=1');
  ok(await t.locator('[data-line] [data-sm]').first().evaluate(e => e.tagName === 'INPUT' && e.value === 'dtf'), 'partner sleeve: DTF only (no embroidery choice)');
  ok(!errs.length, 'no script errors' + (errs.length ? ': ' + errs.join(' | ') : ''));
  await b.close();
  console.log(fails ? `${fails} FAILED` : 'ALL PASSED');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); console.log('FAILED'); process.exit(1); });
