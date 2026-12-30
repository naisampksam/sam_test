// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Fast partner orders: products are found by typing their name (none listed before); “Deliver to: My customer / To me”;
// pictures go to the server as soon as they are picked, made small on the phone (product photos, courier label), so
// Send / Save only links them; the courier label a partner booked themselves reaches the team (Partner orders card,
// the order after Accept) and the label is stored small; the payment screenshot is stored small; the account menu
// closes when tapping elsewhere. Needs partner_e2e and pproduct_e2e first (partner tcrew with products).
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
// print choices (front / back / sleeve) are needed on every line: fill the empty ones (front A4, back none)
const pick = pg => pg.evaluate(() => document.querySelectorAll('[data-prints]').forEach(b => { [['[data-pf]', 'A4'], ['[data-pb]', 'none']].forEach(([s, v]) => { const e = b.querySelector(s); if (e && !e.value) { e.value = v; e.dispatchEvent(new Event('change', { bubbles: true })); } }); }));
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/');
const ROOT = __dirname + '/../..';
const LABEL = __dirname + '/shots/pfast-label.jpg', LPDF = __dirname + '/shots/pfast-label.pdf', PHOTO = __dirname + '/shots/pfast-photo.jpg', SHOT = __dirname + '/shots/pfast-pay.png';
const info = f => JSON.parse(execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; require "${ROOT}/inc/orders.php"; $p = upload_dir() . "/" . $argv[1]; $s = @getimagesize($p); echo json_encode([is_file($p) ? filesize($p) : 0, $s[0] ?? 0, $s[1] ?? 0]);' ${f}`).toString());
(async () => {
  execSync(`php -r '$i = imagecreatetruecolor(3000, 4000); imagefill($i, 0, 0, imagecolorallocate($i, 255, 255, 255)); for ($y = 0; $y < 4000; $y += 9) imagefilledrectangle($i, 200, $y, 2800, $y + 3, 0); imagejpeg($i, "${LABEL}", 95);'`);
  execSync(`php -r '$i = imagecreatetruecolor(3600, 2400); for ($x = 0; $x < 3600; $x += 40) imagefilledrectangle($i, $x, 0, $x + 20, 2400, imagecolorallocate($i, $x % 255, 90, 160)); imagejpeg($i, "${PHOTO}", 96);'`);
  execSync(`php -r '$i = imagecreatetruecolor(1290, 2796); imagefill($i, 0, 0, imagecolorallocate($i, 240, 250, 244)); imagefilledrectangle($i, 100, 600, 1190, 900, imagecolorallocate($i, 20, 140, 70)); imagepng($i, "${SHOT}");'`);
  require('fs').writeFileSync(LPDF, '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 288 432]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n');
  sql("UPDATE partners SET active = 1, pay_mode = 'credit', credit_limit = 1000000 WHERE code = 'PTEST1'");
  const name = sql("SELECT d.name FROM designs d JOIN design_customers dc ON dc.design_id = d.id WHERE dc.customer_code = 'PTEST1' AND d.active = 1 AND d.product <> '' ORDER BY d.id LIMIT 1");
  const nDes = +sql("SELECT COUNT(*) FROM designs d JOIN design_customers dc ON dc.design_id = d.id WHERE dc.customer_code = 'PTEST1' AND d.active = 1");
  const b = await chromium.launch(); const errs = [];
  const ctx = async (o = { viewport: { width: 390, height: 844 } }) => { const c = await b.newContext(o); const p = await c.newPage(); p.on('pageerror', e => errs.push(e.message)); return p; };
  const t = await ctx();
  await t.goto(U + 'partner/'); await t.fill('[name=username]', 'tcrew'); await t.fill('[name=password]', 'crew12345'); await t.click('.pt-login button'); await t.waitForLoadState();

  // 1. account menu closes when tapping elsewhere
  await t.click('.pt-me summary');
  ok(await t.locator('.pt-me[open]').count() === 1, 'account menu opens');
  await t.mouse.click(30, 500);
  ok(await t.locator('.pt-me[open]').count() === 0, '…and closes when tapping outside it');

  // 2. New order: products only after typing the name
  await t.goto(U + 'partner/order.php?new=1');
  const line = t.locator('[data-line]').first(), vis = () => line.locator('.pt-tile:visible').count();
  ok(nDes > 1 ? await vis() === 0 && /Type the product name/.test(await line.locator('.pt-psq-hint').innerText()) : true, `${nDes} products, none listed before typing: “Type the product name”`);
  await line.locator('.pt-psq').fill(name.slice(0, 5).toLowerCase());
  ok(await vis() >= 1 && await line.locator(`.pt-tile:visible:has-text("${name}")`).count() === 1, `typing “${name.slice(0, 5).toLowerCase()}” finds “${name}”`);
  await line.locator('.pt-psq').fill('zzqq');
  await t.waitForFunction(() => /No product with/.test(document.querySelector('[data-line] .pt-psq-hint')?.textContent || ''), null, { timeout: 3000 }).catch(() => {});
  // with a single product it is already chosen for them (and stays shown)
  ok(await vis() === (nDes > 1 ? 0 : 1) && /No product with/.test(await line.locator('.pt-psq-hint').innerText()), 'a name that is not there: “No product with …”');
  await line.locator('.pt-psq').fill(name.slice(0, 5));
  if (nDes > 1) await line.locator(`.pt-tile:visible:has-text("${name}")`).click(); else await line.locator('.pt-psq').fill('');
  ok(await line.locator('.pt-tile input:checked').count() === 1 && await vis() === 1 && await line.locator('.pt-psq').inputValue() === '', 'tap it: chosen, the search is cleared, only the chosen one shows');
  ok(await t.locator('.pt-dest label:has-text("To me")').count() === 1 && !/bulk order/i.test(await t.locator('.pt-dest').innerText()), 'Deliver to: “My customer” / “To me”');
  await line.locator('.pt-step [data-d="1"]').first().click();
  await t.fill('[name=ship_phone]', '98765' + String(Date.now()).slice(-5)); await t.fill('[name=ship_name]', 'Label Buyer'); await t.fill('[name=ship_address]', '2 Label Street, Kochi'); await t.fill('[name=ship_pincode]', '682011');

  // 3. courier label: uploaded at once, made small on the phone
  await t.setInputFiles('.pt-labeldrop input', LABEL);
  await t.waitForSelector('#ptLabelUp .pt-up.done', { timeout: 20000 });
  const tmp = await t.locator('#ptLabelUp input[name=tmp_label]').inputValue();
  ok(+tmp > 0 && await t.locator('.pt-labeldrop input').evaluate(i => i.files.length) === 0, 'label uploaded as soon as it is picked (not sent again with the order)');
  const t0 = Date.now();
  await Promise.all([t.waitForNavigation(), pick(t).then(() => t.click('#ptSend'))]);
  const ms = Date.now() - t0, poId = new URL(t.url()).searchParams.get('id');
  ok(poId && ms < 3000, `Send order is quick: ${ms} ms`);
  const lab = sql(`SELECT label_file FROM partner_orders WHERE id = ${poId}`), li = info(lab);
  ok(/\.webp$/.test(lab) && li[1] <= 2000 && li[2] <= 2000 && li[0] < 400000 && sql(`SELECT COUNT(*) FROM temp_uploads WHERE id = ${tmp}`) === '0', `label stored small: ${li[1]}×${li[2]}, ${Math.round(li[0] / 1024)} KB (photo was 3000×4000)`);
  ok(/courier label is with this order/.test(await t.locator('main').innerText()) && (await t.request.get(new URL(await t.locator('.pt-label-now a').getAttribute('href'), t.url()).href)).status() === 200, 'partner sees “Your courier label is with this order” and can open it');
  // change: a PDF label instead
  await t.goto(U + 'partner/order.php?id=' + poId + '&edit=1');
  await t.setInputFiles('.pt-labeldrop input', LPDF);
  await t.waitForSelector('#ptLabelUp .pt-up.done', { timeout: 20000 });
  await Promise.all([t.waitForNavigation(), pick(t).then(() => t.click('#ptSend'))]);
  const lab2 = sql(`SELECT label_file FROM partner_orders WHERE id = ${poId}`);
  ok(/\.pdf$/.test(lab2) && info(lab).every(x => x === 0), 'a PDF label replaces it (the old picture is deleted)');

  // 4. the team: label on the Partner orders card and, after Accept, on the order
  const a = await ctx({ viewport: { width: 1280, height: 900 } });
  await a.goto(U + 'login.php'); await a.fill('[name=username]', 'admin'); await a.fill('[name=password]', 'admin12345'); await a.click('button.primary'); await a.waitForLoadState();
  await a.goto(U + 'partner_orders.php');
  const card = a.locator(`.po-card[data-po="${poId}"]`);
  ok(/Use their own courier label/.test(await card.innerText()), 'Partner orders card: “🏷 Use their own courier label — open / print”');
  const r = await a.request.get(new URL(await card.locator('.po-label a').getAttribute('href'), a.url()).href);
  ok(r.status() === 200 && /pdf/.test(r.headers()['content-type']), 'staff open the PDF label');
  await card.locator('button:has-text("✓ Accept")').click(); await a.waitForLoadState();
  const oid = sql(`SELECT order_id FROM partner_orders WHERE id = ${poId}`);
  await a.goto(U + 'order.php?id=' + oid);
  ok(+oid > 0 && /use their label/.test(await a.locator('.po-label-alert').innerText()) && /PARTNER'S COURIER LABEL/.test(sql(`SELECT notes FROM orders WHERE id = ${oid}`)), 'accepted order: “The partner booked the courier — use their label” + in the notes');
  const anon = await (await ctx()).request.get(U + 'image.php?f=' + encodeURIComponent(lab2), { maxRedirects: 0 });
  ok(anon.status() !== 200 && !/pdf/.test(anon.headers()['content-type'] || ''), 'nobody logged in: the label is not served (' + anon.status() + ')');

  // 5. product photo: uploaded at once, small
  await t.goto(U + 'partner/designs.php?new=1');
  const tsh = await t.locator('#pdTshirt option').nth(1).getAttribute('value');
  await t.selectOption('#pdTshirt', tsh); await t.locator('#pdColors .pt-sw').first().click();
  await t.click('[data-mk="upload"]');
  await t.setInputFiles('[name="photos[]"]', PHOTO);
  await t.waitForSelector('#pdUps .pt-up.done', { timeout: 20000 });
  sql("UPDATE designs SET active = 0 WHERE name = 'Fast Photo Tee'");
  await t.fill('[name=name]', 'Fast Photo Tee');
  await t.evaluate(() => { const l = document.querySelector('[data-pf-link]'); if (l && !l.value) l.value = 'https://drive.google.com/file/d/TESTPRINT/view'; });
  await Promise.all([t.waitForNavigation(), t.click('#newDesign .pt-actions .pt-btn.filled')]);
  const pf = sql("SELECT di.filename FROM design_images di JOIN designs d ON d.id = di.design_id WHERE d.name = 'Fast Photo Tee' AND d.active = 1 LIMIT 1"), pi = info(pf);
  ok(/\.webp$/.test(pf) && pi[1] <= 1200 && pi[0] < 250000, `product photo uploaded while filling the form, stored small: ${pi[1]}×${pi[2]}, ${Math.round(pi[0] / 1024)} KB (was 3600×2400)`);

  // 6. payment screenshot stored small
  await t.goto(U + 'partner/money.php');
  await t.fill('#ptPayForm [name=amount]', '500'); await t.setInputFiles('[name=proof]', SHOT);
  await t.waitForTimeout(800);
  await Promise.all([t.waitForNavigation(), t.click('button:has-text("Send to Looma")')]);
  const pr = sql("SELECT proof FROM partner_ledger WHERE kind = 'payment' ORDER BY id DESC LIMIT 1"), ps = info(pr);
  ok(/\.webp$/.test(pr) && ps[2] <= 1600 && ps[0] < 200000, `payment screenshot stored small: ${ps[1]}×${ps[2]}, ${Math.round(ps[0] / 1024)} KB`);

  // 7. the bottom bar sits on the bottom edge
  await t.goto(U + 'partner/index.php');
  const bar = await t.locator('.pt-tabs').boundingBox();
  ok(bar && Math.abs(bar.y + bar.height - 844) <= 1, 'bottom bar fixed on the bottom edge');
  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  await b.close();
  console.log(fails ? `${fails} FAILED` : 'ALL PASSED');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
