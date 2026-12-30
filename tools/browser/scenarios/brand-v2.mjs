// The brand side of the v2 app: Home, accept a request, publish an invitation,
// manage dates, check a creator in by typing their card number, approve a delivery.
// Dates ahead of today, so the scenario never ages out.
const ahead = (n) => new Date(Date.now() + n * 86400000);
const day = (n) => ahead(n).toISOString().slice(0, 10);
const label = (n) => ahead(n).toLocaleDateString('en-GB', { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'UTC' }).replaceAll('/', '.');

export default async function ({ as, go, shot, step, expect }) {
    const page = await as('guest');

    step('a guest sees the landing page at /, then logs in as the brand');
    await page.goto('/');
    await page.getByRole('heading', { name: 'Where brands meet influencers.' }).waitFor();
    await shot(page, 'b-0-landing');
    await page.getByRole('banner').getByRole('button', { name: 'Log in' }).click();
    await page.waitForURL('**/login');
    await page.getByLabel('Email').fill('brand@sandbox.test');
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.getByRole('button', { name: 'Log in with password' }).click();
    await page.getByLabel('Password').fill('password'); // a whole password at once, as a saved one: signs in by itself
    await page.getByRole('heading', { name: 'Harbour Kitchen' }).waitFor();
    await shot(page, 'b-1-desk');

    step('accept the waiting request from Home');
    // The requests are faces on a tile; each opens its request (user decision 2026-12-26).
    await page.getByRole('region', { name: /request.* waiting/ }).getByRole('button', { name: /^Leo Eats/ }).click();
    const accept = page.getByRole('button', { name: 'Accept' }).first();
    await accept.click();
    await accept.waitFor({ state: 'detached' });
    await page.goto('/');
    await page.getByText('Nothing is waiting for you.').waitFor();

    step('publish a new invitation with the builder');
    await page.getByRole('link', { name: 'Invitations' }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: 'New invitation' }).click();
    await page.getByLabel('Name', { exact: true }).fill('Winter tasting menu');
    await page.getByLabel('What you need from the creator').fill('One reel and three stories, tagged to the restaurant.');
    await page.getByLabel('Experience', { exact: true }).fill('Dinner for two with the full wine pairing included.');
    // The usual choices are filled in; these three sit behind More options.
    await page.getByRole('button', { name: 'More options' }).click();
    await page.getByLabel('The experience').fill('A seven course tasting menu with wine pairing in our dining room.');
    await page.getByLabel('Minimum followers').fill('5000');
    const niches = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Niches', exact: true }) });
    await niches.getByRole('button').first().click();
    await page.getByLabel('Date', { exact: true }).fill(day(14));
    await page.getByLabel('Time', { exact: true }).fill('19:30');
    await page.getByRole('button', { name: 'Publish invitation' }).click();
    await page.getByText('Add a cover photo before publishing.').waitFor();

    step('add a cover photo and frame it 16:9');
    const chooser = page.waitForEvent('filechooser');
    await page.getByRole('button', { name: /Add a cover photo/ }).click();
    await (await chooser).setFiles('public/gfx/images/pictures/10.jpg');
    const frame = page.getByRole('application', { name: /Cover photo framing/ });
    await frame.waitFor();
    await page.getByRole('button', { name: 'Use this photo' }).waitFor();
    await page.waitForTimeout(600); // let the sheet finish sliding in before a raw mouse drag
    await page.getByRole('slider', { name: 'Zoom' }).fill('1.6');
    const box = await frame.boundingBox();
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await page.mouse.down();
    await page.mouse.move(box.x + box.width / 2 - 60, box.y + box.height / 2 + 20, { steps: 6 });
    await page.mouse.up();
    await shot(page, 'b-2a-crop');
    await page.getByRole('button', { name: 'Use this photo' }).click();
    await page.getByRole('img', { name: 'Cover photo' }).waitFor();
    await shot(page, 'b-2-builder');
    await page.getByRole('button', { name: 'Publish invitation' }).click();
    await page.getByRole('heading', { name: 'Winter tasting menu' }).waitFor();
    await shot(page, 'b-3-invitation');

    step('add a second date without a time ("Any time"), then remove it');
    await page.getByLabel('Date', { exact: true }).fill(day(21));
    await page.getByRole('button', { name: 'Add a date' }).click();
    await page.getByText(new RegExp(`${label(21)} · Any time`)).first().waitFor();
    await page.getByRole('button', { name: 'Remove' }).last().click();
    await page.getByText(new RegExp(`${label(21)} · Any time`)).first().waitFor({ state: 'detached' });

    step('the creator’s card number, and today’s booking');
    const creator = await as('influencer');
    await go(creator, '/');
    const pass = await creator.evaluate(async () => {
        await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
        const xsrf = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN=')).split('=')[1]);
        const list = await (await fetch('/api/v1/collaborations?scope=upcoming', { credentials: 'include', headers: { Accept: 'application/json' } })).json();
        const today = list.data.find((c) => c.available_actions.includes('pass'));
        const card = await (await fetch('/api/v1/me/card', { credentials: 'include', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf } })).json();
        return { id: today.code, number: card.number };
    });
    expect(/^\d{8}$/.test(pass.number), 'the creator has a card number');

    step('the brand checks the creator in by typing the card number');
    await page.getByRole('link', { name: 'Home' }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: 'Scan' }).filter({ visible: true }).first().click();
    await page.getByRole('heading', { name: 'Scan a card' }).waitFor();
    const wrong = pass.number.slice(0, 7) + String((Number(pass.number[7]) + 1) % 10);
    await page.getByLabel('Card number').fill(wrong);
    await page.getByText('That card number is not right').waitFor();
    expect(await page.getByRole('button', { name: 'Find member' }).isDisabled(), 'a wrong check digit is refused before any lookup');
    await page.getByLabel('Card number').fill(pass.number);
    await shot(page, 'b-4-scan');
    await page.getByRole('button', { name: 'Find member' }).click();
    await page.getByText('Check that this is the person').waitFor();
    await page.getByText('@mia-travels').first().waitFor();
    await shot(page, 'b-4b-confirm');
    await page.getByRole('button', { name: 'Check in' }).first().click();
    await page.getByText('Mia Travels is checked in').waitFor();
    await shot(page, 'b-5-checked-in');

    // A review needs no approval: it completes by itself (approving an advertisement: content-v2).
    step('the creator delivers over the API; the brand sees it');
    await creator.evaluate(async ({ id }) => {
        const xsrf = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN=')).split('=')[1]);
        await fetch(`/api/v1/collaborations/${id}/delivery`, { method: 'POST', credentials: 'include', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf }, body: JSON.stringify({ url: 'https://instagram.com/reel/xyz', ad_labelled: true }) });
    }, { id: pass.id });
    await page.getByRole('button', { name: 'Scan another' }).click();
    await page.getByRole('button', { name: 'Back' }).click().catch(() => {});
    await page.getByRole('link', { name: 'Bookings' }).filter({ visible: true }).first().click();
    await page.getByRole('radio', { name: /^Past/ }).click();
    await page.getByText('Mia Travels').first().click();
    await page.getByRole('link', { name: /instagram\.com\/reel\/xyz/ }).waitFor();
    await page.getByText('Marked as an ad, says Mia Travels.').waitFor();
    await page.getByText('A review is the creator’s own opinion.').waitFor();
    await shot(page, 'b-6-delivered', { full: true });
}
