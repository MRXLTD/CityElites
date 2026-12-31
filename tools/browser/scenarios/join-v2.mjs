// Joining, end to end (user decisions 2026-12-30): Request access from the login, a creator
// asks with a country and a city, confirms the email and waits under review; the page opens by
// itself once an admin approves, and the emailed card number activates too. Another one is
// declined and reads from when they may ask again. A brand goes the same way: its request, Under
// review, the approval, the welcome and its first setup.
// Codes and card numbers are read from the mail log.
import { readFileSync } from 'node:fs';

const LOG = new URL('../../../storage/logs/laravel.log', import.meta.url);
const last = (re) => [...readFileSync(LOG, 'utf8').matchAll(re)].at(-1)?.[1];

export default async function ({ as, go, shot, step, expect, allow }) {
    const guest = await as('guest');
    // A wrong card number, on purpose.
    allow(/422 POST .*\/auth\/activate|status of 422/);
    const apply = async (page, name, email, handle) => {
        await page.getByLabel('Your name').fill(name);
        await page.getByLabel('Email').fill(email);
        expect(await page.getByRole('radio', { name: 'Latvia' }).getAttribute('aria-checked') === 'true', 'the first country is chosen');
        await page.getByRole('radio', { name: 'Estonia' }).click();
        await page.getByRole('textbox', { name: 'City' }).fill('Tal');
        await page.getByRole('group', { name: 'Cities that fit' }).getByRole('button', { name: 'Tallinn' }).click();
        await page.getByLabel('Date of birth').fill('20.05.1998');
        await page.getByLabel('Instagram handle').fill(handle);
        await page.getByRole('combobox', { name: 'Add a language' }).selectOption({ label: 'Latvian' });
        const niches = page.locator('fieldset').filter({ has: page.getByText('Niches', { exact: true }) });
        await niches.getByRole('button').first().click();
        const send = page.getByRole('button', { name: 'Submit request' });
        expect(await send.isDisabled(), 'two profiles at least');
        await page.getByLabel('TikTok handle').fill('@' + handle);
        expect(await page.getByLabel('TikTok handle').inputValue() === handle, 'the @ stands there already');
        await shot(page, 'j-1-request');
        await send.click();
        await page.getByText(/We sent a 6-digit code/).waitFor();
        await page.getByLabel('Confirmation code').fill(last(/(\d{6}) is your [^\n]* confirmation code/g));
        await page.getByRole('heading', { name: 'Under review' }).waitFor();
    };

    step('a creator asks for access from the login');
    await guest.goto('/login');
    await guest.getByRole('button', { name: 'Request access' }).click();
    await guest.getByRole('heading', { name: 'Request access' }).waitFor();
    await shot(guest, 'j-0-access');
    await guest.getByRole('button', { name: 'I’m a creator' }).click();
    await apply(guest, 'Elena Vasiljeva', 'elena@example.test', 'elena.v');
    await shot(guest, 'j-2-review');
    await guest.goto('/bookings');
    await guest.getByRole('heading', { name: 'Under review' }).waitFor();

    step('a brand asks on its own page, with the same form, and waits just the same');
    const brand = await as('guest');
    await brand.goto('/join/brand');
    expect(await brand.getByRole('radio', { name: 'Brand' }).count() === 0, 'no creator/brand switch on the page');
    await brand.getByLabel('Your name').fill('Laura Ozola');
    await brand.getByLabel('Business name').fill('Maison Verde');
    await brand.getByLabel('Email').fill('laura@example.test');
    await brand.getByRole('textbox', { name: 'City' }).click();
    await brand.getByRole('button', { name: 'Riga', exact: true }).click();
    const ask = brand.getByRole('button', { name: 'Submit request' });
    expect(await ask.isDisabled(), 'one profile at least');
    await brand.getByLabel('Instagram handle').fill('maisonverde');
    await shot(brand, 'j-3-brand', { full: true });
    await ask.click();
    await brand.getByText(/We sent a 6-digit code/).waitFor();
    const code = last(/(\d{6}) is your [^\n]* confirmation code/g);
    expect(code, 'a confirmation code was logged');
    await brand.getByLabel('Confirmation code').fill(code);
    await brand.getByRole('heading', { name: 'Under review' }).waitFor();
    await shot(brand, 'j-4-brand-review');

    step('an admin approves the creator');
    const admin = await as('admin');
    await go(admin, '/admin/membership');
    await shot(admin, 'j-5-queue');
    await admin.getByRole('row', { name: /Elena Vasiljeva/ }).getByRole('link', { name: /Review/ }).click();
    await shot(admin, 'join-admin-decision');
    await admin.getByRole('button', { name: /Approve and send the card/ }).click();
    await admin.getByText(/Approved\. The account is open/).waitFor();
    const number = last(/[Yy]our card number(?: is|:) (\d{4} ?\d{4})/g)?.replace(' ', '');
    expect(number, 'the welcome email carried the card number');

    step('and the brand');
    await go(admin, '/admin/membership');
    await admin.getByRole('row', { name: /Maison Verde/ }).getByRole('link', { name: /Review/ }).click();
    await admin.getByRole('link', { name: 'maisonverde', exact: true }).waitFor();
    await shot(admin, 'j-5b-brand-decision', { full: true });
    await admin.getByRole('button', { name: 'Approve', exact: true }).click();
    await admin.getByText(/Approved\. The account is open/).waitFor();
    await brand.reload();
    await brand.getByRole('heading', { name: 'Welcome, Maison Verde' }).waitFor();
    await shot(brand, 'j-4b-brand-welcome');
    await brand.getByRole('button', { name: 'Finish setting up my profile' }).click();
    await brand.getByRole('heading', { name: 'Create a password' }).waitFor();
    await brand.getByText('Step 1 of 4').waitFor();
    await shot(brand, 'j-4c-brand-setup');

    step('Under review opens by itself');
    await guest.reload();
    await guest.getByRole('heading', { name: /Welcome, Elena/ }).waitFor();
    await shot(guest, 'j-7-welcome');

    step('another one is declined, kindly, with the day from which they may ask again');
    const anna = await as('guest');
    await anna.goto('/join');
    await apply(anna, 'Anna Tamm', 'anna@example.test', 'annatamm');
    await go(admin, '/admin/membership');
    await admin.getByRole('row', { name: /Anna Tamm/ }).getByRole('link', { name: /Review/ }).click();
    await admin.getByRole('button', { name: 'Decline', exact: true }).click();
    await admin.getByText(/They may ask again from/).waitFor();
    await anna.reload();
    await anna.getByRole('heading', { name: 'Thank you for asking' }).waitFor();
    await anna.getByText(/warmly welcome to ask again from \d\d\.\d\d\.\d{4}/).waitFor();
    expect(await anna.getByRole('button', { name: 'Ask again' }).count() === 0, 'not before that day');
    await shot(anna, 'j-8-declined');

    step('the creator activates the card');
    const member = await as('guest');
    await member.goto('/me');
    await member.waitForURL('**/login');
    await member.evaluate((n) => {
        history.pushState({}, '', `/activate/${n}`);
        dispatchEvent(new PopStateEvent('popstate'));
    }, number);
    await member.getByRole('heading', { name: 'Activate your card' }).waitFor();
    // Typed by hand the last digit is the button (user decision 2026-12-31).
    await member.getByLabel('Card number').fill('');
    await member.getByLabel('Card number').pressSequentially('11112222');
    await member.waitForTimeout(1500);
    await shot(member, 'j-6a-wrong');
    await member.getByText(/check your card number/).waitFor({ timeout: 4000 });
    await member.getByLabel('Card number').fill('');
    await member.getByLabel('Card number').pressSequentially(number);
    // Welcomed first (user decision 2026-12-30).
    await member.getByRole('button', { name: 'Finish setting up my profile' }).click();
    await member.getByRole('heading', { name: 'Create a password' }).waitFor();
    // Birthday, accounts, name and city stood in the request: not asked again (user decision 2026-12-31).
    await member.getByText('Step 1 of 4').waitFor();
    await shot(member, 'j-6-creator-in');
}
