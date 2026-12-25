// Follower count of one X profile, rendered logged out. Called by
// App\Domain\Social\XScraper: `node scrape-x.mjs <handle>`, proxy in
// SCRAPE_PROXY (socks5h://127.0.0.1:1080 for our relay, or
// http://user:pass@host:port). Prints ONE JSON line:
// {"status":"ok","followers":123,"bio":"…"} | not_found | blocked | unknown, plus
// "bytes" (wire bytes, what a paid proxy bills).
import { chromium } from 'playwright';

const handle = (process.argv[2] || '').toLowerCase();
let bytesSoFar = () => 0;
const done = (o) => { process.stdout.write(JSON.stringify({ ...o, bytes: bytesSoFar() }) + '\n'); };
if (!/^[a-z0-9_]{1,15}$/.test(handle)) { done({ status: 'unknown' }); process.exit(0); }

const parse = (t) => {
  const m = String(t).replace(/[,\s ]/g, '').toUpperCase().match(/^(\d+(?:\.\d+)?)([KMB])?$/);
  return m ? Math.round(parseFloat(m[1]) * ({ K: 1e3, M: 1e6, B: 1e9 }[m[2]] || 1)) : null;
};

let proxy;
if (process.env.SCRAPE_PROXY) {
  const u = new URL(process.env.SCRAPE_PROXY);
  // Chromium speaks socks5 (DNS goes through it anyway); it has no socks5h scheme.
  proxy = { server: `${u.protocol.replace('socks5h:', 'socks5:')}//${u.host}` };
  if (u.username) Object.assign(proxy, { username: decodeURIComponent(u.username), password: decodeURIComponent(u.password) });
}

// A kept profile (SCRAPE_PROFILE_DIR) lets X's script bundles come from the
// disk cache instead of the paid proxy. Cookies are dropped every run (each
// run has a different exit IP). If the profile is busy (another render at the
// same time), fall back to a throwaway browser.
const options = { channel: 'chromium', proxy, locale: 'en-US', viewport: { width: 1366, height: 900 } };
let ctx;
let browser;
if (process.env.SCRAPE_PROFILE_DIR) ctx = await chromium.launchPersistentContext(process.env.SCRAPE_PROFILE_DIR, options).catch(() => null);
if (!ctx) {
  browser = await chromium.launch({ channel: 'chromium', proxy });
  ctx = await browser.newContext({ locale: options.locale, viewport: options.viewport });
}
let bytes = 0;
bytesSoFar = () => bytes;

async function render(page) {
  // The exact number, when the page's own data call is visible to us.
  let exact = null;
  let bio = null;
  page.on('response', async (r) => {
    if (!/UserByScreenName/.test(r.url())) return;
    try { const j = await r.json(); const l = j?.data?.user?.result?.legacy; if (l && l.screen_name?.toLowerCase() === handle) { exact = l.followers_count; bio = l.description ?? null; } } catch {}
  });
  const res = await page.goto(`https://x.com/${handle}`, { waitUntil: 'domcontentloaded', timeout: 45000 }).catch(() => null);
  if (!res || res.status() === 403 || res.status() === 429) return { status: 'blocked' };
  if (/\/(i\/flow\/)?login/.test(new URL(page.url()).pathname)) return { status: 'blocked' };

  const found = await page.waitForFunction(() => {
    const t = document.body?.innerText || '';
    if (/This account doesn.t exist|Account suspended/i.test(t)) return { missing: true };
    // Follower link (stable) or the element the profile header uses for it.
    const link = document.querySelector('a[href$="/verified_followers"], a[href$="/followers"]');
    const el = link || [...document.querySelectorAll('.max-w-full.text-body.font-normal.text-primary')].find((e) => /followers/i.test(e.textContent));
    if (!el) return false;
    const m = el.textContent.match(/([\d.,]+\s*[KMB]?)\s*Followers/i);
    return m ? { text: m[1] } : false;
  }, null, { timeout: 25000 }).then((h) => h.jsonValue()).catch(() => null);

  // The bio as the page shows it, when its data call was not ours to read.
  if (bio === null) bio = await page.locator('[data-testid="UserDescription"]').first().innerText({ timeout: 1000 }).catch(() => null);
  if (exact !== null) return { status: 'ok', followers: exact, bio };
  if (found?.missing) return { status: 'not_found' };
  if (found?.text && parse(found.text) !== null) return { status: 'ok', followers: parse(found.text), bio };
  return { status: ((await page.evaluate(() => document.body?.innerText || '')).trim() === '') ? 'blocked' : 'unknown' };
}

let result = { status: 'unknown' };
try {
  await ctx.clearCookies();
  const page = ctx.pages()[0] || await ctx.newPage();
  // Bytes over the wire (cache hits count 0): what the proxy bills.
  const cdp = await ctx.newCDPSession(page).catch(() => null);
  if (cdp) { await cdp.send('Network.enable'); cdp.on('Network.loadingFinished', (e) => { bytes += e.encodedDataLength || 0; }); }
  // Proxy traffic is paid per GB: fetch only what renders the profile header.
  await page.route('**/*', (r) => (['image', 'media', 'font'].includes(r.request().resourceType()) ? r.abort() : r.continue()));
  result = await render(page);
} catch {
  // result stays unknown
} finally {
  await ctx.close().catch(() => {});
  if (browser) await browser.close().catch(() => {});
}
done(result);
