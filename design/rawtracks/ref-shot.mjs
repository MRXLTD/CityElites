import { chromium } from '/var/www/vhosts/server.woop.cc/influencer/pwa/tools/browser/node_modules/playwright/index.mjs';
const [,, url, out, w='1440'] = process.argv;
const b = await chromium.launch();
const p = await b.newPage({ viewport: { width: +w, height: 900 } });
await p.goto(url, { waitUntil: 'networkidle', timeout: 45000 }).catch(e => console.log('goto', e.message));
await p.waitForTimeout(3000);
await p.screenshot({ path: out });
console.log(await p.title());
await b.close();
