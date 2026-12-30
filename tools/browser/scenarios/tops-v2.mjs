// Titles, tabs and Back on scroll (user decisions 2026-12-30). A page of the menu: on
// phones its title gets smaller in the bar and grows back, the tabs a little too; from
// tablets up the title scrolls away and only the tabs stay. A page opened from another
// one: Back stays, a small title fades in beside it. The page below never jumps.
// Run at mobile, tablet and desktop.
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
            title: box([...document.querySelectorAll('.ch-top-line, .ch-top h1')].find((el) => el.getBoundingClientRect().width > 2)),
            bar: box(document.querySelector('.ch-top-bar')),
            tabs: box(document.querySelector('.ch-top-slider > *')),
            page: top.nextElementSibling.getBoundingClientRect().top + window.scrollY,
        };
    });

    for (const [page, path, what] of [[mia, '/bookings', 'bookings'], [brand, '/invitations', 'invitations'], [brand, '/requests', 'requests'], [brand, '/inbox', 'inbox']]) {
        step(phone ? `${what}: the title gets smaller and grows back, the tabs a little too, below it` : `${what}: the title scrolls away, the tabs stay`);
        await go(page, path);
        await page.locator('.ch-top-tabs').waitFor();
        await longer(page);
        const rest = await look(page);
        await to(page, 300);
        const down = await look(page);
        expect(rest.tabs.height < 36 && Math.abs(down.tabs.height - rest.tabs.height * 0.94) < 1, `the tabs get a little smaller (${rest.tabs.height} to ${down.tabs.height})`);
        if (phone) {
            expect(down.title.height < rest.title.height * 0.7, `the title gets smaller (${rest.title.height} to ${down.title.height})`);
            expect(down.title.top >= 0 && down.title.bottom <= down.bar.bottom + 1, 'the title stands in the bar');
            expect(down.tabs.top >= down.bar.bottom - 2 && down.tabs.top < down.bar.bottom + 14, `the tabs stand right below the bar (${down.tabs.top}, ${down.bar.bottom})`);
        } else {
            expect(!down.title || down.title.bottom < 0, 'the title has gone');
            expect(down.tabs.top >= 0 && down.tabs.top < 24, `the tabs stand at the top (${down.tabs.top})`);
        }
        expect(Math.abs(down.page - rest.page) < 0.6, `the list has not jumped (${rest.page} to ${down.page})`);
        await shot(page, `tops-${what}`);
        await to(page, 0);
        const back = await look(page);
        expect(['title', 'tabs'].every((k) => Math.abs(back[k].height - rest[k].height) < 0.6 && Math.abs(back[k].top - rest[k].top) < 0.6), 'at the top both have their size back');
    }

    step('a small tab still opens its list, from the start');
    await go(mia, '/bookings');
    await longer(mia);
    await to(mia, 300);
    await mia.getByRole('radio', { name: /^Past/ }).click();
    await mia.getByRole('heading', { name: 'Past bookings', level: 1 }).waitFor();
    await mia.waitForTimeout(250);
    expect(await mia.evaluate(() => window.scrollY) < 160, 'the other list starts at its top');

    step('a page opened from another one: Back stays, and a small title comes beside it');
    for (const [page, path] of [[mia, '/me/account'], [mia, '/settings/app'], [mia, '/me/card'], [mia, '/notifications'], [brand, '/house/team']]) {
        await go(page, path);
        await page.locator('.ch-top').waitFor();
        await page.waitForTimeout(400);
        await longer(page);
        const back = page.getByRole('button', { name: 'Back', exact: true }).first();
        const small = page.locator('.ch-top-row p');
        const shown = () => small.evaluate((el) => Number(getComputedStyle(el).opacity));
        const at = await back.boundingBox();
        const rest = await look(page);
        expect((await shown()) === 0, `${path}: no small title while the large one is there`);
        await to(page, 300);
        await page.waitForTimeout(300);
        const down = await look(page);
        const then = await back.boundingBox();
        expect(Math.abs(at.y - then.y - (phone ? 0 : 24)) < 1 && Math.abs(then.x - at.x) < 1, `${path}: Back stays (beside the menu it begins on the logo's line, 24px lower): ${at.y}, ${then.y}`);
        expect((await shown()) === 1, `${path}: the small title is there`);
        expect(Math.abs(down.page - rest.page) < 0.6, `${path}: the page has not jumped (${rest.page} to ${down.page})`);
        const word = await small.boundingBox();
        for (const button of await page.locator('.ch-top-bar button, .ch-top-bar a').filter({ visible: true }).all()) {
            const b = await button.boundingBox();
            // On phones Back's word has faded out: its arrow alone counts.
            const right = phone && (await button.getAttribute('aria-label')) === 'Back' ? b.x + 34 : b.x + b.width;
            expect(right <= word.x + 1 || word.x + word.width <= b.x + 1, `${path}: the title keeps clear of "${(await button.getAttribute('aria-label')) ?? (await button.innerText())}"`);
        }
        await shot(page, `tops-opened${path.replace(/\//g, '-')}`);
        await to(page, 0);
        await page.waitForTimeout(300);
        expect((await shown()) === 0, `${path}: at the top only the large one`);
    }

    step('the Club: nothing stays from tablets up; phones open it from Home, so its Back stays');
    await go(brand, '/club');
    await longer(brand);
    await to(brand, 300);
    const club = await look(brand);
    if (phone) {
        const back = await brand.getByRole('button', { name: 'Back', exact: true }).boundingBox();
        expect(back && back.y >= 0 && back.y < 60, 'a phone keeps Back in the bar');
    }
    else expect(!club.title || club.title.bottom < 0, 'the title has gone');
    await shot(brand, 'tops-club');

    step('both Homes and discover: the title scrolls away with the page (user decision 2026-12-25)');
    for (const [page, path] of [[mia, '/'], [brand, '/'], [mia, '/discover']]) {
        await page.setViewportSize({ width: size.width, height: 700 });
        await go(page, path);
        const heading = path === '/discover' ? page.locator('h1') : phone ? page.locator('header p.ch-head') : page.locator('header h1');
        await heading.first().waitFor();
        await page.waitForTimeout(300);
        await shot(page, `first-line-${path === '/discover' ? 'discover' : page === mia ? 'home' : 'brand'}`);
        const rest = await heading.first().boundingBox();
        await page.evaluate(() => {
            const list = [...document.querySelectorAll('div')].find((el) => getComputedStyle(el).overflowY === 'auto' && el.querySelector('h1'));
            (list?.lastElementChild ?? document.querySelector('#root').firstElementChild).style.paddingBottom = '1600px';
            (list ?? window).scrollTo(0, 900);
        });
        await page.waitForTimeout(300);
        const gone = await heading.first().boundingBox();
        expect(Math.abs(gone.height - rest.height) < 0.6, `${path}: it keeps its size (${rest.height} to ${gone.height})`);
        expect(gone.y + gone.height < 0, `${path}: it is out of sight (${gone.y})`);
        await shot(page, `first-line-${path === '/discover' ? 'discover' : page === mia ? 'home' : 'brand'}-scrolled`);
    }

    step('less motion: one size or the other, nothing in between');
    await mia.emulateMedia({ reducedMotion: 'reduce' });
    await go(mia, '/bookings');
    await longer(mia);
    await to(mia, 20);
    const p = await mia.locator('.ch-top').evaluate((el) => el.style.getPropertyValue('--ch-p'));
    expect(p === '0.000' || p === '1.000', `the title does not stand half-way (${p})`);
}
