// Every signed-in page is as wide as the others and begins at the same height (user decisions):
// the outermost things on it start and end at the same places, the first line stands 48px from
// the top (with a Back link: right below it), a caption above the title, so all titles line up too.
// On phones titles are in the bar: only the sides count.
/** Every tab of a phone's menu is as wide as the others, and its word stays inside (user decision 2026-12-30). */
const TABS = () => [...document.querySelectorAll('.ch-tabs > a')].map((a) => { const word = a.querySelector('.ch-tabs-label'); return { word: word.textContent, tab: a.getBoundingClientRect().width, cut: word.scrollWidth > word.clientWidth, size: getComputedStyle(word).fontSize }; });

export default async function ({ as, go, step, expect }) {
    const mia = await as('influencer');
    const brand = await as('brand');
    const { width } = mia.viewportSize();

    // Only what can be seen: cards, photos, buttons and fields, and the words themselves, beside the sidebar.
    const edges = (page) => page.evaluate(() => {
        const start = Math.max(0, ...[...document.querySelectorAll('nav, aside')].map((n) => n.getBoundingClientRect()).filter((r) => r.left < 5 && r.height > innerHeight / 2).map((r) => r.right));
        let left = Infinity;
        let right = -Infinity;
        // A strip to swipe may run off the side: what lies in it says nothing.
        const swiped = (el) => { let strip = el.parentElement; while (strip && !/auto|scroll/.test(getComputedStyle(strip).overflowX)) strip = strip.parentElement; return !!strip && strip !== document.documentElement && strip !== document.body && strip.scrollWidth > strip.clientWidth + 1; };
        const take = (r) => {
            if (r.width < 8 || r.height < 8 || r.left < start || r.right > innerWidth - 4) return;
            left = Math.min(left, r.left);
            right = Math.max(right, r.right);
        };
        for (const el of document.querySelectorAll('.ch-page-in *')) {
            const s = getComputedStyle(el);
            // One pixel wide: words for screen readers only.
            if (s.visibility === 'hidden' || Number(s.opacity) === 0 || s.position === 'fixed' || el.offsetWidth === 1 || el.closest('[aria-hidden="true"], [class*="leaflet-"] *, .ch-top') || swiped(el)) continue;
            const painted = el.tagName === 'IMG' || el.classList.contains('leaflet-container') || (s.borderTopWidth !== '0px' && !/, 0\)$/.test(s.borderTopColor)) || ((s.backgroundColor !== 'rgba(0, 0, 0, 0)' || s.backgroundImage !== 'none') && s.borderRadius !== '0px');
            if (painted) take(el.getBoundingClientRect());
            for (const n of el.childNodes) {
                if (n.nodeType !== 3 || !n.textContent.trim()) continue;
                const range = document.createRange();
                range.selectNodeContents(n);
                take(range.getBoundingClientRect());
            }
        }
        // The first line: an eyebrow or the title, else the first words or picture of a profile.
        const first = [...document.querySelectorAll('.ch-page-in :is(p, h1, h2, img)')].filter((el) => {
            const r = el.getBoundingClientRect();
            return r.height > 8 && r.width > 8 && r.left < start + 420 && r.top >= 0 && !el.closest('.leaflet-container, [aria-hidden="true"], .ch-top-bar.sticky:not(.md\\:static)') && Number(getComputedStyle(el).opacity) > 0;
        }).map((el) => el.getBoundingClientRect().top);
        const back = [...document.querySelectorAll('.ch-top-bar button[aria-label]')].some((b) => b.getBoundingClientRect().left < start + 200 && b.offsetWidth > 0);
        // A profile's name stands beside its photo.
        const h1 = [...document.querySelectorAll('.ch-page-in h1')].find((el) => el.offsetWidth > 1 && !el.closest('header .relative'));
        return { left: Math.round(left), right: Math.round(right), top: Math.round(Math.min(...first)), title: h1 ? Math.round(h1.getBoundingClientRect().top) : null, back };
    });
    const pages = [
        [mia, ['/', '/discover', '/bookings', '/inbox', '/me/account', '/me/card', '/me/support', '/settings', '/settings/app', '/harbour-kitchen']],
        [brand, ['/', '/club', '/invitations', '/invitations/new', '/requests', '/inbox', '/scan', '/house/locations', '/settings', '/mia-travels']],
    ];
    const seen = [];
    for (const [page, paths] of pages) {
        for (const path of paths) {
            await go(page, path);
            await page.waitForTimeout(350);
            const e = await edges(page);
            seen.push({ path, ...e, width: e.right - e.left });
            step(`${path.padEnd(18)} ${e.left} to ${e.right}: ${e.right - e.left}${width < 768 ? '' : `, first line at ${e.top}, title at ${e.title ?? '-'}${e.back ? ' below Back' : ''}`}`);
        }
    }
    // A short list ends earlier and an empty page stands in the middle, but nothing starts elsewhere or runs further.
    const left = Math.min(...seen.map((s) => s.left));
    const right = Math.max(...seen.map((s) => s.right));
    const off = seen.filter((s) => (s.width > Math.min(400, width * 0.8) || s.path === '/discover') && Math.abs(s.left - left) > 2);
    expect(off.length === 0, `pages that do not start at ${left}: ${off.map((s) => `${s.path} (${s.left})`).join(', ')}`);
    // On phones Discover's niches run off the side, to be swiped.
    if (width < 768) {
        for (const page of [mia, brand]) {
            const tabs = await page.evaluate(TABS);
            expect(tabs.length === 5 && Math.max(...tabs.map((x) => x.tab)) - Math.min(...tabs.map((x) => x.tab)) < 1 && !tabs.some((x) => x.cut), `five tabs of one width, no word cut (${JSON.stringify(tabs)})`);
        }
        return;
    }
    const discover = seen.find((s) => s.path === '/discover');
    expect(Math.abs(discover.right - right) <= 2, `Discover ends at ${right} like the others, not at ${discover.right}`);
    // Tablets have Discover's map above its title. Back and a page's buttons begin on the logo's line (32px): a profile
    // begins beside them, below 1280 under them, and what follows Back stands below it.
    const begins = (p) => (['/harbour-kitchen', '/mia-travels'].includes(p) ? (width < 1280 ? 88 : 32) : 48);
    const low = seen.filter((s) => (s.back ? s.top < 88 || s.top > 96 : s.top !== begins(s.path)) && !(s.path === '/discover' && width < 1024));
    expect(low.length === 0, `pages that do not begin where they should: ${low.map((s) => `${s.path} (${s.top})`).join(', ')}`);
    const uneven = seen.filter((s) => s.title !== null && s.title - s.top !== 24 && !(s.path === '/discover' && width < 1024));
    expect(uneven.length === 0, `pages without a caption above the title: ${uneven.map((s) => `${s.path} (${s.top}, ${s.title})`).join(', ')}`);
}
