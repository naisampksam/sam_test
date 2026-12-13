// Screenshots every .board in boards.html to out/<name>.jpg at its own size.
import { createRequire } from 'node:module';
import fs from 'node:fs';
import path from 'node:path';
const { chromium } = createRequire(import.meta.url)('playwright');
const here = path.dirname(new URL(import.meta.url).pathname);
const only = process.argv[2];
const b = await chromium.launch();
const p = await b.newPage({ viewport: { width: 2600, height: 2000 } });
p.on('pageerror', (e) => console.error('PAGE ERROR', e.message));
await p.goto('file://' + path.join(here, 'boards.html'));
console.log('fonts', JSON.stringify(await p.evaluate(() => window.ready)));
for (const el of await p.$$('.board')) {
  const name = await el.getAttribute('data-name');
  if (only && !name.includes(only)) continue;
  const file = path.join(here, "out", name + ".jpg");
  fs.mkdirSync(path.dirname(file), { recursive: true });
  await el.screenshot({ path: file, type: 'jpeg', quality: 90 });
}
console.log('done');
await b.close();
