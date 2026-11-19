import { chromium } from '/var/www/vhosts/server.woop.cc/influencer/pwa/tools/browser/node_modules/playwright/index.mjs';
import { readdirSync } from 'node:fs'; import { pathToFileURL } from 'node:url'; import path from 'node:path';
const dir = path.resolve('mockups'); const b = await chromium.launch();
for (const [tag,w,h] of [['desktop',1440,900],['mobile',390,844]]) {
  const ctx = await b.newContext({viewport:{width:w,height:h}, deviceScaleFactor: tag==='mobile'?2:1});
  for (const f of readdirSync(dir).filter(f=>f.endsWith('.html'))) {
    const p = await ctx.newPage(); await p.goto(pathToFileURL(path.join(dir,f)).href); await p.evaluate(()=>document.fonts.ready); await p.waitForTimeout(300);
    await p.screenshot({path:`shots/${f.replace('.html','')}-${tag}.png`, fullPage:true}); await p.close();
  }
}
await b.close();
