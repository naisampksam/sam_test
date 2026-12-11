// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Print sizes everywhere: A5 (₹60 / ₹50) and A6 (₹40 / ₹30), other prices unchanged; Sleeve print on Looma orders (left / right /
// both, DTF or embroidery, no default size — they must choose), priced on the bill and shown on the print list;
// Chest print no longer offered for new prints (old items keep theirs); partners: print chosen on each order line
// (plain T-shirt allowed), the neck label free from an A4 print up (charged with A5 / Pocket), a Looma price typed for
// the partner wins, and the accepted order gets the same sizes.
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/');
const ROOT = __dirname + '/../..';
const php = code => execSync(`php -r '${code.replace(/'/g, `'"'"'`)}'`, { cwd: ROOT }).toString();
const PRE = 'require "inc/bootstrap.php"; require "inc/partner_extras.php";';
(async () => {
  ok(php(`${PRE} echo json_encode([print_prices()["A5"] ?? null, print_prices()["A4"], print_prices()["Logo"]]);`) === '[[60,50],[95,70],[20,10]]' && php(`${PRE} echo json_encode(print_prices()["A6"] ?? null);`) === '[40,30]', 'price list: A5 ₹60 / ₹50, A6 ₹40 / ₹30; A4 ₹95 / ₹70 and Pocket ₹20 / ₹10 unchanged');
  ok(/A5 \(6×8\), A6 \(4×6\)/.test(sql("SELECT v FROM settings WHERE k = 'print_sizes'")), 'A5 and A6 (after A5) in the print size list');

  const b = await chromium.launch(); const errs = [];
  const p = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
  p.on('pageerror', e => errs.push(e.message)); p.on('dialog', d => d.accept());
  await p.goto(U + 'login.php'); await p.fill('[name=username]', 'admin'); await p.fill('[name=password]', 'admin12345'); await p.click('button.primary'); await p.waitForLoadState();

  // 1. Looma order: sleeve print
  await p.goto(U + 'order.php?new=1');
  await p.fill('[name=customer_id]', 'SLV1');
  await p.evaluate(() => {
    const c = document.querySelector('#items .item-card');
    c._setBlank({ gsm: '250 GSM', product: 'Oversized Fit - French Terry', color: 'Black', size: 'M' });
    c.querySelector('select[data-cat=size]').dispatchEvent(new Event('change', { bubbles: true }));
    const q = c.querySelector('[name$="[quantity]"]'); q.value = 2; q.dispatchEvent(new Event('input', { bubbles: true }));
    c.querySelector('.print-details').open = true;
  });
  const card = p.locator('#items .item-card').first();
  const toggles = await card.locator('[data-pp-toggle]').allInnerTexts();
  ok(toggles.join('|') === 'Front|Back|Sleeve|Custom', 'where do you print: Front · Back · Sleeve · Custom (no Chest)');
  await card.locator('[data-pp-toggle=front_print]').click();
  await card.locator('.print-place[data-place=front_print] [data-ps]').selectOption({ label: 'A5 (6×8)' });
  await card.locator('.print-place[data-place=front_print] textarea').fill('Moon');
  await card.locator('[data-pp-toggle=sleeve_print]').click();
  const sl = card.locator('.print-place[data-place=sleeve_print]');
  ok(await sl.locator('[data-psd]').inputValue() === '' && await sl.locator('[data-ps]').inputValue() === '', 'sleeve: no sleeve and no size chosen for them');
  ok((await sl.locator('[data-pm] option').allInnerTexts()).join('|') === 'DTF|Embroidery', 'sleeve: DTF or embroidery only');
  await sl.locator('textarea').fill('Logo on sleeve');
  await Promise.all([p.waitForLoadState(), p.click('.sticky-actions .btn.primary')]);
  ok(/Sleeve print: choose left, right or both/.test(await p.locator('body').innerText()), 'sleeve without left / right / both → asked');
  const sl2 = p.locator('#items .item-card').first().locator('.print-place[data-place=sleeve_print]');
  await sl2.locator('[data-psd]').selectOption('B');
  await Promise.all([p.waitForLoadState(), p.click('.sticky-actions .btn.primary')]);
  ok(/Sleeve print: choose the print size/.test(await p.locator('body').innerText()), 'DTF sleeve without a size → asked (no default size)');
  const sl3 = p.locator('#items .item-card').first().locator('.print-place[data-place=sleeve_print]');
  await sl3.locator('[data-psd]').selectOption('B');
  await sl3.locator('[data-ps]').selectOption({ label: 'Logo (2.5×2.5)' });
  ok(/₹20 per print/.test(await sl3.locator('[data-pp-hint]').innerText()) && /× 2 prints = ₹40/.test(await sl3.locator('[data-pp-hint]').innerText()), 'both sleeves Pocket: ₹20 × 2 prints = ₹40');
  await Promise.all([p.waitForURL(/order\.php\?id=\d+/), p.click('.sticky-actions .btn.primary')]);
  const oid = new URL(p.url()).searchParams.get('id');
  const it = sql(`SELECT CONCAT(sleeve_size, '|', JSON_UNQUOTE(JSON_EXTRACT(print_spec, '$.sleeve_print.sd')), '|', JSON_EXTRACT(print_spec, '$.sleeve_print.n')) FROM order_items WHERE order_id = ${oid}`);
  ok(it === 'Logo (2.5×2.5)|B|2', 'saved: sleeve Pocket, both sleeves = 2 prints');
  const bl = sql(`SELECT CONCAT(i.description, ' | ', i.rate) FROM bill_items i JOIN bills b ON b.id = i.bill_id WHERE b.order_id = ${oid} AND i.description LIKE 'Printing%'`);
  ok(/Front A5 DTF \+ Sleeve \(both\) Logo DTF \| 100\.00/.test(bl), 'bill: printing ₹100 = A5 ₹60 + both sleeves 2 × ₹20 — ' + bl);
  ok(/Sleeve print/i.test(await p.locator('main').innerText()) && /Both sleeves/i.test(await p.locator('main').innerText()), 'order page shows the sleeve print (both sleeves)');
  await p.goto(U + 'print_list.php');
  ok(/Both sleeves/.test(await p.locator('main').innerText()), 'print list shows the sleeve print');

  // 2. an old item with a chest print still shows it
  sql(`UPDATE order_items SET chest_print = 'Old chest', chest_size = 'A4 (8×11)' WHERE order_id = ${oid}`);
  await p.goto(U + 'order.php?id=' + oid + '&edit=1');
  ok(await p.locator('.print-place[data-place=chest_print]').count() === 1 && await p.locator('[data-pp-toggle=chest_print]').count() === 1, 'old item with a chest print: still shown and editable');
  sql(`UPDATE order_items SET chest_print = NULL, chest_size = '' WHERE order_id = ${oid}`);

  // 3. partners: the neck label rule, plain T-shirt, a typed price wins
  const pid = sql("SELECT id FROM partners WHERE code = 'PEX1'");
  const did = sql("SELECT d.id FROM designs d JOIN design_customers dc ON dc.design_id = d.id WHERE dc.customer_code = 'PEX1' ORDER BY d.id LIMIT 1");
  if (pid && did) {
    sql(`UPDATE designs SET neck_label_on = 1, neck_label = 'Moon Wear' WHERE id = ${did}`);
    const [gsm, prod] = sql(`SELECT CONCAT(gsm, '|', product) FROM designs WHERE id = ${did}`).split('|');
    const printLine = (pf, pb, extra = '') => php(`${PRE} $p = partner_by_id(${pid}); $it = ["design_id" => ${did}, "design" => "Moon Tee", "gsm" => "${gsm}", "product" => "${prod}", "color" => "Black", "size" => "M", "qty" => 1, "src" => "new", "pset" => 1, "pf" => "${pf}", "pb" => "${pb}", "sd" => "", "sm" => "", "ssz" => ""${extra}];
      foreach (partner_price_lines($p, [$it], "prepaid", ["pincode" => "682001"]) as $l) if (str_starts_with($l["description"], "Printing")) echo $l["description"], " = ", $l["rate"];`);
    ok(/Front A5 DTF \+ Neck label\) = 70/.test(printLine('A5', 'none')), 'partner: A5 front + neck label = ₹60 + ₹10 (neck label charged below A4) — ' + printLine('A5', 'none'));
    ok(/Front A4 DTF \+ Neck label \(free\)\) = 95/.test(printLine('A4', 'none')), 'partner: A4 front → neck label free = ₹95 — ' + printLine('A4', 'none'));
    sql(`UPDATE designs SET neck_label_on = 0 WHERE id = ${did}`);
    ok(printLine('none', 'none') === '', 'partner: “No print” front and back = plain T-shirt, no printing charge');
    ok(/Sleeve \(left\) Logo DTF\) = 20/.test(printLine('none', 'none', ', "sd" => "L", "sm" => "dtf", "ssz" => "Logo"')), 'partner: only a left sleeve Pocket = ₹20');
    const set = JSON.parse(sql(`SELECT IFNULL(settings, '{}') FROM partners WHERE id = ${pid}`) || '{}');
    sql(`UPDATE partners SET settings = '${JSON.stringify({ ...set, prices: { ...(set.prices || {}), print: 150 } })}' WHERE id = ${pid}`);
    ok(/= 150/.test(printLine('A5', 'none')), 'partner with a printing price typed by Looma (₹150): that price is used');
    sql(`UPDATE partners SET settings = '${JSON.stringify(set)}' WHERE id = ${pid}`);
  } else ok(false, 'needs pextra_e2e first (partner PEX1)');

  ok(!errs.length, 'no script errors' + (errs.length ? ': ' + errs.join(' | ') : ''));
  await b.close();
  console.log(fails ? `${fails} FAILED` : 'ALL PASSED');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); console.log('FAILED'); process.exit(1); });
