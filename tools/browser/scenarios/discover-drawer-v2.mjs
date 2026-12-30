// Opening and closing an invitation over Discover must not move the page:
// the list and the map stay mounted, the scroll position and layout hold.
export default async function ({ as, go, step, expect, shot }) {
    const page = await as('influencer');
    await go(page, '/');
    await page.locator('a[href="/discover"]:visible').first().click();
    const card = page.locator('button').filter({ hasText: 'Tasting menu for two' }).last();
    await card.waitFor();
    await page.waitForTimeout(1200);
    await page.evaluate(() => {
        window.scrollTo(0, 220);
        const list = [...document.querySelectorAll('div')].find((d) => d.scrollHeight > d.clientHeight + 40 && getComputedStyle(d).overflowY === 'auto');
        if (list) list.scrollTop = 60;
    });
    // The card is on screen before the test looks: a tap must not have to scroll to it.
    await card.scrollIntoViewIfNeeded();
    await page.waitForTimeout(400);

    const watch = async (act, name) => {
        // Tag live nodes, then sample the heading's position on every frame while acting.
        await page.evaluate(() => {
            const h = document.querySelector('h1');
            const m = document.querySelector('.leaflet-container');
            window.__nodes = [h, m];
            window.__ys = [];
            window.__on = true;
            const tick = () => {
                const now = document.querySelector('h1');
                const r = now?.getBoundingClientRect();
                window.__ys.push(r ? [Math.round(r.x), Math.round(r.y), Math.round(r.width)].join() : 'gone');
                if (window.__on) requestAnimationFrame(tick);
            };
            tick();
        });
        await act();
        await page.waitForTimeout(900);
        const r = await page.evaluate(() => {
            window.__on = false;
            return { seen: [...new Set(window.__ys)], same: window.__nodes[0]?.isConnected && window.__nodes[1]?.isConnected, y: window.scrollY };
        });
        expect(r.same, `${name}: the page under the drawer was not rebuilt`);
        expect(r.seen.length === 1, `${name}: nothing moved (${r.seen.join(' | ')})`);
    };

    step('open');
    await watch(() => card.click(), 'open');
    await page.getByRole('dialog').waitFor();
    await shot(page, 'discover-drawer');
    step('close');
    await watch(() => page.getByRole('dialog').getByRole('button', { name: 'Close' }).click(), 'close');
    expect((await page.getByRole('dialog').count()) === 0, 'closed');
    expect(page.url().endsWith('/discover'), 'back on Discover');
    step('open again');
    await watch(() => card.click(), 'second open');
}
