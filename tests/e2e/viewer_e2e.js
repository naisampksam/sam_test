// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Pictures (payment screenshots, order photos) open in a viewer on the page, not a bare image tab:
// ✕, tap outside, Esc and the phone's Back button close it, and the page is still there.
const { chromium, devices } = require(process.env.PWPATH);
const { execSync } = require('child_process');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/'), ROOT = __dirname + '/../..';
(async () => {
  // a payment screenshot waiting to be checked
  const f = execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; require_once "${ROOT}/inc/orders.php"; $d = upload_dir() . "/2026/12"; @mkdir($d, 0775, true); $n = "2026/12/" . bin2hex(random_bytes(12)) . ".png"; $i = imagecreatetruecolor(300, 500); imagefill($i, 0, 0, imagecolorallocate($i, 40, 160, 90)); imagepng($i, upload_dir() . "/" . $n); echo $n;'`).toString().trim();
  const pid = sql("SELECT id FROM partners WHERE approval = 'approved' ORDER BY id LIMIT 1");
  sql(`INSERT INTO partner_ledger (partner_id, kind, amount, status, note, proof, created_at) VALUES (${pid}, 'payment', 4321, 'pending', 'VIEWERTEST', '${f}', NOW())`);
  const b = await chromium.launch(); const errs = [];
  const p = await (await b.newContext({ ...devices['Pixel 7'] })).newPage(); p.on('pageerror', e => errs.push(e.message));
  await p.goto(U + 'login.php'); await p.fill('[name=username]', 'admin'); await p.fill('[name=password]', 'admin12345'); await p.click('button.primary'); await p.waitForLoadState();
  await p.goto(U + 'partner_money.php');
  const shot = p.locator('.pm-check', { hasText: '₹4,321' }).locator('a.pm-shot');
  const pages = p.context().pages().length;
  await shot.click();
  const lv = p.locator('.lv');
  ok(await lv.isVisible() && /image\.php/.test(await lv.locator('img').getAttribute('src')) && p.context().pages().length === pages, 'screenshot opens in the viewer on the page (no new tab)');
  ok(await lv.locator('.lv-x').isVisible() && await lv.locator('.lv-back').isVisible(), 'viewer has ✕ and ‹ Back');
  await lv.locator('.lv-x').click();
  ok(!(await lv.isVisible()) && /partner_money\.php/.test(p.url()), '✕ closes it, still on Partner money');
  await shot.click(); await p.goBack();
  ok(!(await lv.isVisible()) && /partner_money\.php/.test(p.url()), 'phone Back button closes the viewer, page stays');
  await shot.click(); await p.keyboard.press('Escape');
  ok(!(await lv.isVisible()), 'Esc closes it');
  await shot.click(); await p.mouse.click(10, 300);
  ok(!(await lv.isVisible()), 'tap outside the picture closes it');
  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  sql("DELETE FROM partner_ledger WHERE note = 'VIEWERTEST'");
  await b.close(); console.log(fails ? fails + ' FAILED' : 'ALL PASSED'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
