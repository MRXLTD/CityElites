// The text logo goes to / on every kind of page: site, signed-out screens and
// (tablet and up, where the shell shows it) the app. Read-only.
//   bin/browse run logo-home --width mobile|desktop
async function clickLogo(page) {
    // The wordmark's text is APP_NAME without spaces (the name comes from the page, never from here).
    const name = await page.evaluate(() => document.querySelector('meta[name="application-name"]').content.replace(/\s+/g, ''));
    await page.getByRole('link', { name, exact: true }).filter({ visible: true }).first().click();
    await page.waitForURL((url) => url.pathname === '/');
}

export default async function ({ as, go, step, expect }) {
    const guest = await as('guest');
    for (const path of ['/about', '/login', '/join']) {
        step(`guest ${path}`);
        await go(guest, path);
        await clickLogo(guest);
    }

    const creator = await as('influencer');
    if ((creator.viewportSize()?.width ?? 0) >= 768) {
        step('member /me');
        await go(creator, '/me');
        await clickLogo(creator);
    }
    const title = await guest.title();
    expect(title.length > 0 && !title.includes('%'), `page title is "${title}"`);
}
