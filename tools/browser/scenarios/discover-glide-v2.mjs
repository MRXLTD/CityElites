// Discover: another order or filter moves the cards to their new places, they
// never jump (2026-12-24), and the map stays where the member left it. The
// sandbox has two invitations, so the answer is multiplied on its way in.
const CARDS = '.grid > .group';
const made = [
    // title, days ago, photo, kilometres north of home (a third of them out of their niches)
    ['Harbour dinner', 1, 'hero-dining', 9],
    ['Terrace lunch', 6, 'band-terrace', 2],
    ['Late bar night', 3, 'hero-bar', 14],
    ['Morning shopping', 9, 'hero-shopping', 5],
    ['Bar tasting', 2, 'band-bar', 7],
    ['Resort weekend', 5, 'brand-resort', 11],
];

/** Days until its next date: an order of its own. */
const soon = (i) => [4, 9, 2, 7, 12, 3][i];

export default async function ({ as, shot, step, expect }) {
    const open = async () => {
        const page = await as('influencer');
        await page.route(/\/api\/v1\/invitations\?/, async (route) => {
            const answer = await route.fetch();
            const body = await answer.json();
            const [one] = body.data;
            body.data = made.map(([title, days, photo, km], i) => ({
                ...one,
                id: 900 + i,
                code: `EABC${'DEFGHJ'[i]}`,
                title,
                images: [`/gfx/images/site/${photo}.webp`],
                cover_url: `/gfx/images/site/${photo}.webp`,
                created_at: new Date(Date.now() - days * 86400000).toISOString(),
                slots: [{ ...one.slots[0], remaining: 2, starts_at: new Date(Date.now() + soon(i) * 86400000).toISOString() }],
                my_collaboration: null,
                locations: [{ ...one.locations[0], lat: 38.7223 + km / 111, lng: -9.1393 }],
                eligibility: { ...one.eligibility, eligible: i % 3 !== 2 },
            }));
            await route.fulfill({ response: answer, json: body });
        });
        await page.goto('/discover');
        await page.getByRole('button', { name: 'All', exact: true }).click();
        await page.locator(CARDS).nth(made.length - 1).waitFor();
        await page.waitForTimeout(700);
        return page;
    };
    const mia = await open();
    const titles = () => mia.locator(CARDS).evaluateAll((all, known) => all.map((c) => known.find((k) => c.textContent.includes(k))), made.map(([title]) => title));
    const map = () => mia.locator('.leaflet-map-pane').first().getAttribute('style');
    /** Where every card is seen on each frame after a tap, until all have arrived. */
    const watch = async (radio) => {
        const seen = mia.evaluate(([which, known]) => new Promise((done) => {
            const frames = [];
            const until = performance.now() + 700;
            const look = () => {
                frames.push(Object.fromEntries([...document.querySelectorAll(which)].map((c) => {
                    const r = c.getBoundingClientRect();
                    return [known.find((k) => c.textContent.includes(k)), [Math.round(r.x), Math.round(r.y)]];
                })));
                if (performance.now() < until) requestAnimationFrame(look);
                else done(frames);
            };
            look();
        }), [CARDS, made.map(([title]) => title)]);
        if (['For you', 'All'].includes(radio)) await mia.getByRole('button', { name: radio, exact: true }).click();
        else await mia.getByLabel('Sort by').selectOption({ label: radio });
        return seen;
    };
    const by = (key) => [...made].sort((a, b) => a[key] - b[key]).map(([title]) => title).join();

    const orders = { Soonest: made.map(([title], i) => [soon(i), title]).sort((a, b) => a[0] - b[0]).map(([, title]) => title).join(), Newest: by(1), Oldest: [...made].sort((a, b) => b[1] - a[1]).map(([title]) => title).join(), 'Near you': by(3) };
    for (const [order, wanted] of Object.entries(orders)) {
        step(`${order}: the cards glide into the new order`);
        const [before, place] = [await titles(), await map()];
        const frames = await watch(order);
        const after = await titles();
        expect(after.join() === wanted, `the order is ${after.join(', ')}`);
        for (const name of after.filter((n, i) => n !== before[i])) {
            const stops = new Set(frames.map((f) => String(f[name])));
            expect(stops.size > 4, `"${name}" is seen on its way (${stops.size} places)`);
        }
        expect((await map()) === place, 'the map stays put');
    }
    await shot(mia, 'glide-1-sorted');

    step('Grid and list: two round buttons, the list first; the cards change size on their way');
    const [gridButton, listButton] = ['Grid', 'List'].map((name) => mia.getByRole('radio', { name, exact: true }));
    expect((await listButton.getAttribute('data-state')) === 'on', 'large cards are the default');
    const roundOnes = await Promise.all([gridButton, listButton].map((b) => b.evaluate((e) => ({ w: e.offsetWidth, h: e.offsetHeight, words: e.textContent.trim() }))));
    expect(roundOnes.every((b) => b.w === b.h && b.words === ''), `round, with only an icon (${JSON.stringify(roundOnes)})`);
    const sizes = (button) => {
        const seen = mia.evaluate((which) => new Promise((done) => {
            const frames = [];
            const until = performance.now() + 900;
            const look = () => {
                const list = document.querySelector(which).parentElement;
                const [one, two] = [...document.querySelectorAll(which)].map((c) => c.getBoundingClientRect());
                frames.push({ w: Math.round(one.width), h: Math.round(one.height), beside: Math.abs(one.top - two.top) < 2, list: list.offsetHeight });
                if (performance.now() < until) requestAnimationFrame(look);
                else done(frames);
            };
            look();
        }), CARDS);
        return button.click().then(() => seen);
    };
    for (const [button, name] of [[gridButton, 'grid'], [listButton, 'list']]) {
        const kept = mia.waitForResponse((r) => r.url().includes('/me/preferences'));
        const way = await sizes(button);
        const [first, last] = [way[0], way.at(-1)];
        expect(new Set(way.map((f) => f.w)).size > 4, `${name}: a card is seen at sizes between ${first.w} and ${last.w} (${new Set(way.map((f) => f.w)).size})`);
        // A pixel of rounding aside.
        const after = way.map((f) => f.list).filter((h) => Math.abs(h - first.list) > 3);
        expect(Math.max(...after) - Math.min(...after) <= 3, `${name}: the list takes its new height at once (${[...new Set(way.map((f) => f.list))]})`);
        expect(last.w > last.h * 1.5 && (name === 'grid' ? last.w < first.w && last.beside : last.w > first.w), `${name}: ${JSON.stringify(last)}`);
        expect((await kept).ok(), 'the account keeps it');
        await shot(mia, `glide-3-${name}`);
    }

    step('For you: those that stay close up, the others leave; All: they fade back in');
    await watch('For you');
    expect((await titles()).length === 4, 'four are for them');
    const frames = await watch('All');
    const back = made[2][0];
    expect(frames.some((f) => f[back]), `"${back}" is back`);
    expect((await titles()).join() === orders['Near you'], 'in the same order as before');

    // What stands above the cards said more or less in another order, and moved them all.
    await mia.unrouteAll({ behavior: 'wait' });
    let home = true;
    await mia.route(/\/api\/v1\/session$/, async (route) => {
        const answer = await route.fetch();
        const { user } = await answer.json();
        await route.fulfill({ response: answer, json: { user: home ? user : { ...user, home: null } } });
    });
    for (const [where, said] of [['at the device\u2019s place', 'Showing invitations near you'], ['at the saved city', /Showing invitations near (?!you)/], ['without any place', 'Showing the newest invitations']]) {
        step(`sorting ${where}: the page above the cards stays as it is`);
        if (where.includes('device')) {
            await mia.context().grantPermissions(['geolocation']);
            await mia.context().setGeolocation({ latitude: 38.72, longitude: -9.14 });
        } else await mia.context().clearPermissions();
        home = !where.startsWith('without');
        await mia.goto('/discover');
        await mia.getByText(said).first().waitFor({ timeout: 10000 });
        await mia.waitForTimeout(500);
        const near = mia.getByLabel('Sort by');
        const top = async () => Math.round((await near.boundingBox()).y);
        const start = await top();
        for (const order of ['Newest', 'Soonest', 'Oldest', 'Near you']) {
            await near.selectOption({ label: order });
            await mia.waitForTimeout(150);
            expect((await top()) === start, `${order} leaves it at ${start} (${await top()})`);
        }
        await shot(mia, `glide-2-${where.replace(/\W+/g, '-')}`);
    }

    step('members who asked for less motion see no glide');
    const calm = await open();
    await calm.emulateMedia({ reducedMotion: 'reduce' });
    await calm.getByLabel('Sort by').selectOption({ label: 'Newest' });
    const running = await calm.evaluate((which) => [...document.querySelectorAll(which)].flatMap((c) => c.getAnimations()).filter((a) => a.playState === 'running' && !(a instanceof CSSTransition)).length, CARDS);
    expect(running === 0, 'no card is animated');
}
