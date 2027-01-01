// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Partner "Forgot password?": only an approved partner with the right username + registered mobile can ask; staff see
// it on Partners and approve after calling the registered mobile; only the phone that asked can then set the new
// password; it logs the login out everywhere; a refused / other-phone / pending request can't change anything.
const { chromium } = require(process.env.PWPATH);
const { execSync } = require('child_process');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const sql = s => execSync(`mysql --default-character-set=utf8mb4 -N ${process.env.DB_NAME || 'looma'} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/'), ROOT = __dirname + '/../..';
const hash = pw => execSync(`php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' ${pw}`).toString().replace(/\$/g, '\\$'); // $ would be read by the shell
(async () => {
  execSync(`php -r 'require "${ROOT}/inc/bootstrap.php"; ensure_schema();'`);
  const clean = () => {
    for (const id of sql("SELECT id FROM partners WHERE code IN ('PRESET1', 'PRESET2')").split('\n').filter(Boolean)) {
      sql(`DELETE FROM partner_resets WHERE partner_id = ${id}; DELETE FROM partner_users WHERE partner_id = ${id}; DELETE FROM partners WHERE id = ${id}`);
    }
  };
  clean();
  sql("DELETE FROM login_attempts"); sql("DELETE FROM partner_resets WHERE ip IN ('127.0.0.1', '::1')");
  sql(`INSERT INTO partners (name, code, phone, approval, active, created_at) VALUES ('Reset Co', 'PRESET1', '+91 98470 55501', 'approved', 1, NOW()), ('Pending Co', 'PRESET2', '9847055502', 'pending', 1, NOW())`);
  const pid = sql("SELECT id FROM partners WHERE code = 'PRESET1'"), pid2 = sql("SELECT id FROM partners WHERE code = 'PRESET2'");
  sql(`INSERT INTO partner_users (partner_id, username, name, password_hash, created_at) VALUES (${pid}, 'resetco', 'Anu', '${hash('oldpass123')}', NOW()), (${pid2}, 'pendingco', '', '${hash('oldpass123')}', NOW())`);

  const b = await chromium.launch(); const errs = [];
  const mk = async () => { const c = await b.newContext({ viewport: { width: 390, height: 844 } }); const pg = await c.newPage(); pg.on('pageerror', e => errs.push(e.message)); return pg; };
  const phone = await mk(), other = await mk(), staff = await mk(), old = await mk();
  const login = async (pg, u, pw) => { await pg.goto(U + 'partner/index.php'); await pg.fill('[name=username]', u); await pg.fill('[name=password]', pw); await Promise.all([pg.waitForNavigation(), pg.click('button.pt-btn.filled')]); };

  // a phone that is logged in with the old password (must be logged out by the reset)
  await login(old, 'resetco', 'oldpass123');
  ok(await old.locator('.pt-hello').count() === 1, 'logged in with the old password on another phone');

  // login page has the link
  await phone.goto(U + 'partner/index.php');
  ok(await phone.locator('a[href$="partner/forgot.php"]').count() === 1, 'login page: “Forgot password?” link');
  await phone.click('a[href$="partner/forgot.php"]');
  const ask = async (pg, u, m) => { await pg.fill('[name=username]', u); await pg.fill('[name=phone]', m); await Promise.all([pg.waitForNavigation(), pg.click('button.pt-btn.filled')]); };
  await ask(phone, 'resetco', '9999999999');
  ok(/do not match/.test(await phone.locator('.pt-note.err').innerText()), 'wrong mobile → refused');
  await ask(phone, 'pendingco', '9847055502');
  ok(/do not match/.test(await phone.locator('.pt-note.err').innerText()), 'not-approved (pending) account → refused');
  ok(sql(`SELECT COUNT(*) FROM partner_resets WHERE partner_id IN (${pid}, ${pid2})`) === '0', 'no request stored for wrong details');
  await ask(phone, 'ResetCo', '98470-55501');
  ok(/Request sent for resetco/.test(await phone.locator('.pt-note').innerText()), 'right username + registered mobile (any format) → request sent, waiting');
  const r = sql(`SELECT status, LENGTH(token_hash) FROM partner_resets WHERE partner_id = ${pid}`);
  ok(r === 'pending\t64', 'stored as pending with only a hash of the secret');

  // before approval nothing can be set, not even by posting
  ok(await phone.locator('[name=new]').count() === 0, 'no new-password form before approval');

  // staff
  await staff.goto(U + 'login.php'); await staff.fill('[name=username]', 'admin'); await staff.fill('[name=password]', 'admin12345'); await staff.click('button.primary'); await staff.waitForLoadState();
  await staff.goto(U + 'partners.php');
  const sec = staff.locator('#resets');
  ok(await sec.count() === 1 && /Reset Co/.test(await sec.innerText()) && /resetco/.test(await sec.innerText()) && await sec.locator('a[href="tel:+91 98470 55501"]').count() === 1,
    'staff: Partners shows the request with the registered mobile to call');
  ok(/registered mobile/.test(await sec.locator('.alert').innerText()), 'staff: told to call the registered mobile before approving');
  ok(/password reset/.test(await staff.locator('body').innerText()), 'staff: it is in the To do list');
  staff.on('dialog', d => d.accept());
  await Promise.all([staff.waitForNavigation(), sec.locator('button[value=reset_ok]').first().click()]);
  ok(sql(`SELECT status FROM partner_resets WHERE partner_id = ${pid}`) === 'approved', 'staff approved');

  // another phone (no secret) can't use the approval
  await other.goto(U + 'partner/forgot.php');
  ok(await other.locator('[name=new]').count() === 0 && await other.locator('[name=phone]').count() === 1, 'another phone: no new-password form (only the phone that asked)');

  // the phone that asked sets it
  await phone.goto(U + 'partner/forgot.php');
  ok(await phone.locator('[name=new]').count() === 1, 'the phone that asked: new-password form after approval');
  await phone.fill('[name=new]', 'oldpass123'); await phone.fill('[name=again]', 'oldpass123'); await Promise.all([phone.waitForNavigation(), phone.click('button.pt-btn.filled')]);
  ok(/not the old one/.test(await phone.locator('.pt-note.err').innerText()), 'old password not accepted');
  await phone.fill('[name=new]', 'onlyletters'); await phone.fill('[name=again]', 'onlyletters'); await Promise.all([phone.waitForNavigation(), phone.click('button.pt-btn.filled')]);
  ok(/8 characters/.test(await phone.locator('.pt-note.err').innerText()), 'weak password not accepted');
  await phone.fill('[name=new]', 'newpass456'); await phone.fill('[name=again]', 'newpass456'); await Promise.all([phone.waitForNavigation(), phone.click('button.pt-btn.filled')]);
  ok(/Password changed/.test(await phone.locator('body').innerText()), 'new password saved → back to log in');
  ok(sql(`SELECT status FROM partner_resets WHERE partner_id = ${pid}`) === 'used', 'request used (once)');
  await phone.goto(U + 'partner/forgot.php');
  ok(await phone.locator('[name=new]').count() === 0, 'can’t be used again');
  await login(phone, 'resetco', 'oldpass123');
  ok(/Wrong username or password/.test(await phone.locator('.pt-note.err').innerText()), 'old password no longer works');
  sql("DELETE FROM login_attempts"); sql(`UPDATE partner_users SET fail_count = 0 WHERE partner_id = ${pid}`);
  await login(phone, 'resetco', 'newpass456');
  ok(await phone.locator('.pt-hello').count() === 1, 'logs in with the new password');
  await old.goto(U + 'partner/index.php');
  ok(await old.locator('[name=password]').count() === 1, 'the other phone with the old login was logged out');

  // refused request: can't set anything
  const other2 = await mk(); await other2.goto(U + 'partner/forgot.php'); await ask(other2, 'resetco', '9847055501');
  await staff.goto(U + 'partners.php'); await Promise.all([staff.waitForNavigation(), staff.locator('#resets button[value=reset_no]').first().click()]);
  await other2.goto(U + 'partner/forgot.php');
  ok(/did not approve/.test(await other2.locator('.pt-note.err').innerText()) && await other2.locator('[name=new]').count() === 0, 'refused → partner told, no form');
  // history on the Logins tab
  await staff.goto(U + 'admin/partners.php?id=' + pid + '&t=logins');
  const hist = await staff.locator('.pm-resethist').innerText();
  ok(/new password set/.test(hist) && /refused/.test(hist) && /by /.test(hist), 'Logins tab: reset history with who approved');
  // logged-in partner going to forgot → account page
  await phone.goto(U + 'partner/forgot.php');
  ok(/account\.php/.test(phone.url()), 'logged in → sent to My account → Change password');
  // help page mentions it
  await phone.goto(U + 'partner/help.php');
  ok(/Forgot password\?/.test(await phone.locator('body').innerText()), 'partner Help explains Forgot password');

  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  if (process.env.SHOT) {
    const s1 = await mk(); await s1.goto(U + 'partner/forgot.php'); await s1.screenshot({ path: process.env.SHOT });
    await ask(s1, 'resetco', '9847055501'); await s1.screenshot({ path: process.env.SHOT.replace('.png', '-wait.png') });
    const sp = await b.newPage({ viewport: { width: 1280, height: 800 } }); await sp.goto(U + 'login.php'); await sp.fill('[name=username]', 'admin'); await sp.fill('[name=password]', 'admin12345'); await sp.click('button.primary'); await sp.waitForLoadState();
    await sp.goto(U + 'partners.php'); await sp.locator('#resets').screenshot({ path: process.env.SHOT.replace('.png', '-staff.png') });
  }
  await b.close();
  clean(); sql("DELETE FROM login_attempts");
  console.log(fails ? fails + ' FAILED' : 'ALL PASS'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
