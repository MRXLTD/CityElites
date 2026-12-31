/*
 * Which text stands where: with WORDS=<folder> every picture a scenario or a
 * sweep takes is taken once more for the admin's Texts, screen by screen, with
 * the boxes of all texts on it. `php artisan words:places <folder>` finds out
 * which of our texts they are.
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { join } from 'node:path';

/** In the page: every text one can see, and what is read aloud, with its box. */
function look() {
    const w = innerWidth, h = innerHeight, found = [];
    const clean = (s) => s.replace(/\s+/g, ' ').trim();
    const add = (text, r, how, el) => {
        text = clean(text);
        if (!text || r.width < 2 || r.height < 2 || r.bottom <= 0 || r.right <= 0 || r.top >= h || r.left >= w) return;
        // Behind a drawer or another card nobody sees it.
        const x = Math.min(w - 1, Math.max(0, (Math.max(r.left, 0) + Math.min(r.right, w)) / 2)), y = Math.min(h - 1, Math.max(0, (Math.max(r.top, 0) + Math.min(r.bottom, h)) / 2));
        const top = document.elementsFromPoint(x, y).find((e) => getComputedStyle(e).pointerEvents !== 'none');
        const over = top && !(el.contains(top) || top.contains(el));
        if (over && !(getComputedStyle(el).pointerEvents === 'none' || el.closest('[style*="pointer-events"], .pointer-events-none'))) return;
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
    for (const el of parents) if (el.childNodes.length > 1 && el.textContent.length < 600 && shown(el)) add(el.textContent, el.getBoundingClientRect(), 'seen', el);
    for (const el of document.querySelectorAll('[aria-label], [placeholder], [alt], [title]')) {
        if (!shown(el)) continue;
        for (const [name, how] of [['placeholder', 'seen'], ['aria-label', 'spoken'], ['alt', 'spoken'], ['title', 'spoken']]) if (el.getAttribute(name)) add(el.getAttribute(name), el.getBoundingClientRect(), how, el);
    }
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
    writeFileSync(join(folder, `${key}.json`), JSON.stringify({ ...found, side, path: new URL(page.url()).pathname, name, picture: `${key}.jpg` }));
    return join(folder, `${key}.jpg`);
};
const shoot = (page) => page.screenshot({ type: 'jpeg', quality: 82, animations: 'disabled' });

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
            const picture = await shoot(page);
            const after = await page.evaluate(look);
            // It moved meanwhile: the boxes would be wrong. Next time.
            if (JSON.stringify(before.words) !== JSON.stringify(after.words)) continue;
            const file = keep(folder, page, before, 'watched', await sideOf(page));
            if (file) writeFileSync(file, picture);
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
        const found = await page.evaluate(look).catch(() => null);
        if (!found) return;
        const file = keep(folder, page, found, name, who);
        if (file) writeFileSync(file, await shoot(page));
    }
    if (stops.length > 1) await page.evaluate((to) => { scrollTo({ top: to, behavior: 'instant' }); }, at.y).catch(() => {});
}
