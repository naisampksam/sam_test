// Browser test — see tests/e2e/README.md. Run against a TEST copy of the app and database only.
// Shipping label: paste the whole address in one box → name, phone, pincode and address fill in (same reader as the
// order form's “Paste the customer’s details”); the label preview follows.
const { chromium } = require(process.env.PWPATH);
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
const U = (process.env.BASE_URL || 'http://127.0.0.1:8080/');
(async () => {
  const b = await chromium.launch(); const errs = [];
  const p = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage(); p.on('pageerror', e => errs.push(e.message));
  await p.goto(U + 'login.php'); await p.fill('[name=username]', 'admin'); await p.fill('[name=password]', 'admin12345'); await p.click('button.primary'); await p.waitForLoadState();
  await p.goto(U + 'labels.php?new=1');
  const box = p.locator('[data-label-paste]').first();
  ok(await box.isVisible(), 'label: “Paste the full address” box above Ship to');
  await box.fill('Rahul Menon, House 12, MG Road, Kochi, Kerala 682016, 9876543210'); await box.dispatchEvent('change');
  const v = k => p.inputValue(`[name="f[label][${k}]"]`);
  ok(await v('ship_name') === 'Rahul Menon' && await v('ship_phone') === '9876543210' && await v('ship_pincode') === '682016' && /House 12, MG Road, Kochi/.test(await v('ship_address')),
    'one line → name, phone, pincode, address filled in');
  ok(/Filled in: name, phone, pincode, address/.test(await p.locator('[data-label-paste-note]').first().innerText()), 'tells what was filled in');
  ok(/Rahul Menon/i.test(await p.locator('.slip [data-show="ship_name"]').first().innerText()) && /682016/.test(await p.locator('.slip [data-show="ship_pincode"]').first().innerText()), 'the label preview follows — ' + await p.locator('.slip [data-show="ship_name"]').first().innerText());
  await box.fill('Name: Anu\nPhone: +91 98470 12345\nAddress: TC 5/12, Pattom\nTrivandrum\nPin: 695004'); await box.dispatchEvent('change');
  ok(await v('ship_name') === 'Anu' && await v('ship_phone') === '9847012345' && await v('ship_pincode') === '695004' && await v('ship_address') === 'TC 5/12, Pattom, Trivandrum', 'WhatsApp form with labels → filled in');
  // the order form still reads pasted details (shared reader)
  await p.goto(U + 'order.php?new=1');
  await p.locator('[data-paste-addr]').waitFor({ state: 'visible', timeout: 5000 }).catch(() => {});
  await p.fill('[data-paste-addr]', 'Rahul Menon\n9876543210\nHouse 12, MG Road, Kochi, Kerala 682016'); await p.locator('[data-paste-addr]').dispatchEvent('change');
  ok(await p.inputValue('[name=ship_phone]') === '9876543210' && await p.inputValue('[name=ship_pincode]') === '682016', 'order form: paste still fills phone and pincode');
  ok(!errs.length, 'no page errors ' + errs.join(' | '));
  await b.close(); console.log(fails ? fails + ' FAILED' : 'ALL PASSED'); process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
