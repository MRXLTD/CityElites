// My Card: the creator opens their member card full screen from the shell's
// action (where brands have Scan), changes its finish and shimmer in App
// Settings, and a brand "scans" it: the member code opens the profile.
export default async function ({ as, shot, step, expect }) {
    step('Mia opens My Card from the shell action');
    const mia = await as('influencer');
    await mia.goto('/');
    await mia.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    await shot(mia, 'card-0-home-action');
    await mia.getByRole('button', { name: 'My Card' }).filter({ visible: true }).first().click();
    // The full-screen card (Card Settings also shows a small preview).
    const card = mia.getByRole('dialog', { name: 'My Card' }).getByRole('region', { name: /member card of/ });
    await card.waitFor();
    await mia.getByRole('img', { name: /Member code/ }).waitFor();
    const number = await card.evaluate((el) => el.textContent.match(/(?<!\d)\d{4} \d{4}(?! ?\d)/)?.[0]);
    expect(Boolean(number), `an 8-digit card number in two blocks of four (${number})`);
    await mia.waitForTimeout(400);
    await shot(mia, 'card-1-lime');
    const api = await mia.evaluate(async () => (await fetch('/api/v1/me/card', { headers: { Accept: 'application/json' }, credentials: 'include' })).json());
    const code = api.code;
    expect(api.url.endsWith('/' + code), `the QR holds the member link (${api.url})`);
    expect(!(await card.textContent()).includes(code), 'the card shows its number, not the member code');

    step('the card follows the rotation: upright, then turned sideways');
    const box = async () => { const b = await card.boundingBox(); return { w: Math.round(b.width), h: Math.round(b.height) }; };
    const viewport = mia.viewportSize();
    await mia.setViewportSize({ width: 390, height: 844 });
    await mia.waitForTimeout(300);
    let b = await box();
    expect(b.h > b.w, `upright card on an upright phone (${b.w}x${b.h})`);
    await mia.setViewportSize({ width: 844, height: 390 });
    await mia.waitForTimeout(300);
    b = await box();
    expect(b.w > b.h && b.h <= 390, `landscape card on a turned phone, fitting the screen (${b.w}x${b.h})`);
    const qr = await mia.getByRole('img', { name: /Member code/ }).boundingBox();
    const cb = await card.boundingBox();
    expect(qr.y + qr.height <= cb.y + cb.height + 1, 'the QR stays inside the card');
    // Mia has a visit today, so the PIN panel is there too: it must not cover the card.
    const pins = mia.getByRole('region', { name: 'Today’s check-in' });
    const apart = async (what) => {
        const c = await card.boundingBox();
        const p = await pins.boundingBox();
        const v = mia.viewportSize();
        expect(c.y >= 0 && c.y + c.height <= v.height + 1, `${what}: the whole card is on screen (top ${Math.round(c.y)}, bottom ${Math.round(c.y + c.height)} of ${v.height})`);
        const overlap = !(p.x >= c.x + c.width - 1 || p.x + p.width <= c.x + 1 || p.y >= c.y + c.height - 1 || p.y + p.height <= c.y + 1);
        expect(!overlap, `${what}: the PIN panel does not cover the card`);
    };
    await pins.waitFor();
    await apart('turned phone');
    await shot(mia, 'card-1a-landscape-phone');
    // A short upright phone (iPhone SE): card and PIN panel both fit.
    await mia.setViewportSize({ width: 375, height: 667 });
    await mia.waitForTimeout(300);
    await apart('short upright phone');
    await shot(mia, 'card-1c-short-phone');
    await mia.setViewportSize(viewport);
    await mia.waitForTimeout(300);

    step('static device: the shimmer animates by itself; with a sensor it follows the tilt');
    const anim = () => card.evaluate((el) => getComputedStyle(el, '::before').animationName);
    expect((await anim()) === 'ch-shimmer', `automatic shimmer without a sensor (${await anim()})`);
    await mia.evaluate(() => {
        for (const [beta, gamma] of [[40, 0], [40, 0], [48, 18]]) window.dispatchEvent(new DeviceOrientationEvent('deviceorientation', { beta, gamma, alpha: 0 }));
    });
    await mia.waitForTimeout(200);
    expect((await card.getAttribute('data-motion')) === 'tilt', 'the card switched to following the tilt');
    expect((await anim()) === 'none', 'the automatic animation stops while the device leads');
    const x = await card.evaluate((el) => parseFloat(el.style.getPropertyValue('--ch-tilt-x')));
    expect(x > 0.5, `tilting right moves the light right (x=${x})`);
    await shot(mia, 'card-1b-tilted');

    step('Settings: champagne finish, holo shimmer');
    expect(!(await mia.evaluate(() => Boolean(document.fullscreenElement))), 'no browser full-screen mode');
    // Always on black, even in light mode.
    await mia.emulateMedia({ colorScheme: 'light' });
    const stage = await mia.getByRole('dialog', { name: 'My Card' }).evaluate((el) => getComputedStyle(el).backgroundColor);
    expect(stage === 'rgb(0, 0, 0)', `the card sits on black (${stage})`);
    // A tap anywhere puts the card away.
    await card.click();
    await card.waitFor({ state: 'detached' });
    await mia.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    // Card Settings lives on Me.
    await mia.goto('/me');
    await mia.getByText('Card Settings').click();
    await mia.getByRole('heading', { name: 'Card Settings' }).waitFor();
    await mia.getByRole('radio', { name: 'Champagne' }).click();
    await mia.getByText('Saved').first().waitFor();
    await mia.getByRole('radio', { name: 'Holo' }).click();
    await mia.waitForTimeout(800);
    await shot(mia, 'card-2-settings');

    step('the card shows the new finish');
    await mia.getByRole('button', { name: 'Open My Card' }).click();
    await card.waitFor();
    const style = await card.getAttribute('style');
    expect(/f7e8c3/.test(style ?? ''), `champagne finish applied (${style})`);
    expect((await card.getAttribute('data-shimmer')) === 'holo', 'holo shimmer applied');
    await mia.waitForTimeout(400);
    await shot(mia, 'card-3-champagne');

    step('glitter: random sparkles that catch the light as the phone tilts');
    await card.click(); // a tap puts the card away
    await card.waitFor({ state: 'detached' });
    await mia.goto('/me');
    await mia.getByText('Card Settings').click();
    await mia.getByRole('radio', { name: 'Glitter' }).click();
    await mia.waitForTimeout(600);
    await mia.getByRole('button', { name: 'Open My Card' }).click();
    await card.waitFor();
    const sparks = card.locator('.ch-glint');
    expect((await sparks.count()) === 140, `140 sparkles (${await sparks.count()})`);
    const spots = await sparks.evaluateAll((els) => els.map((e) => `${e.style.left},${e.style.top}`));
    expect(new Set(spots).size === spots.length, 'every sparkle has its own spot (no tiled pattern)');
    expect((await sparks.first().evaluate((e) => getComputedStyle(e).animationName)) === 'ch-twinkle', 'twinkling by itself before any tilt');
    const glow = async (beta, gamma) => {
        await mia.evaluate(([b, g]) => {
            for (const [bb, gg] of [[40, 0], [40, 0], [b, g]]) window.dispatchEvent(new DeviceOrientationEvent('deviceorientation', { beta: bb, gamma: gg, alpha: 0 }));
        }, [beta, gamma]);
        await mia.waitForTimeout(250);
        return sparks.evaluateAll((els) => els.map((e) => parseFloat(e.style.opacity || '0')));
    };
    const right = await glow(40, 25);
    const bright = right.filter((o) => o > 0.5).length;
    const dim = right.filter((o) => o < 0.2).length;
    expect(bright > 5 && dim > 40, `tilted: some sparkles light up, most stay dim (${bright} bright, ${dim} dim)`);
    await shot(mia, 'card-3b-glitter');
    const left = await glow(40, -25);
    const changed = right.filter((o, i) => Math.abs(o - left[i]) > 0.3).length;
    expect(changed > 10, `tilting the other way lights different sparkles (${changed} changed)`);

    step('a brand scanning the card lands on Mia’s profile');
    const brand = await as('brand');
    await brand.goto('/');
    await brand.getByRole('heading', { name: 'Harbour Kitchen' }).waitFor();
    // What the Scan screen does with a member code: navigate in the app to /MXXXX.
    await brand.evaluate((c) => { history.pushState({}, '', '/' + c); dispatchEvent(new PopStateEvent('popstate')); }, code);
    await brand.getByRole('heading', { name: 'Mia Travels' }).waitFor();
    await brand.waitForURL('**/mia-travels');
    await shot(brand, 'card-4-brand-profile');

    step('the Scan screen looks the card up: whose it is and today’s bookings with this brand');
    const found = await brand.evaluate(async (c) => (await fetch(`/api/v1/house/scan/${c}`, { credentials: 'include', headers: { Accept: 'application/json' } })).json(), code);
    expect(found.member?.code === code && found.member.username === 'mia-travels', `the card belongs to Mia (${JSON.stringify(found.member)})`);
    expect(Array.isArray(found.bookings), 'the lookup lists today’s bookings');
}
