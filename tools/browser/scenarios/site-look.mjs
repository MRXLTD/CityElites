// Looks at the public pages: scrolls each one through (so every block has
// revealed itself), then captures it whole. Read-only.
export default async function ({ as, go, shot, step }) {
    const page = await as('guest');
    for (const [path, name] of [['/', 'home'], ['/how-it-works', 'how'], ['/download', 'download'], ['/about', 'about'], ['/contact', 'contact']]) {
        step(path);
        await go(page, path);
        await page.evaluate(async () => {
            for (let y = 0; y < document.body.scrollHeight; y += 400) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 120)); }
            window.scrollTo(0, 0);
        });
        await page.waitForTimeout(1200);
        await shot(page, `look-${name}`, { full: true });
    }
}
