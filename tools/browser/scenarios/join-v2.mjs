// Request to join, end to end: a creator and a brand ask, an admin approves in
// the queue, the emailed link is opened, a password is chosen, the member is in.
// The sandbox logs mail (MAIL_MAILER=log), so the invitation link is read from the log.
import { readFileSync } from 'node:fs';

const LOG = new URL('../../../storage/logs/laravel.log', import.meta.url);
const lastInvite = () => {
    const all = [...readFileSync(LOG, 'utf8').matchAll(/\/welcome\/([A-Za-z0-9]{40})/g)];
    return all.at(-1)?.[1];
};

export default async function ({ as, go, shot, step, expect }) {
    const guest = await as('guest');

    step('a creator asks to join from the login screen');
    await guest.goto('/');
    await guest.getByRole('button', { name: 'Request membership' }).first().click(); // from the landing page
    await guest.getByLabel('Your name').fill('Elena Vasiljeva');
    await guest.getByLabel('Email').fill('elena@example.test');
    await guest.getByLabel('Username').fill('elena-v');
    await guest.getByLabel('City').fill('Riga');
    await guest.getByLabel('Account name').fill('elena.v');
    // Nobody types a follower count: we crawl it.
    if (await guest.getByLabel('Followers').count()) throw new Error('the join form still asks for followers');
    await guest.getByRole('group', { name: 'Platform' }).first().waitFor();
    const niches = guest.locator('fieldset').filter({ has: guest.getByText('Niches', { exact: true }) });
    await niches.getByRole('button').first().click();
    await guest.getByLabel('Why do you want to join?').fill('I make travel and food content for a Baltic audience and love tasting menus.');
    await shot(guest, 'j-1-request');
    await guest.getByRole('button', { name: 'Send request' }).click();
    await guest.getByRole('heading', { name: 'Request received' }).waitFor();
    await shot(guest, 'j-2-received');

    step('a brand asks to join');
    await guest.goto('/');
    await guest.getByRole('button', { name: 'Request membership' }).first().click();
    await guest.getByRole('radio', { name: 'Brand' }).click();
    await guest.getByLabel('Contact person').fill('Laura Ozola');
    await guest.getByLabel('Email').fill('laura@example.test');
    await guest.getByLabel('Business name').fill('Maison Verde');
    await guest.getByLabel('Phone, starting with +').fill('+37129001122');
    await guest.getByLabel('City').fill('Riga');
    await guest.getByLabel('Why do you want to join?').fill('A fine dining room in Old Town looking for creators who care about food.');
    await guest.getByRole('button', { name: 'Send request' }).click();
    await guest.getByRole('heading', { name: 'Request received' }).waitFor();

    step('an admin reviews and approves both in the queue');
    const admin = await as('admin');
    await go(admin, '/admin/membership');
    await shot(admin, 'j-3-queue');
    for (const who of ['Elena Vasiljeva', 'Maison Verde']) {
        await go(admin, '/admin/membership');
        await admin.getByRole('row', { name: new RegExp(who) }).getByRole('link', { name: /Review/ }).click();
        if (who === 'Elena Vasiljeva') await shot(admin, 'j-4-review');
        await admin.getByRole('button', { name: /Approve and send invitation/ }).click();
        await admin.getByText(/Approved\. An invitation was emailed/).waitFor();
        const token = lastInvite();
        expect(token, `an invitation link for ${who} was logged`);

        step(`${who}: open the emailed link and choose a password`);
        const member = await as('guest');
        await member.goto('/me');
        await member.waitForURL('**/login');
        await member.getByLabel('Email').waitFor();
        await member.evaluate((t) => {
            history.pushState({}, '', `/welcome/${t}`);
            dispatchEvent(new PopStateEvent('popstate'));
        }, token);
        await member.getByRole('heading', { name: 'Welcome to the club' }).waitFor();
        await member.getByLabel('Password').fill('a-strong-pass-1');
        await member.getByRole('button', { name: 'Activate membership' }).click();
        if (who === 'Elena Vasiljeva') {
            await member.getByRole('heading', { name: /Hello, Elena/ }).waitFor();
            await shot(member, 'j-5-creator-in');
            await member.getByRole('link', { name: 'Discover' }).filter({ visible: true }).first().click();
            await member.getByRole('heading', { name: 'Discover' }).waitFor();
        } else {
            await member.getByRole('heading', { name: 'Maison Verde' }).waitFor();
            await member.getByText('Finish setting up').waitFor();
            await shot(member, 'j-6-brand-in');
        }
    }
}
