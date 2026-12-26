// The finishes in Card settings never slide over each other, at any width, whichever is picked.
export default async function ({ as, step, expect, shot }) {
    const leo = await as('influencer2');
    await leo.goto('/me/card');
    for (const name of ['Platinum', 'Sapphire', 'Electric']) {
        step(`${name} picked`);
        await leo.setViewportSize({ width: 1440, height: 900 });
        await leo.getByRole('radio', { name, exact: true }).click();
        for (const width of [320, 390, 640, 767, 768, 900, 1023, 1024, 1245, 1440]) {
            await leo.setViewportSize({ width, height: 900 });
            await leo.waitForTimeout(250);
            const wrong = await leo.evaluate(() => {
                const tiles = [...document.querySelectorAll('.ch-finishes [role=radio]')].map((e) => [e.getAttribute('aria-label'), e.getBoundingClientRect()]);
                const bad = tiles.slice(1).filter(([, r], i) => r.left < tiles[i][1].right + 6).map(([n]) => `${n} lies on the one before`);
                const gaps = new Set(tiles.map(([, r]) => Math.round(r.width)));
                if (gaps.size > 1) bad.push(`widths ${[...gaps]}`);
                if (document.documentElement.scrollWidth > innerWidth) bad.push('the page is wider than the window');
                return tiles.length === 10 ? bad : [`${tiles.length} finishes`];
            });
            expect(wrong.length === 0, `${width}: ${wrong.join(', ')}`);
            if (name === 'Platinum' && [390, 1023, 1024].includes(width)) await shot(leo, `finishes-${width}`);
        }
    }
}
