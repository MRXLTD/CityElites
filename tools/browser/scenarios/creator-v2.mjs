// The v2 React app (/app/) end to end: real login, Discover, request a spot,
// open today's booking, show the pass, brand checks in over the API, creator
// delivers, brand approves. Seeds: BrowserSeed.php (v2 fixtures).
export default async function ({ as, go, shot, step, expect }) {
    const page = await as('guest');

    step('guests land on the login screen');
    await page.goto('/login');
    await page.waitForURL('**/login');
    await page.getByLabel('Email').waitFor();
    await shot(page, 'v2-1-login');

    step('log in through the app (cookie session + CSRF)');
    await page.getByLabel('Email').fill('influencer@sandbox.test');
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.getByRole('button', { name: 'Log in with password' }).click();
    await page.getByLabel('Password').fill('password'); // a whole password at once, as a saved one: signs in by itself
    await page.getByRole('heading', { name: /Hello, Mia/ }).waitFor();
    await shot(page, 'v2-2-home');

    step('Discover lists invitations with the creator’s eligibility');
    await page.getByRole('link', { name: 'Discover' }).filter({ visible: true }).first().click();
    const card = page.locator('button').filter({ hasText: 'Tasting menu for two' });
    await card.waitFor();
    await shot(page, 'v2-3-discover');
    await card.click();

    step('invitation: pick the second (non-instant) date and request');
    await page.getByRole('button', { name: /20:00/ }).click();
    await page.getByRole('button', { name: /Rua do Porto/ }).click();
    await shot(page, 'v2-4-invitation');
    await page.getByRole('button', { name: 'Request', exact: true }).click();
    // Asking begins the conversation and leads there; so does taking it back (user decision 2026-12-31).
    await page.waitForURL(/inbox\/[A-Z]{5}$/);
    await page.getByText('Request sent').waitFor();
    await page.getByText('You can write as soon as the brand begins').waitFor();
    await shot(page, 'v2-5-requested');
    const asked = page.url().match(/inbox\/([A-Z]{5})$/)[1];
    await go(page, '/inbox');
    await page.getByText('Request sent').first().waitFor();
    await shot(page, 'v2-5b-inbox');
    await go(page, `/bookings/${asked}`);
    await page.getByRole('button', { name: 'Withdraw request' }).click();
    await page.getByRole('button', { name: 'Yes, cancel' }).click();
    await page.waitForURL(/inbox\/[A-Z]{5}$/);
    await page.getByText('Cancelled', { exact: true }).waitFor();
    await shot(page, 'v2-5c-withdrawn');
    await go(page, '/inbox');
    await page.getByText('Cancelled', { exact: true }).first().waitFor();
    await go(page, '/');

    step('bookings: today’s confirmed booking offers the card, and no PIN');
    await page.getByRole('link', { name: 'Bookings' }).filter({ visible: true }).first().click();
    await page.getByText('Sunday Brunch Club').first().waitFor();
    await shot(page, 'v2-6-bookings');
    await page.getByText('Sunday Brunch Club').first().click();
    await page.waitForURL(/bookings\/[A-Z]{5}$/);
    const id = page.url().match(/bookings\/([A-Z]{5})$/)[1];
    await page.getByRole('button', { name: 'Open card' }).click();
    const myCard = page.getByRole('dialog', { name: 'My Card' });
    await myCard.getByRole('img', { name: /Member code/ }).waitFor();
    expect((await myCard.getByRole('button', { name: /PIN/ }).count()) === 0, 'the card screen offers no PIN');
    await shot(page, 'v2-7-card');
    await myCard.getByRole('button', { name: 'Put the card away' }).click();
    await myCard.waitFor({ state: 'detached' });
    // The card is the pass (user decision 2026-12-18): no PIN anywhere.
    expect((await page.getByRole('button', { name: /PIN/ }).count()) === 0, 'no PIN on the booking');
    const cardNumber = await page.evaluate(async () => (await (await fetch('/api/v1/me/card', { credentials: 'include', headers: { Accept: 'application/json' } })).json()).number);

    step('the brand checks the creator in over the API');
    const brand = await as('brand');
    await go(brand, '/');
    const result = await brand.evaluate(async ({ id, card }) => {
        await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
        const xsrf = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN=')).split('=')[1]);
        const headers = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf };
        // Staff type the card number: the lookup shows who it is, then check in.
        const found = await (await fetch(`/api/v1/house/scan/${encodeURIComponent(card)}`, { credentials: 'include', headers })).json();
        const booking = found.bookings.find((b) => b.code === id);
        const r = await fetch('/api/v1/house/scan', { method: 'POST', credentials: 'include', headers, body: JSON.stringify({ collaboration_id: booking.id, card: found.member.code, typed: true }) });
        return { checkIn: { status: r.status, body: await r.json() } };
    }, { id, card: cardNumber });
    expect(result.checkIn.status === 200 && result.checkIn.body.status === 'checked_in', `check-in succeeded: ${JSON.stringify(result.checkIn)}`);

    step('creator sees the checked-in booking and submits proof');
    // The sandbox's `php -S` cannot serve SPA deep links, so navigate in the app.
    await page.goto('/');
    await page.getByRole('link', { name: 'Bookings' }).filter({ visible: true }).first().click();
    await page.getByRole('radio', { name: /^Now/ }).click();
    await page.getByText('Sunday Brunch Club').first().click();
    await page.getByText('Checked in').first().waitFor();
    // What the law asks of the content, and the tick that goes with it (user decision 2026-12-25).
    await page.getByRole('heading', { name: 'This is advertising' }).waitFor();
    await shot(page, 'v2-7-ad', { full: true });
    await page.getByRole('button', { name: 'Deliver content' }).click();
    await page.getByLabel('Link 1', { exact: true }).fill('https://instagram.com/reel/abc123');
    expect(await page.getByRole('dialog').getByRole('button', { name: 'Deliver content' }).isDisabled(), 'not before it is marked as an ad');
    await page.getByRole('switch', { name: 'It’s marked as an ad' }).click();
    await shot(page, 'v2-7-deliver');
    await page.getByRole('dialog').getByRole('button', { name: 'Deliver content' }).click();
    // What the conversation shows leads there (user decision 2026-12-30); one step back is the booking.
    await page.waitForURL(/\/inbox\/C/);
    await page.goBack();
    await page.getByText('Delivered', { exact: true }).first().waitFor();
    await shot(page, 'v2-8-delivered');

    step('the brand approves; the creator sees it completed');
    const approved = await brand.evaluate(async ({ id }) => {
        await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
        const xsrf = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN=')).split('=')[1]);
        const r = await fetch(`/api/v1/collaborations/${id}/approve`, { method: 'POST', credentials: 'include', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf } });
        return { status: r.status, body: await r.json() };
    }, { id });
    expect(approved.status === 200 && approved.body.status === 'completed', 'approval completed the collaboration');
    await page.goto('/');
    await page.getByRole('link', { name: 'Bookings' }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: /^Past/ }).click();
    await page.getByText('Completed', { exact: true }).first().waitFor();
    await shot(page, 'v2-9-completed');
}
