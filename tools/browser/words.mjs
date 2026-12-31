/*
 * Which text stands where: with WORDS=<folder> every picture a scenario or a
 * sweep takes is taken once more for the admin's Texts, screen by screen, with
 * the boxes of all texts on it. `php artisan words:places <folder>` finds out
 * which of our texts they are.
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { createRequire } from 'node:module';
import { join } from 'node:path';

const { PNG } = createRequire(import.meta.url)('playwright-core/lib/utilsBundle');

/** In the page: every text one can see, and what is read aloud, with its box. */
function look() {
    const w = innerWidth, h = innerHeight, found = [];
    const clean = (s) => s.replace(/\s+/g, ' ').trim();
    // What lets taps through (the menu, a fade) hides and is hidden like anything else.
    const all = new CSSStyleSheet();
    all.replaceSync('*{pointer-events:auto!important}');
    document.adoptedStyleSheets = [...document.adoptedStyleSheets, all];
    const covers = (e) => {
        const s = getComputedStyle(e), alpha = s.backgroundColor.startsWith('rgb(') ? 1 : Number(s.backgroundColor.match(/[\/,]\s*([\d.]+)\)$/)?.[1] ?? (/^(rgba|transparent)/.test(s.backgroundColor) ? 0 : 1));
        return alpha * Number(s.opacity) > 0.5 || /blur/.test(s.backdropFilter + s.webkitBackdropFilter) || ['IMG', 'VIDEO', 'CANVAS', 'IFRAME'].includes(e.tagName);
    };
    // In front at this point: nothing solid over it, and not behind an open drawer.
    const front = (el, x, y) => {
        const stack = document.elementsFromPoint(x, y), own = stack.findIndex((e) => e === el || el.contains(e));
        return own >= 0 && !stack.slice(0, own).some((e) => !e.contains(el) && covers(e));
    };
    const add = (text, r, how, el) => {
        text = clean(text);
        if (!text || r.width < 2 || r.height < 2 || r.bottom <= 0 || r.right <= 0 || r.top >= h || r.left >= w) return;
        // Most of it is on the screen, and nothing lies over its middle or its sides.
        const left = Math.max(r.left, 0), right = Math.min(r.right, w), top = Math.max(r.top, 0), bottom = Math.min(r.bottom, h);
        if ((right - left) * (bottom - top) < 0.7 * r.width * r.height) return;
        const spots = [[0.5, 0.5], [0.2, 0.5], [0.8, 0.5], [0.5, 0.15], [0.5, 0.85]];
        if (spots.filter(([across, down]) => front(el, Math.min(w - 1, left + (right - left) * across), Math.min(h - 1, top + (bottom - top) * down))).length < 4) return;
        found.push({ text, how, box: [r.left, r.top, r.width, r.height].map((n) => Math.round(n)) });
    };
    const shown = (el) => el.checkVisibility({ opacityProperty: true, visibilityProperty: true });
    const texts = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    const parents = new Set();
    for (let n = texts.nextNode(); n; n = texts.nextNode()) {
        const el = n.parentElement;
        if (!clean(n.data) || !el || ['SCRIPT', 'STYLE', 'NOSCRIPT'].includes(el.tagName) || !shown(el)) continue;
        const range = document.createRange();
        range.selectNodeContents(n);
        add(n.data, range.getBoundingClientRect(), 'seen', el);
        parents.add(el);
        // A sentence with a bold word or a link in its middle.
        if (el.parentElement) parents.add(el.parentElement);
    }
    // One sentence, not a block of several.
    const flows = (el) => /block|inline/.test(getComputedStyle(el).display) && [...el.children].every((c) => /^inline$|contents/.test(getComputedStyle(c).display));
    for (const el of parents) if (el.childNodes.length > 1 && flows(el) && el.textContent.length < 600 && shown(el)) add(el.textContent, el.getBoundingClientRect(), 'seen', el);
    for (const el of document.querySelectorAll('[aria-label], [placeholder], [alt], [title]')) {
        if (!shown(el)) continue;
        for (const [name, how] of [['placeholder', 'seen'], ['aria-label', 'spoken'], ['alt', 'spoken'], ['title', 'spoken']]) if (el.getAttribute(name)) add(el.getAttribute(name), el.getBoundingClientRect(), how, el);
    }
    document.adoptedStyleSheets = document.adoptedStyleSheets.filter((s) => s !== all);
    const heading = [...document.querySelectorAll('[role=dialog] h2, [role=dialog] h1')].filter(shown).pop() ?? [...document.querySelectorAll('h1')].find(shown) ?? document.querySelector('h1');
    return { width: w, height: h, title: clean(heading?.textContent ?? ''), drawer: !!heading?.closest('[role=dialog]'), words: found };
}

const seen = new Set();
const known = new Set();

