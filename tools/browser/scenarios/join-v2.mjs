// Joining, end to end: a creator applies, a brand registers on its own page
// with an emailed code and sets up its account at once; an admin approves the
// creator, whose welcome email carries the card number, and the card activates
// the membership. What both fill in then: setup-v2. The sandbox logs mail (MAIL_MAILER=log), so
// codes and card numbers are read from the log.
import { readFileSync } from 'node:fs';

const LOG = new URL('../../../storage/logs/laravel.log', import.meta.url);
const last = (re) => [...readFileSync(LOG, 'utf8').matchAll(re)].at(-1)?.[1];

export default async function ({ as, go, shot, step, expect }) {
    const guest = await as('guest');

    step('a creator applies from the landing page');
    await guest.goto('/');
    expect(await guest.getByRole('banner').getByRole('button', { name: 'Request membership' }).count() === 0, 'no Request membership in the top menu');
    await guest.getByRole('button', { name: 'Request membership' }).first().click();
    await guest.getByLabel('Your name').fill('Elena Vasiljeva');
    await guest.getByLabel('Email').fill('elena@example.test');
    await guest.getByRole('textbox', { name: 'City' }).fill('Riga');
    await guest.getByLabel('Date of birth').fill('1998-05-20');
    // Every platform is a field of its own; empty means none (user decision 2026-12-30).
    expect(await guest.getByRole('group', { name: 'Platform', exact: true }).count() === 0, 'no platform pills');
    await guest.getByLabel('Instagram handle').fill('elena.v');
    await guest.getByLabel('TikTok handle').fill('@elena.tt');
    expect(await guest.getByLabel('TikTok handle').inputValue() === 'elena.tt', 'the @ stands there already');
    expect(await guest.getByRole('button', { name: /TikTok/ }).count() === 0, 'no plus and no minus');
    expect(await guest.getByLabel('Followers').count() === 0, 'nobody types a follower count');
    expect(await guest.getByLabel('Username').count() === 0, 'no username on the form');
    const niches = guest.locator('fieldset').filter({ has: guest.getByText('Niches', { exact: true }) });
    await niches.getByRole('button').first().click();
    await shot(guest, 'j-1-request');
    await guest.getByRole('button', { name: 'Send request' }).click();
    await guest.getByRole('heading', { name: 'Request received' }).waitFor();
    await shot(guest, 'j-2-received');

    step('a brand registers on its own page and is in with the emailed code');
    const brand = await as('guest');
    await brand.goto('/join/brand');
    expect(await brand.getByRole('radio', { name: 'Brand' }).count() === 0, 'no creator/brand switch on the page');
    await brand.getByLabel('Business name').fill('Maison Verde');
    await brand.getByLabel('Your name').fill('Laura Ozola');
    await brand.getByLabel('Email').fill('laura@example.test');
    await shot(brand, 'j-3-brand');
    await brand.getByRole('button', { name: 'Submit request' }).click();
    await brand.getByText(/We sent a 6-digit code/).waitFor();
    const code = last(/(\d{6}) is your [^\n]* confirmation code/g);
    expect(code, 'a confirmation code was logged');
    await brand.getByLabel('Confirmation code').fill(code);
    await brand.getByRole('heading', { name: 'Create a password' }).waitFor();
    await brand.getByText('Step 1 of 4').waitFor();
    await shot(brand, 'j-4-brand-in');

    step('an admin approves the creator');
    const admin = await as('admin');
    await go(admin, '/admin/membership');
    await shot(admin, 'j-5-queue');
    await admin.getByRole('row', { name: /Elena Vasiljeva/ }).getByRole('link', { name: /Review/ }).click();
    await admin.getByRole('button', { name: /Approve and send the card/ }).click();
    await admin.getByText(/Approved\. The account is open/).waitFor();
    const number = last(/Your card number: (\d{4} ?\d{4})/g)?.replace(' ', '');
    expect(number, 'the welcome email carried the card number');

    step('the creator activates the card');
    const member = await as('guest');
    await member.goto('/me');
    await member.waitForURL('**/login');
    await member.evaluate((n) => {
        history.pushState({}, '', `/activate/${n}`);
        dispatchEvent(new PopStateEvent('popstate'));
    }, number);
    await member.getByRole('heading', { name: 'Activate your card' }).waitFor();
    await member.getByRole('button', { name: 'Activate', exact: true }).click();
    // Welcomed first (user decision 2026-12-30).
    await member.getByRole('button', { name: 'Finish setting up my profile' }).click();
    await member.getByRole('heading', { name: 'Create a password' }).waitFor();
    await shot(member, 'j-6-creator-in');
}
