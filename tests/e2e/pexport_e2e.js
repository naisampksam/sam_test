// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Export to Shopify: a partner ticks products, types the selling price (for all, or one product's own), downloads a
// Shopify products CSV (each colour × size a variant, same name, pictures by a signed link Shopify can download);
// without a price nothing is made; a wrong picture signature is refused; the file imports back into Looma with the
// same T-shirt. Needs partner_e2e first (partner tcrew with a product).
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
const fs = require('fs');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/');
const ROOT = __dirname + '/../..', CSV = __dirname + '/shots/pexport.csv';
const parse = t => { const rows = []; let row = [], f = '', q = false; for (let i = 0; i < t.length; i++) { const c = t[i];
  if (q) { if (c === '"' && t[i + 1] === '"') { f += '"'; i++; } else if (c === '"') q = false; else f += c; }
  else if (c === '"') q = true; else if (c === ',') { row.push(f); f = ''; } else if (c === '\n') { row.push(f); rows.push(row); row = []; f = ''; } else if (c !== '\r') f += c; }
  if (f || row.length) { row.push(f); rows.push(row); } return rows; };
(async () => {
  sql("UPDATE partners SET active = 1 WHERE code = 'PTEST1'");
  const ds = sql("SELECT d.id, d.name FROM designs d JOIN design_customers dc ON dc.design_id = d.id WHERE dc.customer_code = 'PTEST1' AND d.active = 1 AND d.product <> '' ORDER BY d.name").split('\n').map(l => l.split('\t'));
  const b = await chromium.launch(); const errs = [];
  const c = await b.newContext({ viewport: { width: 390, height: 844 }, acceptDownloads: true }); const t = await c.newPage(); t.on('pageerror', e => errs.push(e.message));
  await t.goto(U + 'partner/'); await t.fill('[name=username]', 'tcrew'); await t.fill('[name=password]', 'crew12345'); await t.click('.pt-login button'); await t.waitForLoadState();

  // 1. Products → Export to Shopify: every product ticked
  await t.goto(U + 'partner/designs.php');
  await t.click('a:has-text("Export to Shopify")'); await t.waitForLoadState();
  ok(/Products → Import/.test(await t.locator('main').innerText()) && await t.locator('[name="pick[]"]:checked').count() === ds.length, `export page: how-to steps, all ${ds.length} products ticked`);
  // no price → refused
  await Promise.all([t.waitForNavigation(), t.click('#ptExpGo')]);
  ok(/Type the selling price/.test(await t.locator('.pt-note.err').innerText()), 'no price: “Type the selling price”');

  // 2. price for all 799, the first product its own 999 → CSV
  await t.fill('#ptExpAll', '799'); await t.fill(`[name="price[${ds[0][0]}]"]`, '999');
  const [dl] = await Promise.all([t.waitForEvent('download'), t.click('#ptExpGo')]);
  fs.writeFileSync(CSV, fs.readFileSync(await dl.path()));
  const rows = parse(fs.readFileSync(CSV, 'utf8')), H = rows[0], col = k => H.indexOf(k);
  const body = rows.slice(1).filter(r => r.length > 1);
  ok(/^shopify-products-PTEST1-\d{4}-\d{2}-\d{2}\.csv$/.test(dl.suggestedFilename()) && H[0] === 'Handle' && col('Variant Price') > 0 && col('Option1 Name') > 0, 'CSV downloaded in Shopify’s format: ' + dl.suggestedFilename());
  const first = body.filter(r => r[col('Title')] === ds[0][1]);
  const firstHandle = first[0] && first[0][col('Handle')];
  const variants = body.filter(r => r[col('Handle')] === firstHandle && r[col('Option2 Value')]);
  const sizes = JSON.parse(execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; $d = q("SELECT gsm, product FROM designs WHERE id = ?", [${ds[0][0]}])->fetch(); foreach (catalog() as $g) foreach ($g["products"] as $p) if ($g["gsm"] === $d["gsm"] && $p["name"] === $d["product"]) echo json_encode($p["sizes"]);'`).toString());
  ok(first.length === 1 && first[0][col('Option1 Name')] === 'Color' && first[0][col('Option2 Name')] === 'Size' && variants.length % sizes.length === 0 && variants.length >= sizes.length,
    `“${ds[0][1]}”: same name, Color × Size variants (${variants.length})`);
  ok(variants.every(r => r[col('Variant Price')] === '999.00') && body.filter(r => r[col('Handle')] !== firstHandle && r[col('Variant Price')]).every(r => r[col('Variant Price')] === '799.00'), 'own price ₹999 for it, ₹799 for the others');
  ok(variants.every(r => r[col('Variant Inventory Policy')] === 'continue' && /^PTEST1-/.test(r[col('Variant SKU')])), 'made to order (never sold out), SKUs PTEST1-…');

  // 3. pictures: a public signed link Shopify can download; a wrong signature is refused
  const img = body.map(r => r[col('Image Src')]).find(Boolean);
  const anon = await chromium.launch().then(x => x.newContext());
  const r1 = await anon.request.get(img), r2 = await anon.request.get(img.replace(/s=[0-9a-f]/, 's=0'));
  ok(img && r1.status() === 200 && /^image\//.test(r1.headers()['content-type']) && r2.status() === 404, 'picture link works without logging in (Shopify downloads it); wrong signature → 404');

  // 4. the same file imports back into Looma with the same T-shirt
  const back = execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; require "${ROOT}/inc/orders.php"; require "${ROOT}/inc/shop_import.php"; [$l] = shop_csv_products($argv[1]); $d = q("SELECT CONCAT(gsm, \\"|\\", product) FROM designs WHERE id = ?", [${ds[0][0]}])->fetchColumn(); foreach ($l as $x) if ($x["title"] === $argv[2]) echo shop_guess_tshirt($x["hint"]) === $d ? "same" : "diff:" . shop_guess_tshirt($x["hint"]);' "${CSV}" "${ds[0][1]}"`).toString();
  ok(back === 'same', 'importing the file back into Looma finds the same T-shirt: ' + back);
  ok(await t.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'fits a phone');
  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  await b.close();
  console.log(fails ? `${fails} FAILED` : 'ALL PASSED');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
