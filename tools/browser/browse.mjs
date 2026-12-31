#!/usr/bin/env node
/*
 * Headless-Chromium driver for the Influencer PWA. Invoked via bin/browse,
 * which starts the isolated sandbox server first (see that script's header).
 *
 *   shot  <path...>        screenshot pages        [--as role] [--width w] [--full] [--name n]
 *   sweep                  every main page per role, fails on console/page
 *                          errors or 4xx/5xx       [--as roles] [--width w]
 *   run   <scenario.mjs>   scripted flow (see scenarios/README.md) [--video]
 *
 * Common: --base URL (default sandbox http://127.0.0.1:8765), --width
 * mobile|tablet|desktop|wide|all|<px> (default mobile), --dark.
 * Output goes to tools/browser/out/ — PNGs, WEBM videos, report.json.
 * Exit code 1 when any page logged a JS error, an uncaught exception, or a
 * same-origin request failed / returned >= 400.
 */
import { chromium } from 'playwright';
import { mkdirSync, writeFileSync, existsSync, readFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { watchWords, wordsOn } from './words.mjs';

const HERE = dirname(fileURLToPath(import.meta.url));
const OUT = join(HERE, 'out');

// The app's own breakpoints (CLAUDE.md > Desktop shell) + an iPhone width.
const WIDTHS = { mobile: [390, 844], tablet: [820, 1180], desktop: [1280, 800], wide: [1536, 864] };

const ACCOUNTS = {
    brand: 'brand@sandbox.test',
    influencer: 'influencer@sandbox.test',
    influencer2: 'influencer2@sandbox.test',
    admin: 'admin@sandbox.test',
    team: 'team@sandbox.test',
    rooftop: 'rooftop@sandbox.test',
};
const PASSWORD = 'password'; // sandbox-only fixture value (app/Console/Commands/BrowserSeed.php)

// The pages members and admins use (the retired Blade screens are not swept).
const PAGES = {
    guest: ['/', '/how-it-works', '/download', '/about', '/contact', '/terms', '/privacy', '/login', '/access', '/join', '/join/brand', '/activate', '/password/forgot', '/harbour-kitchen', '/mia-travels'],
    brand: ['/', '/club', '/invitations', '/invitations/new', '/requests', '/inbox', '/notifications', '/scan', '/me', '/me/account', '/house/team', '/house/content', '/house/locations',
        '/settings', '/settings/plan', '/settings/app', '/settings/privacy', '/me/support', '/me/leave', '/leo-eats'],
    influencer: ['/', '/discover', '/bookings', '/inbox', '/notifications', '/me', '/me/account', '/me/card', '/card', '/settings', '/settings/app', '/settings/privacy', '/me/support', '/me/leave', '/harbour-kitchen'],
    admin: ['/admin', '/admin/membership', '/admin/users', '/admin/invitations', '/admin/collaborations', '/admin/plans', '/admin/plans/discounts', '/admin/plans/free-months', '/admin/plans/stripe', '/admin/subscriptions', '/admin/payments', '/admin/statistics', '/admin/errors', '/admin/reports', '/admin/inbox', '/admin/inbox?filter=all', '/admin/announcements', '/admin/health', '/admin/texts/of/site/home', '/admin/texts/of/emails/logincodemail', '/admin/cancelled-cards', '/admin/texts', '/admin/settings', '/admin/security', '/admin/log', '/admin/changelog'],
};

// ---------------------------------------------------------------- args
function parseArgs(argv) {
    const args = { _: [], as: null, width: 'mobile', full: false, video: false, dark: false, base: process.env.SANDBOX_URL ?? 'http://127.0.0.1:8765', name: null };
    for (let i = 0; i < argv.length; i++) {
        const a = argv[i];
        if (a === '--full') args.full = true;
        else if (a === '--video') args.video = true;
        else if (a === '--dark') args.dark = true;
        else if (a.startsWith('--')) args[a.slice(2)] = argv[++i];
        else args._.push(a);
    }
    return args;
}

function widthsFrom(spec) {
    if (spec === 'all') return Object.entries(WIDTHS);
    return String(spec).split(',').map((w) => (WIDTHS[w] ? [w, WIDTHS[w]] : [`${w}px`, [Number(w), 900]]));
}

// ---------------------------------------------------------------- session
const problems = [];
const allowed = [];
const report = { pages: [], problems };

class Session {
    constructor(browser, args) {
        this.browser = browser;
        this.args = args;
        this.contexts = [];
    }

    /** New logged-in page for `role` (or 'guest'). Each call = its own browser context/cookies. */
    async as(role = 'guest', { width = this.args.width, serviceWorkers = 'block' } = {}) {
        const [label, [w, h]] = widthsFrom(width)[0];
        const ctx = await this.browser.newContext({
            baseURL: this.args.base,
            viewport: { width: w, height: h },
            deviceScaleFactor: process.env.WORDS && w < 600 ? 2 : 1,
            hasTouch: w < 1024,
            isMobile: false,
            // They come between a page and a scenario's own answers: only offline-v2 lets them in.
            serviceWorkers,
            colorScheme: this.args.dark ? 'dark' : 'light',
            recordVideo: this.args.video ? { dir: join(OUT, 'video'), size: { width: w, height: h } } : undefined,
        });
        this.contexts.push(ctx);
        const page = await ctx.newPage();
        page._label = `${role}@${label}`;
        watch(page);
        watchWords(page);

        if (role !== 'guest') {
            await this.login(ctx, page, role);
            await page.goto('/robots.txt'); // on our own address, so a scenario can ask the API before it opens a page
        }
        return page;
    }

    /**
     * Logs a context in as `role`, reusing a saved session (out/.auth/
     * <role>.json) whenever it's still valid — the server allows only 5
     * logins a minute per account, so logging in fresh for every context
     * and every run quickly trips the limiter. A login only counts as
     * successful if the session (or /admin) knows the account afterwards.
     */
    async login(ctx, page, role) {
        const email = ACCOUNTS[role];
        if (!email) throw new Error(`Unknown role "${role}" — one of ${Object.keys(ACCOUNTS).join(', ')}, guest`);
        const authFile = join(OUT, `.auth${process.env.SANDBOX ?? 0}`, `${role}.json`);
        // Signed in = the app's session endpoint knows this account.
        const landed = async () => {
            if (role === 'admin') return (await page.request.get('/admin', { maxRedirects: 0 })).status() === 200;
            const res = await page.request.get('/api/v1/session', { headers: { Accept: 'application/json', Referer: `${this.args.base}/` } });
            return res.ok() && (await res.json()).user?.email === email;
        };

        if (existsSync(authFile)) {
            const saved = JSON.parse(readFileSync(authFile, 'utf8'));
            await ctx.addCookies(saved.cookies);
            if (await landed()) return;
            await ctx.clearCookies();
        }

        if (role === 'admin') {
            // A login of its own, with a session of its own.
            const token = (await (await page.request.get('/admin')).text()).match(/name="_token" value="([^"]+)"/)?.[1] ?? '';
            await page.request.post('/admin/login', { form: { _token: token, email, password: PASSWORD } });
            if (!(await landed())) throw new Error('Login as admin failed: sandbox not seeded, or 5 logins a minute (wait a minute).');
            mkdirSync(dirname(authFile), { recursive: true });
            writeFileSync(authFile, JSON.stringify(await ctx.storageState()));
            return;
        }

        // Only the page, not its scripts: an answer of theirs could bring the old session's cookie back after the login.
        await page.request.get('/login');
        const token = decodeURIComponent((await ctx.cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value ?? '');
        const answer = await page.request.post('/api/v1/auth/login', { data: { email, password: PASSWORD }, headers: { Accept: 'application/json', Referer: `${this.args.base}/login`, 'X-XSRF-TOKEN': token } });
        if (!(await landed())) {
            throw new Error(`Login as ${role} failed (${answer.status()} ${(await answer.text()).slice(0, 200)}) — sandbox not seeded (\`bin/browse seed\`), or the limit of 5 logins a minute was hit (wait a minute).`);
        }
        mkdirSync(dirname(authFile), { recursive: true });
        writeFileSync(authFile, JSON.stringify(await ctx.storageState()));
    }

    async close() {
        for (const ctx of this.contexts) {
            const pages = ctx.pages();
            await ctx.close();
            for (const p of pages) {
                const v = p.video && p.video();
                if (v) console.log(`video: ${await v.path()}`);
            }
        }
    }
}

/** Record JS errors and bad same-origin responses against the page. */
function watch(page) {
    const note = (kind, detail) => problems.push({ page: page._label, url: page.url(), kind, detail });
    page.on('console', (m) => m.type() === 'error' && note('console', m.text()));
    page.on('pageerror', (e) => note('exception', String(e.stack || e)));
    page.on('requestfailed', (r) => {
        const err = r.failure()?.errorText || '';
        // Navigations away abort in-flight polls — not a real failure.
        if (sameOrigin(page, r.url()) && !/ERR_ABORTED|NS_BINDING_ABORTED/.test(err)) note('requestfailed', `${r.method()} ${r.url()} ${err}`);
    });
    page.on('response', (r) => {
        if (r.status() >= 400 && sameOrigin(page, r.url())) note('http', `${r.status()} ${r.request().method()} ${r.url()}`);
    });
}

function sameOrigin(page, url) {
    try { return new URL(url).origin === new URL(BASE).origin; } catch { return false; }
}

/** Navigate and wait until the page is visually settled. */
async function settle(page, path) {
    if (path) await page.goto(path, { waitUntil: 'domcontentloaded' });
    await page.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
    await page.evaluate(() => document.fonts && document.fonts.ready).catch(() => {});
    await page.waitForTimeout(400); // ionicons lazy-load + AppKit fade-in
}

function slug(s) {
    return s.replace(/^https?:\/\/[^/]+/, '').replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '') || 'home';
}

