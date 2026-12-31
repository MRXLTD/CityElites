// The brand side of the v2 app: Home, accept a request, publish an invitation,
// manage dates, check a creator in by typing their card number, approve a delivery.
// Dates ahead of today, so the scenario never ages out.
const ahead = (n) => new Date(Date.now() + n * 86400000);
const day = (n) => ahead(n).toISOString().slice(0, 10);
const label = (n) => ahead(n).toLocaleDateString('en-GB', { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'UTC' }).replaceAll('/', '.');

import { newInvitation } from '../editor.mjs';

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
    await page.getByRole('region', { name: /waiting for you/ }).getByRole('button', { name: /^Leo Eats, Request/ }).click();
    const accept = page.getByRole('button', { name: 'Accept' }).first();
    await accept.click();
    await accept.waitFor({ state: 'detached' });
    await page.goto('/');
    // Leo's content still waits for an answer, so the card isn't empty (user decision 2026-12-31).
    await page.getByRole('region', { name: '1 waiting for you' }).getByRole('button', { name: /^Leo Eats, Content/ }).waitFor();

    step('publish a new invitation with the builder');
    await page.getByRole('link', { name: 'Invitations' }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: 'New invitation' }).click();
    // The way on waits for what is missing, and says so.
    expect(await page.getByRole('button', { name: 'Next: what they receive' }).isDisabled(), 'a photo and a name first');
    await page.getByText('Add at least 1 photo.').waitFor();
    await newInvitation(page, {
        name: 'Winter tasting menu',
        description: 'A seven course tasting menu with wine pairing in our dining room.',
        rewards: { Experience: 'Dinner for two with the full wine pairing included.' },
        brief: 'The dining room and two of the seven courses, please.',
        day: day(14),
        time: '19:30',
        at: (name) => shot(page, `b-2-${name}`, { full: true }),
    });
    await page.getByRole('button', { name: 'Publish invitation' }).click();
    await page.getByRole('heading', { name: 'Winter tasting menu' }).first().waitFor();
    await shot(page, 'b-3-invitation', { full: true });

    step('add a second date, any time that day, then remove it');
    await page.getByRole('button', { name: 'Edit', exact: true }).first().click();
    await page.getByRole('heading', { name: 'Edit invitation', level: 1 }).waitFor();
    await shot(page, 'b-3b-edit', { full: true });
    await page.getByRole('button', { name: /^Dates and places/ }).click();
    const dates = page.getByRole('dialog').first();
    await dates.getByRole('button', { name: 'Add a date' }).click();
    const one = page.getByRole('dialog').last();
    await one.getByLabel('Date', { exact: true }).fill(day(21));
    await one.getByLabel('From').fill('12:00');
    await one.getByLabel('Until').fill('16:00');
    await page.waitForTimeout(400);
    await shot(page, 'b-3c-date');
    await one.getByRole('button', { name: 'Add a date' }).click();
    const added = page.getByRole('dialog').getByRole('button', { name: new RegExp(`${label(21)}.*12:00.*16:00`) });
    await added.click();
    await page.getByRole('dialog').last().getByRole('button', { name: 'Remove', exact: true }).click();
    await added.waitFor({ state: 'detached' });
    await page.waitForFunction(() => document.querySelectorAll('[role=dialog]').length === 1);
    await page.keyboard.press('Escape');
    await page.getByRole('dialog').waitFor({ state: 'detached' });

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
    await page.getByRole('radio', { name: /^Now/ }).click();
    await page.getByRole('button', { name: /^Mia Travels/ }).first().click();
    await page.getByRole('link', { name: /instagram\.com\/reel\/xyz/ }).waitFor();
    await page.getByText('Marked as an ad, says Mia Travels.').waitFor();
    await page.getByText('A review is the creator’s own opinion.').waitFor();
    await shot(page, 'b-6-delivered', { full: true });
}
