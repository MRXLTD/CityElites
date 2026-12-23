// This round's member pieces (2026-12-18): a public profile for guests (site
// menu, Log in, the Collaborate bar) and Account → Leave: Pause (signing in again brings the member back)
// and Cancel my card (the admin keeps the holder). Reseed after.
export default async function ({ as, go, shot, step, expect, allow }) {
    allow(/404 GET .*\/mia-travels|status of 404/);
    step('a guest opens a creator profile');
    const guest = await as('guest');
    await go(guest, '/mia-travels');
    await guest.getByRole('button', { name: /Collaborate with me/ }).first().waitFor();
    await shot(guest, 'l-1-guest-profile');
    await guest.getByRole('button', { name: /Collaborate with me/ }).first().click();
    await guest.waitForURL((u) => u.pathname === '/join/brand');

    const mia = await as('influencer');

    step('the creator pauses the membership');
    await go(mia, '/me/account');
    await mia.getByRole('button', { name: /^Leave / }).click();
    await mia.getByRole('button', { name: 'Pause membership' }).waitFor();
    await shot(mia, 'l-4-leave');
    await mia.getByRole('button', { name: 'Cancel my card' }).click();
    await shot(mia, 'l-5-cancel-open', { full: true });
    expect(await mia.getByRole('listitem').filter({ hasText: 'You are signed out and receive nothing' }).count() === 0, 'opening Cancel collapses Pause');
    await mia.getByRole('button', { name: 'Pause membership' }).click();
    await mia.getByText('You are signed out and receive nothing').waitFor();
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
    const admin = await as('admin');
    await go(admin, '/admin/cancelled-cards');
    await admin.getByText('Moving abroad').waitFor();
    await shot(admin, 'l-6-cancelled');
    expect(true, 'done');
}
