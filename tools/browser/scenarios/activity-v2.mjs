// The Inbox holds messages and updates in two tabs, one badge for both; update
// rows line up (system rows get an avatar-sized tile); the thread bar's name/photo opens their profile.
export default async function ({ as, shot, step, expect }) {
    step('creator writes, the brand sees it under Messages, never under Updates');
    const mia = await as('influencer');
    await mia.goto('/inbox');
    await mia.getByText('Sunday Brunch Club').first().click();
    await mia.getByLabel('Write a message').fill('See you on Sunday!');
    await mia.getByRole('button', { name: 'Send', exact: true }).click();
    await mia.getByText('See you on Sunday!').first().waitFor();

    step('the thread bar opens the brand profile');
    await mia.getByRole('button', { name: /Open Harbour Kitchen.s profile/ }).click();
    await mia.getByRole('heading', { name: 'Harbour Kitchen', level: 1 }).waitFor();

    step('she cancels: that is an update');
    const cancelled = await mia.evaluate(async () => {
        const list = await fetch('/api/v1/collaborations?scope=upcoming', { headers: { Accept: 'application/json' } }).then((r) => r.json());
        const code = list.data.find((c) => c.offer.title === 'Sunday Brunch Club').code;
        await fetch('/sanctum/csrf-cookie');
        const xsrf = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)[1]);
        return (await fetch(`/api/v1/collaborations/${code}/cancel`, { method: 'POST', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf } })).status;
    });
    expect(cancelled === 200, `booking cancelled (${cancelled})`);

    const brand = await as('brand');
    await brand.goto('/');
    await brand.getByRole('heading', { name: /Harbour Kitchen/ }).waitFor();
    expect((await brand.getByRole('button', { name: /Recent Activity|Activity/ }).count()) === 0, 'no bell on the Desk');
    await brand.goto('/inbox');
    await brand.getByText('See you on Sunday!').first().waitFor();
    await brand.getByRole('radio', { name: /^Messages/, checked: true }).waitFor();
    await shot(brand, 'activity-0-messages');
    await brand.getByRole('radio', { name: /^Updates/ }).click();
    expect(brand.url().includes('tab=updates'), 'the tab is in the address');
    await brand.waitForTimeout(800);
    expect((await brand.getByText('See you on Sunday!').count()) === 0, 'messages are not repeated in Updates');
    const sizes = await brand.evaluate(() =>
        [...document.querySelectorAll('main button, [role=main] button, button')]
            .filter((b) => b.querySelector('span.min-w-0'))
            .map((b) => Math.round(b.firstElementChild.getBoundingClientRect().width))
            .filter((w) => w > 0),
    );
    expect(sizes.length > 0 && sizes.every((w) => w === sizes[0]), `leading tiles all the same width (${[...new Set(sizes)].join(', ')})`);
    await shot(brand, 'activity-1-brand');
}
