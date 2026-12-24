// Fails if any public page scrolls sideways (wider than the screen). Read-only.
export default async function ({ as, go, step, expect }) {
    const page = await as('guest');
    for (const path of ['/', '/how-it-works', '/download', '/about', '/contact']) {
        step(path);
        await go(page, path);
        const [sw, cw] = await page.evaluate(() => [document.documentElement.scrollWidth, document.documentElement.clientWidth]);
        expect(sw <= cw, `${path} is ${sw}px wide on a ${cw}px screen`);
    }
}
