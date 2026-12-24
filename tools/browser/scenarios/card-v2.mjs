// My Card: the creator opens their member card full screen from the shell's
// action (where brands have Scan), changes its finish and shimmer in App
// Settings, and a brand "scans" it: the member code opens the profile.
export default async function ({ as, shot, step, expect }) {
    // Finishes and shimmers unlock by status (2026-12-18): a new member's card has none.
    // They sit on one strip under the statuses (2026-12-24): greyed out, still to be seen.
    step('a Member sees every finish on one strip, theirs in front, the rest greyed out');
    const member = await as('influencer');
    await member.goto('/me/card');
    const finishes = member.getByRole('radiogroup', { name: 'Finish' });
    await finishes.waitFor();
    expect((await finishes.getByRole('radio').count()) === 10, 'all ten finishes are there');
    expect((await finishes.getByRole('radio', { disabled: true }).count()) === 9, 'nine are not theirs yet');
    const inside = async (name) => {
        const [strip, tile] = [await finishes.boundingBox(), await finishes.getByRole('radio', { name }).boundingBox()];
        return tile.x >= strip.x - 1 && tile.x + tile.width <= strip.x + strip.width + 1;
    };
    if (member.viewportSize().width < 1024) {
        expect(!(await inside(/^Platinum/)), 'the strip is longer than the screen');
        await member.getByRole('button', { name: 'City Elite', exact: true }).click();
        await member.getByText('Reach City Elite').filter({ visible: true }).waitFor();
        await member.waitForTimeout(700);
        await shot(member, 'card-00-strip-elite');
        await member.getByRole('button', { name: 'Club', exact: true }).click();
        await member.waitForTimeout(700);
        await shot(member, 'card-00-strip-club');
        await member.getByRole('button', { name: 'City Elite', exact: true }).click();
        await member.waitForTimeout(700);
    }
    for (const name of [/^Black/, /^Gold/, /^Platinum/]) expect(await inside(name), `${name} is in full view`);

    step('an admin fixes Mia\u2019s status at City Elite');
    const admin = await as('admin');
    await admin.goto('/admin/users?q=Mia');
    await admin.getByRole('link', { name: 'Edit' }).first().click();
    await admin.locator('select[name=status]').selectOption('city_elite');
    await admin.getByRole('button', { name: 'Save status' }).click();
    await admin.getByText('Status set to City Elite').waitFor();

    step('Mia opens My Card from the shell action');
    const mia = await as('influencer');
    await mia.goto('/me/card');
    await mia.getByRole('radio', { name: 'Sheen' }).click();
    await mia.getByText('Saved').first().waitFor();
    await mia.goto('/');
    await mia.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    await shot(mia, 'card-0-home-action');
    // Today's booking on Home: Show card only (no PIN since 2026-12-18).
    expect((await mia.getByRole('button', { name: 'Show PIN' }).count()) === 0, 'no PIN on Home');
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
    // Mia has a visit today, yet the card screen shows only the card: the PIN lives on the booking.
    const dialog = mia.getByRole('dialog', { name: 'My Card' });
    expect((await dialog.getByRole('button', { name: /PIN/ }).count()) === 0, 'no PIN on the card screen');
    const onScreen = async (what) => {
        const c = await card.boundingBox();
        const v = mia.viewportSize();
        expect(c.y >= 0 && c.y + c.height <= v.height + 1, `${what}: the whole card is on screen (top ${Math.round(c.y)}, bottom ${Math.round(c.y + c.height)} of ${v.height})`);
    };
    await onScreen('turned phone');
    await shot(mia, 'card-1a-landscape-phone');
    await mia.setViewportSize({ width: 375, height: 667 });
    await mia.waitForTimeout(300);
    await onScreen('short upright phone');
    await shot(mia, 'card-1c-short-phone');
    await mia.setViewportSize(viewport);
    await mia.waitForTimeout(300);

    step('static device: the shimmer animates by itself; with a sensor it follows the tilt');
    const anim = () => card.evaluate((el) => getComputedStyle(el, '::before').animationName);
    expect((await anim()) === 'ch-shimmer', `automatic shimmer without a sensor (${await anim()})`);
    await mia.evaluate(() => {
        for (const [beta, gamma] of [[40, 0], [40, 0], [48, 18]]) window.dispatchEvent(new DeviceOrientationEvent('deviceorientation', { beta, gamma, alpha: 0 }));
    });
    // The next painted frame applies it; a busy machine may take a moment.
    for (let i = 0; i < 30 && (await card.getAttribute('data-motion')) !== 'tilt'; i++) await mia.waitForTimeout(100);
    expect((await card.getAttribute('data-motion')) === 'tilt', 'the card switched to following the tilt');
    expect((await anim()) === 'none', 'the automatic animation stops while the device leads');
    const x = await card.evaluate((el) => parseFloat(el.style.getPropertyValue('--ch-tilt-x')));
    expect(x > 0.5, `tilting right moves the light right (x=${x})`);
    await shot(mia, 'card-1b-tilted');

    step('Settings: gold finish, holo shimmer');
    expect(!(await mia.evaluate(() => Boolean(document.fullscreenElement))), 'no browser full-screen mode');
    // Always on black, even in light mode.
    await mia.emulateMedia({ colorScheme: 'light' });
    const stage = await mia.getByRole('dialog', { name: 'My Card' }).evaluate((el) => getComputedStyle(el).backgroundColor);
    expect(stage === 'rgb(0, 0, 0)', `the card sits on black (${stage})`);
    // A tap anywhere puts the card away.
    await card.click();
    await card.waitFor({ state: 'detached' });
    await mia.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    // Card settings lives on Settings.
    await mia.goto('/settings');
    await mia.getByText('Card settings').click();
    await mia.getByRole('heading', { name: 'Card settings' }).waitFor();
    await mia.getByRole('radio', { name: 'Gold', exact: true }).click();
    await mia.getByText('Saved').first().waitFor();
    await mia.getByRole('radio', { name: 'Holo' }).click();
    await mia.waitForTimeout(800);
    await shot(mia, 'card-2-settings');

    step('the card shows the new finish');
    await mia.getByRole('button', { name: 'Open My Card' }).click();
    await card.waitFor();
    const style = await card.getAttribute('style');
    expect(/fbefc6/.test(style ?? ''), `gold finish applied (${style})`);
    expect((await card.getAttribute('data-shimmer')) === 'holo', 'holo shimmer applied');
    await mia.waitForTimeout(400);
    await shot(mia, 'card-3-gold');

    step('glitter: random sparkles that catch the light as the phone tilts');
    await card.click(); // a tap puts the card away
    await card.waitFor({ state: 'detached' });
    await mia.goto('/settings');
    await mia.getByText('Card settings').click();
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
