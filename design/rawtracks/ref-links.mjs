import { chromium } from '/var/www/vhosts/server.woop.cc/influencer/pwa/tools/browser/node_modules/playwright/index.mjs';
const b = await chromium.launch(); const p = await b.newPage();
await p.goto('https://rawtracks.qodeinteractive.com/', {waitUntil:'domcontentloaded'}); await p.waitForTimeout(2500);
console.log((await p.$$eval('a[href*="qodeinteractive"]', a=>[...new Set(a.map(x=>x.href))])).join('\n'));
await b.close();
