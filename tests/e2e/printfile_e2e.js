// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Print file on Create product: needed to save; “⬆ Upload print file” sends it from the browser straight to Looma's
// Google Drive (the partner's folder) with a progress bar; texts made in the designer are uploaded by themselves on
// Save as print-ready PNGs; the designer has no background removal / replace image. Uses the stand-in Drive
// (tests/e2e/fixtures/fake_drive.php on :8090, app started with LOOMA_GDRIVE_TEST). Needs partner_e2e (login tcrew).
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
const fs = require('fs');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/'), ROOT = __dirname + '/../..', ART = __dirname + '/shots/pproduct-art.png', BIG = __dirname + '/shots/print-file.png';
(async () => {
  sql("INSERT INTO settings (k, v) VALUES ('gdrive_client_id', 'CID'), ('gdrive_client_secret', 'SECRET'), ('gdrive_refresh_token', 'REFRESH1') ON DUPLICATE KEY UPDATE v = VALUES(v)");
  sql("UPDATE designs SET active = 0 WHERE name IN ('Print File Tee', 'Text Only Tee', 'No File Tee')");
  sql("UPDATE partners SET active = 1 WHERE code = 'PTEST1'");
  execSync(`php -r '$i = imagecreatetruecolor(2400, 2400); for ($y = 0; $y < 2400; $y += 3) imageline($i, 0, $y, 2399, $y, imagecolorallocate($i, $y % 256, (int)($y / 10) % 256, 120)); imagepng($i, "${BIG}", 0);'`);
  const b = await chromium.launch(); const errs = [];
  const t = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage(); t.on('pageerror', e => errs.push(e.message));
  await t.goto(U + 'partner/'); await t.fill('[name=username]', 'tcrew'); await t.fill('[name=password]', 'crew12345'); await t.click('.pt-login button'); await t.waitForLoadState();
  const start = async () => { await t.goto(U + 'partner/designs.php?new=1'); await t.locator('[data-tee]').filter({ hasText: 'French Terry' }).first().click(); await t.locator('#pdColors .pt-sw').first().click(); };

  // 1. art product: the designer has no background removal / replace image
  await start();
  await t.locator('[data-studio] [data-file]').setInputFiles(ART);
  await t.waitForFunction(() => window.ptStudio.layers() === 1); await t.waitForTimeout(900);
  ok(!(await t.locator('[data-bg-wrap]').isVisible()) && !(await t.locator('[data-replace-btn]').isVisible()) && !(await t.locator('[data-rep]').first().isVisible().catch(() => false)), 'designer: no “remove background” and no “replace image”');
  await t.selectOption('[data-pb]', 'none');
  await t.fill('[name=name]', 'Print File Tee');
  ok(/Upload original design file/.test(await t.locator('[data-pf-pick]').innerText()) && /needed/.test(await t.locator('#pdPrintFile .pt-sub2').innerText()) && /WhatsApp/.test(await t.locator('#pdPrintFile .pt-sub2').innerText()), 'step 3: “⬆ Upload original design file” — needed, not on WhatsApp');
  ok(/optional/.test(await t.locator('#pdStep2').innerText()), 'step 2 (design & mock-up) is optional');
  await t.fill('[name=name]', 'No File Tee');
  await t.click('#newDesign .pt-actions .pt-btn.filled'); await t.waitForTimeout(500);
  ok(/Add your original design file/.test(await t.locator('[data-pf-err]').innerText()) && /designs\.php\?new=1/.test(t.url()), 'no original design file → not saved');
  await start();
  await t.locator('[data-studio] [data-file]').setInputFiles(ART);
  await t.waitForFunction(() => window.ptStudio.layers() === 1); await t.waitForTimeout(900);
  await t.selectOption('[data-pb]', 'none');
  await t.fill('[name=name]', 'Print File Tee');
  // 2. upload: progress bar, then done
  await t.setInputFiles('[data-pf-file]', BIG);
  await t.locator('[data-pf-prog]').waitFor({ state: 'visible', timeout: 5000 });
  ok(await t.locator('[data-pf-prog]').isVisible(), 'upload: the progress bar shows');
  await t.locator('[data-pf-done]').waitFor({ state: 'visible', timeout: 30000 });
  const fid = await t.inputValue('[data-pf-id]');
  ok(/print-file\.png/.test(await t.locator('[data-pf-name]').innerText()) && /^f\d+$/.test(fid), 'uploaded with a progress bar: “✓ print-file.png is in Looma’s Drive” (' + fid + ')');
  await Promise.all([t.waitForNavigation({ timeout: 30000 }), t.click('#newDesign .pt-actions .pt-btn.filled')]);
  const x1 = JSON.parse((sql("SELECT extra FROM designs WHERE name = 'Print File Tee' AND active = 1 ORDER BY id DESC LIMIT 1") || '{}').replace(/\\\\\//g, '/'));
  ok(x1.print_file && x1.print_file.id === fid && x1.print_link === 'http://drive.example/' + fid, 'saved: the product keeps the Drive file and its link');
  const db = JSON.parse(fs.readFileSync(__dirname + '/fixtures/fakedrive/db.json', 'utf8'));
  const folder = sql("SELECT v FROM settings WHERE k = CONCAT('gdrive_print_folder_', (SELECT id FROM partners WHERE code = 'PTEST1'))");
  ok(db.files[fid] && db.files[fid].parents.includes(folder) && +db.files[fid].size === fs.statSync(BIG).size, 'the file is in the partner’s folder in Looma’s Drive, full size (' + db.files[fid].size + ' bytes)');
  // 3. text only: the text goes to Looma's Drive by itself as a high-resolution PNG
  await start();
  await t.click('[data-add-text]'); await t.waitForFunction(() => window.ptStudio.layers() === 1);
  await t.fill('[data-tx="text"]', 'KERALA'); await t.waitForTimeout(900);
  await t.selectOption('[data-pb]', 'none');
  await t.fill('[name=name]', 'Text Only Tee');
  await Promise.all([t.waitForNavigation({ timeout: 60000 }), t.click('#newDesign .pt-actions .pt-btn.filled')]);
  const x2 = JSON.parse((sql("SELECT extra FROM designs WHERE name = 'Text Only Tee' AND active = 1 ORDER BY id DESC LIMIT 1") || '{}').replace(/\\\\\//g, '/'));
  const tf = (x2.text_files || [])[0];
  const db2 = JSON.parse(fs.readFileSync(__dirname + '/fixtures/fakedrive/db.json', 'utf8'));
  ok(tf && /text-front-kerala\.png/.test(tf.name) && x2.print_link === tf.link && db2.files[tf.id] && +db2.files[tf.id].size > 20000, 'text made here → uploaded by itself as a high-resolution PNG and used as the print file (' + (tf && tf.name) + ', ' + (tf && db2.files[tf.id].size) + ' bytes)');
  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  sql("UPDATE designs SET active = 0 WHERE name IN ('Print File Tee', 'Text Only Tee', 'No File Tee')");
  await b.close(); console.log(fails ? fails + ' FAILED' : 'ALL PASSED'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
