// The web app as installed on a phone with a notch (run with --width mobile):
// what scrolls stays clear of the clock, the bars blur, and the small title in
// a bar never touches the buttons beside it.
export default async function ({ as, go, shot, step, expect }) {
    const NOTCH = 59;
    const open = async (role) => {
        const page = await as(role);
        const cdp = await page.context().newCDPSession(page);
        await cdp.send('Emulation.setSafeAreaInsetsOverride', { insets: { top: NOTCH, topMax: NOTCH, bottom: 34, bottomMax: 34 } });
        return page;
    };
    const scroll = async (page, y) => { await page.evaluate((to) => window.scrollTo(0, to), y); await page.waitForTimeout(500); };

    const creator = await open('influencer');
    step('discover: map buttons below the clock, the list never runs through it');
    await go(creator, '/discover');
    const zoom = await creator.locator('.leaflet-control-zoom').boundingBox();
    expect(zoom.y >= NOTCH, `the map's buttons start below the clock (${zoom.y})`);
    const strip = creator.locator('.sticky > .pt-safe').first();
    expect(await strip.evaluate((el) => el.offsetHeight) === NOTCH, 'the strip is as tall as the clock');
    const sheet = strip.locator('.ch-header-glass > i').first();
    expect(await sheet.evaluate((el) => getComputedStyle(el).opacity) === '0', 'no strip over the map');
    await scroll(creator, 430);
    expect(await sheet.evaluate((el) => getComputedStyle(el).opacity === '1' && el.getBoundingClientRect().top === 0), 'the list fades out behind the clock');
    await shot(creator, 'installed-1-discover');

    step('two fingers zoom the map, never the page');
    const fingers = await creator.context().newCDPSession(creator);
    const scale = () => creator.evaluate(() => window.visualViewport.scale);
    await fingers.send('Input.synthesizePinchGesture', { x: 195, y: 420, scaleFactor: 2, gestureSourceType: 'touch' });
    expect((await scale()) === 1, `the page keeps its size (${await scale()})`);
    await scroll(creator, 0);
    const tiles = () => creator.locator('.leaflet-tile').evaluateAll((all) => Math.max(...all.map((t) => Number(t.src.match(/\/(\d+)\/\d+\/\d+/)?.[1] ?? 0))));
    const before = await tiles();
    await fingers.send('Input.synthesizePinchGesture', { x: 190, y: 200, scaleFactor: 3, gestureSourceType: 'touch' });
    await creator.waitForTimeout(900);
    expect((await scale()) === 1 && (await tiles()) > before, `the map comes closer (${before} to ${await tiles()}), the page doesn't (${await scale()})`);
    await scroll(creator, 430);

    step('the page animation lets go: one that stays applied costs the bars their blur');
    expect(await creator.locator('.ch-page-in').evaluate((el) => getComputedStyle(el).transform) === 'none', 'no transform is left on the page');

    step('the small title stands clear of the bar\'s buttons');
    const brand = await open('brand');
    for (const [page, path, y] of [[creator, '/me/account', 300], [creator, '/me', 52], [brand, '/invitations', 71], [brand, '/leo-eats', 52]]) {
        await go(page, path);
        await scroll(page, y);
        const bar = page.locator('.bar-bleed.sticky').filter({ visible: true }).first();
        // The title that stands in the bar: a page's own large one, landed there, or a small one.
        const title = await page.locator('.ch-top-lands .ch-top-word, .ch-top-line, .ch-top-row > p').filter({ visible: true }).first().boundingBox();
        for (const button of await bar.locator('button, a').all()) {
            const box = await button.boundingBox();
            if (box) expect(box.x + box.width <= title.x || title.x + title.width <= box.x, `${path}: the title keeps clear of "${await button.innerText()}"`);
        }
        await shot(page, `installed-2${path.replaceAll('/', '-')}`);
    }
}
