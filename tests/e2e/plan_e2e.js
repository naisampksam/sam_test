// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Plan production: minimum stock per size (and colour), below-minimum highlighted on Products & stock,
// fabric kg per colour → pieces per size in the minimum-stock ratio, and the PDF download.
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
const fs = require('fs');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/');
const ROOT = __dirname + '/../..';
(async () => {
  const [pid, gsm, pname] = sql("SELECT p.id, g.label, p.name FROM products p JOIN gsm_options g ON g.id = p.gsm_id WHERE p.active = 1 AND p.sizes LIKE '%XL%' ORDER BY g.sort, g.id, p.sort, p.id LIMIT 1").split('\t');
  const colors = sql(`SELECT name FROM product_colors WHERE product_id = ${pid} AND active = 1 ORDER BY sort, id LIMIT 2`).split('\n');
  const [c1, c2] = colors;
  sql(`DELETE FROM stock_min WHERE product_id = ${pid}`);
  // known stock for colour 1: S 3, M 50, L 50, XL 2
  const setStock = (c, sz, q) => sql(`UPDATE stock_items SET qty = ${q} WHERE category = 'Blank T-shirt' AND gsm = '${gsm}' AND product = '${pname}' AND color = '${c}' AND size = '${sz}'`);
  const before = sql(`SELECT GROUP_CONCAT(CONCAT(id, ':', qty)) FROM stock_items WHERE gsm = '${gsm}' AND product = '${pname}'`);
  [['S', 3], ['M', 50], ['L', 50], ['XL', 2]].forEach(([sz, q]) => setStock(c1, sz, q));
  const b = await chromium.launch(); const errs = [];
  const ctx = await b.newContext({ viewport: { width: 1280, height: 900 }, acceptDownloads: true });
  const p = await ctx.newPage(); p.on('pageerror', e => errs.push(e.message));
  await p.goto(U + 'login.php'); await p.fill('[name=username]', 'admin'); await p.fill('[name=password]', 'admin12345'); await p.click('button.primary'); await p.waitForLoadState();

  // 1. minimum stock: all colours S 10, M 20, L 20, XL 10; colour 2 has its own M 30
  await p.goto(U + 'stock.php');
  await p.click('.page-head a:has-text("Plan production")'); await p.waitForLoadState();
  ok(/production_plan\.php/.test(p.url()), 'Products & stock → “🧵 Plan production”');
  await p.goto(U + 'production_plan.php?pid=' + pid);
  for (const [sz, v] of [['S', 10], ['M', 20], ['L', 20], ['XL', 10]]) await p.fill(`[name="all[${sz}]"]`, String(v));
  await p.fill(`[name="col[${c2}][M]"]`, '30');
  // a size the product does not list
  await p.fill('#minNewSize', '3xl'); await p.click('#minAddSize');
  ok(await p.locator('[name="all[3XL]"]').count() === 1, '“+ Size” adds a 3XL column to the minimum stock');
  await p.fill('[name="all[3XL]"]', '0');
  await p.click('#mins button.primary'); await p.waitForLoadState();
  ok(await p.locator('#mins th:has-text("3XL")').count() === 1 && await p.locator('[data-g="3XL"]').count() === 1, '3XL stays after saving and is in the plan');
  sql(`DELETE FROM stock_min WHERE product_id = ${pid} AND size = '3XL'`);
  ok(sql(`SELECT GROUP_CONCAT(CONCAT(IF(color = '', '*', color), size, '=', qty) ORDER BY color, FIELD(size, 'S', 'M', 'L', 'XL')) FROM stock_min WHERE product_id = ${pid}`) === `*S=10,*M=20,*L=20,*XL=10,${c2}M=30`,
    'minimums saved (all colours + one colour’s own M)');

  // 2. below minimum: red on Products & stock with a Plan production bar
  await p.goto(U + 'stock.php');
  const card = p.locator(`#p${pid}`);
  ok(await card.locator('.plan-alert').count() === 1 && /below minimum stock/.test(await card.locator('.plan-alert').innerText()), 'product card: “⚠ … below minimum stock · 🧵 Plan production”');
  const rowRed = await card.locator('tr', { hasText: c1 }).locator('td.below-min').count();
  ok(rowRed === 2, `${c1}: S (3 < 10) and XL (2 < 10) are red, M and L are not (${rowRed} red)`);

  // 3a. simple way (default): 3 pieces per kg — 20 kg ≈ 60 T-shirts — split by the minimum ratio
  await p.goto(U + 'production_plan.php?pid=' + pid);
  ok(await p.inputValue('#planPerKg') === '3' && await p.locator('.plan-grams').isHidden(), 'default: pieces per kg = 3 (grams per size hidden)');
  await p.fill('[data-kg="0"]', '20'); await p.fill('[data-kg="1"]', '5'); await p.waitForTimeout(150);
  const simple = await p.locator('.plan-result tbody tr').evaluateAll(trs => trs.map(tr => [...tr.cells].map(td => td.querySelector('input') ? td.querySelector('input').value : (td.querySelector('b') || td).textContent.trim())));
  // stock now + the new pieces comes out in the ratio of the minimums (sizes low in stock get more)
  const stockPhp = c => '[' + sql(`SELECT GROUP_CONCAT(CONCAT('"', size, '" => ', qty)) FROM stock_items WHERE category = 'Blank T-shirt' AND gsm = '${gsm}' AND product = '${pname}' AND color = '${c}' AND size IN ('S','M','L','XL')`) .replace(/^NULL$/, '') + ']';
  const cnt = (n, r, st) => JSON.parse(execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; require "${ROOT}/inc/plan.php"; echo json_encode(plan_pieces_count(${n}, ${r}, ${st}));'`).toString());
  const k1 = cnt(60, '["S" => 10, "M" => 20, "L" => 20, "XL" => 10]', stockPhp(c1)), k2 = cnt(15, '["S" => 10, "M" => 30, "L" => 20, "XL" => 10]', stockPhp(c2));
  ok(JSON.stringify(simple[0]) === JSON.stringify([c1, '1', '20 kg', String(k1.S), String(k1.M), String(k1.L), String(k1.XL), '60']), `${c1} 20 kg → 60 T-shirts, same as the server (${JSON.stringify(simple[0])} / ${JSON.stringify(k1)})`);
  const lv = [(3 + k1.S) / 10, (50 + k1.M) / 20, (50 + k1.L) / 20, (2 + k1.XL) / 10];
  ok(Math.max(...lv) - Math.min(...lv) < 0.15 && k1.S > k1.M && k1.XL > k1.L, `stock (S 3, M 50, L 50, XL 2) + new pieces is in the 1 : 2 : 2 : 1 ratio: S ${3 + k1.S}, M ${50 + k1.M}, L ${50 + k1.L}, XL ${2 + k1.XL}`);
  ok(JSON.stringify(simple[1]) === JSON.stringify([c2, '0.3', '5 kg', String(k2.S), String(k2.M), String(k2.L), String(k2.XL), '15']), `${c2} 5 kg → 15 pieces in its own ratio: ${JSON.stringify(simple[1])}`);
  const need0 = await p.locator('[data-need="0"]').innerText();
  ok(/kg/.test(need0), `“To reach minimum” (pieces per kg): ${need0}`);
  await p.fill('#planPerKg', '2.5'); await p.waitForTimeout(150);
  ok((await p.locator('.plan-result tbody tr >> nth=0 >> td >> nth=-1').innerText()).trim() === '50', 'changing pieces per kg to 2.5 → 20 kg = 50 pieces');
  // change a planned number by hand: totals follow, the PDF uses it; “Back to the calculated numbers” undoes it
  await p.fill('#planPerKg', '3'); await p.waitForTimeout(100);
  const edT = 60 - k1.M + 25;
  await p.fill(`[data-edit="0|M"]`, '25'); await p.waitForTimeout(100);
  ok(await p.locator('[data-rowtotal="0"]').innerText() === String(edT) && await p.locator('[data-coltotal="M"]').innerText() === String(25 + k2.M) && /edited/.test(await p.getAttribute('[data-edit="0|M"]', 'class')),
    `hand-edited M ${k1.M} → 25: row total ${edT}, column total follows, shown yellow`);
  const [dl0] = await Promise.all([p.waitForEvent('download'), p.click('#planPdfCut')]);
  ok(new RegExp('\\(' + edT + '\\)').test(fs.readFileSync(await dl0.path()).toString('latin1')), `the PDF has the hand-edited numbers (${edT})`);
  await p.click('[data-reset-edits]');
  ok(await p.inputValue(`[data-edit="0|M"]`) === String(k1.M), `“↺ Back to the calculated numbers” → M ${k1.M} again`);
  await p.fill('[data-kg="0"]', ''); await p.fill('[data-kg="1"]', '');

  // 3b. exact way: grams per piece and waste, then kg per colour
  await p.check('[name=method][value=grams]');
  for (const [sz, g] of [['S', 200], ['M', 220], ['L', 240], ['XL', 260]]) await p.fill(`[data-g="${sz}"]`, String(g));
  await p.fill('#planWaste', '10');
  const needTxt = await p.locator('[data-need="0"]').innerText();
  ok(/kg/.test(needTxt), `“To reach minimum” for ${c1}: ${needTxt}`);
  await p.fill('[data-kg="0"]', '10'); await p.fill('[data-kg="1"]', '5');
  await p.waitForTimeout(200);
  const rows = await p.locator('.plan-result tbody tr').evaluateAll(trs => trs.map(tr => [...tr.cells].map(td => td.querySelector('input') ? td.querySelector('input').value : (td.querySelector('b') || td).textContent.trim())));
  // same plan worked out on the server (inc/plan.php)
  const php = c => JSON.parse(execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; require "${ROOT}/inc/plan.php"; $f = ["S" => 200 / 0.9, "M" => 220 / 0.9, "L" => 240 / 0.9, "XL" => 260 / 0.9];
    echo json_encode(plan_pieces(${c === c1 ? 10 : 5}, ${c === c1 ? '["S" => 10, "M" => 20, "L" => 20, "XL" => 10]' : '["S" => 10, "M" => 30, "L" => 20, "XL" => 10]'}, $f, ${stockPhp(c)}));'`).toString());
  const s1 = php(c1), s2 = php(c2);
  const want = (c, kg, s) => [c, String(Math.round(kg / 20 * 10) / 10), kg + ' kg', String(s.S), String(s.M), String(s.L), String(s.XL), String(s.S + s.M + s.L + s.XL)];
  ok(JSON.stringify(rows[0]) === JSON.stringify(want(c1, 10, s1)), `${c1} 10 kg → ${JSON.stringify(rows[0])} (server: ${JSON.stringify(s1)})`);
  ok(JSON.stringify(rows[1]) === JSON.stringify(want(c2, 5, s2)), `${c2} 5 kg uses its own ratio (M 30) → ${JSON.stringify(rows[1])} (server: ${JSON.stringify(s2)}, stock ${stockPhp(c2)})`);
  // the ratio and the fabric are right: stock + new pieces in 1:2:2:1, fabric used ≤ 10 kg and nearly all of it
  const used = (s1.S * 200 + s1.M * 220 + s1.L * 240 + s1.XL * 260) / 0.9;
  const lv2 = [(3 + s1.S) / 10, (50 + s1.M) / 20, (50 + s1.L) / 20, (2 + s1.XL) / 10];
  ok(Math.max(...lv2) - Math.min(...lv2) < 0.25 || (s1.M === 0 && s1.L === 0 && Math.abs((3 + s1.S) - (2 + s1.XL)) <= 1), `stock + pieces follow the 1 : 2 : 2 : 1 ratio — S ${3 + s1.S}, M ${50 + s1.M}, L ${50 + s1.L}, XL ${2 + s1.XL}`);
  ok(used <= 10000 && used > 10000 - 300, `fabric used ${Math.round(used)} g of 10000 g (less than one piece left)`);
  // tapping the suggestion fills the kg
  await p.fill('[data-kg="0"]', ''); await p.click('[data-need="0"] [data-use]');
  { const v = await p.inputValue('[data-kg="0"]'); ok(v === needTxt.split(' kg')[0], 'tapping “To reach minimum” fills that kg: ' + v + ' vs ' + needTxt); }
  await p.fill('[data-kg="0"]', '10');

  // 4. two PDFs: fabric order for the vendor + cutting sheet, with the fabric details typed on the page
  await p.fill('[data-fab="fabric"]', 'Cotton single jersey'); await p.fill('[data-fab="vendor"]', 'Test Vendor');
  await p.waitForTimeout(1200);
  ok(/Test Vendor/.test(sql(`SELECT v FROM settings WHERE k = 'plan_fabric_${pid}'`)), 'fabric details saved for this product');
  await p.reload(); ok(await p.inputValue('[data-fab="vendor"]') === 'Test Vendor', 'fabric details are still there after reload');
  // ✨ Suggested production: whole rolls (20 kg) for colours below minimum
  await p.click('#planSuggest'); await p.waitForTimeout(200);
  const r0 = await p.inputValue('[data-rolls="0"]'), kg0 = await p.inputValue('[data-kg="0"]');
  ok(+r0 >= 1 && Number.isInteger(+r0) && +kg0 === +r0 * 20, `Suggested production: ${c1} → ${r0} roll(s) = ${kg0} kg`);
  await p.fill('[data-rolls="0"]', '2'); ok(await p.inputValue('[data-kg="0"]') === '40', 'typing 2 rolls → 40 kg');
  const dls = []; p.on('download', d => dls.push(d));
  await p.click('#planPdf'); await p.waitForTimeout(1500);
  const names = dls.map(d => d.suggestedFilename()).sort();
  ok(names.length === 2 && /^cutting-sheet-.*\.pdf$/.test(names[0]) && /^fabric-order-.*\.pdf$/.test(names[1]), '“Download both PDFs” → ' + names.join(', '));
  for (const d of dls) {
    const t = fs.readFileSync(await d.path()).toString('latin1');
    ok(t.startsWith('%PDF-') && /Test Vendor/.test(t) && /Cotton single jersey/.test(t), d.suggestedFilename() + ' has the fabric details');
    if (/fabric-order/.test(d.suggestedFilename())) ok(/\(Fabric order\)/.test(t) && /\(40 kg\)/.test(t) && !/\(Pieces\)/.test(t), 'fabric order: rolls and kg, no pieces');
    else ok(/\(Cutting sheet\)/.test(t) && /\(Pieces\)/.test(t), 'cutting sheet: pieces per size');
  }
  sql(`DELETE FROM settings WHERE k = 'plan_fabric_${pid}'`);
  await p.screenshot({ path: __dirname + '/shots/plan.png', fullPage: true });

  // put things back
  sql(`DELETE FROM stock_min WHERE product_id = ${pid}`);
  before.split(',').filter(Boolean).forEach(x => { const [id, q] = x.split(':'); sql(`UPDATE stock_items SET qty = ${q} WHERE id = ${id}`); });
  ok(!errs.length, 'no JS errors ' + errs.join('|'));
  await b.close(); console.log(fails ? fails + ' FAILED' : 'ALL PASSED');
})().catch(e => { console.error(e); process.exit(1); });