async function shot(page, name, { full = false } = {}) {
    mkdirSync(OUT, { recursive: true });
    const file = join(OUT, `${slug(name)}--${page._label.replace('@', '-')}.png`);
    await page.screenshot({ path: file, fullPage: full, animations: 'disabled' });
    console.log(`shot: ${file}`);
    report.pages.push({ page: page._label, url: page.url(), file });
    await wordsOn(page, name);
    return file;
}

// ---------------------------------------------------------------- commands
async function cmdShot(session, args) {
    const paths = args._.slice(1);
    if (!paths.length) throw new Error('usage: shot <path...> [--as role] [--width w] [--full]');
    for (const [label] of widthsFrom(args.width)) {
        const page = await session.as(args.as || 'guest', { width: label.replace('px', '') });
        for (const path of paths) {
            await settle(page, path);
            await shot(page, args.name || path, { full: args.full });
        }
    }
}

async function cmdSweep(session, args) {
    const roles = (args.as || 'guest,brand,influencer,admin').split(',');
    for (const [label] of widthsFrom(args.width)) {
        for (const role of roles) {
            const page = await session.as(role, { width: label.replace('px', '') });
            for (const path of PAGES[role] || []) {
                await settle(page, path);
                await shot(page, path, { full: args.full });
            }
        }
    }
}

