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
                my_collaboration: null,
                locations: [{ ...one.locations[0], lat: 38.7223 + km / 111, lng: -9.1393 }],
                eligibility: { ...one.eligibility, eligible: i % 3 !== 2 },
            }));
            await route.fulfill({ response: answer, json: body });
        });
        await page.goto('/discover');
        await page.getByRole('radio', { name: 'All', exact: true }).click();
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
        await mia.getByRole('radio', { name: radio, exact: true }).click();
        return seen;
    };
    const by = (key) => [...made].sort((a, b) => a[key] - b[key]).map(([title]) => title).join();

    const orders = { Latest: by(1), Earliest: [...made].sort((a, b) => b[1] - a[1]).map(([title]) => title).join(), 'Near you': by(3) };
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

    step('For you: those that stay close up, the others leave; All: they fade back in');
    await watch('For you');
    expect((await titles()).length === 4, 'four are for them');
    const frames = await watch('All');
    const back = made[2][0];
    expect(frames.some((f) => f[back]), `"${back}" is back`);
    expect((await titles()).join() === orders['Near you'], 'in the same order as before');

    step('members who asked for less motion see no glide');
    const calm = await open();
    await calm.emulateMedia({ reducedMotion: 'reduce' });
    await calm.getByRole('radio', { name: 'Latest' }).click();
    const running = await calm.evaluate((which) => [...document.querySelectorAll(which)].flatMap((c) => c.getAnimations()).filter((a) => a.playState === 'running' && !(a instanceof CSSTransition)).length, CARDS);
    expect(running === 0, 'no card is animated');
}
