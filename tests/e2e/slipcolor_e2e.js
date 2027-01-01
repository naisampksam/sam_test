// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Payslip: hours worked below the required hours are shown in red, above in green (page 1 box, page 2 box, the
// incentive table and the WhatsApp text).
const { chromium } = require(process.env.PWPATH);
const fs = require('fs');
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/');
const DATA = __dirname + '/../../attendance/data';
const PASS = 'attend123';
(async () => {
  const b = await chromium.launch(); const errs = [];
  const p = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
  p.on('pageerror', e => errs.push(e.message));
  await p.goto(U + 'attendance/admin'); await p.waitForSelector('#auth:not(.hidden)');
  if (await p.locator('[data-confirm]:not(.hidden)').count()) {
    const code = (fs.readFileSync(DATA + '/setup-code.php', 'utf8').match(/[A-Z0-9]{4,}(-[A-Z0-9]{4,})*/) || [''])[0];
    await p.fill('[name=password]', PASS); await p.fill('[name=confirm]', PASS);
    if (await p.locator('[data-setup-code]:not(.hidden)').count()) await p.fill('[name=setupCode]', code);
  } else await p.fill('[name=password]', PASS);
  await p.click('#auth button[type=submit], #auth .primary');
  await p.waitForSelector('[data-tab=salary]:visible');
  await p.click('[data-tab=salary]'); await p.waitForSelector('[data-payslip]');
  // the JS rule itself
  const rule = await p.evaluate(() => [hoursCls({ shortHours: 5, extraHours: 0 }), hoursCls({ shortHours: 0, extraHours: 3 }), hoursCls({ shortHours: 0, extraHours: 0 }), hoursCls({ attendance: false, shortHours: 9 })]);
  ok(JSON.stringify(rule) === '["hr-short","hr-plus","",""]', 'short → red class, extra → green class, exact / not tracked → none: ' + JSON.stringify(rule));
  // open a payslip of someone whose hours are tracked and check the boxes follow their numbers
  const n = await p.locator('[data-payslip]').count(); let seen = 0;
  for (let i = 0; i < n && seen < 3; i++) {
    await p.locator('[data-payslip]').nth(i).click(); await p.waitForSelector('.slip');
    const box1 = p.locator('.slip:not(.slip-page2) .slip-grid > div', { hasText: 'Hours worked' });
    if (await box1.count()) {
      const cls = await box1.getAttribute('class'), txt = await box1.innerText();
      const want = /short/.test(txt) ? 'hr-short' : (/extra/.test(txt) ? 'hr-plus' : '');
      ok((cls || '') === want, `payslip ${i + 1}: page 1 “Hours worked” ${want || 'no colour'} (${txt.replace(/\s+/g, ' ')})`);
      const box2 = await p.locator('.slip-page2 .slip-grid > div', { hasText: 'Worked' }).first().getAttribute('class');
      ok((box2 || '') === want, `payslip ${i + 1}: page 2 “Worked” same colour`);
      if (want) {
        const col = await box1.locator('b').evaluate(e => getComputedStyle(e).color);
        ok(want === 'hr-short' ? col === 'rgb(185, 28, 28)' : col === 'rgb(21, 128, 61)', `payslip ${i + 1}: number is ${want === 'hr-short' ? 'red' : 'green'} (${col})`);
        if (process.env.SHOT && !fs.existsSync(process.env.SHOT.replace('.png', '-' + want + '.png'))) await p.locator('.slip').first().screenshot({ path: process.env.SHOT.replace('.png', '-' + want + '.png') });
      }
      seen++;
    }
    await p.click('dialog [data-close], [data-close]'); await p.waitForTimeout(200);
  }
  ok(seen > 0, 'checked ' + seen + ' payslip(s)');
  // someone without the incentive: their payslip shows nobody else's incentive (page 2 and the WhatsApp text)
  const priv = await p.evaluate(() => {
    const d = { companyName: 'L', month: '2026-12', workingDays: 26, hoursPerDay: 9, incentivePercent: 1, totalSales: 100000, pool: 1000, until: '' };
    const base = { attendance: true, daysPresent: 26, leaveDays: 0, workedHours: 234, requiredHours: 234, extraHours: 0, shortHours: 0, basicSalary: 1, totalIncentive: 0, expenses: 0, expenseItems: [], perDay: 1, leaveDeduction: 0, payable: 1, holidayDays: 0, achievement: 100, score: 234, incentiveShare: 100 };
    const other = { ...base, id: 'o', name: 'OtherPerson', incentive: true, totalIncentive: 777 };
    const me = { ...base, id: 'm', name: 'NoIncMe', incentive: false };
    d.rows = [other, me];
    return { no: payslipPage2(d, me, null) + payslipText(d, me, true, null), yes: payslipPage2(d, other, null) + payslipText(d, other, true, null) };
  });
  ok(!/OtherPerson|777/.test(priv.no) && /No sales incentive for NoIncMe/.test(priv.no), 'no incentive → no one else’s incentive on their payslip or WhatsApp text');
  ok(/OtherPerson/.test(priv.yes) && /777/.test(priv.yes), 'gets the incentive → the incentive table is still there');
  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  await b.close();
  console.log(fails ? fails + ' FAILED' : 'ALL PASS'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