async function cmdRun(session, args) {
    const file = args._[1];
    if (!file) throw new Error('usage: run <scenario.mjs>');
    const path = existsSync(resolve(file)) ? resolve(file) : join(HERE, 'scenarios', file.endsWith('.mjs') ? file : `${file}.mjs`);
    const scenario = (await import(pathToFileURL(path).href)).default;
    await scenario({
        as: (role, opts) => session.as(role, opts),
        go: settle,
        shot,
        step: (msg) => console.log(`step: ${msg}`),
        expect: (cond, msg) => { if (!cond) throw new Error(`expectation failed: ${msg}`); },
        // A refusal the scenario provokes on purpose (a wrong code): matching
        // problems are not counted.
        allow: (pattern) => allowed.push(pattern),
        args,
    });
}

// ---------------------------------------------------------------- main
const args = parseArgs(process.argv.slice(2));
const BASE = args.base;
const commands = { shot: cmdShot, sweep: cmdSweep, run: cmdRun };
const command = commands[args._[0]];

if (!command) {
    console.log('usage: browse <shot|sweep|run> ... (see header of tools/browser/browse.mjs)');
    process.exit(2);
}

// Fake camera so getUserMedia flows (the brand QR scanner) run instead of
// erroring out; permission is auto-granted.
const browser = await chromium.launch({
    args: ["--use-fake-device-for-media-stream", "--use-fake-ui-for-media-stream"],
});
const session = new Session(browser, args);
let failed = false;
try {
    await command(session, args);
} catch (e) {
    failed = true;
    console.error(`error: ${e.message}`);
    // What was on every page when it went wrong.
    for (const page of session.contexts.flatMap((c) => c.pages())) await shot(page, 'failed').catch(() => {});
} finally {
    await session.close();
    await browser.close();
}

for (let i = problems.length - 1; i >= 0; i--) {
    if (allowed.some((re) => re.test(problems[i].detail))) problems.splice(i, 1);
}
mkdirSync(OUT, { recursive: true });
writeFileSync(join(OUT, 'report.json'), JSON.stringify(report, null, 2));
if (problems.length) {
    console.log(`\n${problems.length} problem(s):`);
    for (const p of problems) console.log(`  [${p.kind}] ${p.page} ${p.url}\n      ${p.detail.split('\n')[0]}`);
}
process.exit(failed || problems.length ? 1 : 0);
