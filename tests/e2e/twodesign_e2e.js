// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Two separate designs on the front (e.g. a chest logo and a big print): a second size box “Front — 2nd design” shows,
// each design takes its own size on the mock-up, the price adds both, the product keeps both sizes and an order
// line is billed “Front A4 + Pocket”. Print sizes are picked only in step 1 (with “Custom size?”), not in the designer.
// Needs partner_e2e (login tcrew) and pproduct_e2e's art (shots/pproduct-art.png).
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/'), ROOT = __dirname + '/../..', ART = __dirname + '/shots/pproduct-art.png';
const php = code => execSync(`php -r '${code.replace(/'/g, `'"'"'`)}'`, { cwd: ROOT }).toString();
(async () => {
  sql("UPDATE designs SET active = 0 WHERE name = 'Two Design Tee'");
  sql("UPDATE partners SET active = 1 WHERE code = 'PTEST1'");
  const b = await chromium.launch(); const errs = [];
  const t = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage(); t.on('pageerror', e => errs.push(e.message));
  await t.goto(U + 'partner/'); await t.fill('[name=username]', 'tcrew'); await t.fill('[name=password]', 'crew12345'); await t.click('.pt-login button'); await t.waitForLoadState();
  await t.goto(U + 'partner/designs.php?new=1');
  await t.locator('[data-tee]').filter({ hasText: 'French Terry' }).first().click();
  await t.locator('#pdColors .pt-sw').first().click();
  ok(!(await t.locator('[data-pf2-wrap]').isVisible()), 'one design: no “Front — 2nd design” box');
  // design 1: art (starts at A4)
  await t.locator('[data-studio] [data-file]').setInputFiles(ART);
  await t.waitForFunction(() => window.ptStudio.layers() === 1); await t.waitForTimeout(1200);
  ok(await t.inputValue('[data-pf]') === 'A4', 'first design: Front print A4');
  // design 2: text moved well away from it (a small line low on the front)
  await t.click('[data-add-text]'); await t.waitForFunction(() => window.ptStudio.layers() === 2);
  await t.evaluate(() => { const l = window.ptStudio.state.layers[1]; l.w = 3; l.dx = 0; l.dy = 13; window.ptStudio.onChange(); });
  await t.waitForTimeout(400);
  const sz = await t.evaluate(() => window.ptStudio.printSizes().front);
  ok(sz.size2 && await t.locator('[data-pf2-wrap]').isVisible() && await t.inputValue('[data-pf2]') !== '', 'second separate design → “Front — 2nd design” box shows its size: ' + JSON.stringify(sz));
  // pick a size for the second design: only that one changes
  const w0 = await t.evaluate(() => window.ptStudio.state.layers[0].w);
  await t.selectOption('[data-pf2]', 'A6'); await t.waitForTimeout(1300);
  const s2 = await t.evaluate(() => window.ptStudio.printSizes().front);
  ok(s2.size2 === 'A6' && s2.size === 'A4' && Math.abs(await t.evaluate(() => window.ptStudio.state.layers[0].w) - w0) < 0.01, '2nd design A6 picked → it is A6, the main design stays A4');
  // price: T-shirt + A4 + A6
  await t.selectOption('[data-pb]', 'none');
  const price = await t.locator('#pdPrice').innerText();
  // the partner's own price list (Looma can set it per partner)
  const pr = JSON.parse(php('require "inc/bootstrap.php"; require "inc/partners.php"; require "inc/partner_money.php"; require "inc/partner_extras.php"; $t = partner_price_table(q("SELECT * FROM partners WHERE code = ?", ["PTEST1"])->fetch()); echo json_encode([$t["print"]["A4"][0], $t["print"]["A6"][0], $t["design"]]);'));
  const want = pr[2] !== null ? pr[2] : pr[0] + pr[1]; // a partner with one flat print price pays that instead
  ok(new RegExp('Printing\\s*₹' + want).test(price.replace(/,/g, '')), `price: printing ₹${want}` + (pr[2] !== null ? ' (their flat print price)' : ` = ₹${pr[0]} + ₹${pr[1]}`) + ' — ' + price.replace(/\s+/g, ' ').slice(0, 120));
  // custom size: the second design by width
  await t.click('[data-cz-open]');
  const opts = await t.locator('[data-cz-side] option').allInnerTexts();
  ok(opts.some(o => /2nd design/.test(o)) && opts.some(o => /main design/.test(o)), 'custom size lists the main and the 2nd design');
  await t.selectOption('[data-cz-side]', 'front|1'); await t.fill('[data-cz-w]', '3'); await t.click('[data-cz-set]'); await t.waitForTimeout(1300);
  ok(/^(Logo|Pocket)$/i.test(await t.inputValue('[data-pf2]')), 'custom width 3 in on the 2nd design → its box shows Pocket');
  // save → the product keeps both front sizes
  await t.fill('[name=name]', 'Two Design Tee');
  await Promise.all([t.waitForNavigation({ timeout: 20000 }), t.click('#newDesign .pt-actions .pt-btn.filled')]);
  const did = sql("SELECT id FROM designs WHERE name = 'Two Design Tee' AND active = 1 ORDER BY id DESC LIMIT 1");
  const usual = JSON.parse(php(`require "inc/bootstrap.php"; require "inc/partners.php"; echo json_encode(partner_design_usual(partner_design_row(${did})));`));
  ok(usual.pf === 'A4' && /^(Logo|Pocket)$/i.test(usual.pf2), 'saved: front A4 + 2nd design ' + usual.pf2);
  // billed as two designs
  const line = JSON.parse(php(`require "inc/bootstrap.php"; require "inc/partners.php"; require_once "inc/orders.php"; require_once "inc/billing.php";
    $it = ["pf" => "A4", "pf2" => "${usual.pf2}", "pb" => "none", "sd" => "", "pset" => 1, "design" => "x"]; $r = partner_item_print_fields($it, null);
    echo json_encode([partner_print_text($it), print_charge($r, 1)]);`));
  ok(/Front A4 \+ (Pocket|Logo)/.test(line[0]) && line[1][0] === JSON.parse(php('require "inc/bootstrap.php"; echo print_prices()["A4"][0] + print_prices()["Logo"][0];')), 'order line: “' + line[0] + '”, printing ₹' + line[1][0]);
  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  sql(`UPDATE designs SET active = 0 WHERE id = ${did}`);
  await b.close(); console.log(fails ? fails + ' FAILED' : 'ALL PASSED'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
