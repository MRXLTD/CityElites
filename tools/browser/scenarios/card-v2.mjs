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
    const card = mia.getByRole('region', { name: /member card of/ });
    await card.waitFor();
    await mia.getByRole('img', { name: /Member code/ }).waitFor();
    const number = await card.evaluate((el) => el.textContent.match(/\d{4} \d{4} \d{4}/)?.[0]);
    expect(Boolean(number), `a 12-digit card number in groups of four (${number})`);
    await mia.waitForTimeout(400);
    await shot(mia, 'card-1-lime');
    const api = await mia.evaluate(async () => (await fetch('/api/v1/me/card', { headers: { Accept: 'application/json' }, credentials: 'include' })).json());
    const code = api.code;
    expect(api.url.endsWith('/' + code), `the QR holds the member link (${api.url})`);
    expect(!(await card.textContent()).includes(code), 'the card shows its number, not the member code');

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
    // A tap anywhere puts the card away.
    await card.click();
    await card.waitFor({ state: 'detached' });
    await mia.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    await mia.goto('/settings');
    await mia.getByRole('radio', { name: 'Champagne' }).click();
    await mia.getByText('Saved').first().waitFor();
    await mia.getByRole('radio', { name: 'Holo' }).click();
    await mia.waitForTimeout(800);
    await mia.getByText('Member card', { exact: true }).scrollIntoViewIfNeeded();
    await shot(mia, 'card-2-settings');

    step('the card shows the new finish');
    await mia.getByRole('button', { name: 'My Card' }).filter({ visible: true }).first().click();
    await card.waitFor();
    const style = await card.getAttribute('style');
    expect(/f7e8c3/.test(style ?? ''), `champagne finish applied (${style})`);
    expect((await card.getAttribute('data-shimmer')) === 'holo', 'holo shimmer applied');
    await mia.waitForTimeout(400);
    await shot(mia, 'card-3-champagne');

    step('a brand scanning the card lands on Mia’s profile');
    const brand = await as('brand');
    await brand.goto('/');
    await brand.getByRole('heading', { name: 'Harbour Kitchen' }).waitFor();
    // What the Scan screen does with a member code: navigate in the app to /MXXXX.
    await brand.evaluate((c) => { history.pushState({}, '', '/' + c); dispatchEvent(new PopStateEvent('popstate')); }, code);
    await brand.getByRole('heading', { name: 'Mia Travels' }).waitFor();
    await brand.waitForURL('**/mia-travels');
    await shot(brand, 'card-4-brand-profile');
}
