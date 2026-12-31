// A public profile for guests (site menu, Log in, the Collaborate bar) and
// Account → Leave: Pause (not while a booking is open; logging in again brings
// the member back) and Cancel my card (the admin keeps the holder). Reseed after.
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../..', import.meta.url));
/** Every booking of a creator is over. */
const settle = (username) =>
    execFileSync('/opt/plesk/php/8.5/bin/php', ['artisan', 'tinker', '--execute', `App\\Domain\\Collaboration\\Collaboration::query()->whereRelation('influencer.user', 'username', '${username}')->update(['status' => 'cancelled']);`], {
        cwd: root,
        env: { ...process.env, DB_DATABASE: process.env.SANDBOX_DB ?? 'influencer_browser' },
        encoding: 'utf8',
    });

export default async function ({ as, go, shot, step, expect, allow }) {
    allow(/403 GET .*\/mia-travels|status of 403/);
    step('a guest opens a creator profile');
    const guest = await as('guest');
    await go(guest, '/mia-travels');
    await guest.getByRole('button', { name: /Collaborate with me/ }).first().waitFor();
    await shot(guest, 'l-1-guest-profile');
    const strip = guest.getByRole('button', { name: /Collaborate with me/ }).first();
    await strip.click();
    const ask = guest.getByRole('dialog', { name: 'Collaborate with Mia Travels' });
    await ask.waitFor();
    await guest.waitForTimeout(400);
    await shot(guest, 'l-2-collaborate');
    await ask.getByRole('button', { name: 'Sign up' }).click();
    await guest.waitForURL((u) => u.pathname === '/join/brand' && u.searchParams.get('return') === '/mia-travels');

    step('logging in from there leads back to the profile');
    await go(guest, '/mia-travels');
    await strip.click();
    await ask.getByRole('button', { name: 'Log in' }).click();
    // A window over the page (user decision 2026-12-31).
    await guest.getByRole('dialog', { name: 'Log in' }).getByLabel('Email').waitFor();
    const member = await as('guest');
    await go(member, '/login?return=%2Fmia-travels');
    await member.getByLabel('Email').fill('brand@sandbox.test');
    await member.getByRole('button', { name: 'Continue' }).click();
    await member.getByRole('button', { name: 'Log in with password' }).click();
    await member.getByLabel('Password').fill('password');
    await member.waitForURL((u) => u.pathname === '/mia-travels');

    const mia = await as('influencer');

    step('no pause while a booking is open');
    await go(mia, '/me/account');
    await mia.getByRole('button', { name: /^Leave / }).click();
    await mia.getByText('Settle these first').waitFor();
    expect(await mia.getByRole('button', { name: 'Pause membership' }).isDisabled(), 'Pause waits for the open bookings');
    await shot(mia, 'l-3-open-bookings');

    step('the creator pauses the membership');
    settle('mia-travels');
    await go(mia, '/me/leave');
    await mia.getByRole('button', { name: 'Pause membership' }).waitFor();
    await shot(mia, 'l-4-leave');
    await mia.getByRole('button', { name: 'Cancel my card' }).click();
    await shot(mia, 'l-5-cancel-open', { full: true });
    expect(await mia.getByRole('listitem').filter({ hasText: 'You are signed out and receive nothing' }).count() === 0, 'opening Cancel collapses Pause');
    await mia.getByRole('button', { name: 'Pause membership' }).click();
    await mia.getByText('You are signed out and receive nothing').waitFor();
    await mia.getByRole('button', { name: 'Pause membership' }).click();
    await mia.getByRole('button', { name: 'Request membership' }).first().waitFor();
    expect(new URL(mia.url()).pathname === '/', 'pausing leads to the site’s Home');

    step('a guest no longer finds the paused profile');
    await go(guest, '/mia-travels');
    await shot(guest, 'l-paused-profile');
    await guest.getByRole('heading', { name: 'This profile is currently not available' }).waitFor();

    step('logging in again brings the member back');
    const back = await as('guest');
    await go(back, '/login');
    await back.getByLabel('Email').fill('influencer@sandbox.test');
    await back.getByRole('button', { name: 'Continue' }).click();
    await back.getByRole('button', { name: 'Log in with password' }).click();
    await back.getByLabel('Password').fill('password');
    await back.getByRole('heading', { name: 'Welcome back' }).waitFor();
    await back.getByRole('button', { name: 'Continue' }).click();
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
    await leo.getByRole('button', { name: 'Request membership' }).first().waitFor();
    expect(new URL(leo.url()).pathname === '/', 'cancelling leads to the site’s Home');

    step('the admin keeps the holder');
    const admin = await as('admin');
    await go(admin, '/admin/cancelled-cards');
    await admin.getByText('Moving abroad').waitFor();
    await shot(admin, 'l-6-cancelled');
    expect(true, 'done');
}
