// The Inbox holds what people wrote, the bell on Home what happened (user decision
// 2026-12-30); the thread bar's name and photo open their profile.
export default async function ({ as, shot, step, expect }) {
    step('creator writes, the brand sees it in its Inbox');
    const mia = await as('influencer');
    await mia.goto('/inbox');
    await mia.getByText('Sunday Brunch Club').first().click();
    await mia.getByLabel('Write a message').fill('See you on Sunday!');
    await mia.getByRole('button', { name: 'Send', exact: true }).click();
    await mia.getByText('See you on Sunday!').first().waitFor();

    step('the thread bar opens the brand profile');
    await mia.getByRole('button', { name: /Open Harbour Kitchen.s profile/ }).click();
    await mia.getByRole('heading', { name: 'Harbour Kitchen', level: 1 }).waitFor();

    step('she cancels: that is a notification');
    // Not in the same second as her message, or the row could say either.
    await mia.waitForTimeout(1_100);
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
    const bell = brand.getByRole('button', { name: /^Notifications, \d+ new$/ });
    await bell.waitFor();
    await shot(brand, 'activity-0-home');
    await brand.goto('/inbox');
    // The row says what happened last (user decision 2026-12-31).
    const row = brand.getByRole('button').filter({ hasText: 'Mia Travels' }).filter({ hasText: 'Cancelled' });
    await row.first().waitFor();
    const tabs = (await brand.getByRole('radio').allInnerTexts()).map((w) => w.trim().toLowerCase().replace(/\W?\d+$/, ''));
    expect(tabs.join('|') === 'all|unread|upcoming|requests', `four tabs to swipe, no Past (${tabs.join('|')})`);
    await brand.getByRole('radio', { name: /^Unread/ }).click();
    await row.first().waitFor();
    await shot(brand, 'activity-1-inbox');

    step('the bell: what waits for an answer first, then what happened');
    await brand.goto('/');
    await bell.click();
    await brand.waitForURL('**/notifications');
    await brand.getByRole('heading', { name: 'Notifications', level: 1 }).waitFor();
    await brand.getByRole('heading', { name: 'Waiting for you' }).waitFor();
    await brand.getByRole('heading', { name: 'Earlier' }).waitFor();
    await brand.waitForTimeout(600);
    expect((await brand.getByText('See you on Sunday!').count()) === 0, 'messages are not repeated here');
    const sizes = await brand.evaluate(() => [...document.querySelectorAll('.ch-rows > li')].map((li) => Math.round((li.querySelector('button, div') ?? li).firstElementChild.getBoundingClientRect().width)));
    expect(sizes.length > 1 && sizes.every((w) => w === sizes[0]), `every row begins the same (${[...new Set(sizes)].join(', ')})`);
    await shot(brand, 'activity-2-notifications', { full: true });

    step('seen: the red number is gone; the old address still leads here');
    await brand.waitForTimeout(1800);
    await brand.getByRole('button', { name: 'Back' }).first().click();
    await brand.getByRole('button', { name: 'Notifications', exact: true }).waitFor();
    await brand.goto('/inbox?tab=updates');
    await brand.getByRole('heading', { name: 'Notifications', level: 1 }).waitFor();
}
