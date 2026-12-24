// Titles and tabs on scroll (user decisions 2026-12-24): a title gets smaller as
// the page scrolls, the tabs stay below it and get smaller too, both grow back at
// the top, and the page below never jumps. Run at mobile, tablet and desktop.
export default async function ({ as, go, shot, step, expect }) {
    const mia = await as('influencer');
    const brand = await as('brand');
    const size = mia.viewportSize();
    const phone = size.width < 768;
    // Lists in the sandbox are short: a low screen makes them scroll.
    for (const page of [mia, brand]) await page.setViewportSize({ width: size.width, height: 460 });

    const longer = (page) => page.evaluate(() => { document.querySelector('.ch-top').parentElement.style.minHeight = '1400px'; });
    const to = async (page, y) => { await page.evaluate((top) => window.scrollTo(0, top), y); await page.waitForTimeout(250); };
    const look = (page) => page.evaluate(() => {
        const box = (el) => { const r = el?.getBoundingClientRect(); return r && r.width > 2 ? { top: r.top, left: r.left, right: r.right, bottom: r.bottom, height: r.height } : null; };
        const top = document.querySelector('.ch-top');
        return {
            title: box([...document.querySelectorAll('.ch-top-line, .ch-top-word')].find((el) => el.getBoundingClientRect().width > 2)),
            bar: box(document.querySelector('.ch-top-bar')),
            tabs: box(document.querySelector('.ch-top-tabs > *')),
            page: top.nextElementSibling.getBoundingClientRect().top + window.scrollY,
        };
    });

    for (const [page, path, what] of [[mia, '/inbox', 'inbox'], [mia, '/bookings', 'bookings'], [brand, '/invitations', 'invitations'], [brand, '/requests', 'requests']]) {
        step(`${what}: the tabs stay below the title, both get smaller, and grow back`);
        await go(page, path);
        await page.locator('.ch-top-tabs').waitFor();
        await longer(page);
        const rest = await look(page);
        await to(page, 300);
        const down = await look(page);
        expect(down.title.height < rest.title.height * 0.7, `the title gets smaller (${rest.title.height} to ${down.title.height})`);
        expect(down.title.top >= 0 && down.title.bottom <= down.bar.bottom + 1, 'the title stands in the bar');
        expect(down.tabs.height < rest.tabs.height - 4, `the tabs get smaller (${rest.tabs.height} to ${down.tabs.height})`);
        expect(Math.abs(down.tabs.top - down.bar.bottom) < 2, `the tabs stand right below the bar (${down.tabs.top}, ${down.bar.bottom})`);
        expect(Math.abs(down.page - rest.page) < 0.6, `the list has not jumped (${rest.page} to ${down.page})`);
        await shot(page, `tops-${what}`);
        await to(page, 0);
        const back = await look(page);
        expect(['title', 'tabs'].every((k) => Math.abs(back[k].height - rest[k].height) < 0.6 && Math.abs(back[k].top - rest[k].top) < 0.6), 'at the top both have their size back');
    }

    step('a small tab still opens its list, from the start');
    await go(mia, '/inbox');
    await longer(mia);
    await to(mia, 300);
    await mia.getByRole('radio', { name: 'Updates' }).click();
    await mia.getByRole('heading', { name: 'Updates', level: 1 }).waitFor();
    await mia.waitForTimeout(250);
    expect(await mia.evaluate(() => window.scrollY) < 100, 'the other list starts at its top');

    step('pages without tabs: the title gets smaller too, clear of the buttons beside it');
    for (const [page, path] of [[mia, '/'], [brand, '/'], [brand, '/club'], [mia, '/me/account'], [mia, '/settings/app'], [mia, '/me/support'], [mia, '/me/card']]) {
        await go(page, path);
        await page.locator('.ch-top').waitFor();
        await page.waitForTimeout(400);
        await longer(page);
        const rest = await look(page);
        await to(page, 300);
        const down = await look(page);
        expect(down.title.height < rest.title.height * 0.7, `${path}: the title gets smaller (${rest.title.height} to ${down.title.height})`);
        expect(down.title.top >= 0 && down.title.bottom <= down.bar.bottom + 1, `${path}: it stands in the bar`);
        expect(Math.abs(down.page - rest.page) < 0.6, `${path}: the page has not jumped (${rest.page} to ${down.page})`);
        for (const button of await page.locator('.ch-top-bar button, .ch-top-bar a').filter({ visible: true }).all()) {
            const b = await button.boundingBox();
            expect(b.x + b.width <= down.title.left + 1 || down.title.right <= b.x + 1, `${path}: the title keeps clear of "${(await button.getAttribute('aria-label')) ?? (await button.innerText())}"`);
        }
        await to(page, 0);
        expect(Math.abs((await look(page)).title.height - rest.title.height) < 0.6, `${path}: it grows back at the top`);
    }

    step('discover: the title lands at the top of the list');
    await go(mia, '/discover');
    await mia.setViewportSize({ width: size.width, height: phone ? 460 : 700 });
    await mia.getByRole('heading', { name: 'Discover', level: 1 }).waitFor();
    const word = mia.locator('.ch-top-list .ch-top-word');
    const large = (await word.boundingBox()).height;
    await mia.evaluate(() => {
        const list = [...document.querySelectorAll('div')].find((el) => getComputedStyle(el).overflowY === 'auto' && el.querySelector('.ch-top-list'));
        const cards = document.querySelector('.ch-top-list').parentElement;
        cards.lastElementChild.style.paddingBottom = '1200px';
        (list ?? window).scrollTo(0, 900);
    });
    await mia.waitForTimeout(300);
    const small = await word.boundingBox();
    expect(small.height < large * 0.7 && small.y >= 0 && small.y < 40, `it is small and at the top (${large} to ${small.height} at ${small.y})`);
    await shot(mia, 'tops-discover');

    step('less motion: one size or the other, nothing in between');
    await mia.emulateMedia({ reducedMotion: 'reduce' });
    await go(mia, '/inbox');
    await longer(mia);
    await to(mia, 20);
    const p = await mia.locator('.ch-top').evaluate((el) => el.style.getPropertyValue('--ch-p'));
    expect(p === '0.000' || p === '1.000', `the title does not stand half-way (${p})`);
}
