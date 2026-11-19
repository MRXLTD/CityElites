import { chromium } from '/var/www/vhosts/server.woop.cc/influencer/pwa/tools/browser/node_modules/playwright/index.mjs';
const pages = {record:'record-label/',events:'event-list/',artists:'artist-list/',contact:'contact-us/',blog:'blog-standard/',shop:'shop/',event:'event-item/europe-tour/',about:'about-us/'};
const b = await chromium.launch();
for (const [k,u] of Object.entries(pages)) {
  const p = await b.newPage({viewport:{width:1440,height:900}});
  await p.goto('https://rawtracks.qodeinteractive.com/'+u,{waitUntil:'domcontentloaded',timeout:40000}).catch(()=>{});
  await p.waitForTimeout(3500);
  // scroll to trigger lazy/appear animations
  for (let y=0;y<4000;y+=500){await p.mouse.wheel(0,500);await p.waitForTimeout(250);}
  await p.evaluate(()=>window.scrollTo(0,0)); await p.waitForTimeout(800);
  await p.screenshot({path:`design/rawtracks/ref/${k}.png`,fullPage:true}).catch(e=>console.log(k,e.message));
  await p.close(); console.log('ok',k);
}
await b.close();