const sideOf = (page) => page.request.get('/api/v1/session', { headers: { Accept: 'application/json', Referer: page.url() } }).then(async (r) => (await r.json()).user?.account_type ?? 'guest', () => 'guest');
const keep = (folder, page, found, name, side) => {
    const key = createHash('sha1').update(found.width + page.url() + JSON.stringify(found.words)).digest('hex').slice(0, 16);
    if (seen.has(key)) return null;
    seen.add(key);
    for (const { text } of found.words) known.add(text);
    writeFileSync(join(folder, `${key}.json`), JSON.stringify({ ...found, side, path: new URL(page.url()).pathname, name, picture: `${key}.png` }));
    return join(folder, `${key}.png`);
};
const bare = (page, on) => page.evaluate((hide) => {
    document.adoptedStyleSheets = document.adoptedStyleSheets.filter((s) => s !== window.__bare);
    if (!hide) return;
    window.__bare = new CSSStyleSheet();
    window.__bare.replaceSync('*,*::before,*::after,*::placeholder{color:transparent!important;-webkit-text-fill-color:transparent!important;text-shadow:none!important;transition:none!important}');
    document.adoptedStyleSheets = [...document.adoptedStyleSheets, window.__bare];
}, on);
/** Whether the picture changes there when all words are taken away: only then they can be read on it. */
const drawn = (a, b, [x, y, w, h]) => {
    let n = 0;
    for (let j = Math.max(0, y); j < Math.min(a.height, y + h); j++) for (let i = Math.max(0, x); i < Math.min(a.width, x + w); i++) {
        const p = (j * a.width + i) * 4;
        if (Math.abs(a.data[p] - b.data[p]) + Math.abs(a.data[p + 1] - b.data[p + 1]) + Math.abs(a.data[p + 2] - b.data[p + 2]) > 60 && ++n > 5) return true;
    }
    return false;
};
/** The page as it stands, with the words that are really on the picture; null when it moved meanwhile. */
const take = async (page) => {
    const png = { type: 'png', scale: 'css', animations: 'disabled' };
    const found = await page.evaluate(look);
    // The picture that is kept is the one the words are looked for on.
    const picture = await page.screenshot({ ...png, scale: 'device' });
    const full = PNG.sync.read(await page.screenshot(png));
    let without;
    try {
        await bare(page, true);
        without = PNG.sync.read(await page.screenshot(png));
    } finally {
        await bare(page, false).catch(() => {});
    }
    const again = await page.evaluate(look);
    if (JSON.stringify(found.words) !== JSON.stringify(again.words)) return null;
    return { picture, found: { ...found, words: found.words.filter((one) => one.how !== 'seen' || drawn(full, without, one.box)) } };
};
/** One at a time on a page: while one looks the words are gone for a moment. */
const turns = new WeakMap();
const alone = (page, work) => {
    const next = (turns.get(page) ?? Promise.resolve()).then(work, work);
    turns.set(page, next.catch(() => {}));
    return next;
};

/** Beside a scenario: whatever says something new for a moment (a notice, a drawer, what is wrong in a field) is taken too. */
export async function watchWords(page) {
    const folder = process.env.WORDS;
    if (!folder) return;
    mkdirSync(folder, { recursive: true });
    while (!page.isClosed()) {
        await new Promise((r) => setTimeout(r, 350));
        try {
            if (!/^http/.test(page.url()) || new URL(page.url()).pathname.startsWith('/admin') || !(await page.evaluate(() => !!document.getElementById('root')?.childElementCount && !document.querySelector('[data-skeleton]')))) continue;
            const before = await page.evaluate(look);
            if (!before.words.some(({ text }) => /\p{L}{3}/u.test(text) && !known.has(text))) continue;
            const got = await alone(page, () => take(page));
            // It moved meanwhile: the boxes would be wrong. Next time.
            if (!got) continue;
            for (const { text } of before.words) known.add(text);
            const file = keep(folder, page, got.found, 'watched', await sideOf(page));
            if (file) writeFileSync(file, got.picture);
        } catch { /* It went to another page just now. */ }
    }
}

export async function wordsOn(page, name) {
    const folder = process.env.WORDS;
    if (!folder || page.isClosed() || new URL(page.url()).pathname.startsWith('/admin')) return;
    mkdirSync(folder, { recursive: true });
    const who = await sideOf(page);
    const at = await page.evaluate(() => ({ y: scrollY, end: document.documentElement.scrollHeight - innerHeight, by: innerHeight })).catch(() => null);
    if (!at) return;
    const stops = [at.y];
    for (let y = 0; y < at.end + at.by * 0.75 && stops.length < 9; y += Math.round(at.by * 0.75)) if (Math.abs(Math.min(y, at.end) - at.y) > 40) stops.push(Math.min(y, at.end));
    for (const y of at.end > 40 ? stops : [at.y]) {
        if (y !== at.y) {
            await page.evaluate((to) => { scrollTo({ top: to, behavior: 'instant' }); }, y);
            await page.waitForTimeout(250);
        }
        let got = null;
        for (let n = 0; n < 4 && !got; n++) {
            if (n > 0) await page.waitForTimeout(400);
            got = await alone(page, () => take(page)).catch(() => null);
        }
        if (!got) continue;
        const file = keep(folder, page, got.found, name, who);
        if (file) writeFileSync(file, got.picture);
    }
    if (stops.length > 1) await page.evaluate((to) => { scrollTo({ top: to, behavior: 'instant' }); }, at.y).catch(() => {});
}
