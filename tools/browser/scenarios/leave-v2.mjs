// This round's member pieces (2026-12-18): a public profile for guests (site
// menu, Log in, the Collaborate bar), Me → Support with an admin reply by
// email, and Account → Leave: Pause (signing in again brings the member back)
// and Cancel my card (the admin keeps the holder). Reseed after.
export default async function ({ as, go, shot, step, expect, allow }) {
    allow(/404 GET .*\/mia-travels|status of 404/);
    step('a guest opens a creator profile');
    const guest = await as('guest');
    await go(guest, '/mia-travels');
    await guest.getByRole('button', { name: /Collaborate with me/ }).first().waitFor();
    await shot(guest, 'l-1-guest-profile');
    await guest.getByRole('button', { name: /Collaborate with me/ }).first().click();
    await guest.waitForURL('**/join/brand');

    step('a creator asks for help');
    const mia = await as('influencer');
    await go(mia, '/me');
    await mia.getByRole('button', { name: 'Support' }).click();
    await mia.getByLabel('How can we help?').fill('My card does not open on my phone after the update.');
    await shot(mia, 'l-2-support');
    await mia.getByRole('button', { name: 'Send' }).click();
    await mia.getByText('Sent', { exact: true }).waitFor();

    step('the admin answers by email');
    const admin = await as('admin');
    await go(admin, '/admin/messages');
    await admin.getByRole('row', { name: /Mia/ }).getByRole('link', { name: /Open/ }).first().click();
    await admin.getByPlaceholder(/Your answer/).fill('Please update the app and open it again.');
    await admin.getByRole('button', { name: /Send reply/ }).click();
    await admin.getByText(/Reply sent to influencer@sandbox.test/).waitFor();
    await shot(admin, 'l-3-replied', { full: true });

    step('the creator pauses the membership');
    await go(mia, '/me/account');
    await mia.getByRole('button', { name: /^Leave / }).click();
    await mia.getByRole('button', { name: 'Pause membership' }).waitFor();
    await shot(mia, 'l-4-leave');
    await mia.getByRole('button', { name: 'Cancel my card' }).click();
    await shot(mia, 'l-5-cancel-open', { full: true });
    await mia.getByRole('button', { name: 'Pause membership' }).click();
    await mia.waitForURL('**/login');

    step('a guest no longer finds the paused profile');
    await go(guest, '/mia-travels');
    await shot(guest, 'l-paused-profile');
    await guest.getByText(/no longer available/i).first().waitFor();

    step('logging in again brings the member back');
    const back = await as('guest');
    await go(back, '/login');
    await back.getByLabel('Email').fill('influencer@sandbox.test');
    await back.getByRole('button', { name: 'Continue' }).click();
    await back.getByRole('button', { name: 'Log in with password' }).click();
    await back.getByLabel('Password').fill('password');
    await back.getByRole('heading', { name: /Hello/ }).waitFor();
    await go(guest, '/mia-travels');
    await guest.getByRole('button', { name: /Collaborate with me/ }).first().waitFor();

    step('another creator cancels the card');
    const leo = await as('influencer2');
    await go(leo, '/me/leave');
    await leo.getByRole('button', { name: 'Cancel my card' }).click();
    await leo.getByLabel('Why are you leaving? (optional)').fill('Moving abroad');
    await leo.getByLabel('Password').fill('password');
    await leo.getByRole('button', { name: 'Cancel my card' }).click();
    await leo.waitForURL('**/login');

    step('the admin keeps the holder');
    await go(admin, '/admin/cancelled-cards');
    await admin.getByText('Moving abroad').waitFor();
    await shot(admin, 'l-6-cancelled');
    expect(true, 'done');
}
