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
    await mia.waitForTimeout(400);
    await shot(mia, 'card-1-lime');
    const code = (await card.textContent()).match(/M[A-HJ-NP-Z]{4}/)[0];
    const url = await mia.evaluate(async () => (await (await fetch('/api/v1/me/card', { headers: { Accept: 'application/json' }, credentials: 'include' })).json()).url);
    expect(url.endsWith('/' + code), `the QR holds the member link (${url})`);

    step('Settings: champagne finish, holo shimmer');
    await mia.getByRole('button', { name: 'Close' }).first().click();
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
