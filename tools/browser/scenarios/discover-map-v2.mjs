// Discover: the map stays pinned at the top on phones/tablets while the list
// slides over it, fading out with the scroll and back in on the way up
// (desktop keeps the sticky side map at full strength). Also checks that the
// shell's glowing action follows the chosen accent.
export default async function ({ as, shot, step, expect }) {
    const page = await as('influencer');
    await page.goto('/discover');
    await page.getByRole('heading', { name: 'Discover' }).waitFor();
    await page.waitForTimeout(500);
    const desktop = page.viewportSize().width >= 1024;
    const box = page.locator('[role=region][aria-label]').first().locator('xpath=..');
    const state = () => box.evaluate((el) => ({ top: Math.round(el.getBoundingClientRect().top), opacity: Number(getComputedStyle(el).opacity) }));

    step('at the top the map is fully shown');
    expect((await state()).opacity === 1, 'map opaque at the top');
    await shot(page, 'discover-map-0-top');

    step('scrolling: the map stays put and fades');
    const height = await box.evaluate((el) => el.offsetHeight);
    await page.evaluate((y) => window.scrollTo(0, y), Math.round(height / 2));
    await page.waitForTimeout(200);
    const half = await state();
    if (desktop) expect(half.opacity === 1, 'desktop map stays opaque');
    else {
        expect(half.opacity > 0.35 && half.opacity < 0.65, `half faded (${half.opacity})`);
        expect(Math.abs(half.top - (await page.evaluate(() => 0))) <= 30, `map pinned (top ${half.top})`);
    }
    await shot(page, 'discover-map-1-half');
    await page.evaluate((y) => window.scrollTo(0, y), height * 2);
    await page.waitForTimeout(200);
    if (!desktop) expect((await state()).opacity === 0, 'gone once covered');
    await shot(page, 'discover-map-2-covered');
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.waitForTimeout(200);
    expect((await state()).opacity === 1, 'back on the way up');

    step('the glowing action follows the accent');
    const accent = (name) => page.evaluate((name) => fetch('/sanctum/csrf-cookie').then(() => fetch('/api/v1/me/preferences', { method: 'PATCH', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)[1]) }, body: JSON.stringify({ accent_color: name }) })).then((r) => r.status), name);
    expect((await accent('blue')) === 200, 'accent saved');
    await page.reload();
    await page.getByRole('heading', { name: 'Discover' }).waitFor();
    await page.waitForTimeout(600);
    const glow = await page.evaluate(() => {
        const el = [...document.querySelectorAll('.shadow-glow')].find((e) => e.getClientRects().length);
        return el ? getComputedStyle(el).boxShadow : 'none';
    });
    expect(glow !== 'none' && !/231, 244, 0/.test(glow), `glow follows the accent: ${glow}`);
    console.log("glow:", glow);
    await shot(page, 'discover-map-3-blue-glow');
    await accent('lime');
}
